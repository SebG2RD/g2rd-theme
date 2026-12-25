<?php
/**
 * Gestionnaire des avis Google — Endpoint REST + cache transient
 *
 * Expose :
 *  GET  /wp-json/g2rd/v1/google-reviews          → récupère les avis (avec cache 12h)
 *  DELETE /wp-json/g2rd/v1/google-reviews/cache  → vide le cache (admin)
 *
 * La clé API Google Maps est stockée dans wp_options via ThemeOptions.
 *
 * @package    G2RD
 * @since      1.6.9
 * @license    EUPL-1.2
 * @copyright  (c) 2025 Sebastien GERARD
 */

namespace G2RD;

/**
 * GoogleReviews — récupération, mise en cache et endpoint REST des avis Google.
 */
class GoogleReviews {

	private const REST_NAMESPACE = 'g2rd/v1';
	private const CACHE_TTL      = 12 * \HOUR_IN_SECONDS;
	private const PLACES_API_URL = 'https://maps.googleapis.com/maps/api/place/details/json';

	/** Format d'un Place ID Google (base64 URL-safe). */
	private const PLACE_ID_PATTERN = '/^[A-Za-z0-9_-]{10,200}$/';

	/** Appels sortants vers Google (facturés) autorisés par heure : par IP, puis tous visiteurs. */
	private const UPSTREAM_PER_IP  = 10;
	private const UPSTREAM_GLOBAL  = 60;

	/** Registre des copies permanentes (stale) et son plafond, pour borner wp_options. */
	private const STALE_REGISTRY = 'g2rd_gr_stale_keys';
	private const STALE_MAX      = 50;

	// ── Init ─────────────────────────────────────────────────────────────

	/**
	 * Enregistre les hooks WordPress.
	 *
	 * @return void
	 */
	public static function init(): void {
		\add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
		\add_action( 'wp_head',       [ __CLASS__, 'maybe_print_endpoint' ] );
		\add_filter( 'render_block_g2rd/testimonial', [ __CLASS__, 'render_cached_reviews' ], 10, 2 );
	}

	// ── REST Routes ──────────────────────────────────────────────────────

