<?php
/**
 * Classe principale pour la configuration du thème
 * 
 * Cette classe gère l'initialisation et la configuration de base du thème,
 * incluant l'enregistrement des assets, la configuration des types MIME,
 * et la mise en place des fonctionnalités du thème.
 *
 * @package G2RD
 * @since 1.0.0
 * @license EUPL-1.2
 * @copyright (c) 2024 Sebastien GERARD
 * @link https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

namespace G2RD;

/**
 * Classe principale pour la configuration du thème
 * 
 * Cette classe gère l'initialisation et la configuration de base du thème,
 * incluant l'enregistrement des assets, la configuration des types MIME,
 * et la mise en place des fonctionnalités du thème.
 *
 * @package G2RD
 * @since 1.0.0
 */
class ThemeSetup {
    /**
     * Version du thème pour le cache-busting
     */
    private string $theme_version;

    /**
     * Constructeur
     */
    public function __construct() {
        $this->theme_version = \G2RD_THEME_VERSION;
    }

    /**
     * Enregistre tous les hooks nécessaires pour le thème
     *
     * @since 1.0.0
     * @return void
     */
    public function register_hooks(): void {
        \add_action('after_setup_theme', [$this, 'loadThemeTextdomain']);
        \add_filter('load_script_translation_file', [$this, 'localScriptTranslationFile'], 10, 3);
        // style.css de l'enfant en dernier des feuilles du parent (dont le mode sombre, en priorité 10).
        \add_action('wp_enqueue_scripts', [$this, 'registerAssets'], \is_child_theme() ? 11 : 10);
        // Sous un thème enfant, les feuilles du parent partent avant les siennes (cascade CSS).
        \add_action('wp_enqueue_scripts', [$this, 'registerFeatureAssets'], \is_child_theme() ? 5 : 10);
        \add_filter('upload_mimes', [$this, 'allowMimeTypes']);
        \add_filter('wp_check_filetype_and_ext', [$this, 'allowFileTypes'], 10, 4);
        \add_filter('sanitize_file_name', 'remove_accents');
        \add_action('init', [$this, 'g2rd_register_block_patterns']);
        // send_headers s'exécute avant tout output HTML → header() fonctionne correctement
        \add_action('send_headers', [$this, 'addSecurityHeaders']);
        \add_action('wp_head', [$this, 'addPreloadLinks'], 2);
        \add_filter('render_block_core/image', [$this, 'addFetchpriorityToLcpImage']);
        \add_action('wp_enqueue_scripts', [$this, 'removeUnnecessaryAssets'], 100);

        $this->setupFeatures();
    }

    /**
     * Ajoute les en-têtes de sécurité HTTP.
     *
     * Hooké sur send_headers (avant tout output HTML) pour que header() soit effectif.
     */
    public function addSecurityHeaders(): void {
        if (\is_admin()) {
            return;
        }

        \header('X-Content-Type-Options: nosniff');
        \header('X-Frame-Options: SAMEORIGIN');
        \header('Referrer-Policy: strict-origin-when-cross-origin');
        // Permissions-Policy : désactiver les APIs sensibles non utilisées
        \header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }

    /**
     * Ajoute les liens de préchargement pour les ressources critiques
     */
    public function addPreloadLinks(): void {
        if (\is_admin()) {
            return;
        }

        // Précharger uniquement les polices réellement utilisées par le style actif
        // (corps de texte puis titres). Avant, Inter et Plus Jakarta Sans étaient
        // préchargées sur tous les sites, même quand la variation active (ex. Bela
        // Vista en Poppins) ne les utilise pas : deux téléchargements inutiles.
        $first = true;
        foreach ($this->getPreloadFontUrls() as $font_url) {
            echo '<link rel="preload" href="' . \esc_url($font_url) . '" as="font" type="font/woff2" crossorigin' . ($first ? ' fetchpriority="high"' : '') . '>' . "\n";
            $first = false;
        }

        // Préconnexion au CDN Typed.js uniquement si le bloc est présent sur la page
        if (\has_block('g2rd/typed')) {
            echo '<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>' . "\n";
            echo '<link rel="dns-prefetch" href="https://cdn.jsdelivr.net">' . "\n";
        }
    }

