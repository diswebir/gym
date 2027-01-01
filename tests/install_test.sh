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
csrf() { grep -oE 'name="_csrf" value="[a-f0-9]*"|data-csrf="[a-f0-9]*"' "$OUT" | head -1 | sed -E 's/.*"([a-f0-9]*)"$/\1/'; }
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

FAKE_PORT=$((PORT + 1)); FAKE="http://127.0.0.1:$FAKE_PORT"; FAKE_PID=""
# start_server <force_log 0|1>: the app server. Every provider call (SMS, payment gateways) is rewritten
# to the local fake gateway (GYM_HTTP_FAKE_BASE), so no test can ever reach the real network.
start_server() {
  [[ -n "$SERVER_PID" ]] && { kill "$SERVER_PID" 2>/dev/null; wait "$SERVER_PID" 2>/dev/null; }
  GYM_SMS_FORCE_LOG=$1 GYM_HTTP_FAKE_BASE="$FAKE" php -d display_errors=1 -d log_errors=1 -d error_log="$WORK/php-server-errors.log" \
    -S 127.0.0.1:$PORT -t "$DOC" >> "$WORK/server.log" 2>&1 &
  SERVER_PID=$!
  for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/install/" && break; sleep 0.1; done
}
cleanup() { [[ -n "$SERVER_PID" ]] && kill "$SERVER_PID" 2>/dev/null; [[ -n "$FAKE_PID" ]] && kill "$FAKE_PID" 2>/dev/null; [[ "${KEEP:-0}" == 1 ]] || rm -rf "$WORK"; }

echo "== Start php -S (+ fake payment/SMS gateway)"
FAKE_STATE="$WORK/fake.json" php -S 127.0.0.1:$FAKE_PORT tests/fixtures/fake_gateway.php > "$WORK/fake.log" 2>&1 &
FAKE_PID=$!
start_server 1
for _ in $(seq 1 30); do curl -s -o /dev/null "$FAKE/__state" && break; sleep 0.1; done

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
expect "step 3 admin mobile field is required + tel keypad" bash -c "grep -q 'name=\"mobile\" type=\"tel\"' '$OUT' && grep -q 'inputmode=\"tel\"[^>]*required' '$OUT'"
req POST "/install/?step=3" --data-urlencode "_csrf=$T" --data-urlencode "site_name=باشگاه آزمایشی" --data-urlencode "timezone=Asia/Tehran" \
  --data-urlencode "full_name=مدیر آزمایشی" --data-urlencode "username=admin" --data-urlencode "password=Admin@12345" --data-urlencode "password2=Admin@12345"
expect "step 3 without admin mobile is rejected" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل الزامی است' '$OUT'"
T=$(csrf)
req POST "/install/?step=3" --data-urlencode "_csrf=$T" --data-urlencode "site_name=باشگاه آزمایشی" --data-urlencode "timezone=Asia/Tehran" \
  --data-urlencode "full_name=مدیر آزمایشی" --data-urlencode "mobile=+۹۸ ۹۱۲ ۰۰۰ ۱۱۱۱" --data-urlencode "username=admin" --data-urlencode "password=Admin@12345" --data-urlencode "password2=Admin@12345"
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
req POST "/index.php?r=users/save" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مدیر دوم" --data-urlencode "username=admin2" --data-urlencode "mobile=09120003333" \
  --data-urlencode "password=Admin2@12345" --data-urlencode "password2=Admin2@12345" --data-urlencode "is_active=1"
expect "second admin created" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=users ]]"
req GET "/index.php?r=users"; T=$(csrf)
req POST "/index.php?r=users/toggle&id=1" --data-urlencode "_csrf=$T"
req GET "/index.php?r=users"
expect "admin cannot deactivate own account" has 'نمی‌توانید حساب خودتان'

echo "== v2: coach has no finance access"
req GET "/index.php?r=coaches/form"; T=$(csrf)
req POST "/index.php?r=coaches/save" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مربی آزمایشی" --data-urlencode "is_active=1" --data-urlencode "mobile=0098 912 000 2222" \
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
printf '\xEF\xBB\xBFنام;نام خانوادگی;کد ملی;موبایل;تاریخ تولد;جنسیت\nرضا;واردشده;0012345679;09351112233;1385/03/15;آقا\nکد;نامعتبر;1234567890;;;\nتکراری;باشگاه;499370899;09351110000;;\nمینا;فایلی;0020000006;۰۹۳۵۱۱۱۲۲۴۴;;خانم\nمینا;دوباره;0020000006;09351110001;;\nبد;موبایل;;0912;;\n;بی‌نام;;;;\nتاریخ;بد;;09351110002;1405/13/01;\nبی;شماره;;;;\n' > "$WORK/import.csv"
req GET "/index.php?r=backup"; T=$(csrf)
req POST "/index.php?r=import/preview" -F "_csrf=$T" -F "csv=@$WORK/import.csv;type=text/csv"
expect "import preview renders" bash -c "[[ '$CODE' == 200 ]] && grep -q 'آماده ورود' '$OUT'"
expect "preview: 2 ok rows" grep -qF 'ثبت ۲ ورزشکار' "$OUT"
expect "preview flags invalid national code" has 'کد ملی نامعتبر است'
expect "preview flags existing national code (leading zero restored)" has 'قبلاً در باشگاه ثبت شده'
expect "preview flags duplicate inside the file" has 'تکراری در همین فایل'
expect "preview flags bad mobile / missing name / bad date" bash -c "grep -q 'موبایل نامعتبر' '$OUT' && grep -q 'نام و نام خانوادگی لازم' '$OUT' && grep -q 'تاریخ تولد نامعتبر' '$OUT'"
expect "preview rejects a row without mobile (Persian error)" has 'موبایل لازم است'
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
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=تولد" -F "last_name=امروزی" -F "mobile=09120004401" -F "birth_j=$BDAY" -F "is_active=1"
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
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=پس‌از" -F "last_name=پشتیبان" -F "mobile=09120004402" -F "is_active=1"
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

# ============================================================================ v4
JSONH=(-H "Accept: application/json")
jget() { php -r '$j = json_decode((string)file_get_contents("php://stdin"), true); $v = $j; foreach (explode(".", $argv[1]) as $k) { $v = is_array($v) && array_key_exists($k, $v) ? $v[$k] : null; } echo is_bool($v) ? ($v ? "true" : "false") : (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)$v);' -- "$1"; }
export -f jget
fake_mode() { curl -s -o /dev/null -X POST "$FAKE/__mode" -d "mode=$1"; }
fake_verifies() { curl -s "$FAKE/__state" | jget verify_calls; }
# follow the gateway: POST portal/pay -> StartPay (fake) -> our callback URL
pay_start() { # [extra curl args...] -> sets STARTPAY, TXID
  req GET "/index.php?r=portal/pay"; T=$(csrf)
  req POST "/index.php?r=portal/pay" --data-urlencode "_csrf=$T" "$@"
  STARTPAY="$LOC"; TXID=$(fq "SELECT MAX(id) FROM {p}gateway_transactions")
}
pay_return() { # -> sets CBURL (callback URL the gateway redirected to), then requests it with the athlete session
  CBURL=$(curl -s -o /dev/null -w '%{redirect_url}' "$STARTPAY")
  req GET "${CBURL#$BASE}"
}
login_as admin Admin@12345
MAINJAR="$JAR"

