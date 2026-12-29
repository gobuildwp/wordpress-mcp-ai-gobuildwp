#!/usr/bin/env bash
#
# Build the distributable GoBuildWP ZIP.
#
# One archive, one name: `gobuildwp.zip`, attached to every GitHub release.
#
# The file name deliberately carries no version. GitHub only resolves
# /releases/latest/download/<asset> for an asset whose name never changes, and
# that URL — behind gobuildwp.com/download/latest — is what the website, the
# purchase emails and GoBuildWP Pro's dependency notice all point at. A pinned
# download is still available per release, because every release keeps its own
# copy at /releases/download/<tag>/gobuildwp.zip, which is what the update
# endpoint hands to WordPress.
#
# There is no WordPress.org variant. GoBuildWP is not listed in the directory and
# is not going to be, so the second archive this script used to build — updater
# stripped, telemetry deleted, `Update URI` removed — existed only to satisfy
# rules that do not apply. It was also a hazard on a public release page: two
# near-identical file names, one of which silently never receives an update
# again. See docs/, and the free-vs-directory note in readme.txt.
#
# The archive uses `wppilot/` as the root folder. WordPress names the installed
# directory after the archive root, and while Pro now finds the free plugin by
# its `wppilot.php` file name rather than its directory, a predictable directory
# is what every support answer and path in the docs assumes. GitHub's
# auto-generated "Source code (zip)" uses `wppilot-<tag>/` and is therefore NOT
# installable.
#
# Usage: ./scripts/package.sh
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT="$(pwd)"
VERSION="$(grep -m1 '^ \* Version:' wppilot.php | sed 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')"

if [ -z "$VERSION" ]; then
  echo "Could not read Version from wppilot.php header" >&2
  exit 1
fi

# The running plugin reports this constant to Cloud: a forgotten one offers the same update for ever.
if ! grep -qF "'WPPILOT_VERSION', value: '$VERSION'" includes/compatibility.php; then
  echo "WPPILOT_VERSION in includes/compatibility.php is not $VERSION" >&2
  exit 1
fi

echo "Packaging GoBuildWP $VERSION"

# The MCP Registry entry carries the version too; a release must not leave it describing the last one.
php "$ROOT/scripts/generate-registry-server-json.php" --check

