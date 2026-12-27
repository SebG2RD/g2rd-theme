<?php
/**
 * MCP WooCommerce — lecture seule des commandes.
 *
 * Passe par wc_get_orders() / wc_get_order(), compatibles HPOS.
 *
 * Données personnelles : chaque ligne est construite champ par champ. Aucun nom,
 * e-mail, téléphone, adresse, IP, note, métadonnée, identifiant client, et aucune
 * clé ni URL de commande (elles en donnent l'accès). Pas de recherche.
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Read-only access to WooCommerce orders.
 */
class McpWooOrders {

	/** @return bool True si WooCommerce expose ce qui est lu ici. */
	public static function is_available(): bool {
		return \function_exists( 'wc_get_orders' ) && \function_exists( 'wc_get_order_statuses' );
	}

	/**
	 * @param array<string, mixed> $args page, per_page, status, date_from, date_to.
	 * @return array<string, mixed>
	 */
	public static function list_orders( array $args ): array {
		return McpReadTool::guard( 'WooCommerce', self::is_available(), static fn(): array => self::read_orders( $args ) );
	}

	/**
	 * @param array<string, mixed> $args id.
	 * @return array<string, mixed>
	 */
	public static function get_order( array $args ): array {
		return McpReadTool::guard( 'WooCommerce', self::is_available(), static fn(): array => self::read_order( $args ) );
	}

	// ── Lectures ──────────────────────────────────────────────────────────────

	/**
	 * @param array<string, mixed> $args Filtres.
	 * @return array<string, mixed>
	 */
	private static function read_orders( array $args ): array {
		$from = McpReadTool::date( $args, 'date_from' );
		$to   = McpReadTool::date( $args, 'date_to' );
		if ( false === $from || false === $to ) {
			return McpReadTool::error( 'date_from and date_to must be valid YYYY-MM-DD dates.' );
		}

		// Liste fermée : un statut inconnu serait ignoré et rendrait toutes les commandes.
		$statuses = self::statuses();
		$status   = (string) ( $args['status'] ?? '' );
		if ( '' !== $status ) {
			$status = \preg_replace( '/^wc-/', '', $status );
			if ( ! \in_array( $status, $statuses, true ) ) {
				return McpReadTool::error( 'Unknown status. Allowed: ' . \implode( ', ', $statuses ) . '.' );
			}
			$statuses = [ $status ];
		}

		$query = [
			'type'     => 'shop_order',
			'status'   => $statuses,
			'limit'    => McpReadTool::per_page( $args ),
			'page'     => McpReadTool::page( $args ),
			'paginate' => true,
			'orderby'  => 'ID',
			'order'    => 'DESC',
		];
		if ( $from && $to ) {
			$query['date_created'] = $from . '...' . $to;
		} elseif ( $from ) {
			$query['date_created'] = '>=' . $from;
		} elseif ( $to ) {
			$query['date_created'] = '<=' . $to;
		}

		$result = \wc_get_orders( $query );

		return [
			'ok'     => true,
			'total'  => (int) $result->total,
			'orders' => \array_map( [ self::class, 'summary' ], \array_values( $result->orders ) ),
		];
	}

	/**
	 * @param array<string, mixed> $args id.
	 * @return array<string, mixed>
	 */
	private static function read_order( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = $id > 0 ? \wc_get_order( $id ) : false;

		// Mêmes commandes que la liste : ni remboursement, ni corbeille, ni autre type.
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || ! \in_array( $order->get_status(), self::statuses(), true ) ) {
			return McpReadTool::error( 'Order not found.' );
		}

		$items = [];
		foreach ( $order->get_items() as $item ) {
			$items[] = [
				'product_id'   => (int) $item->get_product_id(),
				'variation_id' => (int) $item->get_variation_id(),
				'name'         => (string) $item->get_name(),
				'quantity'     => (int) $item->get_quantity(),
				'total'        => (string) $item->get_total(),
				'total_tax'    => (string) $item->get_total_tax(),
			];
		}

		return [
			'ok'    => true,
			'order' => self::summary( $order ) + [
				'total_refunded' => (string) $order->get_total_refunded(),
				'items'          => $items,
			],
		];
	}

	// ── Aides privées ─────────────────────────────────────────────────────────

	/** @return array<int, string> Statuts de commande, sans préfixe. */
	private static function statuses(): array {
		$statuses = \array_map(
			static fn( string $status ): string => (string) \preg_replace( '/^wc-/', '', $status ),
			\array_keys( \wc_get_order_statuses() )
		);

		// « checkout-draft » est un panier en cours de paiement, pas une commande.
		return \array_values( \array_diff( $statuses, [ 'checkout-draft' ] ) );
	}

	/**
	 * @param \WC_Order $order Commande.
	 * @return array<string, mixed>
	 */
	private static function summary( \WC_Order $order ): array {
		return [
			'id'                   => (int) $order->get_id(),
			'number'               => (string) $order->get_order_number(),
			'status'               => (string) $order->get_status(),
			'currency'             => (string) $order->get_currency(),
			'total'                => (string) $order->get_total(),
			'total_tax'            => (string) $order->get_total_tax(),
			'shipping_total'       => (string) $order->get_shipping_total(),
			'discount_total'       => (string) $order->get_discount_total(),
			'payment_method'       => (string) $order->get_payment_method(),
			'payment_method_title' => (string) $order->get_payment_method_title(),
			'created_at'           => self::iso( $order->get_date_created() ),
			'paid_at'              => self::iso( $order->get_date_paid() ),
			'completed_at'         => self::iso( $order->get_date_completed() ),
		];
	}

	/**
	 * @param \DateTimeInterface|null $date Date WooCommerce.
	 * @return string|null ISO 8601 en UTC.
	 */
	private static function iso( ?\DateTimeInterface $date ): ?string {
		return $date ? \gmdate( 'c', $date->getTimestamp() ) : null;
	}
}
