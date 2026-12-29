<?php
declare(strict_types=1);

/**
 * Bootstrap PHPUnit pour le thème G2RD.
 */

$autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
if (file_exists($autoload)) {
    // phpcs:ignore WordPress.Files.IncludingFile.NoFileExtension, PHPCS_SecurityAudit.Misc.IncludeMismatch.ErrMiscIncludeMismatchNoExt -- Chemin construit par concaténation littérale ligne 8, l'extension .php est bien présente ; les sniffs ne la voient pas à travers l'affectation.
    require_once $autoload;
}

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__, 2) . '/');
}

// Version du thème parent (définie par functions.php, non chargé ici) — même valeur
// que le stub wp_get_theme()->get() plus bas.
if (!defined('G2RD_THEME_VERSION')) {
    define('G2RD_THEME_VERSION', '1.14.0');
}

// WordPress constants required by MCP classes.
if (!defined('AUTH_KEY')) {
    define('AUTH_KEY', 'g2rd_phpunit_auth_key_not_for_production_xYzAbCdEfGhIjKlMnOpQrStUvWxYz01');
}

// WordPress function stubs for MCP unit tests (no WP core loaded).
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, $options = 0, $depth = 512) {
        return json_encode($data, $options, $depth);
    }
}
if (!function_exists('wp_doing_cron')) {
    function wp_doing_cron() {
        return false;
    }
}
if (!function_exists('absint')) {
    function absint($maybeint) {
        return abs((int) $maybeint);
    }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str) {
        return trim((string) $str);
    }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key) {
        return strtolower(preg_replace('/[^a-z0-9_\-\/]/', '', strtolower((string) $key)));
    }
}
global $g2rd_option_store;
$g2rd_option_store = ['admin_email' => 'admin@example.com'];

if (!function_exists('get_option')) {
    function get_option($option, $default = false) {
        global $g2rd_option_store;
        return $g2rd_option_store[$option] ?? $default;
    }
}
if (!function_exists('update_option')) {
    function update_option($option, $value, $autoload = null) {
        // Persist for real: McpPluginSettings relies on read-modify-write
        // semantics, and a no-op stub would make sibling-key tests vacuous.
        global $g2rd_option_store;
        $g2rd_option_store[$option] = $value;
        return true;
    }
}
if (!class_exists('WP_User')) {
    class WP_User {
        public $ID = 0;
        public $display_name = '';
        public $user_login = '';
        public $user_email = '';
        public $roles = [];
        public $user_registered = '';
        public $user_pass = '';

        /** Capability check driven by the $g2rd_user_can global, like current_user_can(). */
        public function has_cap($capability, ...$args): bool {
            global $g2rd_user_can;
            return (bool) $g2rd_user_can;
        }
    }
}
if (!function_exists('get_post_types')) {
    // Honours $output: WordPress returns WP_Post_Type objects for 'objects', and
    // McpAbilities reads ->publicly_queryable on them. Returning strings in both
    // cases made the readable-types list silently empty.
    function get_post_types($args = [], $output = 'names', $operator = 'and') {
        $slugs = ['post', 'page', 'portfolio'];

        if ('objects' !== $output) {
            return array_combine($slugs, $slugs);
        }

        $objects = [];
        foreach ($slugs as $slug) {
            $o                     = new stdClass();
            $o->name               = $slug;
            $o->public             = true;
            $o->publicly_queryable = true;
            $o->show_in_rest       = true;
            $o->hierarchical       = ('page' === $slug);
            $o->labels             = (object) ['name' => ucfirst($slug)];
            $objects[$slug]        = $o;
        }

        return $objects;
    }
}
if (!function_exists('post_type_exists')) {
    // Mirrors the get_post_types() stub above: McpConfirmationQueue validates the
    // post type before wp_insert_post(), so this must agree with it.
    function post_type_exists($post_type) {
        return in_array((string) $post_type, ['post', 'page', 'portfolio'], true);
    }
}
if (!function_exists('taxonomy_exists')) {
    function taxonomy_exists($taxonomy) {
        return in_array((string) $taxonomy, ['category', 'post_tag'], true);
    }
}
if (!function_exists('flush_rewrite_rules')) {
    function flush_rewrite_rules($hard = true) {
        return null;
    }
}
if (!function_exists('wp_cache_flush')) {
    function wp_cache_flush() {
        return true;
    }
}
if (!function_exists('has_action')) {
    function has_action($hook_name, $callback = false) {
        return false;
    }
}
if (!function_exists('do_action')) {
    function do_action($hook_name, ...$arg) {
        return null;
    }
}
if (!function_exists('current_time')) {
    function current_time($type = 'mysql', $gmt = false) {
        return ($type === 'timestamp') ? time() : ($GLOBALS['g2rd_current_time'] ?? gmdate('Y-m-d H:i:s'));
    }
}
if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}
if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}
if (!defined('OBJECT')) {
    define('OBJECT', 'OBJECT');
}

// WordPress hook stubs (no-ops for unit testing).
if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { return true; }
}
// Filtres : registre en mémoire, contrairement aux actions restées no-op.
// McpAbilities expose le point d'extension g2rd_mcp_abilities ; un stub qui
// jetterait le callback rendrait tout test du filtre vide de sens.
global $g2rd_filter_store;
$g2rd_filter_store = [];

