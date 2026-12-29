<?php
/**
 * MCP — éditeur de site (blocs, compositions, modèles, styles globaux, navigations),
 * révisions, corbeille et commentaires.
 *
 * Les lectures et écritures du site passent par l'API REST de WordPress, sous le compte
 * du propriétaire du jeton : ses capacités sont vérifiées par le cœur. Les écritures
 * suivent le contrat des adaptateurs (file de confirmation).
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Full Site Editing and content history tools.
 */
class McpSiteEditor {

	/** Balises qui exécutent ou chargent du code. */
	private const FORBIDDEN_TAGS = [ 'SCRIPT', 'IFRAME', 'OBJECT', 'EMBED', 'APPLET', 'BASE', 'META', 'LINK', 'FRAME', 'FRAMESET', 'PORTAL', 'ANIMATE', 'SET' ];

	/** Types de contenu gérés par « content-block » et leur route REST. */
	private const CONTENT_BLOCKS = [
		'wp_block'      => '/wp/v2/blocks',
		'wp_navigation' => '/wp/v2/navigation',
	];

	private const TEMPLATE_ROUTES = [
		'wp_template'      => '/wp/v2/templates',
		'wp_template_part' => '/wp/v2/template-parts',
	];

	/** @return array<string, array<string, mixed>> Lectures et écritures. */
	public static function tools(): array {
		return self::read_tools() + self::write_tools();
	}

	/** @return array<string, array<string, mixed>> */
	public static function read_tools(): array {
		return McpRestBridge::named( [
			'g2rd_list-block-types'    => McpRestBridge::define( 'Lists registered blocks (core, G2RD, child theme, plugins) with their attributes.', 'read_only', 'edit_posts', [ 'namespace' => [ 'type' => 'string', 'description' => 'Filter, e.g. "g2rd".' ] ] ),
			'g2rd_validate-blocks'     => McpRestBridge::define( 'Parses block markup and reports unknown blocks and forbidden HTML. Writes nothing.', 'read_only', 'edit_posts', [ 'content' => [ 'type' => 'string' ] ], [ 'content' ] ),
			'g2rd_list-patterns'       => McpRestBridge::define( 'Lists block patterns. Pass "name" to get one pattern with its content.', 'read_only', 'edit_posts', [ 'name' => [ 'type' => 'string' ] ] ),
			'g2rd_list-templates'      => McpRestBridge::define( 'Lists site editor templates or template parts.', 'read_only', 'edit_theme_options', [ 'type' => McpRestBridge::enum( \array_keys( self::TEMPLATE_ROUTES ) ) ], [ 'type' ] ),
			'g2rd_get-template'        => McpRestBridge::define( 'Returns the block markup of one template or template part.', 'read_only', 'edit_theme_options', [ 'type' => McpRestBridge::enum( \array_keys( self::TEMPLATE_ROUTES ) ), 'id' => [ 'type' => 'string', 'description' => 'theme//slug' ] ], [ 'type', 'id' ] ),
			'g2rd_get-global-styles'   => McpRestBridge::define( 'Returns the user global styles and settings, and the style variations of the theme.', 'read_only', 'edit_theme_options', [] ),
			'g2rd_list-content-blocks' => McpRestBridge::define( 'Lists reusable blocks or navigation menus. Pass "id" to get one with its content.', 'read_only', 'edit_posts', [ 'type' => McpRestBridge::enum( \array_keys( self::CONTENT_BLOCKS ) ), 'id' => [ 'type' => 'integer', 'minimum' => 1 ] ], [ 'type' ] ),
			'g2rd_list-revisions'      => McpRestBridge::define( 'Lists the revisions of a post or page.', 'read_only', 'edit_posts', [ 'post_id' => [ 'type' => 'integer', 'minimum' => 1 ] ], [ 'post_id' ] ),
			'g2rd_list-comments'       => McpRestBridge::define( 'Lists comments without e-mail or IP addresses.', 'read_only', 'moderate_comments', [ 'post_id' => [ 'type' => 'integer', 'minimum' => 1 ], 'status' => McpRestBridge::enum( [ 'hold', 'approve', 'spam', 'trash', 'all' ] ) ] ),
		] );
	}

