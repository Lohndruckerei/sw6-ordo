#!/bin/bash
# Alle Prüfungen lokal (gleiche Schritte wie .github/workflows/ci.yml). Aus dem Plugin-Verzeichnis aufrufen.
set -euo pipefail
echo "== PHP-Syntax"
LINT=$(find src -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v '^No syntax errors' || true)
[ -z "$LINT" ] || echo "$LINT"
if grep -q 'Parse error' <<< "$LINT"; then echo "PHP-Syntaxfehler"; exit 1; fi
echo "== Snippets"
node .github/scripts/check-snippets.mjs
echo "== Arbeitsplatz-Regeln (node --test)"
TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
echo "== Kern-Regeln (node --test)"
TZ=Europe/Berlin node --no-warnings --test tests/Kern/
echo "== Frontend-Regeln (node --test)"
node --no-warnings --test tests/Frontend/
echo "== Vorlagen (Vue-Compiler)"
node .github/scripts/check-templates.cjs
echo "== Dienste (services.xml gegen Konstruktoren)"
php .github/scripts/check-services.php
echo "== Routen (jeder Controller-Ordner in routes.xml eingebunden)"
MISSING=0
for f in $(grep -rl --include='*Controller.php' '#\[Route' src); do
    dir="$(dirname "$f")"
    case "$dir" in src/Controller/*|src/Controller) dir=src/Controller ;; src/Storefront/Controller*) dir=src/Storefront/Controller ;; esac
    rel="../../${dir#src/}/"
    if ! grep -q "resource=\"$rel\"" src/Resources/config/routes.xml; then echo "Nicht in routes.xml: $rel ($f)"; MISSING=1; fi
done
[ "$MISSING" = 0 ] || { echo "Routen fehlen in src/Resources/config/routes.xml"; exit 1; }
echo "✓ Alle Prüfungen bestanden."