echo "== v4: settings — public base URL"
req GET "/index.php?r=settings"; T=$(csrf)
expect "settings shows public base URL field with detected default" bash -c "grep -q 'name=\"public_base_url\"' '$OUT' && grep -q '127.0.0.1:$PORT/club/' '$OUT'"
BJ=$(grep -o 'name="billing_j"[^>]*value="[^"]*"' "$OUT" | sed 's/.*value="//; s/"//')
req POST "/index.php?r=settings/save" --data-urlencode "_csrf=$T" --data-urlencode "currency=toman" --data-urlencode "billing_j=$BJ" --data-urlencode "public_base_url=javascript:alert(1)"
expect "invalid public base URL rejected" bash -c "grep -q 'field-error' '$OUT' && [[ \"\$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql \"SELECT COALESCE(MAX(v),'') FROM {p}settings WHERE k='public_base_url'\")\" == '' ]]"
T=$(csrf)
req POST "/index.php?r=settings/save" --data-urlencode "_csrf=$T" --data-urlencode "currency=toman" --data-urlencode "billing_j=$BJ" --data-urlencode "public_base_url=HTTPS://Club.Example.ir/gym/index.php"
expect "public base URL normalised and saved" test "$(fq "SELECT v FROM {p}settings WHERE k='public_base_url'")" = "https://club.example.ir/gym/"
req GET "/index.php?r=athletes/card&id=$A0"
expect "card QR link uses the pinned public address" grep -q 'href="https://club.example.ir/gym/index.php?r=checkin' "$OUT"
req GET "/index.php?r=settings"; T=$(csrf)
req POST "/index.php?r=settings/save" --data-urlencode "_csrf=$T" --data-urlencode "currency=toman" --data-urlencode "billing_j=$BJ" --data-urlencode "public_base_url="
expect "public base URL cleared -> auto-detect again" test "$(fq "SELECT v FROM {p}settings WHERE k='public_base_url'")" = ""

echo "== v4: plans & session packs"
req GET "/index.php?r=plans"
expect "plans page (empty state)" bash -c "[[ '$CODE' == 200 ]] && grep -q 'هنوز اشتراکی تعریف نشده' '$OUT'"
req GET "/index.php?r=plans/form"; T=$(csrf)
req POST "/index.php?r=plans/save" --data-urlencode "_csrf=$T" --data-urlencode "title=بسته نامعتبر" --data-urlencode "kind=sessions" --data-urlencode "duration_days=30" --data-urlencode "sessions=0" --data-urlencode "price=100000" --data-urlencode "is_active=1"
expect "session pack without sessions rejected" has 'تعداد جلسه بین'
T=$(csrf)
req POST "/index.php?r=plans/save" --data-urlencode "_csrf=$T" --data-urlencode "title=بسته ۳ جلسه‌ای" --data-urlencode "kind=sessions" --data-urlencode "duration_days=۶۰" --data-urlencode "sessions=۳" --data-urlencode "price=۳۰۰٬۰۰۰" --data-urlencode "is_active=1"
req GET "/index.php?r=plans/form"; T=$(csrf)
req POST "/index.php?r=plans/save" --data-urlencode "_csrf=$T" --data-urlencode "title=باشگاه ماهانه" --data-urlencode "kind=time" --data-urlencode "duration_days=30" --data-urlencode "price=900000" --data-urlencode "is_active=1"
PACK=$(fq "SELECT id FROM {p}plans WHERE kind='sessions'"); MONTHLY=$(fq "SELECT id FROM {p}plans WHERE kind='time'")
expect "two plans saved (pack: 3 sessions / 60 days / 300,000)" test "$(fq "SELECT CONCAT(sessions,'|',duration_days,'|',price) FROM {p}plans WHERE id=$PACK")" = "3|60|300000"
req GET "/index.php?r=athletes/show&id=$A1&tab=plans"
expect "athlete plans tab renders sell form" bash -c "[[ '$CODE' == 200 ]] && grep -q 'plans/sell' '$OUT' && grep -q 'data-menu' '$OUT'"
T=$(csrf)
req POST "/index.php?r=plans/sell" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "plan_id=$PACK" --data-urlencode "discount=400000"
expect "discount above the plan price rejected" test "$(fq "SELECT COUNT(*) FROM {p}memberships")" = 0
req GET "/index.php?r=athletes/show&id=$A1&tab=plans"; T=$(csrf)
req POST "/index.php?r=plans/sell" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "plan_id=$PACK" --data-urlencode "discount=۵۰٬۰۰۰"
MEM=$(fq "SELECT MAX(id) FROM {p}memberships")
expect "pack sold: membership snapshot (3 sessions, 60 days)" test "$(fq "SELECT CONCAT(kind,'|',sessions_total,'|',sessions_used,'|',DATEDIFF(end_date,start_date)+1) FROM {p}memberships WHERE id=$MEM")" = "sessions|3|0|60"
expect "plan charge issued (kind plan, 300,000 - 50,000)" test "$(fq "SELECT CONCAT(kind,'|',amount,'|',discount,'|',due_date) FROM {p}charges WHERE membership_id=$MEM")" = "plan|300000|50000|$TODAY_SQL"
expect "ledger re-allocated after the sale (allocated = min(paid, billed))" test "$(fq "SELECT (SELECT COALESCE(SUM(al.amount),0) FROM {p}payment_allocations al JOIN {p}payments p ON p.id=al.payment_id WHERE p.athlete_id=$A1) = LEAST((SELECT COALESCE(SUM(amount),0) FROM {p}payments WHERE athlete_id=$A1 AND status='ok'), (SELECT COALESCE(SUM(amount-discount),0) FROM {p}charges WHERE athlete_id=$A1 AND status='open'))")" = 1
req GET "/index.php?r=athletes/form"; T=$(csrf)
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=مهمان" -F "last_name=اشتراکی" -F "mobile=09120004403" -F "is_active=1"
AG=$(echo "$LOC" | grep -o 'id=[0-9]*' | grep -o '[0-9]*')
req GET "/index.php?r=athletes/show&id=$AG&tab=plans"; T=$(csrf)
req POST "/index.php?r=plans/sell" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$AG" --data-urlencode "plan_id=$MONTHLY"
MEM0=$(fq "SELECT MAX(id) FROM {p}memberships WHERE athlete_id=$AG")
req GET "/index.php?r=athletes/show&id=$AG&tab=plans"; T=$(csrf)
req POST "/index.php?r=plans/cancel&id=$MEM0" --data-urlencode "_csrf=$T" --data-urlencode "reason="
expect "cancel without a reason refused" test "$(fq "SELECT status FROM {p}memberships WHERE id=$MEM0")" = active
req GET "/index.php?r=athletes/show&id=$AG&tab=plans"; T=$(csrf)
req POST "/index.php?r=plans/cancel&id=$MEM0" --data-urlencode "_csrf=$T" --data-urlencode "reason=انصراف" --data-urlencode "void_charge=1"
expect "cancel membership voids its unpaid charge" test "$(fq "SELECT CONCAT(m.status,'|',c.status) FROM {p}memberships m JOIN {p}charges c ON c.membership_id=m.id WHERE m.id=$MEM0")" = "cancelled|void"

echo "== v4: kiosk check-in"
req GET "/index.php?r=classes/form"; T=$(csrf)
req POST "/index.php?r=classes/save" --data-urlencode "_csrf=$T" --data-urlencode "title=کلاس همه‌روزه" --data-urlencode "sport_id=$SPORT_ID" \
  --data-urlencode "days[]=0" --data-urlencode "days[]=1" --data-urlencode "days[]=2" --data-urlencode "days[]=3" --data-urlencode "days[]=4" --data-urlencode "days[]=5" --data-urlencode "days[]=6" \
  --data-urlencode "start_time=23:00" --data-urlencode "end_time=23:59" --data-urlencode "capacity=5" --data-urlencode "fee=50000" --data-urlencode "fee_period=session" --data-urlencode "is_active=1"
