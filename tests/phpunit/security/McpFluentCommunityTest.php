<?php
/**
 * Outils MCP FluentCommunity : réponses reprises champ par champ, rien sans l'extension.
 *
 * @package G2RD
 */

namespace G2RD\Tests\Security;

use G2RD\McpFluentCommunity;
use PHPUnit\Framework\TestCase;

class McpFluentCommunityTest extends TestCase {

	public function test_row_keeps_listed_fields_only_without_html(): void {
		$row = new \ReflectionMethod( McpFluentCommunity::class, 'row' );
		$row->setAccessible( true );

		$out = $row->invoke(
			null,
			[
				'user_id'          => 7,
				'email'            => 'membre@example.test',
				'message_rendered' => '<p><strong>Bonjour</strong></p>',
				'meta'             => [ 'ip' => '10.0.0.1' ],
				'xprofile'         => [ 'display_name' => 'Ana', 'email' => 'membre@example.test' ],
			],
			[ 'user_id', 'author', 'message_rendered', 'meta' ]
		);

		$this->assertSame( [ 'user_id' => 7, 'author' => 'Ana', 'message_rendered' => 'Bonjour', 'meta' => null ], $out );
	}

	public function test_nothing_runs_without_the_plugin(): void {
		$this->assertFalse( McpFluentCommunity::is_available() );
		$this->assertFalse( McpFluentCommunity::read( 'g2rd_list-community-spaces', [], 1 )['ok'] );
		$this->assertNotSame( '', McpFluentCommunity::validate( 'g2rd_create-community-post', [ 'space' => 'a', 'message' => 'b' ] ) );
	}
}
