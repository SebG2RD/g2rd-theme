<?php
/**
 * Contrôle d'accès face aux intrusions : blocage, quotas, journal non inondable.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAuditLog;
use G2RD\McpEncryption;
use G2RD\McpRateLimiter;
use G2RD\McpSecurityGate;
use G2RD\McpTokenManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/SqliteWpdb.php';

final class McpGateIntrusionTest extends TestCase {

	private const IP = '198.51.100.7';

	private McpSecurityGate $gate;
	private McpRateLimiter $limiter;
	private SqliteWpdb $db;
	private object $previous;
	private string $token;

	protected function setUp(): void {
		global $wpdb, $g2rd_wpdb_get_row_return, $g2rd_option_store;
		$this->previous    = $wpdb;
		$wpdb              = new SqliteWpdb();
		$this->db          = $wpdb;
		$g2rd_option_store = [];

		$crypto        = new McpEncryption();
		$audit         = new McpAuditLog( $crypto );
		$tokens        = new McpTokenManager( $crypto, $audit );
		$this->limiter = new McpRateLimiter( $crypto );
		$this->gate    = new McpSecurityGate( $tokens, $this->limiter, $audit );

		$wpdb->pdo->exec( 'CREATE TABLE wp_g2rd_mcp_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, token_name TEXT, token_hash TEXT, token_prefix TEXT, scope TEXT, permissions TEXT, allowed_ips TEXT, expires_at TEXT, created_at TEXT, site_hash TEXT, environments TEXT, security_version INTEGER, revoked_at TEXT, last_used_at TEXT, last_used_ip TEXT)' );
		$this->token              = $tokens->create_token( 1, 't', 'editor' )['token'];
		$g2rd_wpdb_get_row_return = null;
		$this->row                = $this->db->get_results( 'SELECT * FROM wp_g2rd_mcp_tokens' )[0];
	}

	/** @var array<string, mixed> */
	private array $row;

	protected function tearDown(): void {
		global $wpdb, $g2rd_wpdb_get_row_return, $g2rd_option_store;
		$wpdb                     = $this->previous;
		$g2rd_wpdb_get_row_return = null;
		$g2rd_option_store        = [];
	}

	/** Le double wpdb rend la ligne du jeton pour le bon jeton seulement. */
	private function call( string $token, string $tool = 'g2rd_list-posts', string $scope = 'read_only', mixed $input = [] ): string {
		global $g2rd_wpdb_get_row_return;
		$g2rd_wpdb_get_row_return = $token === $this->token ? $this->row : null;
		$result                   = $this->gate->authorize( $token, $scope, 'read', $tool, $input, self::IP );

		return $result['allowed'] ? 'allowed' : $result['denial_code'];
	}

	private function logged( string $code ): int {
		return (int) $this->db->get_var( "SELECT COUNT(*) FROM wp_g2rd_mcp_audit_log WHERE denial_reason LIKE '[{$code}]%'" );
	}

	public function test_bad_tokens_lock_the_address_and_stop_filling_the_log(): void {
		for ( $i = 0; $i < McpRateLimiter::AUTH_FAILURE_THRESHOLD; $i++ ) {
			$this->assertSame( 'invalid_token', $this->call( 'faux' ) );
		}
		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertSame( 'ip_locked_out', $this->call( 'faux' ) );
		}

		$this->assertSame( McpRateLimiter::AUTH_FAILURE_THRESHOLD, $this->logged( 'invalid_token' ) );
		$this->assertSame( 1, $this->logged( 'ip_locked_out' ) );
	}

	public function test_a_valid_token_is_not_locked_out_by_someone_else_on_its_address(): void {
		for ( $i = 0; $i < 10; $i++ ) {
			$this->call( 'faux' );
		}

		$this->assertSame( 'allowed', $this->call( $this->token ) );
		// Et un succès ne remet pas le compteur à zéro pour l'attaquant.
		$this->assertSame( 'ip_locked_out', $this->call( 'faux' ) );
	}

	public function test_refused_address_is_logged_once_and_spares_the_owner_quota(): void {
		$this->row['allowed_ips'] = '203.0.113.5';
		for ( $i = 0; $i < McpRateLimiter::LIMITS['tool'] + 5; $i++ ) {
			$this->assertSame( 'ip_not_allowed', $this->call( $this->token ) );
		}

		$this->assertSame( 1, $this->logged( 'ip_not_allowed' ) );
		$this->row['allowed_ips'] = null;
		$this->assertSame( 'allowed', $this->call( $this->token ) );
	}

	public function test_writes_have_their_own_quota_and_batches_count_each_operation(): void {
		$batch = [ 'operations' => array_fill( 0, McpRateLimiter::LIMITS['write'] - 1, [ 'tool' => 'g2rd_update-post', 'arguments' => [] ] ) ];

		$this->assertSame( 'allowed', $this->call( $this->token, 'g2rd_batch', 'editor', $batch ) );
		$this->assertSame( 'allowed', $this->call( $this->token, 'g2rd_update-post', 'editor' ) );
		$this->assertSame( 'rate_limited', $this->call( $this->token, 'g2rd_update-post', 'editor' ) );
		$this->assertSame( 'allowed', $this->call( $this->token ), 'La lecture reste possible' );
	}

	/** Un lot de plus de 10 écritures passe, mais consomme toute la minute. */
	public function test_a_large_batch_takes_the_whole_write_window(): void {
		$batch = [ 'operations' => array_fill( 0, 20, [ 'tool' => 'g2rd_update-post', 'arguments' => [] ] ) ];

		$this->assertSame( 'allowed', $this->call( $this->token, 'g2rd_batch', 'editor', $batch ) );
		$this->assertSame( 'rate_limited', $this->call( $this->token, 'g2rd_update-post', 'editor' ) );
	}

	public function test_each_tool_has_a_quota_and_refusals_are_logged_once(): void {
		for ( $i = 0; $i < McpRateLimiter::LIMITS['tool']; $i++ ) {
			$this->assertSame( 'allowed', $this->call( $this->token ) );
		}
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( 'rate_limited', $this->call( $this->token ) );
		}

		$this->assertSame( 1, $this->logged( 'rate_limited' ) );
		$this->assertSame( 'allowed', $this->call( $this->token, 'g2rd_get-post' ) );
	}

	public function test_refused_calls_consume_the_quota(): void {
		for ( $i = 0; $i < McpRateLimiter::LIMITS['tool']; $i++ ) {
			$this->assertSame( 'insufficient_scope', $this->call( $this->token, 'g2rd_get-users', 'admin' ) );
		}
		$this->assertSame( 'rate_limited', $this->call( $this->token, 'g2rd_get-users', 'admin' ) );
	}
}
