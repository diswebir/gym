#!/usr/bin/env bash
# =====================================================================
# ساخت بسته نصبی سامانه مدیریت باشگاه
# ---------------------------------------------------------------------
# خروجی:  dist/gym-management-<version>.zip
# ساختار زیپ به‌گونه‌ای است که محتویات آن مستقیماً در public_html هاست
# سی‌پنل قرار می‌گیرد (index.php و .htaccess و app/ و public/ و storage/)
#
# اجرا:  bash scripts/package.sh
# =====================================================================
set -euo pipefail

# --- ریشه پروژه (بر اساس محل اسکریپت) ---
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${ROOT_DIR}"

# --- خواندن نسخه از app/version.php ---
VERSION="$(grep -oE "define\('APP_VERSION',[[:space:]]*'[^']+'" app/version.php | head -1 | sed -E "s/.*'([^']+)'$/\1/")"
if [ -z "${VERSION}" ]; then
  VERSION="1.0.0"
fi

DIST_DIR="${ROOT_DIR}/dist"
OUT_ZIP="${DIST_DIR}/gym-management-${VERSION}.zip"
STAGE_DIR="${DIST_DIR}/stage"

# --- آماده‌سازی ---
rm -rf "${DIST_DIR}"
mkdir -p "${STAGE_DIR}"

# --- کپی فایل‌های برنامه (فقط آنچه برای اجرا لازم است) ---
copy() {
  local src="$1"
  if [ -e "${ROOT_DIR}/${src}" ]; then
    mkdir -p "${STAGE_DIR}/$(dirname "${src}")"
    cp -R "${ROOT_DIR}/${src}" "${STAGE_DIR}/${src}"
  else
    echo "هشدار: ${src} یافت نشد و کپی نشد" >&2
  fi
}

# ریشه و پیکربندی وب‌سرور
copy "index.php"
copy ".htaccess"
copy "README.md"

# هسته برنامه
copy "app/auth.php"
copy "app/bootstrap.php"
copy "app/config.example.php"
copy "app/db.php"
copy "app/helpers.php"
copy "app/installer.php"
copy "app/schema_mysql.sql"
copy "app/schema_sqlite.sql"
copy "app/version.php"
copy "app/controllers"
copy "app/views"

# نقطه ورود عمومی و فایل‌های استاتیک
copy "public/index.php"
copy "public/.htaccess"
copy "public/assets"

# پوشه storage خالی (فقط .gitkeep)
mkdir -p "${STAGE_DIR}/storage"
if [ -f "${ROOT_DIR}/storage/.gitkeep" ]; then
  cp "${ROOT_DIR}/storage/.gitkeep" "${STAGE_DIR}/storage/.gitkeep"
fi

# --- حذف هرگونه فایل حساس/محلی که ممکن است در محیط توسعه باشد ---
rm -f  "${STAGE_DIR}/app/config.php"
rm -f  "${STAGE_DIR}"/storage/*.sqlite
rm -f  "${STAGE_DIR}"/storage/*.lock
rm -rf "${STAGE_DIR}/storage/_sessions"
# اطمینان: پوشه تست‌ها و اسکریپت‌ها نباید در بسته باشند
rm -rf "${STAGE_DIR}/tests" "${STAGE_DIR}/scripts" "${STAGE_DIR}/dist"
find "${STAGE_DIR}" -name '.DS_Store' -delete 2>/dev/null || true

# --- فایل راهنمای نصب سریع داخل بسته ---
cat > "${STAGE_DIR}/INSTALL.txt" <<'EOT'
سامانه مدیریت باشگاه ورزشی — راهنمای نصب سریع روی هاست سی‌پنل
==============================================================

۱) در سی‌پنل از بخش File Manager، وارد public_html (یا زیرپوشه دلخواه) شوید.
۲) تمام محتویات این زیپ را در همان مسیر آپلود و Extract کنید.
   ساختار نهایی باید به این شکل باشد:
       public_html/
       ├── index.php
       ├── .htaccess
       ├── app/
       ├── public/
       └── storage/

۳) دسترسی پوشه‌های app و storage را روی 755 (یا 775) قرار دهید.

۴) از بخش MySQL Databases سی‌پنل یک پایگاه داده و یک کاربر بسازید و
   کاربر را با دسترسی ALL PRIVILEGES به پایگاه داده اضافه کنید.

۵) آدرس دامنه یا پوشه را در مرورگر باز کنید؛ ویزارد نصب ۴ مرحله‌ای
   به صورت خودکار شروع می‌شود:
     ۱. بررسی پیش‌نیازها
     ۲. اطلاعات پایگاه داده (سرور: localhost)
     ۳. نام باشگاه + حساب مدیر (+ داده نمونه اختیاری)
     ۴. پایان و ورود

نکات:
- پس از پایان نصب، ویزارد به صورت خودکار غیرفعال می‌شود.
- پیش‌نیازها: PHP 7.4 یا بالاتر + افزونه pdo_mysql (یا pdo_sqlite) و mbstring
- راهنمای کامل در فایل README.md آمده است.

نسخه این بسته:
EOT
echo "${VERSION}" >> "${STAGE_DIR}/INSTALL.txt"

# --- ساخت توزیع‌های سازگار (LF) ---
find "${STAGE_DIR}" -type f \( -name '*.php' -o -name '*.sql' -o -name '*.css' -o -name '*.md' -o -name '*.txt' -o -name '.htaccess' \) -print0 | \
  xargs -0 -I{} sh -c 'sed -i "s/\r$//" "{}"' 2>/dev/null || true

# --- ساخت زیپ نهایی (خروجی قطعی/تکرارپذیر: زمان و ترتیب ثابت) ---
mkdir -p "${DIST_DIR}"
# زمان ثابت برای فایل‌های داخل زیپ تا خروجی در هر اجرا یکسان باشد
STAMP="2025-01-01 00:00:00"
if command -v python3 >/dev/null 2>&1; then
  python3 - "${STAGE_DIR}" "${OUT_ZIP}" "${STAMP}" <<'PYZIP'
import os, sys, zipfile
stage, out, stamp = sys.argv[1], sys.argv[2], sys.argv[3]
files = []
for root, dirs, names in os.walk(stage):
    dirs.sort()
    for f in sorted(names):
        full = os.path.join(root, f)
        rel = os.path.relpath(full, stage).replace(os.sep, '/')
        files.append((rel, full))
files.sort()
dt = tuple(int(x) for x in stamp.replace('-', ' ').replace(':', ' ').split()) + (0, 0, 0)
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for rel, full in files:
        info = zipfile.ZipInfo(rel, date_time=dt)
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = (0o644 & 0xFFFF) << 16
        with open(full, 'rb') as fh:
            z.writestr(info, fh.read())
PYZIP
elif command -v zip >/dev/null 2>&1; then
  (cd "${STAGE_DIR}" && zip -r -q -9 "${OUT_ZIP}" . )
else
  echo "خطا: python3 یا zip برای ساخت بسته لازم است" >&2
  exit 1
fi

# --- بررسی سلامت زیپ ---
if [ ! -s "${OUT_ZIP}" ]; then
  echo "خطا: ساخت زیپ ناموفق بود" >&2
  exit 1
fi

# --- چک‌لیست محتویات زیپ ---
if command -v unzip >/dev/null 2>&1; then
  LIST="$(unzip -Z1 "${OUT_ZIP}")"
  for must in "index.php" ".htaccess" "app/bootstrap.php" "app/installer.php" "app/version.php" "public/index.php" "public/assets/css/app.css" "INSTALL.txt"; do
    if ! echo "${LIST}" | grep -qx "${must}"; then
      echo "خطا: فایل ضروری ${must} در زیپ نیست" >&2
      exit 1
    fi
  done
  if echo "${LIST}" | grep -qE '^(tests/|scripts/|app/config\.php$|storage/.*\.(sqlite|lock)$)'; then
    echo "خطا: فایل غیرمجاز در زیپ قرار گرفته است" >&2
    exit 1
  fi
  # بررسی سالم بودن آرشیو
  unzip -tq "${OUT_ZIP}" >/dev/null
fi

SIZE_HUMAN="$(du -h "${OUT_ZIP}" | cut -f1)"
echo "✅ بسته نصبی ساخته شد: dist/gym-management-${VERSION}.zip (${SIZE_HUMAN})"
exit 0
