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
php -d display_errors=1 -d log_errors=1 -d error_log="$WORK/php-server-errors.log" \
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

echo "== v1 -> v2 upgrade (migration runner)"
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
expect "upgrade screen shows pending version 1 -> 2" bash -c "[[ '$CODE' == 200 ]] && grep -q 'اجرای به‌روزرسانی' '$OUT'"
T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "one-click migration redirects to dashboard" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]]"
expect "schema_version = 2 after upgrade" test "$(q "SELECT v FROM {p}settings WHERE k='schema_version'")" = 2
req GET "/index.php?r=dashboard"
expect "dashboard works after upgrade" bash -c "[[ '$CODE' == 200 ]] && grep -q 'kpi-strip' '$OUT'"
expect "v1 data kept (athlete still listed)" bash -c "curl -s -b '$JAR' '$BASE/index.php?r=athletes' | grep -q 'مهدی قدیمی'"
expect "no back-dated tuition for pre-upgrade cycles" test "$(q "SELECT COUNT(*) FROM {p}charges")" = 0
# Idempotency: pretend the step never finished and run it again over the upgraded schema.
q "UPDATE {p}settings SET v='1' WHERE k='schema_version'" >/dev/null
req GET "/index.php?r=system/upgrade"; T=$(csrf)
req POST "/index.php?r=system/migrate" --data-urlencode "_csrf=$T"
expect "re-running the migration is idempotent" bash -c "[[ '$CODE' == 303 && '$LOC' == *r=dashboard ]] && [[ \$(php tests/fixtures/seed_v1.php '$DB_HOST' '$DB_PORT' '$DB_NAME' '$DB_USER' '$DB_PASS' '$V1P' --sql \"SELECT v FROM {p}settings WHERE k='schema_version'\") == 2 ]]"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$DB_PREFIX" --columns > "$WORK/schema-fresh.txt"
php tests/fixtures/seed_v1.php "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" "$DB_PASS" "$V1P" --columns > "$WORK/schema-upgraded.txt"
if diff -u "$WORK/schema-fresh.txt" "$WORK/schema-upgraded.txt" > "$WORK/schema.diff"; then pass "upgraded schema == fresh v2 schema ($(wc -l < "$WORK/schema-fresh.txt") columns+indexes)"; else fail "upgraded schema == fresh v2 schema"; head -30 "$WORK/schema.diff"; fi
BASE="$OLDBASE"; JAR="$MAINJAR"

echo "== PHP errors"
sleep 0.3
ERRS=$(cat "$APP/storage/logs/php-error.log" "$WORK/php-server-errors.log" 2>/dev/null; grep -E 'PHP (Fatal|Parse|Warning|Notice|Deprecated)' "$WORK/server.log")
if [[ -n "$ERRS" ]]; then fail "no PHP errors/warnings logged"; echo "$ERRS" | head -40; else pass "no PHP errors/warnings logged"; fi
if grep -qE '(Fatal error|Warning:|Notice:|Deprecated:)' "$OUT"; then fail "no PHP error text in last page"; fi

echo
echo "$PASSES passed, $FAILS failed (PHP $(php -r 'echo PHP_VERSION;'), table prefix $DB_PREFIX)"
[[ $FAILS -eq 0 ]]
