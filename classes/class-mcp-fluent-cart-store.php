<?php
/**
 * MCP FluentCart — boutique : classements, coupons, taxes, abonnements, ventes et statut
 * de commande.
 *
 * Les écritures passent par les classes de ressources de FluentCart (leurs événements sont
 * déclenchés), jamais par son API REST : elle lit la requête HTTP en cours et non la
 * requête interne, et reprendrait les valeurs d'un autre appel.
 *
 * Aucun remboursement : celui de FluentCart appelle la passerelle et rend réellement
 * l'argent. Réponses sans donnée client.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * FluentCart catalogue terms, coupons, settings reads and order status.
 */
class McpFluentCartStore {

	private const TAXONOMIES = [
		'category' => 'product-categories',
		'brand'    => 'product-brands',
	];

	/** Statuts que FluentCart accepte de poser à la main. « canceled » est définitif. */
	private const STATUSES = [ 'on-hold', 'processing', 'completed', 'canceled' ];

	private const AMOUNT = '/^\d{1,9}(\.\d{1,2})?$/';

	/** @return bool True si FluentCart expose ce qui est utilisé ici. */
	public static function is_available(): bool {
		return \class_exists( '\FluentCart\Api\Resource\CouponResource' )
			&& \class_exists( '\FluentCart\Api\Resource\OrderResource' )
			&& \class_exists( '\FluentCart\App\Models\Order' );
	}

