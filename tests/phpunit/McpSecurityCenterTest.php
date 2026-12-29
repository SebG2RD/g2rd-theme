<?php

declare(strict_types=1);

use G2RD\McpSecurityCenter;
use PHPUnit\Framework\TestCase;

final class McpSecurityCenterTest extends TestCase {

	private mixed $previous;

	protected function setUp(): void {
		$this->previous  = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() {
			public string $prefix = 'wp_';
			/** @var array<int, string> */
			public array $queries = [];
			public function prepare( string $query, mixed ...$args ): string {
				return $query;
			}
			public function get_results( string $query, string $output = '' ): array {
				$this->queries[] = $query;
				return [];
			}
		};
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous;
	}

	public function test_activity_never_reads_arguments_values_or_secrets(): void {
		$activity = ( new McpSecurityCenter() )->activity();

		self::assertSame( [ 'jobs' => [], 'operations' => [], 'changes' => [] ], $activity );
		foreach ( $GLOBALS['wpdb']->queries as $query ) {
			self::assertDoesNotMatchRegularExpression( '/\*|arguments|args|data_enc|confirm_token|results|message/', $query );
		}
		self::assertCount( 3, $GLOBALS['wpdb']->queries );
	}
}
