#!/usr/bin/env bash
# Build an installable release zip: plugin code + prefixed WP Foundation, no dev tools.
# Usage: bin/build-zip.sh [output-dir]   (default: dist/)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SLUG="where-to-buy-pro"
OUT="$(cd "${1:-$ROOT}" && pwd)"; [ -z "${1:-}" ] && OUT="$ROOT/dist"
VERSION="$(sed -n 's/^ \* Version: *//p' "$ROOT/$SLUG.php" | tr -d '[:space:]')"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
DEST="$WORK/$SLUG"

mkdir -p "$DEST" "$OUT"
cp -r "$ROOT"/{$SLUG.php,readme.txt,composer.json,composer.lock,src,assets} "$DEST/"
mkdir -p "$DEST/tools/strauss"
cp "$ROOT"/tools/strauss/{composer.json,composer.lock,strauss.php} "$DEST/tools/strauss/"

cd "$DEST"
# Full install runs Strauss (installed apart, in tools/strauss/), which writes vendor-prefixed/.
composer install --no-interaction --no-progress --quiet
# Rebuild the autoloader for runtime code only, then drop everything else in vendor/.
composer dump-autoload --no-dev --classmap-authoritative --quiet
# Keep the Freemius SDK (loaded by Composer's files autoload; never prefixed: Freemius shares one
# copy between plugins).
find vendor -mindepth 1 -maxdepth 1 ! -name autoload.php ! -name composer ! -name freemius -exec rm -rf {} +
find vendor/freemius -mindepth 1 -maxdepth 1 ! -name wordpress-sdk -exec rm -rf {} +
# composer/* dev packages (Strauss needs composer/composer) also live in vendor/composer/.
find vendor/composer -mindepth 1 -maxdepth 1 -type d -exec rm -rf {} +
rm -rf composer.json composer.lock tools

# Fail the build if an unprefixed copy of the library slipped in.
if grep -rqE "namespace (Bignall\\\\WPFoundation|Anthropic)( |;|\\\\)" vendor vendor-prefixed 2>/dev/null; then
	echo "Unprefixed WP Foundation or Anthropic SDK found in build" >&2; exit 1
fi

if grep -q "public const ID = '';" "$DEST/src/Licence.php"; then
	echo "Note: no Freemius product ID in src/Licence.php, so this build has licensing switched off." >&2
fi

rm -f "$OUT/$SLUG-$VERSION.zip"
(cd "$WORK" && zip -qr "$OUT/$SLUG-$VERSION.zip" "$SLUG")
echo "$OUT/$SLUG-$VERSION.zip"
