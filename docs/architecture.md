# Architecture notes (v1)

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
| Repudiation | `recorded_by` on attendance/assessments, `created_by` on enrollments (no full audit log in v1) |