if (!function_exists('add_filter')) {
    function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
        global $g2rd_filter_store;
        $g2rd_filter_store[$hook][(int) $priority][] = $callback;
        ksort($g2rd_filter_store[$hook]);
        return true;
    }
}
if (!function_exists('remove_all_filters')) {
    /** Isolation entre tests : à appeler dans setUp()/tearDown(). */
    function remove_all_filters($hook = null, $priority = false) {
        global $g2rd_filter_store;
        if (null === $hook) {
            $g2rd_filter_store = [];
        } else {
            unset($g2rd_filter_store[$hook]);
        }
        return true;
    }
}
if (!function_exists('user_can')) {
    function user_can($user, $capability, ...$args): bool { return true; }
}
if (!function_exists('wp_get_object_terms')) {
    function wp_get_object_terms($object_ids, $taxonomies, $args = []) { return []; }
}
if (!function_exists('wp_generate_uuid4')) {
    function wp_generate_uuid4() { return bin2hex(random_bytes(16)); }
}
if (!function_exists('wp_schedule_single_event')) {
    function wp_schedule_single_event($timestamp, $hook, $args = []) { return true; }
}
if (!function_exists('register_rest_route')) {
    function register_rest_route($namespace, $route, $args = [], $override = false) { return true; }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($value) {
        // Comme stripslashes_deep() : seules les chaînes perdent une barre oblique.
        if (is_array($value)) {
            return array_map('wp_unslash', $value);
        }
        return is_string($value) ? stripslashes($value) : $value;
    }
}

// WordPress REST API stubs.
if (!class_exists('WP_REST_Server')) {
    class WP_REST_Server {
        const CREATABLE  = 'POST';
        const READABLE   = 'GET';
        const EDITABLE   = 'PUT, PATCH';
        const DELETABLE  = 'DELETE';
        const ALLMETHODS = 'GET, POST, PUT, PATCH, DELETE';
    }
}
if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request {
        private array $headers = [];
        private ?array $json_params = null;

        public function get_header(string $key): ?string {
            return $this->headers[strtolower($key)] ?? null;
        }
        public function get_json_params(): ?array {
            return $this->json_params;
        }
        private string $body = '';
        public function get_body(): string {
            return $this->body;
        }
        public function set_body(string $body): void {
            $this->body = $body;
        }
        public function set_header(string $key, string $value): void {
            $this->headers[strtolower($key)] = $value;
        }
        public function set_json_params(array $params): void {
            $this->json_params = $params;
        }
        private array $params = [];

        public function __construct(string $method = '', string $route = '') {
        }
        public function set_param(string $key, $value): void {
            $this->params[$key] = $value;
        }
        public function get_param(string $key) {
            return $this->params[$key] ?? null;
        }
    }
}
if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response {
        public mixed $data;
        public int $status;
        public function __construct(mixed $data = null, int $status = 200) {
            $this->data   = $data;
            $this->status = $status;
        }
        /** @var array<string, string> */
        public array $headers = [];
        public function header(string $key, string $value): void {
            $this->headers[$key] = $value;
        }
    }
}

// Transport : HTTPS et environnement contrôlés par les tests.
if (!function_exists('is_ssl')) {
    function is_ssl(): bool {
        return (bool) ($GLOBALS['g2rd_is_ssl'] ?? true);
    }
}
if (!function_exists('wp_get_environment_type')) {
    function wp_get_environment_type(): string {
        return $GLOBALS['g2rd_environment'] ?? 'production';
    }
}
if (!function_exists('site_url')) {
    function site_url(string $path = ''): string {
        return 'https://example.test/wp' . $path;
    }
}

if (!function_exists('wp_register_ability')) {
    function wp_register_ability(string $name, array $args): void {
        $GLOBALS['g2rd_registered_abilities'][$name] = $args;
    }
}

// WordPress post stubs for McpAbilities tests.
if (!class_exists('WP_Post')) {
    class WP_Post {
        public int    $ID               = 0;
        public string $post_title       = '';
        public string $post_name        = '';
        public string $post_password    = '';
        public string $post_status      = 'publish';
        public string $post_date_gmt    = '';
        public string $post_modified_gmt = '';
        public string $post_content     = '';
        public string $post_excerpt     = '';
        public string $post_type        = 'post';
        public int    $post_author      = 1;
        public int    $post_parent      = 0;
    }
}

// In-memory post store.
global $g2rd_post_store;
$g2rd_post_store = [];
if (!function_exists('get_post')) {
    function get_post($post_id = null, $output = OBJECT, $filter = 'raw') {
        global $g2rd_post_store;
        return $g2rd_post_store[(int) $post_id] ?? null;
    }
}

// In-memory WP_Query store (controlled per test via global).
global $g2rd_query_store;
$g2rd_query_store = ['posts' => [], 'found_posts' => 0, 'max_num_pages' => 1];
if (!class_exists('WP_Query')) {
    class WP_Query {
        public array $posts        = [];
        public int   $found_posts  = 0;
        public int   $max_num_pages = 0;

        public function __construct(array $args = []) {
            global $g2rd_query_store;
            $this->posts         = $g2rd_query_store['posts']         ?? [];
            $this->found_posts   = $g2rd_query_store['found_posts']   ?? 0;
            $this->max_num_pages = $g2rd_query_store['max_num_pages'] ?? 1;
        }
    }
}

// Post type object store — pre-populated for standard types.
global $g2rd_post_type_store;
$post_stub = (object) ['publicly_queryable' => true, 'public' => true];
$g2rd_post_type_store = ['post' => $post_stub, 'page' => $post_stub];
if (!function_exists('get_post_type_object')) {
    function get_post_type_object($post_type) {
        global $g2rd_post_type_store;
        return $g2rd_post_type_store[$post_type] ?? null;
    }
}

