<?php
/**
 * MCP Audit Log
 *
 * INSERT-only audit table with cryptographic chain integrity: every row's
 * chain_hash covers its data plus the previous row's chain_hash. A signed head
 * detects tail deletion; a signed checkpoint covers purged rows. This is
 * detection only: code running with the site keys can rewrite everything.
 *
 * RGPD: input payloads are never stored in clear — only their SHA-256 hash.
 * Retention: 30 days by default, 1 year for destructive 'allowed' decisions.
 *
 * @package    G2RD
 * @since      1.12.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * INSERT-only audit log with chain-hash tamper detection.
 *
 * No update() or delete() methods are exposed: only purge() removes expired data.
 */
class McpAuditLog {

	/** @var int Default retention in days for standard entries. */
	private const RETENTION_DEFAULT_DAYS = 30;

	/** @var int Extended retention for destructive allowed decisions. */
	private const RETENTION_DESTRUCTIVE_DAYS = 365;

	/** Signed {id, hash} of the latest row: deleting the tail becomes visible. */
	private const HEAD_OPTION = 'g2rd_mcp_audit_head';

	/** Signed {id, hash} of the last row removed by the purge. */
	private const CHECKPOINT_OPTION = 'g2rd_mcp_audit_checkpoint';

	/** Signed {id, hash}: rows written before locking existed are not verified. */
	private const BASELINE_OPTION = 'g2rd_mcp_audit_baseline';

	/** Hashed columns, in the order rows have always been hashed. */
	private const COLUMNS = [ 'created_at', 'user_id', 'token_id', 'ip_address', 'user_agent', 'ability_name', 'input_hash', 'decision', 'denial_reason', 'execution_ms', 'screen_context' ];

	private const BATCH = 500;

	/** @var McpEncryption Crypto helper for chain key derivation. */
	private McpEncryption $crypto;

	/**
	 * @param McpEncryption $crypto Encryption instance for chain key derivation.
	 */
	public function __construct( McpEncryption $crypto ) {
		$this->crypto = $crypto;
	}

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Inserts an immutable audit entry and computes its chain hash.
	 *
	 * Required keys in $entry:
	 *   user_id      (int)    WordPress user ID.
	 *   token_id     (int)    MCP token ID (0 for unauthenticated attempts).
	 *   ip_address   (string) Client IP address.
	 *   ability_name (string) Ability identifier (e.g. 'g2rd/list-posts').
	 *   input        (mixed)  Raw input — hashed before storage, never stored clear.
	 *   decision     (string) 'allowed' | 'denied' | 'pending' | 'rolled_back'.
	 *
	 * Optional keys:
	 *   user_agent    (string) HTTP User-Agent header.
	 *   denial_reason (string) Human-readable reason for denial.
	 *   execution_ms  (int)    Execution time in milliseconds.
	 *   screen_context (string) Admin URL from X-G2RD-Screen header.
	 *
	 * @param array<string, mixed> $entry Audit entry data.
	 * @return int Inserted row ID, or 0 on failure.
	 */
	public function log( array $entry ): int {
		global $wpdb;

		$input_hash = \hash( 'sha256', (string) \wp_json_encode( $entry['input'] ?? '' ) );

		// Tailles coupées ici : ce que la base tronquerait ne se relirait pas à l'identique.
		$text = static fn( string $value, int $max ): string => \mb_substr( \sanitize_text_field( $value ), 0, $max );

		$row = [
			'created_at'     => \current_time( 'mysql', true ),
			'user_id'        => \absint( $entry['user_id'] ?? 0 ),
			'token_id'       => \absint( $entry['token_id'] ?? 0 ),
			'ip_address'     => $text( (string) ( $entry['ip_address'] ?? '' ), 45 ),
			'user_agent'     => $text( (string) ( $entry['user_agent'] ?? '' ), 255 ),
			'ability_name'   => \substr( \sanitize_key( (string) ( $entry['ability_name'] ?? '' ) ), 0, 100 ),
			'input_hash'     => $input_hash,
			'decision'       => $this->sanitize_decision( (string) ( $entry['decision'] ?? 'denied' ) ),
			'denial_reason'  => isset( $entry['denial_reason'] ) ? $text( (string) $entry['denial_reason'], 255 ) : null,
			'execution_ms'   => isset( $entry['execution_ms'] ) ? \min( 65535, \absint( $entry['execution_ms'] ) ) : null,
			'screen_context' => isset( $entry['screen_context'] ) ? $text( (string) $entry['screen_context'], 500 ) : null,
		];

		return $this->locked(
			function () use ( $row ): int {
				global $wpdb;

				$row['chain_hash'] = $this->compute_chain_hash( $row, $this->previous_hash() );
				$format            = [ '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' ];

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Audit log: direct insert required for immutability guarantee.
				if ( false === $wpdb->insert( $this->table(), $row, $format ) ) {
					return 0;
				}

				$id = (int) $wpdb->insert_id;
				$this->write_mark( self::HEAD_OPTION, $id, $row['chain_hash'] );

				return $id;
			}
		);
	}

