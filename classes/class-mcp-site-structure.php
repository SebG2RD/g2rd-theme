<?php
/**
 * MCP — structure du site : termes de toute taxonomie publique, éléments de menu, rôles.
 *
 * Tout passe par l'API REST de WordPress sous le compte du propriétaire du jeton, qui
 * vérifie ses capacités. Ni comptes ni rôles ne sont modifiables.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Taxonomy terms, menu items and roles.
 */
class McpSiteStructure {

	/**
	 * Écritures limitées aux taxonomies du cœur et du thème : celles des extensions ont leurs
	 * propres outils, réglages et permissions.
	 */
	private const WRITABLE_POST_TYPES = [ 'post', 'page', 'attachment', 'portfolio', 'prestations', 'qui-sommes-nous' ];

	/** @return array<string, array<string, mixed>> Lectures et écritures. */
	public static function tools(): array {
		return self::read_tools() + self::write_tools();
	}

	/** @return array<string, array<string, mixed>> */
	public static function read_tools(): array {
		return McpRestBridge::named( [
			'g2rd_list-terms' => McpRestBridge::define( 'Lists the terms of a public taxonomy (categories, tags, product categories, custom taxonomies).', 'read_only', 'edit_posts', [ 'taxonomy' => [ 'type' => 'string' ], 'search' => [ 'type' => 'string' ], 'page' => [ 'type' => 'integer', 'minimum' => 1 ] ], [ 'taxonomy' ] ),
			'g2rd_list-roles' => McpRestBridge::define( 'Lists WordPress roles and their capabilities. Read only.', 'read_only', 'list_users', [] ),
		] );
	}

	/** @return array<string, array<string, mixed>> */
	public static function write_tools(): array {
		$string = [ 'type' => 'string' ];
		$id     = [ 'type' => 'integer', 'minimum' => 1 ];

		return McpRestBridge::named( [
			'g2rd_save-term'        => McpRestBridge::define( 'Creates a term, or updates it when "id" is given (requires confirmation).', 'editor', 'manage_categories', [ 'taxonomy' => $string, 'id' => $id, 'name' => $string, 'slug' => $string, 'description' => $string, 'parent' => [ 'type' => 'integer', 'minimum' => 0 ] ], [ 'taxonomy' ] ),
			'g2rd_delete-term'      => McpRestBridge::define( 'Permanently deletes a term (requires confirmation).', 'editor', 'manage_categories', [ 'taxonomy' => $string, 'id' => $id ], [ 'taxonomy', 'id' ] ),
			'g2rd_save-menu'        => McpRestBridge::define( 'Creates a classic menu, or renames it and sets its theme locations when "id" is given (requires confirmation).', 'editor', 'edit_theme_options', [ 'id' => $id, 'name' => $string, 'locations' => [ 'type' => 'array', 'items' => $string ] ] ),
			'g2rd_add-menu-item'    => McpRestBridge::define( 'Adds an item to a classic menu: either a "post_id" or a "url" with a "title" (requires confirmation).', 'editor', 'edit_theme_options', [ 'menu_id' => $id, 'title' => $string, 'url' => $string, 'post_id' => $id, 'parent' => [ 'type' => 'integer', 'minimum' => 0 ], 'position' => $id ], [ 'menu_id' ] ),
			'g2rd_delete-menu-item' => McpRestBridge::define( 'Permanently removes an item from a classic menu (requires confirmation).', 'editor', 'edit_theme_options', [ 'item_id' => $id ], [ 'item_id' ] ),
		] );
	}

	/** @return bool Fonctions du cœur de WordPress. */
	public static function is_available(): bool {
		return true;
	}

