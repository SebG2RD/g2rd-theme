<?php
/**
 * MCP Server
 *
 * Registers the WordPress REST endpoint and dispatches inbound JSON-RPC 2.0
 * requests to the appropriate MCP abilities.
 *
 * Endpoint:  POST /wp-json/g2rd/v1/mcp
 * Auth:      Bearer token in Authorization header (validated by McpSecurityGate).
 *            permission_callback is always __return_true — WP session is never used.
 *
 * JSON-RPC methods handled:
 *   initialize            — unauthenticated capability handshake
 *   notifications/*       — unauthenticated notifications (202, no response)
 *   tools/list            — requires read_only scope
 *   tools/call            — dispatches to registered MCP abilities;
 *                           write tools (editor scope) enqueue for admin confirmation
 *
 * Admin confirmation handlers (admin-post.php — requires WP login):
 *   admin_post_g2rd_mcp_confirm — executes a confirmed write operation
 *   admin_post_g2rd_mcp_reject  — rejects a pending write operation
 *
 * @package    G2RD
 * @since      1.12.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * JSON-RPC 2.0 dispatcher over WordPress REST API.
 */
class McpServer {

	/** @var string REST namespace for the MCP endpoint. */
	private const REST_NAMESPACE = 'g2rd/v1';

	/** @var string MCP protocol version this server implements. */
	private const MCP_VERSION = '2024-11-05';

	/**
	 * Versions négociées par `initialize`, la préférée d'abord. 2025-03-26 en est absente
	 * (elle impose les lots JSON-RPC) ; 2026-07-28, sans handshake, n'est pas implémentée :
	 * son en-tête est refusé avec la liste, et le client se replie.
	 */
	private const PROTOCOL_VERSIONS = [ '2025-11-25', '2025-06-18', self::MCP_VERSION ];

	/** @var string Server name exposed in initialize response. */
	private const SERVER_NAME = 'G2RD MCP Server';

	/** @var string Server version exposed in initialize response. */
	private const SERVER_VERSION = '1.12.0';

	/** @var McpSecurityGate Seven-layer security orchestrator. */
	private McpSecurityGate $gate;

	/** @var McpAbilities Tool registry (read-only + write). */
	private ?McpAbilities $abilities;

	/** @var McpConfirmationQueue|null Write-ability confirmation queue (null in tests). */
	private ?McpConfirmationQueue $queue;

	/** @var McpEnvironmentPolicy Network trust rules. */
	private McpEnvironmentPolicy $policy;

	/**
	 * Accepts optional injected dependencies for testability.
	 * When all are omitted, builds the full production stack.
	 *
	 * @param McpSecurityGate|null      $gate      Security gate.
	 * @param McpAbilities|null         $abilities Tool registry.
	 * @param McpConfirmationQueue|null $queue     Confirmation queue.
	 * @param McpEnvironmentPolicy|null $policy    Network trust rules.
	 */
	public function __construct(
		?McpSecurityGate $gate = null,
		?McpAbilities $abilities = null,
		?McpConfirmationQueue $queue = null,
		?McpEnvironmentPolicy $policy = null
	) {
		$this->policy = $policy ?? new McpEnvironmentPolicy();

		if ( null === $gate ) {
			$crypto       = new McpEncryption();
			$limiter      = new McpRateLimiter( $crypto );
			$audit        = new McpAuditLog( $crypto );
			$tokens       = new McpTokenManager( $crypto, $audit );
			$this->gate   = new McpSecurityGate( $tokens, $limiter, $audit );
			$this->queue  = $queue ?? new McpConfirmationQueue( $crypto, $audit );
		} else {
			$this->gate  = $gate;
			$this->queue = $queue;
		}

		$this->abilities = $abilities;
	}

	/**
	 * Registre des outils, construit au premier appel : le serveur est créé au chargement
	 * du thème, avant que extensions et thèmes enfants n'aient enregistré les leurs.
	 *
	 * @return McpAbilities
	 */
	private function abilities(): McpAbilities {
		return $this->abilities ??= new McpAbilities( $this->queue );
	}

