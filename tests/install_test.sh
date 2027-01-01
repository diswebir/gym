#!/usr/bin/env bash
# End-to-end install + smoke test of the RELEASE ZIP, using curl against `php -S`.
# Works locally and in CI. Needs: php (pdo_mysql, mbstring), curl, unzip, a reachable MySQL/MariaDB
# database that is EMPTY for the chosen prefix.
#
#   DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=gym_ci DB_USER=gym DB_PASS=secret bash tests/install_test.sh
#
# The app is served from a subfolder (/club/) to verify base-URL detection.
set -uo pipefail
cd "$(dirname "$0")/.."
ROOT=$(pwd)

DB_HOST=${DB_HOST:-127.0.0.1}
DB_PORT=${DB_PORT:-3306}
DB_NAME=${DB_NAME:-gym_ci}
DB_USER=${DB_USER:-gym}
DB_PASS=${DB_PASS:-gympass}
DB_PREFIX=${DB_PREFIX:-ci$(date +%s)_}
PORT=${PORT:-8765}

WORK=$(mktemp -d)
DOC="$WORK/www"; APP="$DOC/club"; JAR="$WORK/cookies.txt"; OUT="$WORK/out.html"
BASE="http://127.0.0.1:$PORT/club"
FAILS=0; PASSES=0
SERVER_PID=""
cleanup() { [[ -n "$SERVER_PID" ]] && kill "$SERVER_PID" 2>/dev/null; [[ "${KEEP:-0}" == 1 ]] || rm -rf "$WORK"; }
trap cleanup EXIT

pass() { PASSES=$((PASSES + 1)); echo "  ok   $1"; }
fail() { FAILS=$((FAILS + 1)); echo "  FAIL $1"; }
expect() { # name, condition-command...
  local name=$1; shift
  if "$@"; then pass "$name"; else fail "$name"; fi
}
has() { grep -q -- "$1" "$OUT"; }
csrf() { grep -o 'name="_csrf" value="[a-f0-9]*"' "$OUT" | head -1 | sed 's/.*value="//; s/"//'; }
# req METHOD PATH [curl args...] -> sets $CODE and $LOC, body in $OUT
req() {
  local m=$1 p=$2; shift 2
  local hdr="$WORK/h.txt"
  CODE=$(curl -s -o "$OUT" -D "$hdr" -w '%{http_code}' -b "$JAR" -c "$JAR" -X "$m" "$BASE$p" "$@")
  LOC=$(grep -i '^location:' "$hdr" | tr -d '\r' | sed 's/^[Ll]ocation: //')
}

echo "== Build release zip"
bash tools/build-release.sh "$WORK/gym.zip" || { echo "build failed"; exit 1; }
mkdir -p "$APP" && unzip -q "$WORK/gym.zip" -d "$APP"
expect "zip contains install wizard" test -f "$APP/install/index.php"
expect "zip has no dev files" bash -c "! unzip -Z1 '$WORK/gym.zip' | grep -qE '^(\.git|\.github|tests|tools|instation)/'"

echo "== Start php -S"
GYM_SMS_FORCE_LOG=1 php -d display_errors=1 -d log_errors=1 -d error_log="$WORK/php-server-errors.log" \
  -S 127.0.0.1:$PORT -t "$DOC" > "$WORK/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/install/" && break; sleep 0.1; done

echo "== Installer"
req GET /
expect "root redirects to installer" bash -c "[[ '$CODE' == 302 && '$LOC' == */install/ ]]"
req GET /install/
expect "step 1 requirements page (200)" test "$CODE" = 200
expect "step 1 all requirements ready" bash -c "! grep -q 'badge-off' '$OUT'"
req GET "/install/?step=2"; T=$(csrf)
req POST "/install/?step=2" --data-urlencode "_csrf=$T" --data-urlencode "host=$DB_HOST" --data-urlencode "port=$DB_PORT" \
  --data-urlencode "name=$DB_NAME" --data-urlencode "user=$DB_USER" --data-urlencode "pass=wrong-$DB_PASS" --data-urlencode "prefix=$DB_PREFIX"
expect "step 2 rejects wrong DB password" has 'flash-error'
T=$(csrf)
req POST "/install/?step=2" --data-urlencode "_csrf=$T" --data-urlencode "host=$DB_HOST" --data-urlencode "port=$DB_PORT" \
  --data-urlencode "name=$DB_NAME" --data-urlencode "user=$DB_USER" --data-urlencode "pass=$DB_PASS" --data-urlencode "prefix=$DB_PREFIX"
expect "step 2 connects and moves to step 3" bash -c "[[ '$LOC' == *step=3 ]]"
req GET "/install/?step=3"; T=$(csrf)
req POST "/install/?step=3" --data-urlencode "_csrf=$T" --data-urlencode "site_name=باشگاه آزمایشی" --data-urlencode "timezone=Asia/Tehran" \
  --data-urlencode "full_name=مدیر آزمایشی" --data-urlencode "username=admin" --data-urlencode "password=Admin@12345" --data-urlencode "password2=Admin@12345"
expect "step 3 moves to step 4" bash -c "[[ '$LOC' == *step=4 ]]"
req GET "/install/?step=4"; T=$(csrf)
req POST "/install/?step=4" --data-urlencode "_csrf=$T"
expect "step 4 install succeeded" has 'flash-success'
expect "config written" test -f "$APP/config/config.php"
expect "install.lock written" test -f "$APP/storage/install.lock"
req GET /install/
expect "installer locked (403)" test "$CODE" = 403

echo "== Login + pages"
rm -f "$JAR"
req GET "/index.php?r=auth/login"
expect "login page 200 + RTL" bash -c "[[ '$CODE' == 200 ]] && grep -q 'dir=\"rtl\"' '$OUT'"
T=$(csrf)
req POST "/index.php?r=auth/login" --data-urlencode "_csrf=$T" --data-urlencode "username=admin" --data-urlencode "password=bad-password"
expect "wrong password rejected" has 'flash-error'
T=$(csrf)
req POST "/index.php?r=auth/login" --data-urlencode "_csrf=$T" --data-urlencode "username=admin" --data-urlencode "password=Admin@12345"
expect "login redirects to dashboard" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"

for r in dashboard athletes classes sports coaches enrollments account "athletes/form" "classes/form" "sports/form" "coaches/form"; do
  req GET "/index.php?r=$r"
  expect "GET $r -> 200" bash -c "[[ '$CODE' == 200 ]] && grep -q 'class=\"page-title\"' '$OUT'"
done

req GET "/index.php?r=sports/form"; T=$(csrf)
req POST "/index.php?r=sports/save" --data-urlencode "_csrf=$T" --data-urlencode "name=کاراته" --data-urlencode "is_active=1"
expect "create sport redirects" test "$CODE" = 303
req POST "/index.php?r=sports/save" --data-urlencode "name=بی‌توکن"
req GET "/index.php?r=sports"
expect "sport listed" has 'کاراته'
expect "POST without CSRF token rejected" bash -c "! grep -q 'بی‌توکن' '$OUT'"
SPORT_ID=$(grep -o 'r=classes&amp;sport=[0-9]*' "$OUT" | head -1 | grep -o '[0-9]*$')

