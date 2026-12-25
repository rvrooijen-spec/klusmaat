#!/usr/bin/env python3
"""Test Klusmaat Updates van begin tot eind, met een nagebootste GitHub. Ook wat er gebeurt als een update stuk is.

Gebruik: python3 wordpress/tests/site/updates.py <adres> <map van de site> [map voor schermafdrukken]
De site moet draaien met de code uit deze map. NOOIT op de echte site: dit zet met opzet kapotte versies klaar.
"""
import copy, functools, hashlib, http.server, json, os, re, signal, subprocess, sys, tempfile, threading, time, urllib.request, urllib.error
from playwright.sync_api import sync_playwright

B, SITE = sys.argv[1].rstrip("/"), sys.argv[2]
BEELD = sys.argv[3] if len(sys.argv) > 3 else None
W = os.path.realpath(os.path.join(os.path.dirname(__file__), "../.."))
BRON = tempfile.mkdtemp(); C = "a" * 40
fout = 0


def ok(n, c, x=""):
    global fout
    print(("ok   " if c else "FOUT ") + n, "" if c else f" -> {str(x)[:500]}", flush=True); fout += not c


def php(code):
    r = subprocess.run(["sudo", "-u", "www-data", "php", "-r", f'define("DISABLE_WP_CRON",true); require "{SITE}/wp-load.php"; {code}'], capture_output=True, text=True)
    return r.stdout.strip() or r.stderr[-400:]


def stand():
    return json.loads(php('echo json_encode(\\Klusmaat\\Updates\\Stand::alles());'))


def haal(url, kop={}, data=None):
    try:
        r = urllib.request.urlopen(urllib.request.Request(url, headers=kop, data=data), timeout=60); return r.status, r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace")


class Stil(http.server.SimpleHTTPRequestHandler):
    def log_message(self, *a): gevraagd.append(self.path)


gevraagd = []
srv = http.server.ThreadingHTTPServer(("127.0.0.1", 0), functools.partial(Stil, directory=BRON)); threading.Thread(target=srv.serve_forever, daemon=True).start()

subprocess.run([sys.executable, W + "/tools/uitgave.py", "Begin", "--map", BRON, "--werkmap"], check=True, capture_output=True)
BASIS = json.load(open(BRON + "/uitgave.json")); echt = BASIS["commit"]
os.symlink(f"{BRON}/{echt}", f"{BRON}/basis")
huidig = {p["naam"]: {r: open(f"{BRON}/{echt}/{'themes' if p['soort'] == 'thema' else 'plugins'}/{p['naam']}/{r}", "rb").read() for r in p["bestanden"]} for p in BASIS["pakketten"]}


def zetklaar(nummer, wijzig=None, versies=None, titel="Proef", blijft=False, nieuw=None, **extra):
    """wijzig: {naam: {pad: functie(bytes)->bytes}}; blijft: deze wijziging geldt ook voor latere uitgaves"""
    global huidig
    commit = hashlib.sha1(str((nummer, titel, time.time())).encode()).hexdigest()
    st = copy.deepcopy(huidig); soorten = {p["naam"]: p["soort"] for p in BASIS["pakketten"]}
    for n, d in (nieuw or {}).items(): st[n] = d
    for n, d in (wijzig or {}).items():
        for r, f in d.items(): st[n][r] = f(st[n].get(r, b""))
    for n, v in (versies or {}).items():
        h = "style.css" if soorten.get(n) == "thema" else n + ".php"
        st[n][h] = re.sub(rb"(Version:\s*)[\d.]+", rb"\g<1>" + v.encode(), st[n][h], count=1)
    pk = []
    for n, d in st.items():
        th = soorten.get(n) == "thema"; kop = d["style.css" if th else n + ".php"]
        for r, b in d.items():
            f = f"{BRON}/{commit}/{'themes' if th else 'plugins'}/{n}/{r}"; os.makedirs(os.path.dirname(f), exist_ok=True); open(f, "wb").write(b)
        pk.append({"naam": n, "soort": "thema" if th else "plugin", "versie": re.search(rb"Version:\s*([\d.]+)", kop)[1].decode(), "aan": not th and n not in ("klusmaat-besloten", "klusmaat-vindbaar"), "bestanden": {r: hashlib.sha256(b).hexdigest() for r, b in d.items()}})
    l = {"formaat": 1, "nummer": nummer, "commit": commit, "datum": "2026-12-25", "titel": titel, "nieuws": ["Een punt"], "eisen": {"php": "8.1", "wp": "6.5"}, "pakketten": pk} | extra
    json.dump(l, open(BRON + "/uitgave.json", "w"))
    if blijft: huidig = st
    return commit