// WordPress template tag stubs.
if (!function_exists('get_the_title')) {
    function get_the_title($post = null) {
        if (is_object($post) && isset($post->post_title)) return $post->post_title;
        $p = get_post((int) $post);
        return $p ? $p->post_title : '';
    }
}
if (!function_exists('get_the_excerpt')) {
    function get_the_excerpt($post = null) {
        if (is_object($post) && isset($post->post_excerpt)) return $post->post_excerpt;
        return '';
    }
}
if (!function_exists('get_permalink')) {
    function get_permalink($post = 0) {
        $id = is_object($post) ? $post->ID : (int) $post;
        return "https://example.com/?p={$id}";
    }
}
if (!function_exists('get_userdata')) {
    function get_userdata($user_id) {
        // Returns a WP_User stub: McpAbilities::check_admin_cap() gates on
        // `instanceof WP_User`, so a plain stdClass would fail every
        // capability-protected read tool regardless of $g2rd_user_can.
        $u               = new WP_User();
        $u->ID           = (int) $user_id;
        $u->display_name = "User {$user_id}";
        $u->user_login   = "user{$user_id}";
        $u->user_email   = "user{$user_id}@example.com";
        return $u;
    }
}
if (!function_exists('get_bloginfo')) {
    function get_bloginfo($show = '') {
        $data = [
            'name'        => 'Test Site',
            'description' => 'Just another WordPress site',
            'url'         => 'https://example.com',
            'language'    => 'en-US',
        ];
        return $data[$show] ?? '';
    }
}
if (!function_exists('wp_timezone_string')) {
    function wp_timezone_string() { return 'UTC'; }
}
if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags($string, $remove_breaks = false) {
        return strip_tags((string) $string);
    }
}

// $wp_version global for exec_get_site_info.
global $wp_version;
$wp_version = '6.5.0-test';

// ── SP-3 stubs ────────────────────────────────────────────────────────────────

// WP_Error class + is_wp_error().
if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        public function __construct(string $code = '', string $message = '', $data = '') {
            $this->code    = $code;
            $this->message = $message;
        }
        public function get_error_message(string $code = ''): string {
            return $this->message;
        }
        public function get_error_code(): string {
            return $this->code;
        }
    }
}
if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool {
        return ($thing instanceof WP_Error);
    }
}

// Current-user simulation (controlled per test via $g2rd_current_user_id).
global $g2rd_current_user_id;
$g2rd_current_user_id = 0;

if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int {
        global $g2rd_current_user_id;
        return (int) $g2rd_current_user_id;
    }
}
if (!function_exists('wp_set_current_user')) {
    function wp_set_current_user($id) {
        global $g2rd_current_user_id;
        $g2rd_current_user_id = (int) $id;
        return new stdClass();
    }
}

// Capability check (controlled per test via $g2rd_user_can).
global $g2rd_user_can;
$g2rd_user_can = true;

if (!function_exists('current_user_can')) {
    function current_user_can($capability, ...$args): bool {
        global $g2rd_user_can;
        return (bool) $g2rd_user_can;
    }
}

// In-memory wp_insert_post / wp_update_post (use $g2rd_post_store).
global $g2rd_wp_insert_post_result;
$g2rd_wp_insert_post_result = null; // null = auto-generate ID

// wp_slash / map_deep (wp_unslash est défini plus haut) : comme WordPress, wp_insert_post(),
// wp_update_post() et update_post_meta() retirent une barre oblique aux données
// reçues. Les doublures ci-dessous font de même, pour que les tests détectent
// un appel qui oublierait wp_slash() (attributs de blocs \u002d abîmés).
if (!function_exists('map_deep')) {
    function map_deep($value, $callback) {
        if (is_array($value)) {
            foreach ($value as $index => $item) {
                $value[$index] = map_deep($item, $callback);
            }
            return $value;
        }
        return call_user_func($callback, $value);
    }
}
if (!function_exists('wp_slash')) {
    function wp_slash($value) {
        return map_deep($value, static function ($v) { return is_string($v) ? addslashes($v) : $v; });
    }
}

if (!function_exists('wp_insert_post')) {
    function wp_insert_post(array $postarr, bool $wp_error = false) {
        global $g2rd_wp_insert_post_result, $g2rd_post_store;
        $postarr = wp_unslash($postarr);
        if (null !== $g2rd_wp_insert_post_result) {
            return $g2rd_wp_insert_post_result;
        }
        $id            = count($g2rd_post_store) + 100;
        $post          = new WP_Post();
        $post->ID      = $id;
        $post->post_title   = $postarr['post_title']   ?? '';
        $post->post_content = $postarr['post_content'] ?? '';
        $post->post_status  = $postarr['post_status']  ?? 'draft';
        $post->post_type    = $postarr['post_type']    ?? 'post';
        $post->post_excerpt = $postarr['post_excerpt'] ?? '';
        $g2rd_post_store[$id] = $post;
        return $id;
    }
}

global $g2rd_wp_update_post_result;
$g2rd_wp_update_post_result = null; // null = auto (return ID from store)

if (!function_exists('wp_update_post')) {
    function wp_update_post(array $postarr, bool $wp_error = false) {
        global $g2rd_wp_update_post_result, $g2rd_post_store;
        $postarr = wp_unslash($postarr);
        if (null !== $g2rd_wp_update_post_result) {
            return $g2rd_wp_update_post_result;
        }
        $id = (int) ($postarr['ID'] ?? 0);
        if (!isset($g2rd_post_store[$id])) {
            return $wp_error ? new WP_Error('invalid_post', 'Post not found') : 0;
        }
        $post = $g2rd_post_store[$id];
        if (isset($postarr['post_title']))   $post->post_title   = $postarr['post_title'];
        if (isset($postarr['post_content'])) $post->post_content = $postarr['post_content'];
        if (isset($postarr['post_excerpt'])) $post->post_excerpt = $postarr['post_excerpt'];
        // post_status appliqué comme le fait WordPress : sans cela, un test de
        // fuite de statut entre opérations d'un lot ne prouverait rien.
        if (isset($postarr['post_status']))  $post->post_status  = $postarr['post_status'];
        $g2rd_post_store[$id] = $post;
        return $id;
    }
}

