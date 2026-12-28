<?php
/**
 * Tests — les capacités WordPress passent par le contrôle d'accès MCP (quota, journal).
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\Abilities;
use G2RD\McpAuditLog;
use G2RD\McpEncryption;
use G2RD\McpRateLimiter;
use G2RD\McpSecurityGate;
use G2RD\McpTokenManager;
use PHPUnit\Framework\TestCase;

final class McpAbilitiesGateTest extends TestCase {

	/** @var array<int, array<string, mixed>> */
	private array $logged = [];

	private object $previous;

	protected function setUp(): void {
		require_once __DIR__ . '/../support/SqliteWpdb.php';
		$this->previous                       = $GLOBALS['wpdb'];
		$GLOBALS['wpdb']                      = new SqliteWpdb();
		$GLOBALS['g2rd_registered_abilities'] = [];
		$GLOBALS['g2rd_current_user_id']      = 7;
		$this->logged                         = [];

		$audit = $this->createMock( McpAuditLog::class );
		$audit->method( 'log' )->willReturnCallback( function ( array $entry ): int {
			$this->logged[] = $entry;
			return 1;
		} );

		$gate = new McpSecurityGate(
			$this->createMock( McpTokenManager::class ),
			new McpRateLimiter( new McpEncryption() ),
			$audit
		);

		( new Abilities( $gate ) )->registerAbilities();
	}

	protected function tearDown(): void {
		$GLOBALS['g2rd_current_user_id'] = 0;
		$GLOBALS['wpdb']                 = $this->previous;
	}

	public function test_every_ability_is_logged_and_limited(): void {
		$abilities = $GLOBALS['g2rd_registered_abilities'];
		$this->assertNotEmpty( $abilities );

		for ( $i = 0; $i < McpRateLimiter::LIMITS['user']; $i++ ) {
			$abilities['g2rd/portfolios']['execute_callback']( [] );
		}
		$this->assertSame( 'allowed', $this->logged[0]['decision'] );
		$this->assertSame( 7, $this->logged[0]['user_id'] );

		// Quota épuisé : plus aucune capacité ne s'exécute, quelle qu'elle soit.
		$before = \count( $this->logged );
		foreach ( $abilities as $name => $args ) {
			$result = $args['execute_callback']( [ 'post_id' => 1, 'confirm' => true, 'title' => 'x' ] );

			$this->assertInstanceOf( \WP_Error::class, $result, $name );
		}

		// Le flot de refus n'ajoute qu'une ligne au journal.
		$this->assertCount( $before + 1, $this->logged );
		$this->assertSame( 'denied', \end( $this->logged )['decision'] );
	}
}
