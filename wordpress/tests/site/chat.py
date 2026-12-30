#!/usr/bin/env python3
"""Test de chat van begin tot eind op de testsite, met een nagebootste Telegram-server.

Gebruik: python3 wordpress/tests/site/chat.py <map van opzetten.sh> [http://localhost:8099] [map voor schermafdrukken]
Nodig: playwright en Chrome. Er gaat niets naar het echte Telegram. Wist de bestaande chatgegevens van de testsite.
"""
import io, json, os, re, subprocess, sys, threading, time, urllib.error, urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from PIL import Image
from playwright.sync_api import sync_playwright

MAP = sys.argv[1]
BASIS = (sys.argv[2] if len(sys.argv) > 2 else "http://localhost:8099").rstrip("/")
BEELD = sys.argv[3] if len(sys.argv) > 3 else None
TOKEN = "123456789:" + "NEP" * 12
IK = 777
verstuurd, updates, stuk, foto_weiger = [], [], [False], [False]
teller = {"bericht": 100, "update": 1}


class Nep(BaseHTTPRequestHandler):
    def do_POST(self):
        ruw = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        m = self.path.rsplit("/", 1)[1]
        if m == "sendPhoto":
            d = {}
            for deel in ruw.split(b"\r\n--" + ruw[2:ruw.index(b"\r\n")]):
                kop, _, inhoud = deel.partition(b"\r\n\r\n")
                n = re.search(rb'name="(\w+)"', kop)
                if n:
                    d[n[1].decode()] = inhoud if n[1] == b"photo" else inhoud.decode()
            d = {"chat_id": int(d["chat_id"]), "text": d["caption"], "foto": d["photo"], "reply_markup": json.loads(d.get("reply_markup", "{}"))}
        else:
            d = json.loads(ruw or b"{}")
        code, r = 200, True
        if TOKEN not in self.path:
            code, r = 401, None
        elif m == "getMe":
            r = {"id": 1, "username": "klusmaat_test_bot"}
        elif m == "sendPhoto" and foto_weiger[0]:
            code, r = 400, None
        elif m in ("sendMessage", "sendPhoto"):
            if stuk[0]:
                code, r = 500, None
            else:
                teller["bericht"] += 1
                verstuurd.append({"id": teller["bericht"], **d})
                r = {"message_id": teller["bericht"]}
        elif m == "getUpdates":
            r = [u for u in updates if u["update_id"] >= d.get("offset", 0)]
        self.send_response(code)
        self.end_headers()
        self.wfile.write(json.dumps({"ok": code == 200, "result": r, "description": "nepfout"}).encode())

    def log_message(self, *a):
        pass


def update(tekst, op=None, van=IK):
    teller["update"] += 1
    teller["bericht"] += 1
    m = {"message_id": teller["bericht"], "chat": {"id": van, "type": "private"}, "from": {"first_name": "Test"}, "text": tekst}
    if op:
        m["reply_to_message"] = {"message_id": op}
    return {"update_id": teller["update"], "message": m}


def wp(*a):
    return subprocess.run(["php", f"{MAP}/wp-cli.phar", "--allow-root", f"--path={MAP}/wp", *a], capture_output=True, text=True, check=True).stdout.strip()


def http(pad, data=None, kop=None):
    q = urllib.request.Request(BASIS + pad, data=None if data is None else json.dumps(data).encode(), headers={"Content-Type": "application/json", **(kop or {})})
    try:
        r = urllib.request.urlopen(q, timeout=30)
        return r.status, r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()


fouten = []


def ok(naam, klopt):
    print(("  ok    " if klopt else "  FOUT  ") + naam)
    if not klopt:
        fouten.append(naam)


def wacht(f, s=12):
    eind = time.time() + s
    while time.time() < eind:
        if f():
            return True
        time.sleep(0.2)
    return False


def leeg_remmen():
    wp("db", "query", "DELETE FROM wp_options WHERE option_name LIKE '%km_rl_%'")