// wp_mail spy (records calls, controlled per test via $g2rd_wp_mail_log).
global $g2rd_wp_mail_log;
$g2rd_wp_mail_log = [];

if (!function_exists('wp_mail')) {
    function wp_mail($to, $subject, $message, $headers = '', $attachments = []): bool {
        global $g2rd_wp_mail_log;
        $g2rd_wp_mail_log[] = compact('to', 'subject', 'message');
        return true;
    }
}

// URL helpers.
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string {
        return 'https://example.com/wp-admin/' . ltrim($path, '/');
    }
}
if (!function_exists('add_query_arg')) {
    function add_query_arg($args, string $url = ''): string {
        if (is_array($args) && '' !== $url) {
            $sep = (strpos($url, '?') !== false) ? '&' : '?';
            return $url . $sep . http_build_query($args);
        }
        return $url;
    }
}

// Sanitization helpers missing from SP-2 stubs.
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($str): string {
        return trim((string) $str);
    }
}
if (!function_exists('wp_kses_post')) {
    function wp_kses_post($data): string {
        return (string) $data;
    }
}

if (!function_exists('number_format_i18n')) {
    function number_format_i18n($number, $decimals = 0): string {
        return number_format((float) $number, (int) $decimals);
    }
}

// i18n stub.
if (!function_exists('__')) {
    function __(string $text, string $domain = 'default'): string {
        return $text;
    }
}

// $wpdb stub — controllable per test via globals.
global $g2rd_wpdb_get_row_return, $g2rd_wpdb_insert_return, $g2rd_wpdb_update_return, $g2rd_wpdb_query_return;
$g2rd_wpdb_get_row_return  = null;
$g2rd_wpdb_insert_return   = true;  // truthy = success
$g2rd_wpdb_update_return   = 1;     // rows affected
$g2rd_wpdb_query_return    = 0;     // rows affected

class G2rdWpdbStub {
    public int    $insert_id  = 0;
    public array  $inserts    = [];
    public array  $updates    = [];
    public string $prefix     = 'wp_';
    public string $last_error = '';
    private int   $auto_id    = 1;

    /**
     * Byte ceiling simulated for the arguments_enc column, or null for LONGTEXT.
     *
     * Mirrors real wpdb behaviour: process_fields() REFUSES a write whose value
     * strip_invalid_text() had to truncate, so an oversized payload returns
     * false rather than being silently stored truncated.
     */
    public ?int $max_arguments_enc_bytes = null;

    public function insert(string $table, array $data, $format = null) {
        global $g2rd_wpdb_insert_return;

        if (
            null !== $this->max_arguments_enc_bytes
            && isset($data['arguments_enc'])
            && strlen((string) $data['arguments_enc']) > $this->max_arguments_enc_bytes
        ) {
            return false;
        }

        if ($g2rd_wpdb_insert_return) {
            $this->insert_id = $this->auto_id++;
            $this->inserts[] = ['table' => $table, 'data' => $data];
            return 1;
        }
        return false;
    }

    public function get_row($query, $output = OBJECT) {
        global $g2rd_wpdb_get_row_return;
        return $g2rd_wpdb_get_row_return;
    }

    public function update(string $table, array $data, array $where, $format = null, $where_format = null) {
        global $g2rd_wpdb_update_return;
        $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
        return $g2rd_wpdb_update_return;
    }

    public array $queries = [];

    public function get_var($query) {
        // Verrous nommés MySQL : toujours obtenus.
        if (str_contains((string) $query, '_LOCK(')) {
            return 1;
        }
        return null;
    }

    public function get_results($query, $output = OBJECT) {
        return $GLOBALS['g2rd_wpdb_get_results_return'] ?? [];
    }

    public function query(string $query) {
        global $g2rd_wpdb_query_return;
        $this->queries[] = $query;
        // Comme wpdb : une requête INSERT remplace insert_id (0 sans colonne auto-incrémentée).
        if (str_starts_with($query, 'INSERT')) {
            $this->insert_id = 0;
        }
        return $g2rd_wpdb_query_return;
    }

    // Simple prepare: replaces %s/%d with quoted placeholders.
    public function prepare(string $query, ...$args): string {
        $i = 0;
        return preg_replace_callback(
            '/%[sd]/',
            static function($m) use ($args, &$i) { return "'" . addslashes((string) ($args[$i++] ?? '')) . "'"; },
            $query
        );
    }

    public function get_charset_collate(): string {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }
}

global $wpdb;
$wpdb = new G2rdWpdbStub();

// In-memory transient store for rate-limiter tests.
global $g2rd_transient_store;
$g2rd_transient_store = [];

if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = '') {
        return true;
    }
}
if (!function_exists('get_transient')) {
    function get_transient($transient) {
        global $g2rd_transient_store;
        return $g2rd_transient_store[$transient] ?? false;
    }
}
if (!function_exists('set_transient')) {
    function set_transient($transient, $value, $expiration = 0) {
        global $g2rd_transient_store;
        $g2rd_transient_store[$transient] = $value;
        return true;
    }
}
if (!function_exists('delete_transient')) {
    function delete_transient($transient) {
        global $g2rd_transient_store;
        unset($g2rd_transient_store[$transient]);
        return true;
    }
}