req GET "/index.php?r=classes/form"; T=$(csrf)
req POST "/index.php?r=classes/save" --data-urlencode "_csrf=$T" --data-urlencode "title=کلاس آزمایشی" --data-urlencode "sport_id=$SPORT_ID" \
  --data-urlencode "days[]=0" --data-urlencode "days[]=2" --data-urlencode "start_time=17:00" --data-urlencode "end_time=18:30" \
  --data-urlencode "capacity=1" --data-urlencode "fee=500000" --data-urlencode "fee_period=monthly" --data-urlencode "is_active=1"
expect "create class redirects to class page" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=classes/show* ]]"
CLASS_ID=$(echo "$LOC" | grep -o 'id=[0-9]*' | grep -o '[0-9]*')

ATH_IDS=()
for n in "علی:محمدی:0499370899" "سارا:کریمی:"; do
  IFS=: read -r fn ln nc <<< "$n"
  req GET "/index.php?r=athletes/form"; T=$(csrf)
  req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=$fn" -F "last_name=$ln" -F "national_code=$nc" \
    -F "mobile=۰۹۱۲۱۱۱۲۲۳۳" -F "birth_j=۱۳۹۰/۰۵/۱۲" -F "gender=male" -F "is_active=1"
  expect "create athlete $fn" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=athletes/show* ]]"
  ATH_IDS+=("$(echo "$LOC" | grep -o 'id=[0-9]*' | grep -o '[0-9]*')")
done
req GET "/index.php?r=athletes/show&id=${ATH_IDS[0]}"
expect "athlete profile shows Jalali birth date" has '۱۲ مرداد ۱۳۹۰'

req GET "/index.php?r=enrollments"; T=$(csrf)
req POST "/index.php?r=enrollments/save" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=${ATH_IDS[0]}" --data-urlencode "class_id=$CLASS_ID"
req GET "/index.php?r=enrollments"; T=$(csrf)
req POST "/index.php?r=enrollments/save" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=${ATH_IDS[1]}" --data-urlencode "class_id=$CLASS_ID"
req GET "/index.php?r=enrollments"
expect "capacity enforced (second enrollment refused)" has 'ظرفیت این کلاس تکمیل است'

req GET "/index.php?r=attendance&class=$CLASS_ID"
expect "attendance page lists enrolled athlete" bash -c "[[ '$CODE' == 200 ]] && grep -q 'att\[${ATH_IDS[0]}\]' '$OUT'"
T=$(csrf); D=$(grep -o 'name="date" value="[^"]*"' "$OUT" | tail -1 | sed 's/.*value="//; s/"//')
req POST "/index.php?r=attendance&class=$CLASS_ID" --data-urlencode "_csrf=$T" --data-urlencode "date=$D" --data-urlencode "att[${ATH_IDS[0]}]=present"
expect "attendance saved" test "$CODE" = 303

req GET "/index.php?r=athletes/show&id=${ATH_IDS[0]}"; T=$(csrf)
req POST "/index.php?r=progress/save&athlete_id=${ATH_IDS[0]}" --data-urlencode "_csrf=$T" --data-urlencode "date=1405/01/10" --data-urlencode "weight=48.5" \
  --data-urlencode "metric_name=دراز و نشست" --data-urlencode "metric_value=22"
req GET "/index.php?r=athletes/show&id=${ATH_IDS[0]}"; T=$(csrf)
req POST "/index.php?r=progress/save&athlete_id=${ATH_IDS[0]}" --data-urlencode "_csrf=$T" --data-urlencode "date=1405/02/10" --data-urlencode "weight=47.9" \
  --data-urlencode "metric_name=دراز و نشست" --data-urlencode "metric_value=27"
req GET "/index.php?r=athletes/show&id=${ATH_IDS[0]}"
expect "progress chart rendered" has 'class="chart"'

req GET "/index.php?r=dashboard"
expect "dashboard shows class + enrollment" bash -c "grep -q 'کلاس آزمایشی' '$OUT' || grep -q 'علی محمدی' '$OUT'"
req GET "/index.php?r=does/not-exist"
expect "unknown route -> 404" test "$CODE" = 404

echo "== v2: tuition & payments"
A0=${ATH_IDS[0]}
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"
expect "finance tab renders ledger" has 'ledger-summary'
expect "monthly tuition auto-issued on enrollment (500,000)" has '۵۰۰٬۰۰۰'
T=$(csrf)
req POST "/index.php?r=finance/payment" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0" --data-urlencode "amount=۲۰۰٬۰۰۰" \
  --data-urlencode "method=cash" --data-urlencode "paid_j=$(grep -o 'name="paid_j"[^>]*value="[^"]*"' "$OUT" | head -1 | sed 's/.*value="//; s/"//')"
expect "partial payment (Persian digits + separators) accepted" bash -c "[[ '$CODE' == 303 ]]"
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"
expect "balance after partial payment = 300,000" has '۳۰۰٬۰۰۰'
expect "charge state = partial" has 'badge-partial'
T=$(csrf)
req POST "/index.php?r=finance/payment" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0" --data-urlencode "amount=100000" --data-urlencode "method=card"
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"
expect "card payment without reference rejected" has 'err-reference'
T=$(csrf)
req POST "/index.php?r=finance/payment" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0" --data-urlencode "amount=0" --data-urlencode "method=cash"
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"
expect "zero amount rejected" has 'err-amount'
T=$(csrf)
req POST "/index.php?r=finance/charge" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0" --data-urlencode "title=بیمه ورزشی" \
  --data-urlencode "amount=150000" --data-urlencode "discount=50000" --data-urlencode "due_j=1405/01/01"
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"
expect "manual charge with discount (net 100,000) recorded" bash -c "grep -q 'بیمه ورزشی' '$OUT' && grep -q '۴۰۰٬۰۰۰' '$OUT'"
req GET "/index.php?r=finance/receipt&id=1"
expect "receipt renders (200)" bash -c "[[ '$CODE' == 200 ]] && grep -q 'رسید دریافت وجه' '$OUT' && grep -q 'دویست هزار' '$OUT'"
curl -s -b "$JAR" -D "$WORK/csvh.txt" -o "$WORK/p.csv" "$BASE/index.php?r=reports/csv&type=payments"
expect "CSV: UTF-8 BOM" bash -c "[[ \$(head -c3 '$WORK/p.csv' | od -An -tx1 | tr -d ' \n') == efbbbf ]]"
expect "CSV: text/csv attachment with Persian header" bash -c "grep -qi 'content-type: text/csv' '$WORK/csvh.txt' && grep -qi 'attachment' '$WORK/csvh.txt' && grep -q 'شماره رسید' '$WORK/p.csv'"
for r in finance finance/payments reports users settings "users/form"; do
  req GET "/index.php?r=$r"
  expect "GET $r -> 200" bash -c "[[ '$CODE' == 200 ]] && grep -q 'class=\"page-title\"' '$OUT'"
done
req GET "/index.php?r=finance"; T=$(csrf)
req POST "/index.php?r=finance/generate" --data-urlencode "_csrf=$T"
req GET "/index.php?r=finance"
expect "charge generation is idempotent" has 'تازه‌ای وجود نداشت'

echo "== v2: admin users"
req GET "/index.php?r=users/form"; T=$(csrf)
req POST "/index.php?r=users/save" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مدیر دوم" --data-urlencode "username=admin2" \
  --data-urlencode "password=Admin2@12345" --data-urlencode "password2=Admin2@12345" --data-urlencode "is_active=1"