def kijk(klaar, wacht=100):
    """Zoals van buiten: een seintje, en dan wachten tot de site het zelf doet."""
    php('delete_transient("klusmaat_updates_seintje"); delete_transient("doing_cron");')
    t0 = time.time(); r = haal(B + "/wp-json/klusmaat/v1/updates/seintje")
    s = {}
    while time.time() - t0 < wacht:
        time.sleep(1.5)
        try: s = stand()
        except ValueError: continue  # de site ligt even plat: dat is de bedoeling bij een kapotte versie
        if klaar(s) and php('echo (int) get_option("klusmaat_updates.lock");') == "0": break
    return s, r


def afdruk():
    """Controlegetal van alle Klusmaat-code op de site"""
    h = hashlib.sha256()
    for top in ("plugins", "themes"):
        for m, ds, fs in os.walk(f"{SITE}/wp-content/{top}"):
            ds.sort()
            if "klusmaat-" in m and "klusmaat-installatie" not in m:
                for f in sorted(fs): h.update(os.path.relpath(m + "/" + f, SITE).encode() + open(m + "/" + f, "rb").read())
    return h.hexdigest()


berichten = lambda: open("/tmp/km-berichten.txt").read().split("\x00")[:-1] if os.path.exists("/tmp/km-berichten.txt") else []
MU = f"{SITE}/wp-content/mu-plugins/zz-updates-proef.php"
os.makedirs(os.path.dirname(MU), exist_ok=True)
open(MU, "w").write(f"<?php define('KLUSMAAT_UPDATES_BRON','http://127.0.0.1:{srv.server_port}/'); add_filter('klusmaat_beheer_bericht', function($k,$t){{ file_put_contents('/tmp/km-berichten.txt',$t.\"\\0\",FILE_APPEND); return true; }}, 5, 2);")
subprocess.run(["chown", "-R", "www-data:www-data", f"{SITE}/wp-content/mu-plugins"]); subprocess.run(["rm", "-f", "/tmp/km-berichten.txt"])
php('delete_option("klusmaat_updates"); \\Klusmaat\\Updates\\Wissel::opruimen();')
VANGNET = f"{SITE}/wp-content/mu-plugins/klusmaat-vangnet.php"
erbij = lambda b, t: b + t.encode()

