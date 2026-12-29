# G2RD Theme FSE

Thème WordPress Full Site Editing développé par G2RD Agence Web.

## Stack technique

- WordPress 6.6+ avec Full Site Editing
- PHP 8.0+ (WordPress Coding Standards)
- JavaScript ES modules (ESNext) + React/JSX pour les blocs Gutenberg
- `@wordpress/scripts` pour le build (webpack)
- npm workspaces (monorepo) : un package par bloc compilé
- Git + GitHub (mises à jour via GitHub Updater)
- Node.js >= 20.19.0, npm >= 8.0.0

## Structure du projet

```text
g2rd-theme/
├── assets/
│   ├── css/          # Styles compilés du thème
│   ├── js/           # Scripts compilés du thème (+ vendor/ pour GSAP, ScrollTrigger)
│   ├── images/       # Images du thème
│   └── fonts/        # Polices custom
├── docs/             # Documentation du thème
├── languages/        # Fichiers de traduction (.po, .pot, .mo)
├── tools/            # Scripts utilitaires (non inclus dans le ZIP de production)
│   ├── g2rd-mcp-bridge.js        # Bridge stdio MCP ↔ WordPress REST (bin npm : g2rd-mcp-bridge)
│   ├── build-i18n.sh                # Traductions WP-CLI : catalogue .pot, puis .mo et .json
│   ├── audit-blocks.mjs          # Audit et validation des block.json
│   ├── verify-release-version.sh # Vérifie l'alignement de version sur 5 fichiers
│   ├── verify-theme-zip.sh       # Vérifie la structure du ZIP de production
│   └── export-theme.ps1          # Script PowerShell export ZIP production
├── blocks/           # Blocs Gutenberg custom (un dossier par bloc)
│   ├── blocks-manifest.php          # Auto-généré par build-blocks-manifest
│   ├── shared/
│   │   └── PostSelector.js          # Composant partagé entre blocs
│   │
│   ├── — Blocs pré-compilés (pas de src/, assets directs) —
│   ├── g2rd-advanced-list/
│   ├── g2rd-breadcrumb/
│   ├── g2rd-device-mockup/
│   ├── g2rd/                        # Bloc générique (index.js + block.json)
│   ├── g2rd-icon-box/
│   ├── g2rd-map/
│   ├── g2rd-marquee/
│   ├── g2rd-modal/
│   ├── g2rd-progress-bar/
│   ├── g2rd-share-buttons/
│   ├── g2rd-slider/
│   ├── g2rd-sliding-panel/
│   ├── g2rd-table-of-contents/
│   ├── g2rd-toggle-content/
│   ├── g2rd-toolbars/
│   │
│   ├── — Blocs avec npm workspace (src/ + build/) —
│   ├── g2rd-advanced-heading/
│   ├── g2rd-ai-editor/              # Éditeur IA inline — panneau inspecteur G2RDAiInspectorPanel
│   ├── g2rd-block-api/
│   ├── g2rd-card/
│   ├── g2rd-carousel/
│   ├── g2rd-charts/
│   ├── g2rd-code/
│   ├── g2rd-container/              # Layout flex/grille/contraint/flux — bloc dynamique
│   ├── g2rd-countdown/
│   ├── g2rd-counter/
│   ├── g2rd-cta-band/               # Bandeau d'appel à l'action
│   ├── g2rd-dynamic-content/
│   ├── g2rd-effect-kits/            # Kits d'effets visuels (hover, reveal, parallax…)
│   ├── g2rd-faq/
│   ├── g2rd-filterable-grid/
│   ├── g2rd-hero/                   # Section d'en-tête avec image et CTA
│   ├── g2rd-info/
│   ├── g2rd-mcp-assistant/          # Interface chat MCP dans l'éditeur
│   ├── g2rd-pin-scroll/             # Animation de défilement type Apple (GSAP ScrollTrigger)
│   ├── g2rd-pricing-table/
│   ├── g2rd-testimonial/            # Témoignages clients
│   ├── g2rd-typed/
│   │
│   ├── — Modules GEO (npm workspace, src/ + build/) —
│   ├── g2rd-geo-analyzer/           # Plugin sidebar GEO score /100 (éditeur uniquement)
│   ├── g2rd-geo-summary/            # Bloc résumé IA — microdata schema.org Article
│   ├── g2rd-geo-faq/                # Bloc FAQ GEO — accordéon CSS + JSON-LD FAQPage
│   │
│   └── g2rd-options-page/           # App React page d'options admin (src/ + build/)
│
├── classes/
│   ├── — Core thème —
│   ├── class-abilities.php                      # WordPress Abilities API (opt-in admin)
│   ├── class-admin-console.php                 # Console G2RD : menu « G2RD », assets partagés, hub tableau de bord, contrat extensions
│   ├── class-agent-discovery.php               # Découverte agents IA (RFC 8288, RFC 9727, robots.txt)
│   ├── class-api-connector.php
│   ├── class-block-categories.php              # Catégorie de blocs g2rd-blocks
│   ├── class-block-editor-autoload.php         # Enregistrement blocs + theme.json dynamique
│   ├── class-block-editor-enhancements.php
│   ├── class-block-patterns.php
│   ├── class-block-styles.php
│   ├── class-block-stylesheets.php
│   ├── class-business-mode.php                 # Mode agence — fonctionnalités spécifiques business
│   ├── class-carousel-assets.php               # Chargement conditionnel Swiper
│   ├── class-clickable-articles.php
│   ├── class-client-mode.php                   # Mode client — interface simplifiée pour les clients
│   ├── class-coming-soon.php
│   ├── class-conditional-menu.php
│   ├── class-contact-tracking.php              # Suivi des clics tel:/mailto: — GA4/GTM + compteurs (licence)
│   ├── class-custom-post-types-portfolio.php
│   ├── class-custom-post-types-prestations.php
│   ├── class-custom-post-types-qui-sommes-nous.php
│   ├── class-dark-mode.php
│   ├── class-filterable-grid.php               # Grille filtrée (WooCommerce, SureCart, CPT)
│   ├── class-fluent-cart-support.php           # Intégration FluentCart — portail client, licences, webhooks
│   ├── class-fse-sync.php                      # Synchronisation FSE (extrait de block-editor-autoload)
│   ├── class-geo-analyzer.php                  # Module GEO Analyzer — enqueue éditeur + REST
│   ├── class-github-updater.php                # Mise à jour automatique depuis GitHub
│   ├── class-glass-effect.php
│   ├── class-google-reviews.php                # Avis Google — intégration Places API
│   ├── class-gsap-animations.php
│   ├── class-json-config.php
│   ├── class-license-manager.php              # Gestionnaire de licences (GitHub Updater)
│   ├── class-license-server.php               # Serveur de licences (validation/distribution)
│   ├── class-login-customizer.php             # Personnalisation de la page de connexion WP
│   ├── class-onboarding.php                   # Onboarding — assistant de configuration initiale
│   ├── class-particules-effect.php
│   ├── class-performance-audit.php            # Audit de performance (PSI, métriques)
│   ├── class-performance-cache.php            # Gestion du cache côté thème
│   ├── class-performance-css.php              # Optimisation CSS (inline critique, defer)
│   ├── class-performance-images.php           # Optimisation images (lazy, WebP, dimensions)
│   ├── class-pin-scroll.php                   # Support bloc Pin Scroll (GSAP ScrollTrigger)
│   ├── class-portfolio-query.php
│   ├── class-scripts-manager.php
│   ├── class-seo-helper.php                   # Helpers SEO — meta, schema.org, balises canoniques
│   ├── class-shortcode.php
│   ├── class-theme-admin.php
│   ├── class-theme-options.php                # Options React — REST GET/POST /g2rd/v1/settings
│   ├── class-theme-setup.php
│   │
│   ├── — Module MCP (serveur JSON-RPC 2.0) —
│   ├── class-mcp-server.php                   # Endpoint POST /g2rd/v1/mcp — dispatch JSON-RPC
│   ├── class-mcp-abilities.php                # Outils MCP enregistrés (tools/list, tools/call)
│   ├── class-mcp-admin-api.php                # REST endpoints admin MCP (/g2rd/v1/mcp-*)
│   ├── class-mcp-accounts.php                 # Outils MCP comptes et WP-Cron, sous mot de passe
│   ├── class-mcp-security-center.php          # Données du centre de sécurité MCP (administration)
│   ├── class-mcp-anomaly-detector.php         # Détection d'anomalies comportementales dans l'audit log
│   ├── class-mcp-assistant.php                # Assistant MCP côté PHP
│   ├── class-mcp-audit-log.php                # Journal d'audit chiffré des requêtes MCP
│   ├── class-mcp-confirmation-queue.php       # File d'attente pour les opérations d'écriture (confirmation admin)
│   ├── class-mcp-fluent-cart-orders.php       # Outils MCP commandes FluentCart en lecture, sans donnée client
│   ├── class-mcp-read-tool.php                # Pagination, dates et erreurs communes aux lectures MCP
│   ├── class-mcp-woo-orders.php               # Outils MCP commandes WooCommerce en lecture, sans donnée client
│   ├── class-mcp-fluent-forms.php             # Outils MCP Fluent Forms en lecture, réponses libres masquées
│   ├── class-mcp-emergency-lock.php           # Verrou d'urgence MCP (écritures gelées / tout refusé)
│   ├── class-mcp-encryption.php               # Chiffrement AES-256-GCM des données sensibles MCP
│   ├── class-mcp-environment-policy.php       # Règles réseau MCP : adresse client, HTTPS, hôte, taille
│   ├── class-mcp-history.php                  # Historique chiffré des changements et restauration
│   ├── class-mcp-integrations.php             # Découverte du site et lectures ACF, traductions, événements
│   ├── class-mcp-jobs.php                     # Tâches longues : écritures confirmées exécutées en arrière-plan
│   ├── class-mcp-js-bridge.php                # Bridge JS côté PHP pour l'interface admin
│   ├── class-mcp-operations.php               # Opérations en file : sceau, idempotence, suivi, simulation
│   ├── class-mcp-rate-limiter.php             # Rate limiter par token/IP
│   ├── class-mcp-site-structure.php           # Outils MCP termes, éléments de menu et rôles
│   ├── class-mcp-site-editor.php              # Outils MCP éditeur de site, révisions, corbeille, commentaires
│   ├── class-mcp-rest-bridge.php              # Appels REST internes sous le compte du jeton (outils MCP)
│   ├── class-mcp-sdk.php                      # SDK d'outils MCP pour thèmes enfants et extensions
│   ├── class-mcp-woo-store.php                # Outils MCP boutique WooCommerce (wc/v3)
│   ├── class-mcp-fluent-cart-store.php        # Outils MCP boutique FluentCart (classes de ressources)
│   ├── class-mcp-fluent-forms-store.php       # Outils MCP conception de formulaires Fluent Forms et export
│   ├── class-mcp-fluent-community.php         # Outils MCP communauté FluentCommunity
│   ├── class-mcp-fluent-suite.php             # Outils MCP FluentCRM, Support, Booking et SMTP
│   ├── class-mcp-security-gate.php            # Validation des tokens Bearer — authentification MCP
│   ├── class-mcp-token-manager.php            # CRUD tokens MCP (création, révocation, purge BD)
│   │
│   └── ai/                                    # Module IA (WordPress Abilities API)
│       ├── class-ai-client.php                # Client HTTP vers l'API Anthropic/Claude
│       ├── class-ai-module.php                # Activation/désactivation module IA, quotas
│       ├── class-ai-prompts.php               # Prompts système et templates par bloc
│       └── class-ai-rest.php                  # Endpoints REST IA (/g2rd/v1/ai/*)
│
├── includes/
│   └── license-init.php             # Initialisation du gestionnaire de licences
├── parts/                           # Template parts FSE
│   ├── header.html
│   ├── header-color.html            # Variante header avec fond coloré
│   ├── footer.html
│   └── sidebar.html
├── patterns/                        # Block patterns PHP
├── styles/                          # Variations de styles JSON
├── templates/                       # Templates FSE
│   ├── index.html
│   ├── single.html
│   ├── page.html
│   ├── archive.html
│   ├── 404.html
│   ├── home.html
│   ├── search.html
│   ├── archive-portfolio.html
│   ├── archive-prestations.html
│   ├── archive-qui-sommes-nous.html
│   ├── single-portfolio.html
│   ├── single-prestations.html
│   ├── single-qui-sommes-nous.html
│   └── page-*.html                  # Pages spécialisées (accueil, agence, artisan, contact, etc.)
├── categories/
├── .github/workflows/
│   ├── auto-tag.yml                 # Crée le tag vX.Y.Z sur commit "release:" — déclenche release.yml
│   ├── phpcs-security.yml           # CI : PHPCS WordPress + Security + PHPCompatibility
│   ├── release.yml                  # Release automatique sur tag v* — build + ZIP + GitHub Release
│   ├── sbom.yml                     # Génère un SBOM (Software Bill of Materials)
│   └── smart-ci.yml                 # CI : multi-stack (React, Gutenberg, Node.js…)
├── phpcs.xml.dist                   # Config PHPCS WordPress Standards (scope ciblé)
├── phpcs-security.xml               # Config PHPCS Security Audit (exclusions faux positifs)
├── configuration.json
├── theme-settings.json              # Tokens de design (couleurs, typo, espacements)
├── theme-styles.json                # Styles déclaratifs FSE
├── functions.php
├── style.css                        # Métadonnées du thème (Text Domain: g2rd)
└── theme.json                       # Configuration FSE de base (composé dynamiquement)
```