API = "/wp-json/klusmaat-chat/v1/berichten"
nep = ThreadingHTTPServer(("127.0.0.1", 0), Nep)
threading.Thread(target=nep.serve_forever, daemon=True).start()
os.makedirs(f"{MAP}/wp/wp-content/mu-plugins", exist_ok=True)
MU = f"{MAP}/wp/wp-content/mu-plugins/km-chat-nep.php"
open(MU, "w").write(f"<?php add_filter('klusmaat_chat_api', fn() => 'http://127.0.0.1:{nep.server_port}');")
try:
    wp("db", "query", "DELETE FROM wp_klusmaat_chat_gesprek; DELETE FROM wp_klusmaat_chat_bericht; DELETE FROM wp_options WHERE option_name IN ('klusmaat_chat','klusmaat_chat_telegram','klusmaat_chat_fout','klusmaat_chat_gehaald')")
    leeg_remmen()
    ok("zonder koppeling staat er geen chat op de site", 'id="km-chat"' not in http("/")[1])
    ok("zonder koppeling neemt de API niets aan", http(API, {"tekst": "hoi"})[0] == 503)

    with sync_playwright() as p:
        b = p.chromium.launch(executable_path=os.environ.get("CHROME", "/usr/bin/google-chrome"), args=["--no-sandbox"])
        # Koppelen via het beheer
        a = b.new_context(viewport={"width": 1280, "height": 1000}).new_page()
        a.goto(BASIS + "/wp-login.php")
        a.fill("#user_login", "beheer"); a.fill("#user_pass", "beheer"); a.click("#wp-submit")
        a.wait_for_load_state()
        a.goto(BASIS + "/wp-admin/admin.php?page=klusmaat-chat")
        a.fill("#km-token", "onzin"); a.click("text=Verbind bot"); a.wait_for_load_state()
        ok("foute token geeft uitleg", "geen bot-token" in a.content())
        a.fill("#km-token", TOKEN); a.click("text=Verbind bot"); a.wait_for_load_state()
        link = a.locator('a[href^="https://t.me/klusmaat_test_bot"]').get_attribute("href")
        ok("koppellink staat klaar, token staat niet op het scherm", bool(link) and TOKEN not in a.content())
        updates.append(update("/start verkeerdecode", van=666))
        a.click("button:has-text('Controleer')"); a.wait_for_load_state()
        ok("verkeerde code koppelt niet", "Nog niet gekoppeld" in a.content())
        updates.append(update("/start " + link.split("=")[1]))
        a.click("button:has-text('Controleer')"); a.wait_for_load_state()
        ok("juiste code koppelt", "is gekoppeld" in a.content() and verstuurd[-1]["chat_id"] == IK)
        a.fill("#km-wa", "06 12345678"); a.click("button:has-text('Opslaan')"); a.wait_for_load_state()
        ok("WhatsApp-nummer wordt omgezet", a.input_value("#km-wa") == "31612345678")
        if BEELD:
            a.screenshot(path=f"{BEELD}/beheer.png", full_page=True)

        # Bezoeker
        c = b.new_context(viewport={"width": 1280, "height": 800})
        v = c.new_page()
        js = []
        v.on("pageerror", lambda e: js.append(str(e)))
        v.on("console", lambda m: js.append(m.text) if m.type == "error" else None)
        v.goto(BASIS + "/schilder/roosendaal/?geheim=abc")
        if BEELD:
            v.screenshot(path=f"{BEELD}/knop.png")
        v.click(".km-chat-knop")
        ok("focus staat in het tekstveld", v.evaluate("document.activeElement.id") == "km-chat-tekst")
        v.click(".km-chat-form button[type=submit]")
        ok("lege vraag geeft melding", v.locator(".km-chat-fout").is_visible())
        n = len(verstuurd)
        v.fill("#km-chat-tekst", "Schilderen jullie ook <b>kozijnen</b>?"); v.press("#km-chat-tekst", "Enter")
        ok("vraag komt in Telegram", wacht(lambda: len(verstuurd) > n))
        t = verstuurd[-1]
        ok("met pagina, zonder ?-deel, als platte tekst", "/schilder/roosendaal/" in t["text"] and "geheim" not in t["text"] and "<b>kozijnen</b>" in t["text"] and "parse_mode" not in t)
        updates.append(update("vreemde", op=t["id"], van=666))
        updates.append(update("Ja hoor, <i>ook</i> kozijnen.", op=t["id"]))
        try:
            v.wait_for_selector(".km-chat-van-ons[data-id]", timeout=12000)
        except Exception:
            pass
        ok("antwoord uit Telegram staat op de site, van de vreemde niet", v.locator(".km-chat-van-ons[data-id]").count() == 1 and "<i>ook</i>" in v.locator(".km-chat-lijst").inner_text())
        if BEELD:
            v.screenshot(path=f"{BEELD}/open.png")
        updates.append(update("Los antwoord"))
        ok("los antwoord gaat naar het enige lopende gesprek", wacht(lambda: v.locator(".km-chat-van-ons[data-id]").count() == 2) and wacht(lambda: "Verstuurd naar gesprek" in verstuurd[-1]["text"]))
        v.keyboard.press("Escape")
        ok("Escape sluit en zet de focus op de knop", v.locator(".km-chat-venster").is_hidden() and v.evaluate("document.activeElement.className") == "km-chat-knop")
        updates.append(update("Nog iets", op=t["id"]))
        time.sleep(3)
        v.goto(BASIS + "/contact/")
        ok("op een andere pagina: '1 nieuw' op de knop", wacht(lambda: v.locator(".km-chat-teller").inner_text() == "1 nieuw"))
        v.click(".km-chat-knop")
        ok("gesprek gaat door op een andere pagina", wacht(lambda: v.locator(".km-chat-lijst p[data-id]").count() == 4))

        # Foto met locatiegegevens
        im = Image.new("RGB", (3000, 2000), "#a05020")
        ex = Image.Exif(); ex[0x010E] = "GEHEIMELOCATIE"
        pad = f"{MAP}/test-foto.jpg"; im.save(pad, exif=ex)
        n = len(verstuurd)
        v.set_input_files("#km-chat-foto", pad)
        v.wait_for_selector(".km-chat-gekozen:not([hidden])")
        if BEELD:
            v.screenshot(path=f"{BEELD}/foto-gekozen.png")
        v.fill("#km-chat-tekst", "Deze muur"); v.click(".km-chat-form button[type=submit]")
        ok("tekst en foto komen los in Telegram", wacht(lambda: len(verstuurd) == n + 2) and verstuurd[n]["text"].endswith("Deze muur") and "foto" in verstuurd[n + 1])
        f = verstuurd[-1].get("foto", b"")
        ok("foto is verkleind en zonder extra gegevens", Image.open(io.BytesIO(f)).size == (1600, 1067) and b"GEHEIMELOCATIE" not in f)
        ok("bezoeker ziet zijn foto", wacht(lambda: v.locator(".km-chat-lijst img").count() == 1))
        v.wait_for_timeout(500)
        if BEELD:
            v.screenshot(path=f"{BEELD}/foto-verstuurd.png")
        ok("foto staat niet meer op de server", not [x for x in os.listdir(f"{MAP}/wp/wp-content/uploads/klusmaat-chat") if x.endswith(".jpg")])

        # Tweede bezoeker op een telefoon
        w = b.new_context(viewport={"width": 375, "height": 700}, is_mobile=True, has_touch=True).new_page()
        w.goto(BASIS + "/")
        if BEELD:
            w.screenshot(path=f"{BEELD}/mobiel-knop.png")
        w.evaluate("window.scrollTo(0, 4200)"); w.wait_for_timeout(400)
        ok("telefoon: knop gaat opzij bij naar beneden schuiven", w.locator(".km-chat-knop").is_hidden())
        w.evaluate("window.scrollTo(0, 4000)"); w.wait_for_timeout(400)
        ok("telefoon: knop komt terug bij omhoog schuiven", w.locator(".km-chat-knop").is_visible())
        w.tap(".km-chat-knop")
        w.wait_for_timeout(500)
        ok("tweede bezoeker ziet het gesprek van de eerste niet", w.locator(".km-chat-lijst p[data-id]").count() == 0)
        w.fill("#km-chat-tekst", "Komen jullie ook in Halsteren?"); w.tap(".km-chat-form button[type=submit]")
        w.wait_for_selector(".km-chat-van-jou")
        ok("geen horizontaal schuiven op de telefoon", w.evaluate("document.documentElement.scrollWidth <= innerWidth"))
        updates.append(update("Voor wie is dit?"))
        ok("los antwoord bij twee gesprekken wordt niet geraden", wacht(lambda: "Voor wie is dit?" in verstuurd[-1]["text"]))
        if BEELD:
            w.screenshot(path=f"{BEELD}/mobiel-open.png")
        for pad in ["/werkbon/", "/inloggen/", "/mijn-klus/"]:
            ok("geen chat op " + pad, 'id="km-chat"' not in http(pad)[1])
        for pad in ["/", "/schilder/", "/blog/", "/hulp/lekkage/", "/klusser-worden/", "/contact/"]:
            ok("wel chat op " + pad, 'id="km-chat"' in http(pad)[1])
        ok("geen fouten in de browser " + "; ".join(js[:3]), js == [])
        b.close()

    # Foto rechtstreeks, zonder de browser die hem al verkleint
    def foto_post(inhoud, naam="x.jpg"):
        body = b'--g\r\nContent-Disposition: form-data; name="foto"; filename="' + naam.encode() + b'"\r\nContent-Type: image/jpeg\r\n\r\n' + inhoud + b"\r\n--g--\r\n"
        try:
            return urllib.request.urlopen(urllib.request.Request(BASIS + API, data=body, headers={"Content-Type": "multipart/form-data; boundary=g"}), timeout=30).status
        except urllib.error.HTTPError as e:
            return e.code
    leeg_remmen()
    ok("PHP-bestand als foto wordt geweigerd", foto_post(b"<?php echo 1;", "x.php") == 400)
    ok("rechtstreekse foto komt aan zonder extra gegevens", foto_post(open(f"{MAP}/test-foto.jpg", "rb").read() + b"<?php VERSTOPT") == 201 and b"VERSTOPT" not in verstuurd[-1]["foto"] and b"GEHEIMELOCATIE" not in verstuurd[-1]["foto"])
    foto_weiger[0] = True
    ok("weigert Telegram de foto, dan loopt de rij niet vast", foto_post(open(f"{MAP}/test-foto.jpg", "rb").read()) == 201 and "kon niet worden doorgestuurd" in verstuurd[-1]["text"])
    foto_weiger[0] = False

    # API, storing en webhook
    leeg_remmen()
    stuk[0] = True
    code, r = http(API, {"tekst": "tijdens storing"})
    sleutel = json.loads(r).get("sleutel", "")
    ok("storing bij Telegram: vraag blijft bewaard", code == 201 and wp("eval", "echo Klusmaat\\Chat\\Opslag::wachtend();") == "1")
    stuk[0] = False
    wp("eval", "Klusmaat\\Chat\\Koppeling::verstuurWachtende();")
    ok("en komt daarna precies één keer aan", sum("tijdens storing" in x["text"] for x in verstuurd) == 1)
    vraag = [x for x in verstuurd if "tijdens storing" in x["text"]][0]
    ok("token staat niet in de foutmelding", TOKEN not in wp("eval", "echo get_option('klusmaat_chat_fout');"))
    ok("te lang bericht geweigerd", http(API, {"tekst": "x" * 1001})[0] == 400)
    ok("valkuil voor spambots werkt", http(API, {"tekst": "spam", "website": "http://x"})[0] == 400)
    HOOK = "/wp-json/klusmaat-chat/v1/telegram"
    ok("webhook dicht zolang hij niet gebruikt wordt", http(HOOK, update("x"), {"X-Telegram-Bot-Api-Secret-Token": ""})[0] in (401, 403))
    wp("eval", "update_option('klusmaat_chat_telegram', array_merge(get_option('klusmaat_chat_telegram'), ['wijze'=>'webhook','geheim'=>'goedgeheim']));")
    ok("webhook zonder geheim geweigerd", http(HOOK, update("x"))[0] in (401, 403))
    ok("webhook met fout geheim geweigerd", http(HOOK, update("x"), {"X-Telegram-Bot-Api-Secret-Token": "fout"})[0] in (401, 403))
    u, G = update("Via webhook", op=vraag["id"]), {"X-Telegram-Bot-Api-Secret-Token": "goedgeheim"}
    http(HOOK, u, G); http(HOOK, u, G)
    tekst = http(API, kop={"X-Klusmaat-Chat": sleutel})[1]
    ok("webhook levert af, dubbele levering telt één keer", tekst.count("Via webhook") == 1)
    ok("bezoeker weg: jij krijgt dat te horen", wp("db", "query", "UPDATE wp_klusmaat_chat_gesprek SET laatst_gezien='2020-01-01'") is not None and http(HOOK, update("Nog daar?", op=vraag["id"]), G)[0] == 200 and "niet op de site" in verstuurd[-1]["text"])
    http(HOOK, update("/weg"), G)
    ok("/weg verandert de begroeting", "even niet" in http(API)[1])
    http(HOOK, update("/blokkeer", op=vraag["id"]), G)
    ok("/blokkeer stopt het gesprek", http(API, {"tekst": "nog een"}, {"X-Klusmaat-Chat": sleutel})[0] == 403)
    leeg_remmen()
    codes = [http(API, {"tekst": f"nieuw {i}"})[0] for i in range(6)]
    ok("rem: na vijf nieuwe gesprekken per uur stopt het", codes == [201] * 5 + [429])
    wp("db", "query", "UPDATE wp_klusmaat_chat_gesprek SET laatste_vraag='2020-01-01' WHERE pagina=''")
    wp("eval", "do_action('klusmaat_dagelijks');")
    ok("oude gesprekken worden gewist, met berichten", wp("db", "query", "SELECT COUNT(*) FROM wp_klusmaat_chat_gesprek WHERE pagina=''", "--skip-column-names") == "0" and "nieuw 1" not in wp("db", "query", "SELECT tekst FROM wp_klusmaat_chat_bericht"))
    leeg_remmen()
finally:
    os.remove(MU)
print(f"\n{len(fouten)} mislukt." if fouten else "\nAlles goed.")
sys.exit(1 if fouten else 0)