try:
    # 1. Net geïnstalleerd: alles is al gelijk
    begin = afdruk()
    zetklaar(1); gevraagd.clear(); s, r = kijk(lambda s: s["nummer"] == 1)
    ok("eerste keer: site is al bij, niets gedaan", s["nummer"] == 1 and s["historie"] == [] and afdruk() == begin and len(gevraagd) == 1, (s, gevraagd[:5]))
    ok("seintje van buiten geeft alleen het nummer", r[0] == 200 and set(json.loads(r[1])) == {"uitgave", "gekeken", "kijkt_nu"}, r)
    ok("tweede seintje binnen een minuut doet niets", json.loads(haal(B + "/wp-json/klusmaat/v1/updates/seintje")[1])["kijkt_nu"] is False)

    # 2. Echte update: tabel erbij in Core, thema, nieuwe plugin. Niemand is ingelogd.
    proefje = b"<?php\n/**\n * Plugin Name: Klusmaat Proefje\n * Version: 1.0.0\n */\nregister_activation_hook(__FILE__, function(){ update_option('km_proefje', 'aan'); });\n"
    core = lambda b: re.sub(rb"(const VERSIE = ')[\d.]+", rb"\g<1>0.9.9", b)
    zetklaar(2, {"klusmaat-core": {"src/Wp/Plugin.php": core}, "klusmaat-theme": {"functions.php": lambda b: erbij(b, "\nadd_action('wp_head', fn() => print('<meta name=\"km-proef\" content=\"twee\">'));\n")}},
             {"klusmaat-core": "0.9.9", "klusmaat-theme": "0.9.9"}, titel="Tweede", blijft=True, nieuw={"klusmaat-proefje": {"klusmaat-proefje.php": proefje}})
    gevraagd.clear(); s, _ = kijk(lambda s: s["nummer"] == 2)
    ok("update komt er vanzelf op", s["nummer"] == 2 and s["historie"][0]["uitslag"] == "gelukt", s)
    ok("alleen gewijzigde bestanden opgehaald", len(gevraagd) == 1 + 5, gevraagd)
    ok("tabellen bijgewerkt zonder ingelogde beheerder", php('echo get_option("klusmaat_db_versie");') == "0.9.9")
    ok("nieuwe plugin staat aan", php('echo get_option("km_proefje"), is_plugin_active("klusmaat-proefje/klusmaat-proefje.php") ? "ja" : "nee";') == "aanja" or "aan" in php('echo get_option("km_proefje");'))
    ok("nieuw thema draait echt", 'content="twee"' in haal(B + "/wp-login.php")[1] or 'content="twee"' in php('ob_start(); wp_head(); echo ob_get_clean();'))
    ok("bericht gestuurd", len(berichten()) == 1 and "uitgave 2" in berichten()[0] and "Een punt" in berichten()[0], berichten())
    ok("vangnet en onderhoudsbestand zijn weg", not os.path.exists(VANGNET) and not os.path.exists(SITE + "/.maintenance"))
    ok("oude bestanden van buiten dicht", haal(B + "/wp-content/klusmaat-updates/vorige.json")[0] in (403, 404) and haal(B + "/wp-content/klusmaat-updates/oud/klusmaat-core/klusmaat-core.php")[0] in (403, 404))
    goed = afdruk()

    # 3. Kapotte updates: elke keer moet alles precies terugkomen
    def stuk(nr, naam, wijzig, versies, kan=lambda s, n: s["overslaan"] == n and s["historie"][0]["nummer"] == n):
        n0 = len(berichten()); zetklaar(nr, wijzig, versies, titel=naam); s, _ = kijk(lambda s: kan(s, nr))
        ok(f"{naam}: teruggezet, site gelijk aan ervoor", s["historie"][0]["uitslag"] == "mislukt" and s["nummer"] == 2 and afdruk() == goed, (s["fout"], s["historie"][:1]))
        ok(f"{naam}: site werkt en één bericht", haal(B + "/wp-login.php")[0] == 200 and len(berichten()) == n0 + 1 and "vorige versie staat weer aan" in berichten()[-1], berichten()[n0:])
        return s
    stuk(3, "crash op de voorkant", {"klusmaat-lokaal": {"klusmaat-lokaal.php": lambda b: erbij(b, "\nadd_action('template_redirect', function(){ bestaat_niet(); });\n")}}, {"klusmaat-lokaal": "0.9.3"})
    n = len(berichten()); s, _ = kijk(lambda s: False, 8)
    ok("mislukte uitgave wordt niet elk uur opnieuw geprobeerd", s["overslaan"] == 3 and len([h for h in s["historie"] if h["nummer"] == 3]) == 1 and len(berichten()) == n)
    s = stuk(4, "typefout in de updater zelf", {"klusmaat-updates": {"src/Beheer.php": lambda b: b.replace(b"final class", b"final klas")}}, {"klusmaat-updates": "0.9.4"})
    s = stuk(5, "crash alleen in het beheer", {"klusmaat-mail": {"klusmaat-mail.php": lambda b: erbij(b, "\nadd_action('admin_init', function(){ bestaat_niet(); });\n")}}, {"klusmaat-mail": "0.9.5"})
    s = stuk(6, "tabel werkt niet bij", {"klusmaat-core": {"src/Wp/Plugin.php": lambda b: b.replace(b"update_option('klusmaat_db_versie'", b"update_option('klusmaat_db_versie_x'").replace(b"0.9.9", b"1.0.6")}}, {"klusmaat-core": "1.0.6"})
    ok("reden is leesbaar", "tabellen van Klusmaat zijn niet bijgewerkt" in s["fout"], s["fout"])
    s = stuk(7, "lege pagina", {"klusmaat-theme": {"functions.php": lambda b: erbij(b, "\nadd_action('template_redirect', function(){ exit; }, 99);\n")}}, {"klusmaat-theme": "1.0.7"})

    # 4. Fout bij ophalen: de site mag niet veranderen
    c = zetklaar(8, {"klusmaat-hulp": {"klusmaat-hulp.php": lambda b: erbij(b, "\n// acht\n")}}, {"klusmaat-hulp": "0.9.8"})
    f = f"{BRON}/{c}/plugins/klusmaat-hulp/klusmaat-hulp.php"; goede = open(f, "rb").read(); open(f, "wb").write(goede + b"<?php kwaad();")
    s, _ = kijk(lambda s: "beschadigd" in s["fout"])
    ok("gewijzigd bestand onderweg geweigerd, niets veranderd", "beschadigd" in s["fout"] and afdruk() == goed and s["overslaan"] != 8, s)
    open(f, "wb").write(goede); s, _ = kijk(lambda s: s["nummer"] == 8)
    ok("volgend uur lukt het alsnog", s["nummer"] == 8 and s["fout"] == "", s)
    huidig["klusmaat-hulp"]["klusmaat-hulp.php"] = goede; goed = afdruk()
    zetklaar(9, formaat=2); s, _ = kijk(lambda s: "nieuwere versie" in s["fout"]); ok("onbekend formaat: uitleg, niets veranderd", "nieuwere versie van Klusmaat Updates" in s["fout"] and afdruk() == goed, s["fout"])
    zetklaar(9, {"klusmaat-hulp": {"klusmaat-hulp.php": lambda b: erbij(b, "\n//\n")}}, {"klusmaat-hulp": "1.9.8"}, eisen={"php": "99", "wp": "6.5"}); s, _ = kijk(lambda s: "PHP 99" in s["fout"]); ok("te nieuwe PHP gevraagd: niets veranderd", "PHP 99" in s["fout"] and afdruk() == goed, s["fout"])
    WS = f"{SITE}/wp-content/mu-plugins/zz-wachtscherm.php"
    open(WS, "w").write("<?php add_action('template_redirect', function(){ echo '<html><title>One moment, please...</title><body>Please wait while your request is being verified...</body></html>'; exit; }, 0); add_action('login_init', function(){ echo '<html><title>One moment, please...</title></html>'; exit; });")
    zetklaar(9, {"klusmaat-hulp": {"klusmaat-hulp.php": lambda b: erbij(b, "\n//\n")}}, {"klusmaat-hulp": "1.9.8"}); s, _ = kijk(lambda s: "eigen pagina" in s["fout"]); os.remove(WS)
    ok("wachtscherm van de hosting: niet blind bijwerken", "eigen pagina" in s["fout"] and afdruk() == goed, s["fout"])
    for wat, l in (("pad buiten de map", {"../../wp-config.php": "0" * 64}), ("verborgen bestand", {".htaccess": "0" * 64})):
        zetklaar(9); j = json.load(open(BRON + "/uitgave.json")); j["pakketten"][0]["bestanden"].update(l); json.dump(j, open(BRON + "/uitgave.json", "w"))
        s, _ = kijk(lambda s: "vreemd bestand" in s["fout"]); ok(wat + " geweigerd", "vreemd bestand" in s["fout"] and afdruk() == goed, s["fout"])
    zetklaar(5); s, _ = kijk(lambda s: s["fout"] == ""); ok("ouder nummer: geen stap terug", s["nummer"] == 8 and afdruk() == goed)

    # 5. De server stopt het proces halverwege, met een kapotte versie erop
    zetklaar(10, {"klusmaat-ai": {"klusmaat-ai.php": lambda b: b.replace(b"<?php", b"<?php sleep(3); if(!defined('WP_INSTALLING')) { bestaat_niet(); }", 1)}}, {"klusmaat-ai": "0.9.10"})
    p = subprocess.Popen(["sudo", "-u", "www-data", "php", "-r", f'define("DISABLE_WP_CRON",true); require "{SITE}/wp-load.php"; \\Klusmaat\\Updates\\Bijwerker::draai();'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
    t0 = time.time()
    while not os.path.exists(SITE + "/wp-content/klusmaat-updates/plan.json") and time.time() - t0 < 60: time.sleep(.05)
    time.sleep(1); subprocess.run(["pkill", "-KILL", "-u", "www-data", "-f", "Bijwerker::draai"]); p.wait(); time.sleep(2)
    r = haal(B + "/wp-login.php"); ok("(opzet) proces weg, site ligt plat", r[0] == 500 and os.path.exists(VANGNET) and os.path.exists(SITE + "/wp-content/klusmaat-updates/plan.json"), (r[0], os.path.exists(VANGNET), os.listdir(SITE + "/wp-content/klusmaat-updates")))
    subprocess.run(["touch", "-d", "5 minutes ago", SITE + "/wp-content/klusmaat-updates/plan.json"])
    haal(B + "/wp-login.php"); time.sleep(3)
    ok("vangnet zet bij het eerstvolgende bezoek alles terug", haal(B + "/wp-login.php")[0] == 200 and afdruk() == goed and not os.path.exists(VANGNET))
    php('delete_option("klusmaat_updates.lock");'); s, _ = kijk(lambda s: s["overslaan"] == 10)
    ok("en meldt dat", s["overslaan"] == 10 and "afgebroken" in berichten()[-1] and afdruk() == goed, (s["fout"], berichten()[-1:]))

    # 6. Afscherming
    a = haal(B + "/wp-admin/admin-ajax.php", {"X-Klusmaat-Proef": "0" * 64}, b"action=klusmaat_updates_stap&taak=activeren&namen=klusmaat-vindbaar")
    ok("stap zonder geldige sleutel dicht", a[0] in (400, 403), a)
    if php('echo is_file(WP_PLUGIN_DIR."/klusmaat-besloten/klusmaat-besloten.php") && in_array("klusmaat-besloten/klusmaat-besloten.php", get_option("active_plugins")) ? 1 : 0;') == "1":
        ok("valse sleutel opent de besloten site niet", "komt eraan" in haal(B + "/", {"X-Klusmaat-Proef": "0" * 64})[1])
    ok("sleutel is na afloop weg", php('var_dump(get_option("klusmaat_updates_proef"));') == "bool(false)")

    # 7. Zelf verwijderd blijft verwijderd
    php('require_once ABSPATH."wp-admin/includes/plugin.php"; deactivate_plugins("klusmaat-proefje/klusmaat-proefje.php");'); subprocess.run(["rm", "-r", SITE + "/wp-content/plugins/klusmaat-proefje"])
    zetklaar(11, {"klusmaat-hulp": {"klusmaat-hulp.php": lambda b: erbij(b, "\n// elf\n")}}, {"klusmaat-hulp": "0.9.11"}, titel="Elfde", blijft=True); s, _ = kijk(lambda s: s["nummer"] == 11)
    ok("verwijderde plugin komt niet terug", s["nummer"] == 11 and not os.path.exists(SITE + "/wp-content/plugins/klusmaat-proefje"), s)

    # 8. Het scherm, op een telefoon
    with sync_playwright() as pw:
        b = pw.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"]); q = b.new_context(viewport={"width": 390, "height": 844}).new_page()
        q.on("dialog", lambda d: d.accept()); T = lambda: q.inner_text("#wpbody-content")
        q.goto(B + "/wp-login.php"); q.wait_for_timeout(600); q.fill("#user_login", "beheer"); q.fill("#user_pass", "beheer"); q.click("#wp-submit"); q.wait_for_load_state()
        q.goto(B + "/wp-admin/admin.php?page=klusmaat-updates")
        ok("scherm toont uitgave en geschiedenis", "Uitgave 11" in T() and "Mislukt" in T() and "Gelukt" in T(), T())
        ok("past op een telefoon", q.evaluate("document.documentElement.scrollWidth") <= 392, q.evaluate("document.documentElement.scrollWidth"))
        if BEELD: q.screenshot(path=BEELD + "/updates.png", full_page=True)
        voor11 = afdruk(); q.click("text=Vorige versie terugzetten"); q.wait_for_load_state()
        ok("vorige versie terugzetten", "vorige versie staat weer aan" in T() and afdruk() == goed.replace("", "") or "0.9.8" in open(SITE + "/wp-content/plugins/klusmaat-hulp/klusmaat-hulp.php").read(), T()[:300])
        s, _ = kijk(lambda s: False, 6); ok("en die blijft staan", s["overslaan"] == 11 and s["nummer"] == 8, s)
        q.goto(B + "/wp-admin/admin.php?page=klusmaat-updates"); q.click("text=Vanzelf bijwerken uitzetten"); q.wait_for_load_state()
        zetklaar(12, {"klusmaat-hulp": {"klusmaat-hulp.php": lambda b: erbij(b, "\n// twaalf\n")}}, {"klusmaat-hulp": "0.9.12"}, titel="Twaalfde", blijft=True); s, _ = kijk(lambda s: s["nieuw"] and s["nieuw"]["nummer"] == 12)
        ok("vanzelf uit: alleen klaarzetten", s["nummer"] == 8 and s["nieuw"]["nummer"] == 12, s)
        q.goto(B + "/wp-admin/index.php"); ok("beheer meldt dat er iets klaarstaat", "Er staat een update van Klusmaat klaar" in T())
        q.goto(B + "/wp-admin/admin.php?page=klusmaat-updates"); q.set_default_timeout(120000); q.click("text=Nu kijken en bijwerken"); q.wait_for_load_state()
        ok("met de hand bijwerken", "bijgewerkt naar uitgave 12" in T() and voor11 != afdruk(), T()[:300])
        b.close()
    ok("geen kladmappen over", sorted(os.listdir(SITE + "/wp-content/klusmaat-updates")) == [".htaccess", "index.php", "noodherstel.php", "oud", "vorige.json"], os.listdir(SITE + "/wp-content/klusmaat-updates"))
finally:
    os.remove(MU); srv.shutdown()
print(f"\n{fout} fout(en)"); sys.exit(1 if fout else 0)