	/**
	 * Enregistre les routes REST.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		\register_rest_route(
			self::REST_NAMESPACE,
			'/google-reviews',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ __CLASS__, 'get_reviews' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'place_id'   => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $val ) {
							return \is_string( $val ) && 1 === \preg_match( self::PLACE_ID_PATTERN, $val );
						},
					],
					'min_rating' => [
						'default'           => 4,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'max'        => [
						'default'           => 5,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		\register_rest_route(
			self::REST_NAMESPACE,
			'/google-reviews/cache',
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ __CLASS__, 'clear_cache' ],
				'permission_callback' => static fn() => \current_user_can( 'manage_options' ),
				'args'                => [
					'place_id' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
	}

	// ── Callbacks ────────────────────────────────────────────────────────

	/**
	 * Endpoint GET — retourne les avis avec cache transient 12h + cache stale permanent.
	 *
	 * Stratégie stale-while-revalidate :
	 * 1. Transient frais (12h)  → réponse immédiate.
	 * 2. Transient expiré       → appel API Google.
	 * 3. API en erreur          → fallback sur le cache stale (wp_options) si disponible.
	 * 4. Aucun cache            → retourne l'erreur.
	 *
	 * @param \WP_REST_Request $request Requête REST.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_reviews( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$place_id   = $request->get_param( 'place_id' );
		$min_rating = \max( 1, \min( 5, (int) $request->get_param( 'min_rating' ) ) );
		$max        = \max( 1, \min( 5, (int) $request->get_param( 'max' ) ) );

		$cache_key = 'g2rd_gr_' . \md5( $place_id );
		$stale_key = 'g2rd_gr_stale_' . \md5( $place_id );

		// 1. Cache transient frais — priorité absolue.
		$cached = \get_transient( $cache_key );
		if ( false !== $cached ) {
			return self::filtered_response( $cached, $min_rating, $max );
		}

		// 2. Clé API manquante — fallback stale avant d'échouer.
		$api_key = self::get_api_key();
		if ( empty( $api_key ) ) {
			$stale = \get_option( $stale_key );
			if ( ! empty( $stale ) ) {
				return self::filtered_response( $stale, $min_rating, $max );
			}
			return new \WP_Error(
				'no_api_key',
				\__( 'Clé API Google Maps non configurée. Rendez-vous dans Options G2RD → Intégrations.', 'g2rd' ),
				[ 'status' => 400 ]
			);
		}

		// 2bis. Endpoint public : chaque appel Google est facturé, on le plafonne.
		if ( ! self::consume_upstream_budget() ) {
			$stale = \get_option( $stale_key );
			if ( ! empty( $stale ) ) {
				return self::filtered_response( $stale, $min_rating, $max );
			}
			return new \WP_Error(
				'rate_limited',
				\__( 'Trop de requêtes. Réessayez plus tard.', 'g2rd' ),
				[ 'status' => 429 ]
			);
		}

		$locale  = \get_locale();
		$lang    = 'fr_FR' === $locale ? 'fr' : \substr( $locale, 0, 2 );

		$api_url = \add_query_arg(
			[
				'place_id' => \rawurlencode( $place_id ),
				'fields'   => 'name,reviews,rating,user_ratings_total,url',
				'language' => $lang,
				'key'      => $api_key,
			],
			self::PLACES_API_URL
		);

		$response = \wp_remote_get( $api_url, [ 'timeout' => 10, 'sslverify' => true ] );

		// 3. Erreur réseau ou API → fallback sur le cache stale.
		if ( \is_wp_error( $response ) ) {
			$stale = \get_option( $stale_key );
			if ( ! empty( $stale ) ) {
				return self::filtered_response( $stale, $min_rating, $max );
			}
			return $response;
		}

		$body = \json_decode( \wp_remote_retrieve_body( $response ), true );

		if ( ! isset( $body['status'] ) || 'OK' !== $body['status'] ) {
			// 3bis. Réponse Google invalide (REQUEST_DENIED, quota, etc.) → stale.
			$stale = \get_option( $stale_key );
			if ( ! empty( $stale ) ) {
				return self::filtered_response( $stale, $min_rating, $max );
			}
			return new \WP_Error(
				'places_api_error',
				\sanitize_text_field( $body['status'] ?? 'UNKNOWN_ERROR' ),
				[ 'status' => 502 ]
			);
		}

		// 4. Succès → met à jour le transient frais ET le cache stale permanent.
		$result   = $body['result'] ?? [];
		$raw_data = [
			'place_name'     => \sanitize_text_field( $result['name'] ?? '' ),
			'overall_rating' => (float) ( $result['rating'] ?? 0 ),
			'total_ratings'  => \absint( $result['user_ratings_total'] ?? 0 ),
			'place_url'      => \esc_url_raw( $result['url'] ?? '' ),
			'reviews'        => self::normalize_reviews( $result['reviews'] ?? [] ),
		];

		\set_transient( $cache_key, $raw_data, self::CACHE_TTL );
		\update_option( $stale_key, $raw_data, false ); // autoload=false, stockage permanent
		self::register_stale( \md5( $place_id ) );

		return self::filtered_response( $raw_data, $min_rating, $max );
	}

	/**
	 * Endpoint DELETE — vide le cache pour un Place ID.
	 *
	 * @param \WP_REST_Request $request Requête REST.
	 * @return \WP_REST_Response
	 */
	public static function clear_cache( \WP_REST_Request $request ): \WP_REST_Response {
		$place_id  = $request->get_param( 'place_id' );
		$hash      = \md5( $place_id );
		\delete_transient( 'g2rd_gr_' . $hash );
		\delete_option( 'g2rd_gr_stale_' . $hash );
		\update_option(
			self::STALE_REGISTRY,
			\array_values( \array_diff( (array) \get_option( self::STALE_REGISTRY, [] ), [ $hash ] ) ),
			false
		);

		return new \WP_REST_Response( [ 'cleared' => true ], 200 );
	}

