<?php
/**
 * Chaîne de traduction : domaine unique, dépendances déclarées, JSON servis par le thème.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\ThemeSetup;
use PHPUnit\Framework\TestCase;

final class I18nTest extends TestCase {

	private function root(): string {
		return dirname( __DIR__, 2 );
	}

	public function test_js_sources_use_the_theme_textdomain_only(): void {
		$files = [];
		foreach ( [ 'blocks', 'assets/js' ] as $dir ) {
			$tree = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $tree as $file ) {
				if ( 'js' === $file->getExtension() && ! preg_match( '#[/\\\\](build|vendor|node_modules)[/\\\\]#', $file->getPathname() ) ) {
					$files[] = $file->getPathname();
				}
			}
		}
		foreach ( $files as $file ) {
			$this->assertDoesNotMatchRegularExpression( '/__\([^()]*,\s*[\'"](g2rd-[a-z-]+|textdomain|G2RD[a-z-]*)[\'"]\s*,?\s*\)/', (string) file_get_contents( $file ), $file );
		}
	}

	public function test_uncompiled_blocks_declare_wp_i18n(): void {
		foreach ( glob( $this->root() . '/blocks/*/index.js' ) as $script ) {
			if ( ! str_contains( (string) file_get_contents( $script ), 'wp.i18n' ) ) {
				continue;
			}
			$asset = dirname( $script ) . '/index.asset.php';
			$this->assertFileExists( $asset );
			$this->assertContains( 'wp-i18n', ( require $asset )['dependencies'], $asset );
		}
	}

	public function test_missing_json_is_served_from_theme_languages(): void {
		$setup = new ThemeSetup();
		// Dossier temporaire : le chemin du bouchon n'est pas créable en CI.
		$dir = sys_get_temp_dir() . '/g2rd-i18n-' . uniqid();
		mkdir( $dir . '/languages', 0777, true );
		$GLOBALS['g2rd_template_dir'] = $dir;
		$file = $dir . '/languages/g2rd-test.json';
		file_put_contents( $file, '{}' );
		$wanted = '/nowhere/' . basename( $file );

		try {
			$this->assertSame( $file, $setup->localScriptTranslationFile( $wanted, 'h', 'g2rd' ) );
			$this->assertSame( $wanted, $setup->localScriptTranslationFile( $wanted, 'h', 'autre' ) );
			$this->assertSame( '/nowhere/absent.json', $setup->localScriptTranslationFile( '/nowhere/absent.json', 'h', 'g2rd' ) );
			$this->assertFalse( $setup->localScriptTranslationFile( false, 'h', 'g2rd' ) );
		} finally {
			unlink( $file );
			rmdir( $dir . '/languages' );
			rmdir( $dir );
			unset( $GLOBALS['g2rd_template_dir'] );
		}
	}
}
