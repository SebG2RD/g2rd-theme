<?php
/**
 * MCP — permissions par intégration, ressource et action.
 *
 * Un jeton sans permissions enregistrées garde la liste FIGEE des outils qui
 * existaient à l'arrivée des permissions (LEGACY) : un outil ajouté ensuite n'y
 * entre jamais. Les permissions restreignent ; la portée, la capacité WordPress,
 * les réglages et le verrou s'appliquent toujours en plus.
 *
 * @package    G2RD
 * @since      1.46.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Decides whether a token may use a tool.
 */
class McpAuthorization {

	/** Outils couverts par les jetons sans permissions explicites. Ne plus rien y ajouter. */
	private const LEGACY = [
		'g2rd_get-site-info' => 'wordpress.site.read',
		'g2rd_get-theme-info' => 'wordpress.site.read',
		'g2rd_list-themes' => 'wordpress.site.read',
		'g2rd_get-site-health' => 'wordpress.site.read',
		'g2rd_get-cron-jobs' => 'wordpress.site.read',
		'g2rd_list-post-types' => 'wordpress.site.read',
		'g2rd_list-posts' => 'wordpress.posts.read',
		'g2rd_get-post' => 'wordpress.posts.read',
		'g2rd_get-post-meta' => 'wordpress.posts.read',
		'g2rd_create-post' => 'wordpress.posts.write',
		'g2rd_update-post' => 'wordpress.posts.write',
		'g2rd_update-post-meta' => 'wordpress.posts.write',
		'g2rd_create-full-post' => 'wordpress.posts.write',
		'g2rd_delete-post' => 'wordpress.posts.delete',
		'g2rd_list-categories' => 'wordpress.terms.read',
		'g2rd_list-tags' => 'wordpress.terms.read',
		'g2rd_create-category' => 'wordpress.terms.write',
		'g2rd_create-tag' => 'wordpress.terms.write',
		'g2rd_list-media' => 'wordpress.media.read',
		'g2rd_get-media' => 'wordpress.media.read',
		'g2rd_update-media' => 'wordpress.media.write',
		'g2rd_upload-media' => 'wordpress.media.write',
		'g2rd_upload-media-base64' => 'wordpress.media.write',
		'g2rd_delete-media' => 'wordpress.media.delete',
		'g2rd_get-seo-data' => 'wordpress.seo.read',
		'g2rd_get-seo-overview' => 'wordpress.seo.read',
		'g2rd_get-redirections' => 'wordpress.seo.read',
		'g2rd_update-seo-data' => 'wordpress.seo.write',
		'g2rd_create-redirection' => 'wordpress.seo.write',
		'g2rd_list-menus' => 'wordpress.menus.read',
		'g2rd_update-menu-item' => 'wordpress.menus.write',
		'g2rd_list-plugins' => 'wordpress.plugins.read',
		'g2rd_activate-plugin' => 'wordpress.plugins.manage',
		'g2rd_deactivate-plugin' => 'wordpress.plugins.manage',
		'g2rd_update-plugin' => 'wordpress.plugins.manage',
		'g2rd_get-options' => 'wordpress.options.read',
		'g2rd_list-plugin-settings' => 'wordpress.options.read',
		'g2rd_get-plugin-setting' => 'wordpress.options.read',
		'g2rd_update-option' => 'wordpress.options.write',
		'g2rd_update-plugin-setting' => 'wordpress.options.write',
		'g2rd_flush-cache' => 'wordpress.options.write',
		'g2rd_get-users' => 'wordpress.users.read',
		'g2rd_batch' => 'wordpress.batch',
		'g2rd_list-products' => 'fluentcart.products.read',
		'g2rd_get-product' => 'fluentcart.products.read',
		'g2rd_create-product' => 'fluentcart.products.write',
		'g2rd_update-product' => 'fluentcart.products.write',
		'g2rd_delete-product' => 'fluentcart.products.delete',
		'g2rd_list-orders' => 'fluentcart.orders.read',
		'g2rd_get-order' => 'fluentcart.orders.read',
		'g2rd_list-woo-products' => 'woocommerce.products.read',
		'g2rd_get-woo-product' => 'woocommerce.products.read',
		'g2rd_list-woo-variations' => 'woocommerce.products.read',
		'g2rd_get-woo-variation' => 'woocommerce.products.read',
		'g2rd_create-woo-product' => 'woocommerce.products.write',
		'g2rd_update-woo-product' => 'woocommerce.products.write',
		'g2rd_create-woo-variation' => 'woocommerce.products.write',
		'g2rd_update-woo-variation' => 'woocommerce.products.write',
		'g2rd_delete-woo-product' => 'woocommerce.products.delete',
		'g2rd_delete-woo-variation' => 'woocommerce.products.delete',
		'g2rd_list-woo-orders' => 'woocommerce.orders.read',
		'g2rd_get-woo-order' => 'woocommerce.orders.read',
		'g2rd_list-forms' => 'fluentforms.forms.read',
		'g2rd_get-form' => 'fluentforms.forms.read',
		'g2rd_list-form-entries' => 'fluentforms.entries.read',
	];