expect "second admin created" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=users ]]"
req GET "/index.php?r=users"; T=$(csrf)
req POST "/index.php?r=users/toggle&id=1" --data-urlencode "_csrf=$T"
req GET "/index.php?r=users"
expect "admin cannot deactivate own account" has 'نمی‌توانید حساب خودتان'

echo "== v2: coach has no finance access"
req GET "/index.php?r=coaches/form"; T=$(csrf)
req POST "/index.php?r=coaches/save" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مربی آزمایشی" --data-urlencode "is_active=1" \
  --data-urlencode "username=coach1" --data-urlencode "password=Coach@12345" --data-urlencode "login_active=1"
CJAR="$WORK/coach.txt"; MAINJAR="$JAR"; JAR="$CJAR"
req GET "/index.php?r=auth/login"; T=$(csrf)
req POST "/index.php?r=auth/login" --data-urlencode "_csrf=$T" --data-urlencode "username=coach1" --data-urlencode "password=Coach@12345"
expect "coach logs in" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"
for r in finance finance/payments "finance/receipt&id=1" reports "reports/csv&type=payments" users settings; do
  req GET "/index.php?r=$r"
  expect "coach GET $r -> 403" test "$CODE" = 403
done
req GET "/index.php?r=dashboard"; T=$(csrf)
req POST "/index.php?r=finance/payment" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0" --data-urlencode "amount=1000" --data-urlencode "method=cash"
expect "coach POST finance/payment -> 403" test "$CODE" = 403
expect "coach dashboard shows no money" bash -c "! grep -q 'kpi-value.*تومان' '$OUT'"
JAR="$MAINJAR"

