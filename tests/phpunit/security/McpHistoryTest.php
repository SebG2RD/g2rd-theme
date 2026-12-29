<?php
/**
 * Historique : restauration fidèle, conflit refusé, droit d'origine exigé, changements privés.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpEncryption;
use G2RD\McpHistory;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/SqliteWpdb.php';

final class McpHistoryTest extends TestCase {

	private const ACTOR = [ 'user_id' => 1, 'token_id' => 7, 'operation_id' => 'op' ];

	/** @var mixed */
	private $previous;

	protected function setUp(): void {
		$this->previous  = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = new SqliteWpdb();
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous;
		unset( $GLOBALS['g2rd_option_store']['blogname'] );
	}

	private function change( McpHistory $history ): string {
		$GLOBALS['g2rd_option_store']['blogname'] = 'Avant';
		$before                                   = $history->capture( 'g2rd_update-option', [ 'option_key' => 'blogname' ] );
		$GLOBALS['g2rd_option_store']['blogname'] = 'Après';
		$history->record( $before, $history->capture( 'g2rd_update-option', [ 'option_key' => 'blogname' ] ), self::ACTOR, 'g2rd_update-option' );

		return $history->recent( 1, 7 )[0]['change_id'];
	}

	public function test_a_change_is_restored_once(): void {
		$history = new McpHistory( new McpEncryption() );
		$id      = $this->change( $history );

		$this->assertSame( '', $history->restore( $id, 1, 7, [ 'wordpress.options.write' ] ) );
		$this->assertSame( 'Avant', $GLOBALS['g2rd_option_store']['blogname'] );
		$this->assertStringContainsString( 'already', $history->restore( $id, 1, 7, [ 'wordpress.options.write' ] ) );
	}

	public function test_nothing_is_restored_over_a_later_change(): void {
		$history = new McpHistory( new McpEncryption() );
		$id      = $this->change( $history );
		$GLOBALS['g2rd_option_store']['blogname'] = 'Modifié depuis';

		$this->assertStringStartsWith( 'Conflict', $history->restore( $id, 1, 7, [ 'wordpress.options.write' ] ) );
		$this->assertSame( 'Modifié depuis', $GLOBALS['g2rd_option_store']['blogname'] );
	}

	public function test_history_needs_the_original_permission_and_stays_private(): void {
		$history = new McpHistory( new McpEncryption() );
		$id      = $this->change( $history );

		$this->assertStringContainsString( 'permission', $history->restore( $id, 1, 7, [ 'wordpress.history.write' ] ) );
		$this->assertSame( 'Change not found.', $history->restore( $id, 1, 8, [ 'wordpress.options.write' ] ) );
		$this->assertNull( $history->get( $id, 2, 7, null ) );
		$this->assertSame( [], $history->recent( 1, 8 ) );
		$this->assertArrayNotHasKey( 'before', $history->get( $id, 1, 7, [ 'wordpress.history.read' ] )['fields'][0] );
		$this->assertSame( 'Avant', $history->get( $id, 1, 7, [ 'wordpress.options.read' ] )['fields'][0]['before'] );
	}
}
