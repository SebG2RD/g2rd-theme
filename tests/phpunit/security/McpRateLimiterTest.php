<?php
/**
 * Compteurs atomiques du serveur MCP : quotas, échecs d'authentification, places simultanées.
 *
 * @package    G2RD\Tests
 * @since      1.12.0
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpEncryption;
use G2RD\McpRateLimiter;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/SqliteWpdb.php';

final class McpRateLimiterTest extends TestCase {

	private McpRateLimiter $limiter;
	private SqliteWpdb $db;
	private object $previous;

	protected function setUp(): void {
		global $wpdb;
		$this->previous = $wpdb;
		$wpdb           = new SqliteWpdb();
		$this->db       = $wpdb;
		$this->limiter  = new McpRateLimiter( new McpEncryption() );
	}

	protected function tearDown(): void {
		global $wpdb;
		$wpdb = $this->previous;
	}

	public function test_quota_allows_up_to_the_limit_per_subject(): void {
		for ( $i = 0; $i < McpRateLimiter::LIMITS['ip']; $i++ ) {
			$this->assertTrue( $this->limiter->allow( 'ip', '192.0.2.1' ) );
		}
		$this->assertFalse( $this->limiter->allow( 'ip', '192.0.2.1' ) );
		$this->assertTrue( $this->limiter->allow( 'ip', '192.0.2.2' ) );
		$this->assertTrue( $this->limiter->allow( 'token', '192.0.2.1' ) );
	}

	public function test_a_grouped_call_consumes_its_whole_cost(): void {
		$this->assertTrue( $this->limiter->allow( 'write', '4', McpRateLimiter::LIMITS['write'] ) );
		$this->assertFalse( $this->limiter->allow( 'write', '4' ) );
	}

	public function test_subject_is_never_stored_in_clear(): void {
		$this->limiter->allow( 'ip', '192.0.2.9' );
		$this->assertStringNotContainsString( '192.0.2.9', $this->db->get_var( 'SELECT bucket FROM wp_g2rd_mcp_counters' ) );
	}

	public function test_auth_failures_are_counted(): void {
		for ( $i = 1; $i <= 7; $i++ ) {
			$this->assertSame( $i, $this->limiter->auth_failure( '10.0.0.5' ) );
		}
	}

	public function test_unavailable_store_refuses(): void {
		$this->db->pdo->exec( 'DROP TABLE wp_g2rd_mcp_counters' );
		$this->db->pdo->setAttribute( \PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT );
		$this->assertFalse( $this->limiter->allow( 'ip', '10.0.0.1' ) );
	}

	public function test_prune_removes_expired_windows_only(): void {
		$this->limiter->allow( 'ip', '10.0.0.1' );
		$this->db->query( "INSERT INTO wp_g2rd_mcp_counters VALUES ('vieux', 3, 1)" );
		$this->limiter->prune();
		$this->assertSame( '1', $this->db->get_var( 'SELECT COUNT(*) FROM wp_g2rd_mcp_counters' ) );
	}
}
