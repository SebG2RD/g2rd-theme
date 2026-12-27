<?php
/**
 * MCP FluentCart — lecture seule des commandes.
 *
 * Passe par les modèles Order et OrderItem du plugin, jamais par du SQL.
 *
 * Données personnelles : chaque ligne est construite champ par champ (les modèles
 * sérialisés contiendraient l'IP, la note et la configuration). Aucun identifiant
 * client, et pas d'uuid : il ouvre le reçu de la commande. Pas de recherche.
 *
 * Les montants restent en CENTIMES, comme dans les outils produits FluentCart.
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Read-only access to FluentCart orders.
 */
class McpFluentCartOrders {

	/** Statuts de commande acceptés en filtre. */
	public const STATUSES = [ 'processing', 'completed', 'on-hold', 'canceled', 'failed' ];

	/** Statuts de paiement acceptés en filtre. */
	public const PAYMENT_STATUSES = [ 'pending', 'paid', 'partially_paid', 'failed', 'refunded', 'partially_refunded', 'authorized', 'payment_scheduled' ];

	/** @return bool True si FluentCart expose ce qui est lu ici. */
	public static function is_available(): bool {
		return \class_exists( '\FluentCart\App\Models\Order' ) && \class_exists( '\FluentCart\App\Models\OrderItem' );
	}

	/**
	 * @param array<string, mixed> $args page, per_page, status, payment_status, date_from, date_to.
	 * @return array<string, mixed>
	 */
	public static function list_orders( array $args ): array {
		return McpReadTool::guard( 'FluentCart', self::is_available(), static fn(): array => self::read_orders( $args ) );
	}

	/**
	 * @param array<string, mixed> $args id.
	 * @return array<string, mixed>
	 */
	public static function get_order( array $args ): array {
		return McpReadTool::guard( 'FluentCart', self::is_available(), static fn(): array => self::read_order( $args ) );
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

		$query = \FluentCart\App\Models\Order::where( 'id', '>', 0 );

		foreach ( [
			'status'         => self::STATUSES,
			'payment_status' => self::PAYMENT_STATUSES,
		] as $column => $allowed ) {
			$value = (string) ( $args[ $column ] ?? '' );
			if ( '' === $value ) {
				continue;
			}
			if ( ! \in_array( $value, $allowed, true ) ) {
				return McpReadTool::error( "Unknown {$column}. Allowed: " . \implode( ', ', $allowed ) . '.' );
			}
			// Noms de colonne écrits en dur : aucune variable n'atteint le SQL comme identifiant.
			if ( 'status' === $column ) {
				$query->where( 'status', $value );
			} else {
				$query->where( 'payment_status', $value );
			}
		}

		// Les dates demandées sont des jours du site, la base est en GMT.
		if ( $from ) {
			$query->where( 'created_at', '>=', \get_gmt_from_date( $from . ' 00:00:00' ) );
		}
		if ( $to ) {
			$query->where( 'created_at', '<=', \get_gmt_from_date( $to . ' 23:59:59' ) );
		}

		$total = (int) $query->count();
		$rows  = $query->orderBy( 'id', 'DESC' )
			->limit( McpReadTool::per_page( $args ) )
			->offset( ( McpReadTool::page( $args ) - 1 ) * McpReadTool::per_page( $args ) )
			->get();

		$orders = [];
		foreach ( $rows as $order ) {
			$orders[] = self::summary( $order );
		}

		return [
			'ok'     => true,
			'total'  => $total,
			'orders' => $orders,
		];
	}

	/**
	 * @param array<string, mixed> $args id.
	 * @return array<string, mixed>
	 */
	private static function read_order( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = null;
		if ( $id > 0 ) {
			foreach ( \FluentCart\App\Models\Order::where( 'id', $id )->limit( 1 )->get() as $row ) {
				$order = $row;
			}
		}
		if ( null === $order ) {
			return McpReadTool::error( 'Order not found.' );
		}

		$items = [];
		foreach ( \FluentCart\App\Models\OrderItem::where( 'order_id', $id )->orderBy( 'id', 'ASC' )->get() as $item ) {
			$items[] = [
				'product_id'       => (int) $item->post_id,
				'variation_id'     => (int) $item->object_id,
				'name'             => (string) $item->post_title,
				'variation'        => (string) $item->title,
				'type'             => (string) ( $item->payment_type ?? '' ),
				'quantity'         => (int) $item->quantity,
				'unit_price_cents' => (int) \round( (float) $item->unit_price ),
				'total_cents'      => (int) \round( (float) $item->line_total ),
			];
		}

		return [
			'ok'    => true,
			'order' => self::summary( $order ) + [ 'items' => $items ],
		];
	}

	// ── Aides privées ─────────────────────────────────────────────────────────

	/**
	 * @param object $order Modèle Order.
	 * @return array<string, mixed>
	 */
	private static function summary( object $order ): array {
		$summary = [
			'id'             => (int) $order->id,
			'number'         => (string) ( $order->invoice_no ?? '' ),
			'status'         => (string) $order->status,
			'payment_status' => (string) $order->payment_status,
			'type'           => (string) ( $order->type ?? '' ),
			'mode'           => (string) ( $order->mode ?? '' ),
			'currency'       => (string) $order->currency,
		];

		foreach ( [
			'subtotal_cents'        => 'subtotal',
			'tax_cents'             => 'tax_total',
			'shipping_cents'        => 'shipping_total',
			'coupon_discount_cents' => 'coupon_discount_total',
			'manual_discount_cents' => 'manual_discount_total',
			'total_cents'           => 'total_amount',
			'paid_cents'            => 'total_paid',
			'refunded_cents'        => 'total_refund',
		] as $key => $column ) {
			$summary[ $key ] = (int) \round( (float) ( $order->$column ?? 0 ) );
		}

		return $summary + [
			'payment_method'       => (string) ( $order->payment_method ?? '' ),
			'payment_method_title' => (string) ( $order->payment_method_title ?? '' ),
			'created_at'           => self::iso( $order->created_at ?? null ),
			'completed_at'         => self::iso( $order->completed_at ?? null ),
		];
	}

	/**
	 * @param mixed $value Date enregistrée en GMT (chaîne ou objet date).
	 * @return string|null ISO 8601 en UTC.
	 */
	private static function iso( mixed $value ): ?string {
		$time = '' === (string) $value ? false : \strtotime( $value . ' UTC' );

		return false === $time ? null : \gmdate( 'c', $time );
	}
}
