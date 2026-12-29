<?php
/**
 * MCP Security Gate
 *
 * Orchestrates the seven security layers for every inbound MCP request:
 *
 *   Layer 1 — Token validation           (McpTokenManager::validate_token), lockout of failing addresses
 *   Layer 2 — IP allowlist enforcement   (token.allowed_ips)
 *   Layer 3 — Quotas                     (McpRateLimiter), refused calls included
 *   Layer 4 — Token scope check          (McpTokenManager::scope_satisfies)
 *   Layer 5 — Granular permissions and emergency lock
 *   Layer 6 — WordPress capability check (current_user_can)
 *   Layer 7 — Audit log                  (McpAuditLog::log)
 *
 * Fail-closed: any failed layer returns a denial result and logs the event.
 *
 * @package    G2RD
 * @since      1.12.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Seven-layer security orchestrator for inbound MCP requests.
 */
class McpSecurityGate {

	/** @var McpTokenManager Token lifecycle manager. */
	private McpTokenManager $tokens;

	/** @var McpRateLimiter Rate limiting per client IP. */
	private McpRateLimiter $limiter;

	/** @var McpAuditLog INSERT-only audit trail. */
	private McpAuditLog $audit;

	/**
	 * @param McpTokenManager $tokens  Token manager instance.
	 * @param McpRateLimiter  $limiter Rate limiter instance.
	 * @param McpAuditLog     $audit   Audit log instance.
	 */
	public function __construct(
		McpTokenManager $tokens,
		McpRateLimiter $limiter,
		McpAuditLog $audit
	) {
		$this->tokens  = $tokens;
		$this->limiter = $limiter;
		$this->audit   = $audit;
	}

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Runs all seven security layers for an inbound MCP request.
	 *
	 * @param string               $raw_token      Bearer token from Authorization header.
	 * @param string               $required_scope  Minimum scope needed for this ability.
	 * @param string               $wp_capability   WordPress capability required (e.g. 'edit_posts').
	 * @param string               $ability_name    MCP ability identifier (e.g. 'g2rd/list-posts').
	 * @param mixed                $input           Raw request payload (hashed before audit storage).
	 * @param string               $client_ip       Client IP address.
	 * @param array<string, mixed> $req_ctx         Optional request context: start_ms, user_agent, screen_context.
	 * @return array{allowed: bool, user_id: int, token_id: int, scope: string, denial_reason: string, denial_code: string} Gate result.
	 */
	public function authorize(
		string $raw_token,
		string $required_scope,
		string $wp_capability,
		string $ability_name,
		mixed $input,
		string $client_ip,
		array $req_ctx = []
	): array {
		// Le jeton d'abord : sa vérification coûte une requête indexée, et un détenteur
		// légitime ne doit pas être bloqué par les essais d'un autre depuis la même adresse.
		$token_data = $this->tokens->validate_token( $raw_token );
		if ( false === $token_data ) {
			return $this->reject_unauthenticated( $ability_name, $input, $client_ip, $req_ctx );
		}

		$user_id  = $token_data['user_id'];
		$token_id = $token_data['id'];

		if ( ! $this->check_ip_allowlist( $client_ip, $token_data['allowed_ips'] ) ) {
			// Hors quota du jeton (le propriétaire ne doit pas le perdre), mais une ligne par minute.
			return 1 === $this->limiter->hit( 'logged', 'ip:' . $token_id . '|' . $client_ip )
				? $this->deny( $user_id, $token_id, $ability_name, $input, $client_ip, 'ip_not_allowed', 'Client IP is not in the token allowlist', $req_ctx )
				: $this->refusal( $user_id, $token_id, 'ip_not_allowed', 'Client IP is not in the token allowlist' );
		}

		// Quotas avant les droits : un appel refusé compte aussi.
		if ( ! $this->within_quotas( $token_id, $user_id, $ability_name, $required_scope, $input, $client_ip ) ) {
			// Une seule ligne de journal par jeton et par minute : un flot ne doit pas le remplir.
			return 1 === $this->limiter->hit( 'logged', 'rate:' . $token_id )
				? $this->deny( $user_id, $token_id, $ability_name, $input, $client_ip, 'rate_limited', 'Too many requests — please slow down', $req_ctx )
				: $this->refusal( $user_id, $token_id, 'rate_limited', 'Too many requests' );
		}

		// Layer 3: Scope hierarchy check.
		if ( ! $this->tokens->scope_satisfies( $token_data['scope'], $required_scope ) ) {
			return $this->deny( $user_id, $token_id, $ability_name, $input, $client_ip, 'insufficient_scope', "Token scope '{$token_data['scope']}' does not satisfy required '{$required_scope}'", $req_ctx );
		}

		// Permissions granulaires, lots compris. Elles restreignent la portée, jamais l'inverse.
		$permissions = $token_data['permissions'] ?? null;
		if ( ! McpAuthorization::allows_call( $permissions, $ability_name, $input ) ) {
			return $this->deny( $user_id, $token_id, $ability_name, $input, $client_ip, 'insufficient_permission', 'Token lacks permission: ' . McpAuthorization::permission_of( $ability_name ), $req_ctx );
		}

		// Verrou d'urgence — après l'authentification : un anonyme ne voit que « jeton invalide ».
		if ( ( new McpEmergencyLock() )->blocks( $required_scope ) ) {
			return $this->deny( $user_id, $token_id, $ability_name, $input, $client_ip, 'locked', 'MCP emergency lock is active', $req_ctx );
		}

		// Layer 4: WordPress capability check.
		if ( ! $this->check_wp_capability( $user_id, $wp_capability ) ) {
			return $this->deny( $user_id, $token_id, $ability_name, $input, $client_ip, 'insufficient_capability', "User lacks required WordPress capability: {$wp_capability}", $req_ctx );
		}

		// Layer 7: Audit log — allowed decision.
		$execution_ms = isset( $req_ctx['start_ms'] )
			? \max( 0, (int) \round( \microtime( true ) * 1000 ) - $req_ctx['start_ms'] )
			: null;

		$this->audit->log( [
			'user_id'        => $user_id,
			'token_id'       => $token_id,
			'ip_address'     => $client_ip,
			'ability_name'   => $ability_name,
			'input'          => $input,
			'decision'       => 'allowed',
			'user_agent'     => $req_ctx['user_agent'] ?? '',
			'execution_ms'   => $execution_ms,
			'screen_context' => $req_ctx['screen_context'] ?? '',
		] );

		return [
			'allowed'       => true,
			'user_id'       => $user_id,
			'token_id'      => $token_id,
			'scope'         => $token_data['scope'],
			'permissions'   => $permissions,
			'denial_reason' => '',
			'denial_code'   => '',
		];
	}

