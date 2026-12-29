<?php
/**
 * Intégrations : outils absents sans l'extension, aucun secret ACF, permissions explicites.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAuthorization;
use G2RD\McpIntegrations;
use PHPUnit\Framework\TestCase;

final class McpIntegrationsTest extends TestCase {

	public function test_plugin_tools_need_the_plugin_and_an_explicit_permission(): void {
		$this->assertArrayNotHasKey( 'g2rd_get-acf-fields', McpIntegrations::tools() );

		foreach ( [ 'g2rd_list-integrations', 'g2rd_get-capabilities', 'g2rd_get-security-status', 'g2rd_get-acf-fields' ] as $tool ) {
			$this->assertFalse( McpAuthorization::allows( null, $tool ), $tool );
		}
	}

	public function test_a_password_is_withheld_even_inside_a_group(): void {
		$method = new \ReflectionMethod( McpIntegrations::class, 'without_secrets' );
		$method->setAccessible( true );

		$this->assertSame( '[withheld]', $method->invoke( null, [ 'type' => 'password', 'value' => 's3cret' ] ) );
		$this->assertSame( '[withheld]', $method->invoke( null, [ 'type' => 'group', 'value' => [ 'k' => 's3cret' ], 'sub_fields' => [ [ 'type' => 'password' ] ] ] ) );
		$this->assertSame( '[withheld]', $method->invoke( null, [ 'type' => 'flexible_content', 'value' => [], 'layouts' => [ [ 'sub_fields' => [ [ 'type' => 'password' ] ] ] ] ] ) );
		$this->assertSame( 'ok', $method->invoke( null, [ 'type' => 'text', 'value' => 'ok' ] ) );
	}
}
