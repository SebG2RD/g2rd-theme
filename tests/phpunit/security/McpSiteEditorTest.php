<?php
/**
 * Éditeur de site : refus du CSS libre et des URL exécutables, droits des outils.
 * L'analyse des blocs et du HTML dépend du cœur de WordPress : vérifiée sur un site.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\McpAbilities;
use G2RD\McpAuthorization;
use G2RD\McpSiteEditor;
use PHPUnit\Framework\TestCase;

final class McpSiteEditorTest extends TestCase {

	public function test_unsafe_styles_are_refused_and_theme_values_kept(): void {
		foreach ( [
			[ 'css' => 'body{}' ],
			[ 'color' => [ 'text' => 'red;} body{display:none' ] ],
			[ 'color' => [ 'text' => '</style><script>' ] ],
			[ 'background' => 'url(javascript:alert(1))' ],
			[ 'value' => '\\3c script' ],
		] as $styles ) {
			$this->assertNotSame( '', McpSiteEditor::validate( 'g2rd_update-global-styles', [ 'styles' => $styles ] ), (string) \json_encode( $styles ) );
		}

		$safe = [ 'typography' => [ 'fontSize' => 'clamp(1rem, 2vw, 3rem)' ], 'color' => [ 'text' => 'color-mix(in srgb, var(--wp--preset--color--primary) 50%, white)' ] ];
		$this->assertSame( '', McpSiteEditor::validate( 'g2rd_update-global-styles', [ 'styles' => $safe ] ) );
	}

	public function test_tags_hidden_from_the_raw_analysis_are_rebuilt(): void {
		$method = new \ReflectionMethod( McpSiteEditor::class, 'render_variants' );
		$method->setAccessible( true );

		foreach ( [ '<i<!-- x -->mg src=q>', '<i[embed]m[/embed]g src=q>', '<i[caption a=">"][/caption]mg src=q>' ] as $html ) {
			$this->assertContains( '<img src=q>', $method->invoke( null, $html ), $html );
		}
	}

	public function test_a_style_list_is_replaced_not_merged_by_position(): void {
		$method = new \ReflectionMethod( McpSiteEditor::class, 'merge_styles' );
		$method->setAccessible( true );

		$this->assertSame(
			[ 'color' => [ 'palette' => [ 'c' ], 'text' => 'x' ] ],
			$method->invoke( null, [ 'color' => [ 'palette' => [ 'a', 'b' ], 'text' => 'x' ] ], [ 'color' => [ 'palette' => [ 'c' ] ] ] )
		);
	}

	public function test_script_urls_are_recognised_despite_whitespace(): void {
		$method = new \ReflectionMethod( McpSiteEditor::class, 'is_script_url' );
		$method->setAccessible( true ); // Requis avant PHP 8.1.

		$this->assertTrue( $method->invoke( null, " Java\tScript:alert(1)" ) );
		$this->assertTrue( $method->invoke( null, 'data:text/html;base64,xx' ) );
		$this->assertFalse( $method->invoke( null, 'https://example.com/javascript:' ) );
	}

	public function test_no_token_reaches_the_editor_without_its_permission(): void {
		foreach ( \array_keys( McpSiteEditor::tools() ) as $tool ) {
			$this->assertFalse( McpAuthorization::allows( null, $tool ), $tool );
			$this->assertFalse( McpAuthorization::allows( [ 'wordpress.posts.write', 'wordpress.posts.read' ], $tool ), $tool );
		}
		$this->assertSame( 2, ( new McpAbilities() )->describe( 'g2rd_update-template' )['risk'] );
	}
}
