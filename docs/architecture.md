# Architecture notes (v2)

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
**Roles:** coaches have **no** finance access (router gate `admin` on every finance route; finance
widgets rendered only for admins). Chosen as the safe default; granting read-only would need a new
`canSeeFinance` check and scoped queries.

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