# ============================================================================ v3
sqlq() { php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$1" --sql "$2"; }
fq() { sqlq "$DB_PREFIX" "$1"; }
enc() { php -r 'echo rawurlencode($argv[1]);' -- "$1"; }
jd() { php -r 'date_default_timezone_set("Asia/Tehran"); require "app/core/Jdate.php"; echo Jdate::fromSql(date("Y-m-d", strtotime($argv[1])));' -- "$1"; }
login_as() { # user pass -> fresh jar in $JAR
  rm -f "$JAR"; req GET "/index.php?r=auth/login"; T=$(csrf)
  req POST "/index.php?r=auth/login" --data-urlencode "_csrf=$T" --data-urlencode "username=$1" --data-urlencode "password=$2"
}
portal_login() { # login pass
  rm -f "$JAR"; req GET "/index.php?r=portal/login"; T=$(csrf)
  req POST "/index.php?r=portal/login" --data-urlencode "_csrf=$T" --data-urlencode "login=$1" --data-urlencode "password=$2"
}
A1=${ATH_IDS[1]}
TODAY_SQL=$(php -r 'date_default_timezone_set("Asia/Tehran"); echo date("Y-m-d");')
ENR0=$(fq "SELECT id FROM {p}enrollments WHERE athlete_id=$A0 AND class_id=$CLASS_ID")

echo "== v3: void needs a reason"
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"; T=$(csrf)
PAY1=$(fq "SELECT MIN(id) FROM {p}payments WHERE athlete_id=$A0 AND status='ok'")
req POST "/index.php?r=finance/payment-void&id=$PAY1" --data-urlencode "_csrf=$T"
expect "void without reason -> back to the reason form, nothing voided" bash -c "[[ '$LOC' == *r=finance/void* ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql \"SELECT status FROM {p}payments WHERE id=$PAY1\") == ok ]]"
req GET "/index.php?r=finance/void&type=payment&id=$PAY1"
expect "no-JS void page has the reason field" has 'name="reason"'
CH_MANUAL=$(fq "SELECT id FROM {p}charges WHERE athlete_id=$A0 AND kind='manual' LIMIT 1")
T=$(csrf)
req POST "/index.php?r=finance/charge-void&id=$CH_MANUAL" --data-urlencode "_csrf=$T" --data-urlencode "reason=ثبت اشتباه بیمه"
expect "charge voided with reason stored" test "$(fq "SELECT CONCAT(status,'|',void_reason) FROM {p}charges WHERE id=$CH_MANUAL")" = "void|ثبت اشتباه بیمه"
expect "void reason in the audit log" test "$(fq "SELECT COUNT(*) FROM {p}activity_log WHERE action='charge.void' AND summary LIKE '%ثبت اشتباه بیمه%'")" = 1

echo "== v3: enrollment edit recalculates unpaid current charges"
req GET "/index.php?r=enrollments/edit&id=$ENR0"
expect "edit page lists the current charge as adjustable" bash -c "[[ '$CODE' == 200 ]] && grep -q 'قابل بازمحاسبه' '$OUT' && grep -q 'شهریه کلاس آزمایشی' '$OUT'"
T=$(csrf); TODAYJ=$(jd today)
req POST "/index.php?r=enrollments/update&id=$ENR0" --data-urlencode "_csrf=$T" --data-urlencode "start_j=$TODAYJ" --data-urlencode "end_j=" --data-urlencode "discount_pct=۲۰" --data-urlencode "apply_discount=1"
expect "discount 20% applied to the unpaid current charge (100,000)" test "$(fq "SELECT discount FROM {p}charges WHERE enrollment_id=$ENR0 AND status='open'")" = 100000
req GET "/index.php?r=enrollments/edit&id=$ENR0"; T=$(csrf); TOMJ=$(jd tomorrow)
req POST "/index.php?r=enrollments/update&id=$ENR0" --data-urlencode "_csrf=$T" --data-urlencode "start_j=$TOMJ" --data-urlencode "discount_pct=20"
expect "moving start to tomorrow voids the cycle that no longer exists" test "$(fq "SELECT CONCAT(status,'|',void_reason) FROM {p}charges WHERE enrollment_id=$ENR0")" = "void|خودکار: تغییر تاریخ ثبت‌نام"
req GET "/index.php?r=enrollments/edit&id=$ENR0"; T=$(csrf)
req POST "/index.php?r=enrollments/update&id=$ENR0" --data-urlencode "_csrf=$T" --data-urlencode "start_j=$TODAYJ" --data-urlencode "discount_pct=20"
expect "moving it back re-opens the same cycle (no duplicate)" test "$(fq "SELECT CONCAT(COUNT(*),'|',MIN(status),'|',MIN(discount)) FROM {p}charges WHERE enrollment_id=$ENR0")" = "1|open|100000"
req GET "/index.php?r=enrollments/edit&id=$ENR0"; T=$(csrf)
req POST "/index.php?r=enrollments/update&id=$ENR0" --data-urlencode "_csrf=$T" --data-urlencode "start_j=$TODAYJ" --data-urlencode "end_j=1300/01/01"
expect "invalid end date rejected" bash -c "[[ '$LOC' == *r=enrollments/edit* ]]"

echo "== v3: class fee change -> apply to unpaid charges"
req GET "/index.php?r=classes/form&id=$CLASS_ID"; T=$(csrf)
req POST "/index.php?r=classes/save&id=$CLASS_ID" --data-urlencode "_csrf=$T" --data-urlencode "title=کلاس آزمایشی" --data-urlencode "sport_id=$SPORT_ID" \
  --data-urlencode "days[]=0" --data-urlencode "days[]=2" --data-urlencode "start_time=17:00" --data-urlencode "end_time=18:30" \
  --data-urlencode "capacity=3" --data-urlencode "fee=600000" --data-urlencode "fee_period=monthly" --data-urlencode "is_active=1"
expect "fee change redirects with an offer" bash -c "[[ '$LOC' == *feechanged=1* ]]"
req GET "/index.php?r=classes/show&id=$CLASS_ID&feechanged=1"
expect "class page offers to apply the new fee" has 'classes/apply-fee'
T=$(csrf)
req POST "/index.php?r=classes/apply-fee&id=$CLASS_ID" --data-urlencode "_csrf=$T"
expect "new fee applied, discount kept (600,000 - 20%)" test "$(fq "SELECT CONCAT(amount,'|',discount) FROM {p}charges WHERE enrollment_id=$ENR0 AND status='open'")" = "600000|120000"

echo "== v3: end with 'void unpaid', renew"
req GET "/index.php?r=enrollments"; T=$(csrf)
req POST "/index.php?r=enrollments/save" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "class_id=$CLASS_ID"
ENR1=$(fq "SELECT id FROM {p}enrollments WHERE athlete_id=$A1 AND class_id=$CLASS_ID AND status='active'")
expect "second athlete enrolled (capacity raised), tuition issued" test "$(fq "SELECT COUNT(*) FROM {p}charges WHERE enrollment_id=$ENR1 AND status='open'")" = 1
req GET "/index.php?r=enrollments/end&id=$ENR1"
expect "no-JS end page shows the void option and the affected count" bash -c "grep -q 'name=\"void_future\"' '$OUT' && grep -q 'مشمول ابطال است' '$OUT'"
T=$(csrf)
req POST "/index.php?r=enrollments/end&id=$ENR1" --data-urlencode "_csrf=$T" --data-urlencode "status=cancelled" --data-urlencode "void_future=1"
expect "cancel + void: enrollment cancelled, unpaid charge voided" test "$(fq "SELECT CONCAT(e.status,'|',c.status) FROM {p}enrollments e JOIN {p}charges c ON c.enrollment_id=e.id WHERE e.id=$ENR1")" = "cancelled|void"
req GET "/index.php?r=enrollments/renew&id=$ENR1"
expect "renew form for a cancelled enrollment = new enrollment" has 'ثبت‌نام مجدد'
T=$(csrf); NEXTM=$(jd '+1 month')
req POST "/index.php?r=enrollments/renew&id=$ENR1" --data-urlencode "_csrf=$T" --data-urlencode "start_j=$TODAYJ" --data-urlencode "end_j=$NEXTM"
expect "renewal creates a linked active enrollment" test "$(fq "SELECT COUNT(*) FROM {p}enrollments WHERE renewed_from=$ENR1 AND status='active'")" = 1
ENR2=$(fq "SELECT id FROM {p}enrollments WHERE renewed_from=$ENR1")
req GET "/index.php?r=enrollments/renew&id=$ENR2"; T=$(csrf); NEXT2=$(jd '+2 month')
req POST "/index.php?r=enrollments/renew&id=$ENR2" --data-urlencode "_csrf=$T" --data-urlencode "end_j=$NEXT2"
expect "renewing an active enrollment extends its end date" test "$(fq "SELECT end_date FROM {p}enrollments WHERE id=$ENR2")" = "$(php -r 'date_default_timezone_set("Asia/Tehran"); require "app/core/helpers.php"; require "app/core/Jdate.php"; echo Jdate::toSql($argv[1]) ?? "";' -- "$NEXT2")"

echo "== v3: SMS (log driver only; GYM_SMS_FORCE_LOG=1 on this server)"
req GET "/index.php?r=sms"
expect "SMS page shows the forced test mode" has 'GYM_SMS_FORCE_LOG'
T=$(csrf)
req POST "/index.php?r=sms/settings" --data-urlencode "_csrf=$T" --data-urlencode "driver=kavenegar" --data-urlencode "api_key=FAKE-KEY-123" --data-urlencode "sender=10004346" \
  --data-urlencode "interval=7" --data-urlencode "on[payment]=1" --data-urlencode "on[enroll]=1" --data-urlencode "on[cancel]=1"
expect "SMS settings saved" bash -c "[[ '$LOC' == *r=sms ]]"
expect "API key stored encrypted (not plaintext)" bash -c "v=\$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql \"SELECT v FROM {p}settings WHERE k='sms_api_key'\"); [[ -n \"\$v\" && \"\$v\" != *FAKE-KEY* ]]"
req GET "/index.php?r=sms"
expect "API key never rendered back" bash -c "! grep -q 'FAKE-KEY-123' '$OUT'"
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"; T=$(csrf)
req POST "/index.php?r=finance/payment" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0" --data-urlencode "amount=50000" --data-urlencode "method=cash"
expect "payment receipt SMS recorded by the log driver (forced, despite kavenegar)" test "$(fq "SELECT CONCAT(kind,'|',driver,'|',status) FROM {p}sms_log ORDER BY id DESC LIMIT 1")" = "payment|log|logged"
expect "receipt SMS body has Persian amount" test "$(fq "SELECT COUNT(*) FROM {p}sms_log WHERE kind='payment' AND body LIKE '%۵۰٬۰۰۰%'")" = 1
req GET "/index.php?r=finance"; T=$(csrf)
req POST "/index.php?r=sms/debtors" --data-urlencode "_csrf=$T" --data-urlencode "ids[]=$A0" --data-urlencode "ids[]=$A1"
N1=$(fq "SELECT COUNT(*) FROM {p}sms_log WHERE kind='debt'")
expect "bulk debt reminder logged for debtors" bash -c "[[ $N1 -ge 1 ]]"
req GET "/index.php?r=finance"; T=$(csrf)
req POST "/index.php?r=sms/debtors" --data-urlencode "_csrf=$T" --data-urlencode "ids[]=$A0" --data-urlencode "ids[]=$A1"
expect "second bulk send within the interval is throttled" test "$(fq "SELECT COUNT(*) FROM {p}sms_log WHERE kind='debt'")" = "$N1"
req GET "/index.php?r=sms/log&status=logged"
expect "SMS log screen lists entries" bash -c "[[ '$CODE' == 200 ]] && grep -q 'ثبت آزمایشی' '$OUT'"

echo "== v3: schedule + holiday"
req GET "/index.php?r=schedule"
expect "schedule grid renders with the class" bash -c "[[ '$CODE' == 200 ]] && grep -q 'sched-ev' '$OUT' && grep -q 'کلاس آزمایشی' '$OUT'"
req GET "/index.php?r=schedule&sport=$SPORT_ID&week=$TODAYJ"
expect "schedule filter by sport + week" has 'sched-ev'
T=$(csrf)
req POST "/index.php?r=schedule/cancel" --data-urlencode "_csrf=$T" --data-urlencode "class_id=0" --data-urlencode "date_j=$TODAYJ" --data-urlencode "reason=تعطیلی آزمایشی" --data-urlencode "notify=1"
expect "club holiday recorded" test "$(fq "SELECT COUNT(*) FROM {p}session_cancellations WHERE class_id IS NULL")" = 1
expect "attendance of the cancelled day removed" test "$(fq "SELECT COUNT(*) FROM {p}attendance WHERE session_date='$TODAY_SQL'")" = 0
req GET "/index.php?r=attendance&class=$CLASS_ID"
expect "attendance page says the session is cancelled" has 'این جلسه تعطیل است'
T=$(csrf)
req POST "/index.php?r=attendance&class=$CLASS_ID" --data-urlencode "_csrf=$T" --data-urlencode "date=$TODAYJ" --data-urlencode "att[$A0]=present"
expect "attendance on a cancelled day is refused" test "$(fq "SELECT COUNT(*) FROM {p}attendance WHERE session_date='$TODAY_SQL'")" = 0
req GET "/index.php?r=schedule"; T=$(csrf)
req POST "/index.php?r=schedule/cancel" --data-urlencode "_csrf=$T" --data-urlencode "class_id=0" --data-urlencode "date_j=$TODAYJ" --data-urlencode "reason=دوباره"
expect "duplicate holiday refused" test "$(fq "SELECT COUNT(*) FROM {p}session_cancellations")" = 1
CX=$(fq "SELECT id FROM {p}session_cancellations LIMIT 1")
req GET "/index.php?r=schedule"; T=$(csrf)
req POST "/index.php?r=schedule/restore&id=$CX" --data-urlencode "_csrf=$T"
expect "holiday can be undone" test "$(fq "SELECT COUNT(*) FROM {p}session_cancellations")" = 0

echo "== v3: coach sees own athletes' debts read-only"
fq "UPDATE {p}classes SET coach_id=(SELECT id FROM {p}coaches WHERE full_name='مربی آزمایشی') WHERE id=$CLASS_ID" >/dev/null
SAVEJAR="$JAR"; JAR="$WORK/coach3.txt"
login_as coach1 Coach@12345
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"
expect "coach: own athlete finance tab 200, read-only" bash -c "[[ '$CODE' == 200 ]] && grep -q 'readonly-note' '$OUT' && grep -q 'ledger-summary' '$OUT'"
expect "coach: no payment/void/receipt controls" bash -c "! grep -qE 'finance/payment|charge-void|payment-void|finance/receipt|tpl-void' '$OUT'"
expect "coach: payments list not shown" bash -c "! grep -q 'پرداخت‌ها' '$OUT' || ! grep -q 'رسید ' '$OUT'"
OTHER=$(fq "SELECT id FROM {p}athletes WHERE first_name='سارا' LIMIT 1")
fq "UPDATE {p}enrollments SET status='ended' WHERE athlete_id=$OTHER" >/dev/null
req GET "/index.php?r=athletes/show&id=$OTHER&tab=finance"
expect "coach: IDOR other athlete finance -> 403" test "$CODE" = 403
req GET "/index.php?r=dashboard"
expect "coach dashboard: debts of my athletes" bash -c "grep -q 'بدهی شاگردان من' '$OUT' && grep -q 'علی محمدی' '$OUT'"
for r in "finance/void&type=payment&id=1" "sms" "backup" "audit" "import/template" "export/athletes" "athletes/portal&id=$A0" "schedule/cancel" "enrollments/edit&id=$ENR0"; do
  req GET "/index.php?r=$r"
  expect "coach GET $r -> 403" test "$CODE" = 403
done
req GET "/index.php?r=dashboard"; T=$(csrf)
req POST "/index.php?r=finance/charge-void&id=1" --data-urlencode "_csrf=$T" --data-urlencode "reason=xxx"
expect "coach POST charge-void -> 403" test "$CODE" = 403
req GET "/index.php?r=search&q=$(enc سارا)&format=json"
expect "coach search is scoped (no other athletes)" grep -q '"items":\[\]' "$OUT"
req GET "/index.php?r=schedule"
expect "coach schedule shows own class" has 'sched-ev'
JAR="$SAVEJAR"
fq "UPDATE {p}enrollments SET status='cancelled' WHERE athlete_id=$OTHER AND status='ended'" >/dev/null

echo "== v3: athlete portal + IDOR"
req GET "/index.php?r=athletes/show&id=$A0"; T=$(csrf)
req POST "/index.php?r=athletes/portal&id=$A0" --data-urlencode "_csrf=$T" --data-urlencode "do=password" --data-urlencode "password=Athlete@123" --data-urlencode "password2=Athlete@123"
expect "admin sets a portal password" test "$(fq "SELECT is_enabled FROM {p}athlete_accounts WHERE athlete_id=$A0")" = 1
req GET "/index.php?r=athletes/show&id=$A1"; T=$(csrf)
req POST "/index.php?r=athletes/portal&id=$A1" --data-urlencode "_csrf=$T" --data-urlencode "do=invite"
req GET "/index.php?r=athletes/show&id=$A1"
CODE1=$(grep -o 'class="invite-code" dir="ltr">[A-Z0-9-]*' "$OUT" | sed 's/.*>//')
expect "one-time invite code shown once" bash -c "[[ '$CODE1' =~ ^[A-Z2-9]{4}-[A-Z2-9]{4}$ ]]"
expect "invite code stored hashed only" bash -c "[[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql \"SELECT LENGTH(invite_hash) FROM {p}athlete_accounts WHERE athlete_id=$A1\") == 64 ]]"
A1PAY=$(fq "SELECT MAX(id) FROM {p}payments")
T=$(csrf)
req POST "/index.php?r=finance/payment" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "amount=70000" --data-urlencode "method=cash"
A1PAY=$(fq "SELECT MAX(id) FROM {p}payments WHERE athlete_id=$A1")
SAVEJAR="$JAR"; JAR="$WORK/portal.txt"
portal_login "۰۴۹۹۳۷۰۸۹۹" "wrong-pass1"
expect "portal: wrong password rejected" has 'flash-error'
portal_login "۰۴۹۹۳۷۰۸۹۹" "Athlete@123"
expect "portal: login with national code (Persian digits)" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal ]]"
for r in portal portal/schedule portal/attendance portal/progress portal/finance portal/password; do
  req GET "/index.php?r=$r"
  expect "portal GET $r -> 200" bash -c "[[ '$CODE' == 200 ]] && grep -q 'portal-title' '$OUT' && grep -q 'علی' '$OUT'"
