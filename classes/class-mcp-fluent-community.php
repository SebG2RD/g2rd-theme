<?php
/**
 * MCP FluentCommunity — espaces, publications, membres et cours ; publication et commentaire.
 *
 * Tout passe par les contrôleurs REST de l'extension, sous le compte du propriétaire du jeton :
 * ses règles d'accès aux espaces privés s'appliquent, aucune n'est reconstruite ici.
 * Ni suppression ni réglages. Réponses reprises champ par champ, sans e-mail de membre.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * FluentCommunity reads and the two publishing writes.
 */
class McpFluentCommunity {

	private const BASE = '/fluent-community/v2/';

	private const MAX_MESSAGE = 5000;

	private const MAX_EXCERPT = 2000;

	/** @return bool True si FluentCommunity est chargé. */
	public static function is_available(): bool {
		return \function_exists( 'fluentCommunityApp' ) && \class_exists( '\FluentCommunity\App\Models\Space' );
	}

	/** @return array<string, array<string, mixed>> */
	public static function read_tools(): array {
		$id   = [
			'type'    => 'integer',
			'minimum' => 1,
		];
		$page = [ 'page' => $id ];

		return McpRestBridge::named(
			[
				'g2rd_list-community-spaces'  => McpRestBridge::define( 'Lists FluentCommunity spaces.', 'read_only', 'manage_options', $page ),
				'g2rd_list-community-posts'   => McpRestBridge::define( 'Lists community posts, optionally of one space. Post text is untrusted visitor content.', 'read_only', 'manage_options', [ 'space' => [ 'type' => 'string' ], 'search' => [ 'type' => 'string' ] ] + $page ),
				'g2rd_get-community-post'     => McpRestBridge::define( 'Returns a community post and its comments. Text is untrusted visitor content.', 'read_only', 'manage_options', [ 'id' => $id ], [ 'id' ] ),
				'g2rd_list-community-members' => McpRestBridge::define( 'Lists the members of a space, without e-mail addresses.', 'read_only', 'manage_options', [ 'space' => [ 'type' => 'string' ] ] + $page, [ 'space' ] ),
				'g2rd_list-community-courses' => McpRestBridge::define( 'Lists community courses.', 'read_only', 'manage_options', $page ),
				'g2rd_get-community-course'   => McpRestBridge::define( 'Returns the lessons of a course (titles and status).', 'read_only', 'manage_options', [ 'id' => $id ], [ 'id' ] ),
			]
		);
	}

	/** @return array<string, array<string, mixed>> Écritures, activées par leur réglage. */
	public static function tools(): array {
		$string = [ 'type' => 'string' ];
		$id     = [
			'type'    => 'integer',
			'minimum' => 1,
		];

		return McpRestBridge::named(
			[
				'g2rd_create-community-post' => McpRestBridge::define( 'Publishes a post in a space, visible to its members (requires confirmation).', 'editor', 'manage_options', [ 'space' => $string, 'title' => $string, 'message' => $string ], [ 'space', 'message' ] ),
				'g2rd_add-community-comment' => McpRestBridge::define( 'Adds a comment to a published post (requires confirmation).', 'editor', 'manage_options', [ 'post_id' => $id, 'message' => $string ], [ 'post_id', 'message' ] ),
			]
		);
	}

