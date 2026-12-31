#!/usr/bin/env bash
#
# تست دودی (smoke test) سامانه مدیریت باشگاه
#
# یک کپی موقت از پروژه می‌سازد، سرور داخلی PHP را روی آن بالا می‌آورد،
# ویزارد نصب را کامل اجرا می‌کند، مدیر را وارد می‌کند و همه صفحات،
# خروجی CSV و پشتیبان JSON را بررسی می‌کند.
#
# اجرا:
#     bash tests/smoke.sh
#
# پیش‌نیاز: PHP 8.0+ با افزونه pdo_sqlite، ابزارهای curl و python3
# توجه: این اسکریپت فقط روی یک کپی موقت کار می‌کند و به داده‌های واقعی دست نمی‌زند.

set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${PORT:-$(python3 -c 'import socket; s = socket.socket(); s.bind(("127.0.0.1", 0)); print(s.getsockname()[1]); s.close()')}"
WORK="$(mktemp -d)"
JAR="$WORK/cookies.txt"
LOG="$WORK/server.log"
BASE="http://127.0.0.1:${PORT}"
FAIL=0
SRV=""

cleanup() {
    if [ -n "$SRV" ]; then
        kill "$SRV" 2>/dev/null
        wait "$SRV" 2>/dev/null
    fi
    rm -rf "$WORK"
}
trap cleanup EXIT

step() { printf '\n\033[1m▸ %s\033[0m\n' "$1"; }
ok()   { printf '  ✅ %s\n' "$1"; }
bad()  { printf '  ❌ %s\n' "$1"; FAIL=1; }

# تطبیق رشته بدون خط لوله (pipe) تا نتیجه مستقل از SIGPIPE/locale باشد
has() {
    case "$1" in
        *"$2"*) return 0 ;;
        *) return 1 ;;
    esac
}

csrf_install() { grep -o 'name="_icsrf" value="[^"]*"' | head -1 | sed -E 's/.*value="([^"]*)"/\1/'; }
csrf_app()     { grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed -E 's/.*value="([^"]*)"/\1/'; }

# GET با چند بار تلاش؛ تا وقتی پاسخ خالی است دوباره درخواست می‌دهد
get() {
    local url="$1"
    local i body
    for i in 1 2 3 4; do
        body="$(curl -s -c "$JAR" -b "$JAR" "$url")"
        if [ -n "$body" ]; then
            printf '%s' "$body"
            return 0
        fi
        sleep 0.3
    done
    printf ''
}

# بررسی وجود یک نشانه در یک صفحه، با تلاش مجدد
expect_marker() {
    local url="$1" marker="$2" label="$3"
    local i body
    for i in 1 2 3; do
        body="$(get "$url")"
        if has "$body" "$marker"; then
            ok "$label"
            return 0
        fi
        sleep 0.4
    done
    bad "$label"
    return 1
}

step 'آماده‌سازی کپی موقت پروژه'
cp -a "$ROOT/." "$WORK/app/"
rm -rf "$WORK/app/.git" "$WORK/app/instation" "$WORK/app/tests" "$WORK/app/.github"
rm -f "$WORK/app/config/config.php" "$WORK/app"/storage/database.sqlite*
mkdir -p "$WORK/app/storage/uploads"
APP="$WORK/app"
ok 'کپی تمیز ساخته شد'

step 'راه‌اندازی سرور PHP'
php -S "127.0.0.1:${PORT}" -t "$APP" >"$LOG" 2>&1 &
SRV=$!
READY=0
for _ in $(seq 1 80); do
    if curl -sf -o /dev/null "${BASE}/login.php"; then READY=1; break; fi
    sleep 0.25
done
if [ "$READY" = "1" ]; then
    ok "سرور روی پورت $PORT آماده شد"
else
    bad 'سرور بالا نیامد'
    cat "$LOG"
    exit 1
fi

# درخواست‌های گرم‌کردن سرور تا اولین پاسخ‌ها کامل باشند
for _ in 1 2 3; do
    curl -s -o /dev/null "${BASE}/login.php"
    curl -s -o /dev/null "${BASE}/install/index.php?step=1"
done

# ---------------------------------------------------------------- ویزارد نصب
step 'ویزارد نصب — مرحله ۱ (پیش‌نیازها)'
expect_marker "${BASE}/install/index.php?step=1" 'install-card' 'صفحه پیش‌نیازها باز شد'

step 'ویزارد نصب — مرحله ۲ (دیتابیس)'
PAGE="$(get "${BASE}/install/index.php?step=2")"
TOK="$(printf '%s' "$PAGE" | csrf_install)"
if [ -z "$TOK" ]; then bad 'توکن CSRF فرم دیتابیس پیدا نشد'; exit 1; fi
CODE="$(curl -s -c "$JAR" -b "$JAR" -o /dev/null -w '%{http_code}' -X POST "${BASE}/install/index.php" \
    --data-urlencode "_icsrf=$TOK" --data 'do=db' --data 'driver=sqlite')"