	/** @return array<string, array<string, mixed>> */
	public static function write_tools(): array {
		$type    = McpRestBridge::enum( \array_keys( self::TEMPLATE_ROUTES ) );
		$string  = [ 'type' => 'string' ];
		$id      = [ 'type' => 'integer', 'minimum' => 1 ];

		return McpRestBridge::named( [
			'g2rd_update-template'      => McpRestBridge::define( 'Customises a template or template part (requires confirmation).', 'editor', 'edit_theme_options', [ 'type' => $type, 'id' => $string, 'content' => $string, 'title' => $string ], [ 'type', 'id', 'content' ] ),
			'g2rd_reset-template'       => McpRestBridge::define( 'Removes the customisation of a template: the theme file applies again (requires confirmation).', 'editor', 'edit_theme_options', [ 'type' => $type, 'id' => $string ], [ 'type', 'id' ] ),
			'g2rd_save-content-block'   => McpRestBridge::define( 'Creates or updates a reusable block or a navigation menu (requires confirmation).', 'editor', 'edit_posts', [ 'type' => McpRestBridge::enum( \array_keys( self::CONTENT_BLOCKS ) ), 'id' => $id, 'title' => $string, 'content' => $string ], [ 'type', 'title', 'content' ] ),
			'g2rd_update-global-styles' => McpRestBridge::define( 'Merges styles and settings into the user global styles. Custom CSS is refused (requires confirmation).', 'editor', 'edit_theme_options', [ 'styles' => [ 'type' => 'object' ], 'settings' => [ 'type' => 'object' ] ] ),
			'g2rd_restore-revision'     => McpRestBridge::define( 'Restores a revision of a post or page (requires confirmation).', 'editor', 'edit_posts', [ 'revision_id' => $id ], [ 'revision_id' ] ),
			'g2rd_restore-post'         => McpRestBridge::define( 'Restores a post or page from the trash, as a draft (requires confirmation).', 'editor', 'delete_posts', [ 'post_id' => $id ], [ 'post_id' ] ),
			'g2rd_moderate-comment'     => McpRestBridge::define( 'Approves, holds, marks as spam or trashes a comment (requires confirmation).', 'editor', 'moderate_comments', [ 'comment_id' => $id, 'status' => McpRestBridge::enum( [ 'approve', 'hold', 'spam', 'trash' ] ) ], [ 'comment_id', 'status' ] ),
		] );
	}

	/** @return bool L'éditeur de site fait partie de WordPress. */
	public static function is_available(): bool {
		return true;
	}

