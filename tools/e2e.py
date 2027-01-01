#!/usr/bin/env python3
"""
End-to-end smoke test (dev only, not shipped in the release zip).
Runs the installer against a real MySQL/MariaDB, then clicks through the main
flows as admin and as a coach, saving screenshots.

Usage: BASE=http://127.0.0.1:8080/club/ SHOTS=./screens python3 tools/e2e.py
Requires: pip install playwright && playwright install chromium
"""
import json, os, re, sys
from playwright.sync_api import sync_playwright, expect

BASE = os.environ.get("BASE", "http://127.0.0.1:8080/club/")
SHOTS = os.environ.get("SHOTS", "./screens")
DB = dict(host="localhost", port="3306", name=os.environ.get("DBNAME", "gymdb"),
          user=os.environ.get("DBUSER", "gym"), pw=os.environ.get("DBPASS", "gympass"))
PHOTO = os.environ.get("PHOTO", "/tmp/e2e/photo.jpg")
EVIL = os.environ.get("EVIL", "/tmp/e2e/evil.jpg")
os.makedirs(SHOTS, exist_ok=True)
results = []


def check(name, cond, detail=""):
    results.append({"check": name, "ok": bool(cond), "detail": detail})
    print(("PASS " if cond else "FAIL ") + name + (f" — {detail}" if detail and not cond else ""))


def shot(page, name, full=True):
    page.screenshot(path=os.path.join(SHOTS, name + ".png"), full_page=full)


def u(route="", **q):
    qs = "&".join([f"r={route}"] + [f"{k}={v}" for k, v in q.items()]) if route else ""
    return BASE + "index.php" + ("?" + qs if qs else "")


