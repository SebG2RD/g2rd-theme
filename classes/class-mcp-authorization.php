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
		'g2rd_update-form-entry-status'    => 'fluentforms.entries.write',
		'g2rd_add-form-entry-note'         => 'fluentforms.entries.write',
		'g2rd_add-fluentcart-order-note'   => 'fluentcart.orders.write',
		'g2rd_add-woo-order-note'          => 'woocommerce.orders.write',
	];

	/** Permissions supplémentaires d'un outil composite. */
	private const ALSO_REQUIRES = [
		'g2rd_create-full-post' => [ 'wordpress.media.write', 'wordpress.terms.write', 'wordpress.seo.write' ],
	];

	/** Noms internes du serveur : lister ou sonder n'exige aucune permission. */
	private const PROTOCOL = [ 'mcp/tools-list', 'mcp/tools-call' ];

	/** @return string Permission exigée par un outil (« ext.<nom> » pour un outil tiers). */
	public static function permission_of( string $tool ): string {
		return self::LEGACY[ $tool ] ?? self::EXPLICIT[ $tool ] ?? 'ext.' . $tool;
	}

	/** @return array<int, string> Permissions du cœur, attribuables à un jeton. */
	public static function known(): array {
		$all = \array_values( \array_unique( \array_merge( \array_values( self::LEGACY ), \array_values( self::EXPLICIT ) ) ) );
		\sort( $all );

		return $all;
	}

	/** @return bool True pour une permission du cœur ou d'un outil tiers. */
	public static function is_assignable( string $permission ): bool {
		return \in_array( $permission, self::known(), true ) || 1 === \preg_match( '#^ext\.[A-Za-z0-9_/-]{1,80}$#', $permission );
	}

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
			return ! isset( self::EXPLICIT[ $tool ] );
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
		if ( 'g2rd_batch' !== $tool ) {
			return true;
		}

		$operations = \is_array( $arguments ) && \is_array( $arguments['operations'] ?? null ) ? $arguments['operations'] : [];
		foreach ( $operations as $operation ) {
			$name = \is_array( $operation ) ? (string) ( $operation['tool'] ?? '' ) : '';
			if ( '' !== $name && ! self::allows( $granted, $name ) ) {
				return false;
			}
		}

		return true;
	}
}
