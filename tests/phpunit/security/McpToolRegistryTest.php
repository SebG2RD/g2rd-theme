<?php
/**
 * Registre des outils : métadonnées, validation des écritures, confirmation des outils tiers.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAbilities;
use G2RD\McpConfirmationQueue;
use PHPUnit\Framework\TestCase;

final class McpToolRegistryTest extends TestCase {

	private const GATE = [ 'scope' => 'editor', 'user_id' => 1, 'token_id' => 1, 'client_ip' => '127.0.0.1' ];

	/** @var array<int, string> */
	private array $enqueued = [];

	/** @var array<int, array<string, mixed>> */
	private array $external = [];

	protected function setUp(): void {
		\remove_all_filters( 'g2rd_mcp_abilities' );
		$this->enqueued = [];
		$this->external = [];
	}

	protected function tearDown(): void {
		\remove_all_filters( 'g2rd_mcp_abilities' );
	}

	private function abilities(): McpAbilities {
		$queue = $this->createMock( McpConfirmationQueue::class );
		$queue->method( 'enqueue' )->willReturnCallback(
			function ( $user, $token, $ip, string $name ): array {
				$this->enqueued[] = $name;
				return [ 'expires_at' => 'x' ];
			}
		);

		return new McpAbilities( $queue );
	}

	public function test_metadata_follows_the_permission(): void {
		$abilities = $this->abilities();

		$this->assertSame( 0, $abilities->describe( 'g2rd_list-posts' )['risk'] );
		$this->assertFalse( $abilities->describe( 'g2rd_list-posts' )['confirmation'] );
		$this->assertSame( 3, $abilities->describe( 'g2rd_delete-post' )['risk'] );
		$this->assertSame( 2, $abilities->describe( 'g2rd_update-option' )['risk'] );
		$this->assertSame( 'woocommerce', $abilities->describe( 'g2rd_delete-woo-product' )['integration'] );
		$this->assertTrue( $abilities->describe( 'g2rd_create-post' )['confirmation'] );
		$this->assertSame( [], $abilities->describe( 'nope' ) );
	}

	public function test_listed_tools_carry_annotations(): void {
		$listed = \array_column( $this->abilities()->list_tools(), null, 'name' );

		$this->assertTrue( $listed['g2rd_list-posts']['annotations']['readOnlyHint'] );
		$this->assertTrue( $listed['g2rd_delete-post']['annotations']['destructiveHint'] );
	}

	public function test_invalid_write_arguments_are_never_queued(): void {
		$abilities = $this->abilities();

		foreach ( [
			[ 'g2rd_create-post', [] ],
			[ 'g2rd_create-post', [ 'title' => 'a', 'status' => 'trash' ] ],
			[ 'g2rd_delete-post', [ 'post_id' => 'douze' ] ],
			[ 'g2rd_batch', [ 'operations' => [ [ 'tool' => 'g2rd_delete-post', 'arguments' => [] ] ] ] ],
		] as [ $name, $args ] ) {
			$this->assertTrue( $abilities->call( $name, $args, self::GATE )['isError'] ?? false, $name );
		}

		$this->assertSame( [], $this->enqueued );
	}

	public function test_valid_writes_are_queued_including_numbers_sent_as_text(): void {
		$abilities = $this->abilities();

		$abilities->call( 'g2rd_create-post', [ 'title' => 2026, 'excerpt' => null ], self::GATE );
		$abilities->call( 'g2rd_batch', [ 'operations' => [ [ 'tool' => 'g2rd_delete-post', 'arguments' => [ 'post_id' => '12' ] ] ] ], self::GATE );
		$abilities->call( 'g2rd_flush-cache', [], self::GATE );

		$this->assertSame( [ 'g2rd_create-post', 'g2rd_batch', 'g2rd_flush-cache' ], $this->enqueued );
	}

	private function register_external( array $extra ): void {
		\add_filter(
			'g2rd_mcp_abilities',
			fn( array $registry ): array => $registry + [
				'x/do' => $extra + [
					'name'        => 'x/do',
					'description' => 'x',
					'inputSchema' => [ 'type' => 'object', 'properties' => [] ],
					'callback'    => function ( array $args, array $gate ): array {
						$this->external[] = $gate;
						return [ 'content' => [ [ 'type' => 'text', 'text' => 'ok' ] ] ];
					},
				],
			]
		);
	}

	public function test_sensitive_external_tool_waits_for_confirmation(): void {
		$this->register_external( [ 'risk' => 2 ] );
		$abilities = $this->abilities();

		$abilities->call( 'x/do', [], self::GATE );

		$this->assertSame( 'editor', $abilities->get( 'x/do' )['required_scope'] );
		$this->assertSame( [ 'x/do' ], $this->enqueued );
		$this->assertSame( [], $this->external );
		$this->assertTrue( $abilities->call( 'x/do', [], [ 'scope' => 'read_only' ] )['isError'] );
	}

	public function test_confirmed_external_tool_runs_only_while_registered(): void {
		$dispatch = new \ReflectionMethod( McpConfirmationQueue::class, 'dispatch_external' );
		$dispatch->setAccessible( true ); // Requis avant PHP 8.1.
		$queue    = ( new \ReflectionClass( McpConfirmationQueue::class ) )->newInstanceWithoutConstructor();

		$this->register_external( [ 'confirm' => true ] );
		$GLOBALS['g2rd_user_can'] = true;

		$this->assertTrue( $dispatch->invoke( $queue, 'x/do', [] ) );
		$this->assertTrue( $this->external[0]['confirmed'] );

		\remove_all_filters( 'g2rd_mcp_abilities' );
		$this->assertFalse( $dispatch->invoke( $queue, 'x/do', [] ) );
	}
}
