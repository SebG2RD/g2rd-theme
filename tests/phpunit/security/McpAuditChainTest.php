<?php
/**
 * Chaîne du journal MCP : écriture, relecture, falsification, suppression, purge.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAuditLog;
use G2RD\McpEncryption;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/SqliteWpdb.php';

final class McpAuditChainTest extends TestCase {

	private McpAuditLog $audit;
	private SqliteWpdb $db;
	private object $previous;

	protected function setUp(): void {
		global $wpdb, $g2rd_option_store;
		$this->previous = $wpdb;
		$wpdb           = new SqliteWpdb();
		$this->db       = $wpdb;
		unset( $g2rd_option_store['g2rd_mcp_audit_head'], $g2rd_option_store['g2rd_mcp_audit_checkpoint'], $g2rd_option_store['g2rd_mcp_audit_baseline'] );
		$this->audit = new McpAuditLog( new McpEncryption() );
	}

	protected function tearDown(): void {
		global $wpdb;
		$wpdb = $this->previous;
	}

	private function add( int $count, array $extra = [] ): void {
		for ( $i = 0; $i < $count; $i++ ) {
			$this->assertGreaterThan(
				0,
				$this->audit->log( $extra + [ 'user_id' => 1, 'token_id' => 2, 'ip_address' => '10.0.0.1', 'ability_name' => 'g2rd_list-posts', 'input' => [ $i ], 'decision' => 'allowed', 'execution_ms' => 5 ] )
			);
		}
	}

	private function age( string $where, int $days ): void {
		// Antidate et rechaîne : simule des lignes écrites il y a $days jours.
		$rows = $this->db->get_results( "SELECT * FROM wp_g2rd_mcp_audit_log ORDER BY id" );
		$this->db->query( 'DELETE FROM wp_g2rd_mcp_audit_log' );
		$this->db->query( "DELETE FROM sqlite_sequence WHERE name = 'wp_g2rd_mcp_audit_log'" );
		unset( $GLOBALS['g2rd_option_store']['g2rd_mcp_audit_head'] );
		foreach ( $rows as $row ) {
			$match = str_contains( $where, ',' . $row['id'] . ',' );
			$GLOBALS['g2rd_current_time'] = $match ? gmdate( 'Y-m-d H:i:s', time() - $days * 86400 ) : substr( $row['created_at'], 0, 19 );
			$this->audit->log( [ 'input' => $row['id'] ] + $row );
		}
		unset( $GLOBALS['g2rd_current_time'] );
	}

	public function test_untouched_chain_is_valid_once_read_back(): void {
		$this->add( 3 );
		$this->assertSame( [ 'valid' => true, 'checked' => 3, 'broken_at' => null ], $this->audit->verify_integrity() );
	}

	public function test_oversized_values_are_cut_before_hashing(): void {
		$this->add( 1, [ 'ability_name' => str_repeat( 'a', 300 ), 'execution_ms' => 999999 ] );
		$this->assertTrue( $this->audit->verify_integrity()['valid'] );
		$this->assertSame( 100, strlen( $this->db->get_var( 'SELECT ability_name FROM wp_g2rd_mcp_audit_log' ) ) );
	}

	public function test_modified_row_is_detected(): void {
		$this->add( 3 );
		$this->db->query( "UPDATE wp_g2rd_mcp_audit_log SET decision = 'denied' WHERE id = 2" );
		$this->assertSame( 2, $this->audit->verify_integrity()['broken_at'] );
	}

	public function test_deleted_row_is_detected(): void {
		$this->add( 3 );
		$this->db->query( 'DELETE FROM wp_g2rd_mcp_audit_log WHERE id = 2' );
		$this->assertFalse( $this->audit->verify_integrity()['valid'] );
	}

	public function test_truncated_tail_is_detected_even_after_a_new_entry(): void {
		$this->add( 3 );
		$this->db->query( 'DELETE FROM wp_g2rd_mcp_audit_log WHERE id = 3' );
		$this->assertFalse( $this->audit->verify_integrity()['valid'] );
		$this->add( 1 );
		$this->assertFalse( $this->audit->verify_integrity()['valid'] );
	}

	public function test_forged_tombstone_is_detected(): void {
		$this->add( 3 );
		$this->db->query( "UPDATE wp_g2rd_mcp_audit_log SET purged_mac = 'x', decision = 'denied' WHERE id = 2" );
		$this->assertFalse( $this->audit->verify_integrity()['valid'] );
	}

	public function test_legacy_rows_before_the_baseline_are_not_verified(): void {
		$this->db->query( "INSERT INTO wp_g2rd_mcp_audit_log (created_at, chain_hash) VALUES ('2026-01-01 00:00:00', 'ancien')" );
		$this->audit->set_baseline();
		$this->add( 2 );
		$this->assertSame( [ 'valid' => true, 'checked' => 2, 'broken_at' => null ], $this->audit->verify_integrity() );
	}

	public function test_purge_keeps_recent_writes_and_the_chain(): void {
		$this->add( 2 );
		$this->add( 1, [ 'ability_name' => 'g2rd_delete-post' ] );
		$this->add( 2 );
		$this->age( ',1,2,3,4,', 40 );

		$this->audit->purge();

		$rows = $this->db->get_results( 'SELECT id, ip_address, purged_mac FROM wp_g2rd_mcp_audit_log ORDER BY id' );
		$this->assertSame( [ '3', '4', '5' ], array_column( $rows, 'id' ), 'Le préfixe purgé est supprimé' );
		$this->assertSame( '10.0.0.1', $rows[0]['ip_address'], 'Écriture autorisée : gardée un an' );
		$this->assertSame( '', $rows[1]['ip_address'], 'Ligne expirée derrière elle : vidée' );
		$this->assertTrue( $this->audit->verify_integrity()['valid'] );

		$this->db->query( 'DELETE FROM wp_g2rd_mcp_audit_log WHERE id = 3' );
		$this->assertFalse( $this->audit->verify_integrity()['valid'] );
	}

	public function test_csv_export_neutralises_formulas(): void {
		$this->add( 1, [ 'user_agent' => '=HYPERLINK("x")' ] );
		$this->assertStringContainsString( "\"'=HYPERLINK", $this->audit->export() );
	}
}
