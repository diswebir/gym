#!/usr/bin/env python3
"""
Dev-only visual capture: logs in and screenshots a set of screens at desktop 1366 and
mobile 390, in light and dark themes. Used for before/after design reviews.

  BASE=http://127.0.0.1:8080/club/ OUT=./screens/phase2/after USER=admin PASS=Admin@12345 \
  PAGES="dashboard athletes athletes/show?id=1" python3 tools/shots.py
"""
import os, re
from playwright.sync_api import sync_playwright

BASE = os.environ.get("BASE", "http://127.0.0.1:8080/club/")
OUT = os.environ.get("OUT", "./shots")
USER = os.environ.get("USER_NAME", "admin")
PASS = os.environ.get("PASS", "Admin@12345")
PAGES = os.environ.get("PAGES", "dashboard athletes classes").split()
FULL = os.environ.get("FULL", "1") == "1"
os.makedirs(OUT, exist_ok=True)

VIEWS = [("desktop", {"width": 1366, "height": 860}, 1, False), ("mobile", {"width": 390, "height": 844}, 2, True)]

with sync_playwright() as p:
    b = p.chromium.launch()
    # Guest screens first (login), both themes and sizes.
    for vname, vp, dpr, mob in VIEWS:
        for theme in ("light", "dark"):
            ctx = b.new_context(viewport=vp, device_scale_factor=dpr, is_mobile=mob, has_touch=mob,
                                locale="fa-IR", color_scheme=theme)
            pg = ctx.new_page()
            pg.goto(BASE + "index.php?r=auth/login")
            pg.wait_for_timeout(250)
            pg.screenshot(path=os.path.join(OUT, f"login-{vname}-{theme}.png"), full_page=False)
            pg.fill("#username", USER); pg.fill("#password", PASS); pg.click("button[type=submit]")
            pg.wait_for_load_state("networkidle")
            for spec in PAGES:
                route, _, qs = spec.partition("?")
                pg.goto(BASE + "index.php?r=" + route + ("&" + qs if qs else ""))
                pg.wait_for_timeout(200)
                slug = re.sub(r"[^a-z0-9]+", "-", spec.lower()).strip("-")
                pg.screenshot(path=os.path.join(OUT, f"{slug}-{vname}-{theme}.png"), full_page=FULL and not mob)
            ctx.close()
    b.close()
print("saved to", OUT)
