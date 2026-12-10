#!/usr/bin/env bash
#
# Translation files: build the .pot, compile .mo and script JSON.
#
#   ./scripts/i18n.sh pot       rebuild languages/<domain>.pot from the files in scope
#   ./scripts/i18n.sh compile   .po -> .mo and per-script .json for every locale
#   ./scripts/i18n.sh check     the release gate (no WP-CLI needed): php scripts/check-pot.php
#
# Needs WP-CLI with the i18n command: a local `wp`, or Docker with the
# wordpress:cli image (pulled on first use). Neither is needed for `check`.
#
# Why the staging copy: `wp i18n make-pot` does not understand PHP named
# arguments and silently drops every `__('Text', domain: 'wppilot')` call,
# which is how nearly every string here is written. The staged copy holds only
# the files in scope (scripts/i18n-scope.php) with those labels removed, on the
# same lines, so make-pot reads the calls and the references still point at
# the real file and line.
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT="$(pwd)"
MAIN="$(ls ./*.php | xargs grep -l '^ \* Plugin Name:' | head -1)"
DOMAIN="$(grep -m1 '^ \* Text Domain:' "$MAIN" | sed 's/.*Text Domain:[[:space:]]*//' | tr -d '[:space:]')"
NAME="$(grep -m1 '^ \* Plugin Name:' "$MAIN" | sed 's/.*Plugin Name:[[:space:]]*//' | tr -d '\r')"
VERSION="$(grep -m1 '^ \* Version:' "$MAIN" | sed 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')"
LANG_DIR="$ROOT/languages"

wp_cli() {
  # $1: host folder to mount at /work; rest: wp arguments (paths relative to /work).
  local dir="$1"; shift
  if command -v wp >/dev/null 2>&1 && wp i18n --help >/dev/null 2>&1; then
    ( cd "$dir" && wp "$@" )
    return
  fi
  local mount="$dir"
  if command -v cygpath >/dev/null 2>&1; then mount="$(cygpath -m "$dir")"; fi
  MSYS_NO_PATHCONV=1 docker run --rm -u root -v "$mount:/work" -w /work wordpress:cli-php8.3 wp --allow-root "$@"
}

cmd="${1:-}"
case "$cmd" in
  pot)
    STAGE="$(mktemp -d)"
    trap 'rm -rf "$STAGE"' EXIT
    php -r '
      require $argv[1] . "/scripts/lib/i18n-scan.php";
      foreach (i18n_scan_scope_files($argv[1]) as $rel) {
          $src = file_get_contents($argv[1] . "/" . $rel);
          if (str_ends_with($rel, ".php")) {
              // Drop named-argument labels inside the calls; positions already match.
              $src = preg_replace("/([(,]\\s*)(?:text|single|singular|plural|number|context|domain):\\s+(?=[\x27\"\$])/", "\$1", $src);
          }
          @mkdir(dirname($argv[2] . "/" . $rel), 0777, true);
          file_put_contents($argv[2] . "/" . $rel, $src);
      }
    ' "$ROOT" "$STAGE"
    [ -f "$STAGE/$MAIN" ] || cp "$MAIN" "$STAGE/" 2>/dev/null || true
    wp_cli "$STAGE" i18n make-pot . "languages/$DOMAIN.pot" \
      --slug="$DOMAIN" --domain="$DOMAIN" --package-name="$NAME" \
      --headers="{\"Report-Msgid-Bugs-To\":\"https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/issues\",\"Project-Id-Version\":\"$NAME $VERSION\"}" \
      --file-comment="Copyright (C) GoBuildWP. This file is distributed under the GPL-2.0-or-later." \
      --skip-audit
    mkdir -p "$LANG_DIR"
    # POT-Creation-Date changes on every run; keep the committed one when nothing else did.
    if [ -f "$LANG_DIR/$DOMAIN.pot" ] && diff -q <(grep -v '^"POT-Creation-Date' "$LANG_DIR/$DOMAIN.pot") <(grep -v '^"POT-Creation-Date' "$STAGE/languages/$DOMAIN.pot") >/dev/null; then
      echo "languages/$DOMAIN.pot unchanged"
    else
      cp "$STAGE/languages/$DOMAIN.pot" "$LANG_DIR/$DOMAIN.pot"
      echo "languages/$DOMAIN.pot: $(grep -c '^msgid ' "$LANG_DIR/$DOMAIN.pot") entries"
    fi
    ;;
  compile)
    php "$ROOT/scripts/check-pot.php" --po-only
    rm -f "$LANG_DIR"/*.mo "$LANG_DIR"/*.json "$LANG_DIR"/*.l10n.php
    wp_cli "$ROOT" i18n make-mo languages
    wp_cli "$ROOT" i18n make-php languages
    # This make-json leaves the .po as it is (no purge), so the .mo/.php keep the JS strings too.
    wp_cli "$ROOT" i18n make-json languages --pretty-print
    ls "$LANG_DIR"
    ;;
  check)
    php "$ROOT/scripts/check-pot.php"
    ;;
  *)
    echo "usage: $0 pot|compile|check" >&2
    exit 2
    ;;
esac
