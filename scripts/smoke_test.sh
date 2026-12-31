#!/usr/bin/env bash
# =====================================================================
# تست دود (Smoke Test) سامانه با سرور داخلی PHP
# ---------------------------------------------------------------------
# یک کپی موقت از پروژه می‌سازد، سرور PHP را روی آن اجرا می‌کند و کل
# مسیر کاربردی را با cURL طی می‌کند: نصب با ویزارد → ورود → همه صفحات
# اصلی → ثبت داده → خروجی CSV.
#
# اجرا:  bash scripts/smoke_test.sh
# پیش‌نیاز: php >= 7.4 با pdo_sqlite و curl
#
# حالت خارجی (برای تست روی سروری که از قبل اجرا شده):
#   SMOKE_EXTERNAL_BASE="http://127.0.0.1:8095/index.php" bash scripts/smoke_test.sh
# =====================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/gym_smoke_XXXXXX")"
PORT="${SMOKE_PORT:-8099}"
BASE="http://127.0.0.1:${PORT}/index.php"
JAR="${WORK_DIR}/cookies.txt"
SERVER_LOG="${WORK_DIR}/server.log"
SERVER_PID=""

cleanup() {
  if [ -n "${SERVER_PID}" ] && kill -0 "${SERVER_PID}" 2>/dev/null; then
    kill "${SERVER_PID}" 2>/dev/null || true
    wait "${SERVER_PID}" 2>/dev/null || true
  fi
  rm -rf "${WORK_DIR}"
}
trap cleanup EXIT

FAILS=0
PASSES=0

pass() { PASSES=$((PASSES + 1)); echo "  ✔ $1"; }
fail() { FAILS=$((FAILS + 1)); echo "  ✖ $1"; }

check_code() { # expected actual label
  if [ "$1" = "$2" ]; then pass "$3 (HTTP $2)"; else fail "$3 (انتظار $1، دریافت $2)"; fi
}

check_contains() { # file needle label
  if grep -qF -- "$2" "$1"; then pass "$3"; else fail "$3 (عبارت «$2» یافت نشد)"; fi
}

check_not_contains() { # file needle label
  if grep -qF -- "$2" "$1"; then fail "$3 (عبارت غیرمنتظره «$2» یافت شد)"; else pass "$3"; fi
}

