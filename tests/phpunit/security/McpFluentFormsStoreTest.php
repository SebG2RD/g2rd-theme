<?php
/**
 * Formulaires : destinataire d'une notification et droits des outils. La construction
 * des champs dépend de Fluent Forms : vérifiée sur un site.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAuthorization;
use G2RD\McpFluentFormsStore;
use PHPUnit\Framework\TestCase;

final class McpFluentFormsStoreTest extends TestCase {

	public function test_notifications_stay_on_the_site(): void {
		foreach ( [ 'boss@gmail.com', 'contact@example.com', 'x@sub.example.com' ] as $ok ) {
			$this->assertSame( 'x@sub.example.com' !== $ok, McpFluentFormsStore::is_internal_address( $ok, 'boss@gmail.com', 'www.example.com' ), $ok );
		}
		foreach ( [ 'a@evil.com', 'a@example.com.evil.com', 'a@example.com,b@evil.com', "a@example.com\n", '{inputs.email}', '' ] as $bad ) {
			$this->assertFalse( McpFluentFormsStore::is_internal_address( $bad, 'boss@gmail.com', 'example.com' ), $bad );
		}
	}

	public function test_export_needs_its_own_permission(): void {
		$this->assertSame( 0, McpAuthorization::risk_of( 'g2rd_export-form-entries' ) );
		$this->assertFalse( McpAuthorization::is_write( 'g2rd_export-form-entries' ) );
		$this->assertFalse( McpAuthorization::allows( null, 'g2rd_export-form-entries' ) );
		$this->assertFalse( McpAuthorization::allows( [ 'fluentforms.entries.read', 'fluentforms.entries.write' ], 'g2rd_export-form-entries' ) );
	}
}