DAILY=$(echo "$LOC" | grep -o 'id=[0-9]*' | grep -o '[0-9]*')
req GET "/index.php?r=enrollments"; T=$(csrf)
req POST "/index.php?r=enrollments/save" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "class_id=$DAILY"
req GET "/index.php?r=kiosk"
expect "kiosk page: 200, camera allowed on this page only" bash -c "[[ '$CODE' == 200 ]] && grep -qi '^permissions-policy: camera=(self)' '$WORK/h.txt' && grep -q 'data-kiosk' '$OUT'"
req GET "/index.php?r=dashboard"
expect "other pages keep camera disabled" grep -qi '^permissions-policy: camera=()' "$WORK/h.txt"
req GET "/index.php?r=kiosk"; T=$(csrf)
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "q=۰۹۱۲۱۱۱۲۲۳۳"
expect "kiosk: shared mobile -> choose between siblings" bash -c "[[ \$(jget choices < '$OUT') == *'سارا'* && \$(jget choices < '$OUT') == *'علی'* ]]"
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "q=1234"
expect "kiosk: bad identifier -> 422" test "$CODE" = 422
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "id=$A1"
expect "kiosk card: pack with 3 sessions, today's class, debt warning" bash -c "[[ \$(jget card.memberships.0.remaining < '$OUT') == 3 && \$(jget card.classes.0.id < '$OUT') == $DAILY && \$(jget card.default_membership < '$OUT') == $MEM && \$(jget html < '$OUT') == *kcard* ]]"
req GET "/index.php?r=athletes/card&id=$A0"
QR=$(grep -o 'class="checkin-link" href="[^"]*"' "$OUT" | sed 's/.*href="//; s/"$//; s#&amp;#\&#g')
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "qr=$QR"
expect "kiosk: card QR identifies the athlete" test "$(jget card.athlete.id < "$OUT")" = "$A0"
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "qr=${QR%k=*}k=0000000000000000"
expect "kiosk: forged QR tag -> 404" test "$CODE" = 404
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "qr=https://evil.example/?r=checkin&a=$A0"
expect "kiosk: foreign QR -> 404" test "$CODE" = 404
req POST "/index.php?r=kiosk/checkin" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "membership_id=$MEM" --data-urlencode "class_id=$DAILY" --data-urlencode "method=qr"
expect "check-in: session deducted, attendance present" bash -c "[[ \$(jget ok < '$OUT') == true && \$(jget remaining < '$OUT') == 2 ]]"
expect "check-in row + attendance + per-session charge" test "$(fq "SELECT CONCAT((SELECT sessions_used FROM {p}memberships WHERE id=$MEM),'|',(SELECT status FROM {p}attendance WHERE athlete_id=$A1 AND class_id=$DAILY AND session_date='$TODAY_SQL'),'|',(SELECT COUNT(*) FROM {p}charges WHERE athlete_id=$A1 AND class_id=$DAILY AND status='open'),'|',(SELECT method FROM {p}checkins ORDER BY id DESC LIMIT 1))")" = "1|present|1|qr"
req POST "/index.php?r=kiosk/checkin" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "membership_id=$MEM" --data-urlencode "class_id=$DAILY"
expect "same check-in again today -> 409 duplicate, nothing deducted" bash -c "[[ '$CODE' == 409 && \$(jget status < '$OUT') == duplicate ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT sessions_used FROM {p}memberships WHERE id=$MEM') == 1 ]]"
for i in 2 3; do
  req POST "/index.php?r=kiosk/checkin" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "membership_id=$MEM" --data-urlencode "force=1"
done
expect "forced second/third check-in use up the pack" test "$(fq "SELECT sessions_used FROM {p}memberships WHERE id=$MEM")" = 3
req POST "/index.php?r=kiosk/checkin" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "membership_id=$MEM" --data-urlencode "force=1"
expect "used-up pack cannot be deducted again (never below zero)" bash -c "[[ '$CODE' == 422 ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT sessions_used FROM {p}memberships WHERE id=$MEM') == 3 ]]"
req POST "/index.php?r=kiosk/checkin" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A0"
expect "check-in with nothing chosen is refused" bash -c "[[ '$CODE' == 422 && \$(jget status < '$OUT') == nothing ]]"
LASTCK=$(fq "SELECT MAX(id) FROM {p}checkins WHERE deducted=1")
req GET "/index.php?r=kiosk/today"; T=$(csrf)
expect "admin sees today's check-ins" bash -c "[[ '$CODE' == 200 ]] && grep -q 'سارا' '$OUT'"
req POST "/index.php?r=kiosk/void" --data-urlencode "_csrf=$T" --data-urlencode "id=$LASTCK"
expect "voiding a check-in gives the session back" test "$(fq "SELECT CONCAT((SELECT status FROM {p}checkins WHERE id=$LASTCK),'|',(SELECT sessions_used FROM {p}memberships WHERE id=$MEM))")" = "void|2"
req GET "/index.php?r=kiosk&q=0499370899"
expect "kiosk works without JavaScript (server-rendered card)" bash -c "[[ '$CODE' == 200 ]] && grep -q 'class=\"kcard' '$OUT' && grep -q 'kiosk/checkin' '$OUT'"
# coach scope: coach1 has no classes -> the athletes are not theirs
JAR="$CJAR"
req GET "/index.php?r=kiosk"; T=$(csrf)
expect "coach opens the kiosk" test "$CODE" = 200
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "id=$A1"
expect "coach kiosk: athlete outside their classes -> 404" test "$CODE" = 404
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "q=09121112233"
expect "coach kiosk: shared mobile resolves only to the coach's own athlete" test "$(jget card.athlete.id < "$OUT")" = "$A0"
req POST "/index.php?r=kiosk/lookup" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "id=$A0"
expect "coach kiosk: card for own athlete shows the debt warning read-only (ADR-008)" bash -c "[[ '$CODE' == 200 && \$(jget card.debt < '$OUT') != '' ]]"
req POST "/index.php?r=kiosk/checkin" "${JSONH[@]}" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "membership_id=$MEM" --data-urlencode "force=1"
expect "coach kiosk: check-in for someone else's athlete -> 403" bash -c "[[ '$CODE' == 403 ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT sessions_used FROM {p}memberships WHERE id=$MEM') == 2 ]]"
JAR="$MAINJAR"