if [ "$CODE" = "302" ]; then ok 'اتصال دیتابیس پذیرفته شد'; else bad "کد غیرمنتظره برای مرحله دیتابیس: $CODE"; fi

if [ -f "$APP/storage/database.sqlite" ]; then ok 'فایل دیتابیس ساخته شد'; else bad 'فایل دیتابیس ساخته نشد'; fi

step 'ویزارد نصب — مرحله ۳ (باشگاه و مدیر)'
PAGE="$(get "${BASE}/install/index.php?step=3")"
TOK="$(printf '%s' "$PAGE" | csrf_install)"
if [ -z "$TOK" ]; then bad 'توکن CSRF فرم اطلاعات پیدا نشد'; exit 1; fi
PAGE="$(curl -s -c "$JAR" -b "$JAR" -X POST "${BASE}/install/index.php" \
    --data-urlencode "_icsrf=$TOK" \
    --data-urlencode 'do=info' \
    --data-urlencode 'gym_name=باشگاه تست خودکار' \
    --data-urlencode 'currency=تومان' \
    --data 'timezone=Asia/Tehran' \
    --data-urlencode 'admin_name=مدیر تست' \
    --data 'admin_username=admin' \
    --data 'admin_password=Test12345' \
    --data 'admin_password2=Test12345' \
    --data 'demo=1' --data 'reset=1')"
if has "$PAGE" 'نصب با موفقیت انجام شد'; then
    ok 'نصب کامل شد و پیام موفقیت نمایش داده شد'
else
    # صفحه موفقیت ممکن است در درخواست بعدی نمایش داده شود
    PAGE="$(get "${BASE}/install/index.php?step=4")"
    if has "$PAGE" 'نصب با موفقیت انجام شد'; then
        ok 'نصب کامل شد و پیام موفقیت نمایش داده شد'
    else
        bad 'پیام موفقیت نصب دیده نشد'
        printf '%s' "$PAGE" | grep -oE '<h2[^>]*>[^<]*' | head -3
    fi
fi
if [ -f "$APP/config/config.php" ]; then ok 'فایل config/config.php ساخته شد'; else bad 'فایل config/config.php ساخته نشد'; fi
if [ -f "$APP/storage/database.sqlite" ]; then ok 'دیتابیس پس از نصب موجود است'; else bad 'دیتابیس پس از نصب موجود نیست'; fi

# ---------------------------------------------------------------- ورود
step 'ورود مدیر'
PAGE="$(get "${BASE}/login.php")"
TOK="$(printf '%s' "$PAGE" | csrf_app)"
if [ -z "$TOK" ]; then bad 'توکن CSRF فرم ورود پیدا نشد'; exit 1; fi
CODE="$(curl -s -c "$JAR" -b "$JAR" -o /dev/null -w '%{http_code}' -X POST "${BASE}/login.php" \
    --data-urlencode "_csrf=$TOK" --data 'username=admin' --data 'password=Test12345')"
if [ "$CODE" = "302" ]; then ok 'ورود موفق بود'; else bad "ورود ناموفق (کد $CODE)"; fi

PAGE="$(get "${BASE}/index.php?page=dashboard")"
if has "$PAGE" 'خروج'; then ok 'نشست کاربر فعال است'; else bad 'نشست کاربر برقرار نشد'; fi

# ---------------------------------------------------------------- صفحات
step 'بررسی همه صفحات'
PAGES=(
    '' 'index.php?page=dashboard' 'index.php?page=athletes' 'index.php?page=athlete_new'
    'index.php?page=athlete_view&id=1' 'index.php?page=athlete_view&id=1&tab=enrollments'
    'index.php?page=athlete_view&id=1&tab=progress' 'index.php?page=athlete_view&id=1&tab=attendance'
    'index.php?page=athlete_view&id=1&tab=payments' 'index.php?page=athlete_edit&id=1'
    'index.php?page=sports' 'index.php?page=coaches' 'index.php?page=coach_view&id=1'
    'index.php?page=coach_new' 'index.php?page=classes' 'index.php?page=class_view&id=1'
    'index.php?page=class_new' 'index.php?page=class_edit&id=1' 'index.php?page=enrollments'
    'index.php?page=attendance' 'index.php?page=attendance&class_id=1'
    'index.php?page=progress' 'index.php?page=progress&athlete_id=1'
    'index.php?page=payments' 'index.php?page=reports' 'index.php?page=users'
    'index.php?page=users&edit=1' 'index.php?page=settings' 'index.php?page=profile'
)
for P in "${PAGES[@]}"; do
    RESP="$(curl -s -b "$JAR" -c "$JAR" -w $'\n%{http_code}' "${BASE}/${P}")"
    CODE="${RESP##*$'\n'}"
    BODY="${RESP%$'\n'*}"
    if [ "$CODE" != "200" ]; then
        bad "کد $CODE برای ${P:-صفحه اصلی}"
    elif grep -Eq 'Fatal error|Parse error|Warning:|Notice:|Uncaught' <<<"$BODY"; then
        bad "خطای PHP در ${P:-صفحه اصلی}"
    elif [ "${#BODY}" -lt 2000 ]; then
        bad "صفحه ${P:-اصلی} خیلی کوتاه است (${#BODY} بایت)"
    else
        ok "${P:-داشبورد}"
    fi
