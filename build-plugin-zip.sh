#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_DIR="$SCRIPT_DIR"
PLUGIN_SLUG="churchtools-newsfeed-sync"
MAIN_FILE="$PLUGIN_DIR/churchtools-newsfeed-sync.php"
DIST_DIR="$PLUGIN_DIR/dist"

if [[ ! -f "$MAIN_FILE" ]]; then
  echo "Fehler: Hauptdatei nicht gefunden: $MAIN_FILE" >&2
  exit 1
fi

VERSION="$(grep -E '^ \* Version:' "$MAIN_FILE" | head -n1 | sed -E 's/^ \* Version:[[:space:]]*//; s/[[:space:]]+$//')"
if [[ -z "$VERSION" ]]; then
  VERSION="dev"
fi

ZIP_NAME="${PLUGIN_SLUG}-${VERSION}.zip"
ZIP_PATH="$DIST_DIR/$ZIP_NAME"

mkdir -p "$DIST_DIR"

TMP_DIR="$(mktemp -d)"
cleanup() {
  rm -rf "$TMP_DIR"
}
trap cleanup EXIT

PACKAGE_DIR="$TMP_DIR/$PLUGIN_SLUG"
mkdir -p "$PACKAGE_DIR"

rsync -a \
  --exclude='.git/' \
  --exclude='.github/' \
  --exclude='dist/' \
  --exclude='*.zip' \
  --exclude='.DS_Store' \
  --exclude='build-plugin-zip.sh' \
  "$PLUGIN_DIR/" "$PACKAGE_DIR/"

(
  cd "$TMP_DIR"
  zip -rq "$ZIP_PATH" "$PLUGIN_SLUG"
)

echo "Plugin-ZIP erstellt: $ZIP_PATH"
