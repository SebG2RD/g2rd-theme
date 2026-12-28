<?php
/**
 * Tests de non-régression : uploads, confirmation par lien, révocation et lectures MCP.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAbilities;
use G2RD\McpAuditLog;
use G2RD\McpConfirmationQueue;
use G2RD\McpEncryption;
use G2RD\McpServer;
use G2RD\McpTokenManager;
use G2RD\ThemeSetup;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WP_Post;

final class McpSecurityFixesTest extends TestCase {

	private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	protected function setUp(): void {
		global $g2rd_post_store, $g2rd_post_meta_store, $g2rd_post_type_store, $g2rd_user_can,
			$g2rd_media_sideload_result, $g2rd_wpdb_get_row_return, $g2rd_wpdb_update_return, $wpdb;

		$g2rd_post_store            = [];
		$g2rd_post_meta_store       = [];
		$g2rd_post_type_store       = [
			'post' => (object) [ 'public' => true, 'publicly_queryable' => true ],
		];
		$g2rd_user_can              = true;
		$g2rd_media_sideload_result = null;
		$g2rd_wpdb_get_row_return   = null;
		$g2rd_wpdb_update_return    = 1;
		$wpdb->updates              = [];
		$_GET                       = [];
		$_POST                      = [];
		$_SERVER['REQUEST_METHOD']  = 'GET';
	}

	private function queue( bool $token_active = true ): McpConfirmationQueue {
		$audit = $this->createMock( McpAuditLog::class );
		$tokens = $this->createMock( McpTokenManager::class );
		$tokens->method( 'is_active' )->willReturn( $token_active );

		return new McpConfirmationQueue( new McpEncryption(), $audit, $tokens );
	}

	private function upload( string $filename, string $mime, string $bytes ): bool {
		$method = ( new ReflectionClass( McpConfirmationQueue::class ) )->getMethod( 'exec_upload_media_base64' );
		$method->setAccessible( true );

		return $method->invoke(
			$this->queue(),
			[ 'filename' => $filename, 'mime_type' => $mime, 'data' => base64_encode( $bytes ) ]
		);
	}

	private function pending_entry(): array {
		$entry = [
			'id'            => 5,
			'user_id'       => 1,
			'token_id'      => 7,
			'ip_address'    => '127.0.0.1',
			'ability_name'  => 'g2rd_flush-cache',
			'arguments_enc' => ( new McpEncryption() )->encrypt( '[]' ),
			'status'        => 'pending',
			'expires_at'    => gmdate( 'Y-m-d H:i:s', time() + 600 ),
		];
		$entry['seal'] = ( new \G2RD\McpOperations( new McpEncryption() ) )->seal( $entry, '[]' );

		return $entry;
	}

	// ── Uploads ──────────────────────────────────────────────────────────────

	public function test_base64_upload_rejects_php_extension(): void {
		$this->assertFalse( $this->upload( 'shell.php', 'image/png', '<?php echo 1;' ) );
		$this->assertFalse( $this->upload( 'shell.php', 'image/png', (string) base64_decode( self::PNG ) ) );
	}

	public function test_base64_upload_rejects_content_that_is_not_the_declared_type(): void {
		$this->assertFalse( $this->upload( 'photo.png', 'image/png', '<?php echo 1;' ) );
	}

	public function test_base64_upload_rejects_svg(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

		$this->assertFalse( $this->upload( 'x.svg', 'image/svg+xml', $svg ) );
	}

	public function test_base64_upload_still_imports_a_real_png(): void {
		$this->assertTrue( $this->upload( 'photo.png', 'image/png', (string) base64_decode( self::PNG ) ) );
	}

	public function test_theme_allows_svg_upload_only_for_trusted_users(): void {
		global $g2rd_user_can;
		$theme = ( new ReflectionClass( ThemeSetup::class ) )->newInstanceWithoutConstructor();

		$this->assertArrayHasKey( 'svg', $theme->allowMimeTypes( [] ) );

		$g2rd_user_can = false;
		$this->assertArrayNotHasKey( 'svg', $theme->allowMimeTypes( [] ) );
	}

	// ── Confirmation par lien ────────────────────────────────────────────────

	private function follow_link(): \RuntimeException {
		$server = ( new ReflectionClass( McpServer::class ) )->newInstanceWithoutConstructor();
		$queue  = new \ReflectionProperty( McpServer::class, 'queue' );
		$queue->setAccessible( true );
		$queue->setValue( $server, $this->queue() );

		try {
			$server->handle_admin_confirm();
		} catch ( \RuntimeException $e ) {
			return $e;
		}
		$this->fail( 'wp_die attendu.' );
	}

	public function test_confirm_link_is_refused_without_manage_options(): void {
		global $g2rd_wpdb_get_row_return, $g2rd_user_can, $wpdb;
		$g2rd_wpdb_get_row_return = $this->pending_entry();
		$g2rd_user_can            = false;
		$_GET['token']            = str_repeat( 'a', 64 );

		$this->assertSame( 403, $this->follow_link()->getCode() );
		$this->assertSame( [], $wpdb->updates );
	}

	public function test_confirm_link_get_shows_a_form_and_executes_nothing(): void {
		global $g2rd_wpdb_get_row_return, $wpdb;
		$g2rd_wpdb_get_row_return = $this->pending_entry();
		$_GET['token']            = str_repeat( 'a', 64 );

		$page = $this->follow_link();

		$this->assertStringContainsString( 'method="post"', $page->getMessage() );
		$this->assertStringContainsString( '_wpnonce', $page->getMessage() );
		$this->assertSame( [], $wpdb->updates );
	}

	public function test_confirm_post_without_valid_nonce_is_refused(): void {
		global $g2rd_wpdb_get_row_return, $wpdb;
		$g2rd_wpdb_get_row_return  = $this->pending_entry();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ 'token' => str_repeat( 'a', 64 ), '_wpnonce' => 'faux' ];

		$this->assertSame( 403, $this->follow_link()->getCode() );
		$this->assertSame( [], $wpdb->updates );
	}

	public function test_confirm_post_with_nonce_executes(): void {
		global $g2rd_wpdb_get_row_return, $wpdb;
		$token                     = str_repeat( 'a', 64 );
		$g2rd_wpdb_get_row_return  = $this->pending_entry();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ 'token' => $token, '_wpnonce' => 'nonce-g2rd_mcp_confirm_' . $token ];

		$this->assertSame( 200, $this->follow_link()->getCode() );
		$this->assertSame( 'confirmed', $wpdb->updates[0]['data']['status'] );
	}

	// ── Révocation ───────────────────────────────────────────────────────────

	public function test_pending_operation_of_a_revoked_token_is_never_executed(): void {
		global $g2rd_wpdb_get_row_return, $wpdb;
		$g2rd_wpdb_get_row_return = $this->pending_entry();

		$this->assertFalse( $this->queue( false )->confirm_by_id( 5 ) );
		$this->assertSame( 'rejected', $wpdb->updates[0]['data']['status'] );
	}

	public function test_emergency_lock_cancels_a_pending_operation_even_with_a_valid_token(): void {
		global $g2rd_wpdb_get_row_return, $g2rd_option_store, $wpdb;
		$g2rd_wpdb_get_row_return           = $this->pending_entry();
		$g2rd_option_store['g2rd_mcp_lock'] = 'writes';

		$this->queue( true )->confirm_by_id( 5 );
		unset( $g2rd_option_store['g2rd_mcp_lock'] );

		$this->assertSame( 'rejected', $wpdb->updates[0]['data']['status'] );
	}

	/** @dataProvider token_rows */
	public function test_is_active_checks_the_token_row( ?array $row, bool $expected ): void {
		global $g2rd_wpdb_get_row_return;
		$g2rd_wpdb_get_row_return = null === $row ? null : $row + [
			'site_hash'          => McpTokenManager::site_id(),
			'environments'     => 'production',
			'security_version' => McpTokenManager::security_version(),
		];
		$manager = new McpTokenManager( new McpEncryption(), $this->createMock( McpAuditLog::class ) );

		$this->assertSame( $expected, $manager->is_active( 7, 1 ) );
	}

	public static function token_rows(): array {
		$later = gmdate( 'Y-m-d H:i:s', time() + 600 );
		$past  = gmdate( 'Y-m-d H:i:s', time() - 600 );

		return [
			'actif'        => [ [ 'user_id' => 1, 'revoked_at' => null, 'expires_at' => $later ], true ],
			'purgé'        => [ null, false ],
			'révoqué'      => [ [ 'user_id' => 1, 'revoked_at' => $past, 'expires_at' => $later ], false ],
			'expiré'       => [ [ 'user_id' => 1, 'revoked_at' => null, 'expires_at' => $past ], false ],
			'autre compte' => [ [ 'user_id' => 2, 'revoked_at' => null, 'expires_at' => $later ], false ],
		];
	}

	// ── Lectures ─────────────────────────────────────────────────────────────

	private function post( int $id, string $type = 'post', string $status = 'publish', string $password = '' ): void {
		global $g2rd_post_store, $g2rd_post_meta_store;
		$post                      = new WP_Post();
		$post->ID                  = $id;
		$post->post_type           = $type;
		$post->post_status         = $status;
		$post->post_password       = $password;
		$g2rd_post_store[ $id ]    = $post;
		$g2rd_post_meta_store[ $id ] = [ 'couleur' => [ 'bleu' ], '_secret' => [ 'x' ] ];
	}

	private function call( string $tool, array $args, string $scope ): array {
		return ( new McpAbilities() )->call( $tool, $args, [ 'allowed' => true, 'user_id' => 1, 'token_id' => 1, 'scope' => $scope ] );
	}

	/** @dataProvider read_tools */
	public function test_read_only_cannot_read_private_types_or_protected_posts( string $tool ): void {
		global $g2rd_user_can;
		$g2rd_user_can = false;
		$this->post( 1, 'shop_order' );
		$this->post( 2, 'post', 'publish', 'motdepasse' );

		$this->assertTrue( $this->call( $tool, [ 'post_id' => 1 ], 'read_only' )['isError'] ?? false );
		$this->assertTrue( $this->call( $tool, [ 'post_id' => 2 ], 'read_only' )['isError'] ?? false );
	}

	public static function read_tools(): array {
		return [ [ 'g2rd_get-post' ], [ 'g2rd_get-post-meta' ], [ 'g2rd_get-seo-data' ] ];
	}

	public function test_editor_without_edit_post_gets_no_draft_meta(): void {
		global $g2rd_user_can;
		$g2rd_user_can = false;
		$this->post( 3, 'post', 'draft' );

		$this->assertTrue( $this->call( 'g2rd_get-post-meta', [ 'post_id' => 3 ], 'editor' )['isError'] ?? false );
	}

	public function test_private_meta_keys_require_edit_post(): void {
		global $g2rd_user_can;
		$this->post( 4 );

		$editor = $this->call( 'g2rd_get-post-meta', [ 'post_id' => 4 ], 'editor' )['content'][0]['text'];
		$this->assertStringContainsString( '_secret', $editor );

		$g2rd_user_can = false;
		$limited       = $this->call( 'g2rd_get-post-meta', [ 'post_id' => 4 ], 'editor' )['content'][0]['text'];
		$this->assertStringContainsString( 'couleur', $limited );
		$this->assertStringNotContainsString( '_secret', $limited );
	}

	public function test_get_users_hides_email_and_login_from_read_only(): void {
		$user             = new \WP_User();
		$user->ID         = 1;
		$user->user_email = 'personne@example.test';
		$user->user_login = 'identifiant';
		$user->roles      = [];
		$user->user_registered = '2026-01-01 00:00:00';
		$GLOBALS['g2rd_user_query_results'] = [ $user ];

		$read = $this->call( 'g2rd_get-users', [], 'read_only' )['content'][0]['text'];
		$this->assertStringNotContainsString( 'personne@example.test', $read );
		$this->assertStringNotContainsString( 'identifiant', $read );

		$editor = $this->call( 'g2rd_get-users', [], 'editor' )['content'][0]['text'];
		$this->assertStringContainsString( 'personne@example.test', $editor );
	}
}
