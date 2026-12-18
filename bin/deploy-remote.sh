#!/usr/bin/env bash
# Runs ON the server. The deploy workflow feeds it over SSH, so nothing has to be installed there:
#
#   ssh site 'bash -s -- deploy   /home/customer/www/<site> php' < bin/deploy-remote.sh
#   ssh site 'bash -s -- rollback /home/customer/www/<site> php' < bin/deploy-remote.sh
#
# deploy expects the release tarball at <site>/.deploy/release.tar.gz. It:
#   1. unpacks it to <site>/.deploy/incoming
#   2. runs migrations with the NEW code against the live database, before switching. So a
#      migration must keep the running (old) code working: add tables and columns; drop or
#      rename only in a later release, once nothing reads them. Then it seeds the exercise
#      library from database/seed/exercises.json (bin/seed-exercises.php).
#   3. swaps the code folders, keeping the old ones in <site>/.deploy/previous
#   4. copies the new public_html files over the live ones. Files the host put there
#      (.well-known and the like) are never touched; files an earlier release published and
#      this one does not are removed.
#
# rollback puts back what step 3 and 4 replaced. It does not undo migrations or the seed (step 2).
#
# Never touched: config.php, storage/, and anything in public_html that a release did not put there.
set -euo pipefail

action=${1:?usage: deploy-remote.sh deploy|rollback <site folder> [php binary]}
site=${2:?site folder}
php=${3:-php}

work="$site/.deploy"
incoming="$work/incoming"
previous="$work/previous"
manifest="$work/public_manifest.txt"
code=(src vendor bin database composer.json build.json)

fail() { echo "deploy: $*" >&2; exit 1; }

[ -d "$site/public_html" ] || fail "$site/public_html does not exist. Is the site folder right?"
[ -f "$site/config.php" ] || fail "$site/config.php is missing. Create it from config.example.php first (docs/DEPLOY.md)."
"$php" -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' \
  || fail "$php is PHP $("$php" -r 'echo PHP_VERSION;'); 8.4 or newer is needed. Set PHP_BIN for this environment (docs/DEPLOY.md)."

# Copy release files into public_html and remove ones an earlier release published that this
# one does not. Hashed files under assets/ are kept for two weeks, because a page loaded just
# before the deploy may still ask for them.
publish() {
  local from=$1 next="$work/public_manifest.next"
  (cd "$from" && find . -type f | LC_ALL=C sort) > "$next"

  mkdir -p "$previous/public_html"
  if [ -f "$manifest" ]; then
    cp "$manifest" "$previous/public_manifest.txt"
    while IFS= read -r file; do
      if [ -f "$site/public_html/$file" ]; then
        mkdir -p "$previous/public_html/$(dirname "$file")"
        cp -p "$site/public_html/$file" "$previous/public_html/$file"
      fi
    done < "$manifest"
  fi

  cp -a "$from/." "$site/public_html/"

  if [ -f "$manifest" ]; then
    LC_ALL=C comm -23 "$manifest" "$next" | awk '!/^\.\/assets\//' | while IFS= read -r file; do
      rm -f "$site/public_html/$file"
    done
  fi
  if [ -d "$site/public_html/assets" ]; then
    (cd "$site/public_html" && find ./assets -type f -mtime +14 | LC_ALL=C sort) \
      | LC_ALL=C comm -23 - "$next" | while IFS= read -r file; do
          rm -f "$site/public_html/$file"
        done
  fi
  mv "$next" "$manifest"
}

case "$action" in
  deploy)
    [ -f "$work/release.tar.gz" ] || fail "no release at $work/release.tar.gz"
    rm -rf "$incoming"
    mkdir -p "$incoming"
    tar -xzf "$work/release.tar.gz" -C "$incoming"
    [ -f "$incoming/vendor/autoload.php" ] || fail "the release has no vendor/autoload.php"

    echo "deploy: migrating"
    YOKED_CONFIG="$site/config.php" "$php" "$incoming/bin/migrate.php"

    echo "deploy: seeding the exercise library"
    YOKED_CONFIG="$site/config.php" "$php" "$incoming/bin/seed-exercises.php"

    echo "deploy: switching code"
    rm -rf "$previous"
    mkdir -p "$previous"
    for item in "${code[@]}"; do
      if [ -e "$site/$item" ]; then
        mv "$site/$item" "$previous/$item"
      fi
      mv "$incoming/$item" "$site/$item"
    done

    echo "deploy: publishing public_html"
    publish "$incoming/public_html"
    mkdir -p "$site/storage"

    rm -rf "$incoming" "$work/release.tar.gz"
    echo "deploy: live $(cat "$site/build.json")"
    ;;

  rollback)
    [ -d "$previous/src" ] || fail "there is no previous release to roll back to"
    for item in "${code[@]}"; do
      if [ -e "$previous/$item" ]; then
        rm -rf "${site:?}/${item:?}"
        mv "$previous/$item" "$site/$item"
      fi
    done
    if [ -d "$previous/public_html" ]; then
      cp -a "$previous/public_html/." "$site/public_html/"
    fi
    if [ -f "$previous/public_manifest.txt" ]; then
      mv "$previous/public_manifest.txt" "$manifest"
    fi
    rm -rf "$previous"
    echo "deploy: rolled back to $(cat "$site/build.json" 2>/dev/null || echo 'the previous release')"
    ;;

  *)
    fail "unknown action $action"
    ;;
esac
