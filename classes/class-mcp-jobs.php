<?php
/**
 * MCP — tâches longues : des écritures confirmées une fois, exécutées en arrière-plan par tranches.
 *
 * La tâche ne copie aucun argument : elle pointe la demande confirmée de la file, dont le sceau,
 * le jeton, les permissions et le verrou d'urgence sont revérifiés avant chaque opération.
 * Une écriture n'est jamais rejouée : interrompue en cours d'exécution, elle est déclarée « unknown ».
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Persistent background jobs over confirmed queue operations.
 */
class McpJobs {

	public const HOOK = 'g2rd_mcp_job';

	/** Nombre maximal d'opérations : la confirmation les liste toutes. */
	public const MAX_OPERATIONS = 50;

	/** Reprises autorisées, demandées ou après interruption. */
	private const MAX_ATTEMPTS = 3;

	/** Au-delà, la tâche ne s'exécute plus. */
	private const LIFETIME = 86400;

	/** Durée d'une tranche, en secondes. */
	private const SLICE = 20;

	/** Tâches non terminées par jeton. */
	private const MAX_OPEN = 3;

	/** Conservation des tâches terminées, en secondes. */
	private const RETENTION = 2592000;

	private const TABLE_SUFFIX = 'g2rd_mcp_jobs';

	/** @var McpEncryption */
	private McpEncryption $crypto;

	/** @var McpAuditLog */
	private McpAuditLog $audit;

	/** @var McpConfirmationQueue */
	private McpConfirmationQueue $queue;

	/** @var McpRateLimiter */
	private McpRateLimiter $limiter;

	/**
	 * @param McpEncryption|null        $crypto  Chiffrement.
	 * @param McpAuditLog|null          $audit   Journal.
	 * @param McpConfirmationQueue|null $queue   File, qui revérifie et exécute.
	 * @param McpRateLimiter|null       $limiter Quota d'écritures.
	 */
	public function __construct( ?McpEncryption $crypto = null, ?McpAuditLog $audit = null, ?McpConfirmationQueue $queue = null, ?McpRateLimiter $limiter = null ) {
		$this->crypto  = $crypto ?? new McpEncryption();
		$this->audit   = $audit ?? new McpAuditLog( $this->crypto );
		$this->queue   = $queue ?? new McpConfirmationQueue( $this->crypto, $this->audit );
		$this->limiter = $limiter ?? new McpRateLimiter( $this->crypto );
	}

	/** @return void */
	public static function register_hooks(): void {
		// Construit à l'exécution seulement : aucune page ordinaire ne paie ce coût.
		\add_action( self::HOOK, static fn( $id ) => ( new self() )->run( (int) $id ) );
	}

	/**
	 * Crée la tâche d'une demande confirmée.
	 *
	 * @param array<string, mixed> $entry Ligne de la file.
	 * @param int                  $total Nombre d'opérations.
	 * @return bool False si la limite de tâches ouvertes est atteinte ou l'insertion impossible.
	 */
	public function create( array $entry, int $total ): bool {
		global $wpdb;

		if ( $total < 1 || $total > self::MAX_OPERATIONS ) {
			return false;
		}

		$open = \array_filter(
			$this->rows( (int) $entry['user_id'], (int) $entry['token_id'] ),
			static fn( array $row ): bool => \in_array( $row['status'], [ 'queued', 'running' ], true )
		);
		if ( \count( $open ) >= self::MAX_OPEN ) {
			return false;
		}

		$now = \gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$wpdb->prefix . self::TABLE_SUFFIX,
			[
				'job_id'     => (string) $entry['operation_id'],
				'queue_id'   => (int) $entry['id'],
				'user_id'    => (int) $entry['user_id'],
				'token_id'   => (int) $entry['token_id'],
				'ip_address' => (string) $entry['ip_address'],
				'status'     => 'queued',
				'total'      => $total,
				'results'    => '[]',
				'created_at' => $now,
				'updated_at' => $now,
			]
		);
		if ( ! $inserted ) {
			return false;
		}

