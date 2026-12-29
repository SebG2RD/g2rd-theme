<?php
/**
 * Jetons MCP : format, liaison au site, rotation, révocation globale, verrou d'urgence.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests\Security;

use G2RD\McpAuditLog;
use G2RD\McpEmergencyLock;
use G2RD\McpEncryption;
use G2RD\McpRateLimiter;
use G2RD\McpSecurityGate;
use G2RD\McpTokenManager;
use PHPUnit\Framework\TestCase;

final class McpTokenHardeningTest extends TestCase {

	private McpTokenManager $manager;

	protected function setUp(): void {
		global $wpdb, $g2rd_wpdb_get_row_return, $g2rd_option_store, $g2rd_user_can;

		$g2rd_option_store        = [ 'home' => 'https://example.test' ];
		$g2rd_wpdb_get_row_return = null;
		$g2rd_user_can            = true;
		$wpdb->inserts            = [];
		$wpdb->updates            = [];
		$wpdb->queries            = [];

		$crypto        = new McpEncryption();
		$this->manager = new McpTokenManager( $crypto, new McpAuditLog( $crypto ) );
	}

	protected function tearDown(): void {
		global $g2rd_wpdb_get_row_return, $g2rd_option_store;

		$g2rd_option_store        = [];
		$g2rd_wpdb_get_row_return = null;
	}

	/** Ligne telle qu'elle est écrite à la création d'un jeton. */
	private function row( array $override = [] ): array {
		global $wpdb;
		$created = $this->manager->create_token( 1, 'test', 'read_only', [ 'allowed_ips' => [ '203.0.113.5' ] ] );
		$this->raw = $created['token'];

		return \array_merge( [ 'id' => 1, 'revoked_at' => null ], \end( $wpdb->inserts )['data'], $override );
	}

	private string $raw = '';

	public function test_rights_change_keeps_the_same_key(): void {
		global $wpdb, $g2rd_wpdb_get_row_return;

		$g2rd_wpdb_get_row_return = $this->row();
		$wpdb->updates            = [];

		$this->assertTrue( $this->manager->update_permissions( 1, 1, [ 'wordpress.posts.read', 'ext.acme_tool' ], 'editor' ) );
		$data = $wpdb->updates[0]['data'];
		$this->assertSame( [ 'permissions', 'scope' ], \array_keys( $data ), 'Ni secret, ni échéance, ni liaison.' );

		$g2rd_wpdb_get_row_return = \array_merge( $g2rd_wpdb_get_row_return, $data );
		$token                    = $this->manager->validate_token( $this->raw );
		$this->assertSame( 'editor', $token['scope'] );
		$this->assertSame( [ 'wordpress.posts.read', 'ext.acme_tool' ], $token['permissions'] );
		// Relecture utilisée par la file de confirmation : un droit retiré bloque une demande en attente.
		$this->assertSame( $token['permissions'], $this->manager->permissions_of( 1 ) );
	}

	/** @dataProvider refused_changes */
	public function test_rights_change_is_refused( array $row, int $user, array $permissions, string $scope ): void {
		global $wpdb, $g2rd_wpdb_get_row_return;

		$g2rd_wpdb_get_row_return = $this->row( $row );
		$wpdb->updates            = [];

		$this->assertFalse( $this->manager->update_permissions( 1, $user, $permissions, $scope ) );
		$this->assertSame( [], $wpdb->updates );
	}

	public static function refused_changes(): array {
		$ok = [ 'wordpress.posts.read' ];

		return [
			'autre propriétaire' => [ [], 2, $ok, 'editor' ],
			'révoqué'            => [ [ 'revoked_at' => '2026-01-01 00:00:00' ], 1, $ok, 'editor' ],
			'expiré'             => [ [ 'expires_at' => '2020-01-01 00:00:00' ], 1, $ok, 'editor' ],
			'autre site'         => [ [ 'site_hash' => 'x' ], 1, $ok, 'editor' ],
			'liste vide'         => [ [], 1, [], 'editor' ],
			'droit inconnu'      => [ [], 1, [ 'wordpress.root' ], 'editor' ],
			'portée refusée'     => [ [], 1, $ok, 'full' ],
		];
	}

	public function test_new_token_has_256_bit_secret_and_no_secret_in_clear(): void {
		$row = $this->row();

		$this->assertMatchesRegularExpression( '/^g2rd2_[0-9a-f]{12}_[0-9A-Za-z]{43}$/', $this->raw );
		$this->assertSame( \substr( $this->raw, 0, 18 ), $row['token_prefix'] );
		$this->assertSame( 1, $row['security_version'] );
		$this->assertNotSame( '', $row['site_hash'] );
	}

	public function test_new_and_legacy_formats_are_accepted(): void {
		global $g2rd_wpdb_get_row_return;

		$g2rd_wpdb_get_row_return = $this->row();
		$this->assertIsArray( $this->manager->validate_token( $this->raw ) );

		$legacy                                 = 'g2rd_' . \str_repeat( 'a', 40 );
		$g2rd_wpdb_get_row_return['token_hash'] = ( new McpEncryption() )->hash_token( $legacy );
		$this->assertIsArray( $this->manager->validate_token( $legacy ) );
		$this->assertFalse( $this->manager->validate_token( $legacy . 'x' ) );
	}

	/** @dataProvider unusable_rows */
	public function test_unusable_row_is_refused_live_and_for_deferred_execution( array $override ): void {
		global $g2rd_wpdb_get_row_return;

		$g2rd_wpdb_get_row_return = $this->row( $override );

		$this->assertFalse( $this->manager->validate_token( $this->raw ) );
		$this->assertFalse( $this->manager->is_active( 1, 1 ) );
	}

	public static function unusable_rows(): array {
		return [
			'autre site'            => [ [ 'site_hash' => 'ffff' ] ],
			'site absent'           => [ [ 'site_hash' => null ] ],
			'autre environnement'   => [ [ 'environments' => 'staging' ] ],
			'environnement absent'  => [ [ 'environments' => null ] ],
			'version non migrée'    => [ [ 'security_version' => 0 ] ],
			'version antérieure'    => [ [ 'security_version' => '7' ] ],
		];
	}

	public function test_cloned_database_on_another_domain_refuses_the_token(): void {
		global $g2rd_wpdb_get_row_return, $g2rd_option_store;

		$g2rd_wpdb_get_row_return  = $this->row();
		$g2rd_option_store['home'] = 'https://staging.example.test';

		$this->assertFalse( $this->manager->validate_token( $this->raw ) );
	}

	public function test_rotation_never_widens(): void {
		global $wpdb, $g2rd_wpdb_get_row_return;

		$old                      = $this->row( [ 'expires_at' => \gmdate( 'Y-m-d H:i:s', \time() + 3600 ) ] );
		$g2rd_wpdb_get_row_return = $old;

		$this->assertNotFalse( $this->manager->rotate_token( 1, 1 ) );

		$new = \end( $wpdb->inserts )['data'];
		foreach ( [ 'scope', 'allowed_ips', 'expires_at', 'site_hash', 'environments', 'security_version', 'user_id' ] as $key ) {
			$this->assertSame( $old[ $key ], $new[ $key ], $key );
		}
		$this->assertNotSame( $old['token_hash'], $new['token_hash'] );
	}

	public function test_rotation_refuses_an_inactive_token(): void {
		global $wpdb, $g2rd_wpdb_get_row_return;

		$g2rd_wpdb_get_row_return = $this->row( [ 'revoked_at' => '2026-01-01 00:00:00' ] );
		$count                    = \count( $wpdb->inserts );

		$this->assertFalse( $this->manager->rotate_token( 1, 1 ) );
		$this->assertCount( $count, $wpdb->inserts );
	}

	public function test_global_revocation_invalidates_tokens_even_if_not_stamped(): void {
		global $g2rd_wpdb_get_row_return;

		$g2rd_wpdb_get_row_return = $this->row();
		$this->manager->revoke_all();

		$this->assertFalse( $this->manager->validate_token( $this->raw ) );
	}

	public function test_user_revocation_targets_that_user_only(): void {
		global $wpdb;

		$this->manager->revoke_all( 7 );

		$this->assertStringContainsString( "user_id = '7'", \end( $wpdb->queries ) );
		$this->assertSame( 1, \G2RD\McpTokenManager::security_version() );
	}

	public function test_token_list_reports_why_a_token_is_refused_without_leaking_bindings(): void {
		$row = $this->row();
		$GLOBALS['g2rd_wpdb_get_results_return'] = [
			$row,
			\array_merge( $row, [ 'site_hash' => 'ffff' ] ),
			\array_merge( $row, [ 'environments' => 'staging' ] ),
		];

		$list = $this->manager->list_tokens( 1 );
		unset( $GLOBALS['g2rd_wpdb_get_results_return'] );

		$this->assertSame( [ 'active', 'other_site', 'other_env' ], \array_column( $list, 'status' ) );
		$this->assertArrayNotHasKey( 'site_hash', $list[0] );
	}

	/** @runInSeparateProcess */
	public function test_wp_config_constant_is_a_floor_the_admin_cannot_lower(): void {
		\define( 'G2RD_MCP_LOCK', 'writes' );
		$lock = new McpEmergencyLock();
		$lock->set( 'off' );

		$this->assertSame( 'writes', $lock->minimum() );
		$this->assertSame( 'writes', $lock->level() );
	}

	public function test_lock_levels(): void {
		$this->assertSame( 'off', ( new McpEmergencyLock() )->minimum() );
		$lock = new McpEmergencyLock();
		$this->assertFalse( $lock->blocks( 'editor' ) );

		$lock->set( 'writes' );
		$this->assertTrue( $lock->blocks( 'editor' ) );
		$this->assertFalse( $lock->blocks( 'read_only' ) );

		$lock->set( 'all' );
		$this->assertTrue( $lock->blocks( 'read_only' ) );

		$this->assertFalse( $lock->set( 'nimporte' ) );
		$this->assertSame( 'all', $lock->level() );
	}

	public function test_gate_applies_the_lock_to_tokens_and_wp_users(): void {
		global $g2rd_wpdb_get_row_return, $g2rd_transient_store;

		$g2rd_transient_store     = [];
		$g2rd_wpdb_get_row_return = $this->row( [ 'scope' => 'editor' ] );
		$crypto                   = new McpEncryption();
		$gate                     = new McpSecurityGate( $this->manager, new McpRateLimiter( $crypto ), new McpAuditLog( $crypto ) );
		$lock                     = new McpEmergencyLock();

		$lock->set( 'writes' );
		$this->assertSame( 'locked', $gate->authorize( $this->raw, 'editor', 'edit_posts', 't', [], '203.0.113.5' )['denial_code'] );
		$this->assertFalse( $gate->authorize_wp_user( 'a', [] ) );
		$this->assertTrue( $gate->authorize_wp_user( 'a', [], true ) );

		$lock->set( 'all' );
		$this->assertSame( 'locked', $gate->authorize( $this->raw, 'read_only', 'read', 't', [], '203.0.113.5' )['denial_code'] );
		$this->assertFalse( $gate->authorize_wp_user( 'a', [], true ) );
	}

	public function test_permissions_are_validated_stored_and_enforced_by_the_gate(): void {
		global $wpdb, $g2rd_wpdb_get_row_return, $g2rd_transient_store;

		$this->assertFalse( $this->manager->create_token( 1, 't', 'editor', [ 'permissions' => [] ] ) );
		$this->assertFalse( $this->manager->create_token( 1, 't', 'editor', [ 'permissions' => [ 'wordpress.posts.read', '*' ] ] ) );

		$created = $this->manager->create_token( 1, 't', 'editor', [ 'permissions' => [ 'wordpress.posts.read' ] ] );
		$row     = \array_merge( [ 'id' => 1, 'revoked_at' => null ], \end( $wpdb->inserts )['data'] );
		$this->assertSame( '["wordpress.posts.read"]', $row['permissions'] );

		$g2rd_transient_store     = [];
		$g2rd_wpdb_get_row_return = $row;
		$crypto                   = new McpEncryption();
		$gate                     = new McpSecurityGate( $this->manager, new McpRateLimiter( $crypto ), new McpAuditLog( $crypto ) );

		$this->assertTrue( $gate->authorize( $created['token'], 'read_only', 'read', 'g2rd_get-post', [], '203.0.113.5' )['allowed'] );
		$this->assertSame( 'insufficient_permission', $gate->authorize( $created['token'], 'editor', 'edit_posts', 'g2rd_create-post', [], '203.0.113.5' )['denial_code'] );
		$this->assertSame( [ 'wordpress.posts.read' ], $this->manager->permissions_of( 1 ) );

		$g2rd_wpdb_get_row_return['permissions'] = 'illisible';
		$this->assertSame( [], $this->manager->permissions_of( 1 ) );
	}

	/** Propriétaire rétrogradé ou supprimé : le droit est relu à chaque appel. */
	public function test_a_demoted_or_deleted_owner_is_refused(): void {
		global $g2rd_wpdb_get_row_return, $g2rd_transient_store, $g2rd_user_can;

		$g2rd_transient_store     = [];
		$g2rd_wpdb_get_row_return = $this->row( [ 'scope' => 'editor' ] );
		$crypto                   = new McpEncryption();
		$gate                     = new McpSecurityGate( $this->manager, new McpRateLimiter( $crypto ), new McpAuditLog( $crypto ) );
		$g2rd_user_can            = false;

		$this->assertFalse( $gate->authorize( $this->raw, 'read_only', 'edit_posts', 'g2rd_get-post', [], '203.0.113.5' )['allowed'] );
	}
}
