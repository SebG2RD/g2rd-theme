<?php
/**
 * MCP Rate Limiter
 *
 * Fixed-window counters in their own table, incremented by a single SQL statement
 * so that parallel requests cannot share a slot. Quotas per address, token, user,
 * tool and write operation; authentication failures; concurrent call slots.
 * Subjects are HMAC-hashed: no address is stored in clear.
 *
 * @package    G2RD
 * @since      1.12.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Atomic fixed-window rate limiter.
 */
class McpRateLimiter {

	/** Plafonds par minute. Filtre « g2rd_mcp_rate_limits » pour les ajuster. */
	public const LIMITS = [
		'ip'    => 60,
		'token' => 60,
		'user'  => 120,
		'tool'  => 30,
		'write' => 10,
	];

	/** @var int Failed authentications per address and window before the temporary block. */
	public const AUTH_FAILURE_THRESHOLD = 5;

	/** @var int Window of the authentication block, in seconds. */
	public const AUTH_LOCKOUT_SECONDS = 900;

	/** @var int Tool calls one token may run at the same time. */
	public const CONCURRENT_CALLS = 4;

	/** @var McpEncryption Used to derive anonymised bucket keys. */
	private McpEncryption $crypto;

	/**
	 * @param McpEncryption $crypto Encryption instance for key derivation.
	 */
	public function __construct( McpEncryption $crypto ) {
		$this->crypto = $crypto;
	}

	/**
	 * Consomme un quota d'une minute.
	 *
	 * @param string $kind    Clé de LIMITS.
	 * @param string $subject Adresse, identifiant de jeton, d'utilisateur ou d'outil.
	 * @param int    $cost    Nombre d'opérations demandées.
	 * @return bool False une fois le plafond dépassé, ou si le compteur est indisponible.
	 */
	public function allow( string $kind, string $subject, int $cost = 1 ): bool {
		return $this->hit( $kind, $subject, 60, $cost ) <= self::limits()[ $kind ];
	}

	/** @return array<string, int> Plafonds par minute en vigueur. */
	public static function limits(): array {
		$limits = (array) \apply_filters( 'g2rd_mcp_rate_limits', self::LIMITS );
		$result = [];
		foreach ( self::LIMITS as $kind => $default ) {
			$result[ $kind ] = (int) ( $limits[ $kind ] ?? $default );
		}

		return $result;
	}

	/**
	 * Compte un échec d'authentification pour une adresse.
	 *
	 * @param string $client_ip Client IP address.
	 * @return int Échecs dans la fenêtre courante.
	 */
	public function auth_failure( string $client_ip ): int {
		return $this->hit( 'auth', $client_ip, self::AUTH_LOCKOUT_SECONDS );
	}

	/**
	 * Incrémente un compteur et rend sa valeur.
	 *
	 * @param string $kind    Famille du compteur.
	 * @param string $subject Sujet compté.
	 * @param int    $window  Durée de la fenêtre en secondes.
	 * @param int    $cost    Incrément.
	 * @return int Valeur atteinte, PHP_INT_MAX si le compteur est indisponible.
	 */
	public function hit( string $kind, string $subject, int $window = 60, int $cost = 1 ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'g2rd_mcp_counters';
		$now   = \time();
		$key   = $kind . '_' . \substr( \hash_hmac( 'sha256', $subject, $this->crypto->derive_key( 'rate_limit' ) ), 0, 32 ) . '_' . \intdiv( $now, $window );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic counter; table name from $wpdb->prefix.
		$written = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (bucket, hits, expires_at) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + %d)", $key, $cost, $now + 2 * $window, $cost ) );
		if ( false === $written ) {
			return \PHP_INT_MAX;
		}

		// Valeur propre à cet appel (LAST_INSERT_ID de la connexion) : sous concurrence, un seul
		// appel voit chaque rang. 0 = ligne créée à l'instant.
		return (int) $wpdb->insert_id > 0 ? (int) $wpdb->insert_id : $cost;
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Réserve une place d'exécution simultanée. Le verrou tombe avec la connexion :
	 * un processus interrompu ne la garde pas.
	 *
	 * @param string $subject Identifiant du jeton.
	 * @return string|null Nom à rendre à release_slot() ('' si la base ne gère pas les verrous), null si tout est pris.
	 */
	public function acquire_slot( string $subject ): ?string {
		global $wpdb;

		$base = 'g2rd_slot_' . \substr( \hash( 'sha256', ( \defined( 'DB_NAME' ) ? \DB_NAME : '' ) . $wpdb->prefix . $subject ), 0, 32 );

		for ( $slot = 0; $slot < self::CONCURRENT_CALLS; $slot++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named lock.
			$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', "{$base}_{$slot}" ) );
			if ( null === $got ) {
				return '';
			}
			if ( '1' === (string) $got ) {
				return "{$base}_{$slot}";
			}
		}

		return null;
	}

	/**
	 * @param string $name Valeur rendue par acquire_slot().
	 * @return void
	 */
	public function release_slot( string $name ): void {
		global $wpdb;

		if ( '' !== $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
	 * Supprime les fenêtres écoulées.
	 *
	 * @return void
	 */
	public function prune(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}g2rd_mcp_counters WHERE expires_at < %d", \time() ) );
	}
}
