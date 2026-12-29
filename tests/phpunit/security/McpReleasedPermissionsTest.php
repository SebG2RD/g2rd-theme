<?php

namespace G2RD\Tests;

use G2RD\McpAuthorization;
use PHPUnit\Framework\TestCase;

/**
 * Un jeton déjà émis ne gagne aucun outil à la mise à jour : une permission publiée garde
 * exactement ses outils. Fichier de référence : version 1.46.1.
 */
class McpReleasedPermissionsTest extends TestCase {

	public function test_a_released_permission_gains_no_tool(): void {
		$released = [];
		foreach ( \file( __DIR__ . '/../support/mcp-released-permissions.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			[ $tool, $permission ]  = \explode( ' ', \trim( $line ) );
			$released[ $permission ][] = $tool;
		}
		$fixture = \file( __DIR__ . '/../support/mcp-core-tools.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );

		foreach ( $fixture as $line ) {
			$tool       = \strtok( $line, ' ' );
			$permission = McpAuthorization::permission_of( $tool );
			if ( isset( $released[ $permission ] ) ) {
				$this->assertContains( $tool, $released[ $permission ], $tool . ' étend ' . $permission );
			}
		}
	}
}