done
req GET "/index.php?r=portal/finance"
expect "portal finance shows own receipts" has "portal/receipt"
req GET "/index.php?r=portal/receipt&id=$PAY1"
expect "portal: own receipt 200" bash -c "[[ '$CODE' == 200 ]] && grep -q 'رسید دریافت وجه' '$OUT'"
req GET "/index.php?r=portal/receipt&id=$A1PAY"
expect "portal IDOR: another athlete's receipt -> 404" test "$CODE" = 404
req GET "/index.php?r=portal/finance&id=$A1"
expect "portal ignores ?id= (always own data)" bash -c "! grep -q 'سارا' '$OUT'"
for r in "athletes/show&id=$A1" "athletes/show&id=$A0" "finance" "finance/receipt&id=$A1PAY" "athletes/photo&id=$A1" "dashboard" "search&q=$(enc سارا)&format=json"; do
  req GET "/index.php?r=$r"
  expect "athlete session cannot use staff route $r" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=auth/login ]]"
done
req GET "/index.php?r=portal"; T=$(csrf)
req POST "/index.php?r=finance/payment" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0" --data-urlencode "amount=1" --data-urlencode "method=cash"
expect "athlete session cannot POST a payment" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=auth/login ]]"
# Sibling with the same mobile activates with the invite code, then each logs in with the shared mobile.
rm -f "$JAR"; req GET "/index.php?r=portal/activate"; T=$(csrf)
req POST "/index.php?r=portal/activate" --data-urlencode "_csrf=$T" --data-urlencode "login=09121112233" --data-urlencode "code=WRONG-CODE" --data-urlencode "password=Sara@1234" --data-urlencode "password2=Sara@1234"
expect "portal: wrong invite code rejected" has 'flash-error'
T=$(csrf)
req POST "/index.php?r=portal/activate" --data-urlencode "_csrf=$T" --data-urlencode "login=۰۹۱۲۱۱۱۲۲۳۳" --data-urlencode "code=${CODE1,,}" --data-urlencode "password=Sara@1234" --data-urlencode "password2=Sara@1234"
expect "portal: invite code activates (case-insensitive) and signs in" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal ]]"
req GET "/index.php?r=portal"
expect "sibling sees her own name" bash -c "grep -q 'سلام سارا' '$OUT'"
rm -f "$JAR"; req GET "/index.php?r=portal/activate"; T=$(csrf)
req POST "/index.php?r=portal/activate" --data-urlencode "_csrf=$T" --data-urlencode "login=09121112233" --data-urlencode "code=$CODE1" --data-urlencode "password=Again@1234" --data-urlencode "password2=Again@1234"
expect "invite code is one-time" has 'flash-error'
portal_login "09121112233" "Athlete@123"
req GET "/index.php?r=portal"
expect "shared mobile + athlete A's password -> athlete A" bash -c "grep -q 'سلام علی' '$OUT'"
JAR="$SAVEJAR"
req GET "/index.php?r=athletes/show&id=$A0"; T=$(csrf)
req POST "/index.php?r=athletes/portal&id=$A0" --data-urlencode "_csrf=$T" --data-urlencode "do=disable"
JAR="$WORK/portal.txt"
req GET "/index.php?r=portal"
expect "disabling the account ends the athlete's session" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal/login ]]"
portal_login "0499370899" "Athlete@123"
expect "disabled account cannot sign in" has 'flash-error'
JAR="$SAVEJAR"

