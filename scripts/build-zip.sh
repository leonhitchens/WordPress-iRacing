#!/usr/bin/env bash
# Build an uploadable WordPress plugin zip.
# Top-level folder is iracing-racing-stats so it upgrades in place.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PLUGIN_DIR="$ROOT/iracing-racing-stats"
OUT_DIR="${1:-$ROOT/dist}"
VERSION="$(php -r "echo preg_match('/Version:\\s+([0-9.]+)/', file_get_contents('$PLUGIN_DIR/iracing-racing-stats.php'), \$m) ? \$m[1] : '0';")"
ZIP_NAME="iracing-racing-stats-${VERSION}.zip"

mkdir -p "$OUT_DIR"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$TMP/iracing-racing-stats"
# Copy plugin files, skip local junk.
tar -C "$ROOT" \
	--exclude='iracing-racing-stats/.git' \
	--exclude='*.zip' \
	-cf - iracing-racing-stats | tar -C "$TMP" -xf -

(
	cd "$TMP"
	zip -r "$OUT_DIR/$ZIP_NAME" iracing-racing-stats >/dev/null
)

# Also write a stable filename for uploads.
cp "$OUT_DIR/$ZIP_NAME" "$OUT_DIR/iracing-racing-stats.zip"

echo "Built $OUT_DIR/$ZIP_NAME"
unzip -l "$OUT_DIR/$ZIP_NAME" | head -20
