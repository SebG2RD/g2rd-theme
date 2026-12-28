<?php
/**
 * Opérations : durée, suivi limité au jeton, résultat structuré, simulation et idempotence.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAbilities;
use G2RD\McpAuthorization;
use G2RD\McpConfirmationQueue;
use G2RD\McpOperations;
use PHPUnit\Framework\TestCase;

final class McpOperationsTest extends TestCase {

	private const GATE = [ 'scope' => 'editor', 'user_id' => 1, 'token_id' => 7, 'client_ip' => '127.0.0.1' ];

	protected function setUp(): void {
		\remove_all_filters( 'g2rd_mcp_confirmation_ttl' );
		$GLOBALS['g2rd_post_store'] = [];
	}

	public function test_lifetime_is_bounded_and_short_for_critical_operations(): void {
		$this->assertSame( 3600, McpOperations::ttl_seconds( 1 ) );

		\add_filter( 'g2rd_mcp_confirmation_ttl', static fn(): int => 999999 );
		$this->assertSame( 86400, McpOperations::ttl_seconds( 1 ) );
		$this->assertSame( 3600, McpOperations::ttl_seconds( 3 ) );

		\add_filter( 'g2rd_mcp_confirmation_ttl', static fn(): int => 1 );
		$this->assertSame( 3600, McpOperations::ttl_seconds( 1 ) );
	}

	public function test_status_is_derived_from_the_row(): void {
		$row = [ 'status' => 'confirmed', 'expires_at' => '2000-01-01 00:00:00' ];

		$this->assertSame( 'running', McpOperations::present( $row )['status'] );
		$this->assertSame( 'completed', McpOperations::present( $row + [ 'success' => '1' ] )['status'] );
		$this->assertSame( 'failed', McpOperations::present( $row + [ 'success' => '0' ] )['status'] );
		$this->assertSame( 'expired', McpOperations::present( [ 'status' => 'pending' ] + $row )['status'] );
		$this->assertArrayNotHasKey( 'confirm_token', McpOperations::present( $row + [ 'confirm_token' => 'x' ] ) );
	}

	public function test_old_tokens_get_no_new_tool_and_writers_can_follow_their_operations(): void {
		$this->assertFalse( McpAuthorization::allows( null, 'g2rd_get-operation' ) );
		$this->assertFalse( McpAuthorization::allows( [ 'wordpress.posts.read' ], 'g2rd_get-operation' ) );
		$this->assertTrue( McpAuthorization::allows( [ 'wordpress.posts.write' ], 'g2rd_get-operation' ) );
		$this->assertNotContains( 'wordpress.operations.cancel', McpAuthorization::known() );
	}

	public function test_dry_run_previews_without_queuing(): void {
		$queue = $this->createMock( McpConfirmationQueue::class );
		$queue->expects( $this->never() )->method( 'enqueue' );
		$GLOBALS['g2rd_option_store']['blogname'] = 'Avant';

		$result = ( new McpAbilities( $queue ) )->call( 'g2rd_update-option', [ 'option_key' => 'blogname', 'option_value' => 'Après', 'dry_run' => true ], self::GATE );
		$data   = \json_decode( $result['content'][0]['text'], true );

		$this->assertSame( 'dry_run', $data['status'] );
		$this->assertContains( [ 'field' => 'option_value', 'current' => 'Avant', 'proposed' => 'Après' ], $data['changes'] );
		$this->assertEmpty( $result['isError'] ?? false );
	}

	public function test_dry_run_inside_a_batch_is_refused(): void {
		$queue = $this->createMock( McpConfirmationQueue::class );
		$queue->expects( $this->never() )->method( 'enqueue' );

		$result = ( new McpAbilities( $queue ) )->call(
			'g2rd_batch',
			[ 'operations' => [ [ 'tool' => 'g2rd_delete-post', 'arguments' => [ 'post_id' => 1, 'dry_run' => true ] ] ] ],
			self::GATE
		);

		$this->assertTrue( $result['isError'] );
	}

	public function test_idempotency_key_reaches_the_queue_but_not_the_arguments(): void {
		$seen  = [];
		$queue = $this->createMock( McpConfirmationQueue::class );
		$queue->method( 'enqueue' )->willReturnCallback(
			static function ( $user, $token, $ip, $name, array $args, array $options ) use ( &$seen ): array {
				$seen = [ $args, $options ];
				return [ 'expires_at' => 'x', 'operation_id' => 'id', 'duplicate' => true, 'status' => 'completed' ];
			}
		);

		$result = ( new McpAbilities( $queue ) )->call( 'g2rd_create-post', [ 'title' => 'a', 'idempotency_key' => 'k1' ], self::GATE );
		$data   = \json_decode( $result['content'][0]['text'], true );

		$this->assertSame( [ [ 'title' => 'a' ], [ 'idempotency_key' => 'k1', 'risk' => 1 ] ], $seen );
		$this->assertSame( 'completed', $data['status'] );
		$this->assertTrue( $data['duplicate'] );
	}
}