echo "== v3: CSV import / export"
printf '\xEF\xBB\xBFنام;نام خانوادگی;کد ملی;موبایل;تاریخ تولد;جنسیت\nرضا;واردشده;0012345679;09351112233;1385/03/15;آقا\nکد;نامعتبر;1234567890;;;\nتکراری;باشگاه;499370899;;;\nمینا;فایلی;0020000006;۰۹۳۵۱۱۱۲۲۴۴;;خانم\nمینا;دوباره;0020000006;;;\nبد;موبایل;;0912;;\n;بی‌نام;;;;\nتاریخ;بد;;;1405/13/01;\n' > "$WORK/import.csv"
req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=import/preview" -F "_csrf=$T" -F "csv=@$WORK/import.csv;type=text/csv"
expect "import preview renders" bash -c "[[ '$CODE' == 200 ]] && grep -q 'آماده ورود' '$OUT'"
expect "preview: 2 ok rows" grep -qF 'ثبت ۲ ورزشکار' "$OUT"
expect "preview flags invalid national code" has 'کد ملی نامعتبر است'
expect "preview flags existing national code (leading zero restored)" has 'قبلاً در باشگاه ثبت شده'
expect "preview flags duplicate inside the file" has 'تکراری در همین فایل'
expect "preview flags bad mobile / missing name / bad date" bash -c "grep -q 'موبایل نامعتبر' '$OUT' && grep -q 'نام و نام خانوادگی لازم' '$OUT' && grep -q 'تاریخ تولد نامعتبر' '$OUT'"
BEFORE=$(fq "SELECT COUNT(*) FROM {p}athletes")
TOKEN=$(grep -o 'name="token" value="[a-f0-9]*"' "$OUT" | sed 's/.*value="//; s/"//'); T=$(csrf)
req POST "/index.php?r=import/commit" --data-urlencode "_csrf=$T" --data-urlencode "token=$TOKEN"
expect "commit inserts only the 2 valid rows" test "$(fq "SELECT COUNT(*) FROM {p}athletes")" = "$((BEFORE + 2))"
expect "imported row normalised (Jalali birth, gender, Persian-digit mobile)" test "$(fq "SELECT CONCAT(birth_date,'|',gender,'|',(SELECT mobile FROM {p}athletes WHERE last_name='فایلی')) FROM {p}athletes WHERE last_name='واردشده'")" = "2006-06-05|male|09351112244"
req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=import/commit" --data-urlencode "_csrf=$T" --data-urlencode "token=$TOKEN"
expect "re-using a preview token does nothing" test "$(fq "SELECT COUNT(*) FROM {p}athletes")" = "$((BEFORE + 2))"
printf 'foo,bar\n1,2\n' > "$WORK/bad.csv"; req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=import/preview" -F "_csrf=$T" -F "csv=@$WORK/bad.csv;type=text/csv"
expect "CSV without name columns rejected" bash -c "[[ '$LOC' == *r=backup ]]"
curl -s -b "$JAR" -o "$WORK/ath.csv" "$BASE/index.php?r=export/athletes"
expect "athletes CSV export (BOM + Persian header + imported row)" bash -c "[[ \$(head -c3 '$WORK/ath.csv' | od -An -tx1 | tr -d ' \n') == efbbbf ]] && grep -q 'کد ملی' '$WORK/ath.csv' && grep -q 'واردشده' '$WORK/ath.csv'"
curl -s -b "$JAR" -D "$WORK/atth.txt" -o "$WORK/att.csv" "$BASE/index.php?r=export/attendance&from=1400/01/01&to=$TODAYJ"
expect "attendance CSV export" bash -c "grep -qi 'text/csv' '$WORK/atth.txt' && grep -q 'ثبت‌کننده' '$WORK/att.csv'"
curl -s -b "$JAR" -o "$WORK/tpl.csv" "$BASE/index.php?r=import/template"
expect "import template CSV" grep -q 'نام خانوادگی' "$WORK/tpl.csv"

echo "== v3: card QR, check-in, search, birthdays, audit"
req GET "/index.php?r=athletes/card&id=$A0"
expect "athlete card with inline SVG QR" bash -c "[[ '$CODE' == 200 ]] && grep -q 'class=\"qr\"' '$OUT'"
CK=$(grep -o 'class="checkin-link" href="[^"]*"' "$OUT" | sed 's/.*href="//; s/"$//; s#&amp;#\&#g; s#^https\?://[^/]*/club##')
req GET "$CK"
expect "QR link opens quick check-in" bash -c "[[ '$CODE' == 200 ]] && grep -q 'حضور سریع' '$OUT'"
req GET "/index.php?r=checkin&a=$A0&k=0000000000000000"
expect "check-in with a forged tag -> 404" test "$CODE" = 404
req GET "/index.php?r=search&q=$(enc ۰۴۹۹)&format=json"
expect "search JSON finds by Persian-digit national code" bash -c "grep -q '\"items\"' '$OUT' && grep -q 'علی' '$OUT'"
req GET "/index.php?r=search&q=$(enc آزمایشی)"
expect "search page finds the class" bash -c "grep -q 'کلاس آزمایشی' '$OUT'"
BDAY=$(php -r 'date_default_timezone_set("Asia/Tehran"); require "app/core/Jdate.php"; [$y,$m,$d]=Jdate::parts(date("Y-m-d")); if ($m==12 && $d==30) { $d=29; } printf("%04d/%02d/%02d", $y-12, $m, $d);')
req GET "/index.php?r=athletes/form"; T=$(csrf)
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=تولد" -F "last_name=امروزی" -F "birth_j=$BDAY" -F "is_active=1"
req GET "/index.php?r=dashboard"
expect "dashboard birthday list shows today's birthday" bash -c "grep -q 'تولدهای هفته' '$OUT' && grep -q 'تولد امروزی' '$OUT' && grep -q '۱۲ ساله' '$OUT'"
req GET "/index.php?r=audit&entity=payment"
expect "audit log filtered by entity" bash -c "[[ '$CODE' == 200 ]] && grep -q 'audit-payment' '$OUT'"
req GET "/index.php?r=audit&q=$(enc 'ثبت اشتباه')&from=1400/01/01"
expect "audit log text + date filter" has 'ثبت اشتباه بیمه'
curl -s -b "$JAR" -o "$WORK/audit.csv" "$BASE/index.php?r=audit/csv"
expect "audit CSV export" grep -q 'charge.void' "$WORK/audit.csv"

