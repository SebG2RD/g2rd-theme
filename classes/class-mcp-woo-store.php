<?php
/**
 * MCP WooCommerce — boutique : classements, coupons, configuration, ventes,
 * statut de commande et enregistrement d'un remboursement.
 *
 * Tout passe par l'API REST wc/v3 (API CRUD, compatible HPOS) sous le compte du
 * propriétaire du jeton. Les réponses sont reconstruites champ par champ : ni client,
 * ni passerelle de paiement, ni clé.
 *
 * Aucun appel à une passerelle : un remboursement est seulement enregistré dans la
 * boutique, l'argent se rend chez le prestataire de paiement. Les écritures d'argent
 * exigent l'état attendu (statut ou montant déjà remboursé) : rejouée, la demande échoue.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * WooCommerce catalogue terms, coupons, settings and order operations.
 */
class McpWooStore {

	/** Classement => route REST. */
	private const TAXONOMIES = [
		'category'       => '/wc/v3/products/categories',
		'tag'            => '/wc/v3/products/tags',
		'brand'          => '/wc/v3/products/brands',
		'attribute'      => '/wc/v3/products/attributes',
		'shipping_class' => '/wc/v3/products/shipping_classes',
	];

	/** « refunded » est réservé à un remboursement réel. */
	private const STATUSES = [ 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'failed' ];

	private const COUPON_FIELDS = [ 'code', 'discount_type', 'amount', 'description', 'date_expires', 'usage_limit', 'usage_limit_per_user', 'minimum_amount', 'maximum_amount', 'individual_use', 'product_ids' ];

	private const AMOUNT = '/^\d{1,9}(\.\d{1,4})?$/';

	/** @return bool True si WooCommerce est actif. */
	public static function is_available(): bool {
		return \class_exists( 'WooCommerce' ) && \function_exists( 'wc_get_order' );
	}

	/** @return array<string, array<string, mixed>> */
	public static function read_tools(): array {
		return McpRestBridge::named(
			[
				'g2rd_list-woo-terms'       => McpRestBridge::define( 'Lists WooCommerce categories, tags, brands, global attributes or shipping classes. With "attribute_id", lists the terms of that attribute.', 'read_only', 'manage_woocommerce', [ 'taxonomy' => McpRestBridge::enum( \array_keys( self::TAXONOMIES ) ), 'attribute_id' => self::id(), 'page' => self::id() ], [ 'taxonomy' ] ),
				'g2rd_list-woo-coupons'     => McpRestBridge::define( 'Lists WooCommerce coupons, without customer data.', 'read_only', 'manage_woocommerce', [ 'code' => [ 'type' => 'string' ], 'page' => self::id() ] ),
				'g2rd_get-woo-store-config' => McpRestBridge::define( 'Returns currency, tax classes and rates, shipping zones and methods. Never returns payment gateway settings.', 'read_only', 'manage_woocommerce', [] ),
				'g2rd_get-woo-sales-report' => McpRestBridge::define( 'Sales totals and top sellers between two dates (YYYY-MM-DD).', 'read_only', 'manage_woocommerce', [ 'date_min' => [ 'type' => 'string', 'format' => 'date' ], 'date_max' => [ 'type' => 'string', 'format' => 'date' ] ] ),
			]
		);
	}

