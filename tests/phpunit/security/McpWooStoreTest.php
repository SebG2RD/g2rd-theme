<?php
/**
 * Boutique WooCommerce : permissions et risque. Les règles de stock, coupon, statut et
 * remboursement dépendent de WooCommerce : vérifiées sur un site.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAuthorization;
use G2RD\McpWooStore;
use PHPUnit\Framework\TestCase;

final class McpWooStoreTest extends TestCase {

	public function test_store_tools_need_their_own_permission(): void {
		foreach ( \array_keys( McpWooStore::read_tools() + McpWooStore::tools() ) as $tool ) {
			$this->assertFalse( McpAuthorization::allows( null, $tool ), $tool );
			$this->assertFalse( McpAuthorization::allows( [ 'woocommerce.orders.write', 'woocommerce.orders.read' ], $tool ), $tool );
		}
	}

	public function test_refund_rule(): void {
		$this->assertSame( '', McpWooStore::refund_rule( 40.0, 15.5, 2, '24.50', '15.50' ) );
		foreach ( [ [ '24.51', '15.50' ], [ '0', '15.50' ], [ '1.005', '15.50' ], [ '10', '0' ] ] as [ $amount, $expected ] ) {
			$this->assertNotSame( '', McpWooStore::refund_rule( 40.0, 15.5, 2, $amount, $expected ), "$amount/$expected" );
		}
	}

	public function test_money_operations_carry_the_highest_risk(): void {
		$this->assertSame( 3, McpAuthorization::risk_of( 'g2rd_create-woo-refund' ) );
		$this->assertSame( 3, McpAuthorization::risk_of( 'g2rd_update-woo-order-status' ) );
		$this->assertSame( 2, McpAuthorization::risk_of( 'g2rd_save-woo-coupon' ) );
	}
}