	/**
	 * @param string               $name    Outil.
	 * @param array<string, mixed> $args    Arguments.
	 * @param int                  $user_id Propriétaire.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	public static function read( string $name, array $args, int $user_id ): array {
		return McpRestBridge::as_user(
			$user_id,
			(string) ( self::read_tools()[ $name ]['wp_capability'] ?? 'do_not_allow' ),
			static function () use ( $name, $args ): array {
				if ( 'g2rd_list-roles' === $name ) {
					$roles = [];
					foreach ( \wp_roles()->roles as $slug => $role ) {
						$roles[] = [
							'role'         => (string) $slug,
							'name'         => (string) $role['name'],
							'capabilities' => \array_keys( \array_filter( (array) $role['capabilities'] ) ),
						];
					}
					return McpRestBridge::success( $roles );
				}

				$result = McpRestBridge::call(
					'GET',
					self::term_route( $args ),
					[
						'per_page' => 100,
						'page'     => \max( 1, \absint( $args['page'] ?? 1 ) ),
						'search'   => \sanitize_text_field( (string) ( $args['search'] ?? '' ) ),
					]
				);
				if ( '' !== $result['error'] ) {
					return $result;
				}
				$fields = \array_flip( [ 'id', 'name', 'slug', 'parent', 'count', 'description' ] );

				return McpRestBridge::success( \array_map( static fn( $term ): array => \array_intersect_key( (array) $term, $fields ), (array) $result['data'] ) );
			}
		);
	}

	/**
	 * @param string               $name Outil d'écriture.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Message d'erreur, vide si la demande peut être mise en file.
	 */
	public static function validate( string $name, array $args ): string {
		if ( \in_array( $name, [ 'g2rd_save-term', 'g2rd_delete-term' ], true ) && '' === self::term_route( $args ) ) {
			return 'Unknown or private taxonomy.';
		}
		if ( \in_array( $name, [ 'g2rd_save-term', 'g2rd_delete-term' ], true ) ) {
			$taxonomy = \get_taxonomy( \sanitize_key( (string) ( $args['taxonomy'] ?? '' ) ) );
			$types    = (array) $taxonomy->object_type;
			// Catégories et étiquettes restent celles du cœur, même partagées avec une extension.
			if ( ! $taxonomy->_builtin && ( [] === $types || [] !== \array_diff( $types, self::WRITABLE_POST_TYPES ) ) ) {
				return 'This taxonomy belongs to a plugin: it cannot be changed here.';
			}
		}
		if ( 'g2rd_save-term' === $name && empty( $args['id'] ) && '' === \trim( (string) ( $args['name'] ?? '' ) ) ) {
			return 'A new term needs a "name".';
		}
		if ( 'g2rd_save-menu' === $name ) {
			if ( empty( $args['id'] ) && '' === \trim( (string) ( $args['name'] ?? '' ) ) ) {
				return 'A new menu needs a "name".';
			}
			if ( [] !== \array_diff( (array) ( $args['locations'] ?? [] ), \array_keys( \get_registered_nav_menus() ) ) ) {
				return 'Unknown menu location.';
			}
		}
		if ( 'g2rd_add-menu-item' === $name && ! empty( $args['post_id'] ) && 'publish' !== \get_post_status( \absint( $args['post_id'] ) ) ) {
			return 'Only published content can be added to a menu.';
		}
		if ( 'g2rd_add-menu-item' === $name && empty( $args['post_id'] ) ) {
			$url = (string) ( $args['url'] ?? '' );
			if ( '' === $url || '' === \trim( (string) ( $args['title'] ?? '' ) ) ) {
				return 'Provide "post_id", or "url" and "title".';
			}
			if ( \esc_url_raw( $url, [ 'http', 'https', 'mailto', 'tel' ] ) !== $url ) {
				return 'This URL is not allowed.';
			}
		}

		return '';
	}

