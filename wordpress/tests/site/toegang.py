#!/usr/bin/env python3
"""Test de toegang zonder wachtwoord. Gebruik: python3 toegang.py <adres> <map van de site>. Alleen op een testsite."""
import functools, http.server, json, os, subprocess, sys, tempfile, threading, time, re
from playwright.sync_api import sync_playwright
B, SITE = sys.argv[1].rstrip("/"), sys.argv[2]; BRON = tempfile.mkdtemp(); fout = 0
def ok(n, c, x=""):
    global fout; print(("ok   " if c else "FOUT ") + n, "" if c else f" -> {str(x)[:400]}", flush=True); fout += not c
def php(code):
    r = subprocess.run(["sudo", "-u", "www-data", "php", "-r", f'define("DISABLE_WP_CRON",true); require "{SITE}/wp-load.php"; {code}'], capture_output=True, text=True); return r.stdout.strip() or r.stderr[-300:]
class Stil(http.server.SimpleHTTPRequestHandler):
    def log_message(self, *a): pass
srv = http.server.ThreadingHTTPServer(("127.0.0.1", 0), functools.partial(Stil, directory=BRON)); threading.Thread(target=srv.serve_forever, daemon=True).start()
MU = SITE + "/wp-content/mu-plugins/zz-toegang-proef.php"
open(MU, "w").write(f"<?php define('KLUSMAAT_UPDATES_BRON','http://127.0.0.1:{srv.server_port}/'); add_filter('klusmaat_beheer_bericht', function($k,$t){{ file_put_contents('/tmp/km-toegang.txt',$t); return true; }}, 5, 2);")
if os.path.exists("/tmp/km-toegang.txt"): os.remove("/tmp/km-toegang.txt")
def keur(k, s=600, **x): json.dump({"formaat": 1, "kenmerk": k, "tot": int(time.time()) + s} | x, open(BRON + "/toegang.json", "w"))
U = B + "/wp-login.php?action=klusmaat_toegang"
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"]); nieuw = lambda: b.new_context(viewport={"width": 390, "height": 844}).new_page()
        T = lambda q: q.inner_text("body")
        def druk(q):
            php('delete_transient("klusmaat_toegang_rem");'); q.click("text=Kijk of het is goedgekeurd"); q.wait_for_load_state()
        lees = lambda q: re.search(r"[0-9a-f]{64}", T(q))[0]
        a = nieuw(); a.goto(U); k = lees(a); a.reload(); ok("kenmerk blijft gelijk in deze browser", lees(a) == k)
        koek = [c for c in a.context.cookies() if c["name"] == "km_toegang"][0]; ok("koekje is onleesbaar voor scripts en staat niet op het scherm", koek["httpOnly"] and koek["value"] != k and koek["value"] not in a.content())
        druk(a); ok("zonder goedkeuring dicht", "wp-login" in a.url and "Nog niet goedgekeurd" in T(a))
        keur("0" * 64); druk(a); ok("goedkeuring voor een ander kenmerk: dicht", "wp-login" in a.url)
        keur(k, -5); druk(a); ok("verlopen: dicht", "wp-login" in a.url)
        keur(k, 86400); druk(a); ok("te lang geldig: dicht", "wp-login" in a.url)
        keur(k); c = nieuw(); c.goto(U); druk(c); ok("andere browser komt er niet mee binnen", "wp-login" in c.url)
        druk(a); ok("goedgekeurde browser is binnen", "page=klusmaat-updates" in a.url and "Toegang voor Claude" in T(a), a.url)
        ok("bericht naar de beheerder", os.path.exists("/tmp/km-toegang.txt") and "Claude is ingelogd" in open("/tmp/km-toegang.txt").read())
        ok("geen knoppen over de eigen toegang", "Toegang uitzetten" not in T(a))
        for p in ("klusmaat", "klusmaat-klussers", "klusmaat-instellingen", "klusmaat-lokaal", "klusmaat-beoordelingen", "klusmaat-chat"):
            r = a.goto(B + "/wp-admin/admin.php?page=" + p); ok("mag " + p, r.status == 200, r.status)
        for p in ("users.php", "user-new.php", "plugin-install.php", "plugins.php", "options-general.php", "options.php", "theme-editor.php", "plugin-editor.php", "export.php", "update-core.php?action=do-core-upgrade"):
            r = a.goto(B + "/wp-admin/" + p); ok("mag niet " + p, r.status == 403 or "geen toestemming" in T(a) or "not allowed" in T(a), r.status)
        a.context.storage_state(path="/tmp/km-st.json")
        d = b.new_context(); [d.add_cookies([koek])]; q = d.new_page(); q.goto(U); druk(q); ok("zelfde goedkeuring werkt geen tweede keer", "wp-login" in q.url)
        ok("inloggen met een wachtwoord kan niet", php('$id=\\Klusmaat\\Updates\\Stand::alles()["toegang_id"]; wp_set_password("proefproef",$id); $u=get_userdata($id); echo is_wp_error(wp_authenticate($u->user_login,"proefproef"))?"dicht":"open";') == "dicht")
        keur(k)
        m = nieuw(); m.goto(B + "/wp-login.php"); m.wait_for_timeout(600); m.fill("#user_login", "beheer"); m.fill("#user_pass", "beheer"); m.click("#wp-submit"); m.wait_for_load_state()
        # opnieuw binnen, daarna zet de beheerder het uit
        e = nieuw(); e.goto(U); keur(lees(e)); druk(e); ok("opnieuw toegang zonder hulp van de beheerder", "page=klusmaat-updates" in e.url, T(e)[:200])
        ok("nog steeds één account", php('echo count(get_users(["role"=>"klusmaat_claude"]));') == "1")
        m.goto(B + "/wp-admin/admin.php?page=klusmaat-updates"); ok("beheerder ziet dat Claude binnen is", "Nu ingelogd" in T(m)); m.screenshot(path="/home/claude/proef/u/toegang.png" if os.path.isdir("/home/claude/proef/u") else "/tmp/toegang.png")
        m.click("text=Toegang uitzetten"); m.wait_for_load_state(); e.goto(B + "/wp-admin/admin.php?page=klusmaat-updates"); ok("uitzetten: meteen buiten", "wp-login" in e.url, e.url)
        r = e.goto(U); ok("en de deur is dicht", r.status == 403)
        php('\\Klusmaat\\Updates\\Toegang::zetAan(true);'); b.close()
finally:
    os.remove(MU); srv.shutdown()
print(f"\n{fout} fout(en)"); sys.exit(1 if fout else 0)
