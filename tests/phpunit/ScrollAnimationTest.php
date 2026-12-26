<?php
/**
 * Apparition au scroll : une seule mise en œuvre, script non retardé par LiteSpeed.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\ScriptsManager;
use PHPUnit\Framework\TestCase;

final class ScrollAnimationTest extends TestCase {

	public function test_litespeed_never_delays_the_reveal_script(): void {
		global $g2rd_filter_store;
		$g2rd_filter_store = [];
		$manager           = new ScriptsManager();
		$manager->register_hooks();

		// « js_exc » ne couvre que la minification et la fusion ; le retard a son propre filtre.
		foreach ( [ 'litespeed_optm_js_exc', 'litespeed_optm_js_defer_exc' ] as $hook ) {
			$excludes = [];
			foreach ( $g2rd_filter_store[ $hook ] ?? [] as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$excludes = $callback( $excludes );
				}
			}
			self::assertContains( 'micro-interactions.js', $excludes, $hook );
		}
	}

	public function test_style_css_does_not_redefine_scroll_animation(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/style.css' );

		self::assertStringNotContainsString( '.scroll-animation', $css );
	}
}