	/**
	 * Exécute une lecture sous le compte du propriétaire du jeton.
	 *
	 * @param string               $name    Outil.
	 * @param array<string, mixed> $args    Arguments.
	 * @param int                  $user_id Propriétaire.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	public static function read( string $name, array $args, int $user_id ): array {
		return McpRestBridge::as_user(
			$user_id,
			(string) ( self::read_tools()[ $name ]['wp_capability'] ?? 'do_not_allow' ),
			static fn(): array => self::read_as_current_user( $name, $args )
		);
	}

	/**
	 * @param string               $name Outil d'écriture.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Message d'erreur, vide si la demande peut être mise en file.
	 */
	public static function validate( string $name, array $args ): string {
		if ( \in_array( $name, [ 'g2rd_update-template', 'g2rd_save-content-block' ], true ) ) {
			$report = self::inspect( (string) ( $args['content'] ?? '' ) );
			if ( [] !== $report['forbidden'] ) {
				return 'Forbidden HTML in content: ' . \implode( ', ', $report['forbidden'] );
			}
		}
		if ( 'g2rd_update-global-styles' === $name ) {
			if ( empty( $args['styles'] ) && empty( $args['settings'] ) ) {
				return 'Provide "styles" or "settings".';
			}
			if ( self::has_unsafe_style( [ $args['styles'] ?? [], $args['settings'] ?? [] ] ) ) {
				return 'Custom CSS and values containing markup or CSS blocks are refused.';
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
			case 'g2rd_update-template':
				$body = [ 'content' => (string) $args['content'] ] + ( isset( $args['title'] ) ? [ 'title' => \sanitize_text_field( (string) $args['title'] ) ] : [] );
				return self::outcome( McpRestBridge::call( 'POST', self::template_route( $args ), $body ) );
			case 'g2rd_reset-template':
				return self::outcome( McpRestBridge::call( 'DELETE', self::template_route( $args ), [ 'force' => true ] ) );
			case 'g2rd_save-content-block':
				$route = self::CONTENT_BLOCKS[ (string) $args['type'] ] . ( empty( $args['id'] ) ? '' : '/' . \absint( $args['id'] ) );
				return self::outcome(
					McpRestBridge::call(
						'POST',
						$route,
						[
							'title'   => \sanitize_text_field( (string) $args['title'] ),
							'content' => (string) $args['content'],
							'status'  => 'publish',
						]
					)
				);
			case 'g2rd_update-global-styles':
				return self::update_global_styles( $args );
			case 'g2rd_restore-revision':
				$revision = \wp_get_post_revision( \absint( $args['revision_id'] ?? 0 ) );
				$post     = $revision ? self::editable_content( (int) $revision->post_parent ) : null;
				return self::done( null !== $post && \wp_restore_post_revision( $revision->ID ), 'Revision not found or not allowed.' );
			case 'g2rd_restore-post':
				$id   = \absint( $args['post_id'] ?? 0 );
				$post = self::editable_content( $id );
				return self::done( null !== $post && 'trash' === $post->post_status && \current_user_can( 'delete_post', $id ) && (bool) \wp_untrash_post( $id ), 'Post not in the trash or not allowed.' );
			case 'g2rd_moderate-comment':
				$id = \absint( $args['comment_id'] ?? 0 );
				return self::done( \current_user_can( 'moderate_comments' ) && \current_user_can( 'edit_comment', $id ) && true === \wp_set_comment_status( $id, (string) $args['status'] ), 'Comment not found or not allowed.' );
		}

		return [
			'ok'    => false,
			'error' => 'Unknown tool.',
		];
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Récapitulatif pour l'e-mail et la page de confirmation.
	 */
	public static function describe( string $name, array $args ): string {
		$lines = [ 'Outil : ' . $name ];
		foreach ( $args as $key => $value ) {
			$text    = \is_scalar( $value ) ? (string) $value : (string) \wp_json_encode( $value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES );
			$lines[] = $key . ' : ' . ( \strlen( $text ) > 600 ? \mb_substr( $text, 0, 600 ) . ' […] (' . \strlen( $text ) . ' octets)' : $text );
		}

		return \implode( "\n", $lines );
	}

	/**
	 * HTML exécutable (refusé à l'écriture), attributs de blocs compris, et blocs inconnus
	 * (signalés seulement : une extension absente ne doit pas figer un modèle). Le contenu n'est pas
	 * filtré par kses : son filtre CSS retire clamp() et color-mix() des modèles du thème.
	 *
	 * @param string $content Balisage de blocs.
	 * @return array{blocks: int, unknown_blocks: array<int, string>, forbidden: array<int, string>}
	 */
	public static function inspect( string $content ): array {
		$count    = 0;
		$unknown  = [];
		$found    = self::forbidden_in( $content );
		$registry = \WP_Block_Type_Registry::get_instance();
		$queue    = \parse_blocks( $content );
		// Le balisage tel que le rendu l'assemble, délimiteurs de blocs retirés.
		$found = \array_merge( $found, self::forbidden_in( self::static_markup( $queue ) ) );

		while ( [] !== $queue ) {
			$block = \array_pop( $queue );
			$queue = \array_merge( $queue, $block['innerBlocks'] ?? [] );
			// Un délimiteur placé dans une balise y injecte la sortie du bloc : chaque morceau de
			// HTML doit être complet à lui seul.
			foreach ( \array_filter( (array) ( $block['innerContent'] ?? [] ), 'is_string' ) as $chunk ) {
				$found = \array_merge( $found, self::forbidden_in( $chunk ) );
			}
			if ( null === $block['blockName'] ) {
				continue;
			}
			++$count;
			if ( ! $registry->is_registered( $block['blockName'] ) ) {
				$unknown[] = (string) $block['blockName'];
			}
			// Les attributs sont en JSON dans un commentaire : l'analyse du HTML ne les voit pas.
			$attributes = (array) ( $block['attrs'] ?? [] );
			\array_walk_recursive(
				$attributes,
				static function ( $value ) use ( &$found ): void {
					if ( \is_string( $value ) ) {
						$found = \array_merge( $found, self::forbidden_in( $value ) );
						if ( self::is_script_url( $value ) ) {
							$found[] = 'javascript: URL';
						}
					}
				}
			);
		}

		return [
			'blocks'         => $count,
			'unknown_blocks' => \array_values( \array_unique( $unknown ) ),
			'forbidden'      => \array_values( \array_unique( $found ) ),
		];
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks Blocs analysés.
	 * @return string HTML statique des blocs, dans l'ordre où `do_blocks()` l'écrit.
	 */
	private static function static_markup( array $blocks ): string {
		$html = '';
		foreach ( $blocks as $block ) {
			$inner = 0;
			foreach ( (array) ( $block['innerContent'] ?? [] ) as $chunk ) {
				$html .= \is_string( $chunk ) ? $chunk : self::static_markup( [ $block['innerBlocks'][ $inner++ ] ] );
			}
		}

		return $html;
	}

	/**
	 * Le rendu retire commentaires et codes courts, puis remplace « ]]> » : autant de façons de
	 * recoller une balise que l'analyse du texte brut ne voit pas.
	 *
	 * @param string $html Fragment.
	 * @return array<int, string> Fragments à analyser.
	 */
	private static function render_variants( string $html ): array {
		// phpcs:ignore PHPCS_SecurityAudit.BadFunctions.PregReplace.PregReplaceWeird -- motif constant, sans /e.
		$plain = (string) \preg_replace( '#<!--.*?-->#s', '', $html );
		do {
			$before = $plain;
			// phpcs:ignore PHPCS_SecurityAudit.BadFunctions.PregReplace.PregReplaceWeird -- motif constant, sans /e.
			$plain  = (string) \preg_replace( '#\[(?:"[^"]*"|\'[^\']*\'|[^\[\]"\'])*+\]#', '', $before );
		} while ( $plain !== $before );

		// phpcs:ignore PHPCS_SecurityAudit.BadFunctions.PregReplace.PregReplaceWeird -- motif constant, sans /e.
		return \array_values( \array_unique( [ $html, (string) \preg_replace( '#<!--.*?-->#s', '', $html ), $plain ] ) );
	}

	/**
	 * @param string $html Fragment.
	 * @return array<int, string> Constructions refusées.
	 */
	private static function forbidden_in( string $html ): array {
		$found = false !== \strpos( $html, '<?' ) ? [ 'PHP or processing instruction' ] : [];
		// Le navigateur lit une section CDATA là où l'analyseur voit un commentaire.
		if ( false !== \strpos( $html, ']]>' ) || false !== \stripos( $html, '<![CDATA[' ) ) {
			$found[] = 'CDATA sequence';
		}
		if ( 1 === \preg_match( '#<[<\[]#', $html ) ) {
			$found[] = 'markup joined at render';
		}
		foreach ( self::render_variants( $html ) as $variant ) {
			// Dans <svg> ou <math>, le navigateur lit comme du HTML le contenu de <style> ou <title>,
			// que l'analyseur prend pour du texte : seconde passe avec ces balises neutralisées.
			// phpcs:ignore PHPCS_SecurityAudit.BadFunctions.PregReplace.PregReplaceWeird -- motif constant, sans /e.
			$unwrapped = (string) \preg_replace( '#<(/?)(style|title|textarea|xmp|noembed|noframes|noscript|plaintext)\b#i', '<$1x-$2', $variant );
			$found     = \array_merge( $found, self::forbidden_tags( $variant ), $unwrapped === $variant ? [] : self::forbidden_tags( $unwrapped ) );
		}

		return $found;
	}

	/**
	 * @param string $html Fragment.
	 * @return array<int, string> Balises et attributs refusés.
	 */
	private static function forbidden_tags( string $html ): array {
		$found = [];
		$tags  = new \WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag() ) {
			$tag = (string) $tags->get_tag();
			if ( \in_array( $tag, self::FORBIDDEN_TAGS, true ) ) {
				$found[] = '<' . \strtolower( $tag ) . '>';
			}
			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $attribute ) {
				if ( \str_starts_with( $attribute, 'on' ) || 'srcdoc' === $attribute ) {
					$found[] = $attribute . ' attribute';
				} elseif ( self::is_script_url( (string) $tags->get_attribute( $attribute ) ) ) {
					$found[] = 'javascript: URL';
				}
			}
		}

		// Une balise non fermée n'est pas rendue par l'analyseur, mais le navigateur, lui, la lit
		// avec la suite de la page.
		if ( $tags->paused_at_incomplete_token() ) {
			$found[] = 'incomplete HTML';
		}

		return $found;
	}

	/** @return bool True pour une URL qui exécute du code, espaces et contrôles ignorés. */
	private static function is_script_url( string $value ): bool {
		return 1 === \preg_match( '#^(javascript:|vbscript:|data:text/html)#i', (string) \preg_replace( '/[\x00-\x20]+/', '', $value ) );
	}

	/**
	 * @param mixed $value Styles ou réglages proposés.
	 * @return bool True pour du CSS libre ou une valeur capable de sortir de sa déclaration.
	 */
	private static function has_unsafe_style( mixed $value ): bool {
		if ( \is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( 'css' === $key || self::has_unsafe_style( $item ) ) {
					return true;
				}
			}

			return false;
		}

		return \is_string( $value ) && 1 === \preg_match( '#[<>{}\\\\]|javascript:|expression\s*\(|@import#i', $value );
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	private static function read_as_current_user( string $name, array $args ): array {
		switch ( $name ) {
			case 'g2rd_list-block-types':
				$namespace = \sanitize_key( (string) ( $args['namespace'] ?? '' ) );
				$blocks    = [];
				foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $type ) {
					if ( '' === $namespace || \str_starts_with( $type->name, $namespace . '/' ) ) {
						$blocks[] = [
							'name'       => $type->name,
							'title'      => (string) $type->title,
							// Sans filtre, seuls les noms : la liste complète dépasse la réponse utile.
							'attributes' => '' === $namespace ? \array_keys( (array) $type->attributes ) : (array) $type->attributes,
							'dynamic'    => $type->is_dynamic(),
						];
					}
				}
				return McpRestBridge::success( $blocks );
			case 'g2rd_validate-blocks':
				return McpRestBridge::success( self::inspect( (string) ( $args['content'] ?? '' ) ) );
			case 'g2rd_list-patterns':
				$wanted = (string) ( $args['name'] ?? '' );
				$result = McpRestBridge::call( 'GET', '/wp/v2/block-patterns/patterns' );
				if ( '' !== $result['error'] ) {
					return $result;
				}
				$patterns = [];
				foreach ( (array) $result['data'] as $pattern ) {
					if ( '' === $wanted ) {
						$patterns[] = \array_intersect_key( $pattern, \array_flip( [ 'name', 'title', 'categories' ] ) );
					} elseif ( $wanted === $pattern['name'] ) {
						return McpRestBridge::success( $pattern );
					}
				}
				return '' === $wanted ? McpRestBridge::success( $patterns ) : McpRestBridge::failure( 'Pattern not found.' );
			case 'g2rd_list-templates':
				$result = McpRestBridge::call( 'GET', self::TEMPLATE_ROUTES[ $args['type'] ?? '' ] ?? '' );
				return '' === $result['error']
					? McpRestBridge::success( \array_map( static fn( array $t ): array => self::template_summary( $t ), (array) $result['data'] ) )
					: $result;
			case 'g2rd_get-template':
				$result = McpRestBridge::call( 'GET', self::template_route( $args ), [ 'context' => 'edit' ] );
				return '' === $result['error']
					? McpRestBridge::success( self::template_summary( (array) $result['data'] ) + [ 'content' => (string) ( $result['data']['content']['raw'] ?? '' ) ] )
					: $result;
			case 'g2rd_get-global-styles':
				$current = McpRestBridge::call( 'GET', '/wp/v2/global-styles/' . \WP_Theme_JSON_Resolver::get_user_global_styles_post_id(), [ 'context' => 'edit' ] );
				if ( '' !== $current['error'] ) {
					return $current;
				}
				return McpRestBridge::success(
					[
						'styles'     => $current['data']['styles'] ?? [],
						'settings'   => $current['data']['settings'] ?? [],
						'variations' => \array_column( \WP_Theme_JSON_Resolver::get_style_variations(), 'title' ),
					]
				);
			case 'g2rd_list-content-blocks':
				$route  = self::CONTENT_BLOCKS[ $args['type'] ?? '' ] ?? '';
				$id     = \absint( $args['id'] ?? 0 );
				$result = McpRestBridge::call( 'GET', $route . ( $id ? '/' . $id : '' ), [ 'context' => 'edit' ] + ( $id ? [] : [ 'per_page' => 100 ] ) );
				if ( '' !== $result['error'] ) {
					return $result;
				}
				$summary = static fn( array $b ): array => [
					'id'     => (int) $b['id'],
					'title'  => (string) ( $b['title']['raw'] ?? '' ),
					'status' => (string) ( $b['status'] ?? '' ),
				];
				return McpRestBridge::success(
					$id
						? $summary( $result['data'] ) + [ 'content' => (string) ( $result['data']['content']['raw'] ?? '' ) ]
						: \array_map( $summary, (array) $result['data'] )
				);
			case 'g2rd_list-revisions':
				$post = self::editable_content( \absint( $args['post_id'] ?? 0 ) );
				if ( null === $post ) {
					return McpRestBridge::failure( 'Post not found or not allowed.' );
				}
				return McpRestBridge::success(
					\array_values(
						\array_map(
							static fn( $r ): array => [
								'revision_id' => (int) $r->ID,
								'date_gmt'    => (string) $r->post_modified_gmt,
								'author'      => (string) \get_the_author_meta( 'display_name', (int) $r->post_author ),
								'title'       => (string) $r->post_title,
							],
							\wp_get_post_revisions( $post->ID, [ 'posts_per_page' => 30 ] )
						)
					)
				);
			case 'g2rd_list-comments':
				$comments = \get_comments(
					[
						'post_id' => \absint( $args['post_id'] ?? 0 ),
						'status'  => (string) ( $args['status'] ?? 'all' ),
						'number'  => 50,
					]
				);
				return McpRestBridge::success(
					\array_map(
						static fn( $c ): array => [
							'comment_id' => (int) $c->comment_ID,
							'post_id'    => (int) $c->comment_post_ID,
							'status'     => (string) \wp_get_comment_status( $c ),
							'author'     => (string) $c->comment_author,
							'date_gmt'   => (string) $c->comment_date_gmt,
							'content'    => \wp_html_excerpt( (string) $c->comment_content, 500, '…' ),
						],
						(array) $comments
					)
				);
		}

		return McpRestBridge::failure( 'Unknown tool.' );
	}

