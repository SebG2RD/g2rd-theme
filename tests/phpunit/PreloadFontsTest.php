<?php
declare(strict_types=1);

namespace {
    // Stubs des styles globaux : alimentés par $GLOBALS['g2rd_test_global'] (styles + settings).
    if (!function_exists('wp_get_global_styles')) {
        function wp_get_global_styles($path = []) {
            $node = $GLOBALS['g2rd_test_global']['styles'] ?? [];
            foreach ($path as $key) {
                $node = $node[ $key ] ?? null;
            }
            return $node;
        }
    }
    if (!function_exists('wp_get_global_settings')) {
        function wp_get_global_settings($path = []) {
            $node = $GLOBALS['g2rd_test_global']['settings'] ?? [];
            foreach ($path as $key) {
                $node = $node[ $key ] ?? null;
            }
            return $node;
        }
    }
    if (!function_exists('get_theme_file_uri')) {
        function get_theme_file_uri($file = '') {
            return 'https://example.test/wp-content/themes/g2rd/' . ltrim($file, '/');
        }
    }
}

namespace G2RD\Tests {

    use G2RD\ThemeSetup;
    use PHPUnit\Framework\TestCase;

    /**
     * Préchargement des polices : seules celles du style actif (texte + h1/titres).
     */
    final class PreloadFontsTest extends TestCase
    {
        protected function tearDown(): void
        {
            unset($GLOBALS['g2rd_test_global']);
        }

        /** @return string[] */
        private function preloadUrls(string $styles_file, string $settings_file): array
        {
            $root      = dirname(__DIR__, 2);
            $styles    = json_decode((string) file_get_contents($root . '/' . $styles_file), true);
            $settings  = json_decode((string) file_get_contents($root . '/' . $settings_file), true);
            $GLOBALS['g2rd_test_global'] = [
                'styles'   => $styles['styles'] ?? [],
                // WordPress range les préréglages par origine.
                'settings' => ['typography' => ['fontFamilies' => ['theme' => $settings['settings']['typography']['fontFamilies'] ?? []]]],
            ];
            // Méthode privée appelée dans la portée de l'objet.
            return (fn() => $this->getPreloadFontUrls())->call(new ThemeSetup());
        }

        /** Style par défaut : texte en Inter, h1 en Plus Jakarta Sans (réglé sur h1, pas sur `heading`). */
        public function testDefaultStylePreloadsBodyAndH1Fonts(): void
        {
            $urls = $this->preloadUrls('theme-styles.json', 'theme-settings.json');

            self::assertSame([
                'https://example.test/wp-content/themes/g2rd/assets/fonts/Inter_28pt-Regular.woff2',
                'https://example.test/wp-content/themes/g2rd/assets/fonts/PlusJakartaSans-Regular.woff2',
            ], $urls);
        }

        /**
         * Bela Vista (Poppins servie par Google Fonts) : ni Inter ni Plus Jakarta Sans
         * inutiles, et aucune police distante préchargée.
         */
        public function testVariationWithRemoteFontsPreloadsNothing(): void
        {
            self::assertSame([], $this->preloadUrls('styles/bela-vista.json', 'styles/bela-vista.json'));
        }
    }
}
