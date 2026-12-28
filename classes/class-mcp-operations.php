<?php
/**
 * MCP — opérations en attente ou résolues : sceau, idempotence, suivi et simulation.
 *
 * Une opération est la ligne de la file de confirmation. Son sceau la lie au jeton,
 * à l'utilisateur, au site, à l'outil, aux arguments, au risque, à la politique et à
 * l'échéance : une ligne modifiée après la demande ne s'exécute pas.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Lifecycle helpers for queued write operations.
 */
class McpOperations {

	/** À augmenter quand les règles de confirmation changent : les demandes en attente sont alors refusées. */
	public const POLICY_VERSION = 1;

	private const TABLE_SUFFIX = 'g2rd_mcp_confirmation_queue';

	/** @param McpEncryption $crypto Clés du sceau et des empreintes. */
	public function __construct( private McpEncryption $crypto ) {}

	/**
	 * Durée de validité d'une demande : une heure, jusqu'à 24 par le filtre
	 * `g2rd_mcp_confirmation_ttl`, toujours une heure pour le risque 3 et plus.
	 *
	 * @param int $risk Niveau de risque.
	 * @return int Secondes.
	 */
	public static function ttl_seconds( int $risk ): int {
		$hour = 3600;

		return $risk >= 3 ? $hour : \min( 24 * $hour, \max( $hour, \absint( \apply_filters( 'g2rd_mcp_confirmation_ttl', $hour ) ) ) );
	}

	/**
	 * @param string $tool Nom de l'outil.
	 * @param string $json Arguments encodés.
	 * @return string Empreinte à clé des arguments.
	 */
	public function fingerprint( string $tool, string $json ): string {
		return \hash_hmac( 'sha256', $tool . "\n" . $json, $this->crypto->derive_key( 'operation' ) );
	}

	/**
	 * @param array<string, mixed> $row  Ligne de la file.
	 * @param string               $json Arguments encodés.
	 * @return string
	 */
	public function seal( array $row, string $json ): string {
		$bound = [
			(string) ( $row['operation_id'] ?? '' ),
			(int) ( $row['user_id'] ?? 0 ),
			(int) ( $row['token_id'] ?? 0 ),
			McpTokenManager::site_id(),
			(string) ( $row['ability_name'] ?? '' ),
			(int) ( $row['risk'] ?? 0 ),
			self::POLICY_VERSION,
			(string) ( $row['expires_at'] ?? '' ),
		];

		return $this->fingerprint( (string) \wp_json_encode( $bound ), $json );
	}

	/**
	 * Demande déjà connue : même clé d'idempotence (quel que soit son état), ou même
	 * opération encore en attente.
	 *
	 * @param int    $token_id Jeton.
	 * @param string $args     Empreinte des arguments.
	 * @param string $key      Empreinte de la clé d'idempotence, vide sans clé.
	 * @return array<string, mixed>|null
	 */
	public function find_duplicate( int $token_id, string $args, string $key ): ?array {
		if ( '' !== $key ) {
			return $this->row( 'token_id = %d AND idempotency_hash = %s', [ $token_id, $key ] );
		}

		return $this->row(
			'token_id = %d AND args_hash = %s AND status = %s AND expires_at >= %s',
			[ $token_id, $args, 'pending', \gmdate( 'Y-m-d H:i:s' ) ]
		);
	}

	/**
	 * @param string $operation_id Identifiant public.
	 * @param int    $token_id     Jeton demandeur : un jeton ne voit que ses opérations.
	 * @return array<string, mixed>|null
	 */
	public function get( string $operation_id, int $token_id ): ?array {
		$row = '' === $operation_id ? null : $this->row( 'operation_id = %s AND token_id = %d', [ $operation_id, $token_id ] );

		return null === $row ? null : self::present( $row );
	}

	/**
	 * @param int $token_id Jeton demandeur.
	 * @return array<int, array<string, mixed>> Les 20 dernières opérations.
	 */
	public function recent( int $token_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from server constant.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE token_id = %d ORDER BY id DESC LIMIT 20", $token_id ), \ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return \array_map( [ self::class, 'present' ], (array) $rows );
	}

