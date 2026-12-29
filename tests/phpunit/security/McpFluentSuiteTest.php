<?php
/**
 * Outils MCP écosystème Fluent : masquage et champs repris un à un.
 *
 * @package G2RD
 */

namespace G2RD\Tests\Security;

use G2RD\McpFluentSuite;
use PHPUnit\Framework\TestCase;

class McpFluentSuiteTest extends TestCase {

	public function test_only_listed_fields_and_masked_free_text(): void {
		$pick = new \ReflectionMethod( McpFluentSuite::class, 'pick' );
		$pick->setAccessible( true );

		$out = $pick->invoke(
			null,
			[
				'id'         => 4,
				'email'      => 'client@example.test',
				'phone'      => '0600000000',
				'content'    => '<p>Écrire à client@example.test ou au +33 6 00 00 00 00, commande 1234</p>',
				'created_at' => '2026-12-29 00:22:22',
				'notes'      => [ [ 'title' => 'n', 'secret' => 'x' ] ],
			],
			[ 'id', 'content', 'created_at', 'notes' => [ 'title' ] ]
		);

		$this->assertSame(
			[
				'id'         => 4,
				'content'    => 'Écrire à [e-mail] ou au [number], commande 1234',
				'created_at' => '2026-12-29 00:22:22',
				'notes'      => [ [ 'title' => 'n' ] ],
			],
			$out
		);
	}

	public function test_nothing_runs_without_the_abilities(): void {
		$this->assertNotSame( '', McpFluentSuite::validate( 'g2rd_add-support-note', [ 'ticket_id' => 1, 'message' => 'a' ] ) );
	}
}
