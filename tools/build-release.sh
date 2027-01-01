#!/usr/bin/env bash
# Builds the installable release zip: only what goes on the host (app, assets, install wizard,
# schema, README). Excludes .git, .github, tests, tools, docs-for-devs, local config and data.
#
#   tools/build-release.sh                 -> dist/gym-<version>.zip
#   tools/build-release.sh --instation     -> instation/gym.zip + instation/version.txt
#   tools/build-release.sh path/to/out.zip -> that file
#
# The zip is deterministic (sorted entries, fixed timestamps and permissions), so an unchanged
# source tree produces a byte-identical file and CI can skip committing it.
set -euo pipefail
cd "$(dirname "$0")/.."
ROOT=$(pwd)

VERSION=$(grep -oE "APP_VERSION', '[^']+" app/bootstrap.php | sed "s/APP_VERSION', '//")
MODE=dist
OUT="$ROOT/dist/gym-${VERSION}.zip"
if [[ "${1:-}" == "--instation" ]]; then
  MODE=instation; OUT="$ROOT/instation/gym.zip"
elif [[ -n "${1:-}" ]]; then
  OUT="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
fi

STAGE=$(mktemp -d)
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/gym"

# Tracked + untracked-but-not-ignored files (so local config, uploads, logs never ship).
git ls-files --cached --others --exclude-standard -z \
  | grep -zvE '^(\.git/|\.github/|tests/|tools/|instation/|dist/|docs/|screens/|\.gitignore$|\.gitattributes$|\.editorconfig$)' \
  | while IFS= read -r -d '' f; do
      [[ -f "$f" ]] || continue
      mkdir -p "$STAGE/gym/$(dirname "$f")"
      cp "$f" "$STAGE/gym/$f"
    done

# Runtime directories must exist and stay protected even if empty.
for d in config storage storage/uploads storage/logs; do mkdir -p "$STAGE/gym/$d"; done
for f in install/index.php index.php app/bootstrap.php database/schema.sql config/.htaccess storage/.htaccess; do
  [[ -f "$STAGE/gym/$f" ]] || { echo "Missing $f in release payload" >&2; exit 1; }
done

find "$STAGE/gym" -type d -exec chmod 755 {} +
find "$STAGE/gym" -type f -exec chmod 644 {} +
find "$STAGE/gym" -exec touch -h -d '2000-01-01 00:00:00 UTC' {} +

mkdir -p "$(dirname "$OUT")"
rm -f "$OUT"
( cd "$STAGE/gym" && find . -mindepth 1 | sed 's#^\./##' | LC_ALL=C sort | TZ=UTC zip -qX -D "$OUT" -@ )

if [[ "$MODE" == "instation" ]]; then
  SUM=$(sha256sum "$OUT" | cut -d' ' -f1)
  printf 'version=%s\nsha256=%s\nupload: extract gym.zip into public_html (or a subfolder) and open /install/\n' "$VERSION" "$SUM" > "$ROOT/instation/version.txt"
fi
echo "Built $OUT ($(du -h "$OUT" | cut -f1), $(unzip -Z1 "$OUT" | wc -l) entries)"