	// ── Frontend ─────────────────────────────────────────────────────────

	/**
	 * Injecte l'URL REST dans le <head> si le bloc Testimonial est présent.
	 *
	 * @return void
	 */
	public static function maybe_print_endpoint(): void {
		if ( ! \has_block( 'g2rd/testimonial' ) ) {
			return;
		}
		\wp_print_inline_script_tag(
			'window.G2RDGoogleReviewsEndpoint=' . \wp_json_encode( \rest_url( 'g2rd/v1/google-reviews' ) ) . ';'
		);
	}

	/**
	 * Remplace les squelettes du bloc par les avis en cache.
	 *
	 * Sans cela, robots et outils d'audit (sans JavaScript) ne voient ni le nombre d'avis
	 * ni les textes. Aucun appel à Google ici : sans cache, le bloc reste inchangé.
	 *
	 * @param string               $content HTML enregistré du bloc.
	 * @param array<string, mixed> $block   Bloc analysé.
	 * @return string
	 */
	public static function render_cached_reviews( string $content, array $block ): string {
		$attrs    = $block['attrs'] ?? [];
		$place_id = (string) ( $attrs['googlePlaceId'] ?? '' );
		if ( empty( $attrs['googleMode'] ) || '' === $place_id ) {
			return $content;
		}

		$data = \get_transient( 'g2rd_gr_' . \md5( $place_id ) );
		if ( false === $data ) {
			$data = \get_option( 'g2rd_gr_stale_' . \md5( $place_id ) );
		}
		if ( empty( $data['total_ratings'] ) ) {
			return $content;
		}

		$html = '';
		if ( $attrs['googleShowHeader'] ?? true ) {
			$html .= \sprintf(
				'<div class="g2rd-testimonial__google-header"><div class="g2rd-testimonial__google-overall"><span class="g2rd-testimonial__google-overall-rating">%s</span> <span class="g2rd-testimonial__google-count">%d avis</span></div></div>',
				\esc_html( \number_format( (float) $data['overall_rating'], 1 ) ),
				(int) $data['total_ratings']
			);
		}

		$min      = (int) ( $attrs['googleMinRating'] ?? 4 );
		$max      = (int) ( $attrs['googleMaxReviews'] ?? 5 );
		$max_text = (int) ( $attrs['googleMaxTextLength'] ?? 0 );
		$reviews  = \array_filter( $data['reviews'] ?? [], static fn( $r ) => ( $r['rating'] ?? 0 ) >= $min );

		foreach ( \array_slice( $reviews, 0, $max ) as $review ) {
			$text = (string) $review['text'];
			if ( $max_text > 0 && \mb_strlen( $text ) > $max_text ) {
				$text = \rtrim( \mb_substr( $text, 0, $max_text ) ) . '…';
			}
			$html .= \sprintf(
				'<blockquote class="g2rd-testimonial__card"><p class="g2rd-testimonial__quote">%s</p><cite class="g2rd-testimonial__name">%s</cite> <span class="g2rd-testimonial__role">%d/5</span></blockquote>',
				\esc_html( $text ),
				\esc_html( $review['author'] ),
				(int) $review['rating']
			);
		}

		// phpcs:ignore PHPCS_SecurityAudit.BadFunctions.PregReplace.PregReplaceWeird -- motif constant, sans modificateur /e.
		$content = (string) \preg_replace( '#<div class="g2rd-testimonial__(?:google-header|card) is-skeleton"[^>]*></div>#', '', $content );
		$end     = \strrpos( $content, '</div>' );

		if ( false === $end ) {
			return $content;
		}

		return \str_replace( ' aria-busy="true"', '', \substr_replace( $content, $html, $end, 0 ) );
	}

	// ── Helpers ──────────────────────────────────────────────────────────