    /**
     * URL des fichiers WOFF2 à précharger, déduites des styles globaux actifs.
     *
     * Lit la police du corps de texte puis celle des titres (styles globaux,
     * variation et personnalisations comprises), retrouve la famille dans
     * settings.typography.fontFamilies et retient le fichier local (file:./…) de la
     * graisse la plus proche (400 pour le texte, 700 pour les titres). Les polices
     * distantes ne sont jamais préchargées. Filtrable : `g2rd_preload_fonts`.
     *
     * @return string[] URL absolues, deux au plus.
     */
    private function getPreloadFontUrls(): array {
        $targets = [];

        $body_family = \wp_get_global_styles(['typography', 'fontFamily']);
        if (\is_string($body_family) && '' !== $body_family) {
            $targets[] = [$body_family, '400'];
        }
        // Le h1 (souvent l'élément LCP) prime : le style par défaut règle h1/h2 sans `heading`.
        $heading_family = \wp_get_global_styles(['elements', 'h1', 'typography', 'fontFamily']);
        if (!\is_string($heading_family) || '' === $heading_family) {
            $heading_family = \wp_get_global_styles(['elements', 'heading', 'typography', 'fontFamily']);
        }
        if (\is_string($heading_family) && '' !== $heading_family) {
            $targets[] = [$heading_family, '700'];
        }

        $families_by_origin = \wp_get_global_settings(['typography', 'fontFamilies']);
        $families           = [];
        if (\is_array($families_by_origin)) {
            // Ordre de priorité : personnalisations, thème, valeurs par défaut.
            foreach (['custom', 'theme', 'default'] as $origin) {
                if (!empty($families_by_origin[ $origin ]) && \is_array($families_by_origin[ $origin ])) {
                    foreach ($families_by_origin[ $origin ] as $family) {
                        if (!empty($family['slug']) && !isset($families[ $family['slug'] ])) {
                            $families[ $family['slug'] ] = $family;
                        }
                    }
                }
            }
        }

        $urls = [];
        foreach ($targets as [$value, $weight]) {
            if (!\preg_match('/font-family(?:--|\\|)([a-z0-9-]+)/', $value, $m) || empty($families[ $m[1] ]['fontFace'])) {
                continue;
            }
            $best = null;
            foreach ((array) $families[ $m[1] ]['fontFace'] as $face) {
                $src = \is_array($face['src'] ?? null) ? ($face['src'][0] ?? '') : ($face['src'] ?? '');
                if (!\is_string($src) || 0 !== \strpos($src, 'file:./') || !\str_ends_with($src, '.woff2')) {
                    continue;
                }
                $face_weight = (string) ($face['fontWeight'] ?? '400');
                if (null === $best || $face_weight === $weight) {
                    $best = $src;
                }
                if ($face_weight === $weight) {
                    break;
                }
            }
            if (null !== $best) {
                $urls[] = \get_theme_file_uri(\substr($best, 7));
            }
        }

        $urls = \array_slice(\array_values(\array_unique($urls)), 0, 2);

        /**
         * Filtre la liste des polices WOFF2 préchargées dans <head>.
         *
         * @param string[] $urls URL absolues des fichiers de police.
         */
        return (array) \apply_filters('g2rd_preload_fonts', $urls);
    }

    /**
     * Ajoute fetchpriority="high" et supprime loading="lazy" sur la première image
     * du contenu de page (candidat LCP). WordPress 6.3+ le fait pour les images
     * post-thumbnail mais échoue sur les blocs image dans les templates FSE.
     *
     * @param string $block_content HTML généré par le bloc.
     * @return string
     */
    public function addFetchpriorityToLcpImage( string $block_content ): string {
        static $done = false;
        if ( $done || \is_admin() ) {
            return $block_content;
        }
        $done = true;

        // Retirer loading="lazy" et ajouter fetchpriority="high" sur le <img>
        $block_content = \preg_replace( '/ loading="lazy"/', '', $block_content );
        $block_content = \preg_replace(
            '/(<img\b(?![^>]*fetchpriority)[^>]*)(>)/',
            '$1 fetchpriority="high"$2',
            $block_content
        );
        // Exclure l'image LCP du lazy load de LiteSpeed Cache (et des extensions qui
        // respectent data-no-lazy / skip-lazy) : sinon elle est remplacée par un SVG
        // d'attente et ne se charge qu'après le JavaScript (LCP mobile 4,4 s mesuré).
        $block_content = \preg_replace(
            '/(<img\b(?![^>]*data-no-lazy)[^>]*)(>)/',
            '$1 data-no-lazy="1"$2',
            $block_content,
            1
        );
        return $block_content;
    }