	/** Outils venus après : permission explicite obligatoire. */
	private const EXPLICIT = [
		'g2rd_update-form'                 => 'fluentforms.forms.write',
		'g2rd_start-job'                   => 'wordpress.jobs.write',
		'g2rd_list-changes'                => 'wordpress.history.read',
		'g2rd_list-integrations'           => 'wordpress.system.read',
		'g2rd_get-capabilities'            => 'wordpress.system.read',
		'g2rd_get-environment'             => 'wordpress.system.read',
		'g2rd_get-security-status'         => 'wordpress.system.read',
		'g2rd_get-acf-fields'              => 'acf.fields.read',
		'g2rd_get-translations'            => 'multilingual.translations.read',
		'g2rd_list-events'                 => 'events.events.read',
		'g2rd_get-scheduled-actions'       => 'scheduler.actions.read',
		'g2rd_get-change'                  => 'wordpress.history.read',
		'g2rd_restore-change'              => 'wordpress.history.write',
		'g2rd_cancel-job'                  => 'wordpress.jobs.write',
		'g2rd_resume-job'                  => 'wordpress.jobs.write',
		'g2rd_get-job'                     => 'wordpress.jobs.read',
		'g2rd_list-jobs'                   => 'wordpress.jobs.read',
		'g2rd_update-form-entry-status'    => 'fluentforms.entries.write',
		'g2rd_add-form-entry-note'         => 'fluentforms.entries.write',
		'g2rd_add-fluentcart-order-note'   => 'fluentcart.orders.write',
		'g2rd_add-woo-order-note'          => 'woocommerce.orders.write',
		'g2rd_list-block-types'            => 'wordpress.design.read',
		'g2rd_validate-blocks'             => 'wordpress.design.read',
		'g2rd_list-patterns'               => 'wordpress.design.read',
		'g2rd_list-templates'              => 'wordpress.design.read',
		'g2rd_get-template'                => 'wordpress.design.read',
		'g2rd_get-global-styles'           => 'wordpress.design.read',
		'g2rd_list-content-blocks'         => 'wordpress.design.read',
		'g2rd_list-revisions'              => 'wordpress.history.read',
		'g2rd_list-comments'               => 'wordpress.comments.read',
		'g2rd_update-template'             => 'wordpress.design.write',
		'g2rd_reset-template'              => 'wordpress.design.write',
		'g2rd_save-content-block'          => 'wordpress.design.write',
		'g2rd_update-global-styles'        => 'wordpress.design.write',
		'g2rd_restore-revision'            => 'wordpress.history.write',
		'g2rd_restore-post'                => 'wordpress.history.write',
		'g2rd_moderate-comment'            => 'wordpress.comments.write',
		'g2rd_list-terms'                  => 'wordpress.taxonomies.read',
		'g2rd_list-roles'                  => 'wordpress.roles.read',
		'g2rd_save-term'                   => 'wordpress.taxonomies.write',
		'g2rd_delete-term'                 => 'wordpress.taxonomies.delete',
		'g2rd_add-menu-item'               => 'wordpress.menuitems.write',
		'g2rd_delete-menu-item'            => 'wordpress.menuitems.delete',
		'g2rd_save-menu'                   => 'wordpress.menuitems.write',
		'g2rd_create-user'                 => 'wordpress.users.write',
		'g2rd_update-user'                 => 'wordpress.users.write',
		'g2rd_delete-user'                 => 'wordpress.users.delete',
		'g2rd_run-cron-event'              => 'wordpress.cron.write',
		'g2rd_delete-cron-event'           => 'wordpress.cron.write',
		'g2rd_get-diagnostics'             => 'wordpress.diagnostics.read',
		'g2rd_list-woo-terms'              => 'woocommerce.terms.read',
		'g2rd_list-woo-coupons'            => 'woocommerce.coupons.read',
		'g2rd_get-woo-store-config'        => 'woocommerce.settings.read',
		'g2rd_get-woo-sales-report'        => 'woocommerce.reports.read',
		'g2rd_save-woo-term'               => 'woocommerce.terms.write',
		'g2rd_save-woo-coupon'             => 'woocommerce.coupons.write',
		'g2rd_delete-woo-coupon'           => 'woocommerce.coupons.delete',
		'g2rd_update-woo-order-status'     => 'woocommerce.orders.status',
		'g2rd_create-woo-refund'           => 'woocommerce.refunds.write',
		'g2rd_get-form-structure'            => 'fluentforms.formdesign.read',
		'g2rd_get-form-settings'             => 'fluentforms.notifications.read',
		'g2rd_get-form-stats'                => 'fluentforms.stats.read',
		'g2rd_export-form-entries'           => 'fluentforms.entries.export',
		'g2rd_create-form'                   => 'fluentforms.formdesign.write',
		'g2rd_update-form-confirmation'      => 'fluentforms.formdesign.write',
		'g2rd_add-form-notification'         => 'fluentforms.notifications.write',
		'g2rd_list-fluentcart-terms'         => 'fluentcart.terms.read',
		'g2rd_list-fluentcart-coupons'       => 'fluentcart.coupons.read',
		'g2rd_get-fluentcart-tax-config'     => 'fluentcart.settings.read',
		'g2rd_list-fluentcart-subscriptions' => 'fluentcart.subscriptions.read',
		'g2rd_get-fluentcart-report'         => 'fluentcart.reports.read',
		'g2rd_save-fluentcart-term'          => 'fluentcart.terms.write',
		'g2rd_delete-fluentcart-coupon'      => 'fluentcart.coupons.delete',
		'g2rd_update-fluentcart-order-status' => 'fluentcart.orders.status',
		'g2rd_list-crm-contacts'              => 'fluentcrm.contacts.read',
		'g2rd_get-crm-contact'                => 'fluentcrm.contacts.read',
		'g2rd_list-crm-tags'                  => 'fluentcrm.marketing.read',
		'g2rd_list-crm-lists'                 => 'fluentcrm.marketing.read',
		'g2rd_list-crm-campaigns'             => 'fluentcrm.marketing.read',
		'g2rd_list-crm-automations'           => 'fluentcrm.marketing.read',
		'g2rd_list-support-tickets'           => 'fluentsupport.tickets.read',
		'g2rd_get-support-ticket'             => 'fluentsupport.tickets.read',
		'g2rd_list-bookings'                  => 'fluentbooking.bookings.read',
		'g2rd_list-booking-events'            => 'fluentbooking.bookings.read',
		'g2rd_get-smtp-status'                => 'fluentsmtp.delivery.read',
		'g2rd_add-crm-contact-note'           => 'fluentcrm.notes.write',
		'g2rd_add-support-note'               => 'fluentsupport.notes.write',
		'g2rd_list-community-spaces'          => 'fluentcommunity.spaces.read',
		'g2rd_list-community-posts'           => 'fluentcommunity.publications.read',
		'g2rd_get-community-post'             => 'fluentcommunity.publications.read',
		'g2rd_list-community-members'         => 'fluentcommunity.members.read',
		'g2rd_list-community-courses'         => 'fluentcommunity.courses.read',
		'g2rd_get-community-course'           => 'fluentcommunity.courses.read',
		'g2rd_create-community-post'          => 'fluentcommunity.publications.write',
		'g2rd_add-community-comment'          => 'fluentcommunity.comments.write',
	];

