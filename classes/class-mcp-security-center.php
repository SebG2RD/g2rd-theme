<?php
/**
 * Données du centre de sécurité MCP, réservées à l'administration.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Lecture seule, tous jetons confondus : ne sert que les routes `manage_options`, jamais un outil
 * MCP. Seules des métadonnées sortent, ni arguments ni valeurs avant/après.
 */
class McpSecurityCenter {

	/** Extensions à interrupteurs : nom => [ réglages de lecture, réglages d'écriture ]. */
	private const SWITCHES = [
		'woocommerce'     => [ [ 'mcp_woo_orders' ], [ 'mcp_woo_order_notes', 'mcp_woo_store_write' ] ],
		'fluentcart'      => [ [ 'mcp_fluentcart_orders' ], [ 'mcp_fluentcart_write', 'mcp_fluentcart_store_write' ] ],
		'fluentforms'     => [ [ 'mcp_fluent_forms' ], [ 'mcp_fluent_forms_write', 'mcp_fluent_forms_store_write' ] ],
		'fluentcommunity' => [ [ 'mcp_fluentcommunity' ], [ 'mcp_fluentcommunity_write' ] ],
		'fluentcrm'       => [ [ 'mcp_fluentcrm' ], [ 'mcp_fluent_notes_write' ] ],
	];

	/** @return array<string, mixed> Chiffres et contrôles de la vue d'ensemble. */
	public function overview(): array {
		$lock   = new McpEmergencyLock();
		$level  = $lock->level();
		$report = \get_option( McpMaintenance::REPORT_OPTION, null );

		return [
			'environment'    => \wp_get_environment_type(),
			'lock'           => $level,
			'lock_minimum'   => $lock->minimum(),
			'active_tokens'  => $this->count( 'g2rd_mcp_tokens', 'revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()' ),
			'denied_24h'     => $this->count( 'g2rd_mcp_audit_log', "decision = 'denied' AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY" ),
			'pending'        => $this->count( 'g2rd_mcp_confirmation_queue', "status = 'pending' AND expires_at > UTC_TIMESTAMP()" ),
			// Seul un environnement local accepte le MCP sans HTTPS (McpEnvironmentPolicy).
			'https_required' => 'local' !== \wp_get_environment_type(),
			'integrity'      => \is_array( $report ) ? (bool) $report['valid'] : null,
		];
	}

	/** @return array<string, array<int, array<string, mixed>>> Dernières tâches, opérations et changements. */
	public function activity(): array {
		$jobs       = $this->latest( 'g2rd_mcp_jobs', 'user_id, token_id, status, total, done, failed, created_at', 20 );
		$operations = $this->latest( 'g2rd_mcp_confirmation_queue', 'user_id, token_id, ability_name, status, success, risk, created_at, expires_at', 20 );
		$changes    = $this->latest( 'g2rd_mcp_changes', 'user_id, token_id, tool, object_id, created_at, restored_at', 50 );
		$names      = $this->token_names( \array_merge( $jobs, $operations, $changes ) );

		$actor = static function ( array $row ) use ( $names ): array {
			$user = \get_userdata( (int) $row['user_id'] );

			return [
				// Un jeton révoqué est supprimé : son numéro reste, pas son nom.
				'token'      => $names[ (int) $row['token_id'] ] ?? '#' . (int) $row['token_id'],
				'user'       => $user ? (string) $user->display_name : '#' . (int) $row['user_id'],
				'created_at' => (string) $row['created_at'],
			];
		};

		return [
			'jobs'       => \array_map(
				static fn( array $row ): array => $actor( $row ) + [
					'status' => (string) $row['status'],
					'total'  => (int) $row['total'],
					'done'   => (int) $row['done'],
					'failed' => (int) $row['failed'],
				],
				$jobs
			),
			'operations' => \array_map(
				static function ( array $row ) use ( $actor ): array {
					$state = McpOperations::present( $row );

					return $actor( $row ) + [
						'tool'   => $state['data']['tool'],
						'risk'   => $state['data']['risk'],
						'status' => $state['status'],
					];
				},
				$operations
			),
			'changes'    => \array_map(
				static fn( array $row ): array => $actor( $row ) + [
					'tool'      => (string) $row['tool'],
					'object_id' => (int) $row['object_id'],
					'restored'  => ! empty( $row['restored_at'] ),
				],
				$changes
			),
		];
	}

	/** @return array<string, mixed> Intégrations détectées, leurs interrupteurs et les quotas. */
	public function settings(): array {
		$versions = \array_column( McpIntegrations::integrations(), 'version', 'name' );
		$on       = static fn( array $keys ): bool => [] !== \array_filter( $keys, [ ThemeOptions::class, 'isFeatureEnabled' ] );
		$rows     = [];

		foreach ( \array_keys( self::SWITCHES + $versions ) as $name ) {
			$switch = self::SWITCHES[ $name ] ?? null;
			$rows[] = [
				'name'     => $name,
				'detected' => isset( $versions[ $name ] ),
				'version'  => $versions[ $name ] ?? '',
				'read'     => null === $switch ? null : $on( $switch[0] ),
				'write'    => null === $switch ? null : $on( $switch[1] ),
			];
		}

		return [
			'integrations' => $rows,
			'quotas'       => McpRateLimiter::limits(),
		];
	}

	/** @return int Lignes d'une table MCP ; table et condition sont des constantes de cette classe. */
	private function count( string $table, string $where ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- constants only.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}{$table}` WHERE {$where}" );
	}

	/** @return array<int, array<string, mixed>> Dernières lignes d'une table MCP, colonnes choisies. */
	private function latest( string $table, string $columns, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- constants only.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM `{$wpdb->prefix}{$table}` ORDER BY id DESC LIMIT %d", $limit ), \ARRAY_A );
	}

	/**
	 * @param array<int, array<string, mixed>> $rows Lignes portant un `token_id`.
	 * @return array<int, string> Nom par identifiant de jeton.
	 */
	private function token_names( array $rows ): array {
		global $wpdb;

		$ids = \array_values( \array_unique( \array_map( 'intval', \array_column( $rows, 'token_id' ) ) ) );
		if ( [] === $ids ) {
			return [];
		}
		$marks = \implode( ',', \array_fill( 0, \count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- %d marks only.
		$found = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, token_name FROM `{$wpdb->prefix}g2rd_mcp_tokens` WHERE id IN ({$marks})", ...$ids ), \ARRAY_A );

		return \array_column( $found, 'token_name', 'id' );
	}
}