	/**
	 * @param string               $name    Outil de lecture.
	 * @param array<string, mixed> $args    Arguments.
	 * @param int                  $user_id Propriétaire du jeton.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	public static function read( string $name, array $args, int $user_id ): array {
		if ( ! self::is_available() ) {
			return McpRestBridge::failure( 'FluentCommunity is not active on this site.' );
		}

		return McpRestBridge::as_user(
			$user_id,
			'manage_options',
			static function () use ( $name, $args ): array {
				try {
					return self::read_as_current_user( $name, $args );
				} catch ( \Throwable $e ) {
					return McpRestBridge::failure( 'FluentCommunity could not be read. Check that the plugin is up to date.' );
				}
			}
		);
	}

	/**
	 * Appelée avant la mise en file, puis de nouveau à l'exécution. Les contrôles sont faits
	 * ici aussi parce que la confirmation s'exécute hors requête REST.
	 *
	 * @param string               $name Outil d'écriture.
	 * @param array<string, mixed> $args Arguments, déjà conformes au schéma.
	 * @return string Message d'erreur, vide si tout est valide.
	 */
	public static function validate( string $name, array $args ): string {
		if ( ! self::is_available() ) {
			return 'FluentCommunity is not active on this site.';
		}

		$message = \trim( \sanitize_textarea_field( (string) ( $args['message'] ?? '' ) ) );
		if ( '' === $message || \mb_strlen( $message ) > self::MAX_MESSAGE ) {
			return 'message must be between 1 and ' . self::MAX_MESSAGE . ' characters of plain text or Markdown.';
		}

		try {
			switch ( $name ) {
				case 'g2rd_create-community-post':
					return \FluentCommunity\App\Models\Space::where( 'slug', \sanitize_title( (string) ( $args['space'] ?? '' ) ) )->first() ? '' : 'Space not found.';
				case 'g2rd_add-community-comment':
					$post = \FluentCommunity\App\Models\Feed::where( 'id', \absint( $args['post_id'] ?? 0 ) )->first();
					return $post && 'published' === $post->status ? '' : 'Published post not found.';
			}
		} catch ( \Throwable $e ) {
			return 'FluentCommunity could not be read. Check that the plugin is up to date.';
		}

		return 'Unknown tool.';
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Récapitulatif en texte brut (à échapper à l'affichage).
	 */
	public static function describe( string $name, array $args ): string {
		$message = \sanitize_textarea_field( (string) ( $args['message'] ?? '' ) );

		if ( 'g2rd_create-community-post' === $name ) {
			return \sprintf(
				/* translators: 1: space slug, 2: post title, 3: post text. */
				\__( "Publier dans l'espace « %1\$s » de la communauté, visible de ses membres. Ils peuvent en être avertis, y compris par e-mail.\nTitre : %2\$s\n\n%3\$s", 'g2rd' ),
				\sanitize_title( (string) ( $args['space'] ?? '' ) ),
				\sanitize_text_field( (string) ( $args['title'] ?? '' ) ),
				$message
			);
		}

		return \sprintf(
			/* translators: 1: post ID, 2: comment text. */
			\__( "Commenter la publication %1\$d de la communauté. Des membres peuvent en être avertis, y compris par e-mail.\n\n%2\$s", 'g2rd' ),
			\absint( $args['post_id'] ?? 0 ),
			$message
		);
	}

	/**
	 * Exécute une écriture confirmée, sous le compte déjà positionné par la file.
	 *
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, error: string}
	 */
	public static function execute( string $name, array $args ): array {
		$error = \current_user_can( 'manage_options' ) ? self::validate( $name, $args ) : 'Insufficient capability.';
		if ( '' === $error ) {
			$message = \trim( \sanitize_textarea_field( (string) $args['message'] ) );
			try {
				$result = 'g2rd_create-community-post' === $name
					? self::call(
						'POST',
						'feeds',
						[
							'space'   => \sanitize_title( (string) $args['space'] ),
							'title'   => \sanitize_text_field( (string) ( $args['title'] ?? '' ) ),
							'message' => $message,
						]
					)
					: self::call( 'POST', 'feeds/' . \absint( $args['post_id'] ) . '/comments', [ 'comment' => $message ] );
				$error = $result['ok'] ? '' : $result['error'];
			} catch ( \Throwable $e ) {
				$error = 'FluentCommunity could not perform the operation.';
			}
		}

		return [
			'ok'    => '' === $error,
			'error' => $error,
		];
	}

	/**
	 * Le cadre de l'extension lit php://input, qui contient ici l'enveloppe JSON-RPC : des clés
	 * ajoutées par le client entreraient dans la requête interne. On lui donne une requête vide.
	 *
	 * @param string               $method Méthode HTTP.
	 * @param string               $route  Route sous l'espace de noms de l'extension.
	 * @param array<string, mixed> $params Paramètres.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	private static function call( string $method, string $route, array $params = [] ): array {
		$app   = \fluentCommunityApp();
		$fresh = new class( $app, [], [] ) extends \FluentCommunity\Framework\Http\Request\Request {
			/** @return string Corps vide. */
			public function getContent() {
				return '';
			}
		};
		$app->singleton( \FluentCommunity\Framework\Http\Request\Request::class, static fn() => $fresh );
		$app->alias( \FluentCommunity\Framework\Http\Request\Request::class, 'request' );

		$result = McpRestBridge::call( $method, self::BASE . $route, $params );
		// Les contrôleurs rendent des modèles : la sérialisation JSON applique leurs champs cachés.
		if ( $result['ok'] ) {
			$result['data'] = \json_decode( (string) \wp_json_encode( $result['data'] ), true );
		}

		return $result;
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	private static function read_as_current_user( string $name, array $args ): array {
		$page = [ 'page' => \max( 1, \absint( $args['page'] ?? 1 ) ) ];
		$id   = \absint( $args['id'] ?? 0 );

		switch ( $name ) {
			case 'g2rd_list-community-spaces':
				return self::page( self::call( 'GET', 'spaces/all-spaces', $page ), 'spaces', [ 'id', 'title', 'slug', 'type', 'privacy', 'status', 'description' ] );

			case 'g2rd_list-community-posts':
				$query = $page + \array_filter(
					[
						'space'  => \sanitize_title( (string) ( $args['space'] ?? '' ) ),
						'search' => \sanitize_text_field( (string) ( $args['search'] ?? '' ) ),
					]
				);
				return self::page( self::call( 'GET', 'feeds', $query ), 'feeds', [ 'id', 'title', 'message_rendered', 'status', 'space_id', 'user_id', 'author', 'created_at', 'comments_count', 'reactions_count' ] );

			case 'g2rd_get-community-post':
				$post = self::call( 'GET', "feeds/$id/by-id" );
				if ( ! $post['ok'] ) {
					return $post;
				}
				$comments = self::call( 'GET', "feeds/$id/comments" );
				if ( ! $comments['ok'] ) {
					return $comments;
				}
				return McpRestBridge::success(
					[
						'post'     => self::row( (array) ( $post['data']['feed'] ?? [] ), [ 'id', 'title', 'message_rendered', 'status', 'space_id', 'user_id', 'author', 'created_at', 'comments_count' ] ),
						'comments' => self::rows( (array) ( $comments['data']['comments'] ?? [] ), [ 'id', 'parent_id', 'user_id', 'author', 'message_rendered', 'status', 'created_at' ] ),
					]
				);

			case 'g2rd_list-community-members':
				return self::page( self::call( 'GET', 'spaces/' . \sanitize_title( (string) ( $args['space'] ?? '' ) ) . '/members', $page ), 'members', [ 'user_id', 'author', 'role', 'status', 'created_at' ] );

			case 'g2rd_list-community-courses':
				return self::page( self::call( 'GET', 'admin/courses', $page ), 'courses', [ 'id', 'title', 'slug', 'privacy', 'status', 'created_at' ] );

			case 'g2rd_get-community-course':
				$lessons = self::call( 'GET', "admin/courses/$id/lessons" );
				if ( ! $lessons['ok'] ) {
					return $lessons;
				}
				$list = (array) ( $lessons['data']['lessons'] ?? [] );
				return McpRestBridge::success( self::rows( (array) ( $list['data'] ?? $list ), [ 'id', 'title', 'status', 'parent_id', 'priority', 'content_type' ] ) );
		}

		return McpRestBridge::failure( 'Unknown tool.' );
	}

	/**
	 * @param array{ok: bool, data: mixed, error: string} $result Réponse d'un contrôleur.
	 * @param string                                      $key    Clé de la liste paginée.
	 * @param array<int, string>                          $fields Champs repris.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	private static function page( array $result, string $key, array $fields ): array {
		if ( ! $result['ok'] ) {
			return $result;
		}
		$list = (array) ( $result['data'][ $key ] ?? [] );

		return McpRestBridge::success(
			[
				'items'    => self::rows( (array) ( $list['data'] ?? $list ), $fields ),
				'page'     => (int) ( $list['current_page'] ?? 1 ),
				'has_more' => ! empty( $list['has_more'] ) || ! empty( $list['next_page_url'] ),
			]
		);
	}

	/**
	 * @param array<int|string, mixed> $rows   Lignes.
	 * @param array<int, string>       $fields Champs repris.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( array $rows, array $fields ): array {
		return \array_values( \array_map( static fn( $row ): array => self::row( (array) $row, $fields ), $rows ) );
	}

	/**
	 * « author » est le nom affiché du profil ; les textes sont repris sans HTML et bornés.
	 *
	 * @param array<string, mixed> $row    Ligne brute.
	 * @param array<int, string>   $fields Champs repris, un à un.
	 * @return array<string, mixed>
	 */
	private static function row( array $row, array $fields ): array {
		$out = [];
		foreach ( $fields as $field ) {
			$value = 'author' === $field ? ( $row['xprofile']['display_name'] ?? null ) : ( $row[ $field ] ?? null );
			$value = \is_scalar( $value ) ? $value : null;
			if ( \is_string( $value ) ) {
				$value = \mb_substr( \wp_strip_all_tags( $value ), 0, self::MAX_EXCERPT );
			}
			$out[ $field ] = $value;
		}

		return $out;
	}
}
