<?php
/**
 * Tâches MCP : droits revérifiés avant chaque opération, aucune écriture rejouée,
 * tâches invisibles des autres jetons.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAuditLog;
use G2RD\McpAuthorization;
use G2RD\McpConfirmationQueue;
use G2RD\McpEncryption;
use G2RD\McpJobs;
use G2RD\McpRateLimiter;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/SqliteWpdb.php';

final class McpJobsTest extends TestCase {

	/** @var mixed */
	private $previous;

	/** @var array<int, string> Titres exécutés. */
	private array $ran = [];

	protected function setUp(): void {
		$this->previous  = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = new SqliteWpdb();
		$this->ran       = [];
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous;
	}

	/**
	 * @param callable|null $refusal Motif de refus au moment de l'appel.
	 * @param callable|null $during  Exécuté pendant chaque opération.
	 */
	private function jobs( ?callable $refusal = null, ?callable $during = null ): McpJobs {
		$queue = $this->createMock( McpConfirmationQueue::class );
		$queue->method( 'job_entry' )->willReturn( [ 'id' => 3 ] );
		$queue->method( 'refusal_of' )->willReturnCallback( $refusal ?? static fn() => null );
		$queue->method( 'job_operations' )->willReturn(
			\array_map( static fn( string $t ): array => [ 'tool' => 'g2rd_create-post', 'arguments' => [ 'title' => $t ] ], [ 'a', 'b', 'c' ] )
		);
		$queue->method( 'run_job_step' )->willReturnCallback(
			function ( array $entry, string $tool, array $args ) use ( $during ): array {
				$this->ran[] = $args['title'];
				if ( $during ) {
					$during();
				}
				return [ 'ok' => true, 'error' => '' ];
			}
		);
		$limiter = $this->createMock( McpRateLimiter::class );
		$limiter->method( 'allow' )->willReturn( true );

		return new McpJobs( new McpEncryption(), $this->createMock( McpAuditLog::class ), $queue, $limiter );
	}

	private function create( McpJobs $jobs ): void {
		$this->assertTrue( $jobs->create( [ 'id' => 3, 'operation_id' => 'job-1', 'user_id' => 1, 'token_id' => 7, 'ip_address' => '127.0.0.1' ], 3 ) );
	}

	public function test_every_operation_runs_once(): void {
		$jobs = $this->jobs();
		$this->create( $jobs );
		$jobs->run( 1 );
		$jobs->run( 1 );

		$this->assertSame( [ 'a', 'b', 'c' ], $this->ran );
		$job = $jobs->get( 'job-1', 1, 7 );
		$this->assertSame( [ 'completed', 3, 3, 0 ], [ $job['status'], $job['done'], $job['succeeded'], $job['failed'] ] );
	}

	public function test_a_revocation_stops_the_job_before_the_next_operation(): void {
		$jobs = $this->jobs( fn() => $this->ran ? 'token_inactive' : null );
		$this->create( $jobs );
		$jobs->run( 1 );

		$this->assertSame( [ 'a' ], $this->ran );
		$this->assertSame( [ 'stopped', 'token_inactive' ], [ $jobs->get( 'job-1', 1, 7 )['status'], $jobs->get( 'job-1', 1, 7 )['reason'] ] );
		$this->assertFalse( $jobs->resume( 'job-1', 1, 7 ) );
	}

	public function test_a_cancellation_during_an_operation_is_kept(): void {
		$jobs = null;
		$jobs = $this->jobs( null, function () use ( &$jobs ): void { $jobs->cancel( 'job-1', 1, 7 ); } );
		$this->create( $jobs );
		$jobs->run( 1 );

		$this->assertSame( [ 'a' ], $this->ran );
		$this->assertSame( [ 'cancelled', 1 ], [ $jobs->get( 'job-1', 1, 7 )['status'], $jobs->get( 'job-1', 1, 7 )['done'] ] );
	}

	/** PHP mort pendant la deuxième opération : elle est déclarée inconnue, jamais rejouée. */
	public function test_an_interrupted_operation_is_never_replayed(): void {
		$jobs = $this->jobs();
		$this->create( $jobs );
		$GLOBALS['wpdb']->update( 'wp_g2rd_mcp_jobs', [ 'status' => 'running', 'done' => 1, 'in_flight' => 1 ], [ 'id' => 1 ] );

		$jobs->recover();
		$this->assertSame( [ 'stopped', 2, 1 ], [ $jobs->get( 'job-1', 1, 7 )['status'], $jobs->get( 'job-1', 1, 7 )['done'], $jobs->get( 'job-1', 1, 7 )['failed'] ] );

		$this->assertTrue( $jobs->resume( 'job-1', 1, 7 ) );
		$jobs->run( 1 );
		$this->assertSame( [ 'c' ], $this->ran );
	}

	public function test_another_token_sees_and_changes_nothing(): void {
		$jobs = $this->jobs();
		$this->create( $jobs );

		foreach ( [ [ 1, 8 ], [ 2, 7 ] ] as [ $user, $token ] ) {
			$this->assertNull( $jobs->get( 'job-1', $user, $token ) );
			$this->assertSame( [], $jobs->recent( $user, $token ) );
			$this->assertFalse( $jobs->cancel( 'job-1', $user, $token ) );
			$this->assertFalse( $jobs->resume( 'job-1', $user, $token ) );
		}
	}

	/** Le droit de lancer une tâche ne donne aucun des outils qu'elle contient. */
	public function test_each_operation_needs_its_own_permission(): void {
		$call = [ 'operations' => [ [ 'tool' => 'g2rd_delete-post', 'arguments' => [ 'post_id' => 1 ] ] ] ];

		$this->assertFalse( McpAuthorization::allows_call( [ 'wordpress.jobs.write' ], 'g2rd_start-job', $call ) );
		$this->assertFalse( McpAuthorization::allows( null, 'g2rd_start-job' ) );
	}
}
