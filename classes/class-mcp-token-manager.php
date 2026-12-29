<?php
/**
 * MCP Token Manager
 *
 * Manages the full lifecycle of MCP authentication tokens:
 * creation, validation, revocation, rotation and listing.
 *
 * Token format: g2rd_ + 40 unbiased base62 characters = 45 chars total.
 * Entropy: ~238 bits — brute-force resistant.
 *
 * Storage: only the HMAC-SHA256 hash is stored in the database.
 * The raw token is returned once at creation and never persisted.
 *
 * @package    G2RD
 * @since      1.12.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Creates, validates, revokes and rotates MCP authentication tokens.
 */
class McpTokenManager {

	/** @var string[] Valid scope values in ascending privilege order. */
	private const VALID_SCOPES = [ 'read_only', 'editor', 'admin', 'full' ];

	/** @var array<string, int> Scope hierarchy — higher int = more privileges. */
	private const SCOPE_HIERARCHY = [
		'read_only' => 0,
		'editor'    => 1,
		'admin'     => 2,
		'full'      => 3,
	];

	/** @var string Base62 alphabet for unbiased token generation. */
	private const TOKEN_CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

	/** @var int Number of random base62 characters after the g2rd_ prefix. */
	private const TOKEN_RANDOM_LENGTH = 43;

	/** @var int Default token validity in days before mandatory rotation. */
	private const DEFAULT_EXPIRES_DAYS = 90;

	/** Option : version de sécurité, augmentée par la révocation globale. */
	private const SECURITY_VERSION_OPTION = 'g2rd_mcp_security_version';

	/** @var McpEncryption Cryptographic operations. */
	private McpEncryption $crypto;

	/** @var McpAuditLog Audit log for token lifecycle events. */
	private McpAuditLog $audit;

	/**
	 * @param McpEncryption $crypto Encryption instance.
	 * @param McpAuditLog   $audit  Audit log instance.
	 */
	public function __construct( McpEncryption $crypto, McpAuditLog $audit ) {
		$this->crypto = $crypto;
		$this->audit  = $audit;
	}

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Creates a new MCP token for a user.
	 *
	 * Returns the raw token ONCE — it is never stored and cannot be retrieved.
	 * The caller must display it to the user immediately.
	 *
	 * @param int    $user_id User ID the token belongs to.
	 * @param string $name    Human-readable token name (max 100 chars).
	 * @param string $scope   One of: read_only, editor, admin, full.
	 * @param array<string, mixed> $options {
	 *     Optional overrides.
	 *     @type int      $expires_in_days Days until expiry (default 90).
	 *     @type string[] $allowed_ips     IP whitelist. Empty = all IPs allowed.
	 * }
	 * @return array{token: string, id: int, expires_at: string, scope: string}|false Token data or false on failure.
	 */
	public function create_token( int $user_id, string $name, string $scope, array $options = [] ): array|false {
		if ( ! $this->validate_scope( $scope ) ) {
			return false;
		}

		$expires_days = \max( 1, \absint( $options['expires_in_days'] ?? self::DEFAULT_EXPIRES_DAYS ) );

		$allowed_ips = null;
		if ( ! empty( $options['allowed_ips'] ) && \is_array( $options['allowed_ips'] ) ) {
			$valid_ips   = \array_filter(
				\array_map( '\sanitize_text_field', $options['allowed_ips'] ),
				static fn( string $ip ) => false !== \filter_var( $ip, \FILTER_VALIDATE_IP )
			);
			$allowed_ips = ! empty( $valid_ips ) ? \implode( ',', $valid_ips ) : null;
		}

		// Permissions explicites : une liste vide ou inconnue fait échouer la création,
		// jamais un repli silencieux sur la liste historique, plus large.
		$permissions = null;
		if ( isset( $options['permissions'] ) ) {
			$permissions = self::encode_permissions( $options['permissions'] );
			if ( null === $permissions ) {
				return false;
			}
		}

		$data = null === $permissions ? [] : [ 'permissions' => $permissions ];

		return $this->insert_token(
			$data + [
				'user_id'          => $user_id,
				'token_name'       => \sanitize_text_field( \substr( $name, 0, 100 ) ),
				'scope'            => $scope,
				'allowed_ips'      => $allowed_ips,
				'expires_at'       => \gmdate( 'Y-m-d H:i:s', \time() + $expires_days * \DAY_IN_SECONDS ),
				'site_hash'          => self::site_id(),
				'environments'     => \wp_get_environment_type(),
				'security_version' => self::security_version(),
			]
		);
	}