	// ── WordPress hooks ───────────────────────────────────────────────────────

	/**
	 * Registers REST and admin-post hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		\add_action( 'rest_api_init', [ $this, 'register_route' ] );
		\add_action( 'admin_post_g2rd_mcp_confirm', [ $this, 'handle_admin_confirm' ] );
		\add_action( 'admin_post_g2rd_mcp_reject', [ $this, 'handle_admin_reject' ] );
	}

	/**
	 * Registers the MCP REST route.
	 * Called by rest_api_init.
	 *
	 * @return void
	 */
	public function register_route(): void {
		\register_rest_route(
			self::REST_NAMESPACE,
			'/mcp',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_request' ],
				'permission_callback' => '__return_true',
			]
		);
		// Pas de flux SSE ni de session : le transport demande alors 405.
		\register_rest_route(
			self::REST_NAMESPACE,
			'/mcp',
			[
				'methods'             => 'GET, DELETE',
				'callback'            => static fn() => new \WP_REST_Response( null, 405, [ 'Allow' => 'POST' ] ),
				'permission_callback' => '__return_true',
			]
		);
	}

	// ── Request handler ───────────────────────────────────────────────────────

	/**
	 * Main entry point — validates JSON-RPC structure and dispatches.
	 *
	 * Returns HTTP 200 (JSON-RPC convention), except notifications (202) and
	 * refused transports (403, 413).
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response JSON-RPC 2.0 response.
	 */
	public function handle_request( \WP_REST_Request $request ): \WP_REST_Response {
		$violation = $this->policy->transport_violation( $request );
		if ( null !== $violation ) {
			return $this->rpc_error( null, -32001, $violation['message'], $violation['status'] );
		}

		$version = (string) $request->get_header( 'mcp-protocol-version' );
		if ( '' !== $version && ! \in_array( $version, self::PROTOCOL_VERSIONS, true ) ) {
			return new \WP_REST_Response(
				[
					'jsonrpc' => '2.0',
					'error'   => [
						'code'    => -32022,
						'message' => 'Unsupported protocol version',
						'data'    => [
							'supported' => self::PROTOCOL_VERSIONS,
							'requested' => \substr( \sanitize_text_field( $version ), 0, 32 ),
						],
					],
					'id'      => null,
				],
				400
			);
		}

		$body = $request->get_json_params();

		if ( ! $this->is_valid_jsonrpc( $body ) ) {
			// Compté comme un échec d'authentification : un flot de requêtes difformes est bloqué.
			$denied = $this->reject_anonymous( 'mcp/invalid-request', $this->build_request_context( $request ) );

			return 'ip_locked_out' === ( $denied['denial_code'] ?? '' )
				? $this->auth_error( null, $denied )
				: $this->rpc_error( null, -32600, 'Invalid Request' );
		}

		$method = (string) $body['method'];
		$params = $body['params'] ?? [];

		// Notifications have no 'id' — return 202, no response body required.
		if ( ! \array_key_exists( 'id', $body ) ) {
			return new \WP_REST_Response( null, 202 );
		}

		$id = $body['id'];

		// initialize — unauthenticated capability handshake.
		if ( 'initialize' === $method ) {
			return $this->handle_initialize( $id, $params );
		}

		// ping ne révèle rien : sans jeton, comme initialize.
		if ( 'ping' === $method ) {
			return $this->rpc_success( $id, new \stdClass() );
		}

		// All other methods require a Bearer token.
		$raw_token = $this->extract_bearer_token( $request );
		$client_ip = $this->policy->client_ip();
		$req_ctx   = $this->build_request_context( $request );

		if ( '' === $raw_token ) {
			$denied = $this->reject_anonymous( 'mcp/no-token', $req_ctx );

			return $this->auth_error( $id, $denied['allowed'] ? [ 'denial_code' => 'invalid_token' ] : $denied );
		}

		switch ( $method ) {
			case 'tools/list':
				return $this->handle_tools_list( $id, $params, $raw_token, $client_ip, $req_ctx );
			case 'tools/call':
				return $this->handle_tools_call( $id, $params, $raw_token, $client_ip, $req_ctx );
			default:
				return $this->rpc_error( $id, -32601, 'Method not found' );
		}
	}

	// ── Admin confirmation handlers ───────────────────────────────────────────

	/**
	 * Processes an administrator confirm click from the email link.
	 *
	 * Hooked to admin_post_g2rd_mcp_confirm (requires WP login via admin-post.php).
	 * Token entropy (256 bits) is the primary authentication; WP session is the gate.
	 *
	 * @return void
	 */
	public function handle_admin_confirm(): void {
		$this->handle_write_confirmation( 'confirm' );
	}

	/**
	 * Processes an administrator reject click from the email link.
	 *
	 * Hooked to admin_post_g2rd_mcp_reject (requires WP login via admin-post.php).
	 *
	 * @return void
	 */
	public function handle_admin_reject(): void {
		$this->handle_write_confirmation( 'reject' );
	}

	// ── MCP method handlers ───────────────────────────────────────────────────

	/**
	 * Handles the MCP initialize handshake (no auth required).
	 *
	 * @param mixed $id     JSON-RPC request ID.
	 * @param mixed $params Request params (protocolVersion asked by the client).
	 * @return \WP_REST_Response
	 */
	private function handle_initialize( mixed $id, mixed $params = [] ): \WP_REST_Response {
		$asked = \is_array( $params ) ? ( $params['protocolVersion'] ?? self::MCP_VERSION ) : self::MCP_VERSION;

		return $this->rpc_success( $id, [
			'protocolVersion' => \in_array( $asked, self::PROTOCOL_VERSIONS, true ) ? $asked : self::PROTOCOL_VERSIONS[0],
			'capabilities'    => [
				'tools' => [ 'listChanged' => false ],
			],
			'serverInfo'      => [
				'name'    => self::SERVER_NAME,
				'version' => self::SERVER_VERSION,
			],
		] );
	}

	/**
	 * Handles tools/list — returns all registered MCP tools.
	 *
	 * @param mixed                $id        JSON-RPC request ID.
	 * @param mixed                $params    Request params.
	 * @param string               $raw_token Bearer token.
	 * @param string               $client_ip Client IP address.
	 * @param array<string, mixed> $req_ctx   Request context (user_agent, screen_context, start_ms).
	 * @return \WP_REST_Response
	 */
	private function handle_tools_list( mixed $id, mixed $params, string $raw_token, string $client_ip, array $req_ctx = [] ): \WP_REST_Response {
		$gate_result = $this->gate->authorize(
			$raw_token,
			'read_only',
			'read',
			'mcp/tools-list',
			$params,
			$client_ip,
			$req_ctx
		);

		if ( ! $gate_result['allowed'] ) {
			return $this->auth_error( $id, $gate_result );
		}

		return $this->rpc_success( $id, [
			'tools' => $this->abilities()->list_tools( $gate_result ),
		] );
	}

	/**
	 * Handles tools/call — dispatches to a registered ability.
	 *
	 * Injects client_ip into the gate_result so write abilities can pass it
	 * to the confirmation queue's enqueue() method.
	 *
	 * @param mixed                $id        JSON-RPC request ID.
	 * @param mixed                $params    Request params (must include 'name').
	 * @param string               $raw_token Bearer token.
	 * @param string               $client_ip Client IP address.
	 * @param array<string, mixed> $req_ctx   Request context (user_agent, screen_context, start_ms).
	 * @return \WP_REST_Response
	 */
	private function handle_tools_call( mixed $id, mixed $params, string $raw_token, string $client_ip, array $req_ctx = [] ): \WP_REST_Response {
		$tool_name = \is_array( $params ) ? (string) ( $params['name'] ?? '' ) : '';
		$arguments = \is_array( $params ) ? ( $params['arguments'] ?? [] ) : [];

		if ( '' === $tool_name ) {
			return $this->rpc_error( $id, -32602, 'Invalid params: missing tool name' );
		}

		$ability = $this->abilities()->get( $tool_name );
		if ( null === $ability ) {
			// Outil inconnu : authentifier quand même le token avant de répondre,
			// sinon un appel sans token valide distinguerait « outil inconnu » de
			// « token invalide » et permettrait d'énumérer les outils existants.
			$probe = $this->gate->authorize(
				$raw_token,
				'read_only',
				'read',
				'mcp/tools-call',
				[ 'name' => $tool_name ],
				$client_ip,
				$req_ctx
			);
			if ( ! $probe['allowed'] ) {
				return $this->auth_error( $id, $probe );
			}
			return $this->rpc_error( $id, -32601, "Unknown tool: {$tool_name}" );
		}

		$gate_result = $this->gate->authorize(
			$raw_token,
			$ability['required_scope'],
			$ability['wp_capability'],
			$tool_name,
			$arguments,
			$client_ip,
			$req_ctx
		);

		if ( ! $gate_result['allowed'] ) {
			return $this->auth_error( $id, $gate_result );
		}

		// Expose client IP to write abilities for queue enqueue().
		$gate_result['client_ip'] = $client_ip;

		$slot = $this->gate->acquire_slot( (int) $gate_result['token_id'] );
		if ( null === $slot ) {
			return $this->auth_error( $id, [ 'denial_code' => 'rate_limited' ] );
		}

		try {
			$tool_result = $this->abilities()->call( $tool_name, $arguments, $gate_result );
		} finally {
			$this->gate->release_slot( $slot );
		}

		// Un échec d'outil est un résultat « isError », que le modèle peut lire ; les refus
		// d'accès restent des erreurs JSON-RPC.
		$structured = json_decode( (string) ( $tool_result['content'][0]['text'] ?? '' ) );
		if ( empty( $tool_result['isError'] ) && $structured instanceof \stdClass ) {
			$tool_result['structuredContent'] = $structured;
		}

		return $this->rpc_success( $id, $tool_result );
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/**
	 * Shared logic for confirm/reject admin-post handlers.
	 *
	 * Validates token format, delegates to queue, and calls wp_die() with
	 * a user-friendly message. The queue enforces single-use and TTL.
	 *
	 * @param string $action 'confirm' or 'reject'.
	 * @return void
	 */
	private function handle_write_confirmation( string $action ): void {
		// The link alone grants nothing: an administrator session is required.
		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die(
				\esc_html__( 'Seul un administrateur peut valider une opération MCP.', 'g2rd' ),
				\esc_html__( 'MCP — Accès refusé', 'g2rd' ),
				[ 'response' => 403 ]
			);
		}

		$is_post = 'POST' === \sanitize_text_field( \wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification -- the nonce is verified below, before any change.
		$token = \sanitize_text_field( \wp_unslash( (string) ( ( $is_post ? $_POST : $_GET )['token'] ?? '' ) ) );

		if ( null === $this->queue || ! \preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
			\wp_die(
				\esc_html__( 'Lien invalide ou malformé.', 'g2rd' ),
				\esc_html__( 'MCP — Erreur', 'g2rd' ),
				[ 'response' => 400, 'back_link' => true ]
			);
		}

		$nonce_action = "g2rd_mcp_{$action}_{$token}";

		// Following the link changes nothing: mail scanners and prefetchers do that.
		if ( ! $is_post ) {
			$this->render_confirmation_form( $action, $token, $nonce_action );
		}

		if ( ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( (string) ( $_POST['_wpnonce'] ?? '' ) ) ), $nonce_action ) ) {
			\wp_die(
				\esc_html__( 'Session expirée. Rouvrez le lien reçu par e-mail.', 'g2rd' ),
				\esc_html__( 'MCP — Erreur', 'g2rd' ),
				[ 'response' => 403, 'back_link' => true ]
			);
		}

		if ( 'confirm' === $action ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- un mot de passe se compare tel quel.
			$success = $this->queue->confirm( $token, (string) \wp_unslash( $_POST['password'] ?? '' ) );

			if ( ! $success && 'password_required' === $this->queue->get_last_error() ) {
				$this->render_confirmation_form( $action, $token, $nonce_action, true );
			}

			if ( $success ) {
				\wp_die(
					$this->build_confirmation_html( $this->queue->get_last_report() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built with per-value escaping in build_confirmation_html()
					\esc_html__( 'MCP — Confirmation', 'g2rd' ),
					[ 'response' => 200, 'back_link' => true ]
				);
			}

			\wp_die(
				\esc_html__( 'Lien invalide, expiré ou déjà utilisé. Aucune modification effectuée.', 'g2rd' ),
				\esc_html__( 'MCP — Erreur de confirmation', 'g2rd' ),
				[ 'response' => 403, 'back_link' => true ]
			);
		}

		$success = $this->queue->reject( $token );

		if ( $success ) {
			\wp_die(
				\esc_html__( 'Opération MCP refusée. Aucune modification effectuée.', 'g2rd' ),
				\esc_html__( 'MCP — Refus', 'g2rd' ),
				[ 'response' => 200, 'back_link' => true ]
			);
		}

		\wp_die(
			\esc_html__( 'Lien invalide, expiré ou déjà utilisé.', 'g2rd' ),
			\esc_html__( 'MCP — Erreur de refus', 'g2rd' ),
			[ 'response' => 403, 'back_link' => true ]
		);
	}

	/**
	 * Shows the recap page whose button performs the confirmation or rejection.
	 *
	 * @param string $action       'confirm' or 'reject'.
	 * @param string $token        Validated 64-hex token.
	 * @param string $nonce_action Nonce action bound to this token.
	 * @return void
	 */
	private function render_confirmation_form( string $action, string $token, string $nonce_action, bool $wrong_password = false ): void {
		$tool = $this->queue->pending_tool_name( $action, $token );

		if ( null === $tool ) {
			\wp_die(
				\esc_html__( 'Lien invalide, expiré ou déjà utilisé. Aucune modification effectuée.', 'g2rd' ),
				\esc_html__( 'MCP — Erreur', 'g2rd' ),
				[ 'response' => 403, 'back_link' => true ]
			);
		}

		$label = 'confirm' === $action
			? \esc_html__( 'Confirmer et exécuter', 'g2rd' )
			: \esc_html__( 'Refuser l’opération', 'g2rd' );

		$recap = 'confirm' === $action ? $this->queue->password_recap( $token ) : null;
		$extra = '';
		if ( null !== $recap ) {
			$extra = ( $wrong_password ? '<p role="alert"><strong>' . \esc_html__( 'Mot de passe incorrect. Rien n’a été exécuté.', 'g2rd' ) . '</strong></p>' : '' )
				. '<pre style="white-space:pre-wrap;max-height:320px;overflow:auto">' . \esc_html( $recap ) . '</pre>'
				. '<p><label for="g2rd-mcp-password">' . \esc_html__( 'Opération sensible : saisissez votre mot de passe WordPress.', 'g2rd' ) . '</label><br>'
				. '<input type="password" id="g2rd-mcp-password" name="password" autocomplete="current-password" required></p>';
		}

		$html = '<p>' . \esc_html__( 'Opération demandée par un agent MCP :', 'g2rd' ) . ' <strong>' . \esc_html( $tool ) . '</strong></p>'
			. '<p>' . \esc_html__( 'Le détail de ce qui sera écrit figure dans l’e-mail de confirmation.', 'g2rd' ) . '</p>'
			. '<form method="post" action="' . \esc_url( \admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . \esc_attr( "g2rd_mcp_{$action}" ) . '">'
			. '<input type="hidden" name="token" value="' . \esc_attr( $token ) . '">'
			. '<input type="hidden" name="_wpnonce" value="' . \esc_attr( \wp_create_nonce( $nonce_action ) ) . '">'
			. $extra
			. '<p><button type="submit" class="button button-primary button-large">' . $label . '</button></p>'
			. '</form>';

		\wp_die(
			$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped above
			\esc_html__( 'MCP — Validation requise', 'g2rd' ),
			[ 'response' => 200 ]
		);
	}

	/**
	 * Builds the HTML body shown after a successful confirmation.
	 *
	 * For composite operations (g2rd_create-full-post, g2rd_batch) it renders a rich
	 * recap with per-value escaping and clickable Edit/View links; otherwise it
	 * returns the generic success message. All dynamic values are escaped here, so
	 * the returned string is safe to pass directly to wp_die().
	 *
	 * @param array<string, mixed>|null $report Structured execution report, or null.
	 * @return string Safe HTML.
	 */
	private function build_confirmation_html( ?array $report ): string {
		$generic = \esc_html__( 'Opération MCP confirmée et exécutée avec succès.', 'g2rd' );

		if ( null === $report ) {
			return $generic;
		}

		// Batch recap.
		if ( ! empty( $report['batch'] ) ) {
			$items = '';
			foreach ( (array) ( $report['operations'] ?? [] ) as $op ) {
				$state  = empty( $op['success'] ) ? '❌' : '✅';
				$label  = \esc_html( (string) ( $op['tool'] ?? '?' ) );
				$err    = empty( $op['error'] ) ? '' : ' (' . \esc_html( (string) $op['error'] ) . ')';
				$items .= "<li>{$state} {$label}{$err}</li>";
			}
			return '<p>' . \esc_html__( 'Lot MCP exécuté.', 'g2rd' ) . '</p><ul>' . $items . '</ul>';
		}

		// create-full-post recap.
		if ( 'g2rd_create-full-post' === ( $report['tool'] ?? '' ) ) {
			if ( empty( $report['success'] ) ) {
				return '<p>' . \esc_html__( "Échec de la création de l'article.", 'g2rd' ) . ' '
					. \esc_html( (string) ( $report['error'] ?? '' ) ) . '</p>';
			}

			$steps = '';
			foreach ( (array) ( $report['steps'] ?? [] ) as $name => $state ) {
				$steps .= '<li>' . \esc_html( (string) $name ) . ' : ' . \esc_html( (string) $state ) . '</li>';
			}

			$post_url = (string) ( $report['post_url'] ?? '' );
			$edit_url = (string) ( $report['edit_url'] ?? '' );
			$links    = '';
			if ( '' !== $edit_url ) {
				$links .= '<a href="' . \esc_url( $edit_url ) . '">' . \esc_html__( 'Éditer', 'g2rd' ) . '</a> ';
			}
			if ( '' !== $post_url ) {
				$links .= '<a href="' . \esc_url( $post_url ) . '">' . \esc_html__( 'Voir', 'g2rd' ) . '</a>';
			}

			return '<p>' . \esc_html__( 'Article créé avec succès.', 'g2rd' ) . '</p>'
				. '<p>' . \esc_html__( "ID de l'article :", 'g2rd' ) . ' ' . (int) ( $report['post_id'] ?? 0 )
				. ' — ' . \esc_html__( 'Média :', 'g2rd' ) . ' ' . (int) ( $report['attachment_id'] ?? 0 ) . '</p>'
				. ( '' !== $links ? '<p>' . $links . '</p>' : '' )
				. '<ul>' . $steps . '</ul>';
		}

		return $generic;
	}

	/**
	 * Fait passer un appel sans jeton par le contrôle d'accès, qui le compte et le refuse.
	 *
	 * @param string               $name    Nom journalisé.
	 * @param array<string, mixed> $req_ctx Contexte de la requête.
	 * @return array<string, mixed> Résultat du contrôle.
	 */
	private function reject_anonymous( string $name, array $req_ctx ): array {
		return $this->gate->authorize( '', 'read_only', 'read', $name, [], $this->policy->client_ip(), $req_ctx );
	}

	/**
	 * Returns true for a structurally valid JSON-RPC 2.0 request.
	 *
	 * Note: batch requests (array body) are intentionally unsupported.
	 *
	 * @param mixed $body Decoded request body.
	 * @return bool
	 */
	private function is_valid_jsonrpc( mixed $body ): bool {
		return \is_array( $body )
			&& isset( $body['jsonrpc'], $body['method'] )
			&& '2.0' === $body['jsonrpc']
			&& \is_string( $body['method'] )
			&& '' !== $body['method'];
	}

	/**
	 * Extracts the raw Bearer token from the Authorization header.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return string Token value, or empty string if absent/malformed.
	 */
	private function extract_bearer_token( \WP_REST_Request $request ): string {
		$auth = (string) ( $request->get_header( 'authorization' ) ?? '' );

		if ( ! \str_starts_with( $auth, 'Bearer ' ) ) {
			return '';
		}

		return \trim( \substr( $auth, 7 ) );
	}

	/**
	 * Builds the request context array from HTTP headers for audit log enrichment.
	 *
	 * Captures User-Agent, the X-G2RD-Screen header (injected by McpJsBridge on
	 * admin pages), and the request start timestamp so the security gate can
	 * store user_agent, screen_context, and execution_ms in every audit entry.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return array{start_ms: int, screen_context: string, user_agent: string}
	 */
	private function build_request_context( \WP_REST_Request $request ): array {
		return [
			'start_ms'       => (int) \round( \microtime( true ) * 1000 ),
			'screen_context' => \sanitize_text_field( \substr( (string) ( $request->get_header( 'x-g2rd-screen' ) ?? '' ), 0, 500 ) ),
			'user_agent'     => \sanitize_text_field( \substr( (string) ( $request->get_header( 'user-agent' ) ?? '' ), 0, 255 ) ),
		];
	}

	/**
	 * Returns a JSON-RPC 2.0 success response (HTTP 200).
	 *
	 * @param mixed $id     Request ID.
	 * @param mixed $result Result payload.
	 * @return \WP_REST_Response
	 */
	private function rpc_success( mixed $id, mixed $result ): \WP_REST_Response {
		return new \WP_REST_Response(
			[
				'jsonrpc' => '2.0',
				'result'  => $result,
				'id'      => $id,
			],
			200
		);
	}

	/**
	 * Returns a JSON-RPC 2.0 error response (HTTP 200 unless a status is given).
	 *
	 * @param mixed  $id      Request ID (null for parse/invalid-request errors).
	 * @param int    $code    JSON-RPC error code.
	 * @param string $message Human-readable message.
	 * @param int    $status  HTTP status.
	 * @return \WP_REST_Response
	 */
	private function rpc_error( mixed $id, int $code, string $message, int $status = 200 ): \WP_REST_Response {
		return new \WP_REST_Response(
			[
				'jsonrpc' => '2.0',
				'error'   => [
					'code'    => $code,
					'message' => $message,
				],
				'id'      => $id,
			],
			$status
		);
	}

	/**
	 * Maps a SecurityGate denial to a generic JSON-RPC -32001 error.
	 *
	 * The detailed reason stays in the audit log: telling the caller which scope,
	 * capability or address failed helps an attacker probe the server.
	 *
	 * @param mixed                $id          Request ID.
	 * @param array<string, mixed> $gate_result Denial result from McpSecurityGate.
	 * @return \WP_REST_Response
	 */
	private function auth_error( mixed $id, array $gate_result ): \WP_REST_Response {
		[ $status, $message ] = match ( (string) ( $gate_result['denial_code'] ?? '' ) ) {
			'invalid_token'                 => [ 401, 'Authentication failed' ],
			'ip_locked_out', 'rate_limited' => [ 429, 'Too many requests' ],
			default                         => [ 403, 'Access denied' ],
		};

		$response = $this->rpc_error( $id, -32001, $message, $status );
		if ( 401 === $status ) {
			$response->header( 'WWW-Authenticate', 'Bearer' );
		}

		return $response;
	}
}