echo "== v3: backup / restore round-trip"
req GET "/index.php?r=backup"; T=$(csrf)
curl -s -b "$JAR" -c "$JAR" -D "$WORK/bkh.txt" -o "$WORK/backup.sql.gz" -X POST "$BASE/index.php?r=backup/download" --data-urlencode "_csrf=$T"
expect "backup download is gzip with the app header" bash -c "grep -qi 'attachment; filename=\"gym-backup-' '$WORK/bkh.txt' && [[ \$(head -c2 '$WORK/backup.sql.gz' | od -An -tx1 | tr -d ' \n') == 1f8b ]] && gunzip -c '$WORK/backup.sql.gz' | head -1 | grep -q '^-- gym-backup v1'"
expect "backup has one statement per line and the end marker" bash -c "gunzip -c '$WORK/backup.sql.gz' | tail -1 | grep -q '^-- end' && ! gunzip -c '$WORK/backup.sql.gz' | grep -v '^--' | grep -qv ';\$'"
ROWS_BEFORE=$(fq "SELECT CONCAT((SELECT COUNT(*) FROM {p}athletes),'|',(SELECT COUNT(*) FROM {p}payments),'|',(SELECT COUNT(*) FROM {p}charges),'|',(SELECT SUM(amount) FROM {p}payments),'|',(SELECT COUNT(*) FROM {p}athlete_accounts))")
req GET "/index.php?r=athletes/form"; T=$(csrf)
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=پس‌از" -F "last_name=پشتیبان" -F "is_active=1"
expect "data changed after the backup" test "$(fq "SELECT COUNT(*) FROM {p}athletes WHERE last_name='پشتیبان'")" = 1
printf 'DROP TABLE users;\n' | gzip > "$WORK/evil.sql.gz"
req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=backup/restore" -F "_csrf=$T" -F "file=@$WORK/evil.sql.gz" -F "confirm=بازیابی" -F "ack=1"
expect "foreign SQL file refused, nothing changed" bash -c "[[ '$LOC' == *r=backup ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql \"SELECT COUNT(*) FROM {p}athletes WHERE last_name='پشتیبان'\") == 1 ]]"
gunzip -c "$WORK/backup.sql.gz" | grep -v '^-- end' | gzip > "$WORK/trunc.sql.gz"; req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=backup/restore" -F "_csrf=$T" -F "file=@$WORK/trunc.sql.gz" -F "confirm=بازیابی" -F "ack=1"
req GET "/index.php?r=backup"
expect "truncated backup refused" has 'ناقص است'
req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=backup/restore" -F "_csrf=$T" -F "file=@$WORK/backup.sql.gz" -F "confirm=نه" -F "ack=1"
expect "restore needs the confirmation word" test "$(fq "SELECT COUNT(*) FROM {p}athletes WHERE last_name='پشتیبان'")" = 1
(gunzip -c "$WORK/backup.sql.gz" | sed '1a -- injected' ; printf "GRANT ALL ON *.* TO x;\n") > "$WORK/inj.sql"; req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=backup/restore" -F "_csrf=$T" -F "file=@$WORK/inj.sql" -F "confirm=بازیابی" -F "ack=1"
expect "backup with an extra non-app statement refused" test "$(fq "SELECT COUNT(*) FROM {p}athletes WHERE last_name='پشتیبان'")" = 1
req GET "/index.php?r=backup"; SENT="sentinel$(date +%s)"
fq "CREATE TABLE $SENT (id INT)" >/dev/null
(gunzip -c "$WORK/backup.sql.gz" | sed '$d'; printf "INSERT INTO \`${DB_PREFIX}settings\` (\`k\`,\`v\`) VALUES ('smuggle','1'); DROP TABLE $SENT;\n-- end\n") > "$WORK/smuggle.sql"
req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=backup/restore" -F "_csrf=$T" -F "file=@$WORK/smuggle.sql" -F "confirm=بازیابی" -F "ack=1"
expect "smuggled second statement on one line is never executed (multi-statements off)" test "$(fq "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='$SENT'")" = 1
expect "failed restore rolled back automatically" test "$(fq "SELECT COUNT(*) FROM {p}athletes WHERE last_name='پشتیبان'")" = 1
fq "DROP TABLE $SENT" >/dev/null
req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=backup/restore" -F "_csrf=$T" -F "file=@$WORK/backup.sql.gz" -F "confirm=بازیابی" -F "ack=1"
expect "restore signs the admin out" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=auth/login ]]"
expect "restored data == data at backup time" test "$(fq "SELECT CONCAT((SELECT COUNT(*) FROM {p}athletes),'|',(SELECT COUNT(*) FROM {p}payments),'|',(SELECT COUNT(*) FROM {p}charges),'|',(SELECT SUM(amount) FROM {p}payments),'|',(SELECT COUNT(*) FROM {p}athlete_accounts))")" = "$ROWS_BEFORE"
expect "row added after the backup is gone" test "$(fq "SELECT COUNT(*) FROM {p}athletes WHERE last_name='پشتیبان'")" = 0
expect "safety backup written before the restore" bash -c "ls '$APP/storage/backups/' | grep -q '^pre-restore-'"
login_as admin Admin@12345
expect "admin signs in again after restore" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"
req GET "/index.php?r=athletes/show&id=$A0&tab=finance"
expect "finance still consistent after restore" bash -c "[[ '$CODE' == 200 ]] && grep -q 'ledger-summary' '$OUT'"
expect "restore recorded in the audit log" test "$(fq "SELECT COUNT(*) FROM {p}activity_log WHERE action='backup.restore'")" = 1

echo "== v1 -> v3 upgrade (migration runner)"
V1P="up$(date +%s)_"
APP1="$DOC/old"; mkdir -p "$APP1" && unzip -q "$WORK/gym.zip" -d "$APP1"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V1P" >/dev/null || fail "seed v1 install"
cat > "$APP1/config/config.php" <<PHPCFG
<?php
return ['db' => ['host' => '$DB_HOST', 'port' => $DB_PORT, 'name' => '$DB_NAME', 'user' => '$DB_USER', 'pass' => '$DB_PASS', 'prefix' => '$V1P'],
  'app' => ['name' => 'باشگاه قدیمی', 'timezone' => 'Asia/Tehran', 'key' => 'test'], 'installed_at' => '2026-01-01 00:00:00', 'version' => '1.0.0'];
