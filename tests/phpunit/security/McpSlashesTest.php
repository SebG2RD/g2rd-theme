<?php
/**
 * Non-regression: MCP writes keep block attributes and structured meta intact.
 *
 * WordPress removes one level of backslashes from data passed to wp_insert_post(),
 * wp_update_post() and update_post_meta(). Without wp_slash(), the editor escapes
 * of block attributes (- for "--") were stored as "u002d" and broke the
 * blocks in the editor. A JSON meta value (FluentCart gallery) was stored as a
 * string that the plugin could not read.
 *
 * @package G2RD
 */

declare( strict_types=1 );

namespace G2RD\Tests;

use G2RD\McpAuditLog;
use G2RD\McpConfirmationQueue;
use G2RD\McpEncryption;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WP_Post;

final class McpSlashesTest extends TestCase {

	private const BLOCK = '<!-- wp:button {"className":"g2rd-btn g2rd-btn--accent"} -->'
		. "\n" . '<div class="wp-block-button g2rd-btn g2rd-btn--accent"><a class="wp-block-button__link">OK</a></div>'
		. "\n" . '<!-- /wp:button -->';

	private McpConfirmationQueue $queue;
	private ReflectionClass $ref;

	protected function setUp(): void {
		global $g2rd_post_store, $g2rd_post_meta_store, $g2rd_user_can,
			$g2rd_wp_insert_post_result, $g2rd_wp_update_post_result;

		$g2rd_post_store            = [];
		$g2rd_post_meta_store       = [];
		$g2rd_user_can              = true;
		$g2rd_wp_insert_post_result = null;
		$g2rd_wp_update_post_result = null;

		$audit = $this->getMockBuilder( McpAuditLog::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'log' ] )
			->getMock();
		$audit->method( 'log' )->willReturn( 1 );

		$this->queue = new McpConfirmationQueue( new McpEncryption(), $audit );
		$this->ref   = new ReflectionClass( McpConfirmationQueue::class );
	}

	private function call_private( string $method, array $args ) {
		$m = $this->ref->getMethod( $method );
		$m->setAccessible( true );
		return $m->invokeArgs( $this->queue, $args );
	}

	private function seed_post( int $id ): void {
		global $g2rd_post_store;
		$post               = new WP_Post();
		$post->ID           = $id;
		$post->post_type    = 'page';
		$post->post_status  = 'publish';
		$post->post_title   = 'Page';
		$post->post_content = '';
		$g2rd_post_store[ $id ] = $post;
	}

	public function test_update_post_keeps_block_attribute_escapes(): void {
		global $g2rd_post_store;
		$this->seed_post( 501 );

		$ok = $this->call_private( 'exec_update_post', [ [ 'post_id' => 501, 'content' => self::BLOCK ] ] );

		$this->assertTrue( $ok );
		$this->assertSame( self::BLOCK, $g2rd_post_store[501]->post_content );
		$this->assertStringContainsString( '--accent', $g2rd_post_store[501]->post_content );
	}

	public function test_create_post_keeps_block_attribute_escapes(): void {
		global $g2rd_post_store;

		$ok = $this->call_private(
			'exec_create_post',
			[ [ 'title' => 'Nouvelle page', 'content' => self::BLOCK, 'status' => 'draft', 'post_type' => 'page' ] ]
		);

		$this->assertTrue( $ok );
		$created = array_values( $g2rd_post_store );
		$this->assertSame( self::BLOCK, end( $created )->post_content );
	}

	public function test_json_meta_value_is_stored_as_array(): void {
		global $g2rd_post_meta_store;
		$this->seed_post( 502 );

		$json = '[{"id":1846909,"url":"https:\/\/g2rd.fr\/wp-content\/uploads\/2026\/12\/visuel.webp","name":"Visuel"}]';
		$ok   = $this->call_private(
			'exec_update_post_meta',
			[ [ 'post_id' => 502, 'meta_key' => 'fluent-products-gallery-image', 'meta_value' => $json ] ]
		);

		$this->assertTrue( $ok );
		$stored = $g2rd_post_meta_store[502]['fluent-products-gallery-image'];
		$this->assertIsArray( $stored );
		$this->assertSame( 1846909, $stored[0]['id'] );
		$this->assertSame( 'https://g2rd.fr/wp-content/uploads/2026/12/visuel.webp', $stored[0]['url'] );
	}

	public function test_plain_meta_value_stays_text(): void {
		global $g2rd_post_meta_store;
		$this->seed_post( 503 );

		$this->call_private(
			'exec_update_post_meta',
			[ [ 'post_id' => 503, 'meta_key' => 'note', 'meta_value' => 'Texte [simple]' ] ]
		);
		$this->call_private(
			'exec_update_post_meta',
			[ [ 'post_id' => 503, 'meta_key' => 'invalide', 'meta_value' => '[pas du json' ] ]
		);

		$this->assertSame( 'Texte [simple]', $g2rd_post_meta_store[503]['note'] );
		$this->assertSame( '[pas du json', $g2rd_post_meta_store[503]['invalide'] );
	}
}