	/**
	 * Suivi des opérations du jeton lui-même. Aucune permission à cocher : elles viennent avec
	 * tout droit d'écriture d'un jeton personnalisé. Les jetons sans permissions ne les ont pas.
	 */
	private const OPERATIONS = [
		'g2rd_get-operation'    => 'wordpress.operations.read',
		'g2rd_list-operations'  => 'wordpress.operations.read',
		'g2rd_cancel-operation' => 'wordpress.operations.cancel',
	];

	/** Permissions supplémentaires d'un outil composite. */
	private const ALSO_REQUIRES = [
		'g2rd_create-full-post' => [ 'wordpress.media.write', 'wordpress.terms.write', 'wordpress.seo.write' ],
	];

	/** Noms internes du serveur : lister ou sonder n'exige aucune permission. */
	private const PROTOCOL = [ 'mcp/tools-list', 'mcp/tools-call' ];

	/** @return bool True pour un outil de suivi des opérations. */
	public static function is_operation_tool( string $tool ): bool {
		return isset( self::OPERATIONS[ $tool ] );
	}

	/** @return string Permission exigée par un outil (« ext.<nom> » pour un outil tiers). */
	public static function permission_of( string $tool ): string {
		return self::LEGACY[ $tool ] ?? self::EXPLICIT[ $tool ] ?? self::OPERATIONS[ $tool ] ?? 'ext.' . $tool;
	}

