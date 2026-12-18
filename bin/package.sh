#!/usr/bin/env bash
# Assemble a release folder: exactly the files the server needs, laid out like the site folder.
#
#   composer install --no-dev --optimize-autoloader
#   (cd app && npm ci && npm run build)
#   bin/package.sh build/release
#
# The result mirrors the site folder on the server (the folder above public_html):
#
#   src/ vendor/ bin/ database/ composer.json build.json
#   public_html/          .htaccess, api/index.php and the built app from app/dist
#
# config.php is never part of a release: it lives only on the server.
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
out=${1:?usage: bin/package.sh <output folder>}

[ -f "$root/vendor/autoload.php" ] || { echo "package: run composer install first" >&2; exit 1; }
[ -f "$root/app/dist/index.html" ] || { echo "package: run npm run build in app/ first" >&2; exit 1; }
if [ -d "$root/vendor/phpunit" ]; then
  echo "package: vendor/ has dev packages; run composer install --no-dev first" >&2
  exit 1
fi

rm -rf "$out"
mkdir -p "$out"

# tar rather than cp, to leave out .git folders that source installs of packages bring along.
tar -C "$root" --exclude=.git -cf - src vendor bin database composer.json | tar -C "$out" -xf -
cp -a "$root/public_html" "$out/public_html"
cp -a "$root/app/dist/." "$out/public_html/"

sha=${GITHUB_SHA:-$(git -C "$root" rev-parse HEAD)}
ref=${GITHUB_REF_NAME:-$(git -C "$root" rev-parse --abbrev-ref HEAD)}
printf '{"sha":"%s","ref":"%s","built_at":"%s"}\n' "$sha" "$ref" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$out/build.json"

echo "package: release for ${sha:0:7} in $out"
