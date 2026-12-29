<?php
/**
 * wpdb adossé à SQLite : le journal et les compteurs MCP sont testés sur du vrai SQL.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

final class SqliteWpdb extends \G2rdWpdbStub {

	public \PDO $pdo;

	public function __construct() {
		$this->pdo = new \PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( \PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION );
		$this->pdo->sqliteCreateFunction( 'GET_LOCK', static fn() => 1, 2 );
		$this->pdo->sqliteCreateFunction( 'RELEASE_LOCK', static fn() => 1, 1 );
		$this->pdo->exec( 'CREATE TABLE wp_g2rd_mcp_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, user_id INTEGER, token_id INTEGER, ip_address TEXT, user_agent TEXT, ability_name TEXT, input_hash TEXT, decision TEXT, denial_reason TEXT, execution_ms INTEGER, screen_context TEXT, chain_hash TEXT, purged_mac TEXT)' );
		$this->pdo->exec( "CREATE TABLE wp_g2rd_mcp_confirmation_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, confirm_token TEXT, reject_token TEXT, user_id INTEGER, token_id INTEGER, ip_address TEXT, ability_name TEXT, arguments_enc TEXT, status TEXT, created_at TEXT, expires_at TEXT, resolved_at TEXT, operation_id TEXT, seal TEXT, args_hash TEXT, idempotency_hash TEXT, risk INTEGER, success INTEGER, message TEXT, duration_ms INTEGER)" );
		$this->pdo->exec( "CREATE TABLE wp_g2rd_mcp_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, job_id TEXT, queue_id INTEGER, user_id INTEGER, token_id INTEGER, ip_address TEXT, status TEXT, total INTEGER, done INTEGER DEFAULT 0, succeeded INTEGER DEFAULT 0, failed INTEGER DEFAULT 0, in_flight INTEGER, attempts INTEGER DEFAULT 0, error TEXT DEFAULT '', results TEXT, created_at TEXT, updated_at TEXT)" );
		$this->pdo->exec( 'CREATE TABLE wp_g2rd_mcp_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, change_id TEXT, user_id INTEGER, token_id INTEGER, operation_id TEXT, tool TEXT, object_id INTEGER, data_enc TEXT, created_at TEXT, restored_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_g2rd_mcp_counters (bucket TEXT PRIMARY KEY, hits INTEGER, expires_at INTEGER)' );
	}

	public function insert( string $table, array $data, $format = null ) {
		$columns = implode( ',', array_keys( $data ) );
		$marks   = implode( ',', array_fill( 0, count( $data ), '?' ) );
		$this->pdo->prepare( "INSERT INTO {$table} ({$columns}) VALUES ({$marks})" )->execute( array_values( $data ) );
		$this->insert_id = (int) $this->pdo->lastInsertId();
		return 1;
	}

	public function update( string $table, array $data, array $where, $format = null, $where_format = null ) {
		$set  = implode( ',', array_map( static fn( $c ) => "{$c} = ?", array_keys( $data ) ) );
		$cond = implode( ' AND ', array_map( static fn( $c ) => "{$c} = ?", array_keys( $where ) ) );
		$stmt = $this->pdo->prepare( "UPDATE {$table} SET {$set} WHERE {$cond}" );
		$stmt->execute( array_merge( array_values( $data ), array_values( $where ) ) );
		return $stmt->rowCount();
	}

	public function get_row( $query, $output = OBJECT, $y = 0 ) {
		// Seule la file est lue ici : les autres lectures gardent le résultat simulé par le test.
		if ( ! str_contains( (string) $query, 'confirmation_queue' ) ) {
			return parent::get_row( $query, $output, $y );
		}
		$row = $this->pdo->query( $query )->fetch( \PDO::FETCH_ASSOC );

		return false === $row ? null : $row;
	}

	public function get_results( $query, $output = OBJECT ) {
		$rows = $this->pdo->query( $query )->fetchAll( \PDO::FETCH_ASSOC );
		// MySQL rend des chaînes, et DATETIME(3) avec ses millisecondes.
		return array_map(
			static fn( $row ) => array_map(
				static fn( $v ) => null === $v ? null : ( preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $v ) ? $v . '.000' : (string) $v ),
				$row
			),
			$rows
		);
	}

	public function get_var( $query ) {
		$statement = $this->pdo->query( $query );
		$value     = $statement ? $statement->fetchColumn() : null;
		return false === $value || null === $value ? null : (string) $value;
	}

	public function query( string $query ) {
		$query = str_replace( 'START TRANSACTION', 'BEGIN', $query );
		if ( ! str_contains( $query, 'ON DUPLICATE KEY UPDATE' ) ) {
			return $this->pdo->exec( $query );
		}
		// MySQL : insert_id vaut 0 à la création, LAST_INSERT_ID(x) à la mise à jour.
		preg_match( "/VALUES \('([^']+)'/", $query, $m );
		$exists          = (bool) $this->get_var( "SELECT 1 FROM wp_g2rd_mcp_counters WHERE bucket = '{$m[1]}'" );
		$query           = str_replace( 'ON DUPLICATE KEY UPDATE', 'ON CONFLICT(bucket) DO UPDATE SET', $query );
		$query           = preg_replace( '/LAST_INSERT_ID\(([^)]*)\)/', '$1', $query ) . ' RETURNING hits';
		$statement       = $this->pdo->query( $query );
		if ( false === $statement ) {
			return false;
		}
		$hits            = (int) $statement->fetchColumn();
		$this->insert_id = $exists ? $hits : 0;
		return 1;
	}

	// Les requêtes du code testé n'emploient que %s et %d.
	public function prepare( string $query, ...$args ): string {
		$i = 0;
		return preg_replace_callback(
			'/%[sd]/',
			function ( $m ) use ( $args, &$i ) {
				$value = $args[ $i++ ] ?? '';
				return '%d' === $m[0] ? (string) (int) $value : $this->pdo->quote( (string) $value );
			},
			$query
		);
	}
}