# Translations. The .pot must cover every person-facing string in the code, and
# every shipped .po must be compiled: WordPress reads the .l10n.php/.mo files,
# and admin scripts read the per-script .json, never the .po itself.
php "$ROOT/scripts/check-pot.php" >/dev/null || { php "$ROOT/scripts/check-pot.php"; echo "Refusing to package with stale or broken translation files." >&2; exit 1; }
check_languages() {
  local dir="$1/languages" domain="$2" po base
  [ -f "$dir/$domain.pot" ] || { echo "Missing languages/$domain.pot in the package" >&2; exit 1; }
  for po in "$dir"/*.po; do
    [ -e "$po" ] || continue
    base="${po%.po}"
    for ext in mo l10n.php; do
      [ -f "$base.$ext" ] || { echo "languages/$(basename "$base").$ext is missing; run ./scripts/i18n.sh compile" >&2; exit 1; }
    done
  done
  # Compiled files that lag the .po ship old text; check-pot compares their contents.
  php "$ROOT/scripts/check-pot.php" --po-only --compiled >/dev/null || { php "$ROOT/scripts/check-pot.php" --po-only --compiled; exit 1; }
  echo "  languages: $(ls "$dir"/*.po 2>/dev/null | wc -l) locale(s), $(ls "$dir"/*.json 2>/dev/null | wc -l) script translation file(s)"
}

# zip(1) is absent on a stock Windows Git Bash. bsdtar (shipped as tar.exe in
# System32 on Windows 10+, and as `tar` on macOS) writes a spec-compliant zip;
# GNU tar cannot write zip at all, and PowerShell's Compress-Archive emits
# BACKSLASH path separators, which produces an archive that will not extract
# correctly on the Linux host the plugin is installed on. Neither is acceptable.
make_zip() {
  local out="$1" src_dir="$2" folder="$3"
  rm -f "$out"

  if command -v zip >/dev/null 2>&1; then
    ( cd "$src_dir" && zip -qr "$out" "$folder" )
    return
  fi

  local bsdtar=""
  for candidate in /c/Windows/System32/tar.exe /usr/bin/bsdtar bsdtar; do
    if "$candidate" --version 2>/dev/null | grep -qi bsdtar; then bsdtar="$candidate"; break; fi
  done
  if [ -n "$bsdtar" ]; then
    ( cd "$src_dir" && "$bsdtar" -a -cf "$out" "$folder" )
    return
  fi

  echo "Need zip(1) or bsdtar to build a spec-compliant archive." >&2
  echo "Do release builds on Linux/macOS or in CI." >&2
  exit 1
}

# Parse every PHP file in the staged tree before it is sealed. Once the archive
# is a zip it is opaque to `php -l` and to CI, so a file that does not parse
# ships a plugin that fatals on activation with no later gate to catch it.
verify_tree() {
  local dir="$1" label="$2" failed=0
  # Eight at a time: one PHP start per file takes minutes on Windows. xargs answers 123 when any file fails.
  find "$dir" -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n 1 -P 8 php -l >"$ROOT/build/lint.txt" 2>&1 || failed=1
  if [ "$failed" -ne 0 ]; then
    echo "Syntax error in $label:" >&2
    grep -v '^No syntax errors\|^$' "$ROOT/build/lint.txt" >&2 || true
  fi
  rm -f "$ROOT/build/lint.txt"
  if [ "$failed" -ne 0 ]; then
    echo "Refusing to package $label with syntax errors." >&2
    exit 1
  fi
  echo "  $label: PHP syntax OK"

  # Parsing every file separately cannot see two of them declaring the same
  # function, which is equally fatal on activation and equally invisible once
  # the archive is sealed.
  php "$ROOT/scripts/check-duplicate-declarations.php" >/dev/null || {
    php "$ROOT/scripts/check-duplicate-declarations.php" >&2
    echo "Refusing to package $label with duplicate declarations." >&2
    exit 1
  }
  echo "  $label: no duplicate declarations"
}

BUILD="$ROOT/build"
rm -rf "$BUILD"
mkdir -p "$BUILD/wppilot"

# Everything the plugin needs at runtime. vendor/ is included deliberately;
# development tooling and sources for built assets are not.
#
# Copy-then-prune rather than rsync, so this runs on a plain Git Bash / macOS /
# Linux shell without extra tooling.
for entry in * .[!.]*; do
  case "$entry" in
    build|dist|node_modules|scripts|src|tests|.git|.github|.gitignore) continue ;;
    package.json|package-lock.json|bun.lockb|tsconfig.json) continue ;;
    composer.json|composer.lock|.phpunit.result.cache|.DS_Store) continue ;;
    # The MCP Registry entry is published from the repository, not read by the plugin.
    server.json) continue ;;
    phpunit.xml|phpunit.xml.dist|.phpunit.cache|phpcs.xml|phpcs.xml.dist|mago.toml) continue ;;
    .gitattributes|.editorconfig) continue ;;
    *.zip) continue ;;
    '*'|'.[!.]*') continue ;;
  esac
  cp -R "$entry" "$BUILD/wppilot/"
done

# A kit folder (includes/kits/<slug>/) is built to be copied whole into other plugins, so a
# kit may keep its own tests/ beside its code. Those are development files like tests/ at the
# root, and a test double shipped in a release is code running on a customer's site that
# nobody meant to put there.
if [ -d "$BUILD/wppilot/includes/kits" ]; then
  find "$BUILD/wppilot/includes/kits" -mindepth 2 -maxdepth 2 -type d -name tests -prune -exec rm -rf {} +
fi

verify_tree "$BUILD/wppilot" "release build"
check_languages "$BUILD/wppilot" wppilot
make_zip "$ROOT/build/gobuildwp.zip" "$BUILD" wppilot
echo "  build/gobuildwp.zip"

rm -rf "$BUILD/wppilot"
echo "Done. Attach this file to the GitHub release for $VERSION."