	/**
	 * Entry for a user WordPress has already authenticated (Abilities API).
	 *
	 * There is no token here: the caller has checked the capability, this adds
	 * the per-user quota and the audit trail. Never used by the MCP route.
	 *
	 * @param string $ability_name Ability identifier.
	 * @param mixed  $input        Ability input (hashed before audit storage).
	 * @param bool   $readonly     False (défaut) traite la capacité comme une écriture.
	 * @return bool False when the user is over quota or the emergency lock applies.
	 */
	public function authorize_wp_user( string $ability_name, mixed $input, bool $readonly = false ): bool {
		$user_id   = (int) \get_current_user_id();
		$client_ip = ( new McpEnvironmentPolicy() )->client_ip();

		if ( ( new McpEmergencyLock() )->blocks( $readonly ? 'read_only' : 'editor' ) ) {
			$this->deny( $user_id, 0, $ability_name, $input, $client_ip, 'locked', 'MCP emergency lock is active' );
			return false;
		}

		if ( ! $this->limiter->allow( 'user', (string) $user_id ) || ( ! $readonly && ! $this->limiter->allow( 'write', "user:{$user_id}" ) ) ) {
			if ( 1 === $this->limiter->hit( 'logged', 'rate:user:' . $user_id ) ) {
				$this->deny( $user_id, 0, $ability_name, $input, $client_ip, 'rate_limited', 'Too many requests' );
			}
			return false;
		}

		$this->audit->log( [
			'user_id'      => $user_id,
			'token_id'     => 0,
			'ip_address'   => $client_ip,
			'user_agent'   => \sanitize_text_field( \wp_unslash( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- ?? fournit le défaut.
			'ability_name' => $ability_name,
			'input'        => $input,
			'decision'     => 'allowed',
		] );

		return true;
	}

	/**
	 * Réserve une place d'exécution simultanée pour un jeton.
	 *
	 * @param int $token_id Jeton authentifié.
	 * @return string|null null si le jeton exécute déjà le maximum d'appels.
	 */
	public function acquire_slot( int $token_id ): ?string {
		return $this->limiter->acquire_slot( (string) $token_id );
	}

	/**
	 * @param string $name Valeur rendue par acquire_slot().
	 * @return void
	 */
	public function release_slot( string $name ): void {
		$this->limiter->release_slot( $name );
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/**
	 * Appel sans jeton valide : compte l'échec, bloque l'adresse, borne le journal.
	 *
	 * @param string               $ability_name Ability visée.
	 * @param mixed                $input        Arguments reçus.
	 * @param string               $client_ip    Adresse du client.
	 * @param array<string, mixed> $req_ctx      Contexte de la requête.
	 * @return array<string, mixed> Refus.
	 */
	private function reject_unauthenticated( string $ability_name, mixed $input, string $client_ip, array $req_ctx ): array {
		$failures = $this->limiter->auth_failure( $client_ip );

		if ( $failures <= McpRateLimiter::AUTH_FAILURE_THRESHOLD ) {
			return $this->deny( 0, 0, $ability_name, $input, $client_ip, 'invalid_token', 'Token is invalid, expired or revoked', $req_ctx );
		}

		// Seul le déclenchement du blocage est journalisé, pas les appels qui suivent.
		return McpRateLimiter::AUTH_FAILURE_THRESHOLD + 1 === $failures
			? $this->deny( 0, 0, $ability_name, $input, $client_ip, 'ip_locked_out', 'IP locked out due to repeated authentication failures', $req_ctx )
			: $this->refusal( 0, 0, 'ip_locked_out', 'IP locked out' );
	}

	/**
	 * @return bool False si l'un des quotas (adresse, jeton, utilisateur, outil, écritures) est dépassé.
	 */
	private function within_quotas( int $token_id, int $user_id, string $ability_name, string $required_scope, mixed $input, string $client_ip ): bool {
		$operations = 'g2rd_batch' === $ability_name && \is_array( $input ) && \is_array( $input['operations'] ?? null ) ? \count( $input['operations'] ) : 1;
		$writes     = 'read_only' !== $required_scope && McpAuthorization::is_write( $ability_name );
		// Un lot plus grand que le plafond consomme toute la minute au lieu d'être toujours refusé.
		$operations = \min( $operations, McpRateLimiter::limits()['write'] );

		return $this->limiter->allow( 'ip', $client_ip )
			&& $this->limiter->allow( 'token', (string) $token_id )
			&& $this->limiter->allow( 'user', (string) $user_id )
			&& $this->limiter->allow( 'tool', $token_id . '|' . $ability_name )
			&& ( ! $writes || $this->limiter->allow( 'write', (string) $token_id, \max( 1, $operations ) ) );
	}

	/** @return array<string, mixed> Refus sans écriture au journal. */
	private function refusal( int $user_id, int $token_id, string $code, string $reason ): array {
		return [
			'allowed'       => false,
			'user_id'       => $user_id,
			'token_id'      => $token_id,
			'scope'         => '',
			'denial_reason' => $reason,
			'denial_code'   => $code,
		];
	}

	/**
	 * Builds a denial result and writes it to the audit log.
	 *
	 * @param int                  $user_id      WordPress user ID (0 if unknown).
	 * @param int                  $token_id     Token row ID (0 if unknown).
	 * @param string               $ability_name Ability being attempted.
	 * @param mixed                $input        Raw request payload.
	 * @param string               $client_ip    Client IP address.
	 * @param string               $code         Machine-readable denial code.
	 * @param string               $reason       Human-readable denial reason.
	 * @param array<string, mixed> $req_ctx      Optional request context: start_ms, user_agent, screen_context.
	 * @return array{allowed: bool, user_id: int, token_id: int, scope: string, denial_reason: string, denial_code: string}
	 */
	private function deny(
		int $user_id,
		int $token_id,
		string $ability_name,
		mixed $input,
		string $client_ip,
		string $code,
		string $reason,
		array $req_ctx = []
	): array {
		$execution_ms = isset( $req_ctx['start_ms'] )
			? \max( 0, (int) \round( \microtime( true ) * 1000 ) - $req_ctx['start_ms'] )
			: null;

		$this->audit->log( [
			'user_id'        => $user_id,
			'token_id'       => $token_id,
			'ip_address'     => $client_ip,
			'ability_name'   => $ability_name,
			'input'          => $input,
			'decision'       => 'denied',
			'denial_reason'  => "[{$code}] {$reason}",
			'user_agent'     => $req_ctx['user_agent'] ?? '',
			'execution_ms'   => $execution_ms,
			'screen_context' => $req_ctx['screen_context'] ?? '',
		] );

		return $this->refusal( $user_id, $token_id, $code, $reason );
	}

	/**
	 * Checks whether the given user has the required WordPress capability.
	 *
	 * Switches to the user's context if the current user is different,
	 * then restores the original context. This ensures capability checks
	 * are always performed against the token's owner, never the HTTP session.
	 *
	 * @param int    $user_id    WordPress user ID.
	 * @param string $capability WordPress capability slug.
	 * @return bool True if the user has the capability.
	 */
	private function check_wp_capability( int $user_id, string $capability ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		$current  = \get_current_user_id();
		$switched = $current !== $user_id;

		if ( $switched ) {
			\wp_set_current_user( $user_id );
		}

		try {
			$has = \current_user_can( $capability );
		} finally {
			// Always restore original user, even if current_user_can() throws.
			if ( $switched ) {
				\wp_set_current_user( $current );
			}
		}

		return $has;
	}

	/**
	 * Checks whether the client IP is in the token's allowlist.
	 *
	 * @param string      $client_ip   Client IP address.
	 * @param string|null $allowed_ips Comma-separated allowlist, or null for unrestricted.
	 * @return bool True if allowed.
	 */
	private function check_ip_allowlist( string $client_ip, ?string $allowed_ips ): bool {
		if ( null === $allowed_ips || '' === $allowed_ips ) {
			return true;
		}

		$list = \array_map( 'trim', \explode( ',', $allowed_ips ) );

		return \in_array( $client_ip, $list, true );
	}
}