## Commandes

```bash
# Depuis la racine du projet (npm workspaces)
npm install                        # installer toutes les dépendances
npm run build                      # compiler tous les blocs
npm run start                      # mode watch tous les blocs

# Compiler un seul bloc
npm run build:advanced-heading     # g2rd-advanced-heading
npm run build:ai-editor            # g2rd-ai-editor
npm run build:block-api            # g2rd-block-api
npm run build:card                 # g2rd-card
npm run build:carousel             # g2rd-carousel
npm run build:charts               # g2rd-charts
npm run build:code                 # g2rd-code
npm run build:container            # g2rd-container
npm run build:countdown            # g2rd-countdown
npm run build:counter              # g2rd-counter
npm run build:cta-band             # g2rd-cta-band
npm run build:dynamic-content      # g2rd-dynamic-content
npm run build:effect-kits          # g2rd-effect-kits
npm run build:faq                  # g2rd-faq
npm run build:filterable-grid      # g2rd-filterable-grid
npm run build:hero                 # g2rd-hero
npm run build:info                 # g2rd-info
npm run build:mcp-assistant        # g2rd-mcp-assistant
npm run build:pin-scroll           # g2rd-pin-scroll
npm run build:pricing-table        # g2rd-pricing-table
npm run build:testimonial          # g2rd-testimonial
npm run build:typed                # g2rd-typed
npm run build:geo-analyzer         # GEO Analyzer (plugin sidebar éditeur)
npm run build:geo-summary          # Bloc GEO Résumé
npm run build:geo-faq              # Bloc FAQ GEO
npm run build:geo                  # Les 3 blocs GEO en une commande
npm run build:options              # Page d'options React (admin)

# Qualité PHP — nécessite PHPCS installé globalement (une seule fois)
# composer global require squizlabs/php_codesniffer wp-coding-standards/wpcs phpcompatibility/phpcompatibility-wp phpcsstandards/phpcsextra pheromone/phpcs-security-audit dealerdirect/phpcodesniffer-composer-installer
# Puis ajouter au PATH : C:\Users\<user>\AppData\Roaming\Composer\vendor\bin
composer run phpcs                 # WordPress Standards (phpcs.xml.dist)
composer run phpcs:security        # Security Audit OWASP (phpcs-security.xml)
composer run phpcs:compat          # PHPCompatibility 8.0+
```

## Traductions

Domaine unique `g2rd`, langue source : français. Nécessite WP-CLI.

```bash
npm run build && bash tools/build-i18n.sh pot   # régénère languages/g2rd.pot
bash tools/build-i18n.sh                        # compile languages/g2rd-{locale}.po (.mo et .json)
```

- Fichiers source : `languages/g2rd-{locale}.po`. La release compile tout (`release.yml`).
- Le catalogue est extrait des scripts **compilés** (`blocks/*/src` exclu) : le nom des JSON en dépend.
- Un bloc non compilé qui utilise `wp.i18n` doit avoir un `index.asset.php` avec `wp-i18n`.
- Un script enregistré à la main appelle `wp_set_script_translations( $handle, 'g2rd' )` ;
  `ThemeSetup::localScriptTranslationFile()` sert les JSON du thème (nécessaire avant WP 6.9).

## Conventions de code

### PHP