    /**
     * Supprime les assets WordPress inutiles sur le frontend public.
     *
     * Priorité 100 pour s'exécuter après les enqueues WordPress (priorité 10 par défaut).
     * wp-embed.min.js (~3 KB) gère le redimensionnement des embeds oEmbed côté visiteur
     * (resize de l'iframe quand un contenu externe embarque nos pages). Inutile sur un
     * site vitrine où personne n'embarque notre contenu via oEmbed.
     */
    public function removeUnnecessaryAssets(): void {
        \wp_dequeue_script( 'wp-embed' );

        // comment-reply (~1 KB) uniquement nécessaire quand les commentaires sont ouverts sur un post.
        if ( ! \is_singular() || ! \comments_open() ) {
            \wp_dequeue_script( 'comment-reply' );
        }
    }

    /**
     * Enregistre et charge les styles et scripts principaux du thème
     *
     * @since 1.0.0
     * @return void
     */
    public function registerAssets(): void {
        // Styles principaux avec version du thème
        // La version du parent ne change pas quand on édite l'enfant : mtime pour invalider son cache.
        $version = \is_child_theme()
            ? (string) \filemtime(\get_stylesheet_directory() . '/style.css')
            : $this->theme_version;
        \wp_enqueue_style('main', \get_stylesheet_uri(), [], $version);
    }

    /**
     * Feuilles et scripts du parent liés aux fonctionnalités.
     *
     * @return void
     */
    public function registerFeatureAssets(): void {

        // Panneau d'accessibilité + bouton retour en haut — features indépendantes.
        // Le CSS/JS est chargé si au moins l'une des deux est activée ; le script
        // crée ensuite le panneau et/ou le bouton selon les flags g2rdA11yConfig.
        $a11y_panel  = \G2RD\ThemeOptions::isFeatureEnabled( 'accessibility' );
        $back_to_top = \G2RD\ThemeOptions::isFeatureEnabled( 'back_to_top' );
        if ( $a11y_panel || $back_to_top ) {
            \wp_enqueue_style(
                'g2rd-accessibility',
                \get_template_directory_uri() . '/assets/css/accessibility.css',
                [],
                $this->theme_version
            );

            \wp_enqueue_script(
                'g2rd-accessibility',
                \get_template_directory_uri() . '/assets/js/accessibility.js',
                [],
                $this->theme_version,
                true
            );
            \wp_script_add_data( 'g2rd-accessibility', 'strategy', 'defer' );

            // Flags (types réels via JSON) indiquant quels éléments créer.
            \wp_add_inline_script(
                'g2rd-accessibility',
                'window.g2rdA11yConfig=' . \wp_json_encode( [
                    'panel'     => (bool) $a11y_panel,
                    'backToTop' => (bool) $back_to_top,
                ] ) . ';',
                'before'
            );

            \wp_localize_script( 'g2rd-accessibility', 'g2rdData', [
                'ajaxUrl' => \admin_url( 'admin-ajax.php' ),
                'nonce'   => \wp_create_nonce( 'g2rd-nonce' ),
            ] );

            // Couleur des boutons flottants : variables CSS depuis les slugs de
            // palette choisis dans les options (vide = couleur par défaut du thème).
            $btn_colors = \G2RD\ThemeOptions::getFrontButtonColors();
            $btn_vars   = '';
            if ( '' !== $btn_colors['a11y_btn'] ) {
                $btn_vars .= '--g2rd-a11y-accent:var(--wp--preset--color--' . $btn_colors['a11y_btn'] . ');';
            }
            if ( '' !== $btn_colors['top_btn'] ) {
                $btn_vars .= '--g2rd-top-accent:var(--wp--preset--color--' . $btn_colors['top_btn'] . ');';
            }
            if ( '' !== $btn_vars ) {
                \wp_add_inline_style( 'g2rd-accessibility', ':root{' . $btn_vars . '}' );
            }
        }
    }

    /**
     * Ajoute le support pour les fichiers SVG et WebP
     *
     * @since 1.0.0
     * @param array $mimes Liste des types MIME autorisés
     * @return array Liste mise à jour des types MIME
     */
    public function allowMimeTypes($mimes): array {
        // Un SVG peut contenir du script : réservé à qui peut déjà en publier.
        if (\current_user_can('manage_options') && \current_user_can('unfiltered_html')) {
            $mimes['svg'] = 'image/svg+xml';
        }
        $mimes['webp'] = 'image/webp';
        $mimes['avif'] = 'image/avif';

        return $mimes;
    }

