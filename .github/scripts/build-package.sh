#!/usr/bin/env bash
#
# ساخت بسته نصبی (zip) سامانه مدیریت باشگاه
# خروجی: instation/gym-manager.zip
#
# این اسکریپت هم در گیت‌هاب اکشنز و هم به‌صورت دستی اجرا می‌شود:
#     bash .github/scripts/build-package.sh
#
# فایل‌های حساس و توسعه‌ای (config/config.php، دیتابیس، آپلودها، .git و ...)
# داخل بسته قرار نمی‌گیرند تا کاربر با یک نصب تازه شروع کند.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OUT_DIR="$ROOT/instation"
ZIP_NAME="gym-manager.zip"

mkdir -p "$OUT_DIR"

python3 - "$ROOT" "$OUT_DIR/$ZIP_NAME" <<'PY'
import os
import sys
import zipfile

root, out = sys.argv[1], sys.argv[2]

# پوشه‌هایی که نباید در بسته باشند
SKIP_DIRS = {
    '.git', '.github', 'instation', 'tests', 'node_modules',
    '.idea', '.vscode', '__MACOSX', '.pytest_cache', '.cache',
}

# فایل‌های خاصی که نباید در بسته باشند
SKIP_FILES = {
    '.gitignore',
    '.DS_Store',
    'Thumbs.db',
    'config/config.php',      # اطلاعات دیتابیس مشتری؛ ویزارد نصب می‌سازد
}

# مسیرهایی که به‌جز استثناها نباید در بسته باشند
SKIP_PREFIXES = ('storage/database.sqlite', 'storage/uploads/', 'storage/*.sqlite')
ALLOW_UNDER_UPLOADS = {'storage/uploads/.htaccess', 'storage/uploads/.gitkeep'}
SKIP_SUFFIXES = ('.log', '.swp', '.sqlite', '.sqlite-journal', '.sqlite-wal', '.sqlite-shm', '.bak')

files = []
for dirpath, dirnames, filenames in os.walk(root):
    dirnames[:] = sorted(d for d in dirnames if d not in SKIP_DIRS)
    for name in sorted(filenames):
        full = os.path.join(dirpath, name)
        rel = os.path.relpath(full, root).replace(os.sep, '/')
        if rel in SKIP_FILES:
            continue
        if rel.endswith(SKIP_SUFFIXES):
            continue
        if rel.startswith(SKIP_PREFIXES) and rel not in ALLOW_UNDER_UPLOADS:
            continue
        files.append(rel)

files.sort()

# زمان ثابت برای همه ورودی‌ها تا با تغییر نکردن کد، بسته هم تغییر نکند
FIXED_TIME = (2000, 1, 1, 0, 0, 0)

if os.path.exists(out):
    os.remove(out)

with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
    for rel in files:
        with open(os.path.join(root, rel), 'rb') as fh:
            data = fh.read()
        info = zipfile.ZipInfo(rel, date_time=FIXED_TIME)
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = (0o644 & 0xFFFF) << 16
        zf.writestr(info, data)

size = os.path.getsize(out)
print(f'✅ {len(files)} فایل در بسته قرار گرفت')
print(f'📦 {out} ({size / 1024:.0f} کیلوبایت)')
PY
