<?php
/**
 * Tests — McpWooOrderWrite (note privée sur une commande)
 *
 * @package    G2RD\Tests
 * @since      1.45.0
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpWooOrderWrite;
use PHPUnit\Framework\TestCase;

// Permet de lancer ce test avant régénération de la classmap Composer.
require_once \dirname( __DIR__, 3 ) . '/classes/class-mcp-woo-order-write.php';

if ( ! \function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) { // phpcs:ignore
		return \is_string( $value ) ? \addslashes( $value ) : $value;
	}
}

/**
 * Verifies validation, the private-only contract and the capability check.
 */
final class McpWooOrderWriteTest extends TestCase {

	private const TOOL = 'g2rd_add-woo-order-note';

	private object $order;

	protected function setUp(): void {
		$GLOBALS['g2rd_user_can']   = true;
		$this->order                = self::spy( 7, 'completed' );
		$GLOBALS['g2rd_woo_orders'] = [ $this->order, self::spy( 8, 'trash' ), self::spy( 9, 'checkout-draft' ) ];
	}

	protected function tearDown(): void {
		$GLOBALS['g2rd_user_can']   = true;
		$GLOBALS['g2rd_woo_orders'] = [];
	}

	/** Commande factice qui mémorise les notes reçues. */
	private static function spy( int $id, string $status ): object {
		return new class( $id, $status ) extends \WC_Order {
			public array $notes = [];
			public int|false $returns = 55;
			public bool $throws = false;
			public function add_order_note( $note, $is_customer_note = 0, $added_by_user = false ) {
				if ( $this->throws ) {
					throw new \RuntimeException( 'SECRET /var/www' );
				}
				$this->notes[] = [ $note, $is_customer_note, $added_by_user ];
				return $this->returns;
			}
		};
	}

	private static function args( mixed $note = 'Rappeler lundi', mixed $id = 7 ): array {
		return [
			'order_id' => $id,
			'note'     => $note,
		];
	}

	public function test_note_is_added_as_private(): void {
		$result = McpWooOrderWrite::execute( self::TOOL, self::args( "  L'avis \\ ok\r\nligne 2  " ) );

		$this->assertTrue( $result['ok'], $result['error'] );
		$this->assertSame( '', $result['error'] );
		$this->assertStringContainsString( '55', $result['summary'] );
		$this->assertSame( [ [ \addslashes( "L'avis \\ ok\nligne 2" ), 0, true ] ], $this->order->notes );
	}

	public function test_missing_capability_writes_nothing(): void {
		$GLOBALS['g2rd_user_can'] = false;
		$result                   = McpWooOrderWrite::execute( self::TOOL, self::args() );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( [], $this->order->notes );
	}

	public function test_invalid_arguments_are_refused_and_write_nothing(): void {
		$cases = [
			[],
			self::args( 'x', '7' ),
			self::args( 'x', true ),
			self::args( 'x', 0 ),
			self::args( 'x', 999 ),
			self::args( 'x', 8 ),
			self::args( 'x', 9 ),
			self::args( '   ' ),
			self::args( [ 'x' ] ),
			self::args( '<b>gras</b>' ),
			self::args( "a\x00b" ),
			self::args( "a\u{202E}b" ),
			self::args( "\xC3\x28" ),
			self::args( \str_repeat( 'é', 1001 ) ),
			self::args() + [ 'is_customer_note' => true ],
		];

		foreach ( $cases as $i => $args ) {
			$this->assertNotSame( '', McpWooOrderWrite::validate( self::TOOL, $args ), "cas $i" );
			$this->assertFalse( McpWooOrderWrite::execute( self::TOOL, $args )['ok'], "cas $i" );
		}
		$this->assertNotSame( '', McpWooOrderWrite::validate( 'g2rd_refund', self::args() ) );
		$this->assertSame( [], $this->order->notes );
	}

	public function test_length_limit_counts_characters(): void {
		$this->assertSame( '', McpWooOrderWrite::validate( self::TOOL, self::args( \str_repeat( 'é', 1000 ) ) ) );
	}

	public function test_describe_shows_number_and_note_without_customer_data(): void {
		$text = McpWooOrderWrite::describe( self::TOOL, self::args() );

		$this->assertStringContainsString( '7', $text );
		$this->assertStringContainsString( 'Rappeler lundi', $text );
		$this->assertStringNotContainsString( 'jane@example.com', $text );
	}

	public function test_unsaved_note_and_exceptions_are_reported_without_internals(): void {
		$this->order->returns = false;
		$this->assertFalse( McpWooOrderWrite::execute( self::TOOL, self::args() )['ok'] );

		$this->order->throws = true;
		$result              = McpWooOrderWrite::execute( self::TOOL, self::args() );
		$this->assertFalse( $result['ok'] );
		$this->assertStringNotContainsString( 'SECRET', $result['error'] );
	}

	public function test_tool_definition(): void {
		$tool = McpWooOrderWrite::tools()[ self::TOOL ];

		$this->assertSame( [ self::TOOL, 'editor', 'manage_options' ], [ $tool['name'], $tool['required_scope'], $tool['wp_capability'] ] );
		$this->assertFalse( $tool['inputSchema']['additionalProperties'] );
	}
}