	/** @return array<string, array<string, mixed>> */
	public static function read_tools(): array {
		return McpRestBridge::named(
			[
				'g2rd_list-fluentcart-terms'         => McpRestBridge::define( 'Lists FluentCart product categories or brands.', 'read_only', 'manage_options', [ 'taxonomy' => McpRestBridge::enum( \array_keys( self::TAXONOMIES ) ) ], [ 'taxonomy' ] ),
				'g2rd_list-fluentcart-coupons'       => McpRestBridge::define( 'Lists FluentCart coupons. Fixed amounts are in cents.', 'read_only', 'manage_options', [] ),
				'g2rd_get-fluentcart-tax-config'     => McpRestBridge::define( 'Returns FluentCart tax classes and rates.', 'read_only', 'manage_options', [] ),
				'g2rd_list-fluentcart-subscriptions' => McpRestBridge::define( 'Lists the latest FluentCart subscriptions, without customer data. Amounts are in cents.', 'read_only', 'manage_options', [] ),
				'g2rd_get-fluentcart-report'         => McpRestBridge::define( 'FluentCart sales overview for the current year.', 'read_only', 'manage_options', [] ),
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
				'g2rd_save-fluentcart-term'           => McpRestBridge::define( 'Creates or updates a product category or brand (requires confirmation).', 'editor', 'manage_options', [ 'taxonomy' => McpRestBridge::enum( \array_keys( self::TAXONOMIES ) ), 'id' => $id, 'name' => $string, 'description' => $string ], [ 'taxonomy', 'name' ] ),
				'g2rd_create-fluentcart-coupon'       => McpRestBridge::define( 'Creates a coupon. "amount" is a decimal amount, or a percentage (requires confirmation).', 'editor', 'manage_options', [ 'title' => $string, 'code' => $string, 'type' => McpRestBridge::enum( [ 'fixed', 'percentage' ] ), 'amount' => $string, 'status' => McpRestBridge::enum( [ 'active', 'disabled' ] ), 'end_date' => [ 'type' => 'string', 'format' => 'date' ], 'max_uses' => $id, 'max_per_customer' => $id ], [ 'title', 'code', 'type', 'amount' ] ),
				'g2rd_delete-fluentcart-coupon'       => McpRestBridge::define( 'Permanently deletes a coupon (requires confirmation).', 'editor', 'manage_options', [ 'id' => $id ], [ 'id' ] ),
				'g2rd_update-fluentcart-order-status' => McpRestBridge::define( 'Changes an order status; "canceled" cannot be undone. FluentCart runs its own events and e-mails (requires confirmation).', 'editor', 'manage_options', [ 'order_id' => $id, 'expected_status' => $string, 'status' => McpRestBridge::enum( self::STATUSES ) ], [ 'order_id', 'expected_status', 'status' ] ),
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
			return McpRestBridge::failure( 'FluentCart is not active on this site.' );
		}

		return McpRestBridge::as_user(
			$user_id,
			'manage_options',
			static function () use ( $name, $args ): array {
				try {
					return self::read_as_current_user( $name, $args );
				} catch ( \Throwable $e ) {
					return McpRestBridge::failure( 'FluentCart could not be read. Check that the plugin is up to date.' );
				}
			}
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
			return 'FluentCart is not active on this site.';
		}

		try {
			switch ( $name ) {
				case 'g2rd_save-fluentcart-term':
					return '' === \trim( (string) ( $args['name'] ?? '' ) ) || ! isset( self::TAXONOMIES[ $args['taxonomy'] ?? '' ] ) ? 'taxonomy and name are required.' : '';
				case 'g2rd_create-fluentcart-coupon':
					$code = \sanitize_text_field( (string) ( $args['code'] ?? '' ) );
					if ( '' === $code || \mb_strlen( $code ) > 50 || '' === \trim( (string) ( $args['title'] ?? '' ) ) || ! \in_array( $args['type'] ?? '', [ 'fixed', 'percentage' ], true ) ) {
						return 'title, code (50 characters at most) and type are required.';
					}
					$amount = (string) ( $args['amount'] ?? '' );
					if ( 1 !== \preg_match( self::AMOUNT, $amount ) || (float) $amount <= 0 || ( 'percentage' === $args['type'] && (float) $amount > 100 ) ) {
						return 'amount must be a positive decimal, at most 100 for a percentage.';
					}
					return \FluentCart\App\Models\Coupon::query()->where( 'code', $code )->first() ? 'This coupon code is already in use.' : '';
				case 'g2rd_delete-fluentcart-coupon':
					return \FluentCart\App\Models\Coupon::query()->find( \absint( $args['id'] ?? 0 ) ) ? '' : 'Coupon not found.';
				case 'g2rd_update-fluentcart-order-status':
					$order = \FluentCart\App\Models\Order::query()->find( \absint( $args['order_id'] ?? 0 ) );
					if ( ! $order ) {
						return 'Order not found.';
					}
					if ( (string) $order->status !== (string) ( $args['expected_status'] ?? '' ) ) {
						return 'The order status is "' . $order->status . '", not the expected one.';
					}
					return \in_array( $args['status'] ?? '', self::STATUSES, true ) && $args['status'] !== $order->status ? '' : 'status must be another of: ' . \implode( ', ', self::STATUSES ) . '.';
			}
		} catch ( \Throwable $e ) {
			return 'FluentCart could not be read. Check that the plugin is up to date.';
		}

		return 'Unknown tool.';
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Récapitulatif en texte brut (à échapper à l'affichage).
	 */
	public static function describe( string $name, array $args ): string {
		if ( 'g2rd_update-fluentcart-order-status' === $name ) {
			return \sprintf(
				/* translators: 1: order ID, 2: current status, 3: new status. */
				\__( 'Passer la commande FluentCart %1$d du statut « %2$s » au statut « %3$s ». FluentCart déclenche ses événements et ses e-mails ; une annulation est définitive.', 'g2rd' ),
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
		$error = \current_user_can( 'manage_options' ) ? self::validate( $name, $args ) : 'Insufficient capability.';
		if ( '' !== $error ) {
			return self::done( $error );
		}

		try {
			switch ( $name ) {
				case 'g2rd_save-fluentcart-term':
					$taxonomy = self::TAXONOMIES[ $args['taxonomy'] ];
					$data     = [ 'name' => \sanitize_text_field( (string) $args['name'] ) ] + ( isset( $args['description'] ) ? [ 'description' => \sanitize_textarea_field( (string) $args['description'] ) ] : [] );
					$result   = empty( $args['id'] )
						? \wp_insert_term( $data['name'], $taxonomy, $data )
						: \wp_update_term( \absint( $args['id'] ), $taxonomy, $data );
					break;
				case 'g2rd_create-fluentcart-coupon':
					$result = \FluentCart\Api\Resource\CouponResource::create(
						[
							'title'            => \sanitize_text_field( (string) $args['title'] ),
							'code'             => \sanitize_text_field( (string) $args['code'] ),
							'type'             => (string) $args['type'],
							'amount'           => (float) $args['amount'],
							'status'           => (string) ( $args['status'] ?? 'active' ),
							'stackable'        => 'no',
							'show_on_checkout' => 'no',
							'end_date'         => isset( $args['end_date'] ) ? $args['end_date'] . ' 23:59:59' : null,
							'conditions'       => \array_intersect_key( $args, \array_flip( [ 'max_uses', 'max_per_customer' ] ) ),
						]
					);
					break;
				case 'g2rd_delete-fluentcart-coupon':
					$result = \FluentCart\Api\Resource\CouponResource::delete( \absint( $args['id'] ) );
					break;
				default:
					$result = \FluentCart\Api\Resource\OrderResource::updateStatuses(
						[
							'order'    => \FluentCart\App\Models\Order::query()->find( \absint( $args['order_id'] ) ),
							'action'   => 'change_order_status',
							'statuses' => [ 'order_status' => (string) $args['status'] ],
						]
					);
			}
		} catch ( \Throwable $e ) {
			return self::done( 'FluentCart could not perform the operation.' );
		}

		return self::done( \is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	private static function read_as_current_user( string $name, array $args ): array {
		switch ( $name ) {
			case 'g2rd_list-fluentcart-terms':
				$terms = \get_terms(
					[
						'taxonomy'   => self::TAXONOMIES[ $args['taxonomy'] ?? '' ] ?? '',
						'hide_empty' => false,
						'number'     => 200,
					]
				);
				return \is_wp_error( $terms )
					? McpRestBridge::failure( $terms->get_error_message() )
					: McpRestBridge::success( self::only( $terms, [ 'term_id', 'name', 'slug', 'parent', 'count', 'description' ] ) );
			case 'g2rd_list-fluentcart-coupons':
				return McpRestBridge::success(
					self::only( \FluentCart\App\Models\Coupon::query()->orderBy( 'id', 'desc' )->limit( 100 )->get(), [ 'id', 'title', 'code', 'type', 'amount', 'status', 'use_count', 'start_date', 'end_date' ] )
				);
			case 'g2rd_get-fluentcart-tax-config':
				return McpRestBridge::success(
					[
						'classes' => self::only( \FluentCart\App\Models\TaxClass::query()->get(), [ 'id', 'title', 'slug' ] ),
						'rates'   => self::only( \FluentCart\App\Models\TaxRate::query()->limit( 200 )->get(), [ 'id', 'class_id', 'country', 'state', 'rate', 'name', 'for_shipping' ] ),
					]
				);
			case 'g2rd_list-fluentcart-subscriptions':
				return McpRestBridge::success(
					self::only( \FluentCart\App\Models\Subscription::query()->orderBy( 'id', 'desc' )->limit( 100 )->get(), [ 'id', 'status', 'parent_order_id', 'product_id', 'variation_id', 'item_name', 'recurring_total', 'billing_interval', 'bill_count', 'next_billing_date' ] )
				);
			case 'g2rd_get-fluentcart-report':
				$report = McpRestBridge::call( 'GET', '/fluent-cart/v2/reports/overview' );
				if ( $report['ok'] ) {
					$report['data'] = \array_intersect_key( (array) ( $report['data']['data'] ?? [] ), \array_flip( [ 'gross_revenue', 'net_revenue', 'gross_summary', 'net_summary', 'top_country_net' ] ) );
				}
				return $report;
		}

		return McpRestBridge::failure( 'Unknown tool.' );
	}

	/**
	 * @param iterable              $rows   Modèles ou termes.
	 * @param array<int, string>    $fields Champs repris, un à un.
	 * @return array<int, array<string, mixed>>
	 */
	private static function only( iterable $rows, array $fields ): array {
		$out = [];
		foreach ( $rows as $row ) {
			$item = [];
			foreach ( $fields as $field ) {
				$value          = $row->{$field} ?? null;
				$item[ $field ] = \is_scalar( $value ) || null === $value ? $value : (string) $value;
			}
			$out[] = $item;
		}

		return $out;
	}

	/** @return array{ok: bool, error: string} */
	private static function done( string $error ): array {
		return [
			'ok'    => '' === $error,
			'error' => $error,
		];
	}
}
