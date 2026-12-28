<?php
/**
 * Tâche planifiée MCP : alerte unique, purge suspendue sur chaîne rompue.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAnomalyDetector;
use G2RD\McpAuditLog;
use G2RD\McpEncryption;
use G2RD\McpMaintenance;
use G2RD\McpRateLimiter;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/SqliteWpdb.php';

final class McpMaintenanceTest extends TestCase {

	private object $previous;

	protected function setUp(): void {
		global $wpdb, $g2rd_wp_mail_log, $g2rd_option_store;
		$this->previous    = $wpdb;
		$wpdb              = new SqliteWpdb();
		$g2rd_wp_mail_log  = [];
		$g2rd_option_store = [ 'admin_email' => 'admin@example.test' ];
	}

	protected function tearDown(): void {
		global $wpdb, $g2rd_option_store;
		$wpdb              = $this->previous;
		$g2rd_option_store = [];
	}

	private function maintenance( array $anomalies = [] ): McpMaintenance {
		$crypto   = new McpEncryption();
		$detector = $this->createMock( McpAnomalyDetector::class );
		$detector->method( 'detect' )->willReturn( $anomalies );

		return new McpMaintenance( new McpAuditLog( $crypto ), new McpRateLimiter( $crypto ), $detector );
	}

	public function test_broken_chain_alerts_once_and_is_reported(): void {
		global $wpdb, $g2rd_wp_mail_log, $g2rd_option_store;
		$audit = new McpAuditLog( new McpEncryption() );
		$audit->log( [ 'ability_name' => 'a', 'decision' => 'allowed' ] );
		$wpdb->query( "UPDATE wp_g2rd_mcp_audit_log SET decision = 'denied'" );

		$this->maintenance()->run();
		$this->maintenance()->run();

		$this->assertCount( 1, $g2rd_wp_mail_log );
		$this->assertFalse( $g2rd_option_store[ McpMaintenance::REPORT_OPTION ]['valid'] );
	}

	public function test_only_serious_anomalies_are_mailed_once_per_subject(): void {
		global $g2rd_wp_mail_log;
		$anomalies = [
			[ 'type' => 'brute_force', 'severity' => 'high', 'detail' => [ 'ip_address' => '10.0.0.1', 'denial_count' => 6 ] ],
			[ 'type' => 'volume_spike', 'severity' => 'medium', 'detail' => [] ],
		];

		$this->maintenance( $anomalies )->run();
		$this->maintenance( $anomalies )->run();

		$this->assertCount( 1, $g2rd_wp_mail_log );
		$this->assertStringContainsString( '10.0.0.1', $g2rd_wp_mail_log[0]['message'] );
	}
}