echo "== v4: online payment (fake ZarinPal / Zibal)"
JAR="$WORK/portal.txt"
portal_login "09121112233" "Sara@1234"
expect "athlete signs in (shared mobile + own password)" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal ]]"
req GET "/index.php?r=portal/pay"
expect "portal pay: disabled until the admin enables a gateway" has 'پرداخت آنلاین فعال نیست'
T=$(csrf)
req POST "/index.php?r=portal/pay" --data-urlencode "_csrf=$T" --data-urlencode "mode=all"
expect "POST portal/pay refused while disabled" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal/finance ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}gateway_transactions') == 0 ]]"
JAR="$MAINJAR"
req GET "/index.php?r=settings"; T=$(csrf)
req POST "/index.php?r=settings/payment" --data-urlencode "_csrf=$T" --data-urlencode "gateway=zarinpal" --data-urlencode "merchant=not-a-uuid"
expect "malformed ZarinPal merchant id rejected" test "$(fq "SELECT v FROM {p}settings WHERE k='pay_gateway'")" = none
req GET "/index.php?r=settings"; T=$(csrf)
req POST "/index.php?r=settings/payment" --data-urlencode "_csrf=$T" --data-urlencode "gateway=zarinpal" --data-urlencode "sandbox=1" --data-urlencode "merchant=1a2b3c4d-1111-4222-8333-123456789abc"
expect "gateway enabled (sandbox), merchant id stored encrypted" bash -c "[[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql \"SELECT CONCAT(v, '|', (SELECT LEFT(v,3) FROM {p}settings WHERE k='pay_merchant')) FROM {p}settings WHERE k='pay_gateway'\") =~ ^zarinpal\|(s1|o1):$ ]]"
req GET "/index.php?r=settings"
expect "merchant id never rendered back" bash -c "! grep -q '1a2b3c4d-1111' '$OUT'"
JAR="$WORK/portal.txt"
BAL1=$(fq "SELECT (SELECT COALESCE(SUM(amount-discount),0) FROM {p}charges WHERE athlete_id=$A1 AND status='open') - (SELECT COALESCE(SUM(amount),0) FROM {p}payments WHERE athlete_id=$A1 AND status='ok')")
req GET "/index.php?r=portal/pay"
expect "pay page: CSP allows the form to go to the gateway only" bash -c "[[ '$CODE' == 200 ]] && grep -i '^content-security-policy' '$WORK/h.txt' | grep -q \"form-action 'self' $FAKE\""
OTHER=$(fq "SELECT MIN(id) FROM {p}charges WHERE athlete_id=$A0 AND status='open'")
pay_start --data-urlencode "mode=charges" --data-urlencode "charges[]=$OTHER" --data-urlencode "amount=1000"
expect "paying another athlete's charge is impossible (no transaction, amount from the browser ignored)" bash -c "[[ '$LOC' == *r=portal/pay ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}gateway_transactions') == 0 ]]"
fake_mode ok
pay_start --data-urlencode "mode=all" --data-urlencode "amount=1000"
expect "start: redirect to the gateway StartPay page, tx pending with the server amount" bash -c "[[ '$STARTPAY' == $FAKE/sandbox.zarinpal.com/pg/StartPay/A* ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT CONCAT(status,\"|\",amount) FROM {p}gateway_transactions WHERE id=$TXID') == \"pending|$BAL1\" ]]"
expect "gateway got Rial = Toman x 10, IRR, our callback URL" bash -c "curl -s '$FAKE/__state' | grep -Eq '\"amount\": ?$((BAL1 * 10))' && curl -s '$FAKE/__state' | grep -q 'r=pay/callback'"
pay_return
expect "callback: success page" bash -c "[[ '$CODE' == 200 ]] && grep -q 'پرداخت موفق بود' '$OUT'"
expect "payment recorded once: method online, gateway ref, linked to tx" test "$(fq "SELECT CONCAT(p.method,'|',p.amount,'|',p.reference=t.ref_id,'|',t.status) FROM {p}gateway_transactions t JOIN {p}payments p ON p.id=t.payment_id WHERE t.id=$TXID")" = "online|$BAL1|1|paid"
expect "allocated FIFO like a manual payment: balance now 0" test "$(fq "SELECT (SELECT COALESCE(SUM(amount-discount),0) FROM {p}charges WHERE athlete_id=$A1 AND status='open') - (SELECT COALESCE(SUM(amount),0) FROM {p}payments WHERE athlete_id=$A1 AND status='ok')")" = 0
VC=$(fake_verifies); PCOUNT=$(fq "SELECT COUNT(*) FROM {p}payments")
req GET "${CBURL#$BASE}"
expect "replayed callback: same result, no second payment, no second verify" bash -c "grep -q 'پرداخت موفق بود' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}payments') == $PCOUNT && \$(curl -s '$FAKE/__state' | php -r 'echo json_decode(stream_get_contents(STDIN), true)[\"verify_calls\"];') == $VC ]]"
PAYID=$(fq "SELECT payment_id FROM {p}gateway_transactions WHERE id=$TXID")
req GET "/index.php?r=portal/receipt&id=$PAYID"
expect "athlete's receipt shows online method + tracking number" bash -c "[[ '$CODE' == 200 ]] && grep -q 'درگاه آنلاین' '$OUT'"
# new debt for the failure cases
JAR="$MAINJAR"; req GET "/index.php?r=athletes/show&id=$A1&tab=plans"; T=$(csrf)
req POST "/index.php?r=plans/sell" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "plan_id=$MONTHLY"
JAR="$WORK/portal.txt"
pay_start --data-urlencode "mode=all"
TAMP="${STARTPAY##*/}"
CB=$(curl -s -o /dev/null -w '%{redirect_url}' "$STARTPAY")
req GET "$(echo "${CB#$BASE}" | sed 's/Authority=[A-Za-z0-9]*/Authority=A000000000000000000000000000000FORGED/')"
expect "tampered authority: rejected, tx stays pending, no verify" bash -c "grep -q 'مطابقت ندارد' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT status FROM {p}gateway_transactions WHERE id=$TXID') == pending ]]"
req GET "$(echo "${CB#$BASE}" | sed 's/&k=[a-f0-9]*/\&k=00000000000000000000000000000000/')"
expect "wrong callback token: transaction not found" has 'تراکنش معتبر نیست'
fq "UPDATE {p}gateway_transactions SET amount = amount + 1000 WHERE id=$TXID" >/dev/null
req GET "${CB#$BASE}"
expect "amount mismatch at verify (ZarinPal -50): failed, no payment" bash -c "[[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT CONCAT(status,\"|\",COALESCE(payment_id,0),\"|\",gateway_code) FROM {p}gateway_transactions WHERE id=$TXID') == 'failed|0|-50' ]]"
fake_mode cancel
pay_start --data-urlencode "mode=all"; pay_return
expect "cancelled at the gateway (Status=NOK): cancelled, no payment" bash -c "grep -q 'پرداخت تکمیل نشد' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT CONCAT(status,\"|\",COALESCE(payment_id,0)) FROM {p}gateway_transactions WHERE id=$TXID') == 'cancelled|0' ]]"
fake_mode fail_verify
pay_start --data-urlencode "mode=all"; pay_return
expect "verify declined (-51): failed" test "$(fq "SELECT status FROM {p}gateway_transactions WHERE id=$TXID")" = failed
fake_mode ok
pay_start --data-urlencode "mode=all"
ABANDON=$TXID
expect "abandoned tab: tx pending" test "$(fq "SELECT status FROM {p}gateway_transactions WHERE id=$ABANDON")" = pending
curl -s -o /dev/null "$STARTPAY"   # paid at the gateway, but the athlete never came back
JAR="$MAINJAR"
req GET "/index.php?r=pay/transactions"; T=$(csrf)
expect "admin transaction log lists statuses" bash -c "[[ '$CODE' == 200 ]] && grep -q 'ناموفق' '$OUT' && grep -q 'لغو شده' '$OUT' && grep -q 'بررسی دوباره' '$OUT'"
req POST "/index.php?r=pay/recheck" --data-urlencode "_csrf=$T" --data-urlencode "id=$ABANDON"
expect "admin re-check (reconciliation) records the abandoned payment" test "$(fq "SELECT CONCAT(t.status,'|',p.method) FROM {p}gateway_transactions t JOIN {p}payments p ON p.id=t.payment_id WHERE t.id=$ABANDON")" = "paid|online"
req GET "/index.php?r=pay/transactions"; T=$(csrf)
req POST "/index.php?r=pay/recheck" --data-urlencode "_csrf=$T" --data-urlencode "id=$ABANDON"
expect "re-check of a paid tx is a no-op" test "$(fq "SELECT COUNT(*) FROM {p}payments WHERE id IN (SELECT payment_id FROM {p}gateway_transactions WHERE id=$ABANDON)")" = 1
expect "admin notified of the online payment" test "$(fq "SELECT COUNT(*) FROM {p}notifications WHERE kind='payment' AND dedupe_key='pay:$ABANDON'")" -ge 1
# Zibal driver
req GET "/index.php?r=settings"; T=$(csrf)
req POST "/index.php?r=settings/payment" --data-urlencode "_csrf=$T" --data-urlencode "gateway=zibal" --data-urlencode "sandbox=1"
req GET "/index.php?r=athletes/show&id=$A1&tab=plans"; T=$(csrf)
req POST "/index.php?r=plans/sell" --data-urlencode "_csrf=$T" --data-urlencode "athlete_id=$A1" --data-urlencode "plan_id=$PACK"
JAR="$WORK/portal.txt"
fake_mode mismatch
pay_start --data-urlencode "mode=all"; pay_return
expect "Zibal: verified amount differs -> failed, no payment" bash -c "[[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT CONCAT(gateway,\"|\",status,\"|\",COALESCE(payment_id,0)) FROM {p}gateway_transactions WHERE id=$TXID') == 'zibal|failed|0' ]]"
expect "Zibal sandbox uses the test merchant" bash -c "curl -s '$FAKE/__state' | grep -Eq '\"merchant\": ?\"zibal\"'"
fake_mode ok
pay_start --data-urlencode "mode=charges" --data-urlencode "charges[]=$(fq "SELECT MAX(id) FROM {p}charges WHERE athlete_id=$A1 AND status='open'")"
ZQ=$(fq "SELECT amount FROM {p}gateway_transactions WHERE id=$TXID")
pay_return
expect "Zibal: success, choosing the newest charge pays every older one too (FIFO)" bash -c "grep -q 'پرداخت موفق بود' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT CONCAT(status,\"|\",amount) FROM {p}gateway_transactions WHERE id=$TXID') == 'paid|$ZQ' ]]"
req GET "${CBURL#$BASE}"
expect "Zibal replay: still one payment" test "$(fq "SELECT COUNT(*) FROM {p}gateway_transactions WHERE payment_id IS NOT NULL")" = 3
req GET "/index.php?r=pay/transactions"
expect "athlete session cannot open the admin transaction log" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=auth/login ]]"
JAR="$CJAR"
for r in pay/transactions plans "plans/form" analytics "analytics/csv&type=payroll" "analytics/statement&coach=1" kiosk/today notifications; do
  req GET "/index.php?r=$r"
  if [[ "$r" == notifications ]]; then expect "coach GET $r -> 200 (own notifications)" test "$CODE" = 200; else expect "coach GET $r -> 403" test "$CODE" = 403; fi
