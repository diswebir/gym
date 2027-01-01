# Architecture notes (v3)

## Context
A single neighbourhood club, one admin (owner) and a handful of coaches. Must run on
ordinary Iranian cPanel shared hosting: PHP 8.0–8.3, MySQL/MariaDB, no Composer, no Node,
no external CDN, often no shell access and sometimes no mod_rewrite.

## ADR-001: Plain-PHP layered monolith, no framework
**Status:** Accepted
**Context:** Shared hosting, owner must be able to upload a zip and run a wizard. The domain
is mostly CRUD with three real invariants (class capacity, coach data scope, valid Jalali dates).
**Decision:** Front controller (`index.php?r=area/action`) → small controller classes → views
(plain PHP templates). Persistence through a thin PDO wrapper (`DB`) with prepared statements;
no ORM, no repository layer (transaction scripts are enough for this domain).
**Consequences:** + zero dependencies, trivially deployable, readable by any PHP dev.
− Controllers talk to SQL directly (accepted smell, documented); if the domain grows
(payments, memberships) extract services per area before adding features.
Considered: Laravel/Slim (needs Composer + often CLI on host — rejected).

## ADR-002: Query-string routing instead of pretty URLs
**Decision:** `?r=athletes/show&id=3`. Works in root or any subfolder without rewrite rules;
base URL is detected from `SCRIPT_NAME`.
**Trade-off:** less pretty URLs; acceptable for a private back-office.