	/**
	 * @param int $post_id Identifiant.
	 * @return \WP_Post|null Contenu public que l'utilisateur courant peut modifier.
	 */
	private static function editable_content( int $post_id ): ?object {
		$post = $post_id > 0 ? \get_post( $post_id ) : null;

		return $post && \in_array( $post->post_type, \get_post_types( [ 'public' => true ] ), true ) && \current_user_can( 'edit_post', $post_id ) ? $post : null;
	}

	/** @param array<string, mixed> $template Modèle rendu par REST. */
	private static function template_summary( array $template ): array {
		return [
			'id'     => (string) ( $template['id'] ?? '' ),
			'title'  => (string) ( $template['title']['rendered'] ?? $template['title']['raw'] ?? '' ),
			'source' => (string) ( $template['source'] ?? '' ),
			'area'   => (string) ( $template['area'] ?? '' ),
		];
	}

	/**
	 * @param array<string, mixed> $args « type » et « id » (theme//slug).
	 * @return string Route, vide pour un identifiant mal formé.
	 */
	private static function template_route( array $args ): string {
		$id   = (string) ( $args['id'] ?? '' );
		$base = self::TEMPLATE_ROUTES[ $args['type'] ?? '' ] ?? '';

		return '' !== $base && 1 === \preg_match( '#^[A-Za-z0-9_.-]+//[A-Za-z0-9_-]+$#', $id ) ? $base . '/' . $id : '';
	}

