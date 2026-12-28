<?php
/**
 * Écriture MCP sur les commandes FluentCart : note interne uniquement.
 */

namespace {
	if ( ! class_exists( 'FluentCart\\App\\Services\\Permission\\PermissionManager', false ) ) {
		class G2rdFctPermissionStub {
			public static function hasPermission( $permission ): bool {
				return (bool) ( $GLOBALS['g2rd_fct_permission'] ?? true );
			}
		}
		class_alias( G2rdFctPermissionStub::class, 'FluentCart\\App\\Services\\Permission\\PermissionManager' );
	}
	if ( ! function_exists( 'fluent_cart_add_log' ) ) {
		function fluent_cart_add_log( $title, $content, $status = 'info', $other = [] ) {
			if ( ! empty( $GLOBALS['g2rd_fct_log_throws'] ) ) {
				throw new \Error( 'SQLSTATE secret detail' );
			}
			$GLOBALS['g2rd_fct_logs'][] = compact( 'title', 'content', 'status', 'other' );
			return (object) [ 'id' => count( $GLOBALS['g2rd_fct_logs'] ) ];
		}
	}

	use G2RD\McpFluentCartWrite;
	use PHPUnit\Framework\TestCase;

	class McpFluentCartWriteTest extends TestCase {

		private const TOOL = 'g2rd_add-fluentcart-order-note';

		protected function setUp(): void {
			$GLOBALS['g2rd_fct_orders']     = [ (object) [ 'id' => 1 ] ];
			$GLOBALS['g2rd_fct_logs']       = [];
			$GLOBALS['g2rd_fct_permission'] = true;
			$GLOBALS['g2rd_fct_log_throws'] = false;
			$GLOBALS['g2rd_user_can']       = true;
		}

		protected function tearDown(): void {
			unset( $GLOBALS['g2rd_fct_orders'], $GLOBALS['g2rd_fct_logs'], $GLOBALS['g2rd_fct_permission'], $GLOBALS['g2rd_fct_log_throws'] );
			$GLOBALS['g2rd_user_can'] = true;
		}

		public function test_tool_definition_is_strict(): void {
			$tool = McpFluentCartWrite::tools()[ self::TOOL ];
			$this->assertSame( 'editor', $tool['required_scope'] );
			$this->assertSame( 'manage_options', $tool['wp_capability'] );
			$this->assertFalse( $tool['inputSchema']['additionalProperties'] );
			$this->assertSame( [ self::TOOL ], array_keys( McpFluentCartWrite::tools() ) );
		}

		public function test_adds_an_internal_activity_note(): void {
			$args   = [ 'order_id' => 1, 'note' => "Colis préparé.\nÀ expédier lundi." ];
			$result = McpFluentCartWrite::execute( self::TOOL, $args );

			$this->assertTrue( $result['ok'], $result['error'] );
			$this->assertCount( 1, $GLOBALS['g2rd_fct_logs'] );
			$log = $GLOBALS['g2rd_fct_logs'][0];
			$this->assertSame( $args['note'], $log['content'] );
			$this->assertSame( 1, $log['other']['module_id'] );
			$this->assertSame( 'FluentCart\\App\\Models\\Order', $log['other']['module_type'] );
			$this->assertArrayNotHasKey( 'trigger_admin_alert_email', $log['other'] );
			$this->assertStringContainsString( $args['note'], McpFluentCartWrite::describe( self::TOOL, $args ) );
		}

		/** @return array<string, array{0: array<string, mixed>}> */
		public static function invalid_args(): array {
			return [
				'argument inconnu'  => [ [ 'order_id' => 1, 'note' => 'a', 'status' => 'completed' ] ],
				'id en chaîne'      => [ [ 'order_id' => '1', 'note' => 'a' ] ],
				'id nul'            => [ [ 'order_id' => 0, 'note' => 'a' ] ],
				'commande absente'  => [ [ 'order_id' => 99, 'note' => 'a' ] ],
				'note absente'      => [ [ 'order_id' => 1 ] ],
				'note vide'         => [ [ 'order_id' => 1, 'note' => '   ' ] ],
				'note non textuelle' => [ [ 'order_id' => 1, 'note' => [ 'a' ] ] ],
				'note trop longue'  => [ [ 'order_id' => 1, 'note' => str_repeat( 'é', 2001 ) ] ],
			];
		}

		/** @dataProvider invalid_args */
		public function test_invalid_arguments_write_nothing( array $args ): void {
			$this->assertNotSame( '', McpFluentCartWrite::validate( self::TOOL, $args ) );
			$this->assertFalse( McpFluentCartWrite::execute( self::TOOL, $args )['ok'] );
			$this->assertSame( [], $GLOBALS['g2rd_fct_logs'] );
		}

		public function test_unknown_tool_is_refused(): void {
			$this->assertNotSame( '', McpFluentCartWrite::validate( 'g2rd_refund-order', [ 'order_id' => 1, 'note' => 'a' ] ) );
		}

		public function test_both_permissions_are_required(): void {
			$args = [ 'order_id' => 1, 'note' => 'a' ];

			$GLOBALS['g2rd_user_can'] = false;
			$this->assertFalse( McpFluentCartWrite::execute( self::TOOL, $args )['ok'] );

			$GLOBALS['g2rd_user_can']       = true;
			$GLOBALS['g2rd_fct_permission'] = false;
			$this->assertFalse( McpFluentCartWrite::execute( self::TOOL, $args )['ok'] );

			$this->assertSame( [], $GLOBALS['g2rd_fct_logs'] );
		}

		public function test_plugin_failure_does_not_leak(): void {
			$GLOBALS['g2rd_fct_log_throws'] = true;
			$result                         = McpFluentCartWrite::execute( self::TOOL, [ 'order_id' => 1, 'note' => 'a' ] );

			$this->assertFalse( $result['ok'] );
			$this->assertStringNotContainsString( 'SQLSTATE', $result['error'] );
		}
	}
}