## ADR-003: Coach scope enforced per object, not only per route
Route table gates `guest | any | admin`. Coach-visible actions additionally call
`Auth::canAccessClass()` / `Auth::canAccessAthlete()` (athlete must be actively enrolled in
one of the coach's classes). List queries are filtered by the same rule in SQL.

## ADR-004: Capacity under concurrency
Enrollment runs in a transaction and locks the class row (`SELECT … FOR UPDATE`) before
counting active enrollments, so parallel requests cannot oversubscribe a class.

## ADR-005: Jalali dates at the edges only
DB stores Gregorian `DATE`; conversion (`Jdate`, 33-year arithmetic algorithm, round-trip
validated) happens on input parsing and display. Persian digits are display-only (`fa()`),
and every numeric input is normalised with `to_latin_digits()`.

## ADR-006: i18n scope
UI is Persian-only by requirement. Shared strings (enums, nav, flash, validation) are in
`app/lang/fa.php`; screen-specific copy lives in templates. Layout uses CSS logical properties
throughout, so an LTR locale would need string extraction but no CSS fork.
**Trade-off:** not fully externalised — acceptable for a single-locale product; revisit if a
second language is requested.

## ADR-007: Charts rendered server-side as SVG
No JS library or CDN; CSP stays `script-src 'self'` with no inline code. Time axis runs
right-to-left (newest on the left) to match RTL reading.

## ADR-008: Tuition & payments as an athlete-level ledger with FIFO allocation (v2)
**Status:** Accepted
**Context:** Clubs bill per enrollment (monthly / per session / per term / one-off) but athletes pay
lump sums, partly, in cash, by POS or transfer. The owner needs: who owes what, what is overdue,
income per month/sport/class, and printable receipts. Shared hosting, no queue/cron guaranteed.
**Decision:** `charges` (debits; from enrollments or manual, with discount) and `payments` (credits)
per athlete. `payment_allocations` is *derived*: after every change `Ledger::reallocate()` deletes
and recomputes the athlete's allocation FIFO by due date, inside a transaction holding the athlete
row lock. Charge state (paid/partial/unpaid/overdue) and per-class income come from allocations.
Tuition generation is idempotent (`UNIQUE(enrollment_id, period_start)`, `ON DUPLICATE KEY`) and is
triggered on enrollment, on attendance (per-session fee), once a day on the first signed-in
request, and by a button. Amounts are whole Toman in signed INT (validated ≥ 0) to avoid unsigned
arithmetic errors in SUMs. Rial is a display setting (x10), never stored.
Back-billing guard: `settings.billing_start` (set to the install/upgrade date) — cycles that started
earlier are never generated, so upgraded clubs don't get months of fake debt.
Records are voided, never deleted; an athlete with payments can't be deleted (FK RESTRICT + app check).
**Consequences:** + simple mental model ("balance = billed − paid"), deterministic, re-runnable;
+ no cron needed. − reallocation is O(charges+payments) per athlete per change (fine for a club);
− income per class is "allocated" income, credit shows separately as prepayment.
**Roles (v2):** coaches had **no** finance access (router gate `admin` on every finance route).
**Amended in v3 (Reza's decision, 2027-01-01):** coaches may **see, read-only,** the balance, overdue
amount and list of unpaid charges of **their own athletes** (athletes actively enrolled in one of their
classes). Enforcement is per record on the server: `Auth::canSeeAthleteFinance($id)` = admin or
`canAccessAthlete($id)` (the same object check as the profile itself, ADR-003); the controller strips the
statement down to `balance`, `overdue` and unpaid charges before it reaches the coach view (payments,
receipts, settled/void charges never leave the server); `Ledger::debtors($limit, $coachId)` scopes the
coach dashboard list in SQL. Everything that writes money (payments, charges, voids), receipts, reports,
income totals, club KPIs and other athletes stay admin-only (router gate `admin` unchanged → 403).
Covered by IDOR tests (other athlete's finance tab → 403, finance/void, charge-void POST → 403).

**v3 ledger adjustments.** Only *adjustable* charges are ever rewritten automatically: open tuition
charges of the current or an upcoming period (`COALESCE(period_end, due_date) >= today`) that are not
fully paid. Because allocations are derived (FIFO), re-pricing or voiding such a charge just re-flows
the athlete's payments; settled and past charges are history and never touched. Enrollment date edits
void cycles that no longer exist under the new dates with a system reason (`خودکار: …`) and generate the
new ones; `generateDue`'s `ON DUPLICATE KEY` re-opens a cycle only if the *system* voided it (a person's
void is final), so editing dates back and forth never duplicates a cycle. Voids by a person require a
reason (`charges.void_reason`, `payments.void_reason`), which is also written to the activity log.

## ADR-009: Web-triggered, idempotent schema migrations (v2)
**Context:** Owners upgrade by extracting a new zip over the old one; no shell, no CLI.
**Decision:** `Migrator` compares `settings.schema_version` with `Migrator::LATEST`. While an upgrade
is pending, the front controller runs nothing against the old schema: admins are redirected to
`system/upgrade` (one POST, CSRF-protected), coaches get a 503 maintenance page. Steps live in
`database/migrations/NNN_*.php` and check `information_schema` before every change (MySQL DDL
auto-commits, so a half-finished step must be safely re-runnable); the version is bumped after each
step; a `GET_LOCK` prevents concurrent runs. `schema.sql` remains the full schema for new installs;
CI installs v1 from a frozen copy (`tests/fixtures/schema-v1.sql`), upgrades it through the UI,
re-runs the step, and diffs columns+indexes against a fresh install.

## ADR-010: UI system v2, still dependency-free
Design tokens in one stylesheet (logical properties, light/dark/system), one bold "today" band,
KPIs as one divided surface, borders for structure and shadows only for floating layers. JS is
progressive enhancement (toasts, modal confirm via `<dialog>`, busy buttons, Jalali date picker,
chart tooltips); every page works without it. CSP stays `script-src 'self'; style-src 'self'`:
no inline code, no `style` attributes — bars/progress are SVG geometry, tooltips position via CSSOM.

## ADR-011: SMS as pluggable drivers, logged, never blocking (v3)
**Context:** Clubs want debt reminders and receipts by SMS; Iranian providers differ (Kavenegar,
IPPanel/FarazSMS, MeliPayamak), hosting has no queue or cron, and tests must never send.
**Decision:** `SmsDriver` interface with one class per provider over cURL REST (fixed HTTPS endpoints:
`api.kavenegar.com/v1/{key}/sms/send.json`, `edge.ippanel.com/v1/api/send`,
`console.melipayamak.com/api/send/simple/{token}`) plus `LogSmsDriver`. Every attempt (including
validation failures) is a row in `sms_log` with status `sent | failed | logged` and the provider's
reference or error. Sending is synchronous with short timeouts and wrapped so it never breaks the action
that triggered it. The API key is encrypted with the install key (`Crypto`, sodium secretbox or
AES-256-GCM) and never rendered. Defaults after install/upgrade: log driver, all triggers off.
`GYM_SMS_FORCE_LOG=1` (env) forces the log driver regardless of settings; CI and all test suites use it,
and driver request/response handling is unit-tested with a fake transport (`SmsHttp::$transport`).
Automatic debt reminders run on the first admin request of the day (no cron), under a `GET_LOCK`,
capped at 30 per run, throttled per athlete (`sms_debt_interval_days`), stopping after 3 consecutive
failures. **Trade-off:** a slow provider delays the admin's first page of the day (bounded by cap ×
timeout); templates are free text (no provider "pattern" APIs) — acceptable for service lines.

## ADR-012: Athlete portal as a separate identity, not a user role (v3)
**Context:** Athletes need read-only access to their own data; the staff app is built around `users`
with admin/coach roles and object checks for coaches.
**Decision:** athletes sign in against `athlete_accounts` (1:1 with `athletes`) and their session holds
`pid`, never `uid`. Staff routes only consult `uid` (`Auth::user()`), portal routes (`access =
athlete|pguest` in the router) only `pid` (`PortalAuth::athlete()`); signing in as one clears the other,
so no athlete session can satisfy a staff check and no new role has to be threaded through every staff
query. Portal controllers never read an athlete id from the request; the one object id they accept
(receipt) is matched with `AND athlete_id = :me` (not found otherwise). Login by national code or mobile;
siblings sharing a mobile are disambiguated by password. Passwords bcrypt; invite codes are 8 chars from
a 31-symbol alphabet, stored as SHA-256, one-time, 7-day expiry; lockout shares `login_attempts` with a
`p:` key prefix. Disabling an account ends live sessions on the next request.
**Trade-off:** two auth code paths (small, tested); athletes cannot self-reset a password without the
club (deliberate: no email/SMS OTP infrastructure assumed).

## ADR-013: Backup/restore in pure PHP with a strict restore grammar (v3)
**Context:** owners have no shell; phpMyAdmin exports are error-prone; a restore upload is a powerful
input (it can replace everything).
**Decision:** `Backup::dump()` writes only this app's tables (known names + prefix) as plain SQL with
ONE statement per line (CREATE TABLE collapsed; values via `PDO::quote`, which escapes newlines), framed
by a header (`-- gym-backup v1`, app version, schema version, prefix) and an `-- end` trailer; gzip when
zlib is present. `inspect()` validates the whole file before anything is touched: magic, header, trailer
(truncation), schema ≤ LATEST, and every statement must be `SET NAMES/FOREIGN_KEY_CHECKS`, or `DROP TABLE
IF EXISTS|CREATE TABLE|INSERT INTO` on one of this app's tables under the backup's prefix. Execution uses
a dedicated connection with `MYSQL_ATTR_MULTI_STATEMENTS = false`, so a line can never smuggle a second
statement (tested). Before restoring, a safety dump goes to `storage/backups/` (last 5 kept); if the
restore fails, the safety dump is restored automatically. A different table prefix is rewritten in
identifiers only. After restore the admin is signed out (the users table was replaced); an older schema
version triggers the normal upgrade flow (ADR-009).
**Trade-off:** MySQL DDL auto-commits, so restore is not atomic — mitigated by the automatic rollback
from the safety dump; very large databases are bounded by PHP time/memory limits (fine for a club).

## ADR-014: Weekly schedule and session cancellations (v3)
**Decision:** the schedule is computed from `classes.days_mask` (no per-session table); exceptions live
in `session_cancellations` (`class_id` NULL = club-wide holiday). A cancelled session: attendance cannot
be recorded and existing attendance for that date is removed, per-session tuition is not generated
(`Ledger::cycles` excludes cancelled dates) and existing session charges are auto-voided, dashboard and
portal show it as cancelled, optional SMS to the class. Monthly/term fees are **not** prorated (the club
decides refunds manually). The grid is CSS Grid with 15-minute rows and four lane columns per day for
overlaps; because the CSP forbids `style` attributes, placement uses generated utility classes
(`gcN/gsN/grN/ghN`). Under 860px the grid becomes a day-by-day agenda.
**Also in v3:** global search (`search`, JSON for live suggestions, same data scope as the lists), audit
log screen over `activity_log` (now with IP), Jalali birthdays on the dashboard, printable ID card with a
QR code (bundled MIT generator, inline SVG) whose link carries an HMAC tag and opens an attendance
quick-check that still requires a staff session and the coach's class scope.

## Threat model (STRIDE summary)
| Threat | Mitigation |
|---|---|
| Spoofing: password guessing | bcrypt via `password_hash`, per-username (5) and per-IP (10) lockout for 15 min, generic error message, dummy-hash timing equalisation |
| Spoofing: session fixation/theft | `session.use_strict_mode`, regenerate on login and password change, HttpOnly + SameSite=Lax + Secure (on HTTPS) cookie, 2h idle timeout |
| Tampering: CSRF | per-session token checked centrally on every POST (`hash_equals`) |
| Tampering: SQL injection | PDO native prepares, identifiers whitelisted (`DB::assertIdent`) |
| Tampering: malicious upload | size cap, `getimagesize` + finfo MIME check, GD re-encode, random name, stored under denied `storage/`, served by an authorised route with `nosniff` and `default-src 'none'` CSP |
| Info disclosure: config/DB creds | `config/` denied via `.htaccess`, file is PHP (prints nothing if hit), display_errors off, errors logged to `storage/logs` |
| Info disclosure: athlete PII to other coaches | object-level checks (ADR-003); photos are not publicly addressable |
| XSS | `e()` on all output, strict CSP without inline script/style, `X-Content-Type-Options` |
| Clickjacking | `X-Frame-Options: DENY`, `frame-ancestors 'none'` |
| DoS (light) | lockout table pruned daily; pagination on athlete list |
| Elevation of privilege | role gate in router + object checks; installer locked by `storage/install.lock` |
| Repudiation | `recorded_by` on attendance/assessments/payments, `created_by` on enrollments/charges, `voided_by/at` on voids, `activity_log` for financial, user and settings actions |
| Tampering: money | admin-only routes, amounts parsed server-side (digits only, max ~2e9), discount ≤ amount, payment date not in the future, card/transfer require a reference, voids instead of deletes |
| Info disclosure: finance to coaches | no finance routes for coaches (403), no balances rendered on coach screens |
| Injection: CSV export | cells starting with `= + - @ TAB CR` are prefixed with `'`; attachment with `default-src 'none'` CSP |
| Elevation: admin lockout | cannot deactivate yourself or the last active admin |
| Info disclosure: finance to coaches (v3) | read-only, own athletes only (`canSeeAthleteFinance` per record), data stripped server-side, every write/report route still admin-gated; IDOR tests |
| Spoofing / IDOR: athlete portal (v3) | separate session identity (`pid`), no athlete id from requests, receipt ownership in the WHERE clause, lockout, hashed one-time invites, disable ends sessions |
| Tampering: backup restore (v3) | admin + CSRF + typed confirmation, whole-file grammar check (app tables only, one statement per line, trailer), multi-statements off, safety dump + automatic rollback |
| Info disclosure: SMS API key (v3) | encrypted at rest with the install key (AEAD), never rendered, fixed provider hosts (no SSRF), HTTPS only |
| Spam / cost: SMS (v3) | admin-only triggers, per-athlete throttle, per-run cap, log driver by default, env kill switch for test servers |
| Forgery: QR check-in link (v3) | HMAC tag (install key) + staff session + coach class scope |
| Injection: CSV import (v3) | size/row caps, parsed as data only, every field validated (national code checksum, mobile, Jalali date), preview token bound to the session |
