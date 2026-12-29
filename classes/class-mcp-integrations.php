<?php
/**
 * MCP — découverte du site et lectures des extensions complémentaires, par leurs API publiques.
 *
 * Un outil d'extension n'existe que si la fonction qu'il appelle existe. Aucune écriture ici.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Discovery tools and read-only adapters for complementary plugins.
 */
class McpIntegrations {

	/** Extensions reconnues : nom => [ constante ou fonction ou classe témoin, constante de version ]. */
	private const KNOWN = [
		'woocommerce'       => [ 'WC_VERSION', 'WC_VERSION' ],
		'fluentcart'        => [ 'FLUENTCART_VERSION', 'FLUENTCART_VERSION' ],
		'fluentforms'       => [ 'FLUENTFORM_VERSION', 'FLUENTFORM_VERSION' ],
		'fluentcommunity'   => [ 'FLUENT_COMMUNITY_PLUGIN_VERSION', 'FLUENT_COMMUNITY_PLUGIN_VERSION' ],
		'fluentcrm'         => [ 'FLUENTCRM', 'FLUENTCRM_PLUGIN_VERSION' ],
		'acf'               => [ 'get_field_objects', 'ACF_VERSION' ],
		'polylang'          => [ 'pll_languages_list', 'POLYLANG_VERSION' ],
		'wpml'              => [ 'ICL_SITEPRESS_VERSION', 'ICL_SITEPRESS_VERSION' ],
		'the-events-calendar' => [ 'tribe_get_events', '' ],
		'action-scheduler'  => [ 'as_enqueue_async_action', '' ],
		'yoast'             => [ 'WPSEO_VERSION', 'WPSEO_VERSION' ],
		'rank-math'         => [ 'RANK_MATH_VERSION', 'RANK_MATH_VERSION' ],
		'seopress'          => [ 'SEOPRESS_VERSION', 'SEOPRESS_VERSION' ],
		'wp-rocket'         => [ 'WP_ROCKET_VERSION', 'WP_ROCKET_VERSION' ],
		'litespeed-cache'   => [ 'LSCWP_V', 'LSCWP_V' ],
		'secupress'         => [ 'SECUPRESS_VERSION', 'SECUPRESS_VERSION' ],
		'imagify'           => [ 'IMAGIFY_VERSION', 'IMAGIFY_VERSION' ],
		'ultimate-member'   => [ 'UM_VERSION', 'UM_VERSION' ],
	];

	/** Champs ACF dont la valeur ne sort jamais. */
	private const SECRET_FIELD_TYPES = [ 'password' ];

	/** @return array<string, array<string, mixed>> Outils disponibles sur ce site. */
	public static function tools(): array {
		$none = [];
		$post = [ 'post_id' => [ 'type' => 'integer', 'minimum' => 1 ] ];

		$tools = [
			'g2rd_list-integrations'   => McpRestBridge::define( 'Lists the supported plugins that are active, with their version.', 'read_only', 'manage_options', $none ),
			'g2rd_get-capabilities'    => McpRestBridge::define( 'Returns the scope, permissions and usable tools of the current token.', 'read_only', 'edit_posts', $none ),
			'g2rd_get-environment'     => McpRestBridge::define( 'Returns WordPress, PHP and database versions and the environment type.', 'read_only', 'manage_options', $none ),
			'g2rd_get-diagnostics'     => McpRestBridge::define( 'Fixed health figures: database size, autoloaded options, transients, revisions, cron backlog, PHP limits. No content, path or query.', 'read_only', 'manage_options', $none ),
			'g2rd_get-security-status' => McpRestBridge::define( 'Returns the emergency lock level, transport security and audit log integrity.', 'read_only', 'manage_options', $none ),
		];

		if ( \function_exists( 'get_field_objects' ) ) {
			$tools['g2rd_get-acf-fields'] = McpRestBridge::define( 'Returns the ACF fields of a post you may edit. Password fields are withheld.', 'read_only', 'edit_posts', $post, [ 'post_id' ] );
		}
		if ( \function_exists( 'pll_languages_list' ) || \defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$tools['g2rd_get-translations'] = McpRestBridge::define( 'Lists the site languages and, with post_id, the translations of a post (Polylang or WPML).', 'read_only', 'edit_posts', $post );
		}
		if ( \function_exists( 'tribe_get_events' ) ) {
			$tools['g2rd_list-events'] = McpRestBridge::define( 'Lists the next 20 published events (The Events Calendar).', 'read_only', 'edit_posts', $none );
		}
		if ( \class_exists( '\ActionScheduler_Store' ) ) {
			$tools['g2rd_get-scheduled-actions'] = McpRestBridge::define( 'Counts Action Scheduler actions by status.', 'read_only', 'manage_options', $none );
		}

		return McpRestBridge::named( $tools );
	}