	/**
	 * Change les droits d'un jeton actif sans toucher au secret, à l'échéance ni à la liaison.
	 *
	 * Propriétaire seulement : contrairement à la révocation, ce changement peut élargir les droits
	 * exercés sous son compte. Un jeton standard devient personnalisé, sans retour possible.
	 *
	 * @param int    $token_id           Token row ID.
	 * @param int    $requesting_user_id User performing the change.
	 * @param mixed  $permissions        Liste complète des nouvelles permissions.
	 * @param string $scope              read_only ou editor.
	 * @return bool False si le jeton n'est pas modifiable ou la demande invalide.
	 */
	public function update_permissions( int $token_id, int $requesting_user_id, mixed $permissions, string $scope ): bool {
		global $wpdb;
		$table   = $wpdb->prefix . 'g2rd_mcp_tokens';
		$encoded = self::encode_permissions( $permissions );

		if ( null === $encoded || ! \in_array( $scope, [ 'read_only', 'editor' ], true ) ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live lookup; table name from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $token_id ),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $row || (int) $row['user_id'] !== $requesting_user_id || ! $this->is_token_row_valid( $row ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Write operation.
		if ( false === $wpdb->update( $table, [ 'permissions' => $encoded, 'scope' => $scope ], [ 'id' => $token_id ], [ '%s', '%s' ], [ '%d' ] ) ) {
			return false;
		}

		$stored = self::decode_permissions( $row['permissions'] ?? null );
		$before = $stored ?? McpAuthorization::standard();
		$after  = (array) self::decode_permissions( $encoded );

		$this->audit->log( [
			'user_id'        => $requesting_user_id,
			'token_id'       => $token_id,
			'ability_name'   => 'mcp/token-permissions',
			'input'          => [ 'before' => $stored, 'after' => $after, 'scope' => $scope ],
			'decision'       => 'allowed',
			// Seuls les écarts : la colonne est coupée à 500 caractères.
			'screen_context' => \sprintf(
				'%s%s>%s +[%s] -[%s]',
				null === $stored ? 'standard ' : '',
				(string) $row['scope'],
				$scope,
				\implode( ',', \array_diff( $after, $before ) ),
				\implode( ',', \array_diff( $before, $after ) )
			),
		] );

		return true;
	}

	/**
	 * @param mixed $permissions Liste demandée.
	 * @return string|null JSON à enregistrer ; null si la liste est vide ou contient une valeur inconnue.
	 */
	private static function encode_permissions( mixed $permissions ): ?string {
		$requested = \is_array( $permissions ) ? \array_values( \array_unique( $permissions ) ) : [];
		if ( [] === $requested || $requested !== \array_filter( $requested, static fn( $p ) => \is_string( $p ) && McpAuthorization::is_assignable( $p ) ) ) {
			return null;
		}

		return (string) \wp_json_encode( $requested );
	}

	/**
	 * Identifiant du site auquel un jeton est lié : hôte + identifiant de blog.
	 * Une base clonée sous un autre domaine ne reconnaît plus ses jetons.
	 *
	 * @return string SHA-256 hexadécimal.
	 */
	public static function site_id(): string {
		// L'option brute, pas home_url() : les extensions multilingues filtrent celle-ci par langue.
		$host = \strtolower( (string) \wp_parse_url( (string) \get_option( 'home' ), \PHP_URL_HOST ) );

		return \hash( 'sha256', $host . '|' . \get_current_blog_id() );
	}

	/** @return int Version de sécurité courante : l'augmenter périme tous les jetons. */
	public static function security_version(): int {
		return \max( 1, (int) \get_option( self::SECURITY_VERSION_OPTION, 1 ) );
	}

	/**
	 * Validates a raw token and returns its associated data.
	 *
	 * Performs format check, prefix lookup, constant-time hash comparison,
	 * revocation check and expiry check. Updates last_used_at on success.
	 *
	 * @param string $raw_token Raw token submitted by the MCP client.
	 * @return array{id: int, user_id: int, scope: string, allowed_ips: string|null, expires_at: string}|false Token data or false.
	 */
	public function validate_token( string $raw_token ): array|false {
		if ( ! $this->has_valid_format( $raw_token ) ) {
			return false;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';
		$hash  = $this->crypto->hash_token( $raw_token );

		// HMAC déterministe : l'index unique token_hash sert la recherche, aucun fragment du secret n'est nécessaire.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Token validation: live read required; table name from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE token_hash = %s LIMIT 1", $hash ),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Comparaison en temps constant, en plus de la clause WHERE (collation insensible à la casse).
		if ( ! $row || ! \hash_equals( (string) $row['token_hash'], $hash ) || ! $this->is_token_row_valid( $row ) ) {
			return false;
		}

		$this->update_last_used( (int) $row['id'] );

		return [
			'id'          => (int) $row['id'],
			'user_id'     => (int) $row['user_id'],
			'scope'       => (string) $row['scope'],
			'allowed_ips' => $row['allowed_ips'] ?? null,
			'expires_at'  => (string) $row['expires_at'],
			'permissions' => self::decode_permissions( $row['permissions'] ?? null ),
		];
	}

	/**
	 * Whether a token can still act for a user: it exists, belongs to that user,
	 * is neither revoked nor expired. Used before any deferred execution.
	 *
	 * @param int $token_id Token row ID.
	 * @param int $user_id  Expected owner.
	 * @return bool
	 */
	public function is_active( int $token_id, int $user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- live revocation check; table name from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $token_id ),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return \is_array( $row ) && (int) $row['user_id'] === $user_id && $this->is_token_row_valid( $row );
	}

	/**
	 * Revokes a token immediately.
	 *
	 * Only the owner of the token or a user with manage_options can revoke.
	 *
	 * @param int $token_id          Token row ID to revoke.
	 * @param int $requesting_user_id User performing the revocation.
	 * @return bool True if revoked, false if not found or unauthorised.
	 */
	public function revoke_token( int $token_id, int $requesting_user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live token lookup; table name from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT user_id, revoked_at FROM `{$table}` WHERE id = %d", $token_id ),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $row || ! \is_null( $row['revoked_at'] ) ) {
			return false;
		}

		$is_owner = (int) $row['user_id'] === $requesting_user_id;
		$is_admin = \current_user_can( 'manage_options' );

		if ( ! $is_owner && ! $is_admin ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Revocation update; no caching needed for a write operation.
		$result = $wpdb->update(
			$table,
			[ 'revoked_at' => \current_time( 'mysql', true ) ],
			[ 'id' => $token_id ],
			[ '%s' ],
			[ '%d' ]
		);

		return false !== $result;
	}

	/**
	 * Permissions explicites d'un jeton, pour l'exécution différée.
	 *
	 * @param int $token_id Token row ID.
	 * @return array<int, string>|null Null = pas de restriction propre ; [] = rien (ligne absente ou illisible).
	 */
	public function permissions_of( int $token_id ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live lookup; table name from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $token_id ),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $row ? self::decode_permissions( $row['permissions'] ?? null ) : [];
	}

