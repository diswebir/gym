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
    page.wait_for_selector(".stat-grid")
    check("admin login -> dashboard", "r=dashboard" in page.url or page.locator(".stat-grid").count() > 0, page.url)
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
    page.click("form[action*='auth/logout'] button")
    check("logout", page.locator("#username").count() > 0)

    # ---------------- Coach role ----------------
    page.fill("#username", "sara"); page.fill("#password", "Coach@12345"); page.click("button[type=submit]")
    page.wait_for_selector(".stat-grid")
    check("coach login", page.locator(".stat-grid").count() > 0, page.url)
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
    mp.wait_for_selector(".stat-grid")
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