// ── Stubs FseSync : get_posts enregistre ses requêtes, wp_delete_post ses suppressions ─

global $g2rd_get_posts_calls, $g2rd_get_posts_result, $g2rd_deleted_posts;
$g2rd_get_posts_calls  = [];
$g2rd_get_posts_result = [];
$g2rd_deleted_posts    = [];

if (!function_exists('get_posts')) {
    function get_posts($args = null) {
        global $g2rd_get_posts_calls, $g2rd_get_posts_result;
        $g2rd_get_posts_calls[] = $args;
        return $g2rd_get_posts_result;
    }
}
if (!function_exists('wp_delete_post')) {
    function wp_delete_post($postid = 0, $force_delete = false) {
        global $g2rd_deleted_posts;
        $g2rd_deleted_posts[] = $postid;
        return true;
    }
}
if (!function_exists('wp_clean_themes_cache')) {
    function wp_clean_themes_cache($clear_update_cache = true) {
    }
}
if (!function_exists('get_stylesheet')) {
    function get_stylesheet() {
        return 'g2rd-theme';
    }
}

// ── Stubs licensing (LicenseManager + GitHubUpdater) ─────────────────────────

if (!function_exists('home_url')) {
    function home_url(string $path = ''): string {
        return 'https://example.test' . $path;
    }
}
if (!function_exists('delete_option')) {
    function delete_option(string $option): bool {
        global $g2rd_option_store;
        unset($g2rd_option_store[$option]);
        return true;
    }
}
if (!function_exists('wp_next_scheduled')) {
    function wp_next_scheduled(string $hook, array $args = []): int|false {
        return false;
    }
}
if (!function_exists('wp_schedule_event')) {
    function wp_schedule_event(int $timestamp, string $recurrence, string $hook, array $args = []): bool {
        return true;
    }
}
if (!function_exists('get_template_directory')) {
    function get_template_directory(): string {
        return $GLOBALS['g2rd_template_dir'] ?? '/var/www/html/wp-content/themes/g2rd-theme';
    }
}
if (!function_exists('wp_get_theme')) {
    function wp_get_theme(string $slug = ''): object {
        return new class {
            public function get(string $field): string { return '1.14.0'; }
        };
    }
}
if (!function_exists('self_admin_url')) {
    function self_admin_url(string $path = ''): string {
        return 'https://example.test/wp-admin/' . ltrim($path, '/');
    }
}
if (!function_exists('get_site_transient')) {
    function get_site_transient(string $transient): mixed {
        return false;
    }
}
if (!function_exists('esc_html')) {
    function esc_html(string $text): string {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain = 'default'): string {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('is_admin')) {
    // Le front est le contexte par défaut des tests ; un test qui a besoin de
    // l'admin bascule $GLOBALS['g2rd_test_is_admin'].
    function is_admin(): bool {
        return (bool) ($GLOBALS['g2rd_test_is_admin'] ?? false);
    }
}
if (!function_exists('esc_attr')) {
    function esc_attr(string $text): string {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('trailingslashit')) {
    function trailingslashit(string $string): string {
        return rtrim($string, '/\\') . '/';
    }
}
if (!function_exists('untrailingslashit')) {
    function untrailingslashit(string $string): string {
        return rtrim($string, '/\\');
    }
}
if (!function_exists('esc_url')) {
    function esc_url(string $url): string {
        return filter_var($url, FILTER_SANITIZE_URL) ?: '';
    }
}

// HTTP spies — contrôlés par globals réinitialisés dans chaque setUp().
global $g2rd_wp_remote_post_return, $g2rd_wp_remote_get_return;
$g2rd_wp_remote_post_return = null;
$g2rd_wp_remote_get_return  = null;

if (!function_exists('wp_remote_post')) {
    function wp_remote_post(string $url, array $args = []): mixed {
        global $g2rd_wp_remote_post_return;
        return $g2rd_wp_remote_post_return ?? new WP_Error('no_stub', 'wp_remote_post non configuré');
    }
}
if (!function_exists('wp_remote_get')) {
    function wp_remote_get(string $url, array $args = []): mixed {
        global $g2rd_wp_remote_get_return;
        return $g2rd_wp_remote_get_return ?? new WP_Error('no_stub', 'wp_remote_get non configuré');
    }
}
if (!function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code(mixed $response): int {
        if (is_wp_error($response)) { return 0; }
        return (int) ($response['response']['code'] ?? 0);
    }
}
if (!function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body(mixed $response): string {
        if (is_wp_error($response)) { return ''; }
        return (string) ($response['body'] ?? '');
    }
}

// ── Stubs added for MCP v1.17.0 (34 tools) ───────────────────────────────────

if (!function_exists('is_multisite')) {
    function is_multisite(): bool {
        return false;
    }
}
if (!function_exists('apply_filters')) {
    function apply_filters(string $hook, mixed $value, mixed ...$args): mixed {
        global $g2rd_filter_store;
        foreach ($g2rd_filter_store[$hook] ?? [] as $callbacks) {
            foreach ($callbacks as $callback) {
                $value = $callback($value, ...$args);
            }
        }
        return $value;
    }
}
if (!function_exists('get_the_category')) {
    function get_the_category(int $post_id = 0): array {
        return [];
    }
}
if (!function_exists('get_the_tags')) {
    function get_the_tags(int $post_id = 0): array|false {
        return false;
    }
}
if (!function_exists('get_post_thumbnail_id')) {
    function get_post_thumbnail_id(int $post_id = 0): int {
        return 0;
    }
}
if (!function_exists('get_the_post_thumbnail_url')) {
    function get_the_post_thumbnail_url(int $post_id = 0, string $size = 'post-thumbnail'): string|false {
        return '';
    }
}
if (!function_exists('get_page_template_slug')) {
    function get_page_template_slug(int $post_id = 0): string {
        return '';
    }
}

// ── Stubs added for MCP create-full-post / batch (composite write tools) ──────

if (!function_exists('sanitize_title')) {
    function sanitize_title($title, $fallback_title = '', $context = 'save'): string {
        $title = strtolower(trim((string) $title));
        $title = preg_replace('/[^a-z0-9]+/', '-', $title);
        return trim((string) $title, '-');
    }
}
if (!function_exists('sanitize_file_name')) {
    function sanitize_file_name(string $filename): string {
        return preg_replace('/[^A-Za-z0-9._-]/', '', $filename);
    }
}
if (!function_exists('wp_parse_url')) {
    function wp_parse_url(string $url, int $component = -1) {
        return parse_url($url, $component);
    }
}
if (!function_exists('esc_url_raw')) {
    function esc_url_raw(string $url, ?array $protocols = null): string {
        $url = trim($url);
        // Comme WordPress : un protocole hors liste vide l'adresse.
        if (null !== $protocols && preg_match('#^([a-z][a-z0-9+.-]*):#i', $url, $m) && ! in_array(strtolower($m[1]), $protocols, true)) {
            return '';
        }
        return $url;
    }
}
if (!function_exists('get_edit_post_link')) {
    function get_edit_post_link($id = 0, string $context = 'display'): string {
        $id = is_object($id) ? $id->ID : (int) $id;
        return "https://example.com/wp-admin/post.php?post={$id}&action=edit";
    }
}

// In-memory post meta store (write_seo_meta, sideload alt text).
global $g2rd_post_meta_store;
$g2rd_post_meta_store = [];
if (!function_exists('update_post_meta')) {
    function update_post_meta($post_id, $key, $value, $prev = '') {
        global $g2rd_post_meta_store;
        $g2rd_post_meta_store[(int) $post_id][$key] = wp_unslash($value);
        return true;
    }
}
if (!function_exists('get_post_meta')) {
    function get_post_meta($post_id, $key = '', $single = false) {
        global $g2rd_post_meta_store;
        if ('' === $key) {
            return $g2rd_post_meta_store[(int) $post_id] ?? [];
        }
        $val = $g2rd_post_meta_store[(int) $post_id][$key] ?? '';
        return $single ? $val : [$val];
    }
}

// download_url spy — controllable. Default writes a real 1×1 PNG to a temp file.
global $g2rd_download_url_result, $g2rd_download_url_bytes;
$g2rd_download_url_result = null; // WP_Error to force failure; else auto temp file
$g2rd_download_url_bytes  = base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
);
if (!function_exists('download_url')) {
    function download_url(string $url, int $timeout = 300) {
        global $g2rd_download_url_result, $g2rd_download_url_bytes;
        if ($g2rd_download_url_result instanceof WP_Error) {
            return $g2rd_download_url_result;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'g2rd_dl_');
        file_put_contents($tmp, $g2rd_download_url_bytes);
        return $tmp;
    }
}

// wp_check_filetype_and_ext — fallback MIME resolver (used when finfo is absent).
global $g2rd_filetype_return;
$g2rd_filetype_return = null; // array to force a value; else derive from extension
if (!function_exists('wp_check_filetype_and_ext')) {
    function wp_check_filetype_and_ext(string $file, string $filename, $mimes = null): array {
        global $g2rd_filetype_return;
        if (is_array($g2rd_filetype_return)) {
            return $g2rd_filetype_return;
        }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $map = [
            'jpg'  => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'gif'  => 'image/gif',  'webp' => 'image/webp', 'svg' => 'image/svg+xml',
            'pdf'  => 'application/pdf',
        ];
        $type = $map[$ext] ?? '';
        return ['ext' => $type ? $ext : false, 'type' => $type ?: false, 'proper_filename' => false];
    }
}

// media_handle_sideload — controllable. Default creates an attachment post.
global $g2rd_media_sideload_result;
$g2rd_media_sideload_result = null; // WP_Error/int to force a result; else auto id
if (!function_exists('media_handle_sideload')) {
    function media_handle_sideload(array $file_array, int $post_id = 0, $desc = null, array $post_data = []) {
        global $g2rd_media_sideload_result, $g2rd_post_store;
        // Real WP leaves the temp file for the caller to clean up on failure.
        if ($g2rd_media_sideload_result instanceof WP_Error || is_int($g2rd_media_sideload_result)) {
            return $g2rd_media_sideload_result;
        }
        if (!empty($file_array['tmp_name']) && file_exists($file_array['tmp_name'])) {
            @unlink($file_array['tmp_name']); // success: WP moves the temp file into the library
        }
        $id              = count($g2rd_post_store) + 500;
        $att             = new WP_Post();
        $att->ID         = $id;
        $att->post_type  = 'attachment';
        $att->post_title = (string) ($desc ?? ($file_array['name'] ?? ''));
        $g2rd_post_store[$id] = $att;
        return $id;
    }
}
if (!function_exists('wp_delete_attachment')) {
    function wp_delete_attachment(int $post_id, bool $force_delete = false) {
        global $g2rd_post_store, $g2rd_deleted_attachments;
        $g2rd_deleted_attachments[] = $post_id;
        $existing = $g2rd_post_store[$post_id] ?? null;
        unset($g2rd_post_store[$post_id]);
        return $existing ?? false;
    }
}
global $g2rd_deleted_attachments;
$g2rd_deleted_attachments = [];

// Featured image + terms spies.
global $g2rd_post_thumbnails, $g2rd_post_terms;
$g2rd_post_thumbnails = [];
$g2rd_post_terms      = [];
if (!function_exists('set_post_thumbnail')) {
    function set_post_thumbnail($post, int $thumbnail_id): bool {
        global $g2rd_post_thumbnails;
        $id = is_object($post) ? $post->ID : (int) $post;
        $g2rd_post_thumbnails[$id] = $thumbnail_id;
        return true;
    }
}
if (!function_exists('delete_post_thumbnail')) {
    function delete_post_thumbnail($post): bool {
        global $g2rd_post_thumbnails;
        $id = is_object($post) ? $post->ID : (int) $post;
        unset($g2rd_post_thumbnails[$id]);
        return true;
    }
}
if (!function_exists('wp_set_post_categories')) {
    function wp_set_post_categories(int $post_id, $categories = [], bool $append = false) {
        global $g2rd_post_terms;
        $g2rd_post_terms[$post_id]['category'] = (array) $categories;
        return (array) $categories;
    }
}
if (!function_exists('wp_set_post_tags')) {
    function wp_set_post_tags(int $post_id, $tags = '', bool $append = false) {
        global $g2rd_post_terms;
        $g2rd_post_terms[$post_id]['post_tag'] = (array) $tags;
        return (array) $tags;
    }
}
if (!function_exists('wp_insert_term')) {
    function wp_insert_term(string $term, string $taxonomy = 'post_tag', array $args = []) {
        return ['term_id' => 1, 'term_taxonomy_id' => 1];
    }
}

// Stubs des correctifs de sécurité MCP (confirmation par lien, import base64, lectures).
if (!function_exists('maybe_unserialize')) {
    function maybe_unserialize($data) {
        return $data;
    }
}
if (!class_exists('WP_User_Query')) {
    class WP_User_Query {
        public function __construct($args = []) {}
        public function get_results(): array {
            return $GLOBALS['g2rd_user_query_results'] ?? [];
        }
        public function get_total(): int {
            return count($this->get_results());
        }
    }
}
if (!function_exists('count_user_posts')) {
    function count_user_posts($userid) {
        return 0;
    }
}
if (!function_exists('wp_tempnam')) {
    function wp_tempnam($filename = '', $dir = '') {
        return tempnam(sys_get_temp_dir(), 'g2rd_tmp_');
    }
}
if (!function_exists('wp_die')) {
    function wp_die($message = '', $title = '', $args = []) {
        throw new \RuntimeException((string) $message, (int) ($args['response'] ?? 500));
    }
}
if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce($action = -1) {
        return 'nonce-' . $action;
    }
}
if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce($nonce, $action = -1) {
        return $nonce === 'nonce-' . $action ? 1 : false;
    }
}