	/**
	 * @param mixed $stored Colonne « permissions ».
	 * @return array<int, string>|null Une valeur illisible n'autorise rien.
	 */
	private static function decode_permissions( mixed $stored ): ?array {
		if ( null === $stored ) {
			return null;
		}

		$list = \json_decode( (string) $stored, true );

		return \is_array( $list ) ? \array_values( \array_filter( $list, 'is_string' ) ) : [];
	}

	/**
	 * Rotates a token: replaces its secret without widening anything — same owner,
	 * scope, IP list, site, environment and expiry date.
	 *
	 * @param int $token_id          Token row ID to rotate.
	 * @param int $requesting_user_id User performing the rotation.
	 * @return array{token: string, id: int, expires_at: string, scope: string}|false New token data or false.
	 */
	public function rotate_token( int $token_id, int $requesting_user_id ): array|false {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live token lookup for rotation; table name from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $token_id ),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Un jeton inactif ne renaît pas par rotation.
		if ( ! $row || ! $this->is_token_row_valid( $row ) ) {
			return false;
		}

		if ( (int) $row['user_id'] !== $requesting_user_id && ! \current_user_can( 'manage_options' ) ) {
			return false;
		}

		$new = $this->insert_token(
			\array_intersect_key(
				$row,
				\array_flip( [ 'user_id', 'token_name', 'scope', 'allowed_ips', 'expires_at', 'site_hash', 'environments', 'security_version', 'permissions' ] )
			)
		);

