<?php

declare( strict_types=1 );

use G2RD\McpAbilities;
use G2RD\McpAuthorization;
use PHPUnit\Framework\TestCase;

/**
 * Permissions granulaires des jetons MCP.
 */
final class McpAuthorizationTest extends TestCase {

	public function test_legacy_token_keeps_old_tools_and_never_gets_new_writes(): void {
		$this->assertTrue( McpAuthorization::allows( null, 'g2rd_create-post' ) );
		$this->assertTrue( McpAuthorization::allows( null, 'tiers_outil' ) );
		$this->assertFalse( McpAuthorization::allows( null, 'g2rd_add-woo-order-note' ) );
		$this->assertFalse( McpAuthorization::allows( null, 'g2rd_update-form' ) );
	}

	public function test_explicit_permissions_are_the_only_ones_granted(): void {
		$granted = [ 'woocommerce.orders.write' ];

		$this->assertTrue( McpAuthorization::allows( $granted, 'g2rd_add-woo-order-note' ) );
		$this->assertTrue( McpAuthorization::allows( $granted, 'mcp/tools-list' ) );
		$this->assertFalse( McpAuthorization::allows( $granted, 'g2rd_list-woo-orders' ) );
		$this->assertFalse( McpAuthorization::allows( $granted, 'tiers_outil' ) );
		$this->assertFalse( McpAuthorization::allows( [], 'g2rd_get-post' ) );
	}

	public function test_composite_and_batch_require_every_permission(): void {
		$this->assertFalse( McpAuthorization::allows( [ 'wordpress.posts.write' ], 'g2rd_create-full-post' ) );

		$batch = [ 'operations' => [ [ 'tool' => 'g2rd_create-post' ], [ 'tool' => 'g2rd_delete-post' ] ] ];
		$this->assertFalse( McpAuthorization::allows_call( [ 'wordpress.batch', 'wordpress.posts.write' ], 'g2rd_batch', $batch ) );
		$this->assertTrue( McpAuthorization::allows_call( [ 'wordpress.batch', 'wordpress.posts.write', 'wordpress.posts.delete' ], 'g2rd_batch', $batch ) );

		// Un jeton historique ne glisse pas une écriture nouvelle dans un lot.
		$sneaky = [ 'operations' => [ [ 'tool' => 'g2rd_add-woo-order-note' ] ] ];
		$this->assertFalse( McpAuthorization::allows_call( null, 'g2rd_batch', $sneaky ) );
	}

	public function test_post_permissions_do_not_reach_orders_products_or_media(): void {
		foreach ( [ 1 => 'post', 2 => 'shop_order', 3 => 'product', 4 => 'attachment', 5 => 'portfolio' ] as $id => $type ) {
			$GLOBALS['g2rd_post_store'][ $id ] = (object) [ 'ID' => $id, 'post_type' => $type ];
		}
		$granted = [ 'wordpress.posts.read', 'wordpress.posts.write', 'wordpress.batch' ];

		foreach ( [ 1, 5, 99 ] as $id ) {
			$this->assertTrue( McpAuthorization::allows_call( $granted, 'g2rd_get-post-meta', [ 'post_id' => $id ] ), (string) $id );
		}
		foreach ( [ 2, 3, 4 ] as $id ) {
			$this->assertFalse( McpAuthorization::allows_call( $granted, 'g2rd_get-post-meta', [ 'post_id' => $id ] ), (string) $id );
			$batch = [ 'operations' => [ [ 'tool' => 'g2rd_update-post-meta', 'arguments' => [ 'post_id' => $id ] ] ] ];
			$this->assertFalse( McpAuthorization::allows_call( $granted, 'g2rd_batch', $batch ), (string) $id );
		}
		$this->assertFalse( McpAuthorization::allows_call( $granted, 'g2rd_list-posts', [ 'post_type' => 'shop_order' ] ) );
		$this->assertFalse( McpAuthorization::allows_call( $granted, 'g2rd_create-post', [ 'post_type' => 'product', 'post_id' => 1 ] ) );
		$this->assertTrue( McpAuthorization::allows_call( $granted, 'g2rd_list-posts', [] ) );
		// Les jetons sans permissions explicites gardent leur comportement.
		$this->assertTrue( McpAuthorization::allows_call( null, 'g2rd_get-post-meta', [ 'post_id' => 2 ] ) );

		unset( $GLOBALS['g2rd_post_store'] );
	}

	public function test_every_core_tool_has_a_declared_permission(): void {
		foreach ( ( new McpAbilities() )->list_tools() as $tool ) {
			if ( 0 !== strpos( $tool['name'], 'g2rd_' ) ) {
				continue;
			}
			$this->assertStringStartsNotWith( 'ext.', McpAuthorization::permission_of( $tool['name'] ), $tool['name'] );
		}
	}

	public function test_listing_shows_only_what_the_token_may_call(): void {
		$abilities = new McpAbilities();
		$names     = static fn( array $gate ): array => array_column( $abilities->list_tools( $gate ), 'name' );

		$this->assertSame( [ 'g2rd_get-post', 'g2rd_get-post-meta', 'g2rd_list-posts' ], $this->sorted( $names( [ 'permissions' => [ 'wordpress.posts.read' ], 'scope' => 'editor' ] ) ) );
		$this->assertSame( [], $names( [ 'permissions' => [ 'wordpress.posts.write' ], 'scope' => 'read_only' ] ) );
		$this->assertContains( 'g2rd_create-post', $names( [ 'permissions' => null, 'scope' => 'read_only' ] ) );
	}

	private function sorted( array $names ): array {
		sort( $names );

		return $names;
	}

	public function test_only_core_or_external_permissions_are_assignable(): void {
		$this->assertTrue( McpAuthorization::is_assignable( 'wordpress.posts.read' ) );
		$this->assertTrue( McpAuthorization::is_assignable( 'ext.facture_list' ) );
		$this->assertFalse( McpAuthorization::is_assignable( 'developer.php.execute' ) );
		$this->assertFalse( McpAuthorization::is_assignable( '*' ) );
	}
}
