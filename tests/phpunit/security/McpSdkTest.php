<?php
/**
 * SDK MCP : une écriture est toujours confirmée, une déclaration incomplète est refusée.
 *
 * @package G2RD
 */

namespace G2RD\Tests\Security;

use G2RD\McpAbilities;
use G2RD\McpConfirmationQueue;
use G2RD\McpSdk;
use PHPUnit\Framework\TestCase;

class McpSdkTest extends TestCase {

	protected function setUp(): void {
		\remove_all_filters( 'g2rd_mcp_abilities' );
	}

	protected function tearDown(): void {
		\remove_all_filters( 'g2rd_mcp_abilities' );
	}

	public function test_a_write_is_queued_and_not_executed(): void {
		$ran = false;
		$this->assertTrue(
			McpSdk::register(
				'g2rd_sdk-write',
				[
					'description' => 'x',
					'writes'      => true,
					'execute'     => static function () use ( &$ran ): array {
						$ran = true;
						return [];
					},
				]
			)
		);
		$queue = $this->createMock( McpConfirmationQueue::class );
		$queue->expects( $this->once() )->method( 'enqueue' )->willReturn( [ 'expires_at' => 'x' ] );

		( new McpAbilities( $queue ) )->call( 'g2rd_sdk-write', [], [ 'scope' => 'editor', 'user_id' => 1, 'token_id' => 1, 'client_ip' => '127.0.0.1' ] );

		$this->assertFalse( $ran );
	}

	public function test_an_incomplete_declaration_is_refused(): void {
		$execute = static fn(): array => [];

		$this->assertFalse( @McpSdk::register( 'g2rd_sdk-no-writes-flag', [ 'description' => 'x', 'execute' => $execute ] ) );
		$this->assertFalse( @McpSdk::register( 'delete-everything', [ 'description' => 'x', 'writes' => false, 'execute' => $execute ] ) );
		$this->assertNull( ( new McpAbilities() )->get( 'g2rd_sdk-no-writes-flag' ) );
	}
}