PHPCFG
echo "installed" > "$APP1/storage/install.lock"
OLDBASE="$BASE"; BASE="http://127.0.0.1:$PORT/old"; JAR="$WORK/up.txt"
q() { php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V1P" --sql "$1"; }
req GET "/index.php?r=auth/login"; T=$(csrf)
req POST "/index.php?r=auth/login" --data-urlencode "_csrf=$T" --data-urlencode "username=admin" --data-urlencode "password=Admin@12345"
req GET "/index.php?r=dashboard"
expect "v1 install: admin is sent to the upgrade screen" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=system/upgrade ]]"
req GET "/index.php?r=system/upgrade"
expect "upgrade screen shows pending version 1 -> 3" bash -c "[[ '$CODE' == 200 ]] && grep -q 'اجرای به‌روزرسانی' '$OUT'"
T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "one-click migration redirects to dashboard" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"
expect "schema_version = 3 after upgrade" test "$(q "SELECT v FROM {p}settings WHERE k='schema_version'")" = 3
req GET "/index.php?r=dashboard"
expect "dashboard works after upgrade" bash -c "[[ '$CODE' == 200 ]] && grep -q 'kpi-strip' '$OUT'"
expect "v1 data kept (athlete still listed)" bash -c "curl -s -b '$JAR' '$BASE/index.php?r=athletes' | grep -q 'مهدی قدیمی'"
expect "no back-dated tuition for pre-upgrade cycles" test "$(q "SELECT COUNT(*) FROM {p}charges")" = 0
# Idempotency: pretend the step never finished and run it again over the upgraded schema.
q "UPDATE {p}settings SET v='1' WHERE k='schema_version'" >/dev/null
req GET "/index.php?r=system/upgrade"; T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "re-running the migration is idempotent" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$V1P' --sql \"SELECT v FROM {p}settings WHERE k='schema_version'\") == 3 ]]"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$DB_PREFIX" --columns > "$WORK/schema-fresh.txt"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V1P" --columns > "$WORK/schema-upgraded.txt"
if diff -u "$WORK/schema-fresh.txt" "$WORK/schema-upgraded.txt" > "$WORK/schema.diff"; then pass "v1->v3 upgraded schema == fresh v3 schema ($(wc -l < "$WORK/schema-fresh.txt") columns+indexes)"; else fail "v1->v3 upgraded schema == fresh v3 schema"; head -30 "$WORK/schema.diff"; fi
BASE="$OLDBASE"; JAR="$MAINJAR"


echo "== v2 -> v3 upgrade with data"
V2P="uptwo$(date +%s)_"
APP2="$DOC/v2"; mkdir -p "$APP2" && unzip -q "$WORK/gym.zip" -d "$APP2"
php tests/fixtures/seed_v2.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V2P" >/dev/null || fail "seed v2 install"
cat > "$APP2/config/config.php" <<PHPCFG
<?php
return ['db' => ['host' => '$DB_HOST', 'port' => $DB_PORT, 'name' => '$DB_NAME', 'user' => '$DB_USER', 'pass' => '$DB_PASS', 'prefix' => '$V2P'],
  'app' => ['name' => 'باشگاه نسخه دو', 'timezone' => 'Asia/Tehran', 'key' => '$(php -r 'echo bin2hex(random_bytes(32));')'], 'installed_at' => '2026-06-01 00:00:00', 'version' => '2.0.0'];
PHPCFG
echo "installed" > "$APP2/storage/install.lock"
v2q() { php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V2P" --sql "$1"; }
BILL_BEFORE=$(v2q "SELECT v FROM {p}settings WHERE k='billing_start'")
OLDBASE="$BASE"; BASE="http://127.0.0.1:$PORT/v2"; SAVEJAR="$JAR"; JAR="$WORK/v2.txt"
req GET "/index.php?r=portal/login"
expect "portal answers 503 while the upgrade is pending" test "$CODE" = 503
login_as admin Admin@12345
req GET "/index.php?r=dashboard"
expect "v2 install: admin is sent to the upgrade screen" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=system/upgrade ]]"
req GET "/index.php?r=system/upgrade"; T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "v2 -> v3 migration ran" test "$(v2q "SELECT v FROM {p}settings WHERE k='schema_version'")" = 3
expect "v2 money data intact (payment, allocation, void charge, discount)" test "$(v2q "SELECT CONCAT((SELECT SUM(amount) FROM {p}payments),'|',(SELECT SUM(amount) FROM {p}payment_allocations),'|',(SELECT status FROM {p}charges WHERE kind='manual'),'|',(SELECT discount_pct FROM {p}enrollments))")" = "300000|300000|void|10"
expect "billing_start kept (no back-billing)" test "$(v2q "SELECT v FROM {p}settings WHERE k='billing_start'")" = "$BILL_BEFORE"
expect "SMS defaults to the log driver after upgrade" test "$(v2q "SELECT v FROM {p}settings WHERE k='sms_driver'")" = log
expect "old activity kept, new columns nullable" test "$(v2q "SELECT CONCAT(COUNT(*),'|',COALESCE(MAX(ip),'null')) FROM {p}activity_log WHERE action='payment.create'")" = "1|null"
req GET "/index.php?r=athletes/show&id=1&tab=finance"
expect "upgraded athlete finance: balance 330,000" bash -c "[[ '$CODE' == 200 ]] && grep -q '۳۳۰٬۰۰۰' '$OUT'"
for r in schedule sms backup audit "enrollments/edit&id=1"; do
  req GET "/index.php?r=$r"
  expect "upgraded install: GET $r -> 200" bash -c "[[ '$CODE' == 200 ]] && grep -q 'class=\"page-title\"' '$OUT'"
done
v2q "UPDATE {p}settings SET v='2' WHERE k='schema_version'" >/dev/null
req GET "/index.php?r=system/upgrade"; T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "re-running migration 003 is idempotent" test "$(v2q "SELECT v FROM {p}settings WHERE k='schema_version'")" = 3
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V2P" --columns > "$WORK/schema-up2.txt"
if diff -u "$WORK/schema-fresh.txt" "$WORK/schema-up2.txt" > "$WORK/schema2.diff"; then pass "v2->v3 upgraded schema == fresh v3 schema"; else fail "v2->v3 upgraded schema == fresh v3 schema"; head -30 "$WORK/schema2.diff"; fi
BASE="$OLDBASE"; JAR="$SAVEJAR"

echo "== PHP errors"
sleep 0.3
# The deliberately broken restore above logs its (expected) SQL error; anything else is a real problem.
ERRS=$(cat "$APP/storage/logs/php-error.log" "$WORK/php-server-errors.log" 2>/dev/null | grep -v 'restore failed: SQLSTATE\[42000\].*DROP TABLE sentinel'; grep -E 'PHP (Fatal|Parse|Warning|Notice|Deprecated)' "$WORK/server.log")
if [[ -n "$ERRS" ]]; then fail "no PHP errors/warnings logged"; echo "$ERRS" | head -40; else pass "no PHP errors/warnings logged"; fi
if grep -qE '(Fatal error|Warning:|Notice:|Deprecated:)' "$OUT"; then fail "no PHP error text in last page"; fi

echo
echo "$PASSES passed, $FAILS failed (PHP $(php -r 'echo PHP_VERSION;'), table prefix $DB_PREFIX)"
[[ $FAILS -eq 0 ]]
