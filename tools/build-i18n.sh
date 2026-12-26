#!/usr/bin/env bash
# Traductions du thème (WP-CLI).
#   bash tools/build-i18n.sh pot   # régénère g2rd.pot et met à jour les .po (après npm run build)
#   bash tools/build-i18n.sh       # compile les .mo et .json depuis languages/g2rd-*.po
set -euo pipefail
cd "$(dirname "$0")/.."
WP="${WP_CLI:-wp}"

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

if [ "${1:-}" = "pot" ]; then
	# Copie limitée aux fichiers du dépôt : un thème enfant local, ignoré par git, ne doit pas entrer au catalogue.
	mkdir "$tmp/theme"
	git ls-files -co --exclude-standard | while IFS= read -r f; do [ -f "$f" ] && printf '%s\n' "$f"; done |
		tar -cf - -T - | tar -xf - -C "$tmp/theme"
	# blocks/*/src exclu : le nom des JSON est calculé d'après le fichier compilé réellement chargé.
	"$WP" i18n make-pot "$tmp/theme" "$PWD/languages/g2rd.pot" --domain=g2rd \
		--exclude="blocks/*/src,blocks/shared,tests,tools,docs,assets/js/vendor,assets/vendor"
	# Références et nouvelles chaînes reportées dans les .po : make-json s'appuie sur ces références.
	"$WP" i18n update-po languages/g2rd.pot languages/
	exit 0
fi

for po in languages/g2rd-*.po; do
	locale="${po#languages/g2rd-}"
	locale="${locale%.po}"
	"$WP" i18n make-mo "$po" languages/
	# make-json purge les chaînes JS du .po selon sa version : il travaille sur une copie.
	cp "$po" "$tmp/"
	"$WP" i18n make-json "$tmp/g2rd-$locale.po" languages/
	# {locale}.mo : lu par load_theme_textdomain. g2rd-{locale}.mo : nécessaire à WP 6.6 après un changement de langue.
	cp "languages/g2rd-$locale.mo" "languages/$locale.mo"
done
