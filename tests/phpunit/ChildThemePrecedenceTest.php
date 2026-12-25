<?php
declare(strict_types=1);

namespace {
    if (!function_exists('is_child_theme')) {
        function is_child_theme() {
            return !empty($GLOBALS['g2rd_child_dir']);
        }
    }
    if (!function_exists('get_stylesheet_directory')) {
        function get_stylesheet_directory() {
            return $GLOBALS['g2rd_child_dir'] ?? '';
        }
    }
    if (!function_exists('get_file_data')) {
        function get_file_data($file, $headers) {
            preg_match('/Slug:\s*(\S+)/', (string) file_get_contents($file), $m);
            return ['slug' => $m[1] ?? ''];
        }
    }
}

namespace G2RD\Tests {

    use G2RD\BlockEditorAutoload;
    use G2RD\BlockPatterns;
    use PHPUnit\Framework\TestCase;

    /**
     * Le thème enfant doit passer après le parent.
     */
    final class ChildThemePrecedenceTest extends TestCase
    {
        protected function tearDown(): void
        {
            unset($GLOBALS['g2rd_child_dir']);
            remove_all_filters();
        }

        public function test_theme_json_is_composed_before_default_priority_child_filters(): void
        {
            global $g2rd_filter_store;
            remove_all_filters();

            (new BlockEditorAutoload())->register_hooks();

            $this->assertLessThan(10, array_key_first($g2rd_filter_store['wp_theme_json_data_theme']));
        }

        public function test_child_pattern_slugs_are_collected(): void
        {
            $dir = sys_get_temp_dir() . '/g2rd-child-' . uniqid();
            mkdir($dir . '/patterns', 0777, true);
            file_put_contents($dir . '/patterns/hero.php', "<?php\n/**\n * Slug: G2RD-theme/section-hero\n */\n");
            $GLOBALS['g2rd_child_dir'] = $dir;

            $slugs = (fn() => $this->childPatternSlugs())->call(new BlockPatterns());

            unlink($dir . '/patterns/hero.php');
            rmdir($dir . '/patterns');
            rmdir($dir);
            $this->assertSame(['G2RD-theme/section-hero'], $slugs);
        }
    }
}
