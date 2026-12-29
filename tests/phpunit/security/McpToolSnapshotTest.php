<?php
/**
 * Fige les droits exigés par chaque outil du cœur : un refactoring du registre
 * ne doit rien ouvrir de plus, en particulier aux jetons sans permissions.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAbilities;
use G2RD\McpAuthorization;
use G2RD\McpConfirmationQueue;
use PHPUnit\Framework\TestCase;

final class McpToolSnapshotTest extends TestCase {

	private const FIXTURE = __DIR__ . '/../support/mcp-core-tools.txt';

	private const FEATURES = [ 'mcp_fluent_forms', 'mcp_fluentcart_orders', 'mcp_woo_orders', 'mcp_fluent_forms_write', 'mcp_fluentcart_write', 'mcp_woo_order_notes', 'mcp_woo_store_write', 'mcp_fluentcart_store_write', 'mcp_fluent_forms_store_write', 'mcp_fluent_forms_export', 'mcp_fluentcommunity', 'mcp_fluentcommunity_write', 'mcp_fluentcrm', 'mcp_fluentsupport', 'mcp_fluentbooking', 'mcp_fluentsmtp', 'mcp_fluent_notes_write' ];

	protected function setUp(): void {
		\remove_all_filters( 'g2rd_mcp_abilities' );
		$GLOBALS['g2rd_option_store']['g2rd_theme_features'] = \array_fill_keys( self::FEATURES, true );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['g2rd_option_store']['g2rd_theme_features'] );
	}

	public function test_core_tools_keep_their_requirements(): void {
		$abilities = new McpAbilities();
		$lines     = [];
		$property  = new \ReflectionProperty( McpAbilities::class, 'registry' );
		$property->setAccessible( true ); // Requis avant PHP 8.1.
		foreach ( \array_keys( $property->getValue( $abilities ) ) as $name ) {
			$definition = $abilities->get( $name );
			$lines[]    = \implode( ' ', [
				$name,
				$definition['required_scope'],
				$definition['wp_capability'],
				McpAuthorization::permission_of( $name ),
				McpAuthorization::allows( null, $name ) ? 'legacy' : 'explicit',
			] );
		}
		\sort( $lines );
		$snapshot = \implode( "\n", $lines ) . "\n";

		$this->assertSame( \str_replace( "\r", '', (string) \file_get_contents( self::FIXTURE ) ), $snapshot );
	}

	/** Une écriture ne passe que par la file ; une lecture ne la touche jamais. */
	public function test_writes_only_enqueue_and_reads_never_do(): void {
		$gate = [ 'scope' => 'editor', 'user_id' => 1, 'token_id' => 1, 'client_ip' => '127.0.0.1' ];

		foreach ( self::fixture() as [ $name, $scope ] ) {
			$enqueued = 0;
			$queue    = $this->createMock( McpConfirmationQueue::class );
			$queue->method( 'enqueue' )->willReturnCallback(
				static function () use ( &$enqueued ): array {
					++$enqueued;
					return [ 'expires_at' => 'x' ];
				}
			);

			try {
				// « @ » : les lectures chargent des fichiers de wp-admin absents hors WordPress.
				$result = @( new McpAbilities( $queue ) )->call( $name, [], $gate );
			} catch ( \Throwable $e ) {
				// Lecture qui atteint une fonction WordPress absente des stubs : elle a bien été appelée.
				$this->assertStringNotContainsString( 'ArgumentCountError', $e::class, $name );
				$result = [];
			}

			if ( 'read_only' === $scope ) {
				$this->assertSame( 0, $enqueued, $name );
				$this->assertStringNotContainsString( 'Unknown tool', (string) ( $result['content'][0]['text'] ?? '' ), $name );
			} else {
				$this->assertTrue( 1 === $enqueued || ! empty( $result['isError'] ), $name );
			}
		}
	}

	public function test_batch_stays_a_closed_list(): void {
		$allowed = ( new \ReflectionClass( McpConfirmationQueue::class ) )->getConstant( 'BATCH_ALLOWED_TOOLS' );
		\sort( $allowed );

		$this->assertSame(
			'activate-plugin create-category create-full-post create-post create-redirection create-tag deactivate-plugin delete-media delete-post flush-cache update-media update-menu-item update-option update-plugin update-post update-post-meta update-seo-data upload-media upload-media-base64',
			\implode( ' ', \str_replace( 'g2rd_', '', $allowed ) )
		);
	}

	public function test_disabled_opt_in_tools_are_absent_and_their_names_stay_reserved(): void {
		unset( $GLOBALS['g2rd_option_store']['g2rd_theme_features'] );
		\add_filter(
			'g2rd_mcp_abilities',
			static fn( array $registry ): array => $registry + [
				'g2rd_add-woo-order-note' => [
					'name'        => 'g2rd_add-woo-order-note',
					'description' => 'x',
					'inputSchema' => [],
					'callback'    => static fn(): array => [],
				],
			]
		);
		$abilities = new McpAbilities();

		$this->assertNull( $abilities->get( 'g2rd_list-forms' ) );
		$this->assertNull( $abilities->get( 'g2rd_add-woo-order-note' ) );
	}

	/** @return array<int, array<int, string>> */
	private static function fixture(): array {
		return \array_map(
			static fn( string $line ): array => \explode( ' ', \trim( $line ) ),
			\array_filter( \explode( "\n", (string) \file_get_contents( self::FIXTURE ) ) )
		);
	}
}