done
req GET "/index.php?r=dashboard"; T=$(csrf)
for r in pay/recheck plans/sell plans/cancel kiosk/void settings/payment; do
  req POST "/index.php?r=$r" --data-urlencode "_csrf=$T" --data-urlencode "id=1"
  expect "coach POST $r -> 403" test "$CODE" = 403
done
JAR="$MAINJAR"

echo "== v4: athlete password reset by SMS code"
JAR="$WORK/portal.txt"; rm -f "$JAR"
req GET "/index.php?r=portal/forgot"
expect "log-only SMS: reset page says to contact the club" bash -c "[[ '$CODE' == 200 ]] && grep -q 'با باشگاه تماس بگیرید' '$OUT' && ! grep -q 'name=\"code\"' '$OUT'"
req GET "/index.php?r=portal/login"
expect "portal login links to password reset" has 'portal/forgot'
start_server 0
JAR="$MAINJAR"
req GET "/index.php?r=sms"; T=$(csrf)
req POST "/index.php?r=sms/settings" --data-urlencode "_csrf=$T" --data-urlencode "driver=kavenegar" --data-urlencode "api_key=TESTKEY123" --data-urlencode "sender=10004346" --data-urlencode "interval=7"
req GET "/index.php?r=athletes/show&id=$A0"; T=$(csrf)
req POST "/index.php?r=athletes/portal&id=$A0" --data-urlencode "_csrf=$T" --data-urlencode "do=password" --data-urlencode "password=Athlete@123" --data-urlencode "password2=Athlete@123"
JAR="$WORK/portal.txt"; rm -f "$JAR"
req GET "/index.php?r=portal/forgot"; T=$(csrf)
req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=send" --data-urlencode "login=۰۴۹۹۳۷۰۸۹۹"
INFO_KNOWN=$(grep -o 'flash-info" role="status">[^<]*' "$OUT" | sed 's/.*>//')
OTP=$(curl -s "$FAKE/__sms" | php -r '$m = json_decode(stream_get_contents(STDIN), true); $last = end($m); preg_match("/\d{6}/", $last["text"] ?? "", $x); echo $x[0] ?? "";')
expect "reset code sent by SMS (6 digits) and the form asks for it" bash -c "[[ '$OTP' =~ ^[0-9]{6}$ ]] && grep -q 'name=\"code\"' '$OUT'"
expect "code stored as HMAC only, masked in the SMS log" test "$(fq "SELECT CONCAT(LENGTH(r.code_hash),'|',(SELECT body LIKE '%******%' FROM {p}sms_log WHERE kind='otp' ORDER BY id DESC LIMIT 1),'|',(SELECT COUNT(*) FROM {p}sms_log WHERE body LIKE '%$OTP%')) FROM {p}password_resets r ORDER BY r.id DESC LIMIT 1")" = "64|1|0"
T=$(csrf)
req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=send" --data-urlencode "login=0499370899"
expect "second request within a minute -> wait (no new code)" bash -c "grep -q 'یک دقیقه صبر کنید' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}password_resets') == 1 ]]"
T=$(csrf)
req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=reset" --data-urlencode "code=$OTP" --data-urlencode "password=short" --data-urlencode "password2=short"
expect "weak new password refused (code not spent)" bash -c "grep -q 'حداقل ۸ کاراکتر' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}password_resets WHERE used_at IS NULL') == 1 ]]"
for i in 1 2 3 4 5; do
  T=$(csrf); req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=reset" --data-urlencode "code=00000$i" --data-urlencode "password=Reset@2027" --data-urlencode "password2=Reset@2027"
done
T=$(csrf); req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=reset" --data-urlencode "code=$OTP" --data-urlencode "password=Reset@2027" --data-urlencode "password2=Reset@2027"
expect "5 wrong codes burn the code (even the right one fails after)" bash -c "grep -q 'کد درست نیست' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}password_resets WHERE used_at IS NULL') == 0 ]]"
fq "UPDATE {p}login_attempts SET attempted_at = attempted_at - INTERVAL 2 MINUTE WHERE username LIKE 'r:%'" >/dev/null
T=$(csrf); req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=resend"
OTP2=$(curl -s "$FAKE/__sms" | php -r '$m = json_decode(stream_get_contents(STDIN), true); $last = end($m); preg_match("/\d{6}/", $last["text"] ?? "", $x); echo $x[0] ?? "";')
fq "UPDATE {p}password_resets SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE used_at IS NULL" >/dev/null
T=$(csrf); req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=reset" --data-urlencode "code=$OTP2" --data-urlencode "password=Reset@2027" --data-urlencode "password2=Reset@2027"
expect "expired code refused" has 'کد درست نیست'
fq "UPDATE {p}login_attempts SET attempted_at = attempted_at - INTERVAL 2 MINUTE WHERE username LIKE 'r:%'" >/dev/null
T=$(csrf); req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=resend"
OTP3=$(curl -s "$FAKE/__sms" | php -r '$m = json_decode(stream_get_contents(STDIN), true); $last = end($m); preg_match("/\d{6}/", $last["text"] ?? "", $x); echo $x[0] ?? "";')
T=$(csrf); req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=reset" --data-urlencode "code=$OTP3" --data-urlencode "password=Reset@2027" --data-urlencode "password2=Reset@2027"
expect "right code + strong password: reset and signed in" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal ]]"
portal_login "0499370899" "Reset@2027"
expect "new password works" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal ]]"
rm -f "$JAR"; req GET "/index.php?r=portal/forgot"; T=$(csrf)
fq "UPDATE {p}login_attempts SET attempted_at = attempted_at - INTERVAL 2 MINUTE WHERE username LIKE 'r:%'" >/dev/null
req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=send" --data-urlencode "login=0012345679"
expect "unknown identifier: same answer as a known one (no enumeration)" bash -c "grep -q 'flash-info' '$OUT' && [[ \"\$(grep -o 'flash-info\" role=\"status\">[^<]*' '$OUT' | sed 's/.*>//')\" == \"$INFO_KNOWN\" ]]"
NRESET=$(fq "SELECT COUNT(*) FROM {p}password_resets")
rm -f "$JAR"; req GET "/index.php?r=portal/forgot"; T=$(csrf)
req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=send" --data-urlencode "login=09121112233"
expect "shared mobile: no code issued, SMS says to use the national code" bash -c "[[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}password_resets') == $NRESET ]] && curl -s '$FAKE/__sms' | grep -q 'کد ملی'"
fq "UPDATE {p}login_attempts SET attempted_at = attempted_at - INTERVAL 2 MINUTE WHERE username LIKE 'r:%'" >/dev/null
for i in 1 2 3; do
  rm -f "$JAR"; req GET "/index.php?r=portal/forgot"; T=$(csrf)
  req POST "/index.php?r=portal/forgot" --data-urlencode "_csrf=$T" --data-urlencode "action=send" --data-urlencode "login=0012345679"
  fq "UPDATE {p}login_attempts SET attempted_at = attempted_at - INTERVAL 2 MINUTE WHERE username LIKE 'r:%'" >/dev/null
done
expect "more than 3 requests an hour for one identifier -> 429" test "$CODE" = 429
portal_login "0499370899" "Reset@2027"
expect "reset throttling never locks normal sign-in" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal ]]"
JAR="$WORK/staff-after-otp.txt"; login_as admin Admin@12345
expect "... nor staff sign-in from the same IP" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"
start_server 1
JAR="$MAINJAR"

