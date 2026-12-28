<?php

declare( strict_types=1 );

use G2RD\McpAbilities;
use PHPUnit\Framework\TestCase;

/**
 * Branchement des écritures dans les extensions : réglages coupés par défaut.
 */
final class McpWriteAdaptersWiringTest extends TestCase {

	private const TOOLS = [
		'mcp_fluent_forms_write' => [ 'g2rd_update-form', 'g2rd_update-form-entry-status', 'g2rd_add-form-entry-note' ],
		'mcp_fluentcart_write'   => [ 'g2rd_add-fluentcart-order-note' ],
		'mcp_woo_order_notes'    => [ 'g2rd_add-woo-order-note' ],
	];

	protected function tearDown(): void {
		unset( $GLOBALS['g2rd_option_store']['g2rd_theme_features'] );
	}

	public function test_write_tools_are_absent_by_default(): void {
		$abilities = new McpAbilities();
		foreach ( \array_merge( ...\array_values( self::TOOLS ) ) as $tool ) {
			$this->assertNull( $abilities->get( $tool ), $tool );
			$this->assertNull( McpAbilities::write_adapter( $tool ), $tool );
		}
	}

	public function test_each_setting_opens_only_its_own_tools(): void {
		foreach ( self::TOOLS as $feature => $tools ) {
			$GLOBALS['g2rd_option_store']['g2rd_theme_features'] = [ $feature => true ];
			$abilities = new McpAbilities();
			foreach ( self::TOOLS as $other => $names ) {
				foreach ( $names as $name ) {
					$this->assertSame( $other === $feature, null !== $abilities->get( $name ), "$feature / $name" );
				}
			}
		}
	}

	public function test_invalid_request_is_refused_before_queuing(): void {
		$GLOBALS['g2rd_option_store']['g2rd_theme_features'] = [ 'mcp_woo_order_notes' => true ];

		$result = ( new McpAbilities() )->call( 'g2rd_add-woo-order-note', [ 'order_id' => 'x' ], [ 'scope' => 'editor' ] );

		$this->assertTrue( $result['isError'] );
	}
}