	/** @return bool True pour une permission qui ne modifie rien (« .export » : lecture sensible). */
	private static function is_read_permission( string $permission ): bool {
		return \str_ends_with( $permission, '.read' ) || \str_ends_with( $permission, '.export' );
	}

	/**
	 * Niveau de risque d'un outil du cœur : 0 lecture, 1 écriture réversible,
	 * 2 réglages du site, 3 suppression, extensions ou lot pouvant en contenir.
	 *
	 * @param string $tool Nom de l'outil.
	 * @return int
	 */
	public static function risk_of( string $tool ): int {
		$permission = self::permission_of( $tool );

		if ( self::is_read_permission( $permission ) ) {
			return 0;
		}
		if ( \str_ends_with( $permission, '.delete' ) || \str_ends_with( $permission, '.manage' ) || \in_array( $permission, [ 'wordpress.batch', 'wordpress.users.write', 'wordpress.cron.write', 'woocommerce.orders.status', 'woocommerce.refunds.write', 'fluentcart.orders.status' ], true ) ) { // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- identifiant de permission.
			return 3;
		}

		return \in_array( $permission, [ 'wordpress.options.write', 'wordpress.design.write', 'woocommerce.coupons.write', 'fluentforms.notifications.write', 'fluentcommunity.publications.write', 'fluentcommunity.comments.write' ], true ) ? 2 : 1; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- identifiant de permission.
	}

	/** @return bool True pour un outil qui modifie (tout ce qui n'est pas une permission « .read »). */
	public static function is_write( string $tool ): bool {
		// Les noms du protocole arrivent nettoyés depuis le journal (« mcptools-list »).
		$protocol = \array_merge( self::PROTOCOL, \array_map( 'sanitize_key', self::PROTOCOL ) );

		return ! \in_array( $tool, $protocol, true ) && ! self::is_read_permission( self::permission_of( $tool ) );
	}

	/** @return array<int, string> Permissions du cœur, attribuables à un jeton. */
	public static function known(): array {
		$all = \array_values( \array_unique( \array_merge( \array_values( self::LEGACY ), \array_values( self::EXPLICIT ) ) ) );
		\sort( $all );

		return $all;
	}

	/** @return array<int, string> Permissions équivalentes à un jeton « Standard », pour préremplir sa conversion. */
	public static function standard(): array {
		return \array_values( \array_unique( \array_values( self::LEGACY ) ) );
	}

	/** @return bool True pour une permission du cœur ou d'un outil tiers. */
	public static function is_assignable( string $permission ): bool {
		return \in_array( $permission, self::known(), true ) || 1 === \preg_match( '#^ext\.[A-Za-z0-9_/-]{1,80}$#', $permission );
	}

