# Phase 4 (v4.0.0) — screen review

Screens are produced by `tools/e2e.py` (Playwright, Chromium) against a fresh install with the fake
ZarinPal/Zibal gateway (`tests/fixtures/fake_gateway.php`). Regenerate:

```
SHOTS4=screens/phase4 DBNAME=... python3 tools/e2e.py
```

| Surface | Viewport | Files |
|---|---|---|
| Kiosk (idle, athlete card, check-in done) | tablet 1024×768 @2x, touch | `kiosk-idle-tablet-{light,dark}.png`, `kiosk-card-tablet-{light,dark}.png`, `kiosk-done-tablet-light.png` |
| Portal online payment | mobile 390×844 @2x | `portal-pay-mobile-{light,dark}.png`, `portal-pay-charges-mobile-light.png`, `portal-pay-result-mobile-light.png` |
| Reports: payroll, revenue | desktop 1366×860 | `reports-payroll-desktop-{light,dark}.png`, `reports-revenue-desktop-{light,dark}.png` |
| Notifications | desktop | `notifications-desktop-{light,dark}.png` |
| Plans, athlete plans tab, online transactions | desktop | `plans-desktop-{light,dark}.png`, `athlete-plans-desktop.png`, `pay-transactions-desktop-{light,dark}.png` |

Automated checks in the same run: no horizontal overflow on the portal pay page (light/dark) and on
mobile reports/notifications/plans/transactions/kiosk; check-in button inside the first viewport on a
landscape tablet; no browser console errors (CSP) across the whole run.

## Findings and fixes (audit per ui-skills: rule broken → evidence → one correction)

1. **Kiosk: primary action below the fold (fixed).** On a 1024×768 tablet the «ثبت ورود» button sat
   under the membership + class options, so staff had to scroll on every check-in — the one job of the
   screen. Evidence: first `kiosk-card-tablet-light.png` (button cut at the bottom edge).
   Fix: `.kcard-actions` is sticky at the bottom of the card (`overflow: clip` on `.kcard` so sticky
   works), with a divider. New e2e check asserts the button's box ends inside 768px.
2. **Kiosk clock followed the device timezone (fixed).** The header clock and the "today" list used
   `new Date()` local time; a tablet left on UTC showed 15:32 while the server recorded 19:02.
   Fix: kiosk root carries `data-tz` (club timezone from settings) and the clock uses
   `Intl.DateTimeFormat(..., {timeZone})`, falling back to device time.
3. **Latin digits inside Persian text (fixed).** The admin notification for an online payment read
   «پیگیری 201001». Fix: tracking number passed through `fa()` when the notification is created.
4. **LTR values left-aligned in an RTL list (fixed).** On the payment result page the tracking and
   card numbers (`dd[dir=ltr]`) hugged the left edge while their labels were on the right.
   Fix: `[dir=rtl] .facts dd[dir=ltr] { text-align: right; }`.
5. **Same page, two names (fixed).** Nav said «تحلیل و حق‌الزحمه», the page title said «گزارش‌ها و
   تحلیل». Title now matches the nav.
6. **Copy (fixed).** Plans intro ended with «و … .»; rewritten as «مثل «باشگاه ماهانه» یا «بسته ۱۲ جلسه‌ای».».
7. **Mobile full-page screenshots (test artefact, fixed in the tool).** Full-page captures drew the
   fixed bottom nav across the middle of the page; portal mobile shots are now viewport captures.

## Reviewed and kept (by design / convention)

- Big amounts use Persian digits with a Latin thousands comma (project-wide convention since v2).
- Persian zero «۰» reads as a dot in the kiosk "today" counter when nobody has checked in; it is the
  correct numeral and matches the rest of the app.
- Kiosk does not preselect today's class after its end time; staff pick it (one tap). Sessions are
  preselected when a usable pack exists.
- Dark theme contrast: accent (mint) buttons carry dark text; muted text on surfaces reads at normal
  size. No contrast failures spotted in the captured states.

## Not verified

- Safari / iOS (BarcodeDetector absent → jsQR path), Firefox, real cameras (only the uploaded-photo
  QR path is exercised), print layout of the coach statement, RTL screen readers.