		$this->schedule( (int) $wpdb->insert_id );

		return true;
	}

	/**
	 * Exécute une tranche.
	 *
	 * @param int $id Identifiant de ligne.
	 * @return void
	 */
	public function run( int $id ): void {
		$row = $this->row( $id );
		if ( null === $row || 'queued' !== $row['status'] ) {
			return;
		}

		// Une seule tâche à la fois sur le site.
		if ( ! $this->lock() ) {
			$this->schedule( $id, 60 );
			return;
		}

		try {
			if ( $this->transition( $id, 'queued', [ 'status' => 'running' ] ) ) {
				$this->slice( $id );
			}
		} finally {
			$this->unlock();
		}
	}

	/** Exécute les opérations restantes jusqu'à la fin, l'arrêt ou la limite de la tranche. */
	private function slice( int $id ): void {
		// L'exécution sous WP-Cron n'a pas les fonctions d'administration (médias, extensions).
		if ( \defined( 'ABSPATH' ) && \file_exists( ABSPATH . 'wp-admin/includes/admin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/admin.php';
		}

		$start = \time();

		while ( true ) {
			$row = $this->row( $id );
			// Annulée entre deux opérations.
			if ( null === $row || 'running' !== $row['status'] ) {
				return;
			}

			$done = (int) $row['done'];
			if ( $done >= (int) $row['total'] ) {
				$this->transition( $id, 'running', [ 'status' => 'completed' ] );
				return;
			}

			$entry   = $this->queue->job_entry( (int) $row['queue_id'] );
			$refusal = self::is_expired( $row ) ? 'expired' : ( null === $entry ? 'source_missing' : $this->queue->refusal_of( $entry ) );
			if ( null !== $refusal ) {
				$this->stop( $row, $refusal );
				return;
			}

			if ( \time() - $start >= self::SLICE ) {
				$this->requeue( $id, 0 );
				return;
			}
			// Le quota d'écritures du jeton vaut aussi en arrière-plan.
			if ( ! $this->limiter->allow( 'write', (string) $row['token_id'] ) ) {
				$this->requeue( $id, 60 );
				return;
			}

			$operation = $this->queue->job_operations( $entry )[ $done ] ?? null;
			$tool      = \is_array( $operation ) ? (string) ( $operation['tool'] ?? '' ) : '';
			$arguments = \is_array( $operation ) && \is_array( $operation['arguments'] ?? null ) ? $operation['arguments'] : [];

			// Écrit avant l'exécution : si PHP meurt ici, l'opération ne sera pas rejouée.
			if ( ! $this->transition( $id, 'running', [ 'in_flight' => $done ] ) ) {
				return;
			}

			$result = $this->queue->run_job_step( $entry, $tool, $arguments );
			if ( null === $result ) {
				$this->update( $id, [ 'in_flight' => null ] );
				$this->requeue( $id, 60 );
				return;
			}

			$this->record( $row, $done, $tool, $result['ok'], $result['error'] );
			$this->audit->log(
				[
					'user_id'      => (int) $row['user_id'],
					'token_id'     => (int) $row['token_id'],
					'ip_address'   => (string) $row['ip_address'],
					'ability_name' => $tool,
					'decision'     => $result['ok'] ? 'allowed' : 'denied',
					'input'        => [
						'job_id' => (string) $row['job_id'],
						'index'  => $done,
					],
				]
			);
		}
	}

	/**
	 * @param string $job_id   Identifiant public.
	 * @param int    $user_id  Propriétaire du jeton.
	 * @param int    $token_id Jeton : un jeton ne voit que ses tâches.
	 * @return array<string, mixed>|null
	 */
	public function get( string $job_id, int $user_id, int $token_id ): ?array {
		$row = $this->owned( $job_id, $user_id, $token_id );

		return null === $row ? null : self::present( $row );
	}

	/** @return array<int, array<string, mixed>> Les 20 dernières tâches du jeton. */
	public function recent( int $user_id, int $token_id ): array {
		return \array_map(
			static fn( array $row ): array => \array_diff_key( self::present( $row ), [ 'results' => true ] ),
			$this->rows( $user_id, $token_id )
		);
	}

	/** @return bool True si la tâche est annulée. Une opération déjà commencée se termine. */
	public function cancel( string $job_id, int $user_id, int $token_id ): bool {
		$row = $this->owned( $job_id, $user_id, $token_id );

		return null !== $row
			&& \in_array( $row['status'], [ 'queued', 'running', 'stopped' ], true )
			&& $this->transition( (int) $row['id'], (string) $row['status'], [ 'status' => 'cancelled' ] );
	}

	/** @return bool True si la tâche arrêtée repart là où elle en était. */
	public function resume( string $job_id, int $user_id, int $token_id ): bool {
		$row = $this->owned( $job_id, $user_id, $token_id );

		// Un arrêt de sécurité (verrou, révocation, permission, sceau) est définitif : redemander.
		if ( null === $row || 'stopped' !== $row['status'] || 'interrupted' !== $row['error'] || (int) $row['attempts'] >= self::MAX_ATTEMPTS || self::is_expired( $row ) ) {
			return false;
		}
		if ( ! $this->transition(
			(int) $row['id'],
			'stopped',
			[
				'status'   => 'queued',
				'error'    => '',
				'attempts' => (int) $row['attempts'] + 1,
			]
		) ) {
			return false;
		}
		$this->schedule( (int) $row['id'] );

		return true;
	}

	/**
	 * Reprend les tâches orphelines et purge les anciennes. Appelé par la maintenance horaire.
	 *
	 * @return void
	 */
	public function recover(): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;

		// Le verrou MySQL tombe avec la connexion : l'obtenir prouve qu'aucune tâche ne tourne.
		if ( ! $this->lock() ) {
			return;
		}

		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from server constant.
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE updated_at < %s AND status <> %s", \gmdate( 'Y-m-d H:i:s', \time() - self::RETENTION ), 'running' ) );
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE status IN (%s, %s)", 'running', 'queued' ), \ARRAY_A );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				if ( 'queued' === $row['status'] ) {
					// Sans effet si l'événement existe encore.
					$this->schedule( $id );
				} elseif ( null !== $row['in_flight'] ) {
					$this->record( $row, (int) $row['in_flight'], '', false, 'unknown: interrupted during execution, check the site before retrying' );
					$this->stop( $row, 'interrupted' );
				} elseif ( (int) $row['attempts'] >= self::MAX_ATTEMPTS ) {
					$this->stop( $row, 'too_many_attempts' );
				} else {
					$this->update( $id, [ 'attempts' => (int) $row['attempts'] + 1 ] );
					$this->requeue( $id, 0 );
				}
			}
		} finally {
			$this->unlock();
		}
	}

	/** @param array<string, mixed> $row Ligne. */
	private static function is_expired( array $row ): bool {
		return \strtotime( (string) $row['created_at'] . ' UTC' ) + self::LIFETIME < \time();
	}

	/**
	 * @param array<string, mixed> $row Ligne.
	 * @return array<string, mixed>
	 */
	private static function present( array $row ): array {
		return [
			'job_id'     => (string) $row['job_id'],
			'status'     => (string) $row['status'],
			'total'      => (int) $row['total'],
			'done'       => (int) $row['done'],
			'succeeded'  => (int) $row['succeeded'],
			'failed'     => (int) $row['failed'],
			'reason'     => (string) ( $row['error'] ?? '' ),
			'attempts'   => (int) $row['attempts'],
			'created_at' => (string) $row['created_at'],
			'updated_at' => (string) $row['updated_at'],
			'results'    => (array) \json_decode( (string) $row['results'], true ),
		];
	}

	/**
	 * Avance le curseur après une opération.
	 *
	 * @param array<string, mixed> $row Ligne lue avant l'opération.
	 */
	private function record( array $row, int $index, string $tool, bool $ok, string $error ): void {
		$results   = (array) \json_decode( (string) $row['results'], true );
		$results[] = [
			'index'   => $index,
			'tool'    => $tool,
			'success' => $ok,
			'message' => $error,
		];

		// Le statut n'est pas touché : une annulation reçue pendant l'opération reste acquise.
		$this->update(
			(int) $row['id'],
			[
				'done'      => $index + 1,
				'in_flight' => null,
				'succeeded' => (int) $row['succeeded'] + (int) $ok,
				'failed'    => (int) $row['failed'] + (int) ! $ok,
				'results'   => (string) \wp_json_encode( $results ),
			]
		);
	}

	/** @param array<string, mixed> $row Ligne. */
	private function stop( array $row, string $reason ): void {
		if ( $this->transition(
			(int) $row['id'],
			'running',
			[
				'status' => 'stopped',
				'error'  => $reason,
			]
		) ) {
			$this->audit->log(
				[
					'user_id'       => (int) $row['user_id'],
					'token_id'      => (int) $row['token_id'],
					'ip_address'    => (string) $row['ip_address'],
					'ability_name'  => 'g2rd_start-job',
					'decision'      => 'rolled_back',
					'denial_reason' => $reason,
					'input'         => [ 'job_id' => (string) $row['job_id'] ],
				]
			);
		}
	}

	/** Remet en attente une tâche en cours et la reprogramme. */
	private function requeue( int $id, int $delay ): void {
		if ( $this->transition( $id, 'running', [ 'status' => 'queued' ] ) ) {
			$this->schedule( $id, $delay );
		}
	}

	/** Programme la prochaine tranche, par Action Scheduler s'il est présent. */
	private function schedule( int $id, int $delay = 0 ): void {
		if ( \function_exists( 'as_schedule_single_action' ) ) {
			\as_schedule_single_action( \time() + $delay, self::HOOK, [ $id ], 'g2rd' );
			return;
		}
		\wp_schedule_single_event( \time() + $delay, self::HOOK, [ $id ] );
	}

	/** Change une tâche si elle a encore le statut attendu. */
	private function transition( int $id, string $from, array $data ): bool {
		global $wpdb;

		// Le curseur change à chaque écriture : une valeur identique ne doit pas rendre 0 ligne.
		$data += [ 'updated_at' => \gmdate( 'Y-m-d H:i:s' ) ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$changed = $wpdb->update(
			$wpdb->prefix . self::TABLE_SUFFIX,
			$data,
			[
				'id'     => $id,
				'status' => $from,
			]
		);

		return false !== $changed && ( $changed > 0 || ( $this->row( $id )['status'] ?? '' ) === ( $data['status'] ?? $from ) );
	}

	/** Écrit des colonnes d'une tâche, sans toucher au statut. */
	private function update( int $id, array $data ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->prefix . self::TABLE_SUFFIX, $data + [ 'updated_at' => \gmdate( 'Y-m-d H:i:s' ) ], [ 'id' => $id ] );
	}

	/** @return array<string, mixed>|null */
	private function row( int $id ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from server constant.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ), \ARRAY_A );

		return $rows[0] ?? null;
	}

	/** @return array<string, mixed>|null */
	private function owned( string $job_id, int $user_id, int $token_id ): ?array {
		foreach ( $this->rows( $user_id, $token_id, $job_id ) as $row ) {
			return $row;
		}

		return null;
	}

	/** @return array<int, array<string, mixed>> */
	private function rows( int $user_id, int $token_id, string $job_id = '' ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;
		$where = '' === $job_id ? '' : $wpdb->prepare( ' AND job_id = %s', $job_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table from server constant, condition prepared above.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE user_id = %d AND token_id = %d", $user_id, $token_id ) . $where . ' ORDER BY id DESC LIMIT 20', \ARRAY_A );
	}

	/** @return bool True si le verrou des tâches est obtenu, sans attendre. */
	private function lock(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $wpdb->prefix . self::HOOK, 0 ) );
	}

	/** Libère le verrou des tâches. */
	private function unlock(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wpdb->prefix . self::HOOK ) );
	}
}
