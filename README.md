# G2RD Theme (FSE)

[![Smart CI](https://github.com/SebG2RD/g2rd-theme/actions/workflows/smart-ci.yml/badge.svg)](https://github.com/SebG2RD/g2rd-theme/actions/workflows/smart-ci.yml)
[![Release](https://github.com/SebG2RD/g2rd-theme/actions/workflows/release.yml/badge.svg)](https://github.com/SebG2RD/g2rd-theme/actions/workflows/release.yml)
[![PHPCS & sécurité](https://github.com/SebG2RD/g2rd-theme/actions/workflows/phpcs-security.yml/badge.svg)](https://github.com/SebG2RD/g2rd-theme/actions/workflows/phpcs-security.yml)
[![Auto-tag](https://github.com/SebG2RD/g2rd-theme/actions/workflows/auto-tag.yml/badge.svg)](https://github.com/SebG2RD/g2rd-theme/actions/workflows/auto-tag.yml)

| | |
| --- | --- |
| **Version actuelle** | **1.48.0** (voir aussi `style.css` et `package.json`) |
| **Licence** | [EUPL-1.2](LICENSE) |
| **WordPress minimum** | **6.6** |
| **PHP minimum** | **8.0** |
| **Node.js minimum** | **18** (npm **8+**) |

Thème WordPress **Full Site Editing** pour sites vitrines, portfolios et agences : templates FSE, blocs G2RD, options en React et qualité de code suivie en CI.

---

## Intro

G2RD Theme fournit une base **FSE** (templates, parties, variations) et une collection de **blocs Gutenberg** orientés métier (SEO, GEO, mise en page, contenus dynamiques). Le dépôt inclut scripts de build, tests ciblés et workflow de **release** (ZIP + GitHub Releases).

---

## Pour qui

- **Agences / freelances** qui livrent des sites WordPress FSE avec des blocs sur mesure.
- **Clients finaux** qui veulent éditer le site dans l’éditeur sans toucher au code (après formation légère).
- **Développeurs** qui clonent le repo pour compiler les blocs, lancer les audits et contribuer.

---

## Ce qui est inclus

- **FSE** : `templates/`, `parts/`, `patterns/`, `styles/`, `theme.json` + composition via `theme-settings.json` / `theme-styles.json`.
- **Blocs** : dossier `blocks/` (workspaces npm), manifest généré, build via `@wordpress/scripts`.
- **PHP** : classes sous `classes/` (autoload Composer), `functions.php`, CPT optionnels, intégrations documentées dans le code.
- **Qualité** : PHPCS (WordPress + sécurité + compat PHP), tests JS blocs, Smart CI sur `main` / `develop`.
- **Documentation** : `docs/` — **[guides client (installation, licence, blocs, SEO, GEO…)](docs/client/README.md)** ; côté technique : [Licences](docs/licensing.md), [Standard blocs](docs/blocks/README.md), [CLAUDE.md](CLAUDE.md) pour les conventions du repo.

---

## Ce qui est premium

- **Blocs G2RD** (`g2rd/*`) : fonctionnalités avancées ; sans licence active, le thème reste utilisable mais l’insertion de nouveaux blocs premium peut être restreinte (voir comportement dans `class-block-editor-autoload.php` et [docs/licensing.md](docs/licensing.md)).
- **Mises à jour automatiques** depuis GitHub : liées à une **licence valide** (FluentCart côté boutique G2RD).
- **SureCart** : conservé uniquement pour **compatibilité** de certains contenus (ex. produits), pas pour les nouvelles licences — détail dans [docs/licensing.md](docs/licensing.md).

---

## Installation développeur

```bash
git clone https://github.com/SebG2RD/g2rd-theme.git
cd g2rd-theme
npm install
composer install
```

- PHP **8.0+**, WordPress **6.6+**, Node **20.19+**.
- Pour un site local : activer le thème comme tout thème WordPress (dossier dans `wp-content/themes/` ou ZIP fourni par une release).

---

## Build et release

| Action | Commande / déclencheur |
| --- | --- |
| Compiler tous les blocs | `npm run build` |
| Watch développement | `npm run start` |
| Un bloc (exemple) | `npm run build:faq` |
| Audits npm / blocs | `npm run audit:blocks`, `npm run test:blocks` |
| Qualité PHP | `composer run phpcs`, `composer run phpstan`, `composer run phpunit` |

**Release** : push d’un tag `v*` (ex. `v1.6.9.5`) déclenche [`.github/workflows/release.yml`](.github/workflows/release.yml) — build, `npm audit`, `composer audit`, vérification des versions, ZIP propre, test d’activation WordPress, GitHub Release + notification g2rd.fr.

Alignement des versions : `style.css`, `package.json`, `readme.txt` (`Stable tag`), `composer.json` (`extra.g2rd_theme_version`) — script [`tools/verify-release-version.sh`](tools/verify-release-version.sh).

**Historique des versions** : [changelog.txt](changelog.txt) et [Releases GitHub](https://github.com/SebG2RD/g2rd-theme/releases) (notes détaillées par version).

---

## Architecture (vue d’ensemble)

```text
g2rd-theme/
├── assets/           # CSS/JS compilés, images, polices
├── blocks/           # Blocs Gutenberg (un dossier par bloc + workspaces)
├── classes/          # Logique PHP (FSE, options, licence, CPT, etc.)
├── includes/         # Fichiers inclus (ex. licence)
├── parts/ templates/ patterns/ styles/   # FSE
├── theme.json        # Base FSE (complétée à l’exécution)
├── theme-settings.json / theme-styles.json
├── functions.php
└── tools/            # Scripts de vérification (release, versions, ZIP)
```

- Point d’entrée : [`functions.php`](functions.php) + autoload Composer.
- Détails techniques et conventions : [**CLAUDE.md**](CLAUDE.md).

---

## Roadmap

- Poursuivre la **documentation par bloc** et l’audit [`docs/blocks/README.md`](docs/blocks/README.md).
- **Modularisation** progressive (thème “design” vs extensions “suite / blocs / licence”) pour isoler les risques.
- Renforcer les **tests** (PHP + éditeur) sur les blocs les plus utilisés.
- Suivre les évolutions **Gutenberg** / **WordPress** et ajuster dépréciations + `theme.json`.

---

## Support

- **Documentation** : dossier [`docs/`](docs/) et ce README.
- **Bugs / évolutions** : [Issues GitHub](https://github.com/SebG2RD/g2rd-theme/issues).
- **Clients** : espace **G2RD (FluentCart)** pour licence et téléchargements.

---

## Crédits

- Développement : **Sebastien GERARD** — [g2rd.fr](https://g2rd.fr)
- Basé sur **WordPress** FSE et l’écosystème **@wordpress/scripts**.

---

## Changelog

### **1.48.0**

- **MCP — Droits d'un token** : les droits et la portée d'un token actif se modifient sans changer sa clé (onglet « Tokens », « Modifier les droits »). Réservé à son propriétaire et journalisé ; un token « Standard » devient « Personnalisé ».
- **MCP — Écriture et lecture** : cocher un droit d'écriture coche la lecture correspondante. Les tokens existants ne gagnent aucun droit.
- **Traductions** : catalogue mis à jour.

### **1.47.0**

- **MCP — Confirmation renforcée** : les opérations les plus sensibles (suppression d'article ou de média, remboursement, comptes, WP-Cron) demandent le mot de passe WordPress. Les demandes en attente à la mise à jour sont refusées : à redemander.
- **MCP — Centre de sécurité** : nouvel onglet « Sécurité » (état, intégrité du journal, anomalies, activité des tokens en consultation, quotas, coupure complète).
- **MCP — Outils** : WooCommerce, FluentCart, Fluent Forms, FluentCommunity, FluentCRM, Support, Booking, SMTP, éditeur de site, termes, menus, comptes et diagnostics. Les écritures restent confirmées ; celles des extensions sont désactivées par défaut. Les permissions déjà accordées ne gagnent aucun outil.
- **MCP — Opérations** : suivi, simulation, tâches en arrière-plan, historique et restauration.
- **MCP — Protocole** : versions 2025-11-25, 2025-06-18 et 2024-11-05.
- **Fix — Audit** : le journal s'affichait toujours vide.
- **Fix — Permaliens simples** : les écrans Audit et File ne chargeaient pas.
- **Fix — E-mails de confirmation** : une valeur ne peut plus ajouter de ligne au récapitulatif.

### **1.46.1**

- **MCP — Tokens** : après « Créer le token », la page défile jusqu'au token (affiché une seule fois) et jusqu'aux messages d'erreur, qui apparaissaient hors de l'écran.

### **1.46.0**

- **MCP — Tokens** : liés au domaine et à l'environnement du site, secret de 256 bits, préfixes en clair effacés de la base. Un changement de domaine impose de recréer les tokens, et le retour à la 1.45.0 n'est pas pris en charge.
- **MCP — Verrou d'urgence et révocation** : écritures gelées ou tout bloqué, révocation par utilisateur ou globale, depuis l'onglet « Tokens ».
- **MCP — Permissions** : un nouveau token peut être limité à des droits précis. Le droit « Articles et pages » couvre les types de contenu publics, hors produits et médias.
- **MCP — Écritures** (désactivées par défaut, confirmées par e-mail) : titre et statut d'un formulaire Fluent Forms, statut et note d'une entrée, note de commande FluentCart et WooCommerce.
- **Traductions** : catalogue mis à jour.

### **1.45.0**

- **MCP — Fluent Forms** : lecture des formulaires et des entrées, les réponses libres restent masquées.
- **MCP — commandes FluentCart et WooCommerce** : lecture des montants, statuts et produits, sans donnée client.
- **Réglages** : chacune de ces trois lectures s’active dans la page d’options et reste désactivée par défaut. Aucune écriture.

### **1.44.10**

- **Sécurité — MCP** : contrôles renforcés sur les requêtes entrantes (adresse du client, hôte, origine, taille) et sur le bridge.
- **À savoir avant la mise à jour** : le serveur MCP exige désormais HTTPS, sauf si `WP_ENVIRONMENT_TYPE` vaut `local`. Derrière un proxy ou un CDN qui termine le TLS, déclarer son adresse dans `G2RD_MCP_TRUSTED_PROXIES`, sinon les requêtes MCP sont refusées.
- **Codes de réponse** : un refus renvoie un message générique avec le code 401, 403, 413 ou 429.
- **Capacités WordPress** : elles passent par le même quota et le même journal que les outils MCP.

### **1.44.9**

- **Sécurité — bloc API** : les identifiants configurés en mode serveur ne sont plus publiés dans la page. Si vous les avez utilisés, renouvelez ces clés.
- **Sécurité — proxy du bloc API** : les redirections du service distant sont refusées.
- **Sécurité — carousel** : les liens et extraits affichés ne peuvent plus exécuter de script.
- **Animation au défilement** : une seule animation, non retardée par LiteSpeed.
- **Traduction** : chargement des traductions JavaScript depuis WordPress 6.6, titres de motifs traduits et mis en cache par langue, domaines corrigés (carousel, effet de verre, particules). Le thème n’est pas encore entièrement traduisible.

### **1.44.8**

- **Sécurité — envoi de médias par MCP** : l’extension et le contenu réel du fichier sont vérifiés avant l’import ; les SVG ne sont plus acceptés.
- **Sécurité — SVG** : dans la médiathèque, l’envoi de SVG est réservé aux comptes disposant de `manage_options` et `unfiltered_html`.
- **Sécurité — confirmation MCP** : le lien reçu par e-mail exige un administrateur et un clic de validation ; une demande dont le jeton est révoqué ou expiré n’est plus exécutée.
- **Sécurité — lecture MCP** : les types de contenu non publics, les contenus protégés et les métadonnées privées demandent le droit de les modifier ; un jeton en lecture seule ne reçoit plus les e-mails ni les identifiants des utilisateurs.

### **1.44.7**

- **Fix — bandeau cookies** : les boutons flottants (accessibilité, haut de page, mode sombre) se placent au-dessus du bandeau SEOPress tant qu’il est affiché, et le panneau d’accessibilité reste dans l’écran.

### **1.44.6**

- **Thèmes enfants** : le parent ne prend plus le dessus. Les feuilles d’en-tête, de pied de page, d’accessibilité et d’animations du parent se chargent avant celles de l’enfant, le `style.css` de l’enfant passe après elles, et le `theme.json` comme les motifs de l’enfant ne sont plus écrasés.
- **Avis Google** : le nombre d’avis et les textes en cache sont aussi écrits dans la page, dans un `<noscript>`, pour les robots et outils d’audit sans JavaScript. Aucun changement pour les visiteurs.
- **Fix — éditeur** : suppression de 69 attributs JSX en double et correction de l’ordre des hooks du panneau IA.
- **Outillage** : alertes de dépendances de build corrigées (domutils, postcss-selector-parser).

### **1.44.5**

- **Sécurité — avis Google** : l'endpoint public `/g2rd/v1/google-reviews` n'est plus un moyen de consommer le quota de l'API Google ni de remplir `wp_options`. Le Place ID est validé par format ; les appels sortants sont plafonnés (10 par heure et par IP, 60 par heure pour le site) ; les copies permanentes sont limitées à 50. Quand la limite est atteinte, la copie conservée est servie, sinon la réponse est un `429`. Les avis déjà en cache ne comptent pas.
- **Sécurité — licences** : la limite de débit des routes `activate` et `check`, et l'IP enregistrée à l'activation, se fondent sur `REMOTE_ADDR`. L'en-tête `X-Forwarded-For`, que le client peut changer à chaque requête, n'est plus utilisé. Derrière un CDN ou un proxy, le filtre `g2rd_client_ip` permet d'indiquer l'en-tête de confiance de l'hébergeur.
- **Graphiques** : chart.js passe en 4.6.3.
- **Outillage** : alertes de dépendances de build corrigées (glob, css-what, parse5, semver) ; Node 20.19 minimum.
- **Tests** : `PublicEndpointLimitsTest` (9 tests) couvre ces limites.

### **1.44.4**

- **Fix outils MCP (écriture)** : les pages, articles, produits et projets enregistrés par les outils MCP gardent leurs barres obliques inverses. Jusqu'ici, WordPress les retirait à l'enregistrement : les attributs de blocs échappés (`\u002d` pour `--`, par exemple `g2rd-btn--accent`) devenaient `u002d`, et l'éditeur affichait ces blocs comme invalides. Les données passent désormais par `wp_slash()` avant `wp_insert_post()` et `wp_update_post()`.
- **Fix `g2rd_update-post-meta`** : une valeur JSON (objet ou tableau, comme la galerie d'un produit FluentCart) est enregistrée comme un tableau PHP, chaque valeur étant nettoyée. Elle était jusqu'ici stockée comme du texte, illisible pour l'extension.
- **Tests** : 4 tests de non-régression (`McpSlashesTest`), doublures `wp_slash`, `map_deep` et `wp_unslash` alignées sur WordPress.

### **1.44.3**

- **Fix gabarits FSE** : activer le thème ne supprime plus les gabarits et parties personnalisés dans l'éditeur de site. Jusqu'ici, passer sur un autre thème puis revenir effaçait définitivement toutes ces personnalisations ; seuls les brouillons automatiques sont désormais nettoyés à l'activation, comme à chaque nouvelle version.

### **1.44.2**

- **Fix gabarits FSE** : une mise à jour du thème ne vide plus la corbeille des gabarits et des parties. Jusqu'ici, le premier passage dans l'administration après chaque nouvelle version supprimait définitivement les gabarits mis à la corbeille ; ils restent désormais restaurables pendant les 30 jours de la corbeille de WordPress. Seuls les brouillons automatiques sont encore nettoyés.

### **1.44.1**

- **Fix gabarits FSE** : le thème ne recopie plus ses gabarits et ses parties en base de données à chaque mise à jour. Ces copies masquaient les fichiers à jour du thème, et l'insertion effaçait leurs barres obliques inverses : sur `archive` et sur les gabarits d'archive et de contenu des CPT (portfolio, prestations, qui-sommes-nous), les couleurs `var(--wp--preset--…)` devenaient invalides. Les copies déjà enregistrées en base ne sont pas supprimées par cette mise à jour.
- **Maintenance** : chart.js 4.6.2 (bloc Graphiques).

### **1.44.0**

- **Fix compteur** : plus de valeurs aberrantes (ex. « -2 386 974 € ») chez Googlebot et les navigateurs sans tête — l'animation part du premier rafraîchissement d'écran et reste bornée entre la valeur de départ et la valeur finale. Dans l'éditeur, l'observateur ne relance plus une recherche dans toute la page à chaque mutation du DOM.
- **Compteur — balise du libellé** : nouveau réglage « Balise du libellé » (Paragraphe recommandé, H2 à H6, div, span) pour ne plus casser la hiérarchie des titres (SEO, RGAA). Par défaut `h3` : les blocs existants ne changent pas.
- **Performance** : seules les polices du style actif sont préchargées (texte, puis h1 ou titres ; fichiers WOFF2 locaux uniquement ; filtre `g2rd_preload_fonts`). Inter et Plus Jakarta Sans ne sont plus téléchargées sur les variations qui ne s'en servent pas. L'image LCP est exclue du lazy load de LiteSpeed Cache (`data-no-lazy`).
- **Fix fil d'Ariane** : JSON-LD conservé avec SEOPress quand son option fil d'Ariane est désactivée ; filtre `g2rd_breadcrumb_seo_plugin_handles_schema`.
- **Fix mode maintenance** : `noindex, nofollow` sur la page d'attente et sur la redirection.
- **Accessibilité** : les boutons A- / A+ du widget d'accessibilité sont nommés pour les lecteurs d'écran.
- **Variation de styles** : Créa Pub.
- **Maintenance** : dépendances de build corrigées (http-proxy-middleware, websocket-driver, ws, cross-spawn, terser, webpack-dev-middleware, minimatch), PHPUnit 10.5.67, PHPStan 2.3.7 ; aucun fichier livré concerné.

### **1.43.0**

- **Fix visibilité par appareil** : un bloc masqué restait visible sur le site (classe jamais posée sur les blocs statiques, CSS non chargée dans les gabarits et template parts). Dans l'éditeur, il ne disparaît plus : il reste affiché, grisé et entouré d'un tireté. L'aperçu des blocs rendus par le serveur (Archives, Calendrier…) n'est plus refusé quand un réglage est posé. Même correctif pour l'infobulle.
- **Fix menu mobile** : les boutons flottants (accessibilité, haut de page, mode sombre) ne recouvrent plus le menu ouvert, et un en-tête collant flouté ne réduit plus le panneau à sa propre hauteur.
- **Thèmes enfants** : le parent ne prend plus le dessus. Les `styles` du `theme.json` de l'enfant l'emportent ; ses gabarits ne sont plus masqués par des copies du parent en base ; son en-tête remplace `header-color` sur les gabarits du parent ; le `?ver=` des CSS/JS du parent suit enfin la version du parent (`G2RD_THEME_VERSION`).
- **Thèmes enfants — nouveaux réglages** : filtres `g2rd_default_style_variation` (charte par défaut), `g2rd_feature_defaults` et `g2rd_cpt_defaults` (valeurs par défaut, le choix de la page d'options garde la main), variable CSS `--g2rd-float-offset` (remonte les boutons flottants).
- **Fix cache** : la version Markdown d'une page (agents IA) n'est plus jamais mise en cache — LiteSpeed ou un CDN pouvait la resservir aux visiteurs en texte brut.
- **Accessibilité** : le logo lié à l'accueil reçoit le nom du site en texte alternatif quand il n'en a pas (RGAA 6.2).
- **Maintenance** : dépendances de build corrigées (qs, follow-redirects, minimatch), PHPUnit 10.5.66 ; aucun fichier livré concerné.

### **1.42.0**

- **Suivi des clics de contact** : nouvelle fonctionnalité de l'onglet Éditeur, désactivée par défaut et réservée aux sites sous licence. Elle compte les clics sur les liens téléphone et e-mail, y compris les adresses obfusquées par Cloudflare. Elle envoie `clic_telephone` / `clic_email` à Google Analytics (gtag) ou Google Tag Manager (dataLayer) et tient un compteur local par mois et par type.
- **Tableau de bord** : widget « Clics de contact » (mois en cours et cumul, téléphone et e-mail séparés) et puce « N clics de contact ce mois-ci » dans le hub G2RD.
- **Migration** : remplace l'extension `g2rd-suivi-contact`. Les compteurs existants sont repris tels quels. Tant que l'extension reste active, le thème s'efface et affiche une notice invitant à la désactiver, sans double comptage.
- **Sécurité** : endpoint public `POST /g2rd/v1/contact-click` limité à `tel|mail` et à 20 clics par IP et par minute. Aucune IP n'est stockée.
- **Maintenance** : chart.js 4.6.1 et dépendances de build mises à jour (body-parser, serialize-javascript, fast-uri, dotenv), qui corrigent les alertes Dependabot.

### **1.41.2**

- **Accessibilité** : les interrupteurs de la console ont une zone cliquable de 44 × 44 px (WCAG 2.5.5), dessin inchangé — l'input invisible de `FormToggle` déborde de 9 px en haut et en bas ; dans le panneau des types de contenus, les interrupteurs passés à la ligne sont espacés de 18 px pour que leurs zones ne se chevauchent pas.
- **Fix** : la barre « Modifications non enregistrées » ne s'affiche plus sur les onglets d'extension (Manager G2RD…), dont elle masquait le bas du panneau ; la puce « Non enregistré » du bandeau signale toujours une modification du thème en attente.
- **Maintenance** : dépendances de build mises à jour (follow-redirects, markdown-it, launch-editor, zod, @playwright/test, dotenv) — corrige les alertes Dependabot ; aucun fichier livré concerné.

### **1.41.1**

- **Fix** : la navigation de la console et l'aperçu en direct de la page de connexion suivent le défilement (un `overflow: hidden` neutralisait `position: sticky` ; la colonne de l'aperçu s'étire sur toute la hauteur de la grille).
- **Fix** : le sélecteur de couleur affiche la couleur choisie sur toute la pastille (règle dédiée à `input[type="color"]` dans wp-admin et dans la console).

### **1.41.0**

- **Console G2RD, direction « Verre »** : la page d'options est reconstruite sur la maquette validée — bandeau sombre navy→teal avec halos, barre (monogramme, « Console G2RD », version), tuiles de verre calculées depuis les données chargées (modules actifs, blocs visibles, licence, types de contenus, type de site…), navigation en carte, cartes profondes, lignes de réglages en cuvette, interrupteurs à pastille lime, champs en creux, boutons en relief, barre d'enregistrement flottante. Polices Instrument Sans et IBM Plex Mono auto-hébergées (OFL), uniquement dans l'administration.
- **Menu « G2RD » unique** : entrée de premier niveau (`admin.php?page=g2rd`) avec les sous-menus Thème, Assistant, puis les extensions G2RD (connecteur, facturation…) via l'action `g2rd_console_menu`. L'ancienne adresse `themes.php?page=g2rd-options` est redirigée. `AdminConsole::open()` / `close()` habillent les pages d'extension avec la même charte ; la feuille `g2rd-console` et les polices se chargent automatiquement sur toutes les pages du menu.
- **Hub du tableau de bord** : à la place de la notice « Type de site non défini », un bandeau G2RD avec version, licence, type de site, opérations MCP en attente et raccourcis vers chaque entrée du menu.
- **Contrat d'onglets d'extension** : `window.G2RDOptions.console = { version: 2 }` posé dans `<head>` et avant le bundle, classes stables documentées (`docs/plugin-wordpress.md`), groupe « Extensions G2RD », icône fournie par l'extension (`cloud` ajoutée) ou `plug`, montage différé si l'extension s'enregistre après le premier rendu.
- **Fix** : cases à cocher et boutons radio invisibles sous WordPress 7.x (coche blanche sur fond blanc) — fond `--wp-admin-theme-color` rétabli sous `body.branch-7-*` uniquement, 6.x inchangé.
- **Fix** : les cartes de fonctionnalités affichaient le libellé de l'interrupteur en double (`ToggleControl` remplacé par `FormToggle` avec `aria-label`) ; l'en-tête affichait la version du thème enfant au lieu du parent ; libellés des listes déroulantes alignés sur ceux des champs texte ; boutons des bannières admin hors `.button-primary` (couleurs configurables imposées en `!important`).

### **1.40.0**

- **Back-office** : refonte complète sur la charte du site (navy / lime / slate) — page d'options (sidebar navy, en-têtes de page, sections en cartes, toast, Inter variable, champs 40 px, boutons lime / navy), habillage global de wp-admin hors éditeur de blocs (champs, boutons, onglets, tableaux, boîtes, notices), onboarding et widgets tableau de bord sans emoji ni styles inline. Les couleurs de la barre et du menu restent personnalisables depuis Options G2RD → Configuration ; le texte sur bouton lime est navy par défaut (contraste RGAA).
- **Thèmes enfants de référence** : dossier `child-themes/` (exclu du ZIP de production) avec `g2rd-tcgforge-child` et la variation de styles TCGForge dans le parent.
- **Nettoyage** : suppression de `assets/css/admin-options.css` et `assets/js/admin-options.js` (ancienne page d'options PHP, non référencés).
- **Dépendances** : alertes Dependabot corrigées via `overrides` npm, bumps des dépendances de développement.

### **1.39.0**

- **Variations de styles depuis le thème enfant** : `composeThemeJson()` charge désormais `<enfant>/styles/*.json` en plus de celles du parent. Les fichiers sont indexés par nom, donc une variation de l'enfant remplace celle du parent en gardant sa place dans le sélecteur. Une variation propre à un client vit ainsi dans son thème enfant et **survit aux mises à jour du parent**, qui remplace tout le dossier du thème. La clé de cache intègre les `mtime` de ces fichiers : modifier une variation enfant invalide le transient sans purge manuelle. Sans thème enfant, le comportement est inchangé.
- **Variation Moovéa — carte en héros éclaircie** : fond de canevas et de conteneur en `blush`, filtre de tuiles adouci, voile dégradé horizontal sur grand écran et vertical sous 781 px.

### **1.38.1**

- **Variation de styles Moovéa à jour** : token `terracotta-vif`, carte en héros (filtre de teinte, marqueur animé, panneau superposé), bandeau défilant, habillage de la fenêtre modale, survol des cartes d'offres, bloc citations et calage du héros sur la hauteur d'en-tête via `--mv-header-h`. Cette variation était déjà déployée manuellement sur le site concerné : l'archive 1.38.0 en embarquait encore la version précédente et l'aurait écrasée à la mise à jour.

### **1.38.0**

- **Serveur MCP extensible** : nouveau filtre `g2rd_mcp_abilities` — un plugin peut enregistrer ses propres outils MCP sans modification du thème. Les noms d'outils du cœur sont protégés, une entrée sans callback appelable est rejetée et les portées omises retombent sur `read_only` / `manage_options`. Le chemin d'exécution des outils existants est inchangé : aucun d'eux ne déclare de callback.
- **Grille filtrable — couleur de bordure des boutons** : réglable depuis le panneau Couleur, au même endroit que la couleur des titres et du texte. Le premier choix amorce une bordure de 1px en trait plein si aucune largeur n'est définie, pour que le trait apparaisse immédiatement.
- **Sécurité des dépendances** : `smol-toml` épinglé en 1.8.0 (avis *high* : déni de service via document TOML malformé, chaîne `@wordpress/scripts` → `markdownlint-cli`).
- **Documentation** : section « Étendre le serveur MCP » dans le guide, conception et limites détaillées dans `docs/internal/mcp-extending-tools.md`.

### **1.37.5**

- **Sécurité MCP** : `tools/call` authentifie le token avant de signaler un outil inconnu — plus d'énumération des outils sans token valide.
- **Bridge MCP** : à la fermeture de stdin, le bridge attend la fin des requêtes en cours avant de quitter (réponses perdues en ligne de commande).
- **Docs** : nouveau chemin du dossier de développement et rappel `npm link`.

### **1.37.4**

- **Fix avis Google (bloc Témoignage) : rendu mobile des dispositions marquee et carrousel** : la largeur des cartes était calculée en JS en divisant le conteneur par le nombre de colonnes configuré (ex. 3), quel que soit l'écran — sur téléphone chaque carte tombait à la largeur du mot le plus long (un mot par ligne). Le nombre de colonnes est désormais borné par la largeur réelle de la piste : 1 sous 560 px, 2 au plus sous 900 px, le réglage du bloc au-delà, avec un plancher de 240 px par carte.
- **Recalcul au redimensionnement** (rotation du téléphone, fenêtre redimensionnée) via `ResizeObserver` throttlé par `requestAnimationFrame`, mesure faite sur la piste réelle une fois dans le DOM (tient compte du padding des flèches du carrousel).
- **`box-sizing: border-box` sur la carte d'avis** : le padding s'ajoutait à la largeur calculée et la carte débordait du conteneur de 2 × 1.4rem dès qu'elle occupait toute la largeur. Aucune modification de page nécessaire.

### **1.37.3**

- **Fix RGAA : les images gardent leur texte alternatif** : la règle « image décorative » de `inc/rgaa-accessibility.php` lisait une clé méta inexistante (`_wp_alt_text`) et forçait donc `alt=""` + `role="presentation"` sur **toutes** les images, y compris celles dont l'alt était renseigné en médiathèque (RGAA 1.1 / 1.2). Elle lit désormais la vraie clé WordPress `_wp_attachment_image_alt` et respecte un `alt` fourni par l'appelant (ex. image mise en avant liée, où le cœur passe le titre de l'article). Seules les images sans aucun alt restent marquées décoratives.

### **1.37.2**

- **Fix page de connexion : le bouton « Se connecter » reste visible quoi qu'il arrive** : WordPress core applique `overflow: hidden` et une bordure sur `.login form`. Enfant flex de la colonne `#login`, le formulaire était le seul élément à rétrécir quand la hauteur manquait (zoom navigateur, petit écran) et son bas — le bouton de connexion — était rogné. Le formulaire ne rétrécit plus (`flex-shrink: 0`, `overflow: visible`), la bordure grise core est supprimée et aucun enfant du panneau ne peut être compressé.
- **Centrage vertical par marges auto** au lieu de `justify-content: center` : lorsque le contenu dépasse la fenêtre, la page défile au lieu de couper le haut ou le bas du panneau.
- **Écrans peu hauts (`max-height: 800px`)** : espacements verticaux et hauteur du logo resserrés pour garder le bouton à l'écran sans défilement dans la plupart des cas.
- **Dépendances** : correction de 6 alertes Dependabot (`fast-uri`, `postcss-selector-parser`, `browserslist`, `qs`) via `overrides` racine.

### **1.37.1**

- **La sélection de catégories restreint enfin la grille, pas seulement le filtre** : en 1.37.0, cocher une catégorie ne limitait que les choix du menu déroulant — tous les produits restaient affichés. L'endpoint `/g2rd/v1/posts` accepte désormais un paramètre `terms` (liste d'IDs, validée par `/^\d+(,\d+)*$/`, dédoublonnée et plafonnée à 50) et le frontend l'envoie dès que le mode est « Sélection ». Le choix du visiteur dans le filtre reste prioritaire, à l'intérieur du périmètre retenu.
- **L'aperçu de l'éditeur applique la même restriction** que le front, pour ne pas rouvrir d'écart de rendu entre les deux.
- **Entités HTML des noms de catégories** : l'API REST des termes renvoie le nom encodé, si bien qu'une catégorie « Cellules & Essaims » s'affichait « Cellules &amp;amp; Essaims » dans l'éditeur comme dans le filtre. Décodage via `DOMParser` sur un document détaché — aucune valeur brute ne transite par `innerHTML`.
- **Aucune reconfiguration nécessaire** : `save.js` est inchangé, le `data-terms` déjà enregistré par la 1.37.0 est simplement exploité.

### **1.37.0**

- **Grille filtrable : choisir les catégories proposées au visiteur** : quand le filtre par taxonomie est activé, un contrôle « Catégories proposées » offre **Toutes** ou **Sélection**. En mode Sélection, les catégories de la taxonomie s'affichent en cases à cocher, celles sans contenu étant signalées `(vide)`. Vaut sans code spécifique pour les articles (`category`) comme pour les produits WooCommerce (`product_cat`) : la liste suit la taxonomie choisie. Cocher zéro catégorie revient à toutes les afficher plutôt qu'à vider le filtre.
- **Le filtre par catégories ne fonctionnait pas sur les articles** : le frontend interrogeait `wp/v2/{slug}` avec le slug de la taxonomie alors que la route REST utilise son `rest_base` — pour `category`, c'est `wp/v2/categories`. La requête partait en 404, avalée par un `catch` silencieux, et la liste déroulante restait vide sans le moindre message. Le `rest_base` est désormais résolu via `/wp/v2/taxonomies/{slug}`, avec repli sur le slug.
- **Aucun contenu existant invalidé** : les attributs `data-term-mode` et `data-terms` ne sont sérialisés que si le mode est « Sélection » **et** qu'au moins une catégorie est cochée. Les grilles déjà en base produisent exactement le même HTML qu'avant — pas de dépréciation nécessaire.
- **`/g2rd/v1/content-types`** expose maintenant le `rest_base` de chaque taxonomie, en plus de son slug et de son libellé.

### **1.36.2**

- **La barre de progression rendait une couleur en back-office et une autre sur le front** : `render.php` pose `--wrb-progress-bar-color` et `--wrb-progress-track-color` sur le conteneur, alors que l'éditeur forçait `backgroundColor` en style inline sur la piste et le remplissage, plus un `stroke` en dur sur les cercles SVG — que le front, lui, ne pose pas. Deux mécanismes pour un même rendu : toute couleur venant d'ailleurs dans la cascade (variation de styles, thème enfant) s'appliquait au front et jamais à l'éditeur. L'éditeur écrit désormais les deux mêmes variables sur le conteneur et ne force plus rien en aval.
- **Variation « L'Aixoise »** : contraste de la palette revu — slug `accent-fonce` (#634B77) ajouté pour les liens en lecture, `muted` assombri à #5F5566, liens portés sur `accenthover`. Fraunces remplace Bodoni Moda comme intérim de Retrofia.
- **Variation « Moovéa »** : mise en forme des pages légales (`.mv-legal`) — titres, filets de séparation et rythme vertical.

### **1.36.1**

- **Le compte à rebours rend enfin la même chose dans l'éditeur et sur le front** : `edit.js` ne posait ni la classe `g2rd-countdown` ni les variables CSS sur son conteneur — la feuille du bloc ne s'appliquait donc pas du tout dans l'éditeur, qui redessinait tout en style inline. Les deux contextes partagent désormais les mêmes classes, les mêmes variables et la même feuille.
- **Les réglages du compte à rebours agissent sur le front** : `countdown.css` écrivait des valeurs en dur et ignorait les variables que son propre `save()` posait. Espacement, marge intérieure, couleur de fond des pastilles, arrondi, taille de la valeur et du libellé, et jusqu'à la vitesse d'animation, ne produisaient aucun effet en dehors de l'éditeur.
- **Le titre du compte à rebours repasse au-dessus des pastilles** : le conteneur était en `flex-direction: row`, où `.countdown-container{width:100%}` écrasait le `<h2>` à gauche. Les marges héritées qui s'ajoutaient au `gap` sont retirées.
- **CSS des deux blocs en 100 % tokens** : plus une seule couleur hexadécimale ni une seule taille en dur — chaque valeur historique devient le repli d'un `var()` adossé à un token du `theme.json`. Un site qui n'a jamais touché aux réglages rend à l'identique. La couleur du texte revient au `theme.json`, et l'ombre des pastilles est neutralisable depuis une variation via `settings.custom.countdown.itemShadow`, sans `!important`.
- **L'alignement du compteur n'est plus ignoré** : `style.css` forçait `justify-content: center` et `text-align: center` plus bas dans la cascade que le `text-align` posé par `save()`. Le rendu suit maintenant le contrôle d'alignement, y compris pour les dispositions avec icône latérale.
- **Feuille du compte à rebours mise en file une seule fois** : `ScriptsManager::enqueue_g2rd_countdown_css()` doublonnait le `"style"` du `block.json`, avec deux handles pour le même fichier dans le `<head>`.
- **Variation « L'Aixoise » allégée sur `g2rd/countdown`** : le conteneur ne porte plus ni fond blanc, ni filet, ni rayon, ni ombre — une carte dans une carte, hors charte sur une section crème. Le décor revient aux pastilles.
- **Pattern « Section Hero Animé » réparé** : il posait `g2rd/counter` avec des attributs disparus et en balise auto-fermante alors que le bloc a un `save()` statique — trois blocs en « contenu invalide » à l'insertion.

### **1.36.0**

- **Trois blocs qui comblent des manques du thème** : `g2rd/timeline` (suite ordonnée, verticale pour un programme heure par heure, horizontale pour un processus — sortie en `<ol>` avec les heures en `<time datetime>`) ; `g2rd/pricing-tiers` (grille tarifaire dont le palier actif se déduit de la date du jour, les paliers écoulés grisés **et** barrés, un bandeau annonçant la bascule) ; `g2rd/route-map` (carte de parcours GPX analysée côté serveur et mise en cache, distance, dénivelé par hystérésis, profil altimétrique en SVG, tracé Leaflet auto-hébergé sur fond OpenStreetMap — sans clé d'API ni cookie tiers).
- **Les trois blocs suivent la variation de styles active, pas une charte figée** : chaque `var()` se rabat en cascade sur un token garanti par `theme-settings.json`, si bien que le rendu reste correct sous les neuf variations et pas seulement sous celle pour laquelle les blocs avaient été écrits. Aucune valeur hexadécimale en dur, y compris pour la couleur du tracé Leaflet, que `view.js` lit sur les variables CSS.
- **Variation de styles « L'Aixoise »** : charte Burnt Coral / Purple Heart / Egret, titres Retrofia, texte Montserrat. Les slugs du thème parent sont conservés et remappés — les variations de blocs (`is-style-card`, `is-style-section-dark`, `is-style-action`…) adoptent la charte sans une ligne de CSS supplémentaire. Comme toute variation, elle n'a aucun effet tant qu'elle n'est pas sélectionnée.
- **Le message d'assistance ne passe plus devant la page d'options** : sans marqueur `wp-header-end`, WordPress déplace les notices derrière le premier `<h1>` de `.wrap` — celui de l'en-tête collant de l'application React, en `z-index: 100`. Les notices débordaient de cet en-tête et recouvraient la navigation. Le marqueur les ancre au-dessus de l'interface.
- **Contraste corrigé dans « L'Aixoise »** (RGAA 3.2) : les liens de `is-style-card-action` plafonnaient à 2,2:1, le corail sur le dégradé violet. Ils passent en blanc souligné, soit 5,6:1 au point le plus défavorable du dégradé.
- **Fuseau horaire respecté dans la grille tarifaire** : les dates de palier sont interprétées dans le fuseau du site. Un site réglé sur un fuseau négatif affichait la veille de la date saisie.
- **Transients du `theme.json` purgés au changement de thème** : la purge n'était branchée que sous `WP_DEBUG`, les lignes restaient en base jusqu'à expiration. La purge ciblée ne vide pas l'object cache global, contrairement au vidage complet réservé au développement.
- **Sécurité — `extract-zip` retiré de l'arbre de dépendances** (CVE-2026-56876, CVSS 8.1) : extraction d'archive sans validation des liens symboliques. Le paquet est abandonné et aucun correctif ne viendra de l'amont ; `@puppeteer/browsers` 3.x l'ayant remplacé par `modern-tar`, un override supprime la branche entière — 44 paquets en moins. Dépendance de développement, jamais livrée dans le ZIP : les sites n'étaient pas exposés.
- **Deux pièges de livraison levés** : le classmap Composer ignorait la nouvelle classe `RouteMapSupport` (erreur fatale sur chaque page une fois livrée), et `assets/vendor/leaflet/` tombait sous la règle d'exclusion `vendor` du ZIP de production — Leaflet n'aurait jamais été embarqué.

### **1.35.0**

- **Quatre pages Moovéa en patterns** : Le Pilates Reformer (page pilier — mal de dos, post-partum, ménopause), Tarifs (offre Founders et grille complète), Inès (récit de la fondatrice) et Contact (formulaire Fluent Forms, créneaux, accès). L'accueil devient une porte d'entrée plutôt qu'une page unique : trois boutons y renvoient vers la page pilier, la grille tarifaire et la page fondatrice, et le pied de page reçoit un bloc de navigation vers les cinq pages.
- **Le défilement reste arrêtable au clavier, bouton masqué ou non** (RGAA 13.8) : la pause au survol est hors de portée du clavier, si bien qu'un internaute qui tabulait n'avait aucun moyen d'interrompre un contenu en mouvement quand le bouton était masqué. Le bouton existe désormais dans tous les cas, escamoté tant qu'il n'a pas le focus — technique du lien d'évitement, élément conservé dans l'ordre de tabulation. Le rendu par défaut est inchangé.
- **Formulaires Fluent Forms habillés dans la variation Moovéa** : les champs, libellés, messages d'erreur et boutons suivent désormais les tokens de la charte, en version pleine page comme en version compacte dans la barre fondatrices — laquelle reçoit son formulaire réel en remplacement de l'emplacement vide.
- **Correction du pied de page Moovéa** : l'année du copyright repasse par le block binding `g2rd/current-year`. Un placeholder `{{annee}}` s'y était glissé, qu'aucun code du thème ne remplace — il se serait affiché tel quel en production.
- **Adresse du studio complétée** : « 60 place de la République » sur l'accueil, dans la FAQ et dans le pied de page.

### **1.34.0**

- **Un style de focus visible, garanti par le thème** (RGAA 10.2) : aucune règle `:focus` n'existait, ni dans `style.css` ni dans `theme.json`. On s'en remettait à l'anneau natif du navigateur, invisible sur les fonds sombres de la palette — un focus présent mais indiscernable ne satisfait pas le critère, qui demande un focus *visible*. L'anneau est bicolore parce que la mesure l'impose : sur les treize couleurs de la palette, aucune teinte unique n'atteint le seuil de 3:1 sur toutes, alors que navy et blanc, complémentaires, les couvrent toutes les treize. Le halo clair porte la visibilité sur fond sombre, l'anneau sombre sur fond clair. Les deux teintes passent par des variables CSS, remplaçables par une charte après vérification de ses propres contrastes.
- **Le panneau d'accessibilité retrouve son anneau** : quatre règles `:focus-visible` y annulaient le contour pour le remplacer par une teinte à 8–12 % d'opacité, neutralisant la règle globale dans le composant même censé aider.
- **Le bloc Carte restitue tous ses lieux** (RGAA 1.1) : seul le premier marqueur était décrit, si bien qu'une carte de plusieurs agences n'en annonçait qu'une. Le titre d'un marqueur étant vide par défaut, la description retombait par ailleurs sur un texte générique sans aucune information de localisation dès que l'auteur n'en saisissait pas. Les marqueurs nommés sont désormais listés avec leur description, le repli indique franchement qu'aucun lieu n'a été nommé, et la région reçoit un nom accessible — `aria-describedby` fournit une description, pas un nom.

### **1.33.2**

- **Bande blanche sous l'en-tête, corrigée.** Le lien d'accès rapide introduit en 1.33.0 posait sa cible dans une balise ajoutée en tête du contenu principal. Ce simple élément suffisait à décaler tout le reste : WordPress applique `margin-block-start` à tout enfant d'une mise en page contrainte qui n'est pas le premier, et le contenu réel, devenu deuxième, héritait de cette marge. Le fait que l'élément soit invisible et hors flux n'y changeait rien — la règle compte les frères, pas les boîtes. La cible est désormais portée par le contenu principal lui-même, sans élément ajouté : plus de marge, sur tous les gabarits et toutes les mises en page.
- **Les niveaux de gris ne font plus disparaître le panneau d'accessibilité.** Activer ce mode envoyait le bouton flottant tout en bas du document, hors de l'écran, où il restait même après défilement : le panneau devenait impossible à rouvrir, donc le mode impossible à désactiver. En cause, un `filter` CSS posé sur `html` et `body` — un filtre fait de l'élément qui le porte le bloc conteneur de ses descendants en `position: fixed`, si bien que le widget se plaçait par rapport au document entier plutôt qu'à la fenêtre. Le filtre porte désormais sur les enfants directs du `body`. Le widget reste en couleur, étant la commande qui permet de sortir du mode.
- **Le bouton du panneau annonce ce qu'il commande** : `aria-expanded` signalait qu'un contenu était déployé sans indiquer lequel ; `aria-controls` complète l'information.
- **PHP_CodeSniffer 3.13.6** — injection de commande via un nom de fichier dans les rapports Gitblame, Hgblame et Svnblame. Dépendance de développement, absente du ZIP de production, et aucun de ces rapports n'est employé : l'exposition côté sites était nulle.

### **1.33.1**

- **Compte à rebours — le temps affiché était faux dès qu'une unité était masquée.** Les années et les mois étaient retranchés qu'on les affiche ou non : une échéance à deux ans réglée sur jours et heures montrait « 0 jour, 2 heures », les 730 jours ayant été absorbés par des unités invisibles. La plus grande unité affichée porte désormais tout ce qui la dépasse — la même échéance affiche « 733 jours, 4 heures ».
- **La fenêtre modale s'annonce comme un dialogue.** Elle retenait déjà le clavier, déplaçait le focus à l'ouverture et le rendait à la fermeture, mais ne portait ni `role="dialog"` ni `aria-modal` : un lecteur d'écran laissait donc parcourir la page située derrière alors que le clavier y était retenu. Un nom de repli est posé lorsque la modale ne contient aucun titre.
- **Trois avis de sécurité élevés** sur `js-yaml`, atteint par trois chemins de `@wordpress/scripts`, corrigés par un `override` en version patch plutôt qu'une montée majeure de la chaîne de build.

### **1.33.0**

- **Lien d'accès rapide au contenu** (RGAA 12.5) : aucune page n'en proposait. Il est désormais posé en premier élément focusable de toutes les pages, quelle que soit la configuration du site. Sa cible est une ancre dédiée insérée dans le contenu principal, et non un identifiant posé sur celui-ci : un ancrage défini par l'auteur aurait sinon fait pointer le lien vers une cible absente.
- **Sommaire** (12.3) : activer une entrée déplaçait la vue sans déplacer le focus, si bien qu'au clavier la tabulation suivante repartait du sommaire et non de la section atteinte — le lien paraissait sans effet. Le bloc est aussi identifié comme repère de navigation et nommé.
- **Compte à rebours** : les chiffres se réécrivaient chaque seconde sans aucun balisage, sans qu'un lecteur d'écran ne signale jamais le changement. Le compteur visuel est masqué aux technologies d'assistance et doublé d'un résumé annoncé au rythme de la minute, jamais de la seconde.
- **Barre de progression** (1.1) : sa valeur était intégralement perdue — la piste était marquée décorative et le pourcentage masqué. Les deux variantes, barre et cercle, l'exposent désormais.
- **Carrousel** (7.3) : manœuvrable aux flèches, en plus des boutons.
- **Contrastes signalés, jamais modifiés** (10.6) : l'administration avertit lorsque des couleurs associées dans le balisage passent sous le seuil AA. Aucune palette n'est touchée — une charte est une décision de marque. Le contrôle se limite aux couples réellement employés : sur la palette du thème, 53 combinaisons théoriques échouent alors qu'aucune n'est effectivement posée.
- **Titres** (9.1, 9.2) : les chiffres d'un hero (« 150+ », « 98% ») étaient balisés en titres et polluaient le sommaire lu par un lecteur d'écran ; un `h3` précédait le premier `h2`.
- Aucun `save.js` n'est modifié : rien n'invalide le contenu déjà publié.

### **1.32.1**

- **Moovéa** : pied de page et en-tête retravaillés (logo image à la place du logo de site, colophon), pattern d'accueil et variation de style affinés.
- **Nouvelle source de liaison `g2rd/current-year`** : le pied de page portait `© {{annee}}`, un marqueur qu'aucun mécanisme du thème ne traitait — il se serait affiché tel quel sur le site. La mention de copyright lit désormais l'année réelle. `wp_date()` est utilisé plutôt que `date()` pour suivre le fuseau configuré dans WordPress : sur un serveur en UTC, un site en heure française aurait affiché l'année précédente pendant les deux premières heures du 1er janvier.
- **`.phpunit.cache/` ignoré** : le répertoire de cache de PHPUnit 10 était suivi par Git, si bien que chaque exécution des tests laissait un fichier modifié dans l'arbre de travail. Seul `.phpunit.result.cache`, son équivalent des versions antérieures, l'était.

### **1.32.0**

- **Projet Moovéa** : variation de style `styles/moovea.json` (palette bordeaux / crème / vert d'eau, trois familles typographiques), pattern `moovea-accueil` et trois parties de gabarit — en-tête, pied de page et bandeau fondatrices.
- **Parties de gabarit déclarées** dans `theme.json` avec leur zone et leur titre. Sans cette déclaration, l'éditeur de site les rangeait en « non catégorisé » et les affichait sous leur nom de fichier, au lieu de les proposer aux emplacements d'en-tête et de pied de page.

### **1.31.2**

- **Page d'options entièrement reprise** : les **178 attributs `style` en ligne** dispersés dans les dix onglets réinventaient les mêmes encarts, badges et blocs de code avec **41 couleurs codées en dur**. Un même « Actif » pouvait être vert `#166534` dans les tokens et `#00a32a` dans les licences, et changer la palette imposait de repasser sur chaque fichier. Il en reste **trois**, sur les pastilles de couleur choisies par l'utilisateur, où la valeur *est* la donnée et non du style.
- **Aucun changement de comportement** : ni logique, ni appel REST, ni état React n'a bougé. Seule la présentation passe par le socle de tokens, qui existait déjà mais était contourné.
- **Quatre contrastes sous le seuil AA corrigés** — étiquette « info » (4,3:1), étiquette neutre (4,1:1), compteur de file (4,3:1) et bouton **Confirmer** (3,6:1) montent entre 5,0 et 7,8:1. Les couleurs vives servent désormais aux bordures et aux icônes, jamais de support à du texte.
- **L'aperçu de la page de connexion ne peut plus mentir** : ses valeurs par défaut étaient recopiées dans deux fichiers, si bien qu'un défaut modifié d'un seul côté faisait afficher à l'aperçu autre chose que ce que verrait réellement l'utilisateur en se connectant. Une table partagée les aligne, `LoginCustomizer::DEFAULTS` restant l'autorité à l'enregistrement.
- **Éléments jamais stylés depuis l'origine** : la carte de licence et les grilles du module IA portaient des classes sans aucune règle correspondante — la « carte » n'était qu'une pile de blocs et `is-active` ne changeait rien. Elles sont habillées.
- **Formulaires utilisables sur petit écran** : les grilles à quatre colonnes tombent en une seule sous 782 px, le point de rupture des écrans admin WordPress, où elles écrasaient les champs jusqu'à les rendre inexploitables.

### **1.31.1**

- **Un statut absent n'est plus réécrit** : `g2rd_update-woo-product` repassait le produit en **brouillon** dès que le statut n'était pas fourni. La clé `status` était toujours créée avec `draft` par défaut, puis testée avec `isset()` — donc toujours vraie. Une mise à jour ne portant que sur le prix **retirait le produit de la boutique**, sans que rien ne le signale. Le champ n'est désormais écrit que s'il a été explicitement fourni ; `draft` reste le défaut à la création seulement.
- **Vérification des outils voisins** : `g2rd_update-post` et `g2rd_update-woo-variation` testaient déjà la présence de l'argument et n'étaient pas concernés. `g2rd_update-woo-product` était le seul touché.
- **Résumé d'e-mail sincère** : le récapitulatif affiche **« (inchangé) »** au lieu d'un `draft` trompeur. Sans cela, l'administrateur approuvait une dépublication en croyant valider un changement de prix — le garde-fou de confirmation présentait une intention qui n'était pas la sienne.
- **Fenêtre de confirmation portée de 15 à 60 minutes** : quinze minutes doivent couvrir la latence de distribution du courrier, la lecture du payload et la décision — et l'administrateur n'est pas nécessairement devant sa boîte. Une demande expirée oblige l'agent à tout resoumettre, ce qui décourage l'usage même du garde-fou. Soixante minutes reste borné : un lien de confirmation n'a pas vocation à valoir une journée.
- **Tests** : 3 nouveaux sur le statut. Suite complète à **190 tests / 1 195 assertions**.

### **1.31.0**

- **MCP — pilotage des variations WooCommerce** : cinq nouveaux outils, `g2rd_list-woo-variations`, `g2rd_get-woo-variation`, `g2rd_create-woo-variation`, `g2rd_update-woo-variation` et `g2rd_delete-woo-variation`. Les outils existants sont inchangés.
- **Le problème corrigé** : sur un produit variable, prix, promo et stock vivent sur les variations et non sur le parent. `g2rd_get-woo-product` renvoyait donc des champs vides et un `price` réduit au plancher de la fourchette. Impossible de savoir quels formats existaient, à quel prix, ni d'en corriger ou d'en retirer un — au point qu'une fiche annonçant « pot de 500 g uniquement, 12 € » cohabitait avec une variation de 250 g toujours achetable à 7 €.
- **Attributs lisibles** : la sortie donne « 500 g » et pas seulement `pa_poids: 500-g`, tout en conservant le slug pour réécrire.
- **Stock à deux niveaux explicite** : un champ `stock_source` indique si la quantité vient de la variation, est héritée du parent, ou n'est pas gérée. Un `stock_quantity` nul seul était ambigu.
- **Prix en chaînes décimales**, contrat strictement identique à `g2rd_update-woo-product` — la méthode de normalisation est partagée plutôt que dupliquée, pour qu'elle ne puisse pas diverger. Aucune conversion en nombre flottant : `"7.10"` et `"7.1"` restent distincts à l'écriture.
- **Prix promotionnel vérifié contre le prix normal effectif** : celui fourni s'il l'est, sinon celui déjà en base. Sans cela, un prix promo supérieur au prix existant passait et WooCommerce l'ignorait en silence.
- **Caches invalidés après chaque écriture** : transients du produit parent, recalcul de la fourchette de prix, puis purge du cache page. Sans quoi la boutique continue d'afficher l'ancien prix plancher, ce qui se signale comme un bug sans en être un.
- **Garde-fous** : la suppression de la dernière variation d'un produit variable est refusée avec la marche à suivre — un produit variable sans variation n'est plus achetable ; il ne reste qu'une variation, c'est signalé sans bloquer. La création refuse un attribut non déclaré sur le parent ou une combinaison déjà existante. Sur un produit simple, la liste renvoie un message explicite plutôt qu'un tableau vide.
- **Tests** : 11 nouveaux. Suite complète à **185 tests / 1 186 assertions**.

### **1.30.0**

- **E-mail de confirmation MCP lisible** : le corps affichait le payload en JSON brut, illisible pour qui n'est pas développeur — or c'est le seul point de contrôle humain avant l'exécution d'une commande distante. L'e-mail présente désormais deux sections : **« Ce qui va être fait »**, un résumé en français champ par champ (titre, statut, catégories, prix…), et **« Contenu exact qui sera écrit »**, le payload reproduit fidèlement.
- **Fidélité garantie** : le bloc de contenu exact ne subit aucune mise en forme, et l'e-mail est désormais envoyé avec un en-tête `Content-Type: text/plain` explicite. Sans cet en-tête, un plugin SMTP ou une passerelle pouvait interpréter le corps comme du HTML ou du Markdown et réécrire les URL et les balises du payload — l'e-mail affichait alors autre chose que ce qui allait réellement être écrit.
- **Gros contenus** : au-delà de 4 000 octets, le payload est présenté sous forme d'extrait accompagné de sa **taille exacte et d'une empreinte SHA-256**, plutôt que tronqué silencieusement.
- **Fix — les échecs dans un lot `g2rd_batch` ne sont plus silencieux** : un lot n'est désormais rapporté comme réussi que si **toutes** ses opérations le sont. L'ancienne règle — succès dès qu'une seule passait — faisait rapporter comme réussi un lot dont une opération avait été perdue, comme cette redirection jamais créée et découverte plusieurs heures plus tard.
- **Motif d'échec par opération** : chaque opération porte son statut (`success`, `skipped`, `error`), un message lisible et, le cas échéant, l'erreur SQL remontée par `$wpdb->last_error`. Le compte-rendu inclut un résumé du type « 6 opérations réussies, 2 en échec sur 8 ».
- **Préconditions vérifiées avant exécution** : extension Redirection absente, FluentCart ou WooCommerce manquant, cible inexistante. Ces cas sont détectés en amont et signalés, au lieu d'échouer en silence une fois l'opération confirmée.
- **Tests** : 4 nouveaux, dont la reproduction exacte du scénario de production — un lot mixte où des opérations passent des articles en brouillon et où la dernière, sans paramètre `status`, doit conserver le sien. Suite complète à **173 tests / 1 106 assertions**.

### **1.29.1**

- **MCP — les opérations sur de gros contenus passent enfin** : toute opération dont les arguments dépassaient ~49 Ko de JSON était refusée par un « Failed to enqueue operation », sans e-mail de confirmation. La colonne qui stocke les arguments chiffrés était en `TEXT` (65 535 **octets**) alors qu'elle reçoit du base64, soit ~4/3 du JSON. Elle passe en `LONGTEXT` via une migration idempotente, et un dépassement renvoie désormais une erreur qui nomme la taille reçue et la limite au lieu d'un « réessayez » trompeur sur un échec déterministe. Les échecs d'écriture remontent l'erreur MySQL réelle.

### **1.29.0**

- **MCP — contrôle complet des produits WooCommerce** : cinq nouveaux outils, `g2rd_create-woo-product`, `g2rd_update-woo-product`, `g2rd_delete-woo-product` (corbeille uniquement), `g2rd_get-woo-product` et `g2rd_list-woo-products`. Les outils existants sont inchangés.
- **Toute la fiche produit est pilotable** : nom, slug, description longue et courte, statut, UGS, prix normal et promotionnel, gestion et quantité de stock, réappro, visibilité catalogue, produit virtuel ou téléchargeable, mise en avant, vente à l'unité, avis, TVA et classe de taxe, poids et dimensions, image principale, galerie, catégories, étiquettes, note d'achat et ordre d'affichage.
- **Passage par les classes CRUD officielles** (`WC_Product_Simple`, `WC_Product_Variable`) et jamais par les métadonnées de publication : les hooks WooCommerce, les tables de recherche et les migrations futures restent valides.
- **⚠ Les prix WooCommerce sont des montants décimaux**, contrairement aux outils FluentCart qui attendent des centimes : `"200.00"` vaut 200 €. Un agent qui reporterait l'habitude des centimes créerait un produit à 20 000 €. Trois garde-fous : le schéma l'indique explicitement, la validation refuse tout montant mal formé, et l'e-mail de confirmation affiche le prix en toutes lettres — un administrateur voyant « 20 000,00 € » pour un produit à 200 € refuse.
- **La virgule décimale française est acceptée** (`"19,99"`), puisqu'un agent reprend souvent le prix tel qu'affiché sur le site.
- **Refus explicites plutôt qu'échecs silencieux** : un prix promotionnel supérieur ou égal au prix normal est rejeté — WooCommerce l'ignorerait et l'opération semblerait réussir sans effet ; un produit simple sans prix est rejeté car il ne pourrait pas être ajouté au panier ; chaque énumération invalide renvoie la liste des valeurs acceptées.
- **Mise à jour partielle sûre** : seuls les champs réellement fournis sont écrits, un champ omis n'est jamais réinitialisé.
- **Écriture atomique** : si l'enregistrement échoue en cours de route, le produit partiellement créé est retiré plutôt que de laisser une fiche invendable dans la boutique.
- **Qualité** : les capacités WooCommerce (`edit_products`, `delete_products`…) sont déclarées dans `phpcs.xml.dist` via la propriété prévue par le sniff, ce qui préserve la détection des vraies fautes de frappe sur les capacités du cœur. Suite complète à **165 tests / 1 076 assertions**.

### **1.28.0**

- **MCP — création de produits FluentCart exploitables** : six nouveaux outils, `g2rd_create-product`, `g2rd_update-product`, `g2rd_delete-product` (corbeille uniquement), `g2rd_get-product`, `g2rd_list-products` et `g2rd_list-post-types`. La signature des outils existants est inchangée.
- **Le problème corrigé** : `g2rd_create-post` n'appelle que `wp_insert_post()`. Or FluentCart stocke le prix, le type de paiement et les variations dans ses propres tables (`fct_product_details`, `fct_product_variations`). Un produit créé ainsi apparaissait dans la liste des articles mais l'écran Pricing ne pouvait rien enregistrer et le produit n'était pas achetable. `g2rd_create-product` écrit désormais le post **et** les lignes `fct_*`, en passant exclusivement par les modèles officiels de FluentCart (`FluentCart\App\Models\ProductDetail`, `ProductVariation`) — aucun SQL brut, les hooks et migrations du plugin restent valides.
- **Écriture atomique** : si une ligne `fct_*` échoue, le post WordPress est supprimé. Plus de produit orphelin.
- **Prix en centimes entiers**, contrat strict : `20000` vaut 200,00 €. Une valeur décimale est **refusée** plutôt que tronquée — `199.99` converti en entier donnerait 199 centimes, soit 1,99 € au lieu de 199,99 €, sans la moindre erreur.
- **Abonnements** : type de paiement, intervalle de facturation, nombre de périodes, jours d'essai, nombre de cycles ou renouvellement illimité, stock limité ou non, variation par défaut.
- **Fix — validation du type de contenu à l'écriture** : `wp_insert_post()` ne vérifie **pas** qu'un type de contenu est enregistré ; il insérait donc un article orphelin, invisible de tous les écrans d'administration. `g2rd_create-post` valide désormais **avant** d'écrire, et refuse explicitement les produits FluentCart en renvoyant vers l'outil dédié.
- **Fix — messages d'erreur exploitables** : `g2rd_list-posts` répondait « Post type not accessible » pour un type **inexistant**, orientant vers un faux problème de permissions sans permettre de découvrir le bon identifiant. Il distingue maintenant les deux cas et liste les valeurs valides. `g2rd_list-post-types` évite d'avoir à deviner.
- **E-mail de confirmation enrichi** : il indique le produit **et les tarifs** qui seront enregistrés, et signale par avance une opération qui serait refusée. Approuver « créer un produit » sans en connaître le prix n'est pas une décision éclairée.
- **Journalisation** : chaque écriture produit est tracée dans l'audit log (utilisateur, opération, produit, tarifs, résultat).
- **Tests** : 18 nouveaux tests PHPUnit (contrat centimes, refus explicites, mapping des abonnements, libellés de prix, garde FluentCart absent, et les cas de mise à jour relevés en revue). Suite complète à **150 tests / 982 assertions**.
- **Fix — snippets de configuration MCP (onglet « MCP Tokens »)** : la clé du serveur était codée en dur à `g2rd` dans les quatre snippets générés. Connecter un second site G2RD écrasait silencieusement la configuration du premier par copier-coller — les deux ne pouvaient pas coexister. La clé est désormais dérivée du domaine **et du chemin** du site : `https://holtz-apiculture.fr/wp-json/` donne `g2rd-holtz-apiculture`, et un sous-site de multisite en sous-répertoire obtient sa propre clé. Les deux snippets de repli, restes d'une version antérieure qui ne correspondaient plus aux formats générés, réutilisent maintenant les mêmes fonctions. Une note rappelle que le JSON est à **fusionner** dans l'objet `mcpServers` existant, pas à coller à la place du fichier.
- **Fix — documentation du bridge stdio** : `tools/g2rd-mcp-bridge.js` documentait l'endpoint `/wp-json/g2rd/mcp/v1/` au lieu de `/wp-json/g2rd/v1/mcp`, et un exemple `command: "node"` avec chemin absolu là où l'interface génère `command: "g2rd-mcp-bridge"`.

### **1.27.1**

- **Fix — bloc Compteur : les décimales ne sont plus arrondies** : avec le réglage « Décimales » laissé à 0 (sa valeur par défaut), un compteur allant jusqu'à `5,5` s'affichait `6`. Le nombre de décimales est désormais déduit des valeurs saisies lorsque le réglage explicite vaut 0 ; une valeur explicite supérieure à 0 continue de primer. Les champs « Nombre de départ » et « Nombre d'arrivée » acceptent enfin les décimales (`step="any"`), et l'aide du curseur précise que 0 signifie « automatique ».
- **Rétro-compatibilité** : le HTML sauvegardé par le bloc est **inchangé** — aucune invalidation des compteurs existants, aucune migration nécessaire. Les compteurs portant sur des nombres entiers rendent exactement comme avant ; seuls ceux à valeur décimale, précisément ceux qui étaient affectés, changent d'affichage.

### **1.27.0**

- **MCP — réglages de plugins sous liste blanche** : trois nouveaux outils permettent de piloter des réglages de plugins tiers depuis un client MCP, sans jamais autoriser d'écriture arbitraire. `g2rd/list-plugin-settings` (introspection, ne renvoie aucune valeur), `g2rd/get-plugin-setting` (lecture) et `g2rd/update-plugin-setting` (écriture, soumise à la confirmation e-mail administrateur comme toute écriture MCP). Le moteur `McpPluginSettings` est générique : il ne connaît que ce que déclare sa constante `REGISTRY`, et tout ce qui en est absent est refusé.
- **Périmètre initial** : SEOPress **PRO** (activation du sitemap Google News, nom de publication, types de contenu inclus), Yoast SEO (sitemaps XML, séparateur de titres), WooCommerce (avis produits, codes promo, gestion des stocks). Toutes les clés d'options ont été relevées dans les sources des plugins, jamais devinées.
- **Détection des paliers payants** : un réglage peut déclarer un prérequis (`requires`) évalué en plus de la présence du plugin. Les réglages Google News vivent dans l'option PRO de SEOPress, or le plugin **gratuit** définit lui aussi `SEOPRESS_VERSION` — sans ce garde-fou, l'écriture aurait réussi en base pendant que SEOPress ignorait la valeur. L'introspection expose le résultat via un drapeau `available`.
- **Écriture chirurgicale** : les options stockées en tableau sérialisé sont lues, modifiées sur la seule sous-clé ciblée, puis réécrites — les réglages voisins sont préservés. La sanitisation est déclarée par réglage et non déduite, les plugins ne s'accordant pas sur le stockage des booléens (`'1'`/absence, booléen PHP, `'yes'`/`'no'`).
- **Sécurité** : `manage_options` exigé, scope `editor` requis à l'écriture, refus de toute entrée évoquant un secret (mot de passe, clé d'API, token, sel, licence), valeur précédente conservée pour rollback, et journalisation complète dans l'audit log.
- **Effets de bord** : purge du cache après écriture, et `flush_rewrite_rules()` pour les réglages de sitemap — sans quoi `/news.xml` renvoie un 404 malgré son activation.
- **Tests** : 15 tests PHPUnit couvrant le cas nominal, la préservation des clés sœurs, les refus hors liste blanche, l'absence de capacité et le non-contournement de la confirmation.

### **1.26.5**

- **Sécurité — 12 alertes Dependabot corrigées, retour à 0** : mise à jour de 11 paquets de la chaîne de build (`svgo`, `immutable`, `brace-expansion`, `linkify-it`, `postcss`, `fast-uri`, `js-yaml`, `shell-quote`, `webpack-dev-server`, `nanoid`, `body-parser`). Tous en scope `development` : le thème n'ayant aucune dépendance npm en runtime (`dependencies: {}`), aucun de ces paquets n'est livré sur les sites. Correctifs appliqués dans les ranges semver existants — `@wordpress/scripts` reste en **33.0.0**, aucune rétrogradation de la chaîne de build.
- **Style — nouveau screenshot du thème**.
- **Chore — map d'autoload Composer régénérée** : ajout de `G2RD\GlobeEffect` et `G2RD\ThemeDownload`, déjà présentes dans le dépôt mais absentes de la map.

### **1.26.4**

- **Style — section « Le profil » (pages membre)** : le rendu PHP de la section injectée après le contenu (Expérience, Soft skills, Méthodologie, Objectif, Stack technique) est réaligné sur le design des pages membre. Bande pleine largeur crème, pill « Le profil » identique à la pill de page (lime pleine + puce ●), titre centré à soulignement lime, cartes `is-style-card` avec libellé en label majuscule et valeur en `primary` (contraste 17:1 au lieu du `muted` 4.56:1). Cohérence visuelle totale avec le reste de la page.

### **1.26.3**

- **Fix — champs membre (Qui sommes-nous) enfin affichés** : la section « Le profil » (Expérience, Soft skills, Méthodologie, Objectif, Stack technique) ne s'affichait pas sur les pages membre. Cause : en FSE, le template n'est **pas** rendu dans une boucle `the_post()`, donc le garde `in_the_loop()` du filtre `the_content` renvoyait toujours `false`. Corrigé : garde basé sur `get_queried_object_id()` (fiable pour un singular) + drapeau anti-double-rendu. Rendu 100 % PHP, **indépendant du template** → ne peut plus être perdu lors d'un ré-enregistrement dans l'éditeur de site.
- **Nettoyage** : suppression du code mort devenu inutile (5 shortcodes membre `[experience_dev]`/`[soft_skills]`/… + la source de *block binding* `g2rd/member-meta`) — 0 référence, remplacés par le rendu `the_content`. Les shortcodes et le binding **portfolio** sont conservés (toujours utilisés).
- **Fix** : référence morte `var(--wp--preset--color--border)` → `var(--wp--custom--color--border)` dans le rendu de la section membre (suite au déplacement de `border` en 1.26.2).

### **1.26.2**

- **Fix — collision `.has-border-color`** : le slug `border` de la palette générait automatiquement l'utilitaire WordPress `.has-border-color { color: … !important }`, qui **écrasait la couleur du texte** de tout bloc doté d'une couleur de bordure nommée (sur toutes les variations de style, dont *Bela Vista*). `border` est déplacé de la palette vers `settings.custom.color` (socle, hérité par toutes les variations) → WordPress ne génère plus l'utilitaire fautif. Les 20 références migrées de `var(--wp--preset--color--border)` vers `var(--wp--custom--color--border)` (même valeur `#e2e8f0`) : les bordures des cartes (`is-style-card`, etc.) restent identiques.
- **Note** : `surface` reste en palette (aucune collision). Aucun changement visuel des bordures, uniquement suppression de l'écrasement parasite de couleur de texte.

### **1.26.1**

- **Fix — champs membre (Qui sommes-nous)** : la section « Le profil » (Expérience, Soft skills, Méthodologie, Objectif, Stack technique) est désormais rendue en PHP (filtre `the_content`) après le contenu sur les pages membre — approche robuste indépendante du markup du template, qui **survit aux ré-enregistrements dans l'éditeur de site** (l'ancienne section en *block bindings* était perdue à chaque sauvegarde). Couleurs 100 % tokens → suit le style actif.
- **Bloc CTA Band** : couleurs par défaut migrées vers les tokens du thème (`primary`/`white`/`secondary`) avec **déprécation** — les blocs existants restent valides puis migrent en douceur à la ré-édition.
- **Nettoyage** : retrait de ~130 lignes de code mort dans `class-block-styles.php` (chargement de styles jamais exécuté + cache inerte).

### **1.26.0**

- **Accessibilité des blocs (RGAA/WCAG)** : autoplay des carrousels/sliders **pausable au clavier** (WCAG 2.2.2) + module `Swiper.A11y` (aria-roledescription, live region) ; respect de **`prefers-reduced-motion`** sur carrousel, slider, countdown, effect-kits et particules (animations neutralisées, éléments toujours visibles).
- **Couleurs 100 % tokens dans les templates** : conversion de **toutes** les couleurs codées en dur (ancienne palette navy/tan) vers `var(--wp--preset--color--…)` dans l'ensemble des templates — le rendu suit désormais la variation de style active. Contraste `accent` aligné AA (`#e11d48`).
- **Import header/footer fiabilisé** : nouveau filtre `FseSync::normalize_template_part_theme()` qui neutralise l'attribut `theme` des `core/template-part` au rendu → plus d'erreur « template part supprimé ou non disponible », même après une re-sauvegarde dans l'éditeur de site (fichier **et** BDD).
- **Design-system** : tokens `border`/`surface`, gradient `secondary` et alias structurels ajoutés aux variations `g2rd-style`, `apiculteur` et `bela-vista` (cartes, boutons `outline`/`action` et sections sombres corrects sur chaque style).
- **Page d'options (BO)** : accessibilité corrigée (labels sur tous les interrupteurs et champs, `<h1>`, état React au lieu de lecture DOM), polices **Inter self-hostées** (fin de l'`@import` Google Fonts — perf + RGPD), suppression de code mort (`SaveBar.js`).
- **i18n** : correction du textdomain `wrb` → `g2rd` sur 19 blocs (365 chaînes) — libellés d'éditeur enfin traduisibles.
- **Performance** : exclusions LiteSpeed pour `gsap-animation.js` et `carousel-frontend.js` (données localisées non réordonnées).
- **Correctifs** : template `single` (groupe non fermé), header/footer (`is-style-primary` inexistant → attributs FSE réels), `single-prestations` (attribut `theme`), style de bouton « Alternatif » (contraste blanc→navy sur lime), `template-vtc` (clé `style` dupliquée), attributs `alt`/`aria` manquants (sidebar, share-buttons, geo-faq).

### **1.25.1**

- **Nettoyage de `style.css`** : retrait de ~284 lignes de CSS legacy **mort** — TranslatePress (`.trp-*`), cookies SeoPress (`.seopress-*`), template produit FluentCart (`.g2rd-product-*`, orphelin : plus aucun template ne l'émet), `.resize-img`, `.ti-widget`. Fichier allégé de 666 → 397 lignes. `.img-h-100` **conservée** (utilisée par les patterns `grid-portfolio` et `post-grid`). **Aucun impact visuel** : uniquement du code mort — vérifié par diff règle-à-règle, aucune règle partagée modifiée, les variations de style (bela-vista, apiculteur…) sont strictement inchangées. Première étape de l'isolation « chacun son style » : le CSS spécifique à chaque projet migrera ensuite vers sa variation `styles/*.json`.
- **Champs membre FSE (Qui sommes-nous)** : nouvelle source de *block binding* `g2rd/member-meta` — les champs Expérience, Soft skills, Méthodologie et Objectif s'affichent désormais via des paragraphes natifs liés (valeur réelle visible dans l'éditeur de site **et** en front, principe FSE). Section « Le profil » restaurée et harmonisée dans `single-qui-sommes-nous.html` (pill lime en aplat, cartes `is-style-card`) — ces champs avaient disparu du template lors de la refonte 1.8.0. Icônes affichées en rangée via le shortcode `[icones_images]` amélioré.
- **Template produit FluentCart** : nouveau modèle `single-fluent-products.html` (fil d'Ariane, galerie, prix, ajout au panier, description) pour la fiche produit FluentCart.

### **1.25.0**

- **Uniformisation de l'interface des blocs** : les 20 blocs G2RD partagent désormais la même organisation de l'inspecteur — onglets natifs de WordPress (Réglages / Styles / Avancé), vocabulaire de panneaux commun (`Dimensions`, `Arrière-plan`, `Couleur`, `Bordure`, `Animation`…) et contrôles natifs (`ToggleGroupControl` à la place des boutons maison). Chaque réglage se retrouve au même endroit d'un bloc à l'autre. Le `TabPanel` maison du Conteneur est remplacé par les onglets natifs. **Rendu front strictement identique** : seul l'inspecteur change, `save.js` / `render.php` / `block.json` restent inchangés.
- **Sécurité (Conteneur G2RD)** : blocage d'une injection CSS possible via les attributs du bloc. `sanitize_text_field()` laissait passer `{ } ; @`, permettant à un contributeur de fermer la déclaration et d'injecter des règles CSS arbitraires dans le `<style>` du bloc. Les valeurs de style sont désormais filtrées (`g2rd_css_value()`), les énumérations validées par liste blanche.
- **Outillage / CI** : `@wordpress/scripts` monté en `33.0.0` (override `webpack ^5.108.1` pour éviter la duplication d'instance) ; protection de la branche `main` exigeant les status checks avant fusion ; Dependabot bridé sur les montées majeures de la chaîne de build.

### **1.24.16**

- **Agent Discovery — `/auth.md`** : le thème sert désormais `/auth.md` à la racine (spec auth.md), décrivant aux agents IA comment s'authentifier. Document *self-contained* et honnête : endpoints publics sans authentification, et — si `enable_ai` est actif — API MCP sur `POST /wp-json/g2rd/v1/mcp` par jeton **Bearer délivré manuellement par l'admin** (scopes `read_only`/`editor`, écritures en file d'approbation). Aucun bloc `agent_auth`/`register_uri` n'est publié : le site n'opère pas de serveur d'autorisation OAuth 2.0/OIDC et la spec ne l'impose que dans ce cas. Filtre `g2rd_auth_md` pour personnalisation.
- **Correction de documentation** : `CLAUDE.md` indiquait l'endpoint MCP `/wp-json/g2rd/mcp/v1` alors que la route réelle est `/wp-json/g2rd/v1/mcp`.

### **1.24.15**

- **Accessibilité — deux options indépendantes** : le bouton « retour en haut » est désormais une fonctionnalité distincte du panneau d'accessibilité (nouvelle feature `back_to_top`, activée par défaut). On peut activer l'un sans l'autre depuis l'onglet *Éditeur*.
- **Couleur des boutons flottants** : nouveau réglage pour choisir la couleur des boutons « accessibilité » et « retour en haut » dans la palette du thème (stockée en slug → `var(--wp--preset--color--slug)`, suit la variation de style active). Section « Couleur des boutons flottants » dans l'onglet *Éditeur*.
- **Fix panneau d'accessibilité** : le panneau apparaissait en bas du document (au lieu d'être collé au bouton) lorsqu'un ancêtre était transformé (`transform`/`filter`/`will-change`). Bouton et panneau sont désormais solidaires dans un conteneur fixe `.a11y-widget`, le panneau étant ancré au-dessus du bouton. Ajout de fallbacks `--primary`/`--white` pour les variations sans ces slugs.

### **1.24.14**

- **Variation Bela Vista** : header responsive — items de navigation et `.bv-tel` (téléphone) en `white-space:nowrap`, et media query `max-width:1180px` réduisant `font-size`/`gap` de la navigation. Garde le header enrichi (logo + menu + téléphone + bouton) sur une seule ligne, puis le réduit proprement avant le passage en menu mobile. Barre d'annonce et rangée de navigation (`.bv-promo.alignwide` / nouvelle classe `.bv-nav-row.alignwide`) élargies à `max-width:1560px`.

### **1.24.13**

- **Variation Bela Vista** : ajout du token de couleur **`green-soft`** (`#EAF3EE`) à la palette et de nouveaux helpers CSS — `.bv-anchors` (ancres pilule scrollables), `.bv-toc` (sommaire collant), `.bv-doc` (mise en forme document légal : titres, listes, liens), `.bv-step` / `.bv-num`, `.bv-idcard`, `.bv-resbar` et `.g2rd-breadcrumb`. JSON validé, toutes les références `var(--wp--preset--…)` résolvent.

### **1.24.12**

- **Conteneur G2RD — Position collante (sticky)** : nouveau panneau **« Position collante »** (onglet *Mise en page*, sous *Dimensions*) permettant de rendre le bloc collant au défilement — il suit le contenu et reste visible dans sa colonne (ex. sommaire latéral), puis s'arrête à la fin de la colonne. Toggle d'activation + **décalage haut** réglable (px/rem/em). Appliqué en aperçu éditeur et en CSS front (`position:sticky`, `align-self:flex-start`), prioritaire sur le `position:relative` de l'overlay.

### **1.24.11**

- **Variation Bela Vista** : mise en charte du **formulaire FluentForm** (`.bv-form .fluentform` — labels, champs, focus, checkbox, bouton d'envoi pétrole en pilule, messages succès / erreur) et du **bloc carte** (`.bv-acc .g2rd-map`, coins arrondis). Couleurs 100 % issues de la palette de la variation.

### **1.24.10**

- **Fix Conteneur G2RD (animations)** : les conteneurs avec une animation d'entrée (`fadeInUp`…) restaient **invisibles sur le front** — le CSS les masque (`opacity:0`) en attendant la classe `.g2rd-animated`, mais le script chargé de la poser était absent (aucun `viewScript`). Ajout de `view.js` (`IntersectionObserver` : révèle à l'entrée dans le viewport, applique durée/délai/easing ; repli immédiat en `prefers-reduced-motion`) et déclaration du `viewScript` dans `block.json`.

### **1.24.9**

- **Variation Bela Vista** : finalisation du style bouton — plus d'ombre au repos, ombre `bela` uniquement au survol (bouton plein et variation « outline ») ; variation outline complète (fond transparent, bordure pétrole pilule, padding / typo alignés). Nouveaux helpers `styles.css` : formulaire (`.bv-form`, `.bv-field`, `.bv-consent`, bouton pleine largeur), légendes (`.bv-legend`), plan (`.bv-plan`), grille 2 colonnes responsive (`.bv-grid2`), titre à mot manuscrit (`.bv-title-script`).

### **1.24.8**

- **Fix Conteneur G2RD** : correction des layouts **Grille** et **Flex** dont les blocs enfants s'empilaient au lieu de se répartir en colonnes / en ligne. Cause : un double conteneur (wrapper de `save()` + wrapper de `render.php`) et l'imbrication des `InnerBlocks` dans l'éditeur. Le layout s'applique désormais directement aux enfants (`useInnerBlocksProps` + `save()` nu), avec déprécation et déballage compat pour le contenu déjà enregistré.
- **Variation Bela Vista** : enrichie — polices `@font-face` (Poppins, Dancing Script), presets d'ombres, variation de bouton « outline », spacings alignés sur le thème et feuille `styles.css` d'helpers de mise en page.

### **1.24.7**

- **Variation de style « Bela Vista »** : nouvelle variation FSE (`styles/bela-vista.json`) — charte pétrole & ciel, typographies Poppins + Dancing Script, boutons pilule. Sélectionnable dans l'éditeur de site.

### **1.24.6**

- **Template prestations** : refonte « content-first » de `single-prestations.html` — suppression du hero sombre en haut (le contenu démarre directement sous le header, plus d'espace blanc), ajout d'une navigation article précédent/suivant, conservation des sections « D'autres services » et CTA « Prêts à travailler ensemble ».
- **Fix articles cliquables** : la détection du lien dans une carte cliquable prend désormais en compte un lien qui est un **enfant direct** du groupe (bloc `read-more`), et plus seulement un lien imbriqué dans un enfant. Rétablit le clic sur les cartes (prestations, portfolio, articles…) dont le lien provient du bloc « Lire la suite ».

### **1.24.5**

- **Fix portfolio** : le bouton « Visiter le site » de `single-portfolio.html` pointe enfin vers l'URL du projet. Enregistrement de la source de block binding `g2rd/portfolio-link` (lit le champ `_portfolio_link` du CPT portfolio) et câblage du bouton du template sur ce binding — un champ meta protégé ne peut être lu ni par un shortcode ni par `core/post-meta`, d'où la source custom.

### **1.24.4**

- **Fix activation du globe** : l'animation globe est désormais pilotée par la classe `g2rd-globe-bg` (source unique de vérité). Décocher le toggle de la sidebar **retire réellement le globe** — y compris sur les sections dont la classe provient d'un pattern/template (l'ancien attribut ne supprimait pas la classe manuelle).
- **Globe — UX** : le panneau « Animation globe » n'apparaît que sur les sections sombres (`is-style-section-dark`) ; la position devient une classe `is-globe-{position}` ; le réglage fin (décalage/taille) est conservé avec aperçu temps réel.
- **Globe — simplification** : suppression de l'interrupteur global dans la page d'options (activation par section uniquement) et nettoyage de l'ancien attribut `globeEffect`.

### **1.24.3**

- **Globe — positionnement précis** : les positions droite / gauche / haut / bas sont recentrées (le globe reste entièrement visible, plus de découpe), et un réglage fin est ajouté dans la sidebar — décalage horizontal / vertical (px) et taille — avec aperçu en direct dans le BO et sur le front.
- **Grille filtrable — CTA façon natif WordPress** : les réglages du bouton (couleurs, padding, rayon, bordure, alignements titre / extrait / bouton) passent dans l'onglet **Styles** avec des composants natifs (`UnitControl`, `ToggleGroupControl`). Nouvelle **bordure activable** (largeur + couleur + style, `BorderControl`). Aperçu **temps réel** dans l'éditeur (rendu inline).

### **1.24.2**

- **Animation globe** : le globe filaire devient une fonctionnalité activable / désactivable depuis la page d'options (activée par défaut), avec choix de la **position** (centre / droite / gauche / haut / bas) par section depuis la sidebar de l'éditeur, et **aperçu en direct dans l'éditeur WordPress** (CSS chargé aussi dans le canvas). CSS extrait de `style.css` vers `assets/css/globe.css`.
- **Grille filtrable** : nouveaux réglages du **bouton CTA** (couleur fond / texte + survol, padding, rayon, alignement) et **alignement des textes** (titre, description) depuis l'inspecteur — les overrides ne s'activent que s'ils sont réglés (style de bouton natif préservé par défaut).

### **1.24.1**

- **Fix Magic Page (front)** : `magic-page.css` est désormais chargé sur le front pour les sections `is-style-magic-dark` / `is-style-magic-light` (et les boutons `neomorphic` / `soft-pressed`), y compris quand elles vivent dans un **template FSE**. La détection couvre tous les marqueurs du design system (plus seulement la chaîne `g2rd-magic-page`) et résout le template de bloc courant — corrige le **fond blanc** des sections Magic sur le front (le chargement via `style_handle` au rendu n'était pas imprimé dans le `<head>`).

### **1.24.0**

- **WP Manager — généralisation** : les 19 templates FSE (archives, singles, `page-*`, `home`, `search`, `taxonomy`) alignés sur la charte — covers `bleubeige` → sections sombres `is-style-section-dark` + globe, pill eyebrows lime, cartes `is-style-card`, boutons `is-style-action` / `is-style-outline`, liens `accenthover` (AA).
- **Section wp-manager** : nouveau pattern réutilisable `section-wp-manager.php` (mock dashboard 100 % natif + CTA vers `wp-manager.g2rd.fr`), inséré avant la FAQ de l'accueil.
- **Globe géodésique filaire** : SVG icosphère `assets/img/wire-globe.svg` en fond des sections `.is-style-section-dark.g2rd-globe-bg` (couleur pilotée par le token lime, rotation lente, `prefers-reduced-motion`).
- **Patterns** : sections (services, cta, témoignages, faq…) et cartes (box, info-box, contact, details, présentation…) modernisées ; slugs périmés purgés (`tertiary`, `main`, `base`, `main-accent`, `border-dark`, `spacing|large/medium/small`).
- **Contenus Gutenberg** : dossier `Gutenberg/` (15 pages + template single, prêts à coller) — exclu du ZIP de production.
- **Fix** : FAQ + JSON-LD `FAQPage` dupliqués retirés (le bloc `g2rd/faq` génère déjà son schéma), zéro CSS personnalisé dans les pages, zéro couleur en dur.

### **1.23.0**

- **Refonte design — alignement wp-manager** : palette recalée sur le SaaS `wp-manager.g2rd.fr` (navy `#0f172a`, lime `#a3e635`, dégradé magenta-violet) + slugs sémantiques `border` / `surface` / `success` / `warning` / `danger`.
- **Variations de styles** (FSE, tokens uniquement, zéro CSS) : `core/group` → Section sombre, Carte, Carte sombre, Carte action (dégradé) ; `core/button` → Action (dégradé), Ghost, Outline.
- **Composants modernisés** : hero (pill, titre avec mot-clé surligné lime, double CTA, stats, halo radial), **headers (×2)** et **footer** avec boutons « Se connecter » (→ `g2rd.fr/account/`) et « Contact » (→ `g2rd.fr/contact/`), nouveaux patterns « bandeau de chiffres » et « cartes statistiques ».
- **Animations** : hover lift sur cartes/boutons, halo radial des sections sombres (`color-mix` sur tokens), respect de `prefers-reduced-motion`.
- **RGAA** : lime en aplat uniquement, dégradé d'action assombri pour contraste AA du texte blanc, liens en pink-600 (AA), tout en `var(--wp--…)` / `color-mix`.
- **Docs** : `DESIGN_AUDIT.md` (extraction + mapping FSE) et `CHANGELOG_DESIGN.md`.

### **1.22.0**

- **Charte graphique** : nouvelle palette navy/lime/rose en remplacement de bleu/beige.
- **Couleurs dynamiques** : tout le markup (patterns, parts, templates) et le CSS référencent les variables de la palette (`var(--wp--preset--color--*)` + `color-mix()` pour les translucides) — un changement de charte ou de variation de style se propage automatiquement à tous les blocs, sans repasser sur chacun.
- **Fix template parts** : résolution robuste du header/footer (retrait de l'attribut `theme` codé en dur dans les `wp:template-part`) — corrige l'erreur « élément de modèle supprimé ou non disponible » sur une install neuve ; suppression du template part fantôme `newsletter`.
- **Maintenance** : mises à jour de dépendances Dependabot (`@wordpress/scripts` 32.5.0, `@playwright/test` 1.61.1).

### **1.21.5**

- **Accessibilité (RGAA)** : compteurs affichant leur valeur réelle sans JS, liens de navigation `href="#"` redirigés vers une vraie destination, emojis décoratifs masqués aux lecteurs d'écran (`aria-hidden`), `alt=""` de secours sur les images de galerie, `autocomplete` + association label/champ sur les formulaires.
- **Accessibilité (structure)** : repère `<main>` ajouté à 15 templates — lien d'évitement fonctionnel sur toutes les pages.
- **Fix** : réparation de `archive-prestations.html` (tronqué depuis la 1.8.0 — pied de page et structure restaurés).
- **Grille filtrable** : CTA transformé en bouton WordPress natif avec choix du style natif (cohérence graphique) ; tailles de titre et d'extrait désormais appliquées côté front.

### **1.21.4**

- **Style** : refonte et réorganisation de `style.css` en sections structurées (variables `:root`, reset FSE, animations, images, articles cliquables, effet glass, particules, template produit FluentCart, responsive).
- **Fix** : montée de version pour forcer le rafraîchissement du cache navigateur — les modifications CSS de `style.css` n'étaient pas prises en compte tant que la version (cache-buster `?ver=`) restait identique.

### **1.21.3**

- **Fix mises à jour du thème** : la dernière release GitHub est désormais mise en cache (6 h, transient partagé par la vérification de MAJ et la fiche thème). Fini l'épuisement du quota API GitHub lors des snapshots REST du connector, qui faisait disparaître la mise à jour du thème custom dans le manager.
- **Robustesse** : un `403 rate limit` (qui n'est pas une erreur WP) est désormais détecté via le code HTTP, avec backoff de 15 min ; une mise à jour déjà connue n'est plus jamais effacée par un appel raté.

### **1.21.2**

- **MCP — `g2rd_create-full-post`** : crée un article complet (contenu, image à la une importée depuis une URL, catégories, tags, métas SEO) en un seul appel et une seule confirmation e-mail, là où il fallait 4 actions auparavant.
- **MCP — `g2rd_batch`** : regroupe jusqu'à 20 actions d'écriture en une seule confirmation (exécution séquentielle, statut par opération).
- **Sécurité** : vérification du type MIME réel des médias importés (sideload), bénéficiant aussi à `g2rd_upload-media` ; rollback automatique du média si la création de l'article échoue.
- **Style** : clarification du libellé de licence dans l'onglet Licence (FluentCart).

### **1.21.1**

- **Fix IA** : fiabilisation de la persistance du « Profil du site » (sauvegarde indépendante de la méthode HTTP, en-tête anti-cache, et garde-fou de diagnostic si une écriture d'option est bloquée).

### **1.21.0**

- **Profil du site IA** : le contexte (activité, ville, cible, ton) se saisit une seule fois dans Options G2RD → IA, puis est réinjecté automatiquement dans toutes les générations — fini la re-saisie dans chaque bloc.
- **Connecteur WordPress AI** : l'inférence passe par le WordPress AI Client (providers Anthropic/OpenAI) avec repli automatique sur l'appel direct Anthropic.
- **Panneau IA simplifié** dans les blocs (Hero, FAQ, CTA, Tarifs, Témoignage, Card) : plus de champs de contexte répétés.
- **Fix FluentCart** : reconnaissance du post type produit `fluent-products` (mise à jour de la version produit à chaque release).
- **Grille filtrable** : nouveaux contrôles du CTA (padding, bordure complète, rayon) — valeurs CSS libres (dont `clamp()` pour un rendu fluide), visibles dans l'éditeur et sur le front.

### **1.20.0**

- **Téléchargement FluentCart (g2rd.fr)** : nouvel endpoint sécurisé `/download/g2rd-theme.zip?license=…` qui valide la licence et streame le ZIP depuis un cache local hors webroot, mis à jour automatiquement à chaque release.
- **Livraison automatisée** : lien de téléchargement de la dernière version ajouté dans l'email d'achat et dans l'espace client (onglet Licences).
- **Admin licences** : alignement de l'onglet de gestion des licences (TabLicenceAdmin).

### **1.19.0**

- **theme.json enfant prioritaire** : le `theme.json` d'un thème enfant pilote désormais entièrement les réglages qu'il définit — palette, polices, espacements remplacent ceux du parent (deep-merge « enfant prioritaire ») ; les réglages absents héritent du parent.
- **Point d'extension `externalTabs`** : onglet externalisable sur la page d'options (filtre PHP + hook JS) pour brancher des modules tiers.
- **Bridge MCP — debug optionnel** : les traces du bridge stdio sont conditionnées à la variable `G2RD_MCP_DEBUG` (silencieuses par défaut).
- **Maintenance** : montée de `@wordpress/scripts` (Dependabot).

### **1.18.2**

- **Fix** : support thème enfant dans `composeThemeJson()` — les couleurs définies dans le `theme.json` du thème enfant sont désormais fusionnées avec celles du parent (ajout + surcharge par slug). La clé de cache intègre le `mtime` du `theme.json` enfant pour une invalidation automatique à chaque modification.

### **1.18.1**

- **Fix** : renommage des 37 outils MCP de `g2rd/xxx` vers `g2rd_xxx` pour respecter le pattern imposé par l'API Anthropic (`^[a-zA-Z0-9_-]{1,64}$`) — corrige le rejet de `tools/list` par Claude Desktop.

### **1.18.0**

- **Feature** : Nouvel outil MCP `upload-media` — télécharge une image depuis une URL et l'importe dans la médiathèque WordPress (types autorisés : jpg, png, gif, webp, svg, pdf ; limite 10 Mo).
- **Feature** : Nouvel outil MCP `upload-media-base64` — importe un fichier encodé en base64 dans la médiathèque (utile pour les images générées par Claude).
- **Feature** : Nouvel outil MCP `delete-media` — déplace un attachment en corbeille (suppression permanente impossible).
- **Refactor** : MCP passe de 34 à 37 outils.

### **1.17.0**

- **Feature** : MCP WordPress étendu à 34 outils — `get-post` avec HTML, taxonomies, SEO et image mise en avant ; `list-posts` avec filtres statut/recherche/catégorie/tag ; nouveaux outils lecture (get-post-meta, list-categories, list-tags, list-media, get-seo-data, get-seo-overview, get-redirections, list-plugins, get-theme-info, list-themes, get-options, get-users, get-site-health, get-cron-jobs, list-menus).
- **Feature** : 15 outils d'écriture MCP avec confirmation admin (delete-post, update-post étendu, update-post-meta, update-seo-data, create-redirection, create-category, create-tag, update-media, activate/deactivate/update-plugin, update-option whitelist, flush-cache, update-menu-item).
- **Refactor** : déplacement `export-theme.ps1` dans `tools/`.

### 1.16.3.1

- **Fix** : bridge MCP — ne répond plus aux notifications MCP (corrige l'erreur de validation `invalid_union` dans Claude Desktop).

### 1.16.3

- **Fix** : endpoint MCP déplacé de `g2rd/mcp/v1/` vers `g2rd/v1/mcp` — corrige la 404 sur Hostinger (conflit avec le plugin AI Assistant natif).

### 1.16.2

- **Fix** : double préfixe URL dans `apiFetch` — `restUrl` (URL absolue) remplacé par `restPath` (chemin relatif `/g2rd/v1/ai/`), corrige le 404 sur la génération IA en production.

### 1.16.1

- **Fix** : Message "Connecteur IA non configuré" remplacé par un lien cliquable vers Apparence › Options G2RD › IA.
- **Fix** : Thème sombre (dark chrome) retiré de la modal et du launcher IA — rendu neutre WordPress.

### 1.16.0

- **Feature** : Module IA G2RD — appel direct Anthropic (claude-sonnet-4-6), sans dépendance à `wp_ai_client()` ni plugin tiers. Clé API saisie dans les réglages, masquée en base.
- **Feature** : Refonte UI assistant IA — sidebar remplacée par une modal plein-écran (contexte, onglets, résultat inline avec Insérer / Copier / Régénérer).
- **Fix** : Validation IP stricte (`filter_var FILTER_VALIDATE_IP`) aux points d'entrée MCP et REST IA.
- **Fix** : Suppression optimiste des tokens MCP + config Claude Desktop via commande `g2rd-mcp-bridge` npm-link.
- **Fix** : Suppression ignore PHPStan `wp_ai_client` devenu obsolète.

### 1.15.3

- **Fix** : révocation d'un token MCP supprime immédiatement l'enregistrement en base de données.

### 1.15.2

- **Feat** : tokens MCP inactifs (révoqués/expirés) visibles avec badge statut + bouton « Supprimer » (purge BD).
- **Fix** : bridge MCP enveloppe les erreurs WordPress en JSON-RPC valide — élimine l'erreur de validation Zod côté Claude.

### 1.15.1

- **Feat** : g2rd-mcp-bridge déclaré comme binaire npm global (`npm link`) — configuration Claude.ai MCP sans chemin absolu.

### 1.15.0

- **Feat** : champ « Consignes personnalisées » dans les réglages Module IA (contexte site injecté dans le prompt).
- **Feat** : G2RDAiInspectorPanel intégré dans les blocs Pricing Table et Testimonial.
- **Feat** : compilation fr_FR.mo automatisée en CI lors des releases.
- **Fix** : source maps désactivées en production + .map existants supprimés du dépôt.
- **Fix** : wp_kses_post appliqué sur echo $markdown dans AgentDiscovery (PHPCS).
- **Fix** : webpack-dev-server mis à jour vers ^5.2.4 (vulnérabilité Dependabot #59).
- **Test** : couverture PHPUnit LicenseManager + GithubUpdater (29 tests).
- **Docs** : stratégie vendor/ documentée dans docs/internal/vendor-strategy.md.

### 1.14.0

- **Module IA G2RD** : nouveau module complet (AiModule, AiClient, AiRest, AiPrompts) — génération de contenu via WordPress AI Connectors, désactivable depuis la page d'options.
- **Panneau IA dans les blocs** : G2RDAiInspectorPanel intégré dans Hero, FAQ, CTA Band, Pricing Table, Testimonial et Card.
- **Tab "Module IA"** : nouvelle section dans la page d'options pour configurer les paramètres IA (activation, quotas, ton/longueur par défaut).
- **Bridge MCP stdio** : `tools/g2rd-mcp-bridge.js` — connecteur Claude Desktop via stdio pour le serveur MCP WordPress.
- **Fix** : endpoint MCP corrigé dans TabMcpTokens (`g2rd/v1` → `g2rd/mcp/v1/`), config Claude Desktop générée au bon format stdio.
- **Fix** : exclusion CSS LiteSpeed pour `accessibility.css` — le panneau d'accessibilité s'ouvre correctement après optimisation LiteSpeed.

### 1.13.7

- **Feat (filterable-grid)** : couleurs CTA personnalisables — fond, texte, survol fond, survol texte — via PanelColorSettings dans l'inspecteur Gutenberg.
- **Fix (filterable-grid)** : caractères spéciaux (apostrophes typographiques `&#8217;`, entités HTML nommées) s'affichaient littéralement dans les titres, extraits et noms de termes.

### 1.13.6

- **Fix** : page d'options admin inaccessible via `admin.php?page=g2rd-options` — le slug enregistré était `g2rd-theme-settings` (incohérence avec tous les liens du thème).
- **Fix** : navigation par hash dans la page d'options — `#mcp-queue` (et tout onglet) dans l'URL ouvre directement le bon onglet.
- **MCP** : code d'intégration complet (config Claude Desktop + Claude Code) affiché à la création d'un token API, et bouton "Voir config" sur chaque token existant.
- **Fix critique** : CSS des blocs `g2rd-card`, `g2rd-carousel`, `g2rd-countdown`, `g2rd-dynamic-content`, `g2rd-geo-faq`, `g2rd-geo-summary`, `g2rd-info`, `g2rd-typed` jamais livré en production — `block.json` pointait vers `src/*.css` exclu du ZIP de production. Migré vers `build/*.css` généré par webpack.

### 1.13.5

- **Fix (éditeur)** : supprime les warnings de dépréciation `SelectControl` et `RangeControl` WP 6.8+ — `__next40pxDefaultSize` et `__nextHasNoMarginBottom` ajoutés sur 65+74 occurrences dans 24 fichiers, compatibilité assurée jusqu'à WP 7.1.
- **Feat (blocs)** : dépréciations automatiques `g2rd-card` (4 versions), `g2rd-advanced-heading` (`fontSizeValue→fontSize`) et `g2rd-countdown` (`valueSize/labelSize→valueFontSize/labelFontSize`) — migration silencieuse des blocs existants lors d'une mise à jour thème sur un site client.
- **Chore** : bump `@playwright/test` 1.59.1 → 1.60.0.

### 1.13.4

- **Fix (Card)** : contrôle "Alignement des éléments" fonctionnel — passage à la CSS custom property `--g2rd-card-align` pour éliminer tout conflit de cascade entre inline style et sélecteurs CSS.
- **Fix (Card)** : overlay lien carte entière — ajout `cursor:pointer`, effet hover (fond semi-transparent) et `focus-visible` outline pour l'accessibilité clavier.

### 1.13.3

- **Fix (Card)** : `align-items: center` sur les positions gauche/droite — icône et contenu correctement alignés sur la même ligne.
- **Fix (Card)** : `display: block` sur l'overlay link (correction rendu lien carte entière).
- **Fix (MCP)** : migrations tables déclenchées sur `after_setup_theme` — tables créées lors des mises à jour GitHub (plus seulement à l'activation).
- **Fix (MCP)** : affichage du nom du token dans le tableau de la page d'options.
- **Fix (Filterable Grid)** : titres et extraits avec apostrophes ou accents affichés correctement — `wptexturize()` convertissait les apostrophes en entités HTML (`&rsquo;`) double-échappées par le JS.
- **Feat (Card)** : nouveaux contrôles dans l'onglet Styles — alignement global des éléments (`align-items`), écart média/contenu, écart entre éléments du contenu.

### 1.13.2

- **Fix** : Migrations MCP déclenchées sur `after_setup_theme` — tables `wp_g2rd_mcp_tokens` et `wp_g2rd_mcp_audit_log` créées lors des mises à jour GitHub (plus seulement à l'activation initiale).
- **Fix** : Page d'options — onglet Tokens MCP affiche correctement le nom du token (`token_name`).

### 1.13.1

- **Fix** : Bloc Card — `URLInput` importé depuis `@wordpress/block-editor` (était `@wordpress/components` → erreur à l'ouverture du panneau CTA).
- **Feature** : Bloc Card — position icône/image en haut alignée sur l'alignement du texte (gauche/centre/droite).
- **Feature** : Bloc Card — toggles pour masquer/afficher le sous-titre et la description (éditeur + front).
- **Feature** : Bloc Card — mode de lien exclusif : Désactivé / Bouton CTA / Carte entière cliquable (overlay `<a>` absolu).

### 1.13.0

- **Feature** : Contrôle de taille typographique par élément sur 14 blocs — panneau "Typographie" dans l'onglet Styles (presets S/M/L/XL/XXL du thème).
- **Feature** : Composant partagé `TypographySizePanel` — architecture unifiée, `FontSizePicker` presets, aucune duplication entre blocs.
- **Feature** : Page d'options admin — refonte visuelle complète (sidebar nav groupée par section, thème clair, polices Outfit + JetBrains Mono).
- **Feature** : SBOM CycloneDX JSON — inventaire automatique des dépendances PHP + npm sur chaque release GitHub.
- **Fix** : Audit MCP — câblage `X-G2RD-Screen`, `User-Agent` et `execution_ms` dans l'audit log (SP-1).
- **Fix** : `McpTokenManager` — passage du paramètre `$audit` manquant, correctif PHPStan.

### 1.12.1

- **Fix MCP audit** : câblage de `X-G2RD-Screen`, `User-Agent` et `execution_ms` dans chaque entrée d'audit (allowed et denied) — complète l'intent du JS bridge (SP-5).
- **CI SBOM** : nouveau workflow `sbom.yml` — génère un inventaire des dépendances CycloneDX JSON (Composer PHP + npm) signé via attestation sigstore et attaché à chaque GitHub Release.
- **Thème enfant** : dossier `g2rd-child/` ajouté localement (non versionné) avec `style.css`, `functions.php`, `theme.json` et palette de design prête à l'emploi.
- **Chore** : autoload Composer mis à jour pour `McpAbilities`, `McpConfirmationQueue` et `McpServer`.

### 1.11.2

- **Option BO** : bouton pause désactivé nativement sur tous les blocs animés (g2rd-carousel, g2rd-typed, g2rd-marquee, g2rd-testimonial) — activable via un toggle dans le panneau d'inspection Gutenberg.

### 1.11.1

- **Accessibilité RGAA 10.1** : `:focus-visible` sur boutons carousel, counter, login, options-page, code éditeur.
- **Accessibilité RGAA 13.1** : `prefers-reduced-motion` sur carousel, marquee, testimonial, typed.
- **Accessibilité RGAA 13.2** : bouton pause ⏸ sur marquee (g2rd-marquee + g2rd-testimonial), carousel autoplay, typed animation en boucle.
- **Accessibilité RGAA 2.4** : `aria-label="En-tête coloré"` sur header-color.html.
- **Accessibilité RGAA 9.1** : `<blockquote>/<cite>` sémantique sur le bloc testimonial (mode manuel + Google Reviews).
- **Accessibilité RGAA 12.8** : `aria-current="page"` dynamique sur les liens de navigation actifs.
- **Accessibilité RGAA 4.1/12.8** : focus trap + retour de focus sur g2rd-modal et g2rd-sliding-panel.
- **Accessibilité RGAA 10.2** : `aria-hidden` dynamique sur le contenu masqué de g2rd-toggle-content.
- **Accessibilité RGAA 6.1** : alternative textuelle accessible sur g2rd-map (screen-reader-text).
- **Accessibilité RGAA 12.1** : `aria-label` sur les liens icône-seule de g2rd-icon-box.
- **Accessibilité RGAA 4.1** : `aria-controls`, `aria-live`, `aria-current` sur g2rd-slider.

### 1.11.0

- **Bloc** : nouveau bloc G2RD Pin Scroll — séquence d'images synchronisée au défilement (style Apple), verrouillé derrière licence + feature toggle.
- **Accessibilité** : refonte complète du panneau d'accessibilité flottant — localStorage, aria-live, icônes distinctes, profils rapides (Dyslexie, Basse vision, Anti-mouvement), reset, mobile-responsive.
- **RGAA** : intégration de `inc/rgaa-accessibility.php` directement dans le thème (8 correctifs : aria-label réseaux sociaux, lire la suite, privacy, formulaires Fluent Forms, skip-link, images décoratives).
- **Dark mode** : isolation CSS Fluent Community — les blocs code de Fluent Community ne sont plus impactés par le dark mode du thème.
- **Fix** : `overflow-x: clip` sur `.g2rd-magic-page` (RGAA 10.4 — zoom 200% sans troncature horizontale).

### 1.10.7

- **Fix (RGAA 10.4)** : remplacement de `overflow: hidden` par `overflow-x: clip` sur `.g2rd-magic-page` et `.g2rd-magic-dark` — le contenu textuel n'est plus tronqué au zoom navigateur 200%.

### 1.10.6

- **Accessibilité (RGAA 6.1)** : champs `aria-label` éditables ajoutés sur les blocs g2rd-card, g2rd-hero, g2rd-cta-band, g2rd-pricing-table et g2rd-filterable-grid pour rendre explicites les liens au texte ambigu.
- **Accessibilité (RGAA 3.2)** : contraste des couleurs `muted` et `neutral-500` corrigé — ratio ≥ 4.59:1 sur fond crème (WCAG AA).
- **Accessibilité (RGAA 1.1)** : attributs `alt` de substitution ajoutés aux patterns `section-temoignages` (3 avatars) et `card-info-box` (icône).
- **Updater** : lien "Afficher les détails de la version" ajouté sur la page Mises à jour WordPress pour le thème G2RD.
- **Fix** : résolution vulnérabilité `basic-ftp` (npm audit fix).

### 1.10.5

- **Feature** : édition inline RichText sur 7 blocs (g2rd-cta-band, g2rd-hero, g2rd-card, g2rd-advanced-heading, g2rd-geo-summary, g2rd-pricing-table, g2rd-geo-faq) — le contenu textuel s'édite directement sur le canvas sans passer par la sidebar.
- **Feature** : nouveau bloc `g2rd/effect-kits` enregistré — support dans `BlockEditorAutoload` (localisation licence éditeur) et dans la page d'options.
- **Fix** : `aria-hidden="true"` ajouté sur les icônes Dashicons décoratives dans g2rd-card, g2rd-info et g2rd-counter.
- **Fix** : g2rd-carousel — fallback `alt` sur les images de carrousel (`caption` si `alt` vide).
- **Fix** : g2rd-pricing-table `render.php` — `wp_kses_post` remplace `esc_html` pour `ctaText` et `badge` (support HTML RichText).

### 1.10.4

- **Feature** : lien « Voir les détails de la version X.Y.Z » dans la notification de MAJ WordPress — ouvre un modal Thickbox avec le changelog formaté depuis la release GitHub.
- **Fix** : `getThemeInfo` retourne désormais un objet stdClass (attendu par `theme-install.php`).

### 1.10.3

- **Fix** : groupe cliquable — `next_tag()` sans filtre de classe (robuste en WP 6.6+) ; `cursor:pointer` injecté via `wp_head` indépendamment du JS ; navigation via `window.location.href` au lieu de `link.click()`.

### 1.10.2

- **Fix** : groupe cliquable — regex remplacé par `WP_HTML_Tag_Processor` (WP 6.2+) pour compatibilité fiable avec les structures de blocs WordPress 6.6+ (classes layout multiples, inner container).
- **Fix** : CSS manquant en navigation privée — suppression du `defer_non_critical_css` dans `PerformanceCSS` (conflit avec `css_async.min.js` de LiteSpeed Cache en cache froid).

### 1.10.1

- **Fix** : groupe cliquable — `readyState` check remplace `DOMContentLoaded` pour compatibilité LiteSpeed Cache (callback ne se déclenchait jamais si LiteSpeed avait déjà exécuté le DOM) ; `cursor: pointer` ajouté sur le groupe activé ; `clickable-articles.js` exclu de l'optimisation LiteSpeed.

### 1.10.0

- **Performance** : CSS critique inliné dans `<head>` via `PerformanceCSS` — footer et micro-interactions chargés en différé (amélioration FCP/LCP).
- **Performance** : `font-display: swap` sur les 8 polices du thème — texte visible pendant le chargement des polices (amélioration FCP).
- **Performance** : lazy loading intelligent via `PerformanceImages` — première image en `eager/fetchpriority=high`, reste en `lazy/decoding=async` avec dimensions explicites (amélioration CLS/LCP).
- **Performance** : preload de l'image hero dans `<head>` via `parse_blocks()` (amélioration LCP).
- **Performance** : détection WebP automatique via `wp_content_img_tag` — swap vers `.webp` si disponible sur le serveur.
- **Performance** : suppression `feed_links_extra` et déqueue conditionnel de `comment-reply` (réduction TBT).
- **Performance** : cache transients centralisé via `PerformanceCache` — CSS critique 24h, JSON-LD 12h, invalidation automatique sur `switch_theme`/`save_post`.
- **Performance** : `PerformanceAudit` — log WP_DEBUG : SQL, styles, scripts et taille HTML par page.
- **Fix** : suppression des preload GSAP CDN qui causaient des warnings console « preloaded but not used within a few seconds ».
- **Fix** : bloc Google Reviews — cache stale permanent (fallback sur dernières données connues si API en erreur ou clé manquante).
- **Style** : composants page prestation intégrés dans `magic-page.css` — supprime le CSS inline Gutenberg des `<!-- wp:html -->`.

### 1.9.3

- **Fix FAQ GEO** : mode `<details>/<summary>` — `allowMultiple` fonctionnel sur le frontend via événement `toggle` natif ; masquage du marqueur `<summary>` dans Firefox, Chrome et Safari (`list-style: none` + `::marker { content: none }`).
- **Perf** : suppression de `wp-embed.min.js` sur toutes les pages frontend — script oEmbed inutile sur un site vitrine (~3 KB JS évités).
- **Perf** : déqueue automatique des assets frontend des plugins admin-only (Hostinger AI, ManageWP Worker, Fluent Boards, Fluent Security, Fluent Messaging, Loco Translate) via `ScriptsManager::dequeuePluginAssets()` ; filtre `g2rd_dequeue_plugin_handles` pour personnalisation.
- **Perf** : blocs Counter, Typed, FAQ migrés de `"script"` vers `"viewScript"` — leurs scripts ne chargent plus dans le canvas Gutenberg (éditeur plus léger), le frontend est inchangé.

### 1.9.1

- **Sécurité** : chargement dynamique des classes renforcé — `realpath()`, `basename()`, `str_starts_with()` + confinement au répertoire `classes/`.
- **Fix FAQ** : overflow corrigé éditeur/frontend + option `allowMultiple` accordéon fonctionnelle dans le canvas Gutenberg.
- **CI** : correction des faux positifs PHPCS Security sur les `require_once` dynamiques.
- **Dépendances** : `npm audit fix` axios high severity.

### 1.9.0

- **Sécurité** : validation `accentColor` avant injection dans `dangerouslySetInnerHTML` du bloc Hero — protection XSS sur l'attribut style.
- **Sécurité** : strip `<script>` sur `price_html` dans filterable-grid/view.js — défense en profondeur sur l'HTML WooCommerce/FluentCart.
- **Fix** : memory leak `setTimeout` dans `TabLicence.js` — `clearTimeout` ajouté à l'unmount via `useRef` + `useEffect`.
- **Perf** : `cardOpts` et `cardColors` mémorisés avec `useMemo` dans filterable-grid/edit.js — re-renders inutiles des cartes éliminés.
- **Fix** : `openIndex` de l'accordéon FAQ resynchronisé avec l'attribut `openFirst` via `useEffect`.
- **Refactor** : `TabLicence.js` migré de 6 `useState` vers `useReducer` — transitions d'état déterministes.
- **UX** : `window.confirm()` remplacé par `<ConfirmDialog>` WordPress dans l'onglet Licence.
- **Refactor** : 40 `require_once` statiques remplacés par un glob dynamique avec ordre de priorité dans `functions.php`.
- **Feat** : setup Playwright E2E — config, `.env.example`, specs hero/carousel/faq, CI optionnel.
- **Docs** : design system complet — tokens, blocs, patterns, features, page Gutenberg.
- **Chore** : normalisation des noms de dossiers de blocs en kebab-case (`g2rd-*`).

### 1.8.6

- **Fix dark mode** : couverture complète de tous les blocs (Testimonial, FilterableGrid, Modal, Counter, Carousel, Countdown, GEO Summary, FAQ, Toggle Content, Slider, Header).
- **Fix** : synchronisation cookie/localStorage corrigée — le dark mode PHP (body class) restait actif après désactivation JS.
- **Fix a11y** : contrastes WCAG 2.1 corrigés en dark mode — `contrast-3` #9e9e9e (6.99:1 AA), liens #7cb4f5 (5.5:1 AA), FAQ accent secondaire gold (7.37:1 AAA), GEO Summary tagline/bullet (7.37:1 AAA).

### 1.8.5

- **Fix** : Table des matières — cache-buster `view.asset.php` mis à jour pour forcer le rechargement du JS corrigé (hash identique = ancien fichier servi par LiteSpeed/navigateur).

### 1.8.4

- **Fix** : Table des matières — priorité du sélecteur corrigée, seuls les titres du contenu de l'article (`.wp-block-post-content`) sont indexés, plus les titres de la page entière.

### 1.8.3

- **Perf** : Plus Jakarta Sans — `fontDisplay: swap` + preload déclaré en `<head>` (police découverte à 334ms dans la chaîne critique).
- **Perf** : `fetchpriority="high"` automatique sur la première image LCP des templates FSE (suppression du délai d'affichage élément).
- **Perf** : stratégie `defer` appliquée automatiquement à tous les `viewScript` des blocs g2rd (suppression du render-blocking sur LCP/FCP).

### 1.8.2

- **Feat** : Agent Discovery — WebMCP (`navigator.modelContext.provideContext()`), Agent Skills index (`/.well-known/agent-skills/index.json`), MCP Server Card (`/.well-known/mcp/server-card.json`), Link headers RFC 8288 pour la compatibilité agents IA.
- **Fix** : page de connexion WordPress — responsive mobile/tablette corrigé (media queries injectées dans le CSS inline après les règles dynamiques).

### 1.8.1

- **Testimonial** : nouveau toggle "Lien vers Google Business" — la barre de note globale (logo Google + étoiles + nombre d'avis) devient un lien cliquable vers la fiche Google Maps, activable dans le panneau du bloc, sans saisie manuelle d'URL.
- **GoogleReviews API** : champ `url` ajouté aux fields Places API → exposé en `place_url` dans la réponse REST et inclus dans le cache transient 12h.

### 1.8.0

- **Templates** : redesign complet des 21 templates FSE — heroes bleubeige gradient, barres de stats navy, sections cream, CTA bands cohérents sur toutes les pages (page-accueil, page-agence, page-artisan, page-vtc, page-ecommerce, page-contact, page-landing, page-services, page.html, single.html, archive.html, search.html, 404.html, single/archive CPT portfolio/prestations/qui-sommes-nous, taxonomy-site_web).
- **CSS** : `assets/css/header.css` + `assets/css/footer.css` — styles du header dark/light et du footer glassmorphism extraits dans des fichiers CSS dédiés (separation of concerns, maintenance facilitée).
- **ScriptsManager** : enqueue global de `g2rd-header` et `g2rd-footer` sur toutes les pages frontend.

### 1.7.3.2

- **fix** : FAQPage JSON-LD en double — les items de tous les blocs FAQ (`g2rd/faq` mode GEO et `g2rd-geo-faq`) sont fusionnés dans un seul `<script type="application/ld+json">` émis en `wp_footer`, éliminant l'alerte Google Search Console "Champ FAQPage en double".
- **fix(CI)** : `package.json` verrouillé à 3 parties (`1.7.3`) pour compatibilité `verify-release-version.sh`.

### 1.7.3.1

- **fix** : `composer.lock` resynchronisé — hash de contenu désaligné après la mise à jour de `extra.g2rd_theme_version` en 1.7.3, corrigeant l'erreur CI `composer validate`.
- **docs** : CLAUDE.md mis à jour — table des skills disponibles, Magic Page design system, features admin, LiteSpeed compatibility.

### 1.7.3

- **feat** : Anti-FOUC dark mode — script inline dans `<head>` (priority 1) élimine le flash lumière→sombre avant le rendu.
- **feat** : FSE templates persistants — `wp_option` résistant aux flush de transients et aux mises à jour ; suppression conservatrice (trash/auto-draft uniquement).
- **feat** : Panneau d'accessibilité contrôlable depuis la page d'options admin (toggle + icône dashicons).
- **feat** : Magic Page design system — `magic-page.css` conditionnel via `style_handle`, 4 styles de blocs (magic-dark, magic-light, neomorphic, soft-pressed), 2 patterns.
- **fix** : LiteSpeed Cache — filtre `litespeed_optm_js_exc` exclut `dark-mode.js`, `accessibility.js` et `fluent-cart` du defer LiteSpeed.
- **fix** : GSAP preload 404 — URLs CDN Cloudflare corrigées avec `crossorigin="anonymous"`.
- **fix** : `clickable-articles.js` — preload warning supprimé (conflit avec LiteSpeed defer).
- **perf** : `will-change: transform` déplacé sur `:hover` uniquement — réduit la saturation GPU sur pages denses.
- **perf** : Scroll listener passif (`{ passive: true }`) + throttle `requestAnimationFrame` dans `accessibility.js`.

### 1.7.2.3

- **Fix** : styles du bloc FAQ absents en production — `src/style.css` exclu du ZIP ; compilation webpack vers `build/style-style.css` + `block.json` mis à jour.

### 1.7.2.2

- **Style** : redesign frontend bloc FAQ — accordéon "Editorial Lines" avec numéros CSS counter (`01`, `02`…), séparateurs horizontaux, icône cercle animé (fill au survol/ouverture), barre accent gauche `scaleY`, fade-in + slide des réponses alignées sous le texte question.

### 1.7.2.1

- **Fix** : classmap Composer régénérée — classe `AgentDiscovery` absente au démarrage du thème.
- **Fix CI** : permissions exécutables (`+x`) restaurées sur `vendor/bin/` (perte depuis Windows).
- **Chore** : `vendor/` dev-dependencies ajoutées (phpunit, phpstan, WPCS, PHPCompatibility) + `composer.lock` synchronisé.

### 1.7.2

- **Agent Discovery** : nouvelle classe `AgentDiscovery` — RFC 8288 Link headers (`service-desc`, `api-catalog`), endpoint `/.well-known/api-catalog` (RFC 9727, `application/linkset+json`), négociation Markdown (`Accept: text/markdown`), Content Signals dans `robots.txt`.
- **Marquee** : support layout (`inherit: false`), CSS `alignfull`/`alignwide`, `box-sizing: border-box`.
- **GEO Summary** : déprécié v1 enregistré (migration badge GEO → v2 sans badge), null-safety sur `keyPoints`.

### 1.7.1.4

- **Fix CI** : release.yml — hostname MySQL `127.0.0.1` au lieu de `mysql` (jobs sans container GitHub Actions).

### 1.7.1.3

- **Fix CI** : verify-theme-zip.sh — herestring `<<<` au lieu de `echo | grep` pour éviter EPIPE avec `pipefail` (fausse erreur "index.php absent du ZIP").

### 1.7.1.2

- **Fix** : semver package.json — versions 4-parties tronquées à 3 pour compatibilité wp-scripts.
- **Fix** : script verify-release-version.sh — comparaison package.json tolère les versions WordPress 4-parties.

### 1.7.1.1

- **Fix** : alignement des versions (package.json, readme.txt, composer.json) après release 1.7.1.
- **Fix** : synchronisation composer.lock suite au bump de version.

### 1.7.1

- **Fix CI** : PHPStan — config neon, mémoire illimitée, excludePaths optionnels.
- **Fix CI** : PHPCS — fallback statique sans glob, sync composer.lock, scope security audit.
- **Sécurité** : override postcss ^8.5.10 (GHSA-qx2v-qp2m-jg93 XSS).

### 1.7.0

- **Autoloader** : chargement PSR-4 via Composer avec fallback require_once pour les ZIPs de production sans vendor/.
- **Licence** : mode dégradé gracieux — blocs existants préservés (inserter désactivé) si licence inactive, au lieu de désinscrire les blocs.
- **Éditeur** : notice WordPress affichée dans l’éditeur quand la licence est inactive.
- **Sécurité** : messages d’erreur du gestionnaire de licences masqués en production (détails visibles uniquement avec WP_DEBUG).
- **Tests** : infrastructure PHPUnit + smoke tests des classes critiques + tests JS blocs Gutenberg.
- **CI** : release.yml — vérification d’alignement des versions, audit Composer/npm, test d’installation WordPress via wp-cli.
- **CI** : scripts de vérification ZIP et d’alignement de version (tools/).
- **Fix** : enqueueLicenseEditorNotice attaché au bon handle wp-dom-ready.
- **Fix** : python3 remplacé par node dans verify-release-version.sh.
- **PHPCS** : règles durcies — suppressions globales remplacées par exceptions ciblées par fichier.