// Doublures pour le proxy API (ApiConnector).
if (!function_exists('rest_authorization_required_code')) {
    function rest_authorization_required_code(): int {
        return 401;
    }
}
if (!function_exists('rest_url')) {
    function rest_url($path = ''): string {
        return 'https://example.test/wp-json/' . $path;
    }
}
if (!function_exists('has_block')) {
    function has_block($name, $post = null): bool {
        return true;
    }
}
if (!function_exists('parse_blocks')) {
    function parse_blocks($content): array {
        global $g2rd_parsed_blocks;
        return $g2rd_parsed_blocks ?? [];
    }
}
if (!function_exists('wp_localize_script')) {
    function wp_localize_script($handle, $name, $data): bool {
        global $g2rd_localized;
        $g2rd_localized[$name] = $data;
        return true;
    }
}
if (!function_exists('wp_remote_request')) {
    function wp_remote_request($url, $args = []) {
        global $g2rd_remote_request_args, $g2rd_remote_response;
        $g2rd_remote_request_args = $args;
        return $g2rd_remote_response;
    }
}

// Fluent Forms : les tests fournissent les deux modules de son API PHP.
if (!function_exists('fluentFormApi')) {
    function fluentFormApi(string $module = 'forms') {
        return $GLOBALS['g2rd_fluent'][$module] ?? throw new \Exception('No Module found with name ' . $module);
    }
}