	/**
	 * Queries the audit log with optional filters and pagination.
	 *
	 * @param array<string, mixed> $filters  Optional filters: user_id, token_id, decision, ability_name, date_from, date_to.
	 * @param int                  $page     1-based page number.
	 * @param int                  $per_page Rows per page (max 200).
	 * @return array{items: array<int, array<string, mixed>>, total: int} Paginated results.
	 */
	public function query( array $filters = [], int $page = 1, int $per_page = 50 ): array {
		global $wpdb;

		$table      = $wpdb->prefix . 'g2rd_mcp_audit_log';
		$per_page   = \min( \absint( $per_page ), 200 );
		$page       = \max( 1, \absint( $page ) );
		$offset     = ( $page - 1 ) * $per_page;
		$conditions = [ '1=1' ];
		$values     = [];

		if ( ! empty( $filters['user_id'] ) ) {
			$conditions[] = 'user_id = %d';
			$values[]     = \absint( $filters['user_id'] );
		}
		if ( ! empty( $filters['token_id'] ) ) {
			$conditions[] = 'token_id = %d';
			$values[]     = \absint( $filters['token_id'] );
		}
		if ( ! empty( $filters['decision'] ) ) {
			$conditions[] = 'decision = %s';
			$values[]     = $this->sanitize_decision( (string) $filters['decision'] );
		}
		if ( ! empty( $filters['ability_name'] ) ) {
			$conditions[] = 'ability_name = %s';
			$values[]     = \sanitize_key( (string) $filters['ability_name'] );
		}
		if ( ! empty( $filters['date_from'] ) ) {
			$conditions[] = 'created_at >= %s';
			$values[]     = \sanitize_text_field( (string) $filters['date_from'] );
		}
		if ( ! empty( $filters['date_to'] ) ) {
			$conditions[] = 'created_at <= %s';
			$values[]     = \sanitize_text_field( (string) $filters['date_to'] );
		}

		$where = \implode( ' AND ', $conditions );

		if ( ! empty( $values ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Audit log: no caching (live integrity data required); $where built from sanitized scalar values only; spread count matches placeholders dynamically.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE {$where}", ...$values ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Same: live audit data, dynamic but safe placeholders.
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", ...\array_merge( $values, [ $per_page, $offset ] ) ), \ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Audit log: no caching; no user input in this branch.
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same.
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ), \ARRAY_A );
		}

