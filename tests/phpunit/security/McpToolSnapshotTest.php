<?php
/**
 * Fige les droits exigés par chaque outil du cœur : un refactoring du registre
 * ne doit rien ouvrir de plus, en particulier aux jetons sans permissions.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAbilities;
use G2RD\McpAuthorization;
use PHPUnit\Framework\TestCase;

final class McpToolSnapshotTest extends TestCase {

	private const FIXTURE = __DIR__ . '/../support/mcp-core-tools.txt';

	private const FEATURES = [ 'mcp_fluent_forms', 'mcp_fluentcart_orders', 'mcp_woo_orders', 'mcp_fluent_forms_write', 'mcp_fluentcart_write', 'mcp_woo_order_notes' ];

	protected function setUp(): void {
		\remove_all_filters( 'g2rd_mcp_abilities' );
		$GLOBALS['g2rd_option_store']['g2rd_theme_features'] = \array_fill_keys( self::FEATURES, true );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['g2rd_option_store']['g2rd_theme_features'] );
	}

	public function test_core_tools_keep_their_requirements(): void {
		$abilities = new McpAbilities();
		$lines     = [];
		$property  = new \ReflectionProperty( McpAbilities::class, 'registry' );
		$property->setAccessible( true ); // Requis avant PHP 8.1.
		foreach ( \array_keys( $property->getValue( $abilities ) ) as $name ) {
			$definition = $abilities->get( $name );
			$lines[]    = \implode( ' ', [
				$name,
				$definition['required_scope'],
				$definition['wp_capability'],
				McpAuthorization::permission_of( $name ),
				McpAuthorization::allows( null, $name ) ? 'legacy' : 'explicit',
			] );
		}
		\sort( $lines );
		$snapshot = \implode( "\n", $lines ) . "\n";

		if ( ! \is_file( self::FIXTURE ) ) {
			\file_put_contents( self::FIXTURE, $snapshot );
		}

		$this->assertSame( \str_replace( "\r", '', (string) \file_get_contents( self::FIXTURE ) ), $snapshot );
	}
}
