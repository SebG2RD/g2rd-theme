<?php
/**
 * Lecture MCP des commandes FluentCart et WooCommerce : désactivée par défaut,
 * sans aucune donnée personnelle ni identifiant donnant accès à une commande.
 */

use G2RD\McpFluentCartOrders;
use G2RD\McpWooOrders;
use PHPUnit\Framework\TestCase;

class McpOrdersTest extends TestCase {

	private const SECRETS = [ 'jane@example.com', 'Doe', '203.0.113.9', 'Sonnez deux fois', 'wc_order_SECRETKEY', 'UUIDSECRET123', 'META_SECRET' ];

	protected function setUp(): void {
		$GLOBALS['g2rd_woo_orders'] = [
			new WC_Order( 10, 'completed' ),
			new WC_Order( 11, 'processing' ),
			new WC_Order( 12, 'trash' ),
			new G2rdWooRefundStub( 13 ),
			// Panier abandonné au paiement : WooCommerce déclare ce statut.
			new WC_Order( 14, 'checkout-draft' ),
		];

		$order = static fn( int $id, string $status ): object => (object) [
			'id'             => $id,
			'invoice_no'     => 'INV-' . $id,
			'status'         => $status,
			'payment_status' => 'paid',
			'mode'           => 'live',
			'currency'       => 'EUR',
			'total_amount'   => 12050.0,
			'total_refund'   => 0,
			'created_at'     => '2026-12-01 10:00:00',
			'completed_at'   => null,
			'customer_id'    => 7,
			'note'           => 'Sonnez deux fois',
			'ip_address'     => '203.0.113.9',
			'uuid'           => 'UUIDSECRET123',
			'config'         => [ 'x' => 'META_SECRET' ],
		];
		$GLOBALS['g2rd_fct_orders'] = [ $order( 1, 'completed' ), $order( 2, 'processing' ), $order( 3, 'completed' ) ];
		$GLOBALS['g2rd_fct_items']  = [
			(object) [
				'id'         => 5,
				'order_id'   => 1,
				'post_id'    => 99,
				'object_id'  => 100,
				'post_title' => 'Audit SEO',
				'title'      => 'Formule Pro',
				'quantity'   => 2,
				'unit_price' => 6025.0,
				'line_total' => 12050.0,
				'other_info' => 'META_SECRET',
				'line_meta'  => 'META_SECRET',
			],
		];
	}

	protected function tearDown(): void {
		unset( $GLOBALS['g2rd_option_store']['g2rd_theme_features'] );
	}

	/** @dataProvider feature_states */
	public function test_each_setting_controls_only_its_own_tools( array $features, array $present, array $absent, int $count ): void {
		$GLOBALS['g2rd_option_store']['g2rd_theme_features'] = $features;
		$abilities = new \G2RD\McpAbilities();

		$this->assertCount( $count, $abilities->list_tools() );
		foreach ( $present as $tool ) {
			$this->assertNotNull( $abilities->get( $tool ), $tool );
			$this->assertFalse( $abilities->call( $tool, [ 'id' => 1 === count( $features ) && isset( $features['mcp_woo_orders'] ) ? 10 : 1 ], [ 'user_id' => 1 ] )['isError'], $tool );
		}
		foreach ( $absent as $tool ) {
			$this->assertNull( $abilities->get( $tool ), $tool );
			$this->assertTrue( $abilities->call( $tool, [ 'id' => 1 ], [ 'user_id' => 1 ] )['isError'], $tool );
		}
	}

	public static function feature_states(): array {
		$cart = [ 'g2rd_list-orders', 'g2rd_get-order' ];
		$woo  = [ 'g2rd_list-woo-orders', 'g2rd_get-woo-order' ];

		return [
			'jamais réglé' => [ [], [], array_merge( $cart, $woo ), 58 ],
			'FluentCart'   => [ [ 'mcp_fluentcart_orders' => true ], $cart, $woo, 60 ],
			'WooCommerce'  => [ [ 'mcp_woo_orders' => true ], $woo, $cart, 60 ],
		];
	}

	public function test_woo_output_carries_no_personal_data_or_access_key(): void {
		$json = json_encode( [ McpWooOrders::list_orders( [] ), McpWooOrders::get_order( [ 'id' => 10 ] ) ] );

		foreach ( array_merge( self::SECRETS, [ 'customer' ] ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $json, $secret );
		}
		$this->assertStringContainsString( 'Audit SEO', $json );
	}

	public function test_cart_output_carries_no_personal_data_or_access_key(): void {
		$json = json_encode( [ McpFluentCartOrders::list_orders( [] ), McpFluentCartOrders::get_order( [ 'id' => 1 ] ) ] );

		foreach ( array_merge( self::SECRETS, [ 'customer' ] ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $json, $secret );
		}
	}

	public function test_cart_amounts_stay_in_cents_and_dates_are_utc(): void {
		$order = McpFluentCartOrders::get_order( [ 'id' => 1 ] );

		$this->assertSame( 12050, $order['order']['total_cents'] );
		$this->assertSame( '2026-12-01T10:00:00+00:00', $order['order']['created_at'] );
		$this->assertNull( $order['order']['completed_at'] );
		$this->assertSame( 6025, $order['order']['items'][0]['unit_price_cents'] );
	}

	public function test_lists_are_paged_and_filtered(): void {
		$page = McpFluentCartOrders::list_orders( [ 'per_page' => 2, 'page' => 2 ] );
		$this->assertSame( 3, $page['total'] );
		$this->assertSame( [ 1 ], array_column( $page['orders'], 'id' ) );
		$this->assertSame( 2, McpFluentCartOrders::list_orders( [ 'status' => 'completed' ] )['total'] );
		$this->assertSame( 1, McpWooOrders::list_orders( [ 'status' => 'wc-completed' ] )['total'] );
		$this->assertSame( 3, McpFluentCartOrders::list_orders( [ 'date_from' => '2026-12-01', 'date_to' => '2026-12-01' ] )['total'] );
		$this->assertSame( 0, McpFluentCartOrders::list_orders( [ 'date_from' => '2026-12-02' ] )['total'] );
	}

	public function test_get_refuses_what_the_list_does_not_show(): void {
		$this->assertSame( 2, McpWooOrders::list_orders( [] )['total'] );
		foreach ( [ 12, 13, 14, 999, 0 ] as $id ) {
			$this->assertFalse( McpWooOrders::get_order( [ 'id' => $id ] )['ok'], (string) $id );
		}
		$this->assertFalse( McpFluentCartOrders::get_order( [ 'id' => 999 ] )['ok'] );
	}

	/** @dataProvider bad_filters */
	public function test_unknown_filters_are_refused_instead_of_ignored( array $args ): void {
		$this->assertFalse( McpWooOrders::list_orders( $args )['ok'] );
		$this->assertFalse( McpFluentCartOrders::list_orders( $args )['ok'] );
	}

	public static function bad_filters(): array {
		return [
			'opérateur de date' => [ [ 'date_from' => '>2026-01-01' ] ],
			'date impossible'   => [ [ 'date_to' => '2026-02-30' ] ],
			'statut inconnu'    => [ [ 'status' => 'any' ] ],
		];
	}
}
