<?php
declare(strict_types=1);

namespace G2RD\Tests {

    use G2RD\GoogleReviews;
    use PHPUnit\Framework\TestCase;

    /**
     * Les avis en cache doivent être lisibles sans JavaScript.
     */
    final class GoogleReviewsRenderTest extends TestCase
    {
        private const HTML = '<div class="g2rd-testimonial--google" aria-busy="true"><div class="g2rd-testimonial__google-header is-skeleton" aria-hidden="true"></div><div class="g2rd-testimonial__card is-skeleton" aria-hidden="true"></div></div>';

        private const BLOCK = ['attrs' => ['googleMode' => true, 'googlePlaceId' => 'ChIJtest12345']];

        protected function setUp(): void
        {
            global $g2rd_transient_store, $g2rd_option_store;
            $g2rd_transient_store = [];
            $g2rd_option_store    = [];
        }

        public function test_without_cache_the_block_is_unchanged(): void
        {
            $this->assertSame(self::HTML, GoogleReviews::render_cached_reviews(self::HTML, self::BLOCK));
        }

        public function test_cached_reviews_replace_skeletons_and_are_escaped(): void
        {
            global $g2rd_option_store;
            $g2rd_option_store['g2rd_gr_stale_' . md5('ChIJtest12345')] = [
                'overall_rating' => 5,
                'total_ratings'  => 14,
                'reviews'        => [
                    ['author' => 'Alice', 'rating' => 5, 'text' => '<script>x</script> Parfait'],
                    ['author' => 'Bob', 'rating' => 2, 'text' => 'Sous le seuil'],
                ],
            ];

            $html = GoogleReviews::render_cached_reviews(self::HTML, self::BLOCK);

            $this->assertStringContainsString('14 avis', $html);
            $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt; Parfait', $html);
            $this->assertStringNotContainsString('Sous le seuil', $html);
            $this->assertStringNotContainsString('is-skeleton', $html);
            $this->assertStringNotContainsString('aria-busy', $html);
            $this->assertStringEndsWith('</blockquote></div>', $html);
        }
    }
}