	/**
	 * @param string $operation_id Identifiant public.
	 * @param int    $token_id     Jeton demandeur.
	 * @return bool True si une opération en attente a été annulée.
	 */
	public function cancel( string $operation_id, int $token_id ): bool {
		global $wpdb;

		if ( '' === $operation_id ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->update(
			$wpdb->prefix . self::TABLE_SUFFIX,
			[
				'status'      => 'cancelled',
				'resolved_at' => \gmdate( 'Y-m-d H:i:s' ),
			],
			[
				'operation_id' => $operation_id,
				'token_id'     => $token_id,
				'status'       => 'pending',
			],
			[ '%s', '%s' ],
			[ '%s', '%d', '%s' ]
		);
	}

	/**
	 * @param array<string, mixed> $row Ligne de la file.
	 * @return array<string, mixed> Résultat structuré, sans secret de confirmation ni arguments.
	 */
	public static function present( array $row ): array {
		$status  = (string) ( $row['status'] ?? '' );
		$success = isset( $row['success'] ) ? (bool) $row['success'] : null;

		if ( 'pending' === $status && \strtotime( (string) $row['expires_at'] . ' UTC' ) < \time() ) {
			$status = 'expired';
		} elseif ( 'confirmed' === $status ) {
			$status = null === $success ? 'running' : ( $success ? 'completed' : 'failed' );
		}

		return [
			'operation_id'       => (string) ( $row['operation_id'] ?? '' ),
			'status'             => $status,
			'success'            => $success,
			'message'            => (string) ( $row['message'] ?? '' ),
			'data'               => [
				'tool'        => (string) ( $row['ability_name'] ?? '' ),
				'risk'        => (int) ( $row['risk'] ?? 0 ),
				'created_at'  => (string) ( $row['created_at'] ?? '' ),
				'expires_at'  => (string) ( $row['expires_at'] ?? '' ),
				'resolved_at' => $row['resolved_at'] ?? null,
			],
			'duration_ms'        => isset( $row['duration_ms'] ) ? (int) $row['duration_ms'] : null,
			'rollback_available' => false,
		];
	}

	/**
	 * Ce qu'une écriture changerait, sans rien écrire ni envoyer. Les valeurs actuelles
	 * ne sont données que pour les contenus que le propriétaire du jeton peut modifier,
	 * et pour les réglages autorisés par le schéma ; jamais pour les métadonnées.
	 *
	 * @param array<string, mixed> $args    Arguments validés.
	 * @param int                  $user_id Propriétaire du jeton.
	 * @return array<string, mixed>
	 */
	public static function preview( array $args, int $user_id ): array {
		$id     = \absint( $args['post_id'] ?? $args['media_id'] ?? $args['attachment_id'] ?? 0 );
		$post   = $id > 0 ? \get_post( $id ) : null;
		$fields = [
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'status'  => 'post_status',
			'slug'    => 'post_name',
		];
		if ( $post && ! \user_can( $user_id, 'edit_post', $id ) ) {
			$post = null;
		}

		$changes = [];
		foreach ( $args as $field => $proposed ) {
			$current = null;
			if ( $post && isset( $fields[ $field ] ) ) {
				$current = (string) $post->{$fields[ $field ]};
			} elseif ( 'option_value' === $field && \is_string( $args['option_key'] ?? null ) ) {
				$current = \get_option( $args['option_key'], '' );
			}
			$changes[] = [
				'field'    => $field,
				'current'  => $current,
				'proposed' => $proposed,
			];
		}

		return [
			'target_found' => $id > 0 ? null !== $post : null,
			'changes'      => $changes,
			'change_count' => \count( $changes ),
		];
	}

	/**
	 * @param string            $where  Condition préparée, écrite dans cette classe.
	 * @param array<int, mixed> $values Valeurs.
	 * @return array<string, mixed>|null
	 */
	private function row( string $where, array $values ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table and condition are literals of this class.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT 1", ...$values ), \ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		return \is_array( $row ) ? $row : null;
	}
}