	/** @param array<string, mixed> $args « styles » et « settings ». */
	private static function update_global_styles( array $args ): array {
		$route   = '/wp/v2/global-styles/' . \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		$current = McpRestBridge::call( 'GET', $route, [ 'context' => 'edit' ] );
		if ( '' !== $current['error'] ) {
			return self::outcome( $current );
		}

		$body = [];
		foreach ( [ 'styles', 'settings' ] as $part ) {
			if ( ! empty( $args[ $part ] ) ) {
				$body[ $part ] = self::merge_styles( (array) ( $current['data'][ $part ] ?? [] ), (array) $args[ $part ] );
			}
		}

		return self::outcome( McpRestBridge::call( 'POST', $route, $body ) );
	}

	/** Fusion clé par clé ; une liste (palette, polices) est remplacée en entier. */
	private static function merge_styles( array $current, array $new ): array {
		foreach ( $new as $key => $value ) {
			$current[ $key ] = \is_array( $value ) && ! \array_is_list( $value ) && \is_array( $current[ $key ] ?? null )
				? self::merge_styles( $current[ $key ], $value )
				: $value;
		}

		return $current;
	}

	/** @param array{ok: bool, data: mixed, error: string} $result */
	private static function outcome( array $result ): array {
		return [
			'ok'    => $result['ok'],
			'error' => $result['error'],
		];
	}

	/** @return array{ok: bool, error: string} */
	private static function done( bool $ok, string $error ): array {
		return [
			'ok'    => $ok,
			'error' => $ok ? '' : $error,
		];
	}
}
