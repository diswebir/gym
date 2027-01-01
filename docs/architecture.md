# Architecture notes (v4)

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

## ADR-012 amendment (v4): athlete password reset by SMS one-time code
**Decision:** `portal/forgot` sends a 6-digit code (CSPRNG, leading zeros kept) to the mobile on file,
only when a real SMS driver is configured (`Sms::canDeliver()`; with the log driver the page tells the
athlete to contact the club). Stored as `HMAC-SHA256(install key, "otp|athlete_id|code")` in
`password_resets`, valid 10 minutes, burnt after 5 wrong tries, a new code invalidates the previous
one, the winning code is claimed with a conditional UPDATE (single use). Limits: 3 codes per
identifier per hour, 60 s cooldown, 10 requests and 20 verifications per IP per hour, counted in
`login_attempts` for known and unknown identifiers alike, and the response is the same whether or
not an account exists (no enumeration). Siblings sharing one mobile get an SMS asking them to use
their national code instead of a code (a code could not say whose password it resets). The SMS log
stores the text with the code masked. A successful reset clears any pending invite and signs in.
Pure checks (`otpCode`, `otpNormalize`, `otpMatches`) are unit-tested; the flow is covered end to end
in `tests/install_test.sh` against the fake Kavenegar.

## ADR-015: Online payments through Iranian gateways, reconciled by callback + re-check (v4)
**Context:** ZarinPal and Zibal have no server-to-server webhooks; the athlete's browser returns to
our callback URL, and may never return. Money must never be recorded twice or for the wrong amount.
**Decision:** `PaymentGateway` interface with two drivers (`ZarinpalGateway` REST v4,
`ZibalGateway`), HTTPS to hard-coded hosts through `Http` (cURL, streams fallback; TLS verified, no
redirects). Flow: the portal posts a *selection* (whole balance or charge ids), never an amount ->
`Payment::quote()` recomputes from the ledger; picking a later charge includes every earlier open one
because allocation is FIFO (ADR-008), capped by the balance so credit is respected -> a
`gateway_transactions` row (random 128-bit token, status `new`) -> gateway request in Rial (Toman × 10)
with callback `public_url('pay/callback', {t: id, k: token})` -> `pending` + redirect to StartPay.
Callback: token must match (`hash_equals`), the returned authority must equal the stored one, then the
row is *claimed* (`pending -> verifying` in one conditional UPDATE) so concurrent callbacks cannot both
verify; verify is sent with **our** stored amount, and Zibal's reported amount is compared too. On
success, one DB transaction locks the row (`FOR UPDATE`), inserts the payment (`method = online`,
reference = gateway ref), links it (`payment_id` UNIQUE) and reallocates FIFO. Replays find the row
`paid` and only show the result. Network failure during verify puts the row back to `pending`.
Admin "re-check" on `pay/transactions` verifies again from `pending/verifying/failed/cancelled`;
ZarinPal 101 / Zibal 201 ("already verified") count as success, which is how an abandoned tab gets
recorded. Limits: minimum 1,000 Toman, ledger maximum, 10 new transactions per athlete per hour.
The merchant id is encrypted at rest (ADR-011 key) and never rendered. The pay page's CSP adds only
the chosen gateway origin to `form-action` (browsers apply it to the redirect chain). The callback
is public (the portal session may have expired on the bank page) but reveals nothing without the token.
**Testing:** unit tests drive both drivers through a fake transport (request shape, code parsing,
sandbox hosts, malformed replies); `tests/fixtures/fake_gateway.php` plays ZarinPal/Zibal/Kavenegar
for `install_test.sh` and `e2e.py` via `GYM_HTTP_FAKE_BASE` (env only, localhost only).
**Consequences / gaps:** the Zibal endpoints and result codes were written from public docs and
memory and are exercised only against the fake server; no automatic periodic reconciliation (no cron)
- stale `pending` rows older than 30 minutes are highlighted for a manual re-check; refunds are manual.

## ADR-016: Membership plans, session packs and the check-in kiosk (v4)
**Decision:** `plans` are products (time-based or N sessions within D days). Selling one creates a
`memberships` row that snapshots title, kind, dates, sessions and price (later plan edits don't change
sold memberships) and one ledger charge of kind `plan` due on the start date, so plan revenue uses
the same FIFO ledger, receipts and reports as tuition. Membership state is derived (active, upcoming,
expired, used_up, cancelled; "expiring" = ≤ 7 days or ≤ 2 sessions). Cancelling requires a reason and
can void the unpaid plan charge. A session is deducted with one conditional UPDATE
(`sessions_used < sessions_total AND start <= today <= end`), so two kiosks can't spend the last session
twice and the count never goes below zero; voiding a check-in gives the session back.
The kiosk (`kiosk`) is a staff-signed-in page (any role) in its own full-screen layout: identify by the
v3 HMAC-tagged card QR (camera via `BarcodeDetector`, else bundled jsQR loaded on demand; or a photo
of the QR) or by national code / mobile on an on-screen keypad; siblings sharing a mobile get a
chooser. The card shows photo, usable memberships, today's classes (cancelled sessions disabled), and
warnings (debt, expiring plan, already checked in today). A check-in records a `checkins` row
(method qr/typed), deducts a session if a pack is chosen and marks today's attendance present (which
also drives per-session tuition). A second check-in on the same day needs an explicit "again".
Coaches reach only their own athletes (ADR-003) and see the debt warning only per ADR-008 amendment.
`Permissions-Policy: camera=(self)` only on the kiosk page; `camera=()` everywhere else. The page works
without JavaScript (server-rendered card, plain forms). The header clock uses the club timezone.

