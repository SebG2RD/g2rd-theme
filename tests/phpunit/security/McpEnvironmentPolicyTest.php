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
		unset( $GLOBALS['g2rd_is_ssl'], $GLOBALS['g2rd_environment'] );
	}

	/**
	 * @param array<string, string> $headers
	 * @return array{status: int, message: string}|null
	 */
	private function violation( array $headers = [], string $body = '{}', string $remote = '198.51.100.7' ): ?array {
		$_SERVER['REMOTE_ADDR'] = $remote;
		$request                = new \WP_REST_Request();
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_body( $body );

		return ( new McpEnvironmentPolicy( [ self::PROXY ] ) )->transport_violation( $request );
	}

	public function test_https_request_without_browser_headers_passes(): void {
		$this->assertNull( $this->violation() );
	}

	public function test_cleartext_is_refused_outside_a_local_environment(): void {
		$GLOBALS['g2rd_is_ssl'] = false;

		foreach ( [ 'production', 'staging', 'development' ] as $environment ) {
			$GLOBALS['g2rd_environment'] = $environment;
			$this->assertSame( 403, $this->violation()['status'], $environment );
		}

		$GLOBALS['g2rd_environment'] = 'local';
		$this->assertNull( $this->violation() );
	}

	public function test_forwarded_proto_counts_only_from_a_declared_proxy(): void {
		$GLOBALS['g2rd_is_ssl'] = false;
		$headers                = [ 'x-forwarded-proto' => 'https' ];

		$this->assertNull( $this->violation( $headers, '{}', self::PROXY ) );
		$this->assertSame( 403, $this->violation( $headers )['status'] );
	}

	public function test_origin_must_be_the_site_itself(): void {
		$this->assertNull( $this->violation( [ 'origin' => 'https://example.test' ] ) );
		$this->assertSame( 403, $this->violation( [ 'origin' => 'https://evil.test' ] )['status'] );
		$this->assertSame( 403, $this->violation( [ 'origin' => 'null' ] )['status'] );
	}

	public function test_host_must_be_the_site_itself(): void {
		$this->assertNull( $this->violation( [ 'host' => 'Example.test:443' ] ) );
		$this->assertSame( 403, $this->violation( [ 'host' => 'evil.test' ] )['status'] );
	}

	public function test_oversized_requests_are_refused(): void {
		// Le plus gros appel légitime : 3 Mio d'arguments mis en file de confirmation.
		$this->assertNull( $this->violation( [], str_repeat( 'a', 3 * 1024 * 1024 + 2000 ) ) );
		$this->assertSame( 413, $this->violation( [], str_repeat( 'a', 4 * 1024 * 1024 + 1 ) )['status'] );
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