// Modèle Fluent Forms des entrées : filtre, compte et pagine en mémoire.
if (!class_exists('FluentForm\\App\\Models\\Submission', false)) {
    class G2rdFluentSubmissionStub {
        private array $rows;
        private int $skip = 0;
        private ?int $take = null;
        public function __construct(array $rows) { $this->rows = $rows; }
        protected static function source(): array { return $GLOBALS['g2rd_fluent_entries'] ?? []; }
        public static function __callStatic(string $name, array $args): self {
            return (new static(static::source()))->__call($name, $args);
        }
        public function __call(string $name, array $args): self {
            [$column, $operator, $value] = 3 === count($args) ? $args : [$args[0], '=', $args[1]];
            $this->rows = array_filter($this->rows, static fn($row) => match ($operator) { '!=' => $row->$column != $value, '>' => $row->$column > $value, '>=' => $row->$column >= $value, '<=' => $row->$column <= $value, default => $row->$column == $value });
            return $this;
        }
        public function orderBy(string $column, string $direction): self {
            usort($this->rows, static fn($a, $b) => 'DESC' === $direction ? $b->$column <=> $a->$column : $a->$column <=> $b->$column);
            return $this;
        }
        public function limit(int $take): self { $this->take = $take; return $this; }
        public function offset(int $skip): self { $this->skip = $skip; return $this; }
        public function count(): int { return count($this->rows); }
        public function get(): array { return array_slice(array_values($this->rows), $this->skip, $this->take); }
    }
    class_alias(G2rdFluentSubmissionStub::class, 'FluentForm\\App\\Models\\Submission');
}