echo "== v4: notifications, analytics, payroll, PWA"
fq "DELETE FROM {p}settings WHERE k='notify_daily_on'" >/dev/null
login_as admin Admin@12345; MAINJAR="$JAR"
req GET "/index.php?r=dashboard"
expect "bell shows unread count" bash -c "grep -q 'data-bell-count' '$OUT' && ! grep -q 'data-bell-count hidden' '$OUT'"
expect "daily pass: birthday + expiring-plan + overdue notifications" test "$(fq "SELECT GROUP_CONCAT(DISTINCT kind ORDER BY kind) FROM {p}notifications WHERE kind IN ('birthday','plan','payment') AND user_id=1")" = "birthday,payment,plan"
echo "     notifications: $(fq "SELECT GROUP_CONCAT(CONCAT(kind,':',dedupe_key)) FROM {p}notifications WHERE user_id=1")"
req GET "/index.php?r=notifications"; T=$(csrf)
expect "notification center lists them" bash -c "[[ '$CODE' == 200 ]] && grep -q 'پرداخت آنلاین' '$OUT' && grep -q 'تولد' '$OUT'"
NID=$(fq "SELECT MIN(id) FROM {p}notifications WHERE user_id=1")
JAR="$CJAR"; req GET "/index.php?r=notifications"; T2=$(csrf)
req POST "/index.php?r=notifications/read" --data-urlencode "_csrf=$T2" --data-urlencode "id=$NID"
expect "a coach cannot mark the admin's notification read" test "$(fq "SELECT read_at IS NULL FROM {p}notifications WHERE id=$NID")" = 1
JAR="$MAINJAR"
req POST "/index.php?r=notifications/read" --data-urlencode "_csrf=$T" --data-urlencode "id=$NID" --data-urlencode "go=1"
expect "opening a notification marks it read and follows its link" bash -c "[[ '$CODE' == 303 && '$LOC' == *index.php?r=* ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT read_at IS NOT NULL FROM {p}notifications WHERE id=$NID') == 1 ]]"
req GET "/index.php?r=notifications"; T=$(csrf)
req POST "/index.php?r=notifications/read" "${JSONH[@]}" --data-urlencode "_csrf=$T"
expect "mark all read -> unread 0 (JSON)" test "$(jget unread < "$OUT")" = 0
req GET "/index.php?r=notifications/count"
expect "bell count endpoint (JSON, no-store)" bash -c "[[ \$(jget unread < '$OUT') == 0 ]] && grep -qi '^cache-control: private, no-store' '$WORK/h.txt'"
for t in attendance members revenue payroll; do
  req GET "/index.php?r=analytics&tab=$t"
  expect "analytics $t -> 200" bash -c "[[ '$CODE' == 200 ]] && grep -q 'class=\"page-title\"' '$OUT'"
done
req GET "/index.php?r=analytics&tab=revenue"
expect "revenue splits plans vs classes (plan revenue present)" bash -c "grep -q 'اشتراک' '$OUT' && grep -q 'بسته ۳ جلسه‌ای' '$OUT'"
for t in attendance coaches members revenue payroll; do
  curl -s -b "$JAR" -D "$WORK/csvh.txt" -o "$WORK/an.csv" "$BASE/index.php?r=analytics/csv&type=$t"
  expect "analytics CSV $t" bash -c "grep -qi 'text/csv' '$WORK/csvh.txt' && [[ \$(wc -l < '$WORK/an.csv') -ge 1 ]]"
done
CID=$(fq "SELECT id FROM {p}coaches LIMIT 1")
req GET "/index.php?r=coaches/form&id=$CID"; T=$(csrf)
req POST "/index.php?r=coaches/save&id=$CID" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مربی آزمایشی" --data-urlencode "is_active=1" --data-urlencode "pay_mode=percent" --data-urlencode "pay_rate=150" \
  --data-urlencode "username=coach1" --data-urlencode "login_active=1"
expect "payroll: percent over 100 rejected" test "$(fq "SELECT pay_mode FROM {p}coaches WHERE id=$CID")" = none
T=$(csrf)
req POST "/index.php?r=coaches/save&id=$CID" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مربی آزمایشی" --data-urlencode "is_active=1" --data-urlencode "mobile=09120002222" --data-urlencode "pay_mode=session" --data-urlencode "pay_rate=۲۰۰٬۰۰۰" \
  --data-urlencode "username=coach1" --data-urlencode "login_active=1"
expect "payroll: per-session rate saved" test "$(fq "SELECT CONCAT(pay_mode,'|',pay_rate) FROM {p}coaches WHERE id=$CID")" = "session|200000"
fq "UPDATE {p}classes SET coach_id=$CID WHERE id=$DAILY" >/dev/null
req GET "/index.php?r=analytics&tab=payroll"
expect "payroll: 1 session held x 200,000" bash -c "grep -q '۲۰۰٬۰۰۰' '$OUT'"
req GET "/index.php?r=analytics/statement&coach=$CID"
expect "printable monthly payroll statement" bash -c "[[ '$CODE' == 200 ]] && grep -q 'صورت‌حساب حق‌الزحمه' '$OUT' && grep -q 'کلاس همه‌روزه' '$OUT'"
req GET "/index.php?r=analytics/statement&coach=999999"
expect "statement for unknown coach -> 404" test "$CODE" = 404
req GET "/index.php?r=pwa/manifest&app=staff"
expect "PWA manifest (staff): JSON, standalone, 192+512+maskable icons" bash -c "grep -qi '^content-type: application/manifest+json' '$WORK/h.txt' && [[ \$(jget display < '$OUT') == standalone && \$(jget icons.2.purpose < '$OUT') == maskable && \$(jget start_url < '$OUT') == *r=dashboard* ]]"
rm -f "$WORK/anon.txt"; curl -s -o "$WORK/pm.json" "$BASE/index.php?r=pwa/manifest&app=portal"
expect "PWA manifest (portal) served without a session" bash -c "[[ \$(jget start_url < '$WORK/pm.json') == *r=portal* && \$(jget scope < '$WORK/pm.json') == ./ ]]"
curl -s -D "$WORK/swh.txt" -o "$WORK/sw.js" "$BASE/sw.js"
expect "service worker served from the app root, caches the shell only" bash -c "grep -qi 'javascript' '$WORK/swh.txt' && grep -q 'offline.html' '$WORK/sw.js' && grep -q \"mode === 'navigate'\" '$WORK/sw.js'"
for f in offline.html assets/img/icon-192.png assets/img/icon-512.png assets/img/icon-maskable-512.png assets/js/vendor/jsQR.js assets/js/kiosk.js; do
  expect "static $f -> 200" test "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/$f")" = 200
done
req GET "/index.php?r=dashboard"
expect "staff pages link the manifest and register the SW" bash -c "grep -q 'rel=\"manifest\"' '$OUT' && grep -q 'data-sw=' '$OUT'"
rm -f "$WORK/anon.txt"
for r in kiosk plans analytics pay/transactions notifications "kiosk/lookup"; do
  CODE=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/index.php?r=$r"); LOC=$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/index.php?r=$r")
  expect "anonymous GET $r -> sign-in" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=auth/login ]]"
done
CODE=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/index.php?r=portal/pay"); LOC=$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/index.php?r=portal/pay")
expect "anonymous GET portal/pay -> portal sign-in" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal/login ]]"
expect "backup includes the v4 tables" bash -c "php -r 'require \"app/core/Backup.php\"; echo implode(\",\", Backup::TABLES);' | grep -q 'memberships,charges' && php -r 'require \"app/core/Backup.php\"; echo implode(\",\", Backup::TABLES);' | grep -q 'gateway_transactions'"