def flash(page):
    els = page.locator(".flash")
    return " | ".join(els.all_inner_texts()) if els.count() else ""


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={"width": 1366, "height": 860}, locale="fa-IR")
    ctx.set_default_timeout(int(os.environ.get("PW_TIMEOUT", "8000")))
    page = ctx.new_page()
    console_errors = []
    page.on("console", lambda m: console_errors.append(m.text + " @ " + str(m.location.get("url"))) if m.type == "error" else None)

    # ---------------- Installer ----------------
    page.goto(BASE)
    check("root redirects to installer when not installed", "/install/" in page.url, page.url)
    shot(page, "01-install-step1-requirements")
    page.click("text=مرحله بعد")
    page.fill("#host", DB["host"]); page.fill("#port", DB["port"]); page.fill("#name", DB["name"])
    page.fill("#user", DB["user"]); page.fill("#pass", "wrong-password"); page.fill("#prefix", "gym_")
    page.click("button[type=submit]")
    check("installer rejects bad DB credentials", page.locator(".flash-error").count() > 0)
    shot(page, "02-install-step2-db-error")
    page.fill("#pass", DB["pw"])
    page.click("button[type=submit]")
    check("installer step2 -> step3", "step=3" in page.url, page.url)
    page.fill("#site_name", "باشگاه ورزشی پرچم")
    page.fill("#full_name", "رضا جنترانی")
    page.fill("#username", "admin")
    page.fill("#password", "Admin@12345")
    page.fill("#password2", "Admin@12345")
    shot(page, "03-install-step3-site")
    page.click("button[type=submit]")
    check("installer step3 -> step4", "step=4" in page.url, page.url)
    shot(page, "04-install-step4-confirm")
    page.click("button[type=submit]")
    check("installer finished", page.locator(".flash-success").count() > 0, flash(page))
    shot(page, "05-install-done")
    page.goto(BASE + "install/")
    check("installer locked after install", "قبلاً" in page.content())
    console_errors.clear()  # the locked installer intentionally answers 403

    # ---------------- Login ----------------
    page.goto(BASE)
    check("html is RTL + Persian", page.evaluate("document.documentElement.dir") == "rtl" and page.evaluate("document.documentElement.lang") == "fa")
    page.fill("#username", "admin"); page.fill("#password", "nope-nope")
    page.click("button[type=submit]")
    check("wrong password rejected", page.locator(".flash-error").count() > 0)
    shot(page, "06-login-error")
    page.fill("#username", "admin"); page.fill("#password", "Admin@12345")
    page.click("button[type=submit]")
    page.wait_for_selector(".kpi-strip")
    check("admin login -> dashboard", "r=dashboard" in page.url or page.locator(".kpi-strip").count() > 0, page.url)
    font = page.evaluate("getComputedStyle(document.body).fontFamily")
    check("Vazirmatn font applied", "Vazirmatn" in font, font)
    page.wait_for_timeout(300)
    fonts_loaded = page.evaluate("document.fonts.check('16px Vazirmatn')")
    check("Vazirmatn font file loaded locally", fonts_loaded)
    shot(page, "07-dashboard-empty")

    # ---------------- Sports ----------------
    for name in ["کاراته", "بدنسازی", "والیبال"]:
        page.goto(u("sports/form"))
        page.fill("#name", name)
        page.click("form.panel button[type=submit]")
    page.goto(u("sports/form")); page.fill("#name", "کاراته"); page.click("form.panel button[type=submit]")
    check("duplicate sport name rejected", page.locator(".field-error").count() > 0)
    page.goto(u("sports"))
    check("3 sports listed", page.locator(".tile").count() == 3, str(page.locator(".tile").count()))
    shot(page, "08-sports")

    # ---------------- Coaches ----------------
    page.goto(u("coaches/form"))
    page.fill("#full_name", "سارا محمدی"); page.fill("#mobile", "۰۹۱۲۱۲۳۴۵۶۷")
    page.check("label.chip-check:has-text('کاراته') input")
    page.fill("#username", "sara"); page.fill("#password", "Coach@12345")
    page.click("form.form-grid button[type=submit]")
    check("coach created", "ذخیره" in flash(page), flash(page))
    page.goto(u("coaches/form"))
    page.fill("#full_name", "علی رضایی"); page.check("label.chip-check:has-text('بدنسازی') input")
    page.fill("#national_code", "1234567890")
    page.click("form.form-grid button[type=submit]")
    check("invalid national code rejected", page.locator("#err-national_code").count() > 0)
    shot(page, "09-coach-form-validation")
    page.fill("#national_code", "")
    page.click("form.form-grid button[type=submit]")
    page.goto(u("coaches"))
    shot(page, "10-coaches")
    check("2 coaches listed", page.locator("table.table tbody tr").count() == 2)

    # ---------------- Classes ----------------
    def make_class(title, sport, coach, days, start, end, cap, fee=""):
        page.goto(u("classes/form"))
        page.fill("#title", title)
        page.select_option("#sport_id", label=sport)
        if coach:
            page.select_option("#coach_id", label=coach)
        for d in days:
            page.check(f"input[name='days[]'][value='{d}']")
        page.fill("#start_time", start); page.fill("#end_time", end)
        page.fill("#capacity", cap)
        if fee:
            page.fill("#fee", fee)
        page.click("form.panel button[type=submit]")

    # today's weekday index (Persian week: 0=Sat) computed in the page's PHP via dashboard chip; use all days for class 1
    make_class("کاراته نونهالان", "کاراته", "سارا محمدی", range(7), "17:00", "18:30", "2", "850000")
    check("class 1 created", "r=classes/show" in page.url, page.url + " " + flash(page))
    karate_id = re.search(r"id=(\d+)", page.url).group(1)
    make_class("بدنسازی آقایان", "بدنسازی", "علی رضایی", [0, 2, 4], "19:00", "20:30", "15")
    body_id = re.search(r"id=(\d+)", page.url).group(1)
    page.goto(u("classes/form"))
    page.fill("#title", "بد"); page.select_option("#sport_id", label="والیبال")
    page.fill("#start_time", "20:00"); page.fill("#end_time", "19:00"); page.fill("#capacity", "0")
    page.click("form.panel button[type=submit]")
    check("class validation (days, time order, capacity)", page.locator(".field-error").count() >= 3, str(page.locator(".field-error").count()))
    shot(page, "11-class-form-validation")
    page.goto(u("classes"))
    shot(page, "12-classes")

    # ---------------- Athletes ----------------
    def make_athlete(fn, ln, ncode="", mobile="", birth="", gender="male", photo=None):
        page.goto(u("athletes/form"))
        page.fill("#first_name", fn); page.fill("#last_name", ln)
        if ncode: page.fill("#national_code", ncode)
        if mobile: page.fill("#mobile", mobile)
        if birth: page.fill("#birth_j", birth)
        page.check(f"input[name=gender][value={gender}]")
        page.fill("#emergency_name", "پدر"); page.fill("#emergency_phone", "02122334455")
        if photo: page.set_input_files("#photo", photo)
        page.click("form.form-grid button[type=submit]")

    make_athlete("امیر", "کریمی", "0499370899", "09121112233", "۱۳۹۰/۰۵/۱۲", "male", PHOTO)
    check("athlete with photo + Jalali birth date saved", "r=athletes/show" in page.url, flash(page))
    amir_id = re.search(r"id=(\d+)", page.url).group(1)
    img_ok = page.evaluate("(() => { const i = document.querySelector('.profile-head img'); return !!i && i.naturalWidth > 0; })()")
    check("athlete photo served through auth route", img_ok)
    make_athlete("نیلوفر", "احمدی", "", "09351234567", "1392/01/30", "female")
    nilo_id = re.search(r"id=(\d+)", page.url).group(1)
    make_athlete("حسین", "موسوی", "", "", "", "male")
    hosein_id = re.search(r"id=(\d+)", page.url).group(1)
    make_athlete("تست", "نامعتبر", "0499370899", "12345", "1404/07/31", "male", EVIL)
    errs = page.locator(".field-error").all_inner_texts()
    check("athlete validation: dup ncode, mobile, bad Jalali date, non-image upload", len(errs) >= 4, " / ".join(errs))
    shot(page, "13-athlete-form-validation")

    # ---------------- Enrollment + capacity ----------------
    page.goto(u("classes/show", id=karate_id))
    page.select_option("#athlete_id", value=amir_id); page.click("form:has(#athlete_id) button[type=submit]")
    page.select_option("#athlete_id", value=nilo_id); page.click("form:has(#athlete_id) button[type=submit]")
    check("class shows full at capacity 2", page.locator("text=ظرفیت کلاس تکمیل است").count() > 0)
    shot(page, "14-class-show-full")
    # Force a third enrollment via the generic form (option is disabled in UI) -> server must refuse
    page.goto(u("enrollments"))
    page.evaluate(f"""(() => {{ const s = document.querySelector('#class_id'); [...s.options].forEach(o => o.disabled = false); s.value = '{karate_id}';
                    document.querySelector('#athlete_id').value = '{hosein_id}'; }})()""")
    page.click("form:has(#class_id) button[type=submit]")
    check("server enforces capacity", "ظرفیت" in flash(page), flash(page))
    page.select_option("#athlete_id", value=hosein_id); page.select_option("#class_id", value=body_id)
    page.fill("#end_j", "1400/01/01")
    page.click("form:has(#class_id) button[type=submit]")
    check("end date before start rejected", page.locator("#err-end_j").count() > 0)
    page.select_option("#athlete_id", value=hosein_id); page.select_option("#class_id", value=body_id)
    page.fill("#end_j", "")
    page.click("form:has(#class_id) button[type=submit]")
    check("enrollment into second class ok", "انجام شد" in flash(page), flash(page))
    page.select_option("#athlete_id", value=amir_id); page.select_option("#class_id", value=body_id)
    page.click("form:has(#class_id) button[type=submit]")
    shot(page, "15-enrollments")

    # ---------------- Athlete sports ----------------
    page.goto(u("athletes/show", id=amir_id))
    page.click("summary:has-text('افزودن یا به‌روزرسانی رشته')")
    page.select_option("#as-sport", label="کاراته"); page.fill("#as-level", "کمربند سبز"); page.fill("#as-start", "1403/07/01")
    page.click("form:has(#as-sport) button[type=submit]")
    check("sport + belt assigned", page.locator("text=کمربند سبز").count() > 0)

    # ---------------- Attendance (admin) ----------------
    page.goto(u("attendance", **{"class": karate_id}))
    page.click("[data-mark-all=present]")
    page.check(f"input[name='att[{nilo_id}]'][value=late]")
    shot(page, "16-attendance")
    page.click("form.panel button[type=submit]")
    check("attendance saved", "ثبت شد" in flash(page), flash(page))

    # ---------------- Progress ----------------
    import datetime
    dates = ["1405/07/01", "1405/08/01", "1405/09/01", "1405/10/01"]
    weights = ["48.5", "47.9", "47.2", "46.8"]
    situps = ["22", "26", "31", "35"]
    for d, w, s in zip(dates, weights, situps):
        page.goto(u("athletes/show", id=amir_id))
        page.click("summary:has-text('ثبت ارزیابی جدید')")
        page.fill("#p-date", d); page.fill("#p-weight", w)
        page.fill("#p-mname", "دراز و نشست در دقیقه"); page.fill("#p-mval", s)
        page.fill("#p-score", str(60 + int(s)))
        page.fill("#p-notes", "پیشرفت خوب در تکنیک")
        page.click("form:has(#p-date) button[type=submit]")
    check("assessments recorded", page.locator(".tl-assessment").count() == 4, str(page.locator(".tl-assessment").count()))
    check("progress charts rendered (SVG)", page.locator("svg.chart").count() >= 3, str(page.locator("svg.chart").count()))
    page.goto(u("athletes/show", id=amir_id))
    page.click("summary:has-text('ثبت ارزیابی جدید')")
    page.fill("#p-date", "1500/01/01"); page.fill("#p-mname", "فقط نام")
    page.click("form:has(#p-date) button[type=submit]")
    check("progress validation (future date, metric pair)", page.locator(".field-error").count() >= 2)
    page.goto(u("athletes/show", id=amir_id))
    shot(page, "17-athlete-profile")
    page.locator("#progress").screenshot(path=os.path.join(SHOTS, "18-progress-chart.png"))

    # ---------------- v2: Date picker (keyboard) ----------------
    page.goto(u("athletes/form"))
    page.click("#birth_j + .jdp-btn")
    check("date picker opens as dialog", page.locator(".jdp[role=dialog]").count() == 1)
    page.keyboard.press("ArrowLeft")   # RTL: next day
    page.keyboard.press("PageUp")      # previous month
    page.keyboard.press("Enter")
    val = page.input_value("#birth_j")
    check("date picker fills a Persian-digit Jalali date", re.match(r"^[۰-۹]{4}/[۰-۹]{2}/[۰-۹]{2}$", val) is not None, val)
    check("date picker closes after pick", page.locator(".jdp").count() == 0)
    page.click("#birth_j + .jdp-btn"); page.keyboard.press("Escape")
    check("date picker closes with Escape and returns focus", page.locator(".jdp").count() == 0 and page.evaluate("document.activeElement.id") == "birth_j")

    # ---------------- v2: Finance ----------------
    page.goto(u("athletes/show", id=amir_id, tab="finance"))
    check("athlete finance tab shows ledger", page.locator(".ledger-summary").count() == 1)
    check("tuition charge auto-issued on enrollment (850,000)", page.locator("table >> text=شهریه کاراته نونهالان").count() >= 1 and "۸۵۰٬۰۰۰" in page.locator(".ledger-summary").inner_text(), page.locator(".ledger-summary").inner_text())
    # partial cash payment
    page.fill("#pay-amount", "500000")
    check("money input formats thousands live", page.input_value("#pay-amount") == "۵۰۰٬۰۰۰", page.input_value("#pay-amount"))
    page.click("#pay button[type=submit]")
    check("partial payment recorded", "پرداخت ثبت شد" in flash(page), flash(page))
    check("toast shown for flash", page.locator(".toast.flash-success").count() == 1)
    bal = page.locator(".ledger-summary .is-balance dd").inner_text()
    check("balance after partial payment = 350,000", "۳۵۰٬۰۰۰" in bal, bal)
    check("charge marked partial", page.locator(".badge-partial").count() >= 1)
    # card payment without reference -> validation
    page.fill("#pay-amount", "350000"); page.check("#pay input[name=method][value=card]")
    page.evaluate("document.getElementById('pay-ref').required = false")
    page.click("#pay button[type=submit]")
    check("card payment requires a reference number", page.locator("#err-reference").count() == 1, flash(page))
    page.fill("#pay-amount", "۳۵۰۰۰۰"); page.check("#pay input[name=method][value=card]"); page.fill("#pay-ref", "123456")
    page.click("#pay button[type=submit]")
    bal = page.locator(".ledger-summary .is-balance dd").inner_text()
    check("settled after second payment (Persian digits accepted)", bal.strip().startswith("۰"), bal)
    check("charge marked paid", page.locator(".badge-paid").count() >= 1)
    # manual overdue charge with discount
    page.click("summary:has-text('ثبت بدهی')")
    page.fill("#ch-title", "لباس ورزشی"); page.fill("#ch-amount", "400000"); page.fill("#ch-discount", "50000"); page.fill("#ch-due", "1405/09/01")
    page.click("#charge-form button[type=submit]")
    check("manual charge recorded", "بدهی ثبت شد" in flash(page), flash(page))
    # FIFO by due date: the older (manual) charge is settled first, the tuition becomes partial.
    check("FIFO allocation: older charge settled first", page.locator("tr:has-text('لباس ورزشی') .badge-paid").count() == 1 and page.locator("tr:has-text('شهریه کاراته') .badge-partial").count() == 1)
    bal = page.locator(".ledger-summary .is-balance dd").inner_text()
    check("balance = 350,000 after discounted charge", "۳۵۰٬۰۰۰" in bal, bal)
    page.click("summary:has-text('ثبت بدهی')")
    page.fill("#ch-title", "خطا"); page.fill("#ch-amount", "1000"); page.fill("#ch-discount", "5000")
    page.click("#charge-form button[type=submit]")
    check("discount larger than amount rejected", page.locator("#err-discount").count() == 1)
    shot(page, "27-athlete-finance")
    # receipt
    rid = re.search(r"id=(\d+)", page.locator("a[href*='finance/receipt']").first.get_attribute("href")).group(1)
    page.goto(u("finance/receipt", id=rid))
    txt = page.content()
    check("receipt renders with amount in words", "رسید دریافت وجه" in txt and "هزار" in txt, "")
    check("receipt has print button (no inline JS)", page.locator("[data-print]").count() == 1)
    shot(page, "28-receipt")
    page.emulate_media(media="print")
    check("print CSS hides buttons", not page.locator(".receipt-actions").is_visible())
    page.emulate_media(media="screen")
    # void a payment via modal confirm
    page.goto(u("athletes/show", id=amir_id, tab="finance"))
    page.locator("a[data-dialog='tpl-void'][data-action*='finance/payment-void']").first.click()
    check("v3: void opens a form dialog with a reason field", page.locator("#form-dialog[open] textarea[name=reason]").count() == 1)
    shot(page, "29-void-reason-dialog", full=False)
    page.click("#form-dialog button[type=submit]")  # empty reason -> browser validation keeps the dialog open
    check("v3: void reason is required (dialog stays open)", page.locator("#form-dialog[open]").count() == 1)
    page.fill("#form-dialog textarea[name=reason]", "ثبت تکراری")
    page.click("#form-dialog button[type=submit]")
    page.wait_for_load_state("networkidle")
    check("payment voided", "باطل شد" in flash(page), flash(page))
    check("v3: void reason shown in payment history", page.locator("text=علت ابطال: ثبت تکراری").count() >= 1)
    check("voided payment kept, struck through", page.locator("tr.is-void").count() >= 1)
    page.goto(u("athletes/show", id=nilo_id, tab="finance"))
    page.click("summary:has-text('ثبت بدهی')")
    page.fill("#ch-title", "بیمه ورزشی"); page.fill("#ch-amount", "300000"); page.fill("#ch-due", "1405/08/15")
    page.click("#charge-form button[type=submit]")
    page.fill("#pay-amount", "200000"); page.click("#pay button[type=submit]")
    check("unpaid past-due charge is overdue", page.locator("tr:has-text('بیمه ورزشی') .badge-overdue").count() == 1)
    check("overdue amount = 100,000", "۱۰۰٬۰۰۰" in page.locator(".ledger-summary").inner_text(), page.locator(".ledger-summary").inner_text())
    # finance overview + reports
    page.goto(u("finance"))
    check("finance page lists debtors", page.locator("#debtors table tbody tr").count() >= 2, str(page.locator("#debtors table tbody tr").count()))
    shot(page, "30-finance")
    page.click("form[action*='finance/generate'] button")
    check("generate due charges is idempotent", "تازه‌ای وجود نداشت" in flash(page), flash(page))
    page.goto(u("finance/payments"))
    check("payments list shows payments", page.locator("tbody tr").count() >= 3, str(page.locator("tbody tr").count()))
    page.goto(u("reports"))
    check("reports monthly chart rendered", page.locator(".chart-box svg.chart").count() >= 1)
    shot(page, "31-reports")
    r = page.request.get(u("reports/csv", type="payments"))
    body = r.body()
    check("CSV export: UTF-8 BOM + Persian header", r.status == 200 and body[:3] == b"\xef\xbb\xbf" and "شماره رسید".encode() in body and "text/csv" in r.headers.get("content-type", ""), str(r.status) + " " + r.headers.get("content-type", ""))
    r = page.request.get(u("reports/csv", type="debtors"))
    check("CSV debtors export", r.status == 200 and "نیلوفر".encode() in r.body())
    page.goto(u("athletes", status="debtors"))
    check("athletes list debtors filter", page.locator("tbody tr").count() >= 1)
    page.goto(u("athletes", id=amir_id))
    # athlete with payments cannot be deleted
    page.goto(u("athletes/form", id=amir_id))
    if page.locator("form[action*='athletes/delete']").count():
        page.evaluate("document.querySelector(\"form[action*='athletes/delete']\").removeAttribute('data-confirm')")
        page.click("form[action*='athletes/delete'] button")
        check("athlete with payment history cannot be deleted", "سابقه پرداخت" in flash(page), flash(page))

    # ---------------- v2: Admin users ----------------
    page.goto(u("users/form"))
    page.fill("#full_name", "مدیر دوم"); page.fill("#username", "manager2"); page.fill("#password", "Manager@123"); page.fill("#password2", "Manager@123")
    page.click("form.panel button[type=submit]")
    check("second admin created", page.locator("text=manager2").count() >= 1, flash(page))
    r = page.request.post(u("users/toggle", id="1"), form={"_csrf": page.locator("input[name=_csrf]").first.input_value()}, max_redirects=0)
    page.goto(u("users"))
    check("admin cannot deactivate self", "نمی‌توانید" in flash(page) and page.locator("text=manager2").count() >= 1, flash(page))
    shot(page, "32-users")
    page.locator("tr:has-text('manager2') form[action*='users/toggle'] button").click()
    with page.expect_navigation():
        page.click("#confirm-dialog [data-dialog-ok]")
    check("second admin deactivated", page.locator("tr.is-muted:has-text('manager2')").count() == 1)
    lc = browser.new_context().new_page()
    lc.goto(BASE + "index.php?r=auth/login"); lc.fill("#username", "manager2"); lc.fill("#password", "Manager@123"); lc.click("button[type=submit]")
    check("deactivated admin cannot log in", lc.locator(".flash-error").count() > 0)
    lc.context.close()
    page.goto(u("settings"))
    check("settings page", page.locator("input[name=currency]").count() == 2)

    page.goto(u("dashboard"))
    shot(page, "19-dashboard")
    page.goto(u("athletes"))
    shot(page, "20-athletes-list")
    page.goto(u("athletes", q="۰۹۱۲۱"))
    check("search with Persian digits finds by mobile", page.locator("tbody tr").count() == 1, str(page.locator("tbody tr").count()))

    # Dark mode
    page.goto(u("dashboard"))
    page.click("[data-theme-toggle]")
    check("dark theme toggles", page.evaluate("document.documentElement.getAttribute('data-theme')") in ("dark", "light"))
    if page.evaluate("document.documentElement.getAttribute('data-theme')") != "dark":
        page.click("[data-theme-toggle]")
    shot(page, "21-dashboard-dark")
    page.click("[data-theme-toggle]")

    # CSRF: post without token
    resp = page.request.post(u("sports/save"), form={"name": "csrf-test"})
    page.goto(u("sports"))
    check("POST without CSRF token is rejected", page.locator("text=csrf-test").count() == 0)

    # logout
    page.goto(u("dashboard"))
    # ---------------- v3 (admin) ----------------
    SH3 = os.environ.get("SHOTS3", os.path.join(SHOTS, "phase3"))
    os.makedirs(SH3, exist_ok=True)

    def shot3(pg, name, full=True):
        pg.screenshot(path=os.path.join(SH3, name + ".png"), full_page=full)

    # enrollment end/cancel opens a real form in a dialog
    page.goto(u("athletes/show", id=amir_id))
    page.locator("a[data-dialog='tpl-enr-end']").first.click()
    check("v3: end/cancel enrollment dialog with void option", page.locator("#form-dialog[open] input[name=void_future]").count() == 1)
    page.wait_for_timeout(350)
    shot3(page, "enrollment-end-dialog-desktop", full=False)
    page.keyboard.press("Escape")
    check("v3: dialog closes with Escape", page.locator("#form-dialog[open]").count() == 0)
    page.locator("a[href*='enrollments/edit']").first.click()
    check("v3: enrollment edit page with impact preview", page.locator("#discount_pct").count() == 1 and "بازمحاسبه" in page.content())
    shot3(page, "enrollment-edit-desktop")

    # weekly schedule + club holiday
    page.goto(u("schedule"))
    check("v3: schedule grid shows class blocks", page.locator(".sched-ev").count() >= 3, str(page.locator(".sched-ev").count()))
    shot3(page, "schedule-desktop-light")
    today_j = page.input_value("#cx-date")
    page.fill("#cx-reason", "تعطیلی رسمی"); page.check("input[name=notify]")
    page.click("form[action*='schedule/cancel'] button[type=submit]")
    check("v3: holiday recorded", "تعطیل شد" in flash(page), flash(page))
    check("v3: holiday shown on the grid", page.locator(".sched-dayhead.is-holiday").count() == 1)
    shot3(page, "schedule-holiday-desktop")
    page.goto(u("attendance", **{"class": karate_id}))
    check("v3: attendance page blocked on the holiday", "این جلسه تعطیل است" in page.content())
    page.goto(u("schedule"))
    page.click("form[action*='schedule/restore'] button")
    page.click("#confirm-dialog [data-dialog-ok]")
    page.wait_for_load_state("networkidle")
    check("v3: holiday undone", "لغو شد" in flash(page), flash(page))

    # SMS (the server runs with GYM_SMS_FORCE_LOG=1: nothing leaves the machine)
    page.goto(u("sms"))
    check("v3: SMS settings page", page.locator("input[name=driver]").count() == 4)
    page.check("input[name='on[payment]']"); page.check("input[name='on[enroll]']")
    page.click("form[action*='sms/settings'] button[type=submit]")
    check("v3: SMS settings saved", "ذخیره شد" in flash(page), flash(page))
    page.fill("#t-mobile", "۰۹۱۲۱۲۳۴۵۶۷"); page.click("form[action*='sms/test'] button")
    check("v3: test SMS only logged", "آزمایشی" in flash(page), flash(page))
    shot3(page, "sms-settings-desktop")
    page.goto(u("finance"))
    page.click("#debt-sms button[type=submit]")
    page.click("#confirm-dialog [data-dialog-ok]")
    page.wait_for_load_state("networkidle")
    check("v3: bulk debt reminders from the debtors list", "یادآوری بدهی" in flash(page), flash(page))
    shot3(page, "finance-debtors-sms-desktop")
    page.goto(u("sms/log"))
    check("v3: SMS log lists the messages", page.locator("tbody tr").count() >= 2, str(page.locator("tbody tr").count()))
    shot3(page, "sms-log-desktop")

    # backup / audit
    page.goto(u("backup"))
    with page.expect_download() as dl:
        page.click("form[action*='backup/download'] button")
    path = dl.value.path()
    with open(path, "rb") as fh:
        head = fh.read(2)
    check("v3: backup downloads as gzip", head == b"\x1f\x8b" and dl.value.suggested_filename.startswith("gym-backup-"), dl.value.suggested_filename)
    page.wait_for_timeout(300)
    shot3(page, "backup-desktop")
    page.goto(u("audit"))
    check("v3: audit log lists events", page.locator("tbody tr").count() >= 5)
    page.select_option("#a-ent", "payment"); page.click(".audit-filters button[type=submit]")
    check("v3: audit filter by entity", page.locator("tbody tr").count() >= 1 and page.locator(".audit-payment").count() >= 1)
    shot3(page, "audit-desktop")

    # global search with live suggestions
    page.goto(u("dashboard"))
    page.fill("#qs", "امیر")
    page.wait_for_selector("#qs-list:not([hidden]) [role=option]", timeout=4000)
    check("v3: live search suggestions", page.locator("#qs-list [role=option]").count() >= 1)
    page.wait_for_timeout(200)
    shot3(page, "search-live-desktop", full=False)
    page.keyboard.press("ArrowDown"); page.keyboard.press("Enter")
    page.wait_for_load_state("networkidle")
    check("v3: keyboard pick opens the athlete", "r=athletes/show" in page.url, page.url)

    # athlete card with QR -> quick check-in
    page.goto(u("athletes/card", id=amir_id))
    check("v3: athlete card with QR", page.locator("svg.qr path").count() == 1)
    shot3(page, "athlete-card")
    page.goto(page.locator("a.checkin-link").get_attribute("href"))
    check("v3: QR opens attendance quick-check", "حضور سریع" in page.title())
    shot3(page, "checkin-desktop")

    # athlete portal: admin sets a password, the athlete signs in on a phone
    page.goto(u("athletes/show", id=amir_id))
    page.click("summary:has-text('تعیین رمز توسط مدیر')")
    page.fill("#pp1", "Amir@2027"); page.fill("#pp2", "Amir@2027"); page.click("form:has(#pp1) button[type=submit]")
    check("v3: portal password set by admin", "پنل فعال شد" in flash(page), flash(page))
    for theme in ("light", "dark"):
        pc = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale="fa-IR", color_scheme=theme)
        pp = pc.new_page()
        pp.on("console", lambda m: console_errors.append("portal: " + m.text) if m.type == "error" else None)
        pp.goto(u("portal/login"))
        if theme == "light":
            shot3(pp, "portal-login-mobile", full=False)
        pp.fill("#login", "۰۹۱۲۱۱۱۲۲۳۳"); pp.fill("#password", "Amir@2027"); pp.click("button[type=submit]")
        check(f"v3: [{theme}] athlete signs in to the portal with mobile", "r=portal" in pp.url and pp.locator(".portal-hero").count() == 1, pp.url)
        shot3(pp, f"portal-home-mobile-{theme}")
        for r in ["portal/schedule", "portal/attendance", "portal/progress", "portal/finance"]:
            pp.goto(u(r))
            over = pp.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
            check(f"v3: [{theme}] {r} renders without horizontal overflow", pp.locator(".portal-title").count() == 1 and not over)
            shot3(pp, r.replace("/", "-") + f"-mobile-{theme}")
        rr = pp.request.get(u("athletes/show", id=nilo_id), max_redirects=0)
        check(f"v3: [{theme}] athlete session cannot open staff pages", rr.status == 303, str(rr.status))
        pc.close()
    pdk = browser.new_context(viewport={"width": 1366, "height": 860}, locale="fa-IR")
    pd = pdk.new_page()
    pd.goto(u("portal/login")); pd.fill("#login", "0499370899"); pd.fill("#password", "Amir@2027"); pd.click("button[type=submit]")
    shot3(pd, "portal-home-desktop")
    pd.goto(u("portal/progress")); shot3(pd, "portal-progress-desktop")
    pdk.close()

    # v3 screens on a phone (admin)
    mq = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale="fa-IR")
    mqp = mq.new_page()
    mqp.goto(u("auth/login")); mqp.fill("#username", "admin"); mqp.fill("#password", "Admin@12345"); mqp.click("button[type=submit]")
    for r, name in [("schedule", "schedule-mobile"), ("sms", "sms-mobile"), ("backup", "backup-mobile"), ("audit", "audit-mobile"), ("dashboard", "dashboard-mobile")]:
        mqp.goto(u(r))
        over = mqp.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
        check(f"v3: mobile {r} has no horizontal overflow", not over)
        shot3(mqp, name)
    mq.close()

    # ---------------- v4 (admin + portal + kiosk) ----------------
    SH4 = os.environ.get("SHOTS4", os.path.join(SHOTS, "phase4"))
    os.makedirs(SH4, exist_ok=True)

    def shot4(pg, name, full=True):
        pg.screenshot(path=os.path.join(SH4, name + ".png"), full_page=full)

    def no_overflow(pg):
        return not pg.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")

    # plans: a session pack and a monthly plan
    def make_plan(title, kind, days, price, sessions=""):
        page.goto(u("plans/form"))
        page.fill("#title", title); page.check(f"input[name=kind][value={kind}]")
        page.fill("#duration_days", days)
        if sessions:
            page.fill("#sessions", sessions)
        page.fill("#price", price)
        page.click("form.panel button[type=submit]")
    make_plan("بسته ۱۰ جلسه‌ای", "sessions", "۳۰", "۱۲۰۰۰۰۰", "۱۰")
    check("v4: session pack plan saved", "ذخیره" in flash(page) or "r=plans" in page.url, flash(page))
    make_plan("باشگاه ماهانه", "time", "30", "900000")
    page.goto(u("plans"))
    check("v4: plans list shows both plans", page.locator("text=بسته ۱۰ جلسه‌ای").count() >= 1 and page.locator("text=باشگاه ماهانه").count() >= 1)
    shot4(page, "plans-desktop-light")

    # sell the pack to Amir
    page.goto(u("athletes/show", id=amir_id, tab="plans"))
    page.locator("label.provider:has-text('بسته ۱۰ جلسه‌ای') input").check()
    page.click("form[action*='plans/sell'] button[type=submit]")
    check("v4: pack sold to athlete", "ثبت" in flash(page), flash(page))
    check("v4: athlete plans tab shows 10 of 10 sessions", page.locator("text=۱۰ از ۱۰").count() >= 1 or page.locator("text=۱۰ جلسه").count() >= 1)
    shot4(page, "athlete-plans-desktop")

    # online payment settings: ZarinPal sandbox (the server rewrites gateway URLs to the local fake gateway)
    page.goto(u("settings"))
    page.check("#pay input[name=gateway][value=zarinpal]")
    page.fill("#merchant", "1a2b3c4d-1111-4222-8333-123456789abc")
    page.check("#pay input[name=sandbox]")
    page.click("#pay button[type=submit]")
    check("v4: ZarinPal sandbox enabled", page.locator("#pay .badge-active").count() == 1, flash(page))

    # athlete pays online on a phone: pick the newest bill -> older bills are picked too (FIFO)
    for theme in ("light", "dark"):
        pc = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale="fa-IR", color_scheme=theme)
        pp = pc.new_page()
        pp.on("console", lambda m: console_errors.append("portal4: " + m.text) if m.type == "error" else None)
        pp.goto(u("portal/login")); pp.fill("#login", "0499370899"); pp.fill("#password", "Amir@2027"); pp.click("button[type=submit]")
        pp.goto(u("portal/finance"))
        check(f"v4: [{theme}] portal finance offers online payment", pp.locator("a[href*='portal/pay']").count() >= 1)
        pp.goto(u("portal/pay"))
        check(f"v4: [{theme}] pay page renders without horizontal overflow", pp.locator("[data-pay-form]").count() == 1 and no_overflow(pp))
        shot4(pp, f"portal-pay-mobile-{theme}", full=False)
        if theme == "dark":
            pc.close()
            continue
        total_all = pp.inner_text("[data-pay-total]")
        pp.check("input[name=mode][value=charges]")
        boxes = pp.locator("[data-pay-charges] input[type=checkbox]")
        n = boxes.count()
        boxes.nth(n - 1).check()
        picked = pp.evaluate("[...document.querySelectorAll('[data-pay-charges] input:checked')].length")
        check("v4: choosing the newest bill selects every older one (FIFO preview)", picked == n, f"{picked}/{n}")
        if n > 1:
            boxes.nth(0).uncheck()
            after = pp.evaluate("[...document.querySelectorAll('[data-pay-charges] input:checked')].length")
            check("v4: unticking the oldest bill unticks the newer ones", after == 0, str(after))
            boxes.nth(0).check()
            part = pp.inner_text("[data-pay-total]")
            check("v4: paying only the oldest bill lowers the total", part != total_all, f"{part} vs {total_all}")
        pp.locator("[data-pay-charges]").scroll_into_view_if_needed()
        shot4(pp, "portal-pay-charges-mobile-light", full=False)
        with pp.expect_navigation(url=re.compile(r"r=pay/callback"), timeout=15000):
            pp.click("[data-pay-btn]")
        pp.wait_for_load_state()
        check("v4: gateway round-trip -> success page", "پرداخت موفق بود" in pp.content(), pp.url)
        check("v4: success page shows tracking number", pp.locator("text=شماره پیگیری").count() == 1)
        shot4(pp, "portal-pay-result-mobile-light")
        pp.click("a[href*='portal/receipt']")
        check("v4: receipt shows online gateway method", "درگاه آنلاین" in pp.content())
        pp.goto(u("portal/pay"))
        check("v4: recent online attempts listed as paid", pp.locator(".badge-paid").count() >= 1)
        pc.close()

    # kiosk on a tablet: typed national code -> card -> check-in (deducts one session)
    for theme in ("light", "dark"):
        kc = browser.new_context(viewport={"width": 1024, "height": 768}, device_scale_factor=2, has_touch=True, locale="fa-IR", color_scheme=theme)
        kp = kc.new_page()
        kp.on("console", lambda m: console_errors.append("kiosk: " + m.text) if m.type == "error" else None)
        kp.goto(u("auth/login")); kp.fill("#username", "admin"); kp.fill("#password", "Admin@12345"); kp.click("button[type=submit]")
        kp.goto(u("kiosk"))
        check(f"v4: [{theme}] kiosk opens in its own full-screen layout", kp.locator("[data-kiosk]").count() == 1 and no_overflow(kp))
        shot4(kp, f"kiosk-idle-tablet-{theme}", full=False)
        kp.click("[data-mode=typed]")
        for d in "0499370899":
            kp.click(f"[data-keypad] [data-key='{d}']")
        check(f"v4: [{theme}] on-screen keypad types the code", kp.input_value("#kq").replace("۰", "0").replace("۴", "4").replace("۹", "9").replace("۳", "3").replace("۷", "7").replace("۸", "8") == "0499370899", kp.input_value("#kq"))
        kp.click("#k-typed button[type=submit]")
        kp.wait_for_selector(f".kcard[data-card='{amir_id}']", timeout=6000)
        check(f"v4: [{theme}] typed national code finds the athlete card", kp.locator(".kcard input[name=membership_id]").count() >= 1)
        box = kp.locator("[data-checkin-btn]").bounding_box()
        check(f"v4: [{theme}] check-in button visible without scrolling on a landscape tablet", box is not None and box["y"] + box["height"] <= 768, str(box))
        shot4(kp, f"kiosk-card-tablet-{theme}", full=False)
        if theme == "light":
            kp.click("[data-checkin-btn]")
            kp.wait_for_selector("[data-done]:not([hidden])", timeout=6000)
            check("v4: kiosk check-in confirmed on screen", "امیر" in kp.inner_text("[data-done-name]"), kp.inner_text("[data-done]"))
            shot4(kp, "kiosk-done-tablet-light", full=False)
            kp.wait_for_selector("[data-done]", state="hidden", timeout=6000)
            check("v4: kiosk resets to idle after check-in", kp.locator(".kiosk-idle").count() == 1)
            check("v4: today's counter went up", kp.inner_text("[data-today-count]") not in ("۰", "0"))
        kc.close()
    page.goto(u("athletes/show", id=amir_id, tab="plans"))
    check("v4: one session deducted from the pack (9 of 10 left)", page.locator("text=۹ از ۱۰").count() >= 1)

    # kiosk: uploaded photo of the card QR (decoded by the bundled jsQR)
    page.goto(u("athletes/card", id=nilo_id))
    svg = page.locator("svg.qr").evaluate("e => e.outerHTML")
    qp = browser.new_page(viewport={"width": 420, "height": 420})
    qp.set_content(f"<html><body style='margin:0;background:#fff;display:grid;place-items:center;height:100vh'><div style='width:340px;height:340px'>{svg}</div></body></html>")
    qp.evaluate("document.querySelector('svg').setAttribute('width','340'); document.querySelector('svg').setAttribute('height','340')")
    qr_png = os.path.join(SHOTS, "nilo-qr.png")
    qp.screenshot(path=qr_png)
    qp.close()
    kc = browser.new_context(viewport={"width": 1024, "height": 768}, locale="fa-IR")
    kp = kc.new_page()
    kp.on("console", lambda m: console_errors.append("kiosk-qr: " + m.text) if m.type == "error" else None)
    kp.goto(u("auth/login")); kp.fill("#username", "admin"); kp.fill("#password", "Admin@12345"); kp.click("button[type=submit]")
    kp.goto(u("kiosk"))
    kp.set_input_files("[data-qr-file]", qr_png)
    try:
        kp.wait_for_selector(f".kcard[data-card='{nilo_id}']", timeout=8000)
        found = True
    except Exception:
        found = False
    check("v4: uploaded QR image identifies the athlete (jsQR)", found, kp.inner_text("[data-result]")[:120])
    if found:
        cls = kp.locator(f".kcard input[name=class_id][value='{karate_id}']")
        check("v4: kiosk card lists today's class for the QR athlete", cls.count() == 1)
        if cls.count():
            cls.check()
        kp.click("[data-checkin-btn]")
        kp.wait_for_selector("[data-done]:not([hidden]), .kcard-note", timeout=6000)
        note = kp.locator(".kcard-note").all_inner_texts()
        check("v4: QR check-in confirmed", not note and "نیلوفر" in kp.inner_text("[data-done-name]"), " ".join(note))
    kp.goto(u("kiosk/today"))
    check("v4: today's check-ins list both athletes", kp.locator("text=امیر").count() >= 1 and kp.locator("text=نیلوفر").count() >= 1)
    kc.close()

    # notifications bell: the online payment notified the admins
    page.goto(u("dashboard"))
    check("v4: bell shows unread count", page.locator("[data-bell-count]:not([hidden])").count() == 1, page.inner_text("[data-bell]"))
    page.click("[data-bell]")
    check("v4: notifications list the online payment", page.locator(".notif-payment").count() >= 1)
    shot4(page, "notifications-desktop-light")
    page.click("form[action*='notifications/read'] button:has-text('همه خوانده شد')")
    page.wait_for_load_state()
    check("v4: mark all read clears the bell", page.locator("[data-bell-count]:not([hidden])").count() == 0)
    cnt = page.request.get(u("notifications/count"))
    check("v4: count endpoint answers JSON", cnt.status == 200 and "json" in cnt.headers.get("content-type", ""), str(cnt.status))

    # reports & payroll + CSV
    page.goto(u("coaches"))
    page.locator("tr:has-text('سارا محمدی') a[href*='coaches/form']").first.click()
    page.select_option("#pay_mode", "session"); page.fill("#pay_rate", "۲۵۰۰۰۰")
    page.click("form.form-grid button[type=submit]")
    check("v4: coach pay rate saved", "ذخیره" in flash(page), flash(page))
    for tab in ("attendance", "members", "revenue", "payroll"):
        page.goto(u("analytics", tab=tab))
        check(f"v4: reports tab {tab} renders", page.locator(".tab[aria-current=page]").count() == 1)
        if tab in ("payroll", "revenue"):
            shot4(page, f"reports-{tab}-desktop-light")
    page.goto(u("analytics", tab="payroll"))
    check("v4: payroll lists the coach with a statement link", page.locator("a[href*='analytics/statement']").count() >= 1)
    for typ, head in [("payroll", "حق‌الزحمه"), ("revenue", "درآمد"), ("attendance", "نرخ حضور"), ("coaches", "مربی"), ("members", "ریزش")]:
        r = page.request.get(u("analytics/csv", type=typ))
        body = r.body().decode("utf-8", "replace")
        check(f"v4: CSV {typ}: text/csv, BOM, Persian header", r.status == 200 and "csv" in r.headers.get("content-type", "") and body.startswith("\ufeff") and head in body.splitlines()[0],
              f"{r.status} {r.headers.get('content-type')} {body[:60]!r}")
    r = page.request.get(u("analytics/csv", type="nope"))
    check("v4: unknown CSV type -> 404", r.status == 404, str(r.status))
    st = page.locator("a[href*='analytics/statement']").first.get_attribute("href")
    page.goto(st if st.startswith("http") else BASE + st.lstrip("./"))
    check("v4: printable coach statement", page.locator("text=سارا محمدی").count() >= 1)
    page.goto(u("pay/transactions"))
    check("v4: admin sees the online transaction as paid", page.locator("text=موفق").count() >= 1)
    shot4(page, "pay-transactions-desktop-light")

    # PWA basics
    mf = page.request.get(u("pwa/manifest", app="staff"))
    check("v4: manifest served as JSON with icons", mf.status == 200 and "manifest+json" in mf.headers.get("content-type", "") and "icon-192" in mf.text(), str(mf.status))
    sw = page.request.get(BASE + "sw.js")
    check("v4: service worker script served", sw.status == 200 and "javascript" in sw.headers.get("content-type", ""), sw.headers.get("content-type", ""))
    off = page.request.get(BASE + "offline.html")
    check("v4: offline page available", off.status == 200 and "rtl" in off.text())

    # dark desktop shots of reports + notifications
    dk = browser.new_context(viewport={"width": 1366, "height": 860}, locale="fa-IR", color_scheme="dark")
    dp = dk.new_page()
    dp.goto(u("auth/login")); dp.fill("#username", "admin"); dp.fill("#password", "Admin@12345"); dp.click("button[type=submit]")
    dp.evaluate("localStorage.removeItem('gym-theme')")
    for r_, q_, name in [("analytics", {"tab": "payroll"}, "reports-payroll-desktop-dark"), ("analytics", {"tab": "revenue"}, "reports-revenue-desktop-dark"),
                         ("notifications", {}, "notifications-desktop-dark"), ("plans", {}, "plans-desktop-dark"), ("pay/transactions", {}, "pay-transactions-desktop-dark")]:
        dp.goto(u(r_, **q_))
        shot4(dp, name)
    dk.close()
    mq4 = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale="fa-IR")
    m4 = mq4.new_page()
    m4.goto(u("auth/login")); m4.fill("#username", "admin"); m4.fill("#password", "Admin@12345"); m4.click("button[type=submit]")
    for r_, q_ in [("analytics", {"tab": "payroll"}), ("analytics", {"tab": "revenue"}), ("notifications", {}), ("plans", {}), ("pay/transactions", {}), ("kiosk", {})]:
        m4.goto(u(r_, **q_))
        check(f"v4: mobile {r_} {q_.get('tab', '')} has no horizontal overflow", no_overflow(m4))
    mq4.close()

    with page.expect_navigation():
        page.click("form[action*='auth/logout'] button")
    check("logout", page.locator("#username").count() > 0)

    # ---------------- Coach role ----------------
    page.fill("#username", "sara"); page.fill("#password", "Coach@12345"); page.click("button[type=submit]")
    page.wait_for_selector(".kpi-strip")
    check("coach login", page.locator(".kpi-strip").count() > 0, page.url)
    navs = page.locator(".nav-link").all_inner_texts()
    check("coach nav limited (no sports/coaches/enrollments)", not any(x in " ".join(navs) for x in ["مربیان", "رشته‌های ورزشی", "ثبت‌نام کلاس"]), " ".join(navs))
    shot(page, "22-coach-dashboard")
    page.goto(u("classes"))
    check("coach sees only own class", page.locator(".class-tile").count() == 1, str(page.locator(".class-tile").count()))
    page.goto(u("athletes"))
    rows = page.locator("tbody tr").count()
    check("coach sees only athletes in own classes (2)", rows == 2, str(rows))
    for route, q in [("sports", {}), ("coaches", {}), ("enrollments", {}), ("athletes/form", {}), ("classes/show", {"id": body_id}),
                     ("athletes/show", {"id": hosein_id}), ("attendance", {"class": body_id})]:
        r = page.request.get(u(route, **q))
        check(f"coach blocked from {route} {q}", r.status == 403, str(r.status))
    for route, q in [("finance", {}), ("finance/payments", {}), ("finance/receipt", {"id": "1"}), ("reports", {}), ("reports/csv", {"type": "payments"}),
                     ("users", {}), ("settings", {}), ("system/upgrade", {})]:
        r = page.request.get(u(route, **q))
        check(f"coach denied finance/admin: {route}", r.status == 403, str(r.status))
    r = page.request.post(u("finance/payment"), form={"_csrf": page.locator("input[name=_csrf]").first.input_value(), "athlete_id": amir_id, "amount": "1000", "method": "cash"})
    check("coach cannot POST a payment", r.status == 403, str(r.status))
    page.goto(u("athletes/show", id=amir_id, tab="finance"))
    check("v3: coach sees own athlete's balance read-only", page.locator(".readonly-note").count() == 1 and page.locator(".ledger-summary").count() == 1)
    check("v3: coach finance tab has no pay / void / receipt controls",
          page.locator("form[action*='finance/payment'], [data-action*='void'], a[href*='finance/receipt'], #pay").count() == 0)
    shot(page, "v3-coach-readonly-finance")
    r = page.request.get(u("athletes/show", id=hosein_id, tab="finance"))
    check("v3: coach IDOR on another athlete's finance -> 403", r.status == 403, str(r.status))
    page.goto(u("dashboard"))
    check("v3: coach dashboard lists debts of own athletes", page.locator("#mydebt-h").count() == 1)
    shot(page, "v3-coach-dashboard")
    check("coach nav has no finance", page.locator(".nav-link:has-text('شهریه')").count() == 0)
    r = page.request.get(u("athletes/photo", id=amir_id))
    check("coach can see photo of own athlete", r.status == 200 and r.headers.get("content-type", "").startswith("image/"), str(r.status))
    page.goto(u("athletes/show", id=nilo_id))
    page.click("summary:has-text('ثبت ارزیابی جدید')")
    page.fill("#p-weight", "39.4"); page.fill("#p-notes", "ارزیابی مربی")
    page.click("form:has(#p-date) button[type=submit]")
    check("coach records progress for own athlete", "ثبت شد" in flash(page), flash(page))
    page.goto(u("attendance", **{"class": karate_id}))
    page.click("[data-mark-all=present]"); page.click("form.panel button[type=submit]")
    check("coach records attendance for own class", "ثبت شد" in flash(page), flash(page))

    # Mobile viewport
    m = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True)
    mp = m.new_page()
    mp.goto(BASE)
    mp.fill("#username", "admin"); mp.fill("#password", "Admin@12345"); mp.click("button[type=submit]")
    mp.wait_for_selector(".kpi-strip")
    shot(mp, "23-mobile-dashboard")
    overflow = mp.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
    check("no horizontal overflow on mobile dashboard", not overflow)
    mp.click("[data-nav-toggle]")
    mp.wait_for_timeout(350)
    shot(mp, "24-mobile-nav-open", full=False)
    mp.goto(u("athletes/show", id=amir_id))
    shot(mp, "25-mobile-athlete-profile")
    overflow = mp.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
    check("no horizontal overflow on mobile profile", not overflow)
    mp.goto(u("attendance", **{"class": karate_id}))
    shot(mp, "26-mobile-attendance")

    # Login rate limit (fresh context)
    rl = browser.new_context().new_page()
    for i in range(6):
        rl.goto(BASE + "index.php?r=auth/login")
        rl.fill("#username", "ratelimit-user"); rl.fill("#password", "x" * 8); rl.click("button[type=submit]")
    check("login rate limit locks after 5 failures", "۱۵ دقیقه" in rl.content())

    check("no browser console errors (CSP etc.)", not console_errors, " | ".join(console_errors[:5]))
    browser.close()

with open(os.path.join(SHOTS, "test-results.json"), "w") as f:
    json.dump(results, f, ensure_ascii=False, indent=1)
failed = [r for r in results if not r["ok"]]
print(f"\n{len(results) - len(failed)}/{len(results)} checks passed")
sys.exit(1 if failed else 0)