- Suivre les WordPress Coding Standards strictement (`phpcs --standard=WordPress`)
- Namespace `G2RD` pour toutes les classes
- Classes dans `/classes/` avec préfixe de fichier `class-`
- Sous-répertoire `classes/ai/` pour les classes du module IA
- Utiliser les hooks WordPress (`add_action`, `add_filter`) dans `functions.php`
- Échapper systématiquement les sorties : `esc_html()`, `esc_attr()`, `esc_url()`, `wp_kses_post()`
- Textdomain **`g2rd`** (unique pour tout le thème) : `__()`, `_e()`, `esc_html__()`

### Sécurité (obligatoire sur chaque feature)

- **Nonces** : vérifier avec `wp_verify_nonce()` sur toute action POST ou AJAX
- **Capabilities** : vérifier `current_user_can()` avant toute écriture en base
- **Sanitisation** : `sanitize_text_field()`, `sanitize_email()`, `absint()`, `wp_kses_post()` à l'entrée
- **Échappement** : toujours échapper à la sortie — jamais de `echo $var` direct
- **REST API** : valider `permission_callback` sur chaque endpoint custom, utiliser `register_rest_route()` avec schéma de paramètres
- Ne jamais exposer de données sensibles dans les réponses REST ou les attributs de blocs

### JavaScript / React

- Syntaxe ESNext avec imports ES modules
- Déstructurer les imports WordPress : `import { useState } from '@wordpress/element'`
- **Ne pas importer React** : `import React from 'react'` inutile avec le JSX transform de @wordpress/scripts
- Utiliser `useBlockProps()` sur chaque bloc
- Nommer les composants en PascalCase, les fichiers en kebab-case
- Couleurs : utiliser `PanelColorSettings` (block-editor) plutôt que `ColorPicker` brut
- **Pas de cascades async** : préférer `Promise.all()` pour les requêtes parallèles
- **Code splitting** : `import()` dynamique pour les dépendances lourdes (bibliothèques tierces)
- **MutationObserver + `data-g2rd-init`** : pattern obligatoire pour les scripts frontend interactifs (compatibilité canvas Gutenberg)

### CSS / SCSS

- Convention BEM : `.block__element--modifier`
- **Toujours utiliser les variables CSS du thème** — jamais de valeurs hex, rgb ou nommées en dur
  - Couleurs front : `var(--wp--preset--color--{slug})` (ex. `var(--wp--preset--color--primary)`)
  - Couleurs admin : `var(--primary-color)`, `var(--secondary-color)` injectées par `ThemeAdmin::outputAdminColorVars()`
  - Espacements : `var(--wp--preset--spacing--{slug})`
  - Typographie : `var(--wp--preset--font-size--{slug})`
  - Ombres : `var(--wp--preset--shadow--{slug})`
- Ces variables sont résolues depuis `theme.json` **et** la variation de style active → le CSS s'adapte automatiquement quand l'utilisateur change de style
- Pas de `!important` sauf cas exceptionnel documenté
- Mobile-first pour le responsive
- Design tokens définis dans `theme-settings.json` — ne jamais coder de valeurs brutes (couleurs, tailles) en dur

### Blocs Gutenberg