	/**
	 * Exécute une écriture confirmée, sous le compte déjà positionné par la file.
	 *
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, error: string}
	 */
	public static function execute( string $name, array $args ): array {
		$error = self::validate( $name, $args );
		if ( '' !== $error ) {
			return [
				'ok'    => false,
				'error' => $error,
			];
		}

		switch ( $name ) {
			case 'g2rd_save-term':
				$body = [];
				foreach ( [ 'name', 'slug', 'description' ] as $field ) {
					if ( isset( $args[ $field ] ) ) {
						$body[ $field ] = \sanitize_text_field( (string) $args[ $field ] );
					}
				}
				if ( isset( $args['parent'] ) ) {
					$body['parent'] = \absint( $args['parent'] );
				}
				$suffix = empty( $args['id'] ) ? '' : '/' . \absint( $args['id'] );
				$result = McpRestBridge::call( 'POST', self::term_route( $args ) . $suffix, $body );
				break;
			case 'g2rd_delete-term':
				$result = McpRestBridge::call( 'DELETE', self::term_route( $args ) . '/' . \absint( $args['id'] ?? 0 ), [ 'force' => true ] );
				break;
			case 'g2rd_save-menu':
				$body = [];
				if ( isset( $args['name'] ) ) {
					$body['name'] = \sanitize_text_field( (string) $args['name'] );
				}
				if ( isset( $args['locations'] ) ) {
					$body['locations'] = \array_values( (array) $args['locations'] );
				}
				$result = McpRestBridge::call( 'POST', '/wp/v2/menus' . ( empty( $args['id'] ) ? '' : '/' . \absint( $args['id'] ) ), $body );
				break;
			case 'g2rd_add-menu-item':
				$body = [
					'menus'      => \absint( $args['menu_id'] ?? 0 ),
					'status'     => 'publish',
					'parent'     => \absint( $args['parent'] ?? 0 ),
					'menu_order' => \max( 1, \absint( $args['position'] ?? 1 ) ),
				];
				if ( isset( $args['title'] ) ) {
					$body['title'] = \sanitize_text_field( (string) $args['title'] );
				}
				$post_id = \absint( $args['post_id'] ?? 0 );
				$body   += $post_id
					? [
						'type'      => 'post_type',
						'object'    => (string) \get_post_type( $post_id ),
						'object_id' => $post_id,
					]
					: [
						'type' => 'custom',
						'url'  => (string) $args['url'],
					];
				$result  = McpRestBridge::call( 'POST', '/wp/v2/menu-items', $body );
				break;
			case 'g2rd_delete-menu-item':
				$result = McpRestBridge::call( 'DELETE', '/wp/v2/menu-items/' . \absint( $args['item_id'] ?? 0 ), [ 'force' => true ] );
				break;
			default:
				$result = McpRestBridge::failure( 'Unknown tool.' );
		}

		return [
			'ok'    => $result['ok'],
			'error' => $result['error'],
		];
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Récapitulatif pour l'e-mail et la page de confirmation, cible nommée.
	 */
	public static function describe( string $name, array $args ): string {
		$lines = [ McpSiteEditor::describe( $name, $args ) ];
		if ( 'g2rd_delete-term' === $name ) {
			$term    = \get_term( \absint( $args['id'] ?? 0 ), (string) ( $args['taxonomy'] ?? '' ) );
			$lines[] = 'Terme supprimé : ' . ( $term instanceof \WP_Term ? $term->name : 'introuvable' );
		}
		if ( 'g2rd_delete-menu-item' === $name ) {
			$lines[] = 'Élément retiré : ' . \get_the_title( \absint( $args['item_id'] ?? 0 ) );
		}

		return \implode( "\n", $lines );
	}

	/**
	 * @param array<string, mixed> $args Arguments.
	 * @return string Route REST de la taxonomie, vide si elle n'est pas publique.
	 */
	private static function term_route( array $args ): string {
		$taxonomy = \get_taxonomy( \sanitize_key( (string) ( $args['taxonomy'] ?? '' ) ) );

		return $taxonomy && $taxonomy->public && $taxonomy->show_in_rest ? (string) \rest_get_route_for_taxonomy_items( $taxonomy->name ) : '';
	}
}