	/** @return array<string, array<string, mixed>> Écritures, activées par leur réglage. */
	public static function tools(): array {
		$string = [ 'type' => 'string' ];
		$amount = [ 'type' => 'string', 'description' => 'Decimal amount, e.g. "12.50".' ];

		return McpRestBridge::named(
			[
				'g2rd_save-woo-term'           => McpRestBridge::define( 'Creates or updates a product category or tag (requires confirmation).', 'editor', 'manage_woocommerce', [ 'taxonomy' => McpRestBridge::enum( [ 'category', 'tag' ] ), 'id' => self::id(), 'name' => $string, 'description' => $string ], [ 'taxonomy', 'name' ] ),
				'g2rd_save-woo-coupon'         => McpRestBridge::define( 'Creates (without "id": code, discount_type and amount are required) or updates a coupon (requires confirmation).', 'editor', 'manage_woocommerce', [ 'id' => self::id(), 'code' => $string, 'discount_type' => McpRestBridge::enum( [ 'percent', 'fixed_cart', 'fixed_product' ] ), 'amount' => $amount, 'description' => $string, 'date_expires' => [ 'type' => 'string', 'format' => 'date' ], 'usage_limit' => self::id(), 'usage_limit_per_user' => self::id(), 'minimum_amount' => $amount, 'maximum_amount' => $amount, 'individual_use' => [ 'type' => 'boolean' ], 'product_ids' => [ 'type' => 'array', 'items' => self::id() ] ] ),
				'g2rd_delete-woo-coupon'       => McpRestBridge::define( 'Moves a coupon to the trash (requires confirmation).', 'editor', 'manage_woocommerce', [ 'id' => self::id() ], [ 'id' ] ),
				'g2rd_update-woo-order-status' => McpRestBridge::define( 'Changes an order status. WooCommerce then sends its e-mails, moves stock and, with some gateways, captures the payment (requires confirmation).', 'editor', 'manage_options', [ 'order_id' => self::id(), 'expected_status' => $string, 'status' => McpRestBridge::enum( self::STATUSES ) ], [ 'order_id', 'expected_status', 'status' ] ),
				'g2rd_create-woo-refund'       => McpRestBridge::define( 'Records a refund on a paid order. No money is sent: refund the customer at the payment provider. WooCommerce e-mails the customer (requires confirmation).', 'editor', 'manage_options', [ 'order_id' => self::id(), 'amount' => $amount, 'expected_refunded_total' => [ 'type' => 'string', 'description' => 'Amount already refunded on this order, "0" if none.' ], 'reason' => $string ], [ 'order_id', 'amount', 'expected_refunded_total' ] ),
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
			return McpRestBridge::failure( 'WooCommerce is not active on this site.' );
		}

		return McpRestBridge::as_user(
			$user_id,
			(string) ( self::read_tools()[ $name ]['wp_capability'] ?? 'do_not_allow' ),
			static fn(): array => self::read_as_current_user( $name, $args )
		);
	}

	/**
	 * Appelée avant la mise en file, puis de nouveau à l'exécution.
	 *
	 * @param string               $name Outil d'écriture.
	 * @param array<string, mixed> $args Arguments, déjà conformes au schéma.
	 * @return string Message d'erreur, vide si tout est valide.
	 */
	public static function validate( string $name, array $args ): string {
		if ( ! self::is_available() ) {
			return 'WooCommerce is not active on this site.';
		}

		try {
			switch ( $name ) {
				case 'g2rd_save-woo-term':
					return '' === \trim( (string) ( $args['name'] ?? '' ) ) || ! isset( self::TAXONOMIES[ $args['taxonomy'] ?? '' ] ) ? 'taxonomy and name are required.' : '';
				case 'g2rd_save-woo-coupon':
					return self::coupon_error( $args );
				case 'g2rd_delete-woo-coupon':
					return 'shop_coupon' === \get_post_type( \absint( $args['id'] ?? 0 ) ) ? '' : 'Coupon not found.';
				case 'g2rd_update-woo-order-status':
					return self::status_error( $args );
				case 'g2rd_create-woo-refund':
					return self::refund_error( $args );
			}
		} catch ( \Throwable $e ) {
			return 'WooCommerce could not be read. Check that the plugin is up to date.';
		}

		return 'Unknown tool.';
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Récapitulatif en texte brut (à échapper à l'affichage).
	 */
	public static function describe( string $name, array $args ): string {
		if ( 'g2rd_create-woo-refund' === $name ) {
			return \sprintf(
				/* translators: 1: amount, 2: order ID, 3: amount already refunded, 4: reason. */
				\__( 'Enregistrer un remboursement de %1$s sur la commande %2$d (déjà remboursé : %3$s). Aucun argent n’est envoyé : le remboursement se fait chez le prestataire de paiement. Le client reçoit un e-mail ; un remboursement total passe la commande à « remboursée ». Motif : « %4$s »', 'g2rd' ),
				(string) ( $args['amount'] ?? '' ),
				\absint( $args['order_id'] ?? 0 ),
				(string) ( $args['expected_refunded_total'] ?? '' ),
				\sanitize_text_field( (string) ( $args['reason'] ?? '' ) )
			);
		}
		if ( 'g2rd_update-woo-order-status' === $name ) {
			return \sprintf(
				/* translators: 1: order ID, 2: current status, 3: new status. */
				\__( 'Passer la commande %1$d du statut « %2$s » au statut « %3$s ». WooCommerce envoie ses e-mails, ajuste le stock, peut encaisser le paiement ; « processing » et « completed » marquent la commande payée et ouvrent les téléchargements.', 'g2rd' ),
				\absint( $args['order_id'] ?? 0 ),
				(string) ( $args['expected_status'] ?? '' ),
				(string) ( $args['status'] ?? '' )
			);
		}

		$lines = [ 'Outil : ' . $name ];
		foreach ( $args as $key => $value ) {
			$lines[] = $key . ' : ' . \sanitize_text_field( \is_scalar( $value ) ? (string) $value : (string) \wp_json_encode( $value ) );
		}

		return \implode( "\n", $lines );
	}

	/**
	 * Exécute une écriture confirmée, sous le compte déjà positionné par la file.
	 *
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, error: string}
	 */
	public static function execute( string $name, array $args ): array {
		// Droit relu à l'exécution : `wc_create_refund()` ne le contrôle pas.
		$error = \current_user_can( self::tools()[ $name ]['wp_capability'] ?? 'manage_options' ) ? self::validate( $name, $args ) : 'Insufficient capability.';
		if ( '' !== $error ) {
			return [
				'ok'    => false,
				'error' => $error,
			];
		}

		$id = \absint( $args['id'] ?? 0 );
		switch ( $name ) {
			case 'g2rd_save-woo-term':
				$body   = [ 'name' => \sanitize_text_field( (string) $args['name'] ) ] + ( isset( $args['description'] ) ? [ 'description' => \sanitize_textarea_field( (string) $args['description'] ) ] : [] );
				$result = McpRestBridge::call( 'POST', self::TAXONOMIES[ $args['taxonomy'] ] . ( $id ? '/' . $id : '' ), $body );
				break;
			case 'g2rd_save-woo-coupon':
				$body = \array_intersect_key( $args, \array_flip( self::COUPON_FIELDS ) );
				if ( isset( $body['description'] ) ) {
					$body['description'] = \sanitize_textarea_field( (string) $body['description'] );
				}
				$result = McpRestBridge::call( 'POST', '/wc/v3/coupons' . ( $id ? '/' . $id : '' ), $body );
				break;
			case 'g2rd_delete-woo-coupon':
				$result = McpRestBridge::call( 'DELETE', '/wc/v3/coupons/' . $id, [ 'force' => false ] );
				break;
			case 'g2rd_update-woo-order-status':
				$result = McpRestBridge::call( 'PUT', '/wc/v3/orders/' . \absint( $args['order_id'] ), [ 'status' => (string) $args['status'] ] );
				break;
			default:
				$refund = \wc_create_refund(
					[
						'order_id'       => \absint( $args['order_id'] ),
						'amount'         => (string) $args['amount'],
						'reason'         => \sanitize_text_field( (string) ( $args['reason'] ?? '' ) ),
						'refund_payment' => false,
						'restock_items'  => false,
					]
				);
				$result = \is_wp_error( $refund ) ? McpRestBridge::failure( $refund->get_error_message() ) : McpRestBridge::success( null );
		}

		return [
			'ok'    => $result['ok'],
			'error' => $result['error'],
		];
	}

	// ── Lectures ──────────────────────────────────────────────────────────────

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	private static function read_as_current_user( string $name, array $args ): array {
		$paging = [
			'per_page' => 100,
			'page'     => \max( 1, \absint( $args['page'] ?? 1 ) ),
		];

		switch ( $name ) {
			case 'g2rd_list-woo-terms':
				$route = self::TAXONOMIES[ $args['taxonomy'] ?? '' ] ?? '';
				if ( 'attribute' === ( $args['taxonomy'] ?? '' ) && ! empty( $args['attribute_id'] ) ) {
					$route .= '/' . \absint( $args['attribute_id'] ) . '/terms';
				}
				return self::rows( McpRestBridge::call( 'GET', $route, $paging ), [ 'id', 'name', 'slug', 'parent', 'count', 'description' ] );
			case 'g2rd_list-woo-coupons':
				$code = \sanitize_text_field( (string) ( $args['code'] ?? '' ) );
				return self::rows(
					McpRestBridge::call( 'GET', '/wc/v3/coupons', $paging + ( '' === $code ? [] : [ 'code' => $code ] ) ),
					\array_merge( [ 'id', 'status', 'usage_count' ], self::COUPON_FIELDS )
				);
			case 'g2rd_get-woo-store-config':
				return self::store_config();
			case 'g2rd_get-woo-sales-report':
				$range = \array_intersect_key( $args, \array_flip( [ 'date_min', 'date_max' ] ) );
				$sales = McpRestBridge::call( 'GET', '/wc/v3/reports/sales', $range );
				if ( ! $sales['ok'] ) {
					return $sales;
				}
				$top = self::rows( McpRestBridge::call( 'GET', '/wc/v3/reports/top_sellers', $range ), [ 'product_id', 'name', 'quantity' ] );

				return McpRestBridge::success(
					[
						'sales'       => \array_intersect_key( (array) ( $sales['data'][0] ?? [] ), \array_flip( [ 'total_sales', 'net_sales', 'average_sales', 'total_orders', 'total_items', 'total_tax', 'total_shipping', 'total_refunds', 'total_discount' ] ) ),
						'top_sellers' => $top['ok'] ? $top['data'] : [],
					]
				);
		}

		return McpRestBridge::failure( 'Unknown tool.' );
	}

	/** @return array{ok: bool, data: mixed, error: string} */
	private static function store_config(): array {
		$rates = self::rows( McpRestBridge::call( 'GET', '/wc/v3/taxes', [ 'per_page' => 100 ] ), [ 'id', 'country', 'state', 'rate', 'name', 'class', 'priority', 'shipping' ] );
		$zones = self::rows( McpRestBridge::call( 'GET', '/wc/v3/shipping/zones' ), [ 'id', 'name' ] );
		if ( ! $zones['ok'] ) {
			return $zones;
		}
		foreach ( $zones['data'] as $index => $zone ) {
			// Les réglages d'une méthode peuvent porter des clés d'un transporteur : non repris.
			$methods = self::rows( McpRestBridge::call( 'GET', '/wc/v3/shipping/zones/' . (int) $zone['id'] . '/methods' ), [ 'instance_id', 'method_id', 'title', 'enabled' ] );

			$zones['data'][ $index ]['methods'] = $methods['ok'] ? $methods['data'] : [];
		}
		$classes = self::rows( McpRestBridge::call( 'GET', '/wc/v3/taxes/classes' ), [ 'slug', 'name' ] );

		return McpRestBridge::success(
			[
				'currency'       => \get_woocommerce_currency(),
				'tax_classes'    => $classes['ok'] ? $classes['data'] : [],
				'tax_rates'      => $rates['ok'] ? $rates['data'] : [],
				'shipping_zones' => $zones['data'],
			]
		);
	}

	/**
	 * @param array{ok: bool, data: mixed, error: string} $result Réponse REST.
	 * @param array<int, string>                          $fields Champs conservés.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	private static function rows( array $result, array $fields ): array {
		if ( $result['ok'] ) {
			$keep           = \array_flip( $fields );
			$result['data'] = \array_values( \array_map( static fn( $row ): array => \array_intersect_key( (array) $row, $keep ), (array) $result['data'] ) );
		}

		return $result;
	}

	// ── Validations ───────────────────────────────────────────────────────────

	/** @param array<string, mixed> $args Coupon. */
	private static function coupon_error( array $args ): string {
		$id = \absint( $args['id'] ?? 0 );
		if ( $id && 'shop_coupon' !== \get_post_type( $id ) ) {
			return 'Coupon not found.';
		}
		if ( ! $id && ( '' === \trim( (string) ( $args['code'] ?? '' ) ) || ! isset( $args['discount_type'], $args['amount'] ) ) ) {
			return 'code, discount_type and amount are required to create a coupon.';
		}
		foreach ( [ 'amount', 'minimum_amount', 'maximum_amount' ] as $key ) {
			if ( isset( $args[ $key ] ) && 1 !== \preg_match( self::AMOUNT, (string) $args[ $key ] ) ) {
				return $key . ' must be a decimal amount.';
			}
		}
		$type = (string) ( $args['discount_type'] ?? ( $id ? ( new \WC_Coupon( $id ) )->get_discount_type() : '' ) );

		return 'percent' === $type && (float) ( $args['amount'] ?? 0 ) > 100 ? 'A percentage cannot exceed 100.' : '';
	}

	/** @param array<string, mixed> $args order_id, expected_status, status. */
	private static function status_error( array $args ): string {
		$order = McpWooOrderWrite::order( \absint( $args['order_id'] ?? 0 ) );
		if ( null === $order ) {
			return 'Order not found.';
		}
		if ( $order->get_status() !== ( $args['expected_status'] ?? '' ) ) {
			return 'The order status is "' . $order->get_status() . '", not the expected one.';
		}
		if ( ! \in_array( $args['status'] ?? '', self::STATUSES, true ) || $args['status'] === $order->get_status() ) {
			return 'status must be another of: ' . \implode( ', ', self::STATUSES ) . '.';
		}

		return '';
	}

	/** @param array<string, mixed> $args order_id, amount, expected_refunded_total. */
	private static function refund_error( array $args ): string {
		$order = McpWooOrderWrite::order( \absint( $args['order_id'] ?? 0 ) );
		if ( null === $order ) {
			return 'Order not found.';
		}
		foreach ( [ 'amount', 'expected_refunded_total' ] as $key ) {
			if ( 1 !== \preg_match( self::AMOUNT, (string) ( $args[ $key ] ?? '' ) ) ) {
				return $key . ' must be a decimal amount.';
			}
		}

		if ( null === $order->get_date_paid() ) {
			return 'This order has not been paid: there is nothing to refund.';
		}

		return self::refund_rule( (float) $order->get_total(), (float) $order->get_total_refunded(), \wc_get_price_decimals(), (string) $args['amount'], (string) $args['expected_refunded_total'] );
	}

	/**
	 * Règle d'un remboursement, sans dépendance : montant positif, aux décimales de la boutique,
	 * au plus égal au reste, et montant déjà remboursé conforme à l'attendu (rejeu refusé).
	 *
	 * @param float  $total    Total de la commande.
	 * @param float  $refunded Déjà remboursé.
	 * @param int    $decimals Décimales de la boutique.
	 * @param string $amount   Montant demandé.
	 * @param string $expected Déjà remboursé selon le demandeur.
	 * @return string Message d'erreur, vide si la demande est admise.
	 */
	public static function refund_rule( float $total, float $refunded, int $decimals, string $amount, string $expected ): string {
		$refunded = \round( $refunded, $decimals );
		$value    = (float) $amount;
		if ( \round( (float) $expected, $decimals ) !== $refunded ) {
			return 'Already refunded on this order: ' . $refunded . '. Check before refunding again.';
		}
		if ( $value <= 0 || \round( $value, $decimals ) !== $value || $value > \round( $total - $refunded, $decimals ) ) {
			return 'amount must be positive, use the shop decimals and not exceed what is left to refund.';
		}

		return '';
	}

	/** @return array<string, mixed> Propriété « identifiant ». */
	private static function id(): array {
		return [
			'type'    => 'integer',
			'minimum' => 1,
		];
	}
}
