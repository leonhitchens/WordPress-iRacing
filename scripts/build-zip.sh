#!/usr/bin/env bash
# Build an uploadable WordPress plugin zip for the WordPress.org slug.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PLUGIN_DIR="$ROOT/racing-stats-for-iracing"
OUT_DIR="${1:-$ROOT/dist}"
VERSION="$(php -r "echo preg_match('/Version:\\s+([0-9.]+)/', file_get_contents('$PLUGIN_DIR/racing-stats-for-iracing.php'), \$m) ? \$m[1] : '0';")"
ZIP_NAME="racing-stats-for-iracing-${VERSION}.zip"

mkdir -p "$OUT_DIR"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$TMP/racing-stats-for-iracing"
tar -C "$ROOT" \
	--exclude='racing-stats-for-iracing/.git' \
	--exclude='*.zip' \
	-cf - racing-stats-for-iracing | tar -C "$TMP" -xf -

(
	cd "$TMP"
	zip -r "$OUT_DIR/$ZIP_NAME" racing-stats-for-iracing >/dev/null
)

cp "$OUT_DIR/$ZIP_NAME" "$OUT_DIR/racing-stats-for-iracing.zip"

echo "Built $OUT_DIR/$ZIP_NAME"
unzip -l "$OUT_DIR/$ZIP_NAME" | head -30