	/**
	 * @param string               $name      Outil.
	 * @param array<string, mixed> $args      Arguments.
	 * @param array<string, mixed> $gate      Résultat du contrôle d'accès.
	 * @param McpAbilities         $abilities Registre.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	public static function run( string $name, array $args, array $gate, McpAbilities $abilities ): array {
		$user_id = (int) ( $gate['user_id'] ?? 0 );
		$post_id = \absint( $args['post_id'] ?? 0 );

		// Un contenu n'est lu que si le propriétaire du jeton pourrait le modifier.
		if ( $post_id > 0 && ! \user_can( $user_id, 'edit_post', $post_id ) ) {
			return McpRestBridge::failure( 'Access denied to this post.' );
		}

		switch ( $name ) {
			case 'g2rd_list-integrations':
				return McpRestBridge::success( self::integrations() );
			case 'g2rd_get-capabilities':
				return McpRestBridge::success(
					[
						'scope'       => (string) ( $gate['scope'] ?? '' ),
						'permissions' => $gate['permissions'] ?? null,
						'tools'       => \array_column( $abilities->list_tools( $gate ), 'name' ),
					]
				);
			case 'g2rd_get-environment':
				global $wpdb;
				return McpRestBridge::success(
					[
						'wordpress'   => \get_bloginfo( 'version' ),
						'php'         => \PHP_VERSION,
						'database'    => $wpdb->db_version(),
						'environment' => \wp_get_environment_type(),
						'multisite'   => \is_multisite(),
						'https'       => \is_ssl(),
						'debug'       => \defined( 'WP_DEBUG' ) && WP_DEBUG,
						'wp_cron'     => ! ( \defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
						'memory'      => \defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '',
					]
				);
			case 'g2rd_get-diagnostics':
				return McpRestBridge::success( self::diagnostics() );
			case 'g2rd_get-security-status':
				$report = \get_option( McpMaintenance::REPORT_OPTION, null );
				return McpRestBridge::success(
					[
						'emergency_lock' => ( new McpEmergencyLock() )->level(),
						'https'          => \is_ssl(),
						'audit_log'      => \is_array( $report ) ? \array_intersect_key( $report, \array_flip( [ 'valid', 'checked', 'checked_at' ] ) ) : null,
					]
				);
			case 'g2rd_get-acf-fields':
				return McpRestBridge::success( self::acf_fields( $post_id ) );
			case 'g2rd_get-translations':
				return McpRestBridge::success( self::translations( $post_id ) );
			case 'g2rd_list-events':
				return McpRestBridge::success( self::events() );
			case 'g2rd_get-scheduled-actions':
				return McpRestBridge::success( \ActionScheduler_Store::instance()->action_counts() );
		}

		return McpRestBridge::failure( 'Unknown tool.' );
	}

	/** @return array<int, array{name: string, version: string}> */
	public static function integrations(): array {
		$found = [];
		foreach ( self::KNOWN as $name => [ $marker, $version ] ) {
			// phpcs:ignore PHPCS_SecurityAudit.BadFunctions.FunctionHandlingFunctions.WarnFunctionHandling -- marqueurs de la constante KNOWN.
			if ( \defined( $marker ) || \function_exists( $marker ) ) {
				$found[] = [
					'name'    => $name,
					'version' => '' !== $version && \defined( $version ) ? (string) \constant( $version ) : '',
				];
			}
		}

		return $found;
	}

	/** @return array<int, array<string, mixed>> */
	private static function acf_fields( int $post_id ): array {
		$fields = [];
		foreach ( (array) \get_field_objects( $post_id, false ) as $field ) {
			if ( ! \is_array( $field ) ) {
				continue;
			}
			$fields[] = [
				'name'  => (string) ( $field['name'] ?? '' ),
				'label' => (string) ( $field['label'] ?? '' ),
				'type'  => (string) ( $field['type'] ?? '' ),
				'value' => self::without_secrets( $field ),
			];
		}

		return $fields;
	}

