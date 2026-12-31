#!/usr/bin/env bash
# End-to-end smoke test for the installer and the main gym management flows.
# Runs against a temporary copy so local config/config.php and databases are untouched.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
CURL_BIN="${CURL_BIN:-curl}"
PORT="${TEST_PORT:-18080}"
TMP="$(mktemp -d)"
SERVER_PID=""
COOKIES="$TMP/cookies.txt"
PAGE="$TMP/page.html"
RESPONSE="$TMP/response.html"
HEADERS="$TMP/headers.txt"
BASE="http://127.0.0.1:$PORT/index.php"
TOKEN=""

cleanup() {
    if [[ -n "$SERVER_PID" ]]; then
        kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi
    rm -rf "$TMP"
}
trap cleanup EXIT

fail() {
    echo "FAIL: $*" >&2
    if [[ -f "$TMP/server.log" ]]; then
        echo "--- server log ---" >&2
        tail -40 "$TMP/server.log" >&2 || true
    fi
    exit 1
}

assert_contains() {
    local file="$1"
    local text="$2"
    grep -Fq "$text" "$file" || fail "Expected '$text' in $file"
}

get_page() {
    local query="$1"
    "$CURL_BIN" -fsS -c "$COOKIES" -b "$COOKIES" \
        "$BASE?r=$query" -o "$PAGE" || fail "GET $query failed"
    TOKEN="$(grep -o 'name="_token" value="[^"]*"' "$PAGE" | head -1 | cut -d '"' -f4 || true)"
}

post_form() {
    local query="$1"
    shift
    local args=()
    for arg in "$@"; do
        args+=(--data-urlencode "$arg")
    done
    "$CURL_BIN" -fsS -c "$COOKIES" -b "$COOKIES" -X POST \
        "$BASE?r=$query" "${args[@]}" -o "$RESPONSE" -D "$HEADERS" \
        || fail "POST $query failed"
}

post_with_token() {
    local query="$1"
    shift
    [[ -n "$TOKEN" ]] || fail "No CSRF token available for $query"
    post_form "$query" "_token=$TOKEN" "$@"
}

db_value() {
    "$PHP_BIN" -r '$pdo = new PDO("sqlite:" . $argv[1]); $stmt = $pdo->query($argv[2]); echo $stmt->fetchColumn();' \
        "$TMP/storage/test.sqlite" "$1"
}

# Prepare an isolated installation.
cp -R "$ROOT/app" "$ROOT/config" "$ROOT/public" "$ROOT/storage" "$TMP/"
rm -f "$TMP/config/config.php"
find "$TMP/storage" -maxdepth 1 -type f \( -name '*.sqlite' -o -name '*.sqlite-*' -o -name '*.db' -o -name '*.log' \) -delete

"$PHP_BIN" -S "127.0.0.1:$PORT" -t "$TMP/public" >"$TMP/server.log" 2>&1 &
SERVER_PID=$!

ready=0
for _ in $(seq 1 60); do
    if "$CURL_BIN" -fsS -c "$COOKIES" -b "$COOKIES" "$BASE?r=install&step=1" -o "$PAGE" 2>/dev/null; then
        ready=1
        break
    fi
    sleep 0.25
done
[[ "$ready" == "1" ]] || fail "PHP test server did not start on port $PORT"

# Installer: requirements -> SQLite -> administrator -> completion.
TOKEN="$(grep -o 'name="_token" value="[^"]*"' "$PAGE" | head -1 | cut -d '"' -f4)"
post_with_token 'install&step=1' install_action=requirements_next
get_page 'install&step=2'
post_with_token 'install&step=2' install_action=database_save driver=sqlite sqlite_path=storage/test.sqlite
get_page 'install&step=3'
assert_contains "$PAGE" 'حساب مدیر و نام باشگاه'
post_with_token 'install&step=3' install_action=admin_save gym_name='باشگاه تست' name='مدیر تست' username=admin password=admin1234 password_confirm=admin1234
get_page 'install&step=4'
assert_contains "$PAGE" 'نصب با موفقیت انجام شد!'

# Login and dashboard.
get_page 'login'
post_with_token 'login' username=admin password=admin1234
get_page 'dashboard'
assert_contains "$PAGE" 'داشبورد باشگاه'

# Create a discipline, coach, class, athlete and their relationships.
get_page 'discipline_create'
post_with_token 'discipline_save' name='تست رشته' description='توضیح تست' status=active
discipline_id="$(db_value 'SELECT id FROM disciplines ORDER BY id DESC LIMIT 1')"
[[ "$discipline_id" =~ ^[0-9]+$ ]] || fail 'Discipline was not created'

get_page 'coach_create'
post_with_token 'coach_save' full_name='تست مربی' phone=09120000000 discipline_id="$discipline_id" bio='مربی تست' status=active
coach_id="$(db_value 'SELECT id FROM coaches ORDER BY id DESC LIMIT 1')"
[[ "$coach_id" =~ ^[0-9]+$ ]] || fail 'Coach was not created'

get_page 'class_create'
post_with_token 'class_save' title='تست کلاس' discipline_id="$discipline_id" coach_id="$coach_id" day_of_week=0 start_time=10:00 end_time=11:00 capacity=10 location='سالن تست' description='کلاس تست' status=active
class_id="$(db_value 'SELECT id FROM classes ORDER BY id DESC LIMIT 1')"
[[ "$class_id" =~ ^[0-9]+$ ]] || fail 'Class was not created'

get_page 'athlete_create'
post_with_token 'athlete_save' full_name='تست ورزشکار' phone=09121111111 national_id= birth_date= gender=مرد address= emergency_contact= status=active notes= "discipline_ids[]=$discipline_id"
athlete_id="$(db_value 'SELECT id FROM athletes ORDER BY id DESC LIMIT 1')"
[[ "$athlete_id" =~ ^[0-9]+$ ]] || fail 'Athlete was not created'
[[ "$(db_value "SELECT COUNT(*) FROM athlete_disciplines WHERE athlete_id=$athlete_id")" == '1' ]] || fail 'Athlete discipline relation was not saved'

# Enrollment, attendance, progress and payment status.
get_page "class_show&id=$class_id"
post_with_token 'enrollment_save' class_id="$class_id" athlete_id="$athlete_id" fee=1000 payment_status=unpaid
enrollment_id="$(db_value 'SELECT id FROM enrollments ORDER BY id DESC LIMIT 1')"
[[ "$enrollment_id" =~ ^[0-9]+$ ]] || fail 'Enrollment was not created'

get_page "athlete_show&id=$athlete_id"
post_with_token 'attendance_save' enrollment_id="$enrollment_id" attendance_date=2026-12-31 status=present note='حضور تست' return_to=athlete

get_page "athlete_show&id=$athlete_id"
post_with_token 'progress_save' athlete_id="$athlete_id" enrollment_id="$enrollment_id" entry_date=2026-12-31 title='تست پیشرفت' description='گزارش تست' score=8

get_page "class_show&id=$class_id"
post_with_token 'enrollment_update' id="$enrollment_id" status=completed payment_status=paid fee=1000

get_page 'settings'
post_with_token 'settings_save' gym_name='باشگاه تست' gym_tagline='مدیریت تست' gym_phone=02100000000 gym_address='آدرس تست'

# Verify the actual records and all main detail pages.
[[ "$(db_value "SELECT COUNT(*) FROM attendance WHERE enrollment_id=$enrollment_id")" == '1' ]] || fail 'Attendance was not saved'
[[ "$(db_value "SELECT COUNT(*) FROM progress_entries WHERE athlete_id=$athlete_id")" == '1' ]] || fail 'Progress entry was not saved'
[[ "$(db_value "SELECT payment_status FROM enrollments WHERE id=$enrollment_id")" == 'paid' ]] || fail 'Payment status was not updated'

get_page 'athletes'
assert_contains "$PAGE" 'تست ورزشکار'
get_page "athlete_show&id=$athlete_id"
assert_contains "$PAGE" 'تست ورزشکار'
assert_contains "$PAGE" 'تست پیشرفت'
get_page "class_show&id=$class_id"
assert_contains "$PAGE" 'تست کلاس'
"$CURL_BIN" -fsS -c "$COOKIES" -b "$COOKIES" "$BASE?r=export_athletes" -o "$TMP/athletes.csv"
assert_contains "$TMP/athletes.csv" 'تست ورزشکار'

# Delete the test records and verify the relationships are cleaned up.
get_page "athlete_show&id=$athlete_id"
post_with_token 'athlete_delete' id="$athlete_id"
get_page 'classes'
post_with_token 'class_delete' id="$class_id"
get_page 'coaches'
post_with_token 'coach_delete' id="$coach_id"
get_page 'disciplines'
post_with_token 'discipline_delete' id="$discipline_id"
[[ "$(db_value "SELECT COUNT(*) FROM athletes WHERE id=$athlete_id")" == '0' ]] || fail 'Athlete was not deleted'
[[ "$(db_value "SELECT COUNT(*) FROM classes WHERE id=$class_id")" == '0' ]] || fail 'Class was not deleted'
[[ "$(db_value "SELECT COUNT(*) FROM coaches WHERE id=$coach_id")" == '0' ]] || fail 'Coach was not deleted'
[[ "$(db_value "SELECT COUNT(*) FROM disciplines WHERE id=$discipline_id")" == '0' ]] || fail 'Discipline was not deleted'

echo 'Integration smoke tests passed.'