    /**
     * Configure la validation des types de fichiers pour SVG et WebP
     *
     * @since 1.0.0
     * @param array $types Types de fichiers
     * @param string $file Chemin du fichier
     * @param string $filename Nom du fichier
     * @param array $mimes Types MIME
     * @return array Types de fichiers mis à jour
     */
    public function allowFileTypes($types, $file, $filename, $mimes): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $mimes imposé par wp_check_filetype_and_ext
        if (\str_ends_with($filename, '.webp')) {
            $types['ext']  = 'webp';
            $types['type'] = 'image/webp';
        } elseif (\str_ends_with($filename, '.avif')) {
            $types['ext']  = 'avif';
            $types['type'] = 'image/avif';
        }

        return $types;
    }

    /**
     * Configure les fonctionnalités de base du thème
     *
     * @since 1.0.0
     * @return void
     */
    public function setupFeatures(): void {
        # Retirer la suggestion de blocs
        \remove_theme_support('core-block-patterns');

        # Ajouter des fonctionnalités
        \add_theme_support('editor-styles');
        \add_theme_support('responsive-embeds');
        \add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);

        # Désactiver l'ancienne API XML RPC
        \add_filter('xmlrpc_enabled', '__return_false');

        # Retirer les scripts des Emojis
        \remove_action('admin_print_styles', 'print_emoji_styles');
        \remove_action('wp_head', 'print_emoji_detection_script', 7);
        \remove_action('admin_print_scripts', 'print_emoji_detection_script');
        \remove_action('wp_print_styles', 'print_emoji_styles');
        \remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
        \remove_filter('the_content_feed', 'wp_staticize_emoji');
        \remove_filter('comment_text_rss', 'wp_staticize_emoji');

        # Désactiver les fonctionnalités inutiles
        \remove_action('wp_head', 'wp_generator');
        \remove_action('wp_head', 'wlwmanifest_link');
        \remove_action('wp_head', 'rsd_link');
        \remove_action('wp_head', 'wp_shortlink_wp_head');

        # Supprimer les liens REST API du <head> et des en-têtes HTTP (inutiles pour le front)
        \remove_action('wp_head', 'rest_output_link_wp_head', 10);
        \remove_action('wp_head', 'wp_oembed_add_discovery_links', 10);
        \remove_action('template_redirect', 'rest_output_link_header', 11);

        # Supprimer les flux RSS secondaires (catégories, tags, auteurs) — le flux principal reste
        \remove_action('wp_head', 'feed_links_extra', 3);
    }

    /**
     * Enregistre les catégories de patterns de blocs personnalisés
     *
     * @since 1.0.0
     * @return void
     */
    public function g2rd_register_block_patterns(): void {
        // Enregistrer les catégories
        $categories = [
            'design' => \__('Design', 'g2rd'),
            'card' => \__('Card', 'g2rd'),
            'hero' => \__('Hero', 'g2rd'),
            'info' => \__('Info', 'g2rd'),
            'posts' => \__('Posts', 'g2rd'),
            'header' => \__('Header', 'g2rd'),
            'footer' => \__('Footer', 'g2rd'),
            'widgets' => \__('Widgets', 'g2rd')
        ];

        foreach ($categories as $slug => $label) {
            \register_block_pattern_category($slug, ['label' => $label]);
        }
    }

    /**
     * Charge les traductions du thème
     *
     * @since 1.0.2
     * @return void
     */
    public function loadThemeTextdomain(): void {
        load_theme_textdomain('g2rd', get_template_directory() . '/languages');
    }

    /**
     * Sert les JSON de traduction livrés par le thème.
     *
     * Avant WordPress 6.9, sans chemin explicite, seul wp-content/languages/ est lu.
     *
     * @param string|false $file   Fichier cherché par WordPress.
     * @param string       $handle Identifiant du script.
     * @param string       $domain Domaine de traduction.
     * @return string|false
     */
    public function localScriptTranslationFile($file, $handle, $domain) {
        if ('g2rd' !== $domain || !$file || is_readable($file)) {
            return $file;
        }

        $local = get_template_directory() . '/languages/' . basename($file);

        return is_readable($local) ? $local : $file;
    }
}