	/** Outils « articles et pages » qui visent un contenu par son identifiant. */
	private const BY_POST_ID = [ 'g2rd_get-post', 'g2rd_get-post-meta', 'g2rd_update-post', 'g2rd_update-post-meta', 'g2rd_delete-post', 'g2rd_get-seo-data', 'g2rd_update-seo-data' ];

	/** Outils « articles et pages » qui visent un type de contenu. */
	private const BY_POST_TYPE = [ 'g2rd_list-posts', 'g2rd_create-post', 'g2rd_create-full-post' ];

	/** Types publics couverts par d'autres permissions (médias, produits). */
	private const FOREIGN_TYPES = [ 'attachment', 'product', 'fluent-products', 'fc_product', 'fc-product', 'fluentcart-product' ];

	/**
	 * @param array<int, string>|null $granted Permissions du jeton, null = jeton sans restriction propre.
	 * @param string                  $tool    Nom de l'outil.
	 * @return bool
	 */
	public static function allows( ?array $granted, string $tool ): bool {
		if ( \in_array( $tool, self::PROTOCOL, true ) ) {
			return true;
		}
		if ( null === $granted ) {
			return ! isset( self::EXPLICIT[ $tool ] ) && ! isset( self::OPERATIONS[ $tool ] );
		}
		if ( isset( self::OPERATIONS[ $tool ] ) ) {
			return [] !== \array_filter( $granted, static fn( string $permission ): bool => ! self::is_read_permission( $permission ) );
		}

		$required = \array_merge( [ self::permission_of( $tool ) ], self::ALSO_REQUIRES[ $tool ] ?? [] );

		return [] === \array_diff( $required, $granted );
	}

	/**
	 * Comme allows(), en vérifiant aussi chaque opération d'un lot.
	 *
	 * @param array<int, string>|null $granted   Permissions du jeton.
	 * @param string                  $tool      Nom de l'outil.
	 * @param mixed                   $arguments Arguments de l'appel.
	 * @return bool
	 */
	public static function allows_call( ?array $granted, string $tool, mixed $arguments ): bool {
		if ( ! self::allows( $granted, $tool ) ) {
			return false;
		}
		if ( null !== $granted && self::targets_foreign_content( $tool, $arguments ) ) {
			return false;
		}
		if ( ! self::is_composite( $tool ) ) {
			return true;
		}

		$operations = \is_array( $arguments ) && \is_array( $arguments['operations'] ?? null ) ? $arguments['operations'] : [];
		foreach ( $operations as $operation ) {
			$name = \is_array( $operation ) ? (string) ( $operation['tool'] ?? '' ) : '';
			if ( '' !== $name && ! self::allows_call( $granted, $name, $operation['arguments'] ?? [] ) ) {
				return false;
			}
		}

		return true;
	}

	/** @return bool True pour un outil qui porte une liste d'opérations, chacune à contrôler. */
	public static function is_composite( string $tool ): bool {
		return 'g2rd_batch' === $tool || 'g2rd_start-job' === $tool;
	}

	/**
	 * Les permissions « articles et pages » ne valent que pour les contenus publics du site :
	 * sans ce contrôle, elles liraient les métadonnées d'une commande ou modifieraient un produit.
	 *
	 * @param string $tool      Nom de l'outil.
	 * @param mixed  $arguments Arguments de l'appel.
	 * @return bool True si l'appel vise un autre type de contenu.
	 */
	private static function targets_foreign_content( string $tool, mixed $arguments ): bool {
		$arguments = \is_array( $arguments ) ? $arguments : [];

		if ( \in_array( $tool, self::BY_POST_TYPE, true ) ) {
			$type = \sanitize_key( (string) ( $arguments['post_type'] ?? 'post' ) );
		} elseif ( \in_array( $tool, self::BY_POST_ID, true ) ) {
			$post = \get_post( \absint( $arguments['post_id'] ?? 0 ) );
			// Contenu introuvable : rien à atteindre, l'outil répondra « introuvable ».
			if ( ! $post ) {
				return false;
			}
			$type = (string) $post->post_type;
		} else {
			return false;
		}

		return ! \in_array( $type, \array_diff( \get_post_types( [ 'public' => true ] ), self::FOREIGN_TYPES ), true );
	}
}