	/**
	 * Valeur d'un champ, sans les sous-champs secrets (groupes, répéteurs, contenus flexibles).
	 *
	 * @param array<string, mixed> $field Champ ACF et sa valeur brute.
	 * @return mixed
	 */
	private static function without_secrets( array $field ): mixed {
		if ( \in_array( $field['type'] ?? '', self::SECRET_FIELD_TYPES, true ) ) {
			return '[withheld]';
		}
		$children = (array) ( $field['sub_fields'] ?? [] );
		foreach ( (array) ( $field['layouts'] ?? [] ) as $layout ) {
			$children = \array_merge( $children, (array) ( $layout['sub_fields'] ?? [] ) );
		}
		foreach ( $children as $child ) {
			// Les valeurs brutes sont indexées par clé de champ : la moindre présence d'un secret tait le bloc.
			if ( '[withheld]' === self::without_secrets( (array) $child ) ) {
				return '[withheld]';
			}
		}

		return $field['value'] ?? null;
	}

	/** @return array<string, mixed> */
	private static function translations( int $post_id ): array {
		if ( \function_exists( 'pll_languages_list' ) ) {
			return [
				'languages'    => \pll_languages_list( [ 'fields' => 'slug' ] ),
				'translations' => $post_id > 0 && \function_exists( 'pll_get_post_translations' ) ? \pll_get_post_translations( $post_id ) : null,
			];
		}

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public hooks.
		$languages    = \array_keys( (array) \apply_filters( 'wpml_active_languages', null ) );
		$translations = null;
		if ( $post_id > 0 ) {
			$translations = [];
			foreach ( $languages as $code ) {
				$found = \apply_filters( 'wpml_object_id', $post_id, \get_post_type( $post_id ), false, $code );
				if ( $found ) {
					$translations[ $code ] = (int) $found;
				}
			}
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		return [
			'languages'    => $languages,
			'translations' => $translations,
		];
	}

	/** @return array<int, array<string, mixed>> */
	private static function events(): array {
		return \array_map(
			static fn( $event ): array => [
				'id'    => (int) $event->ID,
				'title' => (string) $event->post_title,
				'start' => (string) \get_post_meta( $event->ID, '_EventStartDate', true ),
				'end'   => (string) \get_post_meta( $event->ID, '_EventEndDate', true ),
				'url'   => (string) \get_permalink( $event ),
			],
			(array) \tribe_get_events(
				[
					'posts_per_page' => 20,
					'post_status'    => 'publish',
					'has_password'   => false,
					'start_date'     => 'now',
				]
			)
		);
	}

	/** @return array<string, int|bool|string> Agrégats seuls : aucun contenu, chemin ni requête. */
	private static function diagnostics(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$size      = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS tables, SUM(data_length + index_length) AS bytes FROM information_schema.TABLES WHERE table_schema = %s', DB_NAME ) );
		$autoload  = $wpdb->get_row( "SELECT COUNT(*) AS total, SUM(LENGTH(option_value)) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')" );
		$transient = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_%'" );
		$revisions = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		// phpcs:enable

		$events  = 0;
		$overdue = 0;
		foreach ( (array) \_get_cron_array() as $timestamp => $hooks ) {
			$count    = \count( (array) $hooks );
			$events  += $count;
			$overdue += (int) $timestamp < \time() - 600 ? $count : 0;
		}

		return [
			'database_tables'     => (int) ( $size->tables ?? 0 ),
			'database_bytes'      => (int) ( $size->bytes ?? 0 ),
			'autoloaded_options'  => (int) ( $autoload->total ?? 0 ),
			'autoloaded_bytes'    => (int) ( $autoload->bytes ?? 0 ),
			'transients'          => $transient,
			'revisions'           => $revisions,
			'cron_events'         => $events,
			'cron_overdue'        => $overdue,
			'php_memory_limit'    => (string) \ini_get( 'memory_limit' ),
			'php_max_execution'   => (int) \ini_get( 'max_execution_time' ),
			'opcache'             => \function_exists( 'opcache_get_status' ) && (bool) \ini_get( 'opcache.enable' ),
			'object_cache'        => (bool) \wp_using_ext_object_cache(),
			'debug_log'           => \defined( 'WP_DEBUG_LOG' ) && (bool) WP_DEBUG_LOG,
			'debug_display'       => \defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG && WP_DEBUG_DISPLAY,
		];
	}
}
