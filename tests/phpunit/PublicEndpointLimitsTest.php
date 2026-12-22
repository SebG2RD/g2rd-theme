<?php
declare(strict_types=1);

namespace {
    if (!defined('HOUR_IN_SECONDS')) {
        define('HOUR_IN_SECONDS', 3600);
    }
    if (!function_exists('get_locale')) {
        function get_locale() {
            return 'fr_FR';
        }
    }
}

namespace G2RD\Tests {

    use G2RD\GoogleReviews;
    use G2RD\LicenseServer;
    use PHPUnit\Framework\TestCase;

    /**
     * Limites des endpoints REST publics : licences (IP non falsifiable) et avis Google
     * (appels sortants facturés et copies permanentes bornés).
     */
    final class PublicEndpointLimitsTest extends TestCase
    {
        private const PLACE = 'ChIJN1t_tDeuEmsRUsoyG83frY4';

        protected function setUp(): void
        {
            global $g2rd_transient_store, $g2rd_option_store, $g2rd_wp_remote_get_return;
            $g2rd_transient_store = [];
            $g2rd_option_store    = ['g2rd_google_maps_api_key' => 'cle-de-test'];
            $g2rd_wp_remote_get_return = [
                'body' => (string) json_encode([
                    'status' => 'OK',
                    'result' => [
                        'name'               => 'Agence',
                        'rating'             => 4.8,
                        'user_ratings_total' => 12,
                        'url'                => 'https://example.test/place',
                        'reviews'            => [['author_name' => 'A', 'rating' => 5, 'text' => 'Top']],
                    ],
                ]),
            ];
            remove_all_filters();
            $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
            unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        }

        protected function tearDown(): void
        {
            global $g2rd_wp_remote_get_return;
            $g2rd_wp_remote_get_return = null;
            remove_all_filters();
            unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
        }

        // ── Licences ─────────────────────────────────────────────────────────

        private function licenseCall(string $method): mixed
        {
            return (fn() => $this->$method())->call(new LicenseServer());
        }

        public function test_license_rate_limit_ignores_spoofed_forwarded_header(): void
        {
            for ($i = 1; $i <= 10; $i++) {
                // Un client malveillant change d'en-tête à chaque requête.
                $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.' . $i;
                $this->assertTrue($this->licenseCall('check_rate_limit'), "requête $i autorisée");
            }

            $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.99';
            $this->assertFalse($this->licenseCall('check_rate_limit'), 'la 11e requête de la même IP est refusée');
        }

        public function test_license_rate_limit_is_per_remote_addr(): void
        {
            for ($i = 0; $i < 10; $i++) {
                $this->licenseCall('check_rate_limit');
            }
            $_SERVER['REMOTE_ADDR'] = '203.0.113.8';

            $this->assertTrue($this->licenseCall('check_rate_limit'), 'une autre IP garde son propre budget');
        }

        public function test_license_client_ip_filter_and_validation(): void
        {
            $this->assertSame('203.0.113.7', $this->licenseCall('client_ip'));

            add_filter('g2rd_client_ip', static fn() => '192.0.2.50');
            $this->assertSame('192.0.2.50', $this->licenseCall('client_ip'));

            remove_all_filters();
            add_filter('g2rd_client_ip', static fn() => 'pas-une-ip');
            $this->assertSame('unknown', $this->licenseCall('client_ip'), 'valeur invalide rejetée');
        }

        // ── Avis Google ──────────────────────────────────────────────────────

        private function reviews(string $place_id): mixed
        {
            $request = new class($place_id) extends \WP_REST_Request {
                public function __construct(private string $place_id)
                {
                }

                public function get_param($key)
                {
                    return ['place_id' => $this->place_id, 'min_rating' => 1, 'max' => 5][$key] ?? null;
                }
            };

            return GoogleReviews::get_reviews($request);
        }

        private function placeId(int $n): string
        {
            return 'ChIJ' . str_pad((string) $n, 20, 'x', STR_PAD_LEFT);
        }

        public function test_place_id_format_rejects_garbage(): void
        {
            $pattern = (new \ReflectionClassConstant(GoogleReviews::class, 'PLACE_ID_PATTERN'))->getValue();

            $this->assertSame(1, preg_match($pattern, self::PLACE));
            foreach (['', 'court', 'avec espace 12345', '<script>alert(1)</script>', str_repeat('a', 201), "ChIJ\nabcdefghij"] as $bad) {
                $this->assertSame(0, preg_match($pattern, $bad), 'refusé : ' . substr($bad, 0, 20));
            }
        }

        public function test_upstream_calls_are_capped_per_ip(): void
        {
            for ($i = 1; $i <= 10; $i++) {
                $this->assertInstanceOf(\WP_REST_Response::class, $this->reviews($this->placeId($i)));
            }

            $blocked = $this->reviews($this->placeId(11));
            $this->assertInstanceOf(\WP_Error::class, $blocked);
            $this->assertSame('rate_limited', $blocked->get_error_code());
        }

        public function test_cached_reviews_do_not_consume_budget(): void
        {
            $this->reviews(self::PLACE);                      // 1 appel sortant, mis en cache
            for ($i = 1; $i <= 9; $i++) {
                $this->reviews($this->placeId($i));           // total : 10
            }

            $this->assertInstanceOf(\WP_Error::class, $this->reviews($this->placeId(11)));
            $this->assertInstanceOf(\WP_REST_Response::class, $this->reviews(self::PLACE), 'servi par le cache');
        }

        public function test_stale_copy_is_served_when_budget_is_exhausted(): void
        {
            global $g2rd_option_store, $g2rd_transient_store;

            $this->reviews(self::PLACE);
            // Cache frais expiré, copie permanente conservée ; budget IP épuisé.
            $g2rd_transient_store = ['g2rd_gr_budget_' . md5('203.0.113.7') => 10];

            $this->assertNotEmpty($g2rd_option_store['g2rd_gr_stale_' . md5(self::PLACE)]);
            $this->assertInstanceOf(\WP_REST_Response::class, $this->reviews(self::PLACE));
        }

        public function test_stale_copies_are_bounded(): void
        {
            global $g2rd_option_store;

            // Une IP différente par appel : seul le plafond de copies permanentes est testé.
            for ($i = 1; $i <= 51; $i++) {
                $_SERVER['REMOTE_ADDR'] = '198.51.100.' . $i;
                $this->reviews($this->placeId($i));
            }

            $this->assertCount(50, $g2rd_option_store['g2rd_gr_stale_keys']);
            $this->assertArrayNotHasKey('g2rd_gr_stale_' . md5($this->placeId(1)), $g2rd_option_store, 'la plus ancienne est supprimée');
            $this->assertArrayHasKey('g2rd_gr_stale_' . md5($this->placeId(51)), $g2rd_option_store);
        }

        public function test_clear_cache_forgets_the_stale_copy(): void
        {
            global $g2rd_option_store;

            $this->reviews(self::PLACE);
            $request = new class(self::PLACE) extends \WP_REST_Request {
                public function __construct(private string $place_id)
                {
                }

                public function get_param($key)
                {
                    return $this->place_id;
                }
            };
            GoogleReviews::clear_cache($request);

            $this->assertArrayNotHasKey('g2rd_gr_stale_' . md5(self::PLACE), $g2rd_option_store);
            $this->assertSame([], $g2rd_option_store['g2rd_gr_stale_keys']);
        }
    }
}