## ADR-017: Reports, analytics and coach payroll as read-only aggregates (v4)
**Decision:** no new fact tables. `Analytics` runs aggregate queries per Jalali month over attendance,
enrollments, payments/allocations and memberships: attendance by class and by coach, active/new/churned
members for 12 months, revenue split by class vs plan vs other (allocated amounts; unallocated credit
shown separately). Payroll: `coaches.pay_mode` (`none | session | percent`) and `pay_rate`; a "session
held" is a class date with any attendance record; pay = rate × sessions, or percent × allocated revenue
of the coach's classes in that month. Printable monthly statement per coach. CSV exports reuse
`send_csv` (BOM, formula-injection guard, `default-src 'none'`). Admin only; coaches get 403.
**Consequences:** payroll is a calculation aid, not accounting: no payout records, no proration for
substitutes, and attendance recorded late changes a past month's figure.

## ADR-018: In-app notifications for staff (v4)
**Decision:** a `notifications` table, one row per recipient, `UNIQUE(user_id, dedupe_key)` with
`INSERT IGNORE`, so every producer is idempotent. Producers: a successful online payment (admins,
immediately, key `pay:<tx>`), and a daily pass on the first staff request of the day (no cron):
expiring plans, overdue debts (admins: club summary; coaches: own athletes), birthdays. The bell in the
top bar shows the unread count (server-rendered, refreshed by a small JSON poll `notifications/count`
while the page is visible). Read notifications older than 60 days are pruned. No browser push.

## ADR-019: PWA without caching private data (v4)
**Decision:** two manifests served by PHP (`pwa/manifest?app=staff|portal`, club name, local PNG
icons incl. maskable) and one service worker at the app root (`sw.js`, scope = install folder, works in
subfolders). It precaches a static shell (CSS, JS, fonts, icons, `offline.html`) and serves static
assets stale-while-revalidate. Navigations always go to the network and are never cached; when offline
the offline page is shown. JSON, POST and cross-origin requests are not intercepted. The cache is named
per version and old caches are deleted on activate. `worker-src 'self'` and `manifest-src 'self'` in CSP.
**Consequences:** nothing an athlete or coach has seen is left on a shared phone; no offline data entry.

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
| Tampering: online payment amount (v4) | amount recomputed on the server from the ledger; browser sends only a selection; verify uses the stored amount; Zibal's returned amount compared; mismatch -> failed + audit |
| Spoofing: forged gateway callback (v4) | random per-transaction token (`hash_equals`), returned authority must equal the stored one, verification happens server-to-server with the gateway; tamper attempts audited |
| Replay / race: double recording (v4) | conditional claim `pending -> verifying`, row lock + UNIQUE `payment_id`, replays only render the stored result; re-check of a paid row is a no-op |
| IDOR: paying or viewing others' charges (v4) | portal identity from the session only, charge ids filtered to the athlete's own open charges, receipt ownership in the WHERE clause |
| Repudiation: online payments (v4) | `gateway_transactions` keeps status, codes, ref, masked card, IP, timestamps; activity log for start, mismatch, tamper and success |
| Info disclosure: merchant id (v4) | encrypted at rest, never rendered, fixed gateway hosts (no SSRF), HTTPS only, CSP `form-action` limited to the chosen gateway |
| DoS / cost: payment spam (v4) | 10 new transactions per athlete per hour, minimum amount |
| Spoofing: OTP brute force (v4) | 10^6 codes, 5 tries per code then burnt, 10-minute TTL, per-IP verify cap (20/h), code stored as keyed HMAC, single-use claim |
| Enumeration / SMS bombing via reset (v4) | identical answer for unknown accounts, 3 codes/identifier/hour + 60 s cooldown + 10 requests/IP/hour for known and unknown alike, only with a real SMS driver |
| Info disclosure: OTP in logs (v4) | SMS log stores the text with the code masked |
| Spoofing: kiosk check-in (v4) | staff session required, QR carries an HMAC tag (forged or foreign QR -> 404), coach class scope on lookup and check-in, CSRF on every POST |
| Tampering: session pack double spend (v4) | single conditional UPDATE (never below zero, only inside validity), duplicate same-day check-in needs explicit force, admin void restores the session |
| Privacy: kiosk camera (v4) | `Permissions-Policy: camera=(self)` on the kiosk page only; frames are decoded in the browser and never uploaded |
| Info disclosure: PWA cache on shared phones (v4) | service worker caches static files only; pages and JSON never cached |