echo "== 4.1: mobile required for admins, coaches and athletes"
SAVEJAR="$JAR"; JAR="$WORK/m41.txt"; login_as admin Admin@12345
expect "installer stored the admin mobile normalised (+98, Persian digits)" test "$(fq "SELECT mobile FROM {p}users WHERE username='admin'")" = 09120001111
expect "coach login account takes the coach's mobile (0098 form normalised)" test "$(fq "SELECT mobile FROM {p}users WHERE username='coach1'")" = 09120002222
NATH=$(fq "SELECT COUNT(*) FROM {p}athletes")
req GET "/index.php?r=athletes/form"; T=$(csrf)
expect "athlete form: mobile required with tel keypad" bash -c "grep -q 'id=\"mobile\" name=\"mobile\" type=\"tel\" inputmode=\"tel\"[^>]*required' '$OUT'"
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=بی" -F "last_name=موبایل" -F "is_active=1"
expect "athlete without mobile rejected (Persian error, nothing saved)" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل الزامی است' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT COUNT(*) FROM {p}athletes') == $NATH ]]"
T=$(csrf)
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=بی" -F "last_name=موبایل" -F "mobile=0912123" -F "is_active=1"
expect "athlete with a malformed mobile rejected" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل الزامی است' '$OUT'"
T=$(csrf)
req POST "/index.php?r=athletes/save" -F "_csrf=$T" -F "first_name=خواهر" -F "last_name=محمدی" -F "mobile=٠٩١٢١١١٢٢٣٣" -F "is_active=1"
expect "siblings may share a mobile (Arabic digits normalised)" bash -c "[[ '$CODE' == 303 ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql \"SELECT COUNT(*) FROM {p}athletes WHERE mobile='09121112233'\") == 3 ]]"
ADM2=$(fq "SELECT id FROM {p}users WHERE username='admin2'")
req GET "/index.php?r=users/form&id=$ADM2"; T=$(csrf)
expect "admin form shows the stored mobile" has 'value="09120003333"'
req POST "/index.php?r=users/save&id=$ADM2" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مدیر دوم" --data-urlencode "username=admin2" --data-urlencode "mobile=" --data-urlencode "is_active=1"
expect "admin without mobile rejected" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل الزامی است' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT mobile FROM {p}users WHERE id=$ADM2') == 09120003333 ]]"
req GET "/index.php?r=coaches/form&id=$CID"; T=$(csrf)
req POST "/index.php?r=coaches/save&id=$CID" --data-urlencode "_csrf=$T" --data-urlencode "full_name=مربی آزمایشی" --data-urlencode "is_active=1" --data-urlencode "username=coach1" --data-urlencode "login_active=1"
expect "coach without mobile rejected" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل الزامی است' '$OUT' && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT mobile FROM {p}coaches WHERE id=$CID') == 09120002222 ]]"
# Legacy staff (no mobile, e.g. after an upgrade): sent to the account page until they add one.
fq "UPDATE {p}users SET mobile=NULL WHERE username IN ('admin2','coach1')" >/dev/null
JAR="$WORK/m41b.txt"; login_as admin2 Admin2@12345
expect "legacy admin signs in" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"
req GET "/index.php?r=dashboard"
expect "legacy admin without mobile -> account page" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=account ]]"
req GET "/index.php?r=athletes"
expect "... from any staff page" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=account ]]"
req GET "/index.php?r=notifications/count" "${JSONH[@]}"
expect "JSON calls are not redirected" test "$CODE" = 200
req GET "/index.php?r=account"
expect "account page: Persian notice + mobile form" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل خود را در همین صفحه ثبت کنید' '$OUT' && grep -q 'id=\"mobile-form\"' '$OUT'"
T=$(csrf)
req POST "/index.php?r=account" --data-urlencode "_csrf=$T" --data-urlencode "mobile=12345"
expect "account: invalid mobile rejected" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل الزامی است' '$OUT'"
T=$(csrf)
req POST "/index.php?r=account" --data-urlencode "_csrf=$T" --data-urlencode "mobile=۰۹۱۲ ۰۰۰ ۳۳۳۳"
expect "account: mobile saved (normalised)" bash -c "[[ '$CODE' == 303 ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT mobile FROM {p}users WHERE id=$ADM2') == 09120003333 ]]"
req GET "/index.php?r=dashboard"
expect "after adding a mobile the admin reaches the dashboard" test "$CODE" = 200
JAR="$WORK/m41c.txt"; login_as coach1 Coach@12345
req GET "/index.php?r=classes"
expect "legacy coach without mobile -> account page" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=account ]]"
req GET "/index.php?r=account"; T=$(csrf)
req POST "/index.php?r=account" --data-urlencode "_csrf=$T" --data-urlencode "mobile=09120002223"
expect "coach's own mobile saved on the login and the coach profile" test "$(fq "SELECT CONCAT(u.mobile,'|',c.mobile) FROM {p}users u JOIN {p}coaches c ON c.id=u.coach_id WHERE u.username='coach1'")" = "09120002223|09120002223"
req GET "/index.php?r=classes"
expect "coach reaches classes after adding a mobile" test "$CODE" = 200
# Legacy athletes without mobile: flagged in the list and counted on the admin dashboard.
fq "UPDATE {p}athletes SET mobile=NULL WHERE id=$AG" >/dev/null
JAR="$WORK/m41.txt"
req GET "/index.php?r=dashboard"
expect "admin dashboard counts active athletes without mobile" bash -c "grep -q 'data-nomobile=\"1\"' '$OUT' && grep -q 'status=nomobile' '$OUT'"
req GET "/index.php?r=athletes&status=nomobile"
expect "athletes filter «بدون موبایل» lists only them" bash -c "[[ '$CODE' == 200 ]] && grep -q 'اشتراکی' '$OUT' && grep -q 'badge-warn\">بدون موبایل' '$OUT' && ! grep -q 'امروزی' '$OUT'"
# Athlete portal: a legacy athlete adds a mobile once.
req GET "/index.php?r=athletes/show&id=$A0"; T=$(csrf)
req POST "/index.php?r=athletes/portal&id=$A0" --data-urlencode "_csrf=$T" --data-urlencode "do=password" --data-urlencode "password=Mobile@4100" --data-urlencode "password2=Mobile@4100"
fq "UPDATE {p}athletes SET mobile=NULL WHERE id=$A0" >/dev/null
JAR="$WORK/m41p.txt"; portal_login "0499370899" "Mobile@4100"
req GET "/index.php?r=portal"
expect "portal home reminds a legacy athlete to add a mobile" has 'شماره موبایل شما ثبت نشده است'
req GET "/index.php?r=portal/password"; T=$(csrf)
expect "portal account page shows the mobile form" has 'id="mobile-form"'
req POST "/index.php?r=portal/password" --data-urlencode "_csrf=$T" --data-urlencode "mobile=0912"
expect "portal: invalid mobile rejected" bash -c "[[ '$CODE' == 200 ]] && grep -q 'شماره موبایل الزامی است' '$OUT'"
T=$(csrf)
req POST "/index.php?r=portal/password" --data-urlencode "_csrf=$T" --data-urlencode "mobile=۰۹۱۲۱۱۱۲۲۳۳"
expect "portal: mobile saved (shared sibling number allowed)" bash -c "[[ '$CODE' == 303 ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$DB_PREFIX' --sql 'SELECT mobile FROM {p}athletes WHERE id=$A0') == 09121112233 ]]"
req GET "/index.php?r=portal/password"; T=$(csrf)
expect "portal: form gone once a mobile exists" bash -c "! grep -q 'id=\"mobile-form\"' '$OUT'"
req POST "/index.php?r=portal/password" --data-urlencode "_csrf=$T" --data-urlencode "mobile=09129999999"
expect "portal: an existing mobile cannot be changed by the athlete" test "$(fq "SELECT mobile FROM {p}athletes WHERE id=$A0")" = 09121112233
JAR="$SAVEJAR"