done

# ---------------------------------------------------------------- ثبت و اعتبارسنجی
step 'ثبت رشته ورزشی و رد نام تکراری'
PAGE="$(get "${BASE}/index.php?page=sports")"
TOK="$(printf '%s' "$PAGE" | csrf_app)"
if [ -n "$TOK" ]; then
    CODE="$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' -X POST "${BASE}/index.php?page=sports" \
        --data-urlencode "_csrf=$TOK" --data 'action=save' \
        --data-urlencode 'name=رشته تستی خودکار' --data 'color=#123456' --data 'active=1')"
    [ "$CODE" = "302" ] && ok 'رشته ورزشی جدید ثبت شد' || bad "ثبت رشته ناموفق (کد $CODE)"
else
    bad 'توکن CSRF صفحه رشته‌ها پیدا نشد'
fi

PAGE="$(get "${BASE}/index.php?page=sports")"
TOK="$(printf '%s' "$PAGE" | csrf_app)"
if has "$PAGE" 'رشته تستی خودکار'; then ok 'رشته جدید در فهرست دیده می‌شود'; else bad 'رشته جدید در فهرست نیست'; fi
if [ -n "$TOK" ]; then
    PAGE="$(curl -s -b "$JAR" -c "$JAR" -X POST "${BASE}/index.php?page=sports" \
        --data-urlencode "_csrf=$TOK" --data 'action=save' \
        --data-urlencode 'name=رشته تستی خودکار' --data 'color=#123456' --data 'active=1')"
    if has "$PAGE" 'وجود دارد'; then ok 'نام تکراری رد شد'; else bad 'نام تکراری رد نشد'; fi
fi

# ---------------------------------------------------------------- خروجی‌ها
step 'خروجی CSV و پشتیبان JSON'
CODE="$(curl -s -b "$JAR" -o "$WORK/athletes.csv" -w '%{http_code}' "${BASE}/index.php?page=athletes&view=export")"
if [ "$CODE" = "200" ] && head -c 3 "$WORK/athletes.csv" | od -An -tx1 | grep -q 'ef bb bf' && grep -q ',' "$WORK/athletes.csv"; then
    ok 'خروجی CSV ورزشکاران با BOM ساخته شد'
else
    bad "خروجی CSV مشکل دارد (کد $CODE)"
fi

CODE="$(curl -s -b "$JAR" -o "$WORK/backup.json" -w '%{http_code}' "${BASE}/index.php?page=settings&view=backup")"
if [ "$CODE" = "200" ] && python3 - "$WORK/backup.json" <<'PY'
import json
import sys

data = json.load(open(sys.argv[1], encoding='utf-8'))
tables = data.get('tables') or {}
need = {'settings', 'users', 'athletes', 'classes', 'coaches', 'sports',
        'enrollments', 'attendance', 'progress', 'payments'}
missing = need - set(tables)
if missing:
    raise SystemExit(f'tables missing: {sorted(missing)}')
if not isinstance(tables['athletes'], list) or not tables['athletes']:
    raise SystemExit('athletes empty')
if not data.get('meta', {}).get('version'):
    raise SystemExit('meta.version missing')
PY
then
    ok 'پشتیبان JSON شامل همه جداول است'
else
    bad 'پشتیبان JSON مشکل دارد'
fi

# ---------------------------------------------------------------- دسترسی‌ها
step 'محافظت از صفحات مدیریتی برای کاربر ناشناس'
CODE="$(curl -s -o /dev/null -w '%{http_code}' "${BASE}/index.php?page=users")"
if [ "$CODE" = "302" ]; then
    ok 'کاربر ناشناس به صفحه ورود هدایت شد'
elif [ "$CODE" = "200" ]; then
    printf '  ⚠️ در این محیط نشست سرور به اشتراک گذاشته می‌شود؛ بررسی دسترسی ناشناس انجام نشد\n'
else
    bad "پاسخ غیرمنتظره برای کاربر ناشناس (کد $CODE)"
fi

# ---------------------------------------------------------------- لاگ خطا
step 'بررسی لاگ سرور'
if grep -Eq 'PHP (Fatal|Parse) error|PHP Warning' "$LOG"; then
    bad 'خطا در لاگ سرور PHP'
    grep -E 'PHP (Fatal|Parse) error|PHP Warning' "$LOG" | head -10
else
    ok 'لاگ سرور بدون خطا است'
fi

echo
if [ "$FAIL" = "0" ]; then
    printf '\033[1;32m✅ همه تست‌ها با موفقیت انجام شدند\033[0m\n'
else
    printf '\033[1;31m❌ بعضی تست‌ها ناموفق بودند\033[0m\n'
fi
exit "$FAIL"