- Chaque bloc a son propre dossier dans `/blocks`
- `block.json` obligatoire avec `apiVersion: 3`
- Namespace : `g2rd/nom-du-bloc`
- Catégorie custom : `g2rd-blocks` (constante `G2RD_BLOCK_CATEGORY`)
- Textdomain `"g2rd"` dans tous les `block.json`
- Blocs statiques : `edit.js` + `save.js`
- Blocs dynamiques : `edit.js` + `render.php` (pas de `save.js` ou `save` retourne `null`)
- Scripts interactifs : `"script"` dans `block.json` (frontend + canvas éditeur) — `"viewScript"` uniquement si le bloc n'a pas besoin de WYSIWYG dans l'éditeur
- Parité éditeur/frontend : `blockProps` doit avoir les mêmes classes et styles dans `edit.js` et `save.js`
- Dashicons utilisés en frontend → déclarer dans `"style": ["dashicons", "file:./…"]` dans `block.json` (pas d'enqueue global)
- Icône de bloc : toujours utiliser le format objet `{ "src": "dashicon-slug", "foreground": "#FAFAFA", "background": "#2F425D" }` — jamais une chaîne simple

## Enregistrement des blocs

Les blocs sont enregistrés automatiquement par `class-block-editor-autoload.php` :

- Lit tous les sous-dossiers de `/blocks/`
- Valide la présence et la syntaxe de `block.json`
- Compose `theme.json` dynamiquement depuis `theme-settings.json` + `theme-styles.json` + `configuration.json`
- Cache du `theme.json` composé via transients WordPress (invalidation automatique par mtime des fichiers sources)

## theme.json

- Toutes les couleurs, typographies et espacements passent par `theme.json`
- Le `theme.json` final est **composé dynamiquement** via `wp_theme_json_data_theme` filter
- Ne pas modifier `theme.json` directement pour les couleurs/typos — éditer `theme-settings.json`
- Vérifier la compatibilité du JSON après chaque modification des fichiers sources

### Thème enfant : l'enfant l'emporte sur le parent

`BlockEditorAutoload::composeThemeJson()` recompose `settings` + `styles` +
`variations` puis appelle `WP_Theme_JSON_Data::update_with()`, qui **fusionne**
par-dessus les données de l'enfant (il ne remplace pas la couche « theme »). Le
`theme.json` de l'enfant est donc **réinjecté** dans la composition :

- **`settings` de l'enfant** (`mergeChildSettings()`) → prioritaires sur
  `theme-settings.json`. Les listes (`palette`, `fontSizes`…) remplacent
  intégralement celle du parent ; les objets (`custom`, `layout`…) fusionnent clé
  par clé.
- **`styles` de l'enfant** → prioritaires sur `theme-styles.json`, chemin par
  chemin (`array_replace_recursive`) ; les chemins absents chez l'enfant gardent
  la valeur du parent. Avant la correction, tout chemin en collision était
  écrasé par le parent.
- **Variation par défaut** : `add_filter( 'g2rd_default_style_variation', fn() =>
  'client.json' )` applique les `styles` de cette variation (enfant ou parent)
  par-dessus le tout, sans passer par l'éditeur de site. Remplace les copies de
  `apply_default_variation()` (filtre `wp_theme_json_data_theme` priorité 20) des
  enfants, qui continuent de fonctionner. Valeur incluse dans la clé de cache.

**Ordre de chargement** (sous un thème enfant) : `composeThemeJson` passe en priorité 5 ; les
feuilles `header`, `footer`, `micro-interactions` et `accessibility` du parent en priorité 5 ;
le `style.css` de l'enfant (`main`) en 11. `dark-mode.css` reste en 10 : il redéfinit les
variables de palette et doit suivre les styles globaux de WordPress. Les motifs de l'enfant ne sont plus écrasés par ceux du parent de même slug.

Autres points d'entrée pour un enfant, sans contourner le parent :

- **`g2rd_feature_defaults`** / **`g2rd_cpt_defaults`** : valeurs par défaut des
  fonctionnalités (ex. `dark_mode => false`) et des CPT (`enabled => false`). Le
  choix enregistré dans la page d'options garde la main — à préférer aux filtres
  `option_g2rd_theme_features` qui rendaient les interrupteurs inopérants.
- **`--g2rd-float-offset`** (CSS) : remonte d'un coup les boutons flottants du
  parent (accessibilité, haut de page, mode sombre) au-dessus d'une barre fixe.
- **En-tête** : sur un enfant qui livre `parts/header.html` sans
  `header-color.html`, le part `header-color` appelé par les gabarits du parent
  est servi par `header` (`FseSync::normalize_template_part_theme()`).
- **Gabarits** : `FseSync` ne recopie plus aucun gabarit en base, sous le parent
  comme sous un enfant : ces copies masquaient les fichiers à jour, et l'insertion
  sans `wp_slash` effaçait les `\` (`var(u002du002dwp--…)`). Les copies déjà en
  base sur les sites existants ne sont pas purgées par le parent.
- **Version** : `G2RD_THEME_VERSION` (functions.php) = version du **parent**. Ne
  jamais utiliser `wp_get_theme()->get( 'Version' )`, qui renvoie celle de
  l'enfant actif (le `?ver=` des assets du parent ne changeait plus).

### Variations de styles du thème enfant (v1.39.0+)

`composeThemeJson()` charge les variations du **parent puis de l'enfant**
(`<enfant>/styles/*.json`). Les fichiers sont indexés par **nom de fichier** :
un `styles/moovea.json` de l'enfant **remplace** celui du parent, en conservant
sa position dans le sélecteur de styles.

- **Une variation propre à un client vit dans son thème enfant** : elle survit
  aux mises à jour du parent (GitHub Updater remplace tout le dossier du thème)
  et n'apparaît pas dans le sélecteur des autres sites.
- `getThemeJsonCacheKey()` inclut les `mtime` des variations de l'enfant :
  modifier une variation enfant invalide le transient sans purge manuelle.
- Sans thème enfant (`$child_dir === $dir`), le comportement est strictement
  celui d'avant la 1.39.0.

## Thèmes enfants (hors de ce dépôt)

Les thèmes enfants des projets clients ne sont plus versionnés ici : ils sont dans le dépôt
privé de l'agence. Ne pas recréer de dossier `child-themes/` dans ce dépôt public.

Les exclusions de `child-themes` restent en place comme garde-fou : `tools/export-theme.ps1`
(`$excludedFolders`), `.github/workflows/release.yml` (`--exclude="child-themes"`),
`tools/verify-theme-zip.sh` (échec si le dossier apparaît dans l'archive) et les `--ignore`
de `phpcs-security.yml`. Les conserver à chaque refonte du process de release.

## Module MCP (v1.12.0+)

Serveur JSON-RPC 2.0 natif exposant les CPTs et la configuration du thème à des outils IA compatibles MCP (Claude Desktop, Claude.ai).

### Architecture

- **Endpoint** : `POST /wp-json/g2rd/v1/mcp` — dispatch JSON-RPC via `McpServer`
- **Auth** : Bearer token validé par `McpSecurityGate` — jamais de session WP
- **Transport** (`McpEnvironmentPolicy`, avant toute lecture du contenu) : HTTPS obligatoire sauf
  `WP_ENVIRONMENT_TYPE = local` ; `Host` et `Origin` = domaine du site (filtre
  `g2rd_mcp_allowed_hosts` pour les alias) ; requête ≤ 4 Mio (`g2rd_mcp_max_request_bytes`).
  Derrière un proxy : `G2RD_MCP_TRUSTED_PROXIES` (adresses exactes, pas de CIDR), seule condition
  pour lire `X-Forwarded-For` (de droite à gauche) et `X-Forwarded-Proto`.
- **Protocole** : versions classiques `2025-11-25`, `2025-06-18`, `2024-11-05` (négociées à
  `initialize` ; en-tête `MCP-Protocol-Version` inconnu : HTTP 400, erreur `-32022`). GET et DELETE :
  405. `ping` répond sans jeton. Un échec d'outil est un résultat `isError`, un refus d'accès reste
  une erreur JSON-RPC ; `structuredContent` accompagne un résultat objet. La version 2026-07-28
  (sans `initialize`) n'est pas implémentée.
- **Refus** : message générique, HTTP 401 / 403 / 429 / 413 ; la raison détaillée reste au journal.
- **Abilities** : chaque exécution passe par `McpSecurityGate::authorize_wp_user()` (quota par
  utilisateur et journal). Toute nouvelle capacité s'enregistre via `Abilities::register()`.
- **Tokens** : gérés par `McpTokenManager` (création, révocation, purge immédiate en BD)
- **Liaison des jetons** : format `g2rd2_<id public>_<secret 256 bits>` (les `g2rd_` restent
  acceptés). Chaque jeton est lié au site (domaine + blog), à l'environnement et à une version de
  sécurité ; une base clonée sous un autre domaine les refuse. La rotation conserve portée, IP,
  liaison et échéance.
- **Révocation et verrou d'urgence** (administrateur) : `POST /g2rd/v1/mcp-tokens/revoke-all`
  (`user_id` obligatoire, `0` = tous) ; `GET|POST /g2rd/v1/mcp-lock` avec `level` = `off`, `writes`
  (écritures gelées, file d'attente comprise) ou `all`. La constante `G2RD_MCP_LOCK` de
  `wp-config.php` prime si elle est plus stricte. Interface : onglet « Tokens » de la page d'options.
- **Chiffrement** : `McpEncryption` — AES-256-GCM pour l'audit log et les tokens
- **Audit** : `McpAuditLog` — INSERT seul, chaîne HMAC sous verrou, tête signée (suppression de fin
  détectée), conservation 30 jours (1 an pour les écritures autorisées) par `purge()`, suspendue si
  la chaîne est rompue. Détection seulement : du code disposant des clés du site peut tout réécrire.
  `GET|POST /g2rd/v1/mcp-audit/integrity` vérifie, puis repart de la dernière entrée après examen.
- **Confirmation** : `McpConfirmationQueue` — les opérations d'écriture (`editor` scope) passent par une file d'approbation admin
- **Quotas** (`McpRateLimiter`, table `g2rd_mcp_counters`, compteurs atomiques) : par minute, adresse
  60, jeton 60, utilisateur 120, outil 30, écritures 10 (filtre `g2rd_mcp_rate_limits`) ; 4 appels
  simultanés par jeton. 5 jetons faux par adresse puis blocage de 15 min, sans bloquer un jeton
  valide de la même adresse. Le journal ne garde qu'une ligne par blocage.
- **Alertes** : `McpMaintenance` (tâche horaire `g2rd_mcp_maintenance`) purge, vérifie, et envoie à
  `admin_email` les ruptures de chaîne et anomalies graves (`McpAnomalyDetector`), une fois par 6 h.
- **Nouvelle classe** : `vendor/` est versionné ; lancer `composer dump-autoload` et commiter
  `vendor/composer/autoload_classmap.php` et `autoload_static.php`, sinon erreur fatale.
- **Admin REST** : `McpAdminApi` — endpoints `/g2rd/v1/mcp-tokens`, `/mcp-audit`, `/mcp-queue`, `/mcp-anomalies`

### Permissions des jetons (`McpAuthorization`)

- Un jeton créé avec `permissions` n'appelle que les outils de ces permissions (`ext.<outil>` pour un
  outil tiers). `permissions` nul = jeton ancien : tout sauf les outils de `McpAuthorization::EXPLICIT`,
  donc aussi les outils tiers de `g2rd_mcp_abilities`. Colonne : `migrations/004-mcp-token-permissions.php`.
- Un nouvel outil du cœur se déclare dans `EXPLICIT`, jamais dans `LEGACY` (liste figée).
- Un jeton actif se modifie sans changer de clé (`POST /g2rd/v1/mcp-tokens/{id}/permissions`,
  propriétaire seulement, journalisé) : `permissions` et `scope` ; un jeton standard devient
  personnalisé sans retour. L'effet est immédiat, demandes en attente comprises.
- À l'écran, cocher un droit d'écriture coche « lire » sur la même ligne (`togglePermission`) ; le serveur,
  lui, n'ajoute aucun droit, et les jetons existants ne changent pas.
- Contrôle à trois endroits : `tools/list`, appel (chaque opération d'un lot comprise) et
  confirmation dans la file.
- Interface : onglet « Tokens », choix « Standard » ou « Personnalisé » (`TokenPermissions.js`). Les
  permissions d'outils tiers (`ext.*`) ne s'attribuent que par l'API REST.

### Écritures dans les plugins tiers

Désactivées par défaut, toujours confirmées par e-mail, réservées aux jetons ayant la permission.

| Réglage | Classe | Outils |
| --- | --- | --- |
| `mcp_fluent_forms_write` | `McpFluentFormsWrite` | titre et statut d'un formulaire, statut et note d'une entrée |
| `mcp_fluentcart_write` | `McpFluentCartWrite` | note sur une commande |
| `mcp_woo_order_notes` | `McpWooOrderWrite` | note privée sur une commande |
| `mcp_woo_store_write` | `McpWooStore` | catégorie/étiquette, coupon, statut de commande, remboursement enregistré |
| `mcp_fluentcart_store_write` | `McpFluentCartStore` | catégorie/marque, suppression de coupon, statut de commande |
| `mcp_fluent_forms_store_write` | `McpFluentFormsStore` | création d'un formulaire non publié, confirmation, notification vers le site |
| `mcp_fluentcommunity_write` | `McpFluentCommunity` | publication et commentaire |
| `mcp_fluent_notes_write` | `McpFluentSuite` | note interne (contact CRM, ticket) |

FluentCommunity (`McpFluentCommunity`, lectures sous `mcp_fluentcommunity`) : tout passe par les
contrôleurs REST de l'extension, qui appliquent leurs règles d'espace ; requête interne du cadre
remise à vide (`php://input` contient l'enveloppe JSON-RPC). Ni suppression, ni modération, ni
gestion des membres ou des cours.

FluentCRM, FluentSupport, FluentBooking (`McpFluentSuite`) : par les capacités (Abilities API) que
ces extensions déclarent, liste d'outils fixe, champs repris un à un, lecture refusée si la capacité
n'est plus annoncée en lecture seule. Support et Booking n'en déclarent qu'avec leur option MCP, que
le thème n'active jamais. Activer le serveur MCP d'une extension ouvre un accès qui échappe au
verrou, à la révocation et au journal G2RD. FluentSMTP : état des envois seulement.

Export des entrées en clair : réglage `mcp_fluent_forms_export` et permission `fluentforms.entries.export` (traitée comme une lecture : rien n'est modifié).
Les lectures de commandes, ventes, abonnements et formulaires suivent les réglages de lecture.
Une notification ne part que vers l'administrateur ou le domaine du site ; aucune intégration externe.

WooCommerce (`McpWooStore`) : tout passe par `wc/v3` en interne ; lectures (classements, coupons,
taxes et livraison, ventes) sans donnée client ni passerelle. Un remboursement n'envoie **jamais**
d'argent (`api_refund: false`) ; statut et remboursement exigent l'état attendu (rejoués, ils
échouent), risque 3, hors lots ; commande payée obligatoire. Le stock s'écrit par les outils produit. FluentCart (`McpFluentCartStore`) : classes de ressources seulement, **jamais son API REST** (elle lit
la requête HTTP en cours, pas la requête interne) ; pas de remboursement (le sien appelle la
passerelle). Signatures des plugins pour PHPStan : `tools/phpstan-plugin-stubs.php`.

### Registre : lectures, écritures, métadonnées

- Une lecture du cœur s'ajoute à `McpAbilities::readers()` (une fermeture par outil, qui choisit ses
  paramètres) ; une écriture s'ajoute à `McpConfirmationQueue::dispatch_operation()`.
- Les arguments d'une écriture sont validés contre `inputSchema` avant la file, opérations d'un lot
  comprises. Les lectures gardent leurs valeurs de repli.
- `McpAbilities::describe()` : intégration, permission, risque, destructif, idempotent, confirmation,
  déduits de la permission. `tests/phpunit/support/mcp-core-tools.txt` fige portée, capacité et
  permission de chaque outil : toute différence doit être voulue.

### Opérations, confirmations et simulations (`McpOperations`, migration 006)

- Chaque demande porte un identifiant et un **sceau** (jeton, utilisateur, site, outil, arguments,
  risque, `POLICY_VERSION`, échéance) vérifié avant exécution. Changer une règle de confirmation :
  augmenter `POLICY_VERSION`.
- Durée : 1 h, jusqu'à 24 h par le filtre `g2rd_mcp_confirmation_ttl` (secondes) ; 1 h à partir du risque 3.
- Réponse d'une écriture : `operation_id`. Arguments facultatifs `dry_run` (aperçu, rien n'est mis en
  file) et `idempotency_key`. Une demande identique encore en attente n'est pas remise en file.
- Exécution sous verrou MySQL par ressource ; résultat, message et durée conservés.
- `g2rd_get-operation`, `g2rd_list-operations`, `g2rd_cancel-operation` : opérations du jeton
  seulement ; réservés aux jetons personnalisés ayant un droit d'écriture.

### Tâches longues (`McpJobs`, migration 007)

- `g2rd_start-job` : jusqu'à 50 opérations d'un lot, **une** confirmation, puis exécution par
  tranches de 20 s (Action Scheduler s'il est chargé, sinon WP-Cron). Outils : `get-job`,
  `list-jobs`, `cancel-job`, `resume-job`, limités au jeton ; permissions `wordpress.jobs.*`.
- Avant **chaque** opération : verrou d'urgence, jeton actif, permission, sceau, quota d'écritures
  (10/min, la tâche attend). La table ne contient aucun argument (ils restent dans la file).
- Une écriture n'est jamais rejouée : interrompue, elle est marquée « unknown » et la tâche s'arrête ;
  la reprise (3 au plus, 24 h) continue à l'opération suivante. Un arrêt pour verrou, révocation,
  permission ou sceau est définitif. Une tâche à la fois par site.
- `McpAuthorization::is_composite()` désigne les outils porteurs d'opérations (lot, tâche).

### Historique et restauration (`McpHistory`, migration 008)

- Suivis : `update-post` (champs, métadonnées, catégories, étiquettes), `update-post-meta`,
  `update-seo-data`, `update-media`, `update-option`, lots et tâches compris. Valeurs avant/après
  chiffrées, 30 jours. Créations, suppressions, extensions tierces, remboursements et e-mails : non.
- `g2rd_list-changes`, `g2rd_get-change`, `g2rd_restore-change` (confirmée) : changements du jeton
  seulement ; la restauration exige encore le droit de l'outil d'origine et est refusée si un champ
  a changé depuis. Les valeurs de métadonnées ne sont jamais renvoyées.

### Découverte et intégrations complémentaires (`McpIntegrations`, lectures seules)

- `g2rd_list-integrations`, `g2rd_get-capabilities`, `g2rd_get-environment`,
  `g2rd_get-security-status` (`wordpress.site.read`).
- Présents seulement si l'extension est active : `get-acf-fields` (mots de passe masqués),
  `get-translations` (Polylang, WPML par ses filtres publics), `list-events` (The Events Calendar),
  `get-scheduled-actions` (Action Scheduler). Aucune écriture.
- Sans adaptateur : SEOPress Pro, WP Rocket (purge seulement via `g2rd_flush-cache`), SecuPress,
  Imagify, Boxtal, Ultimate Member, WP All Import/Export (payantes ou sans API publique stable).

### Éditeur de site, révisions, commentaires (`McpSiteEditor`)

- 9 lectures et 7 écritures, réservées aux jetons personnalisés (`wordpress.design|history|comments`).
  Écritures confirmées ; `design.write` est au risque 2. L'API REST du cœur exécute sous le compte
  du propriétaire du jeton.
- **Pas de kses** sur les modèles et blocs (il retire `clamp()` et `color-mix()`) : `inspect()`
  refuse scripts, iframes, attributs `on*`, URL exécutables, PHP et HTML incomplet, attributs de
  blocs compris. Toute évolution passe par le cas de `<svg><style>` (seconde analyse). Le rendu\n  retire commentaires et codes courts puis remplace `]]>` : analyser aussi ces variantes, refuser\n  CDATA et `<<` / `<[`. Chaque morceau d'`innerContent` doit être complet seul : un délimiteur placé\n  dans une balise y injecte la sortie du bloc.
- Blocs inconnus : signalés par `g2rd_validate-blocks`, pas refusés.
- Styles globaux : fusion avec l'existant ; CSS libre refusé.
- Révisions et corbeille : contenus publics seulement ; la corbeille restaure en brouillon.

### Termes, menus et rôles (`McpSiteStructure`)

- `list-terms`, `save-term`, `delete-term` : toute taxonomie publique exposée en REST ; `add-menu-item`,
  `delete-menu-item` : menus classiques ; `list-roles` en lecture. L'écriture de termes se limite aux
  taxonomies du cœur et des CPT du thème (celles des extensions gardent leurs outils et réglages). API REST du cœur, sous le compte du
  propriétaire. Écritures confirmées ; suppressions au risque 3, permissions distinctes
  (`wordpress.terms.delete`, `wordpress.menus.delete`).
- `save-menu` crée ou renomme un menu et fixe ses emplacements.

### Comptes, WP-Cron et diagnostics (`McpAccounts`, `McpIntegrations`)

- `create-user`, `update-user` (rôle, nom affiché), `delete-user` (avec réattribution) : jamais le
  propriétaire du jeton ni un compte dépassant les droits Éditeur, rôles limités à ces droits, ni
  mot de passe ni e-mail modifiables, aucune définition de rôle. `run-cron-event` et
  `delete-cron-event` : événement existant seulement ; ceux du cœur, du thème et d'Action Scheduler
  ne se suppriment pas. `get-diagnostics` : chiffres agrégés, ni contenu, ni chemin, ni requête
  (c'est toute la phase « outils développeur » : pas d'exécution de code, de SQL ni de fichiers).

### Confirmation renforcée et permissions publiées

- Risque 3 ou plus (et lot ou tâche portant une telle opération) : le lien de l'e-mail demande le
  mot de passe WordPress ; le bouton de la file d'attente est désactivé. Contrôle dans
  `McpConfirmationQueue::confirm()` / `confirm_by_id()`. Un compte sans mot de passe ne peut pas
  confirmer ces opérations.
- Une permission publiée ne gagne jamais d'outil (`McpReleasedPermissionsTest`) : un nouvel outil
  prend une permission neuve.

### Centre de sécurité (onglet « Sécurité », `McpSecurityCenter`)

- Routes `GET /g2rd/v1/mcp-center/{overview,activity,settings}` (`manage_options`), lecture seule,
  tous jetons confondus : métadonnées seulement, jamais d'arguments ni de valeurs avant/après.
  Ne pas réutiliser ces requêtes dans un outil MCP, qui ne voit que son propre jeton.
- « Tout refuser et révoquer » pose le verrou avant de révoquer.
- Admin React : ajouter les paramètres d'URL REST avec `addQueryArgs` — avec des permaliens
  simples, la route est déjà dans la chaîne de requête.

### Bridge stdio (Claude Desktop)

`tools/g2rd-mcp-bridge.js` est déclaré comme binaire npm (`bin: g2rd-mcp-bridge`).

```bash
# Installation globale (une seule fois depuis la racine du projet)
npm link
# Utiliser directement dans la config MCP Claude :
# command: "g2rd-mcp-bridge"
```

Le bridge détecte les réponses non-JSON-RPC (erreurs WordPress) et les convertit en erreurs JSON-RPC valides avant de les transmettre au client.
`G2RD_MCP_TIMEOUT` (secondes, 30 par défaut, 5 à 600) borne chaque requête ;
`notifications/cancelled` l'interrompt sans réponse. Test : `npm run test:bridge`.

### Scopes de tokens

| Scope | Droits |
| --- | --- |
| `read_only` | `tools/list`, lecture CPTs |
| `editor` | + opérations d'écriture (passe par confirmation admin) |

### Outils composites (1 appel = 1 confirmation = 1 e-mail)

- **`g2rd_create-full-post`** — crée un article complet en une seule opération atomique : article + image à la une (sideload URL avec vérif MIME réelle) + catégories/tags + métas SEO. Orchestré dans `McpConfirmationQueue::exec_create_full_post()` (ordre : image → `wp_insert_post` → image à la une → terms → SEO ; rollback du média si l'insert échoue). Réutilise les helpers partagés `sideload_media_from_url()` et `write_seo_meta()`. Résultat riche affiché sur la page de confirmation + option `g2rd_mcp_last_operation_result`.
- **`g2rd_batch`** — regroupe jusqu'à 20 opérations d'écriture en une confirmation (`exec_batch()` → `dispatch_operation()` par op). Best-effort, statut par op, pas de rollback global, refus des lots imbriqués/outils inconnus.

### Registre d'outils extensible (v1.38.0+)

Le registre de `McpAbilities` est passé au filtre **`g2rd_mcp_abilities`** en fin de constructeur : un plugin (ex. `g2rd-facturation`) enregistre ses propres outils sans modifier le thème.

- Une entrée tierce reprend la forme d'une entrée du cœur (`name`, `description`, `required_scope`, `wp_capability`, `inputSchema`) et ajoute une clé **`callback`** appelable, reçue par `call()` avant son `switch`.
- Signature : `callback( array $args, array $gate_result ): array` — retour `[ 'content' => [ [ 'type' => 'text', 'text' => '…' ] ] ]`, plus `'isError' => true` en cas d'échec. Un retour non-tableau devient une erreur d'outil.
- **Garde-fous** : un nom d'outil du cœur ne peut pas être écrasé ; une entrée sans `callback` appelable ou sans `name`/`description`/`inputSchema` est ignorée ; les portées omises retombent sur `read_only` / `manage_options` (fail-closed).
- L'autorisation n'est pas déléguée : `McpSecurityGate` s'applique avant `call()`. `list_tools()` n'expose ni le `callback` ni les champs de portée.
- **Aucun outil du cœur ne déclare de `callback`** — leur chemin d'exécution est inchangé (vérifié par `McpAbilitiesFilterTest`).
- **Confirmation d'un outil tiers** : `confirm => true` (imposé si `risk >= 2`) met l'appel en file ;
  le registre est relu à l'exécution (`dispatch_external`). Sans `confirm`, exécution immédiate.
- **Nouveaux développements** : `McpSdk::register()` (écriture toujours confirmée, exécution sous le
  compte du propriétaire) plutôt que le filtre à la main.
- Conception, exemple complet et limites : `docs/internal/mcp-extending-tools.md`.

## Module IA (v1.14.0+)

Intégration Claude via WordPress Abilities API, activable depuis la page d'options (clé `enable_ai`).

- **`classes/ai/class-ai-module.php`** — activation, quotas par période, toggle depuis la page d'options
- **`classes/ai/class-ai-client.php`** — client HTTP vers l'API Anthropic (claude-sonnet-4-6 par défaut)
- **`classes/ai/class-ai-rest.php`** — endpoints REST `/g2rd/v1/ai/*` (generate, stream)
- **`classes/ai/class-ai-prompts.php`** — prompts système et templates par bloc (ton, longueur, consignes personnalisées)
- **`G2RDAiInspectorPanel`** — panneau React dans l'inspecteur Gutenberg, intégré dans : Hero, FAQ, CTA Band, Pricing Table, Testimonial, Card
- **Consignes personnalisées** : champ dans les réglages Module IA — contexte site injecté dans le prompt système

## Agent Discovery (v1.7.2+)

`class-agent-discovery.php` expose les métadonnées du site aux agents IA selon les standards ouverts :

- **RFC 8288** : Link headers sur toutes les pages frontend
- **RFC 9727** : Endpoint `/.well-known/api-catalog` (`application/linkset+json`)
- **Markdown** : Négociation de contenu sur `Accept: text/markdown`
- **robots.txt** : Directive `Content-Signal`

## Système de licences

- **`class-surecart-license-manager.php` supprimé** — le système de licence SureCart a été retiré en v1.2.12
- **`class-fluent-cart-support.php`** — intégration FluentCart (remplaçant de SureCart pour les licences)
- **`class-license-manager.php`** — gestionnaire de licences actuel (GitHub Updater)
- **SureCart produits** : le support des produits SureCart (`sc-product`) est **conservé** dans `class-filterable-grid.php` pour les utilisateurs du thème qui utilisent SureCart — ne pas le retirer

## Console G2RD (v1.41.0+)

Toutes les interfaces G2RD vivent sous un **menu de premier niveau « G2RD »** (slug `g2rd`,
`AdminConsole::MENU_SLUG`, position 61) : « Thème » (page d'options React), « Assistant »
(onboarding), puis les extensions (connecteur, facturation…) qui ajoutent leurs sous-menus sur
l'action **`g2rd_console_menu`**. L'ancienne adresse `themes.php?page=g2rd-options` est redirigée.

- **Design** : direction « Verre » (bandeau navy→teal, tuiles de verre, cartes profondes, champs en
  creux) — maquette validée avant tout changement (règle de travail : **maquette d'abord**).
  Tokens dans `blocks/g2rd-options-page/src/style.css` ; polices Instrument Sans + IBM Plex Mono
  self-hostées (`assets/fonts/`), déclarées une seule fois par `ThemeAdmin::registerAdminAssets()`.
- **Pages d'extension** : feuille `g2rd-console` chargée automatiquement sur `toplevel_page_g2rd`
  et `g2rd_page_*` ; `AdminConsole::open( [...] )` / `close()` rendent bandeau, titre, tuiles —
  cf. `docs/internal/console-admin-extensions.md`.
- **Onglets d'extension** dans la page « Thème » : filtre `g2rd_options_external_tabs` +
  `window.G2RDOptions.registerTab({ key, mount })`, groupe « Extensions G2RD ». Contrat
  `window.G2RDOptions.console.version` (= `AdminConsole::CONTRACT_VERSION`, **2**) et classes
  stables listées dans `docs/plugin-wordpress.md` — n'augmenter la version que si une classe du
  contrat change de sens, et annoncer tout renommage dans le changelog.
- **Hub du tableau de bord** : `AdminConsole::renderDashboardHub()` (licence, type de site, file
  MCP, raccourcis du menu) remplace la notice « Type de site non défini ».
- **Cases à cocher WordPress 7.x** : `admin.css` repeint le fond des cases/radios cochés sous
  `body[class*="branch-7"]` uniquement (WordPress 7 dessine la coche en blanc) ; ne jamais
  peindre ce fond sous 6.x. Preuve reproductible par le harnais Playwright du scratchpad.

## Fonctionnalités contrôlées par la page d'options admin

La page d'options React (`blocks/g2rd-options-page/`) gère les features via `ThemeOptions::isFeatureEnabled()`.

| Feature key | Classe PHP | Activée par défaut |
| --- | --- | --- |
| `gsap_animations` | `class-gsap-animations.php` | non |
| `particles_effect` | `class-particules-effect.php` | non |
| `glass_effect` | `class-glass-effect.php` | non |
| `clickable_articles` | `class-clickable-articles.php` | non |
| `accessibility` | `class-theme-setup.php` | **oui** |
| `dark_mode` | `class-dark-mode.php` | **oui** |
| `enable_ai` | `classes/ai/class-ai-module.php` | non |
| `pin_scroll` | `class-pin-scroll.php` | non (nécessite licence) |
| `contact_tracking` | `class-contact-tracking.php` | non (nécessite licence) |
| `patterns_require_license` | (accès patterns) | non |
| `mcp_fluent_forms` | `class-mcp-fluent-forms.php` | non (outils MCP absents tant que désactivé) |
| `mcp_fluentcart_orders` | `class-mcp-fluent-cart-orders.php` | non (idem) |
| `mcp_woo_orders` | `class-mcp-woo-orders.php` | non (idem) |
| `mcp_fluent_forms_write` | `class-mcp-fluent-forms-write.php` | non (idem) |
| `mcp_fluentcart_write` | `class-mcp-fluent-cart-write.php` | non (idem) |
| `mcp_woo_order_notes` | `class-mcp-woo-order-write.php` | non (idem) |
| `mcp_woo_store_write` | `class-mcp-woo-store.php` | non (idem) |
| `mcp_fluentcart_store_write` | `class-mcp-fluent-cart-store.php` | non (idem) |
| `mcp_fluent_forms_store_write`, `mcp_fluent_forms_export` | `class-mcp-fluent-forms-store.php` | non (idem) |
| `mcp_fluentcommunity`, `mcp_fluentcommunity_write` | `class-mcp-fluent-community.php` | non (idem) |
| `mcp_fluentcrm`, `mcp_fluentsupport`, `mcp_fluentbooking`, `mcp_fluentsmtp`, `mcp_fluent_notes_write` | `class-mcp-fluent-suite.php` | non (idem) |

### Suivi des clics de contact (v1.42.0+)

Reprise native de l'extension `g2rd-suivi-contact` 1.2.0 (`ContactTracking`, clé `contact_tracking`, licence requise).

- **Front** : `assets/js/contact-tracking.js` (capture phase, `tel:` / `mailto:` / e-mails obfusqués Cloudflare, `gtag` sinon `dataLayer`, `sendBeacon`), exclu de LiteSpeed.
- **REST** : `POST /g2rd/v1/contact-click` public sans nonce (pages en cache), enum `tel|mail`, 20 clics/IP/min, 204.
- **Données** : option `g2rd_contact_clicks` **identique à l'extension** — un site qui migre garde ses compteurs. Ne pas renommer.
- **Admin** : widget `g2rd_contact_clicks` + puce dans le hub de la console.
- **Coexistence** : si la constante `G2RD_CONTACT_SLUG` de l'extension est définie, le thème ne charge rien et affiche une notice (pas de double comptage).

Ajouter une nouvelle feature : 1) clé dans `FEATURES` (class-theme-options.php) ; 2) `isFeatureEnabled('key')` dans la classe concernée ; 3) icône dashicon dans `FeatureCard.js` ; 4) `npm run build:options`.

## Design system Magic Page (v1.7.3+)

CSS conditionnel chargé uniquement sur les pages utilisant les styles de bloc concernés (via `style_handle` dans `register_block_style()`).

- **Fichier CSS** : `assets/css/magic-page.css` — enregistré via `wp_register_style()`, jamais enqueué globalement
- **Styles de blocs** : `magic-dark`, `magic-light` sur `core/group` ; `neomorphic`, `soft-pressed` sur `core/button`
- **Patterns** : `section-magic-dark.php`, `section-magic-light.php`
- **Tokens** : `blue-dark`, `blue-soft`, `cream`, `muted` dans `theme-settings.json` ; gradients `magic-dark`/`magic-light` ; shadows `magic`/`magic-xl`
- **Principe** : ne jamais enqueuer `g2rd-magic-page` directement — laisser WordPress le charger via `style_handle`

## Design system « WP Manager » (v1.23.0+)

Charte alignée sur le SaaS `wp-manager.g2rd.fr` (échelle Tailwind), 100 % FSE / tokens.

- **Palette** (`theme-settings.json`) : `primary` navy `#0f172a`, `secondary` lime `#a3e635`, `accent` magenta `#ec4899`, `accent-2` violet `#a855f7`, `white`, `cream` `#f8fafc`, `muted` `#64748b`, `blue-dark` `#020617`, `blue-soft` `#1e293b` + slugs sémantiques `border` `#e2e8f0`, `surface` `#f1f5f9`, `success`, `warning`, `danger`.
- **Dégradé « action »** : slug `secondary` = `#db2777 → #9333ea` (assombri pour contraste **AA** du texte blanc).
- **Variations de styles** (enregistrées dans `class-block-styles.php` › `registerSectionStyles()`, **stylées uniquement en `theme.json`**, zéro CSS) :
  - `core/group` : `is-style-section-dark`, `is-style-card`, `is-style-card-dark`, `is-style-card-action`.
  - `core/button` : `is-style-action` (dégradé), `is-style-ghost`, `is-style-outline` (fond transparent).
- **Animations** : section dédiée dans `style.css` (hover lift cartes/boutons, halo radial des sections sombres via `color-mix`) — **exception CSS globale justifiée** (`:hover`/`transform` impossibles en theme.json), `var(--wp--…)` uniquement, respect de `prefers-reduced-motion`.
- **Globe géodésique filaire** (rappel du fond wp-manager) : SVG icosphère `assets/img/wire-globe.svg` (généré, traits blancs sur transparent) utilisé en **`mask`** sur `.is-style-section-dark.g2rd-globe-bg::after` → la couleur suit le token `secondary` (lime) du style actif. Décoratif (`z-index:-1`, `pointer-events:none`), rotation lente 90 s, désactivé en `prefers-reduced-motion`. Activer en ajoutant la classe `g2rd-globe-bg` à un groupe `is-style-section-dark` (par défaut sur `section-hero.php`).
- **Patterns** : tous les `section-*` et `card-*` sont modernisés au modèle (pill eyebrow lime, titres à soulignement lime, cartes `is-style-card`, CTA sombres + bouton `is-style-action`). Anciens slugs périmés (`main`, `base`, `tertiary`, `main-accent`, `border-dark`, `spacing|large/medium/small`) purgés.
- **RGAA (impératif)** : le **lime est un aplat** (fond de bouton/badge avec texte navy) — **jamais en texte sur fond clair** ; texte blanc uniquement sur le **dégradé assombri** ou sur navy ; liens en `accenthover` `#db2777` (AA). Vérifier chaque combinaison à la construction.
- **Docs design** : `DESIGN_AUDIT.md` (extraction + mapping FSE) et `CHANGELOG_DESIGN.md` (exclus du ZIP de prod).

## CI / Qualité PHP

### Branch protection de `main`

`main` est protégé (depuis 2026-07-17) avec **required status checks** : `WordPress checks` (build) et `PHPCS WordPress Standards`. Une PR au rouge ne peut plus être fusionnée — c'est précisément ce qui manquait quand un bump majeur `@wordpress/scripts` 33.0.0 au CI rouge a été auto-mergé par Dependabot et a cassé le build de `main`.

- **`enforce_admins` est volontairement à `false`** : le process de release pousse **directement sur `main`** (commits `chore:` puis `release:`), les admins doivent donc pouvoir bypasser les checks. Ne pas l'activer sans revoir tout le process de release.
- Ne **jamais** exiger un check conditionnel (`Symfony checks`, `Angular checks`, `Playwright E2E`…) : il est skippé sur ce projet et bloquerait les PR indéfiniment.
- Les bumps **majeurs** de `@wordpress/scripts` sont ignorés par Dependabot (`.github/dependabot.yml`) — une montée majeure de la chaîne de build se fait à la main, avec migration et tests.

### auto-tag.yml

Déclenché à chaque push sur `main`. Détecte les messages de commit préfixés `release:`, lit la version dans `style.css`, crée le tag `vX.Y.Z` et déclenche `release.yml` en chaîne.

### release.yml

Déclenché sur tag `v*` ou manuellement. Exécute : checkout → Node 20 → `npm ci` → `npm run build` → génère un ZIP de production (exclut `src/`, `node_modules/`, `.git/`, `docs/`, `.claude/`) → crée une GitHub Release → notifie g2rd.fr via webhook HMAC-SHA256.

### phpcs-security.yml

Le workflow `.github/workflows/phpcs-security.yml` exécute 3 jobs à chaque push/PR sur `main` :

1. **PHPCS WordPress Standards** — utilise `phpcs.xml.dist` (scope : `./classes`, `./functions.php`, `./includes`)
2. **PHPCS Security Audit** — utilise `phpcs-security.xml` (standard `Security` avec exclusions faux positifs)
3. **PHPCompatibility** — standard `PHPCompatibilityWP`, testVersion `8.0-`

```yaml
# Suppression des warnings Node.js 20 dans GitHub Actions
env:
  FORCE_JAVASCRIPT_ACTIONS_TO_NODE24: true
```

**`phpcs-security.xml`** — exclusions validées (ne pas supprimer) :

- `Security.BadFunctions.FilesystemFunctions` — faux positif sur `file_exists`, `filemtime`, `glob`, `is_dir` avec chemins WordPress internes contrôlés
- `Security.BadFunctions.CallbackFunctions` — faux positif sur `array_map('trim', ...)` avec fonctions PHP natives
- `PHPCS_SecurityAudit.BadFunctions.PregReplace.PregReplaceWeird` / `PregReplaceDyn` — `phpcs:ignore` ciblés dans 3 fichiers (`class-block-styles.php`, `class-block-stylesheets.php`, `class-clickable-articles.php`) — CSS minification interne et pattern via `preg_quote()`, pas de modificateur `/e`
- Mêmes exclusions ciblées dans `class-mcp-site-editor.php` (motifs constants), et `FunctionHandlingFunctions.WarnFunctionHandling` dans `class-mcp-integrations.php` (noms tirés d'une constante). Reproduire la CI avec PHPCS 3.13.6 : la 4.0.4 ne signalait rien.

### sbom.yml

Génère un SBOM (Software Bill of Materials) — inventaire des dépendances pour la traçabilité de sécurité.

## Performance

- Scripts non critiques : stratégie `defer` native WP 6.4+ (`wp_script_add_data($handle, 'strategy', 'defer')`) — pas de `str_replace` sur les balises script
- Assets conditionnels : charger avec `has_block()` — ne jamais enqueuer inconditionnellement un CSS/JS lié à un bloc
- Images : `loading="lazy"` systématique, `fetchpriority="high"` sur les images LCP
- Polices : `<link rel="preload" … fetchpriority="high">` pour la police principale
- Preconnect : `<link rel="preconnect">` pour les CDN tiers (cdn.jsdelivr.net, etc.)
- `wp_head` : supprimer les balises inutiles (wp_generator, wlwmanifest, rsd_link, liens REST)
- Fusionner les callbacks `render_block` quand plusieurs filtres s'appliquent au même hook
- Effet particules : désactivé automatiquement pour Google PageSpeed Insights et Lighthouse (v1.0.8+)
- **will-change** : déclarer uniquement sur `:hover` / `:focus`, jamais sur les éléments statiques — évite la saturation GPU sur les pages avec beaucoup de cartes ou boutons
- **Scroll listeners** : toujours utiliser `{ passive: true }` + `requestAnimationFrame` throttle pour les callbacks scroll
- **Preload CDN** : les `<link rel="preload">` doivent pointer vers la même URL que le `<script src>` — si les scripts viennent d'un CDN, le preload doit utiliser l'URL CDN avec `crossorigin="anonymous"`, pas un chemin local

### Compatibilité LiteSpeed Cache

LiteSpeed Cache convertit tous les scripts en `type="litespeed/javascript"` (defer JS), y compris les scripts de données localisées (`-js-extra`). Cela crée des erreurs si un script principal s'exécute avant que ses données soient disponibles.

- **Exclusion via filter** : `ScriptsManager::excludeFromLitespeed()` exclut `dark-mode.js`, `accessibility.js` et `fluent-cart` de l'optimisation LiteSpeed via le filtre `litespeed_optm_js_exc`
- **Anti-FOUC dark mode** : script inline dans `<head>` (priorité 1) via `DarkMode::outputAntiFoucScript()` — lit `localStorage` et applique `data-theme="dark"` avant le rendu, indépendamment de LiteSpeed
- **Preload + LiteSpeed** : ne pas ajouter de `<link rel="preload">` pour des scripts que LiteSpeed peut bundler — ils deviennent des 404 ou des warnings "not used within a few seconds"

## Export production

```powershell
# Depuis la racine du projet (PowerShell)
.\tools\export-theme.ps1
# Génère : C:\Users\gerar\Downloads\DeveloppementWeb\G2RD-theme.zip
# Après tout déplacement/renommage du dossier : relancer `npm link` (sinon le bridge MCP crashe)
```

## Workflow

- **Travailler directement sur `main`, le moins de branches possible** (règle du 2026-10-30) :
  pas de branche par fonctionnalité, correctif ou alerte Dependabot. Commits locaux dès qu'un
  lot est vérifié, push uniquement sur accord explicite, puis contrôle de la CI de `main`.
  Valider en local avant le commit ce que la CI vérifierait (tests, PHPCS, `npm run build`,
  `npm audit`), puisqu'aucune PR ne filtre plus le changement.
- Tester chaque bloc dans l'éditeur Gutenberg ET sur le front avant commit
- Vérifier le rendu responsive sur mobile, tablette et desktop
- Messages de commit en français, format : `type: description courte`
  - `feat:` nouvelle fonctionnalité
  - `fix:` correction de bug
  - `style:` modification visuelle
  - `refactor:` restructuration du code
  - `release:` montée de version (commit vide — déclenche auto-tag.yml)
  - `chore:` préparation release ou maintenance (ne déclenche PAS auto-tag.yml)
  - `docs:` documentation
- **Ne jamais monter de version sans confirmation explicite de l'utilisateur**
- Ne jamais modifier les fichiers dans `/node_modules` ou `/vendor`

## Compatibilité

- WordPress 6.6+ minimum (testé jusqu'à 7.0)
- PHP 8.0+
- Node.js >= 20.19.0
- Navigateurs : 2 dernières versions majeures (Chrome, Firefox, Safari, Edge)

## SEO

- Balisage sémantique HTML5 dans tous les templates
- Structure de titres hiérarchique (un seul h1 par page)
- Attributs `alt` obligatoires sur les images
- Performances : `loading="lazy"` sur les images, scripts frontend via `script` (WYSIWYG) ou `viewScript` (frontend uniquement)

## Réponses attendues

- Code prêt à copier-coller, directement exploitable
- Commentaires en français dans le code
- Toujours fournir le chemin du fichier concerné
- Expliquer les choix techniques brièvement

## Skills disponibles

Invoquer avec `/nom-du-skill` pour charger un contexte expert spécialisé.

| Skill | Quand l'utiliser |
| --- | --- |
| `/wordpress-pro` | Tout ce qui touche WordPress : hooks, REST API, sécurité WP, WooCommerce, performance, WPCS |
| `/react-best-practices` | Optimisation spécifique des blocs Gutenberg React : éviter les waterfalls, bundle, rendering |
| `/frontend-design` | Création d'interfaces visuellement distinctives, direction artistique, composants UI |
| `/code-reviewer` | Revue de code : qualité, sécurité, bonnes pratiques, checklist PR |
| `/security-review` | Audit de sécurité complet sur les changements en cours (OWASP, nonces, capabilities) |
| `/web-security-testing` | Tests de sécurité OWASP Top 10 : injection, XSS, authentification, contrôle d'accès |
| `/production` | **Release** : bump version, changelog README, PHPCS, build, ZIP, commit `release:` |
| `/simplify` | Revue du code modifié : qualité, réutilisation, efficacité — puis correction |
| `/review` | Revue d'une Pull Request GitHub |
| `/update-config` | Configurer Claude Code (hooks, permissions, settings.json) — automatisations récurrentes |
| `/fewer-permission-prompts` | Ajouter des permissions allowlist pour réduire les prompts répétitifs |
| `/schedule` | Créer un agent planifié (cron) pour des tâches récurrentes automatisées |
| `/find-skills` | Trouver et installer un skill Claude Code par description fonctionnelle |