	/**
	 * Décompte un appel sortant vers Google, par IP puis pour tout le site.
	 *
	 * Limite connue : compteurs en transients, lecture puis écriture non atomiques
	 * (un pic simultané peut dépasser la limite de quelques appels) ; passer à un
	 * compteur SQL atomique si le site a un cache d'objet partagé très sollicité.
	 *
	 * @return bool False si une limite est atteinte (aucun appel ne doit partir).
	 */
	private static function consume_upstream_budget(): bool {
		$limits = [
			'g2rd_gr_budget_all'                      => self::UPSTREAM_GLOBAL,
			'g2rd_gr_budget_' . \md5( self::client_ip() ) => self::UPSTREAM_PER_IP,
		];

		foreach ( $limits as $key => $max ) {
			if ( (int) \get_transient( $key ) >= $max ) {
				return false;
			}
		}
		foreach ( $limits as $key => $max ) {
			\set_transient( $key, (int) \get_transient( $key ) + 1, \HOUR_IN_SECONDS );
		}

		return true;
	}

	/**
	 * Mémorise une copie permanente et supprime les plus anciennes au-delà du plafond.
	 *
	 * Sans plafond, un visiteur anonyme pourrait créer une option par Place ID réel.
	 *
	 * @param string $hash Empreinte md5 du Place ID.
	 * @return void
	 */
	private static function register_stale( string $hash ): void {
		$registry = \array_values( \array_diff( (array) \get_option( self::STALE_REGISTRY, [] ), [ $hash ] ) );
		$registry[] = $hash;

		foreach ( \array_splice( $registry, 0, \max( 0, \count( $registry ) - self::STALE_MAX ) ) as $oldest ) {
			\delete_option( 'g2rd_gr_stale_' . $oldest );
		}

		\update_option( self::STALE_REGISTRY, $registry, false );
	}

	/**
	 * Adresse IP du visiteur, pour la limitation du débit uniquement.
	 *
	 * REMOTE_ADDR est la seule valeur non falsifiable par le client. Derrière un
	 * CDN ou un proxy, brancher le filtre « g2rd_client_ip » sur l'en-tête de
	 * confiance de l'hébergeur.
	 *
	 * @return string Adresse IP valide, ou « unknown ».
	 */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && \is_string( $_SERVER['REMOTE_ADDR'] )
			? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		$filtered = \apply_filters( 'g2rd_client_ip', $ip );
		$filtered = \is_string( $filtered ) ? $filtered : $ip;

		return (string) ( \filter_var( $filtered, \FILTER_VALIDATE_IP ) ?: 'unknown' );
	}

	/**
	 * Retourne la clé API stockée dans wp_options.
	 *
	 * @return string
	 */
	public static function get_api_key(): string {
		return (string) \get_option( 'g2rd_google_maps_api_key', '' );
	}

	/**
	 * Normalise les avis bruts de l'API Places.
	 *
	 * @param array<int, array<string, mixed>> $raw Avis bruts.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_reviews( array $raw ): array {
		$out = [];
		foreach ( $raw as $r ) {
			$out[] = [
				'author'        => \sanitize_text_field( $r['author_name'] ?? '' ),
				'author_url'    => \esc_url_raw( $r['author_url'] ?? '' ),
				'avatar'        => \esc_url_raw( $r['profile_photo_url'] ?? '' ),
				'rating'        => \absint( $r['rating'] ?? 5 ),
				'text'          => \wp_kses_post( $r['text'] ?? '' ),
				'relative_time' => \sanitize_text_field( $r['relative_time_description'] ?? '' ),
			];
		}
		return $out;
	}

	/**
	 * Applique le filtre note/max et retourne la réponse REST.
	 *
	 * @param array<string, mixed> $data       Données complètes.
	 * @param int                  $min_rating Note minimum.
	 * @param int                  $max        Nombre maximum d'avis.
	 * @return \WP_REST_Response
	 */
	private static function filtered_response( array $data, int $min_rating, int $max ): \WP_REST_Response {
		$filtered        = \array_filter(
			$data['reviews'],
			static fn( $r ) => ( $r['rating'] ?? 0 ) >= $min_rating
		);
		$data['reviews'] = \array_values( \array_slice( $filtered, 0, $max ) );

		return new \WP_REST_Response( $data, 200 );
	}
}
