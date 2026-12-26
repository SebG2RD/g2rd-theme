<?php
/**
 * Tests — McpEnvironmentPolicy : adresse du client et règles de transport.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpEnvironmentPolicy;
use PHPUnit\Framework\TestCase;

final class McpEnvironmentPolicyTest extends TestCase {

	private const PROXY = '10.0.0.1';

	protected function tearDown(): void {
		unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
	}

	private function ip( string $remote, string $forwarded ): string {
		$_SERVER['REMOTE_ADDR']          = $remote;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;

		return ( new McpEnvironmentPolicy( [ self::PROXY, '10.0.0.2' ] ) )->client_ip();
	}

	public function test_a_forged_leftmost_entry_is_ignored(): void {
		$this->assertSame( '203.0.113.9', $this->ip( self::PROXY, '1.2.3.4, 203.0.113.9' ) );
	}

	public function test_declared_proxies_are_skipped_from_the_right(): void {
		$this->assertSame( '203.0.113.9', $this->ip( self::PROXY, '1.2.3.4, 203.0.113.9, 10.0.0.2' ) );
	}

	public function test_header_from_an_unknown_peer_is_ignored(): void {
		$this->assertSame( '198.51.100.7', $this->ip( '198.51.100.7', '1.2.3.4' ) );
	}

	public function test_unreadable_entry_falls_back_to_the_peer(): void {
		$this->assertSame( self::PROXY, $this->ip( self::PROXY, '1.2.3.4, garbage' ) );
	}
}
