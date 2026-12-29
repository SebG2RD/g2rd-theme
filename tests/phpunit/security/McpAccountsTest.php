<?php

namespace G2RD\Tests;

use G2RD\McpAccounts;
use G2RD\McpAuthorization;
use PHPUnit\Framework\TestCase;

/**
 * Comptes et WP-Cron : événements protégés, risque qui impose le mot de passe.
 */
class McpAccountsTest extends TestCase {

	public function test_every_account_and_cron_write_needs_the_password(): void {
		foreach ( \array_keys( McpAccounts::tools() ) as $tool ) {
			$this->assertSame( 3, McpAuthorization::risk_of( $tool ), $tool );
		}
	}

	public function test_maintenance_events_are_protected(): void {
		foreach ( [ 'g2rd_mcp_maintenance', 'wp_version_check', 'action_scheduler_run_queue' ] as $hook ) {
			$this->assertSame( 'This event is protected.', McpAccounts::validate( 'g2rd_delete-cron-event', [ 'hook' => $hook, 'next_run' => '2030-01-01 00:00:00' ] ) );
		}
		$this->assertSame( 'This event is protected.', McpAccounts::validate( 'g2rd_run-cron-event', [ 'hook' => 'g2rd_mcp_run_job' ] ) );
	}
}
