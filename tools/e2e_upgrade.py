#!/usr/bin/env python3
"""
Dev-only browser test of upgrading a REAL older install (v1 or v2) that already has data
(created by running tools/e2e.py against v1). Upload the new files over it first, keeping
config/ and storage/, then:

  BASE=http://127.0.0.1:8080/club/ SHOTS=./screens python3 tools/e2e_upgrade.py
"""
import os, sys
from playwright.sync_api import sync_playwright

BASE = os.environ.get("BASE", "http://127.0.0.1:8080/club/")
SHOTS = os.environ.get("SHOTS", "./screens")
os.makedirs(SHOTS, exist_ok=True)
ok = True


def check(name, cond, detail=""):
    global ok
    ok = ok and bool(cond)
    print(("PASS " if cond else "FAIL ") + name + (f" — {detail}" if detail and not cond else ""))


with sync_playwright() as p:
    b = p.chromium.launch()
    # A coach logging in before the admin upgrades sees a maintenance page, not errors.
    c = b.new_context(locale="fa-IR").new_page()
    c.goto(BASE + "index.php?r=auth/login")
    c.fill("#username", "sara"); c.fill("#password", "Coach@12345"); c.click("button[type=submit]")
    check("coach sees maintenance (503) while upgrade pending", "در حال به‌روزرسانی" in c.content())
    c.context.close()

    for vname, vp, mob in [("desktop", {"width": 1366, "height": 860}, False), ("mobile", {"width": 390, "height": 844}, True)]:
        ctx = b.new_context(viewport=vp, device_scale_factor=2 if mob else 1, is_mobile=mob, locale="fa-IR")
        pg = ctx.new_page()
        errors = []
        pg.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        pg.goto(BASE + "index.php?r=auth/login")
        pg.fill("#username", "admin"); pg.fill("#password", "Admin@12345"); pg.click("button[type=submit]")
        if vname == "desktop":
            check("admin lands on the upgrade screen", "system/upgrade" in pg.url, pg.url)
            pg.screenshot(path=os.path.join(SHOTS, "upgrade-before-desktop.png"))
            pg.click("form[action*='system/migrate'] button")
            pg.wait_for_load_state("networkidle")
            check("upgrade ran and redirected to dashboard", "r=dashboard" in pg.url and pg.locator(".kpi-strip").count() == 1, pg.url)
            check("success toast", "به‌روزرسانی انجام شد" in pg.locator(".toast").inner_text())
        pg.screenshot(path=os.path.join(SHOTS, f"upgrade-after-{vname}.png"), full_page=not mob)
        pg.goto(BASE + "index.php?r=athletes")
        check(f"[{vname}] v1 athletes still there", pg.locator("tbody tr").count() == 3, str(pg.locator("tbody tr").count()))
        pg.goto(BASE + "index.php?r=finance")
        check(f"[{vname}] finance module works on upgraded install", pg.locator(".kpi-strip").count() == 1)
        check(f"[{vname}] no console errors", not errors, " | ".join(errors[:3]))
        ctx.close()
    b.close()
sys.exit(0 if ok else 1)