		return [
			'items' => $items ?: [],
			'total' => $total,
		];
	}

	/**
	 * Fixe le point de départ de la vérification à la dernière ligne existante.
	 * Appelée une fois par la migration 005.
	 *
	 * @return void
	 */
	public function set_baseline(): void {
		$last = $this->rows( 'SELECT id, chain_hash FROM `' . $this->table() . '` ORDER BY id DESC LIMIT 1' );
		if ( $last ) {
			// Une signature de purge illisible (clés du site changées) ne doit pas bloquer la reprise.
			if ( false === $this->read_mark( self::CHECKPOINT_OPTION ) ) {
				\delete_option( self::CHECKPOINT_OPTION );
			}
			$this->write_mark( self::BASELINE_OPTION, (int) $last[0]['id'], (string) $last[0]['chain_hash'] );
			$this->write_mark( self::HEAD_OPTION, (int) $last[0]['id'], (string) $last[0]['chain_hash'] );
		}
	}

	/**
	 * Vérifie la chaîne depuis le dernier point signé jusqu'à la tête signée.
	 *
	 * @return array{valid: bool, checked: int, broken_at: int|null} Integrity report.
	 */
	public function verify_integrity(): array {
		$anchor = $this->anchor();
		$head   = $this->read_mark( self::HEAD_OPTION );
		if ( false === $anchor || false === $head ) {
			return [ 'valid' => false, 'checked' => 0, 'broken_at' => null ];
		}

		$table = $this->table();
		if ( null === $head ) {
			$any = $this->rows( "SELECT id FROM `{$table}` WHERE id > " . (int) $anchor['id'] . ' LIMIT 1' );

			return [ 'valid' => ! $any, 'checked' => 0, 'broken_at' => $any ? (int) $any[0]['id'] : null ];
		}

		$prev    = $anchor['hash'];
		$last    = $anchor['id'];
		$checked = 0;

		do {
			$rows = $this->rows( "SELECT * FROM `{$table}` WHERE id > " . (int) $last . ' AND id <= ' . (int) $head['id'] . ' ORDER BY id ASC LIMIT ' . self::BATCH );

			foreach ( $rows as $row ) {
				$intact = ! empty( $row['purged_mac'] )
					? \hash_equals( $this->tombstone_mac( $row, $prev ), (string) $row['purged_mac'] )
					: \hash_equals( $this->compute_chain_hash( $this->hashed_values( $row ), $prev ), (string) $row['chain_hash'] );

				if ( ! $intact ) {
					return [ 'valid' => false, 'checked' => $checked, 'broken_at' => (int) $row['id'] ];
				}

				$prev = (string) $row['chain_hash'];
				$last = (int) $row['id'];
				++$checked;
			}
			$more = self::BATCH === \count( $rows );
		} while ( $more );

		// La tête signée doit être la dernière ligne lue : sinon la fin a été coupée.
		if ( $head['id'] > $anchor['id'] && ( $last !== $head['id'] || ! \hash_equals( $head['hash'], $prev ) ) ) {
			return [ 'valid' => false, 'checked' => $checked, 'broken_at' => (int) $head['id'] ];
		}

		return [ 'valid' => true, 'checked' => $checked, 'broken_at' => null ];
	}

	/**
	 * Applique la conservation : 30 jours, un an pour les écritures autorisées.
	 *
	 * Les données d'une ligne expirée sont vidées en gardant son chaînon ; les lignes
	 * vidées en tête de journal sont ensuite supprimées sous un point signé.
	 *
	 * @param bool $verified True si l'appelant vient de vérifier la chaîne.
	 * @return int Nombre de lignes dont les données ont été effacées.
	 */
	public function purge( bool $verified = false ): int {
		global $wpdb;

		// Purger une chaîne rompue blanchirait la falsification : on attend l'administrateur.
		if ( ! $verified && ! $this->verify_integrity()['valid'] ) {
			return 0;
		}

		$table  = $this->table();
		$short  = \gmdate( 'Y-m-d H:i:s', \time() - self::RETENTION_DEFAULT_DAYS * 86400 );
		$long   = \gmdate( 'Y-m-d H:i:s', \time() - self::RETENTION_DESTRUCTIVE_DAYS * 86400 );
		$after  = 0;
		$purged = 0;

		// Vider une ligne ne change pas son chain_hash : les écritures concurrentes n'ont pas à attendre.
		// Un commit par lot, et un temps borné : la tâche planifiée reprendra au passage suivant.
		$deadline = \microtime( true ) + 20;
		for ( $batch = 0; $batch < 40; $batch++ ) {
			if ( \microtime( true ) >= $deadline ) {
				break;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from $wpdb->prefix.
			$rows = $this->rows( $wpdb->prepare( "SELECT id, created_at, ability_name, decision, chain_hash FROM `{$table}` WHERE id > %d AND purged_mac IS NULL AND created_at < %s ORDER BY id ASC LIMIT %d", $after, $short, self::BATCH ) );
			if ( ! $rows ) {
				break;
			}

			// Chaînons de l'intervalle en une requête, pour lier chaque ligne à la précédente.
			$first  = (int) $rows[0]['id'];
			$prev   = $this->hash_before( $first );
			$before = [];
			foreach ( $this->rows( "SELECT id, chain_hash FROM `{$table}` WHERE id >= {$first} AND id <= " . (int) \end( $rows )['id'] . ' ORDER BY id ASC' ) as $link ) {
				$before[ (int) $link['id'] ] = $prev;
				$prev                        = (string) $link['chain_hash'];
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch transaction.
			$wpdb->query( 'START TRANSACTION' );
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				if ( 'allowed' === $row['decision'] && McpAuthorization::is_write( (string) $row['ability_name'] ) && (string) $row['created_at'] >= $long ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Retention: personal data removal.
				$wpdb->update(
					$table,
					[
						'user_id'        => 0,
						'token_id'       => 0,
						'ip_address'     => '',
						'user_agent'     => '',
						'ability_name'   => '',
						'input_hash'     => '',
						'denial_reason'  => null,
						'execution_ms'   => null,
						'screen_context' => null,
						'purged_mac'     => $this->tombstone_mac( $row, $before[ $after ] ?? '' ),
					],
					[ 'id' => $after ]
				);
				++$purged;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch transaction.
			$wpdb->query( 'COMMIT' );
		}

		// Préfixe entièrement vidé : on le supprime sous verrou, en gardant toujours la dernière ligne.
		$this->locked(
			function () use ( $table ): int {
				global $wpdb;

				$keep = $this->rows( "SELECT id FROM `{$table}` WHERE purged_mac IS NULL ORDER BY id ASC LIMIT 1" )
					?: $this->rows( "SELECT id FROM `{$table}` ORDER BY id DESC LIMIT 1" );
				$cut  = $keep ? $this->rows( "SELECT id, chain_hash FROM `{$table}` WHERE id < " . (int) $keep[0]['id'] . ' ORDER BY id DESC LIMIT 1' ) : [];

				if ( $cut ) {
					$this->write_mark( self::CHECKPOINT_OPTION, (int) $cut[0]['id'], (string) $cut[0]['chain_hash'] );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from $wpdb->prefix, id cast to int.
					$wpdb->query( "DELETE FROM `{$table}` WHERE id <= " . (int) $cut[0]['id'] );
				}

				return 1;
			}
		);

		return $purged;
	}

	/**
	 * Exports audit log entries as CSV or signed JSON.
	 *
	 * JSON format includes an HMAC signature for external verification.
	 *
	 * @param array<string, mixed> $filters Filters passed to query().
	 * @param string               $format  'csv' or 'json'.
	 * @return string Formatted export string.
	 */
	public function export( array $filters = [], string $format = 'csv' ): string {
		$result = $this->query( $filters, 1, 200 );
		$items  = $result['items'];

		if ( 'json' === $format ) {
			$payload   = \wp_json_encode( $items );
			$signature = \hash_hmac( 'sha256', (string) $payload, $this->crypto->derive_key( 'audit_export' ) );
			return (string) \wp_json_encode( [ 'data' => $items, 'signature' => $signature ] );
		}

		// CSV export.
		if ( empty( $items ) ) {
			return '';
		}

		$output  = \implode( ',', \array_keys( $items[0] ) ) . "\n";
		foreach ( $items as $row ) {
			$output .= \implode( ',', \array_map( [ self::class, 'csv_cell' ], $row ) ) . "\n";
		}

		return $output;
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/** Neutralise les formules : un tableur ne doit rien exécuter depuis le journal. */
	private static function csv_cell( mixed $value ): string {
		$value = (string) $value;
		if ( '' !== $value && false !== \strpbrk( $value[0], "=+-@\t\r" ) ) {
			$value = "'" . $value;
		}

		return '"' . \str_replace( '"', '""', $value ) . '"';
	}

	/** @return string Audit table name. */
	private function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'g2rd_mcp_audit_log';
	}

	/** @return array<int, array<string, mixed>> */
	private function rows( string $query ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Live audit data; callers cast or prepare every value.
		return $wpdb->get_results( $query, \ARRAY_A ) ?: [];
	}

	/**
	 * Sérialise les écritures du journal. Sans verrou, deux requêtes simultanées
	 * chaîneraient depuis la même ligne et la vérification crierait à la falsification.
	 *
	 * @param callable(): int $work Travail à exécuter sous verrou.
	 * @return int Résultat du travail, 0 si le verrou reste pris.
	 */
	private function locked( callable $work ): int {
		global $wpdb;

		$name = 'g2rd_audit_' . \substr( \hash( 'sha256', ( \defined( 'DB_NAME' ) ? \DB_NAME : '' ) . $wpdb->prefix ), 0, 32 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named lock.
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 10 ) );

		// '0' = occupé ; null = verrous non gérés par cette base, on écrit sans.
		if ( '0' === (string) $got ) {
			\error_log( 'G2RD MCP : journal d\'audit occupé, entrée non écrite.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return 0;
		}

		try {
			return $work();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/** Ramène une ligne relue aux types qu'elle avait à l'écriture. */
	private function hashed_values( array $row ): array {
		$values = [];
		foreach ( self::COLUMNS as $column ) {
			$value = $row[ $column ] ?? null;
			if ( null !== $value ) {
				$value = match ( $column ) {
					'user_id', 'token_id', 'execution_ms' => (int) $value,
					'created_at'                          => \substr( (string) $value, 0, 19 ),
					default                               => (string) $value,
				};
			}
			$values[ $column ] = $value;
		}

		return $values;
	}

	/** Hash à chaîner : la tête signée, sauf si une écriture interrompue l'a laissée en retard. */
	private function previous_hash(): string {
		$head = $this->read_mark( self::HEAD_OPTION );
		$last = $this->rows( 'SELECT id, chain_hash FROM `' . $this->table() . '` ORDER BY id DESC LIMIT 1' );

		if ( $last && ( ! $head || (int) $last[0]['id'] > $head['id'] ) ) {
			return (string) $last[0]['chain_hash'];
		}
		if ( $head ) {
			return $head['hash'];
		}

		$anchor = $this->anchor();

		return $anchor ? $anchor['hash'] : '';
	}

	/** @return array{id: int, hash: string}|false Point de départ de la vérification, false s'il est falsifié. */
	private function anchor(): array|false {
		$start = [ 'id' => 0, 'hash' => \hash_hmac( 'sha256', 'genesis', $this->crypto->derive_key( 'audit_chain' ) ) ];

		foreach ( [ self::BASELINE_OPTION, self::CHECKPOINT_OPTION ] as $option ) {
			$mark = $this->read_mark( $option );
			if ( false === $mark ) {
				return false;
			}
			if ( $mark && $mark['id'] > $start['id'] ) {
				$start = $mark;
			}
		}

		return $start;
	}

	/** Enregistre un point de chaîne signé. */
	private function write_mark( string $option, int $id, string $hash ): void {
		\update_option(
			$option,
			[
				'id'   => $id,
				'hash' => $hash,
				'mac'  => $this->sign( $option . '|' . $id . '|' . $hash ),
			],
			false
		);
	}

	/** @return array{id: int, hash: string}|false|null null = absent, false = signature invalide. */
	private function read_mark( string $option ): array|false|null {
		// Un autre processus a pu l'écrire depuis la première lecture de la requête.
		\wp_cache_delete( $option, 'options' );
		$mark = \get_option( $option, null );
		if ( null === $mark || false === $mark ) {
			return null;
		}

		$id   = (int) ( $mark['id'] ?? 0 );
		$hash = (string) ( $mark['hash'] ?? '' );

		return \hash_equals( $this->sign( $option . '|' . $id . '|' . $hash ), (string) ( $mark['mac'] ?? '' ) )
			? [ 'id' => $id, 'hash' => $hash ]
			: false;
	}

	/** Signature d'une ligne vidée, liée à la précédente : en supprimer une reste visible. */
	private function tombstone_mac( array $row, string $prev_hash ): string {
		return $this->sign( 'purged|' . (int) $row['id'] . '|' . \substr( (string) $row['created_at'], 0, 19 ) . '|' . $row['chain_hash'] . '|' . $prev_hash );
	}

	/** @return string Hash chaîné précédant une ligne. */
	private function hash_before( int $id ): string {
		$row = $this->rows( 'SELECT chain_hash FROM `' . $this->table() . '` WHERE id < ' . $id . ' ORDER BY id DESC LIMIT 1' );
		if ( $row ) {
			return (string) $row[0]['chain_hash'];
		}

		$anchor = $this->anchor();

		return $anchor ? $anchor['hash'] : '';
	}

	/** @return string HMAC avec la clé du journal. */
	private function sign( string $data ): string {
		return \hash_hmac( 'sha256', $data, $this->crypto->derive_key( 'audit_chain' ) );
	}

	/**
	 * Computes the HMAC chain hash for a row.
	 *
	 * Hash input: JSON(row_data) + prev_chain_hash, keyed with audit_chain subkey.
	 *
	 * @param array<string, mixed> $row       Row data (without chain_hash).
	 * @param string               $prev_hash Chain hash of the preceding row.
	 * @return string 64-character hex HMAC.
	 */
	private function compute_chain_hash( array $row, string $prev_hash ): string {
		$chain_key = $this->crypto->derive_key( 'audit_chain' );
		$payload   = \wp_json_encode( $row ) . $prev_hash;

		return \hash_hmac( 'sha256', (string) $payload, $chain_key );
	}

	/**
	 * Sanitizes a decision value to one of the allowed ENUM values.
	 *
	 * @param string $decision Raw decision string.
	 * @return string Sanitized decision or 'denied' as safe fallback.
	 */
	private function sanitize_decision( string $decision ): string {
		$allowed = [ 'allowed', 'denied', 'pending', 'rolled_back' ];

		return \in_array( $decision, $allowed, true ) ? $decision : 'denied';
	}
}
