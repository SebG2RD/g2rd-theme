<?php

namespace G2RD\Tests;

use G2RD\McpAuthorization;
use G2RD\McpSiteStructure;
use PHPUnit\Framework\TestCase;

/**
 * Menus et taxonomies : contrôles avant mise en file, risque des suppressions.
 */
class McpSiteStructureTest extends TestCase {

	public function test_a_menu_item_needs_a_target(): void {
		$this->assertNotSame( '', McpSiteStructure::validate( 'g2rd_add-menu-item', [ 'menu_id' => 1 ] ) );
		$this->assertNotSame( '', McpSiteStructure::validate( 'g2rd_add-menu-item', [ 'menu_id' => 1, 'title' => 'x', 'url' => 'javascript:alert(1)' ] ) );
		$this->assertSame( '', McpSiteStructure::validate( 'g2rd_add-menu-item', [ 'menu_id' => 1, 'title' => 'x', 'url' => 'https://example.com/a' ] ) );
	}

	public function test_deletions_have_their_own_permission_and_a_high_risk(): void {
		foreach ( [ 'g2rd_delete-term', 'g2rd_delete-menu-item' ] as $tool ) {
			$this->assertSame( 3, McpAuthorization::risk_of( $tool ) );
		}
	}
}