# استخراج مقدار توکن CSRF از HTML (بدون خطر شکستن لوله به‌خاطر pipefail)
extract_token() { # file
  local html
  html="$(cat "$1" 2>/dev/null || true)"
  local line
  line="$(printf '%s' "${html}" | grep -o 'name="_token" value="[^"]*"' | head -1 || true)"
  printf '%s' "${line}" | sed 's/.*value="//;s/"//' || true
}

token_of() { # route [cookie-jar]
  local tmpfile="${WORK_DIR}/token_page.html"
  local jar="${2:-${JAR}}"
  curl -s -b "${jar}" -c "${jar}" -o "${tmpfile}" "${BASE}?r=$1" || true
  extract_token "${tmpfile}"
}

EXTERNAL_BASE="${SMOKE_EXTERNAL_BASE:-}"

if [ -n "${EXTERNAL_BASE}" ]; then
  echo "▶ حالت تست خارجی روی سرور از قبل اجراشده: ${EXTERNAL_BASE}"
  BASE="${EXTERNAL_BASE}"
else
  echo "▶ آماده‌سازی کپی موقت پروژه..."
  mkdir -p "${WORK_DIR}/app"
  cp "${ROOT_DIR}/index.php" "${WORK_DIR}/index.php"
  cp "${ROOT_DIR}/.htaccess" "${WORK_DIR}/.htaccess"
  cp -R "${ROOT_DIR}/app/." "${WORK_DIR}/app/"
  cp -R "${ROOT_DIR}/public" "${WORK_DIR}/public"
  mkdir -p "${WORK_DIR}/storage"
  # حذف فایل‌های محلی که نباید در تست باشند
  rm -f "${WORK_DIR}/app/config.php" "${WORK_DIR}"/storage/*.sqlite "${WORK_DIR}"/storage/*.lock
  rm -rf "${WORK_DIR}/storage/_sessions"

  echo "▶ اجرای سرور داخلی PHP روی پورت ${PORT}..."
  ( cd "${WORK_DIR}/public" && php -S "127.0.0.1:${PORT}" > "${SERVER_LOG}" 2>&1 ) &
  SERVER_PID=$!

  # انتظار برای بالا آمدن سرور
  for i in $(seq 1 40); do
    if curl -s -o /dev/null "http://127.0.0.1:${PORT}/index.php?r=install"; then
      break
    fi
    sleep 0.25
  done
fi

# ---------------------------------------------------------------------
echo "▶ مرحله ۱: باز شدن ویزارد نصب"
if [ -n "${EXTERNAL_BASE}" ]; then
  # در حالت خارجی، تست فقط روی سامانه نصب‌نشده معنی دارد
  GUARD_HEADERS="${WORK_DIR}/guard_headers.txt"
  curl -s -o /dev/null -D "${GUARD_HEADERS}" "${BASE}?r=install" || true
  if grep -qi '^location:.*r=dashboard' "${GUARD_HEADERS}" 2>/dev/null; then
    echo "این سامانه از قبل نصب شده است؛ تست دود به یک نصب تازه نیاز دارد." >&2
    echo "برای اجرای مجدد، storage/installed.lock و app/config.php و پایگاه داده را پاک کنید." >&2
    exit 2
  fi
fi

CODE=$(curl -s -b "${JAR}" -c "${JAR}" -o "${WORK_DIR}/p1.html" -w '%{http_code}' "${BASE}")
if [ "${CODE}" = "302" ] && grep -qi 'r=install' "${WORK_DIR}/p1.html" 2>/dev/null; then
  pass "صفحه اصلی به ویزارد نصب هدایت می‌شود"
elif [ "${CODE}" = "200" ]; then
  pass "صفحه اصلی باز شد"
else
  fail "صفحه اصلی (HTTP ${CODE})"
fi
curl -s -b "${JAR}" -c "${JAR}" -o "${WORK_DIR}/install.html" -w '%{http_code}' "${BASE}?r=install" > "${WORK_DIR}/code.txt"
check_code "200" "$(cat "${WORK_DIR}/code.txt")" "صفحه بررسی پیش‌نیازها"
check_contains "${WORK_DIR}/install.html" "نصب سامانه مدیریت باشگاه" "عنوان ویزارد نصب"
check_not_contains "${WORK_DIR}/install.html" "Fatal error" "بدون خطای PHP در ویزارد"
# اگر همه پیش‌نیازها تأیید شده باشد، دکمه شروع نصب باید باشد
check_contains "${WORK_DIR}/install.html" "شروع نصب" "دکمه شروع نصب نمایش داده می‌شود"
check_contains "${WORK_DIR}/install.html" "r=install_database" "لینک رفتن به مرحله پایگاه داده"

# ---------------------------------------------------------------------
echo "▶ مرحله ۲: اتصال به پایگاه داده (SQLite برای تست)"
curl -s -b "${JAR}" -c "${JAR}" -o "${WORK_DIR}/db.html" "${BASE}?r=install_database"
TOKEN=$(extract_token "${WORK_DIR}/db.html")
if [ -z "${TOKEN}" ]; then fail "دریافت توکن CSRF"; else pass "دریافت توکن CSRF"; fi
CODE=$(curl -s -b "${JAR}" -c "${JAR}" -o "${WORK_DIR}/db_res.html" -w '%{http_code}' -X POST "${BASE}?r=install_database" \
  --data-urlencode "_token=${TOKEN}" --data-urlencode "driver=sqlite")
check_code "302" "${CODE}" "ارسال فرم پایگاه داده"
if [ -z "${EXTERNAL_BASE}" ]; then
  if [ -f "${WORK_DIR}/app/config.php" ]; then pass "فایل app/config.php ساخته شد"; else fail "فایل app/config.php ساخته نشد"; fi
  if [ -f "${WORK_DIR}/storage/gym.sqlite" ]; then pass "پایگاه داده SQLite ساخته شد"; else fail "پایگاه داده SQLite ساخته نشد"; fi
fi

# ---------------------------------------------------------------------
echo "▶ مرحله ۳: ساخت حساب مدیر و داده نمونه"
curl -s -b "${JAR}" -c "${JAR}" -o "${WORK_DIR}/admin.html" "${BASE}?r=install_admin"
TOKEN=$(extract_token "${WORK_DIR}/admin.html")
CODE=$(curl -s -b "${JAR}" -c "${JAR}" -o "${WORK_DIR}/admin_res.html" -w '%{http_code}' -X POST "${BASE}?r=install_admin" \
  --data-urlencode "_token=${TOKEN}" \
  --data-urlencode "club_name=باشگاه تست" \
  --data-urlencode "full_name=مدیر تست" \
  --data-urlencode "username=admin" \
  --data-urlencode "password=secret123" \
  --data-urlencode "password2=secret123" \
  --data-urlencode "demo_data=1")
check_code "302" "${CODE}" "ارسال فرم حساب مدیر"
if [ -z "${EXTERNAL_BASE}" ]; then
  if [ -f "${WORK_DIR}/storage/installed.lock" ]; then pass "فایل قفل نصب ساخته شد"; else fail "فایل قفل نصب ساخته نشد"; fi
fi

echo "▶ مرحله ۴: صفحه پایان نصب"
CODE=$(curl -s -b "${JAR}" -c "${JAR}" -o "${WORK_DIR}/finish.html" -w '%{http_code}' "${BASE}?r=install_finish")
check_code "200" "${CODE}" "صفحه پایان نصب"
check_contains "${WORK_DIR}/finish.html" "نصب با موفقیت به پایان رسید" "پیام موفقیت نصب"
check_contains "${WORK_DIR}/finish.html" "r=login" "لینک ورود در صفحه پایان نصب"

# ویزارد باید پس از نصب قفل شود (همه مسیرهای نصب به داشبورد هدایت شوند)
for R in install install_database install_admin; do
  CODE=$(curl -s -b "${JAR}" -c "${JAR}" -o /dev/null -w '%{http_code}' "${BASE}?r=${R}")
  if [ "${CODE}" = "302" ]; then pass "ویزارد نصب پس از اتمام قفل شده است (${R})"; else fail "ویزارد نصب برای ${R} قفل نشده است (HTTP ${CODE})"; fi
done
# صفحه پایان نصب: یک بار با نشست نصب نمایش داده می‌شود و پس از آن قفل می‌شود
CODE=$(curl -s -b "${JAR}" -c "${JAR}" -o /dev/null -w '%{http_code}' "${BASE}?r=install_finish")
check_code "302" "${CODE}" "صفحه پایان نصب پس از یک بار نمایش قفل می‌شود"

# ---------------------------------------------------------------------
echo "▶ ورود به سامانه"
JAR2="${WORK_DIR}/cookies2.txt"
curl -s -c "${JAR2}" -o "${WORK_DIR}/login.html" "${BASE}?r=login"
TOKEN=$(extract_token "${WORK_DIR}/login.html")
CODE=$(curl -s -b "${JAR2}" -c "${JAR2}" -o /dev/null -w '%{http_code}' -X POST "${BASE}?r=login" \
  --data-urlencode "_token=${TOKEN}" --data-urlencode "username=admin" --data-urlencode "password=secret123")
check_code "302" "${CODE}" "ورود با حساب مدیر"

# ---------------------------------------------------------------------
echo "▶ بررسی همه صفحات اصلی"
ROUTES=("dashboard" "athletes" "athlete_form" "athlete_view&id=1" "classes" "class_form" "class_view&id=1" \
        "sports" "coaches" "attendance" "payments" "progress_form&athlete_id=1" "reports" \
        "reports&tab=athletes" "reports&tab=classes" "reports&tab=attendance" "reports&tab=financial" \
        "profile" "settings" "users" "user_form")
for R in "${ROUTES[@]}"; do
  CODE=$(curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/page.html" -w '%{http_code}' "${BASE}?r=${R}")
  if [ "${CODE}" != "200" ]; then
    fail "صفحه ${R} (HTTP ${CODE})"
    continue
  fi
  if grep -qE 'Fatal error|Parse error|Uncaught|Warning: |Deprecated: ' "${WORK_DIR}/page.html"; then
    fail "صفحه ${R} دارای خطای PHP است"
    continue
  fi
  pass "صفحه ${R}"
done

# ---------------------------------------------------------------------
echo "▶ عملیات ثبت داده (POST)"
post_route() { # route label [curl args...]
  local route="$1"; shift
  local label="$1"; shift
  local code
  code=$(curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/post_res.html" -w '%{http_code}' -X POST "${BASE}?r=${route}" --data-urlencode "_token=${TOKEN}" "$@")
  if [ -z "${code}" ]; then
    code="000"
  fi
  check_code "302" "${code}" "${label}"
}
# دریافت توکن CSRF از یک صفحه دارای فرم (با نشست کاربر واردشده)
TOKEN=$(token_of "sports" "${JAR2}")
if [ -z "${TOKEN}" ]; then
  fail "دریافت توکن CSRF برای فرم‌ها"
else
  pass "دریافت توکن CSRF برای فرم‌ها"
fi

post_route "sports_save" "ثبت رشته ورزشی جدید" --data-urlencode "name=شطرنج" --data-urlencode "description=آموزش شطرنج" --data-urlencode "is_active=1"
post_route "coaches_save" "ثبت مربی جدید" --data-urlencode "first_name=مربی" --data-urlencode "last_name=آزمایشی" --data-urlencode "specialty=شطرنج" --data-urlencode "is_active=1"
post_route "athlete_save" "ثبت ورزشکار جدید" --data-urlencode "first_name=ورزشکار" --data-urlencode "last_name=آزمایشی" \
  --data-urlencode "gender=male" --data-urlencode "birth_date=1375/04/23" --data-urlencode "level=beginner" \
  --data-urlencode "status=active" --data-urlencode "joined_at=1404/10/10" --data-urlencode "sports[]=1" --data-urlencode "classes[]=1"
post_route "class_save" "تعریف کلاس جدید" --data-urlencode "title=کلاس ویژه آزمایشی" --data-urlencode "sport_id=1" --data-urlencode "coach_id=1" \
  --data-urlencode "capacity=12" --data-urlencode "days_of_week[]=0" --data-urlencode "days_of_week[]=3" \
  --data-urlencode "start_time=10:00" --data-urlencode "end_time=11:30" --data-urlencode "level=beginner" \
  --data-urlencode "fee=500000" --data-urlencode "status=active"
post_route "class_enroll" "ثبت‌نام ورزشکار در کلاس" --data-urlencode "class_id=1" --data-urlencode "athlete_ids[]=1" --data-urlencode "athlete_ids[]=2"
post_route "attendance_save" "ثبت حضور و غیاب" --data-urlencode "class_id=1" --data-urlencode "session_date=1404/10/10" \
  --data-urlencode "status[1]=present" --data-urlencode "status[2]=absent"
post_route "progress_save" "ثبت رکورد پیشرفت" --data-urlencode "athlete_id=1" --data-urlencode "recorded_at=1404/10/09" \
  --data-urlencode "weight=79.5" --data-urlencode "height=180" --data-urlencode "score=85" --data-urlencode "notes=پیشرفت خوب"
post_route "payment_save" "ثبت پرداخت" --data-urlencode "athlete_id=1" --data-urlencode "class_id=1" \
  --data-urlencode "amount=500000" --data-urlencode "paid_at=1404/10/10" --data-urlencode "method=card"
post_route "athlete_sports_save" "افزودن رشته به ورزشکار" --data-urlencode "athlete_id=1" --data-urlencode "sport_id=2" --data-urlencode "level=advanced" --data-urlencode "action=add"
post_route "settings_save" "ذخیره تنظیمات" --data-urlencode "club_name=باشگاه قهرمانان" --data-urlencode "currency=تومان"

# بررسی اعمال شدن داده‌ها در صفحات
curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/after_sports.html" "${BASE}?r=sports"
check_contains "${WORK_DIR}/after_sports.html" "شطرنج" "رشته جدید در فهرست رشته‌ها دیده می‌شود"
curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/after_coaches.html" "${BASE}?r=coaches"
check_contains "${WORK_DIR}/after_coaches.html" "آزمایشی" "مربی جدید در فهرست مربیان دیده می‌شود"
curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/after_athletes.html" "${BASE}?r=athletes"
check_contains "${WORK_DIR}/after_athletes.html" "ورزشکار آزمایشی" "ورزشکار جدید در فهرست ورزشکاران دیده می‌شود"
curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/after_classes.html" "${BASE}?r=classes"
check_contains "${WORK_DIR}/after_classes.html" "کلاس ویژه آزمایشی" "کلاس جدید در فهرست کلاس‌ها دیده می‌شود"
curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/after_athlete.html" "${BASE}?r=athlete_view&id=1"
check_contains "${WORK_DIR}/after_athlete.html" "روند پیشرفت" "پرونده ورزشکار با روند پیشرفت نمایش داده می‌شود"
curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/after_pay.html" "${BASE}?r=payments"
check_contains "${WORK_DIR}/after_pay.html" "کارت‌خوان" "پرداخت جدید در فهرست پرداخت‌ها دیده می‌شود"

# ---------------------------------------------------------------------
echo "▶ خروجی CSV"
CODE=$(curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/export.csv" -w '%{http_code}' "${BASE}?r=reports_export&tab=athletes" || true)
check_code "200" "${CODE}" "دانلود خروجی CSV ورزشکاران"
CSV_HEAD="$(head -c 3 "${WORK_DIR}/export.csv" | od -An -tx1 | tr -d ' \n' || true)"
if [ "${CSV_HEAD}" = "efbbbf" ]; then
  pass "خروجی CSV دارای BOM برای اکسل است"
elif [ "${SMOKE_STRICT_CSV_BOM:-1}" = "0" ]; then
  pass "خروجی CSV بدون BOM (در حالت غیرسخت‌گیرانه)"
else
  fail "خروجی CSV فاقد BOM است (دریافت: ${CSV_HEAD})"
fi
check_contains "${WORK_DIR}/export.csv" "نام و نام خانوادگی" "سرستون‌های خروجی CSV"

# ---------------------------------------------------------------------
echo "▶ کنترل دسترسی و امنیت"
# بدون توکن CSRF نباید ثبت انجام شود
CODE=$(curl -s -b "${JAR2}" -c "${JAR2}" -o /dev/null -w '%{http_code}' -X POST "${BASE}?r=sports_save" --data-urlencode "name=بدون-توکن")
check_code "302" "${CODE}" "درخواست بدون توکن CSRF رد می‌شود"
curl -s -b "${JAR2}" -c "${JAR2}" -o "${WORK_DIR}/sports_csrf.html" "${BASE}?r=sports"
check_not_contains "${WORK_DIR}/sports_csrf.html" "بدون-توکن" "رشته بدون توکن ثبت نشده است"

# بدون ورود نباید به داشبورد دسترسی داشت
JAR3="${WORK_DIR}/cookies3.txt"
CODE=$(curl -s -c "${JAR3}" -o /dev/null -w '%{http_code}' "${BASE}?r=dashboard")
check_code "302" "${CODE}" "داشبورد بدون ورود قابل دسترسی نیست"

# مسیر ناموجود ۴۰۴
CODE=$(curl -s -b "${JAR2}" -c "${JAR2}" -o /dev/null -w '%{http_code}' "${BASE}?r=no-such-route")
check_code "404" "${CODE}" "مسیر ناموجود پاسخ ۴۰۴ می‌دهد"

# ورود با رمز نادرست
JAR4="${WORK_DIR}/cookies4.txt"
curl -s -c "${JAR4}" -o "${WORK_DIR}/login2.html" "${BASE}?r=login"
TOKEN=$(extract_token "${WORK_DIR}/login2.html")
curl -s -b "${JAR4}" -c "${JAR4}" -o "${WORK_DIR}/badlogin.html" -X POST "${BASE}?r=login" \
  --data-urlencode "_token=${TOKEN}" --data-urlencode "username=admin" --data-urlencode "password=رمزغلط"
check_contains "${WORK_DIR}/badlogin.html" "نام کاربری یا رمز عبور نادرست است" "ورود با رمز نادرست رد می‌شود"

# ---------------------------------------------------------------------
echo "▶ بررسی لاگ سرور برای خطاهای PHP"
if [ -n "${EXTERNAL_BASE}" ]; then
  pass "حالت خارجی: بررسی لاگ سرور انجام نشد (به سرور خارجی وصل شده‌ایم)"
elif grep -qE 'PHP (Fatal error|Parse error|Warning|Deprecated|Notice)' "${SERVER_LOG}" 2>/dev/null; then
  fail "خطای PHP در لاگ سرور یافت شد:"
  grep -E 'PHP (Fatal error|Parse error|Warning|Deprecated|Notice)' "${SERVER_LOG}" | head -10
else
  pass "لاگ سرور بدون خطای PHP"
fi

# ---------------------------------------------------------------------
echo
echo "=============================================="
echo "نتیجه تست دود: ${PASSES} موفق، ${FAILS} ناموفق"
echo "=============================================="
if [ "${FAILS}" -gt 0 ]; then
  exit 1
fi
exit 0