// Commandes WooCommerce : filtre, compte et pagine en mémoire.
if (!class_exists('WC_Order', false)) {
    class WC_Order {
        public function __construct(private int $id = 0, private string $status = 'completed') {}
        public function get_type() { return 'shop_order'; }
        public function get_id() { return $this->id; }
        public function get_order_number() { return (string) $this->id; }
        public function get_status() { return $this->status; }
        public function get_currency() { return 'EUR'; }
        public function get_total() { return '120.50'; }
        public function get_total_tax() { return '20.08'; }
        public function get_shipping_total() { return '0'; }
        public function get_discount_total() { return '0'; }
        public function get_total_refunded() { return 0; }
        public function get_payment_method() { return 'bacs'; }
        public function get_payment_method_title() { return 'Virement'; }
        public function get_date_created() { return new \DateTimeImmutable('2026-12-01T10:00:00+00:00'); }
        public function get_date_paid() { return null; }
        public function get_date_completed() { return null; }
        public function get_order_key() { return 'wc_order_SECRETKEY'; }
        public function get_billing_email() { return 'jane@example.com'; }
        public function get_items() {
            return [ new class {
                public function get_product_id() { return 99; }
                public function get_variation_id() { return 0; }
                public function get_name() { return 'Audit SEO'; }
                public function get_quantity() { return 2; }
                public function get_total() { return '100.42'; }
                public function get_total_tax() { return '20.08'; }
            } ];
        }
    }
    // Un remboursement n'est pas une WC_Order.
    class G2rdWooRefundStub {
        public function __construct(public int $id) {}
        public function get_id() { return $this->id; }
    }
}
if (!function_exists('wc_get_order_statuses')) {
    function wc_get_order_statuses() {
        return ['wc-processing' => 'Processing', 'wc-completed' => 'Completed', 'wc-checkout-draft' => 'Draft'];
    }
    function wc_get_order($id) {
        foreach ($GLOBALS['g2rd_woo_orders'] ?? [] as $order) {
            if ($order->get_id() === $id) { return $order; }
        }
        return false;
    }
    function wc_get_orders(array $args) {
        $rows = array_values(array_filter($GLOBALS['g2rd_woo_orders'] ?? [], static fn($o) => $o instanceof WC_Order && in_array($o->get_status(), $args['status'], true)));
        return (object) ['total' => count($rows), 'orders' => array_slice($rows, ($args['page'] - 1) * $args['limit'], $args['limit'])];
    }
}

// Modèles FluentCart : même constructeur de requêtes que les entrées Fluent Forms.
if (!class_exists('FluentCart\\App\\Models\\Order', false)) {
    class G2rdFctOrderStub extends G2rdFluentSubmissionStub {
        protected static function source(): array { return $GLOBALS['g2rd_fct_orders'] ?? []; }
    }
    class G2rdFctItemStub extends G2rdFluentSubmissionStub {
        protected static function source(): array { return $GLOBALS['g2rd_fct_items'] ?? []; }
    }
    class_alias(G2rdFctOrderStub::class, 'FluentCart\\App\\Models\\Order');
    class_alias(G2rdFctItemStub::class, 'FluentCart\\App\\Models\\OrderItem');
}
if (!function_exists('get_gmt_from_date')) {
    function get_gmt_from_date($date) { return $date; }
}

if (!function_exists('get_current_blog_id')) {
    function get_current_blog_id(): int {
        return 1;
    }
}

// Sous-ensemble de la validation de schéma de WordPress : champs requis, types et énumérations.
if (!function_exists('rest_validate_value_from_schema')) {
    function rest_validate_value_from_schema($value, $args, $param = '') {
        foreach ((array) ($args['required'] ?? []) as $key) {
            if (!isset($value[$key])) {
                return new \WP_Error('rest_property_required', "{$key} is a required property of {$param}.");
            }
        }
        foreach ((array) ($args['properties'] ?? []) as $key => $schema) {
            if (!isset($value[$key])) {
                continue;
            }
            $v  = $value[$key];
            $ok = false;
            foreach ((array) ($schema['type'] ?? []) as $type) {
                $ok = $ok || match ($type) {
                    'string'          => is_string($v),
                    'integer'         => is_numeric($v),
                    'boolean'         => is_bool($v),
                    'array', 'object' => is_array($v),
                    default           => true,
                };
            }
            if (!$ok) {
                return new \WP_Error('rest_invalid_type', "{$param}[{$key}] is not of the expected type.");
            }
            if (isset($schema['enum']) && !in_array($v, $schema['enum'], false)) {
                return new \WP_Error('rest_not_in_enum', "{$param}[{$key}] is not one of the allowed values.");
            }
        }
        return true;
    }
}

if (!function_exists('wp_generate_uuid4')) {
    function wp_generate_uuid4(): string {
        $hex = bin2hex(random_bytes(16));
        return sprintf('%s-%s-4%s-a%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20));
    }
}

if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $function_name, $message, $version ) {}
}

if (!function_exists('wp_check_password')) {
    function wp_check_password($password, $hash, $user_id = '') {
        return 'bon-mot-de-passe' === $password;
    }
}
if (!function_exists('wp_get_current_user')) {
    function wp_get_current_user() {
        $u = new WP_User();
        $u->ID = get_current_user_id();
        $u->user_pass = 'x';
        return $u;
    }
}
