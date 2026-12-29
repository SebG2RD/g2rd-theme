<?php
/**
 * Opérations : durée, suivi limité au jeton, résultat structuré, simulation et idempotence.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAbilities;
use G2RD\McpAuditLog;
use G2RD\McpAuthorization;
use G2RD\McpConfirmationQueue;
use G2RD\McpEncryption;
use G2RD\McpOperations;
use G2RD\McpTokenManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/SqliteWpdb.php';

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

	/** Un outil sans rapport ne doit rien lire, ni un jeton sans le droit de lecture. */
	public function test_dry_run_never_reads_what_the_token_may_not(): void {
		$GLOBALS['g2rd_option_store']['blogname'] = 'Secret';
		$GLOBALS['g2rd_post_store'][5]            = (object) [ 'ID' => 5, 'post_type' => 'post', 'post_title' => 'Brouillon secret', 'post_content' => 'x', 'post_excerpt' => '', 'post_status' => 'draft', 'post_name' => 'b' ];
		$abilities = new McpAbilities( $this->createMock( McpConfirmationQueue::class ) );

		foreach ( [
			[ 'g2rd_create-category', [ 'name' => 'a', 'option_key' => 'blogname', 'option_value' => 'x' ], null ],
			[ 'g2rd_create-category', [ 'name' => 'a', 'post_id' => 5, 'title' => 'x' ], null ],
			[ 'g2rd_update-option', [ 'option_key' => 'blogname', 'option_value' => 'x' ], [ 'wordpress.options.write' ] ],
			[ 'g2rd_update-post', [ 'post_id' => 5, 'title' => 'x' ], [ 'wordpress.posts.write' ] ],
		] as [ $tool, $args, $permissions ] ) {
			$result = $abilities->call( $tool, $args + [ 'dry_run' => true ], [ 'permissions' => $permissions ] + self::GATE );

			$this->assertStringNotContainsString( 'ecret', $result['content'][0]['text'], $tool );
		}
	}

	/** Doublons, clé d'idempotence, et opérations visibles du seul jeton et de son propriétaire. */
	public function test_repeated_requests_are_queued_once_and_stay_private(): void {
		$previous        = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = new SqliteWpdb();
		try {
			$crypto = new McpEncryption();
			$queue  = new McpConfirmationQueue( $crypto, $this->createMock( McpAuditLog::class ), $this->createMock( McpTokenManager::class ) );
			$send   = static fn( array $args, string $key = '' ) => $queue->enqueue( 1, 7, '127.0.0.1', 'g2rd_create-post', $args, [ 'idempotency_key' => $key ] );

			$first = $send( [ 'title' => 'a' ], 'k' );
			$this->assertFalse( $first['duplicate'] );
			$this->assertSame( $first['operation_id'], $send( [ 'title' => 'a' ], 'k' )['operation_id'] );
			$this->assertFalse( $send( [ 'title' => 'autre' ], 'k' ) );

			$second = $send( [ 'title' => 'b' ] );
			$this->assertTrue( $send( [ 'title' => 'b' ] )['duplicate'] );

			$operations = new McpOperations( $crypto );
			$this->assertCount( 2, $operations->recent( 1, 7 ) );
			$this->assertSame( [], $operations->recent( 2, 7 ) );
			$this->assertNull( $operations->get( $second['operation_id'], 2, 7 ) );
			$this->assertFalse( $operations->cancel( $second['operation_id'], 1, 8 ) );
			$this->assertTrue( $operations->cancel( $second['operation_id'], 1, 7 ) );
			$this->assertFalse( $send( [ 'title' => 'b' ] )['duplicate'] );
		} finally {
			$GLOBALS['wpdb'] = $previous;
		}
	}

	/** Risque 3, seul ou dans un lot : ni le bouton de la file ni un mauvais mot de passe n'exécutent. */
	public function test_sensitive_operations_need_the_password(): void {
		$previous        = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = new SqliteWpdb();
		try {
			$queue = new McpConfirmationQueue( new McpEncryption(), $this->createMock( McpAuditLog::class ), $this->createMock( McpTokenManager::class ) );
			$delete = $queue->enqueue( 1, 7, '127.0.0.1', 'g2rd_delete-post', [ 'post_id' => 1 ] );
			$mixed  = $queue->enqueue( 1, 7, '127.0.0.1', 'g2rd_batch', [ 'operations' => [ [ 'tool' => 'g2rd_delete-post', 'arguments' => [ 'post_id' => 2 ] ] ] ] );
			$plain  = $queue->enqueue( 1, 7, '127.0.0.1', 'g2rd_batch', [ 'operations' => [ [ 'tool' => 'g2rd_create-post', 'arguments' => [ 'title' => 'a' ] ] ] ] );

			foreach ( [ $delete, $mixed ] as $request ) {
				$this->assertNotNull( $queue->password_recap( $request['confirm_token'] ) );
				$this->assertFalse( $queue->confirm( $request['confirm_token'] ) );
				$this->assertFalse( $queue->confirm( $request['confirm_token'], 'faux' ) );
				$this->assertSame( 'password_required', $queue->get_last_error() );
				$this->assertSame( 'g2rd_delete-post' === $queue->pending_tool_name( 'confirm', $request['confirm_token'] ), $request === $delete );
			}
			$this->assertFalse( $queue->confirm_by_id( 1 ) );
			$this->assertSame( 'password_required', $queue->get_last_error() );
			$this->assertNull( $queue->password_recap( $plain['confirm_token'] ) );
		} finally {
			$GLOBALS['wpdb'] = $previous;
		}
	}

	public function test_nested_numbers_and_nulls_are_tolerated(): void {
		$lenient = new \ReflectionMethod( McpAbilities::class, 'lenient' );
		$lenient->setAccessible( true ); // Requis avant PHP 8.1.
		$schema = [ 'properties' => [ 'variations' => [ 'type' => 'array', 'items' => [ 'type' => 'object', 'properties' => [ 'price' => [ 'type' => 'string' ], 'sku' => [ 'type' => 'string' ] ] ] ] ] ];

		$this->assertSame( [ 'variations' => [ [ 'price' => '19.9' ] ] ], $lenient->invoke( null, [ 'variations' => [ [ 'price' => 19.9, 'sku' => null ] ] ], $schema ) );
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