LATEST=$(php -r 'require "app/core/Migrator.php"; echo Migrator::LATEST;')
# upgraded_add_mobile: an upgraded admin has no mobile yet -> sent to the account page, adds one.
upgraded_add_mobile() {
  req GET "/index.php?r=dashboard"
  expect "$1: upgraded admin without mobile -> account page" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=account ]]"
  req GET "/index.php?r=account"; T=$(csrf)
  req POST "/index.php?r=account" --data-urlencode "_csrf=$T" --data-urlencode "mobile=09120009999"
  expect "$1: admin adds a mobile on the account page" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=account ]]"
}
echo "== v1 -> v4 upgrade (migration runner)"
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
expect "upgrade screen shows pending version 1 -> 4" bash -c "[[ '$CODE' == 200 ]] && grep -q 'اجرای به‌روزرسانی' '$OUT'"
T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "one-click migration redirects to dashboard" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"
expect "schema_version = $LATEST after upgrade" test "$(q "SELECT v FROM {p}settings WHERE k='schema_version'")" = "$LATEST"
upgraded_add_mobile v1
req GET "/index.php?r=dashboard"
expect "dashboard works after upgrade" bash -c "[[ '$CODE' == 200 ]] && grep -q 'kpi-strip' '$OUT'"
expect "v1 data kept (athlete still listed)" bash -c "curl -s -b '$JAR' '$BASE/index.php?r=athletes' | grep -q 'مهدی قدیمی'"
expect "no back-dated tuition for pre-upgrade cycles" test "$(q "SELECT COUNT(*) FROM {p}charges")" = 0
# Idempotency: pretend the step never finished and run it again over the upgraded schema.
q "UPDATE {p}settings SET v='1' WHERE k='schema_version'" >/dev/null
req GET "/index.php?r=system/upgrade"; T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "re-running the migration is idempotent" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$V1P' --sql \"SELECT v FROM {p}settings WHERE k='schema_version'\") == $LATEST ]]"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$DB_PREFIX" --columns > "$WORK/schema-fresh.txt"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V1P" --columns > "$WORK/schema-upgraded.txt"
if diff -u "$WORK/schema-fresh.txt" "$WORK/schema-upgraded.txt" > "$WORK/schema.diff"; then pass "v1->v4 upgraded schema == fresh v4 schema ($(wc -l < "$WORK/schema-fresh.txt") columns+indexes)"; else fail "v1->v4 upgraded schema == fresh v4 schema"; head -30 "$WORK/schema.diff"; fi
BASE="$OLDBASE"; JAR="$MAINJAR"


echo "== v2 -> v4 upgrade with data"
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
expect "v2 -> v4 migrations ran" test "$(v2q "SELECT v FROM {p}settings WHERE k='schema_version'")" = "$LATEST"
upgraded_add_mobile v2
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
expect "re-running migrations 003+004 is idempotent" test "$(v2q "SELECT v FROM {p}settings WHERE k='schema_version'")" = "$LATEST"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V2P" --columns > "$WORK/schema-up2.txt"
if diff -u "$WORK/schema-fresh.txt" "$WORK/schema-up2.txt" > "$WORK/schema2.diff"; then pass "v2->v4 upgraded schema == fresh v4 schema"; else fail "v2->v4 upgraded schema == fresh v4 schema"; head -30 "$WORK/schema2.diff"; fi
BASE="$OLDBASE"; JAR="$SAVEJAR"

echo "== v3 -> v4 upgrade with data"
V3P="upthree$(date +%s)_"
APP3="$DOC/v3"; mkdir -p "$APP3" && unzip -q "$WORK/gym.zip" -d "$APP3"
php tests/fixtures/seed_v3.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V3P" >/dev/null || fail "seed v3 install"
cat > "$APP3/config/config.php" <<PHPCFG
<?php
return ['db' => ['host' => '$DB_HOST', 'port' => $DB_PORT, 'name' => '$DB_NAME', 'user' => '$DB_USER', 'pass' => '$DB_PASS', 'prefix' => '$V3P'],
  'app' => ['name' => 'باشگاه نسخه سه', 'timezone' => 'Asia/Tehran', 'key' => '$(php -r 'echo bin2hex(random_bytes(32));')'], 'installed_at' => '2026-10-01 00:00:00', 'version' => '3.0.0'];
PHPCFG
echo "installed" > "$APP3/storage/install.lock"
v3q() { php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V3P" --sql "$1"; }
MONEY_BEFORE=$(v3q "SELECT CONCAT((SELECT SUM(amount) FROM {p}payments),'|',(SELECT SUM(amount) FROM {p}payment_allocations),'|',(SELECT COUNT(*) FROM {p}charges),'|',(SELECT COUNT(*) FROM {p}sms_log),'|',(SELECT COUNT(*) FROM {p}session_cancellations))")
OLDBASE="$BASE"; BASE="http://127.0.0.1:$PORT/v3"; SAVEJAR="$JAR"; JAR="$WORK/v3.txt"
req GET "/index.php?r=portal/login"
expect "v3 portal answers 503 while the upgrade is pending" test "$CODE" = 503
req GET "/index.php?r=pay/callback&t=1&k=x"
expect "payment callback answers 503 (retry later) while the upgrade is pending" test "$CODE" = 503
login_as admin Admin@12345
req GET "/index.php?r=dashboard"
expect "v3 install: admin is sent to the upgrade screen" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=system/upgrade ]]"
req GET "/index.php?r=system/upgrade"; T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "v3 -> v4 migration ran" test "$(v3q "SELECT v FROM {p}settings WHERE k='schema_version'")" = "$LATEST"
upgraded_add_mobile v3
expect "v3 coach login takes the coach profile's mobile (migration backfill)" test "$(v3q "SELECT mobile FROM {p}users WHERE username='coach3'")" = 09123334455
expect "v3 money, SMS log and holidays intact" test "$(v3q "SELECT CONCAT((SELECT SUM(amount) FROM {p}payments),'|',(SELECT SUM(amount) FROM {p}payment_allocations),'|',(SELECT COUNT(*) FROM {p}charges),'|',(SELECT COUNT(*) FROM {p}sms_log),'|',(SELECT COUNT(*) FROM {p}session_cancellations))")" = "$MONEY_BEFORE"
expect "online payment off + sandbox on after upgrade; coach pay defaults to none" test "$(v3q "SELECT CONCAT((SELECT v FROM {p}settings WHERE k='pay_gateway'),'|',(SELECT v FROM {p}settings WHERE k='pay_sandbox'),'|',(SELECT GROUP_CONCAT(DISTINCT pay_mode) FROM {p}coaches))")" = "none|1|none"
expect "payments.method accepts online, charges.kind accepts plan" bash -c "[[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$V3P' --sql \"SELECT CONCAT(LOCATE('online', column_type) > 0) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='${V3P}payments' AND column_name='method'\") == 1 ]]"
for r in dashboard plans kiosk analytics "analytics&tab=payroll" pay/transactions notifications settings "athletes/show&id=1" "athletes/show&id=1&tab=plans"; do
  req GET "/index.php?r=$r"
  expect "upgraded v3 install: GET $r -> 200" bash -c "[[ '$CODE' == 200 ]] && grep -q 'class=\"page-title\"\\|data-kiosk' '$OUT'"
done
portal_login "0499370899" "Athlete@123"
expect "v3 athlete account still signs in after the upgrade" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=portal ]]"
req GET "/index.php?r=portal"
expect "upgraded portal home renders" bash -c "[[ '$CODE' == 200 ]] && grep -q 'portal-title' '$OUT'"
login_as admin Admin@12345
v3q "UPDATE {p}settings SET v='3' WHERE k='schema_version'" >/dev/null
req GET "/index.php?r=system/upgrade"; T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "re-running migration 004 is idempotent" test "$(v3q "SELECT v FROM {p}settings WHERE k='schema_version'")" = "$LATEST"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V3P" --columns > "$WORK/schema-up3.txt"
if diff -u "$WORK/schema-fresh.txt" "$WORK/schema-up3.txt" > "$WORK/schema3.diff"; then pass "v3->v4 upgraded schema == fresh v4 schema"; else fail "v3->v4 upgraded schema == fresh v4 schema"; head -30 "$WORK/schema3.diff"; fi
FK3=$(php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V3P" --sql "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND constraint_name LIKE '${V3P//_/\\_}%'")
FKF=$(php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$DB_PREFIX" --sql "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND constraint_name LIKE '${DB_PREFIX//_/\\_}%'")
expect "v3->v4: same number of foreign keys as a fresh install ($FKF)" test "$FK3" = "$FKF"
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
