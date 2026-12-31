#!/usr/bin/env bash
# Build a cPanel-ready archive without local credentials or runtime databases.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ARCHIVE="$ROOT/instation/gym-cpanel.zip"
BUILD="$(mktemp -d)"
mkdir -p "$(dirname "$ARCHIVE")"
trap 'rm -rf "$BUILD"' EXIT

mkdir -p "$BUILD/public_html"
cp -R "$ROOT/app" "$BUILD/app"
cp -R "$ROOT/config" "$BUILD/config"
cp -R "$ROOT/storage" "$BUILD/storage"
cp -R "$ROOT/database" "$BUILD/database"
cp -R "$ROOT/public/." "$BUILD/public_html/"
cp "$ROOT/README.md" "$BUILD/README.md"

# Never package local installation state or database files.
rm -f "$BUILD/config/config.php"
find "$BUILD/storage" -maxdepth 1 -type f \( -name '*.sqlite' -o -name '*.sqlite-*' -o -name '*.db' -o -name '*.log' \) -delete

rm -f "$ARCHIVE"
(
    cd "$BUILD"
    zip -qr "$ARCHIVE" .
)

echo "Created: $ARCHIVE"
echo "Extract it in the cPanel home directory; public_html is ready for upload."