		if ( false === $new ) {
			return false;
		}

		// Jamais deux secrets valides : si l'ancien ne se révoque pas, le nouveau disparaît.
		if ( ! $this->revoke_token( $token_id, $requesting_user_id ) ) {
			$this->revoke_token( $new['id'], $requesting_user_id );
			return false;
		}

		return $new;
	}

	/**
	 * Révoque tous les jetons, ou tous ceux d'un utilisateur.
	 *
	 * La révocation globale augmente aussi la version de sécurité : un jeton reste
	 * refusé même si sa ligne échappe à la mise à jour.
	 * Le contrôle d'administrateur est fait par l'appelant (REST).
	 *
	 * @param int $user_id Propriétaire visé, 0 pour tous.
	 * @return bool False si la base a refusé la mise à jour.
	 */
	public function revoke_all( int $user_id = 0 ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';
		$query = "UPDATE `{$table}` SET revoked_at = UTC_TIMESTAMP() WHERE revoked_at IS NULL";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
		if ( 0 === $user_id ) {
			\update_option( self::SECURITY_VERSION_OPTION, self::security_version() + 1, false );
		} else {
			$query = $wpdb->prepare( "{$query} AND user_id = %d", $user_id );
		}

		return false !== $wpdb->query( $query );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Lists tokens for a user, optionally including inactive ones.
	 *
	 * Never returns token_hash, the binding columns or the raw token.
	 * Each row includes a computed 'status' field: 'active', 'expired', 'revoked',
	 * or why a live token is refused here: 'other_site', 'other_env', 'outdated'.
	 *
	 * @param int  $user_id          WordPress user ID.
	 * @param bool $include_inactive When true, revoked and expired tokens are included.
	 * @return array<int, array{id: int, token_name: string, scope: string, token_prefix: string, last_used_at: string|null, last_used_ip: string|null, expires_at: string, revoked_at: string|null, status: string}> Token list.
	 */
	public function list_tokens( int $user_id, bool $include_inactive = false ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';

		$where = $include_inactive ? '' : 'AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live token list; table name and where clause are controlled values.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, token_name, scope, token_prefix, last_used_at, last_used_ip, expires_at, revoked_at, created_at, site_hash, environments, security_version, permissions FROM `{$table}` WHERE user_id = %d {$where} ORDER BY created_at DESC",
				$user_id
			),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$rows = $rows ?: [];

		foreach ( $rows as &$row ) {
			if ( ! \is_null( $row['revoked_at'] ) ) {
				$row['status'] = 'revoked';
			} elseif ( ! empty( $row['expires_at'] ) && \strtotime( (string) $row['expires_at'] ) <= \time() ) {
				$row['status'] = 'expired';
			} else {
				$row['status'] = $this->refusal_reason( $row ) ?? 'active';
			}
			$row['permissions'] = self::decode_permissions( $row['permissions'] ?? null );
			unset( $row['site_hash'], $row['environments'], $row['security_version'] );
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Utilisateurs détenant au moins un jeton ni révoqué ni expiré.
	 *
	 * @return array<int, int> Identifiants d'utilisateurs.
	 */
	public function list_owner_ids(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Live list, no user input; table name from $wpdb->prefix.
		$rows = $wpdb->get_results( "SELECT DISTINCT user_id FROM `{$table}` WHERE revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()", \ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		return \array_map( '\absint', \array_column( $rows ?: [], 'user_id' ) );
	}

	/**
	 * Permanently deletes an inactive token row from the database.
	 *
	 * Only revoked or expired tokens can be purged — active tokens are refused.
	 * The caller must be the token owner or have manage_options.
	 *
	 * @param int $token_id          Token row ID to delete.
	 * @param int $requesting_user_id User performing the deletion.
	 * @return bool True if deleted, false if not found, active, or unauthorised.
	 */
	public function purge_token( int $token_id, int $requesting_user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'g2rd_mcp_tokens';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live lookup; table name from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT user_id, revoked_at, expires_at FROM `{$table}` WHERE id = %d", $token_id ),
			\ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $row ) {
			return false;
		}

		$is_owner = (int) $row['user_id'] === $requesting_user_id;
		$is_admin = \current_user_can( 'manage_options' );

		if ( ! $is_owner && ! $is_admin ) {
			return false;
		}

		$is_revoked = ! \is_null( $row['revoked_at'] );
		$is_expired = ! empty( $row['expires_at'] ) && \strtotime( (string) $row['expires_at'] ) <= \time();

		if ( ! $is_revoked && ! $is_expired ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Hard delete of inactive token; no cache to invalidate.
		$result = $wpdb->delete( $table, [ 'id' => $token_id ], [ '%d' ] );

		return false !== $result;
	}

	/**
	 * Returns usage statistics for a specific token.
	 *
	 * @param int $token_id Token row ID.
	 * @return array{last_used_at: string|null, last_used_ip: string|null, requests_last_24h: int} Stats.
	 */
	public function get_token_stats( int $token_id ): array {
		global $wpdb;
		$token_table = $wpdb->prefix . 'g2rd_mcp_tokens';
		$audit_table = $wpdb->prefix . 'g2rd_mcp_audit_log';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live stats queries; table names from $wpdb->prefix.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT last_used_at, last_used_ip FROM `{$token_table}` WHERE id = %d", $token_id ),
			\ARRAY_A
		);

		$count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM `{$audit_table}` WHERE token_id = %d AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)", $token_id )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return [
			'last_used_at'      => $row['last_used_at'] ?? null,
			'last_used_ip'      => $row['last_used_ip'] ?? null,
			'requests_last_24h' => $count,
		];
	}

	/**
	 * Checks if a token scope satisfies a minimum required scope.
	 *
	 * @param string $token_scope    The scope the token has.
	 * @param string $required_scope The minimum scope required.
	 * @return bool True if token scope >= required scope.
	 */
	public function scope_satisfies( string $token_scope, string $required_scope ): bool {
		$token_level    = self::SCOPE_HIERARCHY[ $token_scope ]    ?? -1;
		$required_level = self::SCOPE_HIERARCHY[ $required_scope ] ?? PHP_INT_MAX;

		return $token_level >= $required_level;
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/**
	 * Écrit un jeton neuf avec les attributs fournis.
	 *
	 * Format : g2rd2_<identifiant public, 12 hex>_<secret, 43 base62 = 256 bits>.
	 * Seul l'identifiant public est conservé en clair.
	 *
	 * @param array<string, mixed> $data Colonnes hors secret.
	 * @return array{token: string, id: int, expires_at: string, scope: string}|false
	 */
	private function insert_token( array $data ): array|false {
		global $wpdb;

		$prefix    = 'g2rd2_' . \bin2hex( \random_bytes( 6 ) );
		$raw_token = $prefix . '_' . $this->random_base62( self::TOKEN_RANDOM_LENGTH );

		$data['token_hash']   = $this->crypto->hash_token( $raw_token );
		$data['token_prefix'] = $prefix;
		$data['created_at']   = \current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Token creation: direct insert required.
		if ( false === $wpdb->insert( $wpdb->prefix . 'g2rd_mcp_tokens', $data ) ) {
			return false;
		}

		return [
			'token'      => $raw_token,
			'id'         => (int) $wpdb->insert_id,
			'expires_at' => (string) $data['expires_at'],
			'scope'      => (string) $data['scope'],
		];
	}

	/**
	 * Unbiased base62 sampling: bytes 248-255 are discarded (248 = 4 x 62).
	 *
	 * @param int $length Number of characters.
	 * @return string
	 */
	private function random_base62( int $length ): string {
		$result = '';

		for ( $count = 0; $count < $length; ) {
			$byte = \ord( \random_bytes( 1 ) );
			if ( $byte < 248 ) {
				$result .= self::TOKEN_CHARS[ $byte % 62 ];
				++$count;
			}
		}

		return $result;
	}

	/**
	 * Validates that a scope value is one of the allowed scopes.
	 *
	 * @param string $scope Scope to validate.
	 * @return bool True if valid.
	 */
	private function validate_scope( string $scope ): bool {
		return \in_array( $scope, self::VALID_SCOPES, true );
	}

	/**
	 * Single validity rule, shared by live requests, deferred execution and rotation.
	 * A missing column or value refuses the token.
	 *
	 * @param array<string, mixed> $row Database row from g2rd_mcp_tokens.
	 * @return bool True if the row represents a valid, usable token.
	 */
	private function is_token_row_valid( array $row ): bool {
		// Treat any non-null value as revoked — including empty string (fail closed).
		if ( null !== $row['revoked_at'] ) {
			return false;
		}

		if ( empty( $row['expires_at'] ) || \strtotime( (string) $row['expires_at'] . ' UTC' ) <= \time() ) {
			return false;
		}

		return null === $this->refusal_reason( $row );
	}

	/**
	 * @param array<string, mixed> $row Database row from g2rd_mcp_tokens.
	 * @return string|null Why the binding refuses this token here, null if it does not.
	 */
	private function refusal_reason( array $row ): ?string {
		if ( self::site_id() !== ( $row['site_hash'] ?? '' ) ) {
			return 'other_site';
		}

		if ( ! \in_array( \wp_get_environment_type(), \explode( ',', (string) ( $row['environments'] ?? '' ) ), true ) ) {
			return 'other_env';
		}

		return self::security_version() === (int) ( $row['security_version'] ?? 0 ) ? null : 'outdated';
	}

	/**
	 * Current format, or the g2rd_ format issued up to 1.45.0.
	 *
	 * @param string $raw_token String to check.
	 * @return bool True if format is valid.
	 */
	private function has_valid_format( string $raw_token ): bool {
		return 1 === \preg_match( '/^(?:g2rd2_[0-9a-f]{12}_[0-9A-Za-z]{43}|g2rd_[0-9A-Za-z]{40})$/D', $raw_token );
	}

	/**
	 * Updates last_used_at and last_used_ip for a token after successful validation.
	 *
	 * @param int $token_id Token row ID.
	 * @return void
	 */
	private function update_last_used( int $token_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- REMOTE_ADDR is set by the server, not user input.
		$ip = \sanitize_text_field( \wp_unslash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Last-used timestamp update on successful auth; no caching needed for a write.
		$wpdb->update(
			$wpdb->prefix . 'g2rd_mcp_tokens',
			[
				'last_used_at' => \current_time( 'mysql', true ),
				'last_used_ip' => \substr( $ip, 0, 45 ),
			],
			[ 'id' => $token_id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);
	}
}
