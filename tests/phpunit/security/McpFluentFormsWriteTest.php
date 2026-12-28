<?php
/**
 * Tests — écritures Fluent Forms : listes blanches, droits, aucune écriture avant exécution.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpFluentFormsWrite;
use PHPUnit\Framework\TestCase;

// Doublures des services du plugin : elles notent les appels reçus.
if ( ! class_exists( 'FluentForm\\App\\Services\\Form\\FormService', false ) ) {
	class G2rdFluentFormServiceStub {
		public function update( array $attributes ): void {
			$GLOBALS['g2rd_fluent_writes'][] = [ 'form', $attributes ];
		}
	}
	class G2rdFluentSubmissionServiceStub {
		public function updateStatus( array $attributes ): void {
			if ( ! empty( $GLOBALS['g2rd_fluent_failure'] ) ) {
				throw new \RuntimeException( 'SQLSTATE secret' );
			}
			$GLOBALS['g2rd_fluent_writes'][] = [ 'status', $attributes ];
		}
		public function storeNote( int $id, array $attributes ): void {
			$GLOBALS['g2rd_fluent_writes'][] = [ 'note', $id, $attributes ];
		}
	}
	class G2rdFluentHelperStub {
		public static function getMutableEntryStatuses( int $form_id, int $id ): array {
			return [ 'unread' => 'Unread', 'read' => 'Read', 'spam' => 'Spam', 'trashed' => 'Trashed' ];
		}
	}
	class G2rdFluentAclStub {
		public static function hasPermission( string $permission, int $form_id ): bool {
			$GLOBALS['g2rd_fluent_permission'] = [ $permission, $form_id ];
			return $GLOBALS['g2rd_fluent_allowed'];
		}
	}
	class_alias( G2rdFluentFormServiceStub::class, 'FluentForm\\App\\Services\\Form\\FormService' );
	class_alias( G2rdFluentSubmissionServiceStub::class, 'FluentForm\\App\\Services\\Submission\\SubmissionService' );
	class_alias( G2rdFluentHelperStub::class, 'FluentForm\\App\\Helpers\\Helper' );
	class_alias( G2rdFluentAclStub::class, 'FluentForm\\App\\Modules\\Acl\\Acl' );
}

final class McpFluentFormsWriteTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['g2rd_user_can']        = true;
		$GLOBALS['g2rd_fluent_allowed']  = true;
		$GLOBALS['g2rd_fluent_failure']  = false;
		$GLOBALS['g2rd_fluent_writes']   = [];
		$GLOBALS['g2rd_fluent_entries']  = [
			(object) [ 'id' => 12, 'form_id' => 4, 'serial_number' => 3, 'status' => 'unread', 'response' => '{"email":"jane@example.com"}' ],
			(object) [ 'id' => 13, 'form_id' => 4, 'serial_number' => 4, 'status' => 'spam', 'response' => '{}' ],
		];
		$GLOBALS['g2rd_fluent']          = [
			'forms' => new class() {
				public function find( int $id ): ?object {
					return 4 === $id ? (object) [ 'id' => 4, 'title' => 'Contact', 'status' => 'published' ] : null;
				}
			},
		];
	}

	protected function tearDown(): void {
		$GLOBALS['g2rd_user_can'] = true;
	}

	public function test_tools_are_closed_editor_tools(): void {
		$tools = McpFluentFormsWrite::tools();

		$this->assertSame( [ 'g2rd_update-form', 'g2rd_update-form-entry-status', 'g2rd_add-form-entry-note' ], array_keys( $tools ) );
		foreach ( $tools as $name => $tool ) {
			$this->assertSame( $name, $tool['name'] );
			$this->assertSame( 'editor', $tool['required_scope'] );
			$this->assertSame( 'manage_options', $tool['wp_capability'] );
			$this->assertFalse( $tool['inputSchema']['additionalProperties'] );
		}
	}

	/**
	 * @dataProvider invalid_calls
	 * @param array<string, mixed> $args Arguments refusés.
	 */
	public function test_invalid_arguments_are_refused_without_writing( string $tool, array $args ): void {
		$this->assertNotSame( '', McpFluentFormsWrite::validate( $tool, $args ) );
		$this->assertFalse( McpFluentFormsWrite::execute( $tool, $args )['ok'] );
		$this->assertSame( [], $GLOBALS['g2rd_fluent_writes'] );
	}

	/** @return array<string, array{string, array<string, mixed>}> */
	public static function invalid_calls(): array {
		return [
			'outil inconnu'          => [ 'g2rd_delete-form', [ 'form_id' => 4 ] ],
			'rien à changer'         => [ 'g2rd_update-form', [ 'form_id' => 4 ] ],
			'argument en trop'       => [ 'g2rd_update-form', [ 'form_id' => 4, 'title' => 'A', 'formFields' => '{}' ] ],
			'formulaire inconnu'     => [ 'g2rd_update-form', [ 'form_id' => 99, 'title' => 'A' ] ],
			'identifiant en texte'   => [ 'g2rd_update-form', [ 'form_id' => '4', 'title' => 'A' ] ],
			'statut de formulaire'   => [ 'g2rd_update-form', [ 'form_id' => 4, 'status' => 'trashed' ] ],
			'titre avec HTML'        => [ 'g2rd_update-form', [ 'form_id' => 4, 'title' => ' A ' ] ],
			'titre vide'             => [ 'g2rd_update-form', [ 'form_id' => 4, 'title' => '' ] ],
			'entrée inconnue'        => [ 'g2rd_update-form-entry-status', [ 'entry_id' => 99, 'status' => 'read' ] ],
			'statut absent'          => [ 'g2rd_update-form-entry-status', [ 'entry_id' => 12 ] ],
			'vers le spam'           => [ 'g2rd_update-form-entry-status', [ 'entry_id' => 12, 'status' => 'spam' ] ],
			'depuis le spam'         => [ 'g2rd_update-form-entry-status', [ 'entry_id' => 13, 'status' => 'read' ] ],
			'note trop longue'       => [ 'g2rd_add-form-entry-note', [ 'entry_id' => 12, 'note' => str_repeat( 'é', 2001 ) ] ],
			'note non textuelle'     => [ 'g2rd_add-form-entry-note', [ 'entry_id' => 12, 'note' => [ 'x' ] ] ],
		];
	}

	public function test_describe_shows_the_change_and_no_answer(): void {
		$text = McpFluentFormsWrite::describe( 'g2rd_update-form-entry-status', [ 'entry_id' => 12, 'status' => 'trashed' ] );

		$this->assertStringContainsString( 'Contact', $text );
		$this->assertStringContainsString( 'unread -> trashed', $text );
		$this->assertStringNotContainsString( 'jane@example.com', $text );
		$this->assertSame( [], $GLOBALS['g2rd_fluent_writes'] );
	}

	public function test_a_status_change_keeps_the_title_and_sends_no_fields(): void {
		$result = McpFluentFormsWrite::execute( 'g2rd_update-form', [ 'form_id' => 4, 'status' => 'unpublished' ] );

		$this->assertTrue( $result['ok'] );
		$this->assertSame( [ [ 'form', [ 'form_id' => 4, 'title' => 'Contact', 'status' => 'unpublished' ] ] ], $GLOBALS['g2rd_fluent_writes'] );
		$this->assertSame( [ 'fluentform_forms_manager', 4 ], $GLOBALS['g2rd_fluent_permission'] );
	}

	public function test_entry_writes_use_the_entry_form_permission(): void {
		McpFluentFormsWrite::execute( 'g2rd_update-form-entry-status', [ 'entry_id' => 12, 'status' => 'trashed' ] );
		McpFluentFormsWrite::execute( 'g2rd_add-form-entry-note', [ 'entry_id' => 12, 'note' => "Rappelé.\nDevis envoyé." ] );

		$this->assertSame(
			[
				[ 'status', [ 'entry_id' => 12, 'status' => 'trashed' ] ],
				[ 'note', 12, [ 'note' => [ 'content' => "Rappelé.\nDevis envoyé.", 'status' => '' ] ] ],
			],
			$GLOBALS['g2rd_fluent_writes']
		);
		$this->assertSame( [ 'fluentform_manage_entries', 4 ], $GLOBALS['g2rd_fluent_permission'] );
	}

	public function test_both_permissions_are_required(): void {
		$args = [ 'form_id' => 4, 'title' => 'Nouveau' ];

		$GLOBALS['g2rd_user_can'] = false;
		$this->assertFalse( McpFluentFormsWrite::execute( 'g2rd_update-form', $args )['ok'] );

		$GLOBALS['g2rd_user_can']       = true;
		$GLOBALS['g2rd_fluent_allowed'] = false;
		$this->assertFalse( McpFluentFormsWrite::execute( 'g2rd_update-form', $args )['ok'] );

		$this->assertSame( [], $GLOBALS['g2rd_fluent_writes'] );
	}

	public function test_a_plugin_failure_leaks_nothing(): void {
		$GLOBALS['g2rd_fluent_failure'] = true;

		$result = McpFluentFormsWrite::execute( 'g2rd_update-form-entry-status', [ 'entry_id' => 12, 'status' => 'read' ] );

		$this->assertFalse( $result['ok'] );
		$this->assertStringNotContainsString( 'SQLSTATE', $result['error'] );
	}
}
