#!/usr/bin/env python3
"""
ساخت فایل ZIP نصبی سامانه برای آپلود روی cPanel.
خروجی: instation/gym-club-manager.zip
"""
import os
import sys
import zipfile
from datetime import datetime, timezone

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT_DIR = os.path.join(ROOT, 'instation')
OUT_FILE = os.path.join(OUT_DIR, 'gym-club-manager.zip')
PREFIX = 'gym-club-manager/'

EXCLUDE_DIRS = {'.git', '.github', 'instation', 'tests', 'scripts', 'node_modules', '.idea', '.vscode'}
EXCLUDE_FILES = {'config.php', '.installed', 'gym-club-manager.zip'}
EXCLUDE_SUFFIXES = ('.sqlite', '.sqlite-journal', '.sqlite-wal', '.sqlite-shm', '.sql', '.log', '.zip')
KEEP_IN_STORAGE = {'.htaccess'}


def should_skip(rel_path: str, is_dir: bool) -> bool:
    parts = rel_path.split(os.sep)
    if any(p in EXCLUDE_DIRS for p in parts):
        return True
    name = parts[-1]
    if name in EXCLUDE_FILES:
        return True
    if 'storage' in parts and name not in KEEP_IN_STORAGE and not is_dir:
        return True
    if not is_dir and name.endswith(EXCLUDE_SUFFIXES):
        return True
    return False


def main() -> int:
    os.makedirs(OUT_DIR, exist_ok=True)
    count = 0
    if os.path.exists(OUT_FILE):
        os.remove(OUT_FILE)
    with zipfile.ZipFile(OUT_FILE, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for dirpath, dirnames, filenames in os.walk(ROOT):
            rel_dir = os.path.relpath(dirpath, ROOT)
            rel_dir = '' if rel_dir == '.' else rel_dir
            dirnames[:] = [d for d in dirnames if not should_skip(os.path.join(rel_dir, d), True)]
            for fn in filenames:
                rel = os.path.join(rel_dir, fn)
                if should_skip(rel, False):
                    continue
                zf.write(os.path.join(ROOT, rel), PREFIX + rel.replace(os.sep, '/'))
                count += 1
    # کنترل نهایی: هیچ فایل حساس داخل ZIP نباشد
    with zipfile.ZipFile(OUT_FILE) as zf:
        bad = [n for n in zf.namelist() if n.endswith(('config.php', '.installed')) or '/.git/' in n]
        if bad:
            print('خطا: فایل حساس داخل ZIP است:', bad)
            return 1
        if not any(n.endswith('install/index.php') for n in zf.namelist()):
            print('خطا: ویزارد نصب داخل ZIP نیست')
            return 1
    size_kb = os.path.getsize(OUT_FILE) // 1024
    stamp = datetime.now(timezone.utc).strftime('%Y-%m-%d %H:%M UTC')
    print(f'ZIP ساخته شد: {OUT_FILE} ({count} فایل، {size_kb} KB) — {stamp}')
    return 0


if __name__ == '__main__':
    sys.exit(main())
