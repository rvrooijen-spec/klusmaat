#!/usr/bin/env python3
"""Test uitgave 17: klant kiest klusser, stand per klus, meldingen op de telefoon en de cijfers.
Gebruik: python3 wordpress/tests/site/kiezen.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
import base64, json, os, threading
from http.server import BaseHTTPRequestHandler, HTTPServer
from playwright.sync_api import sync_playwright
from _hulp import *
MU = f"{MAP}/wp/wp-content/mu-plugins/push-proef.php"; os.makedirs(os.path.dirname(MU), exist_ok=True)
binnen, antwoord = [], {"code": 201}


class Nep(BaseHTTPRequestHandler):
    def do_POST(self):
        binnen.append((self.path, dict(self.headers), self.rfile.read(int(self.headers.get("Content-Length") or 0)))); self.send_response(antwoord["code"]); self.send_header("Content-Length", "0"); self.end_headers()
    def log_message(self, *a): pass


nep = HTTPServer(("127.0.0.1", 0), Nep); threading.Thread(target=nep.serve_forever, daemon=True).start(); NEP = f"http://127.0.0.1:{nep.server_port}"
open(MU, "w").write(f"<?php add_filter('klusmaat_push_adres_geldig', fn($g,$a)=>$g||str_starts_with($a,'{NEP}/'),10,2);")
php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\"); $m=(array)get_option('klusmaat_mail',[]); $m['testmodus']=1; update_option('klusmaat_mail',$m); Klusmaat\\Core\\Wp\\Plugin::activeer(); Klusmaat\\Push\\Opslag::bijwerken(); $wpdb->query('DELETE FROM '.Klusmaat\\Push\\Opslag::tabel());")
A = "Klusmaat\\Core\\Wp\\Plugin::kern()->aanvragen"; LOG = "$wpdb->prefix.'klusmaat_mail_log'"
def mail(t): return php(f"echo $wpdb->get_var($wpdb->prepare('SELECT bericht FROM '.{LOG}.' WHERE type=%s ORDER BY id DESC LIMIT 1','{t}'));")
def wie(t): return php(f"echo $wpdb->get_var($wpdb->prepare('SELECT naar FROM '.{LOG}.' WHERE type=%s ORDER BY id DESC LIMIT 1','{t}'));")
def aantal(t): return int(php(f"echo (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.{LOG}.' WHERE type=%s','{t}'));") or 0)
def shot(q, n):
    if D: q.screenshot(path=f"{D}/{n}.png", full_page=True)
def b64(s): return base64.urlsafe_b64decode(s + "=" * (-len(s) % 4))


try:
  with sync_playwright() as p:
    b = p.chromium.launch(); tel = {"viewport": {"width": 390, "height": 844}}
    x, y = klusser("kiesx", "Xander Kies"), klusser("kiesy", "Yvonne Ander"); php(f"foreach([{x},{y}] as $u) update_user_meta($u,'klusmaat_telefoon','0611111111');")
    i, t = klus(); php(f"foreach([{x},{y}] as $u) Klusmaat\\Core\\Wp\\Plugin::kern()->oppakken->uitvoeren({i},$u);")
    k = b.new_context(**tel).new_page(); kx, ky = login(b.new_context(**tel), "kiesx"), login(b.new_context(**tel), "kiesy")

    print("Stand per klus"); DASH = B + "/mijn-klussen/"
    kx.goto(DASH); li = kx.locator(f"#klus-{i}"); li.locator("select").select_option("afspraak"); ok("datum verschijnt pas bij een afspraak", li.locator("[name=datum]").is_visible()); li.locator("[name=datum]").fill("2027-01-04"); shot(kx, "stand"); li.locator("button:text-is('Bijwerken')").click(); kx.wait_for_load_state()
    ok("bewaard", kx.locator(f"#klus-{i} select").input_value() == "afspraak" and "Bijgewerkt" in kx.inner_text(".km-pagina")); k.goto(f"{B}/mijn-klus/?k={t}"); shot(k, "klant-kiezen"); ok("klant ziet de afspraak", "Afspraak op 4 januari 2027" in k.inner_text(".km-lijst"), k.inner_text(".km-lijst")[:200])
    r = kx.request.post(DASH, form={"km_actie": "klus_stand", "klus_id": str(i), "stand": "<b>", "km_nonce": kx.locator(f"#klus-{i} [name=km_nonce]").first.input_value()}); ok("onbekende stand geweigerd", php(f"echo $wpdb->get_var('SELECT stand FROM '.$wpdb->prefix.\"klusmaat_ontgrendelingen WHERE aanvraag_id={i} AND user_id={x}\");") == "afspraak")

    print("Klant kiest"); k.click("text=Kies Xander Kies"); k.wait_for_load_state(); shot(k, "klant-zeker"); ok("eerst zeker weten", "Doet Xander Kies je klus?" in k.inner_text(".km-pagina") and php(f"echo {A}->volledig({i})['status'];") == "open")
    k.click("text=Ja, ik kies Xander Kies"); k.wait_for_load_state(); k.wait_for_timeout(700); shot(k, "klant-gekozen"); ok("gekozen en gesloten", php(f"$k={A}->volledig({i}); echo $k['status'].'|'.$k['gekozen_id'];") == f"gesloten|{x}"); ok("beoordeling pas als de klus klaar is", k.locator("text=Is de klus klaar?").is_visible() and not k.locator("button:has-text('Beoordeling versturen')").is_visible()); ok("gekozen klusser staat vooraan", "Xander Kies" in k.inner_text(".km-lijst > li >> nth=0") and "doet je klus" in k.inner_text(".km-lijst > li >> nth=0"))
    ok("mails naar de goede klussers", wie("klusser_gekozen") == "kiesx@example.com" and wie("klusser_niet_gekozen") == "kiesy@example.com"); ok("geen gegevens van de klant in die mails", all("Karel" not in mail(m) and "0612345678" not in mail(m) for m in ("klusser_gekozen", "klusser_niet_gekozen")))
    ky.goto(DASH); h = ky.content(); ok("de ander ziet de gegevens niet meer", "Karel" not in h and "0612345678" not in h and "Dorpsstraat 1" not in h and "koos een andere klusser" in h); shot(ky, "niet-gekozen"); ok("ook geen foto's of gesprek", php(f"var_export({A}->heeftOpgepakt({i},{y}));") == "false")
    kx.goto(DASH); ok("de gekozen klusser wel", "Karel Klant" in kx.inner_text(f"#klus-{i}") and "De klant koos jou" in kx.inner_text(f"#klus-{i}")); shot(kx, "gekozen")
    ok("alleen de gekozen klusser te beoordelen", php(f"echo json_encode(Klusmaat\\Beoordelingen\\Opslag::open({i}));") == f"[{x}]"); ok("vraag om beoordeling staat gepland", int(php(f"echo (int) wp_next_scheduled('klusmaat_beoordeling_vraag',[{i}]);")) > 0)

    print("Toch een ander"); k.goto(f"{B}/mijn-klus/?k={t}"); k.click("text=Gaat het toch niet door"); k.click("text=Zet mijn klus weer open"); k.wait_for_load_state(); k.wait_for_timeout(700); ok("weer open", php(f"$k={A}->volledig({i}); echo $k['status'].'|'.$k['gekozen_id'];") == "open|0"); ok("iedereen krijgt bericht", aantal("klusser_heropend") >= 2); ky.goto(DASH); ok("de ander ziet de klus weer", "Karel Klant" in ky.inner_text(f"#klus-{i}")); ok("geplande vraag is weg", php(f"echo (int) wp_next_scheduled('klusmaat_beoordeling_vraag',[{i}]);") == "0")
    n = aantal("klant_klaar"); ky.locator(f"#klus-{i} select").select_option("klaar"); ky.locator(f"#klus-{i} button:text-is('Bijwerken')").click(); ky.wait_for_load_state(); ky.wait_for_timeout(700); ok("klaar: klus gaat naar Afgerond", ky.locator("summary:has-text('Afgerond (1)')").count() == 1); ok("klant krijgt de vraag of het klopt", aantal("klant_klaar") == n + 1 and "Yvonne Ander" in mail("klant_klaar"))
    k.goto(f"{B}/mijn-klus/?k={t}"); k.click("text=Kies Yvonne Ander"); k.wait_for_load_state(); k.click("text=Ja, ik kies Yvonne"); k.wait_for_load_state(); ok("al klaar: beoordelen kan meteen", k.locator("button:has-text('Beoordeling versturen')").is_visible())
    php(f"Klusmaat\\Beoordelingen\\Opslag::voegToe({i},{y},8,'Prima.');"); k.goto(f"{B}/mijn-klus/?k={t}"); ok("na een beoordeling ligt de keuze vast", k.locator("text=Zet mijn klus weer open").count() == 0)
    j, t2 = klus(); r = k.request.post(f"{B}/mijn-klus/", form={"km_actie": "klusser_kiezen", "k": t2, "klusser": str(x), "zeker": "1", "km_nonce": php("wp_set_current_user(0); echo wp_create_nonce('km_keuze');")}); ok("kiezen kan niet als hij niet oppakte", php(f"echo {A}->volledig({j})['gekozen_id'];") == "0")

    print("Meldingen"); V = "Klusmaat\\Push\\Verzender"; O = "Klusmaat\\Push\\Opslag"
    ok("vreemde adressen geweigerd", php(f"foreach(['https://evil.example/x','http://fcm.googleapis.com/x','https://fcm.googleapis.com.evil.nl/x','https://127.0.0.1/','https://user@fcm.googleapis.com/x','https://fcm.googleapis.com:8080/x'] as $a) echo (int){O}::geldig($a); foreach(['https://fcm.googleapis.com/fcm/send/abc','https://web.push.apple.com/QA','https://updates.push.services.mozilla.com/wpush/v2/x','https://db5p.notify.windows.com/w/?token=x'] as $a) echo (int){O}::geldig($a);") == "0000001111")
    ctx = b.new_context(**tel, permissions=["notifications"]); ctx.add_init_script(f"""(()=>{{let s=null;const e='{NEP}/toestel1';const f=()=>({{endpoint:e,unsubscribe(){{localStorage.removeItem('p');return Promise.resolve(true)}}}});PushManager.prototype.getSubscription=async()=>localStorage.getItem('p')?f():null;PushManager.prototype.subscribe=async(o)=>{{window.__o=o;localStorage.setItem('p','1');return f()}};Notification.requestPermission=async()=>'granted';Object.defineProperty(Notification,'permission',{{get:()=>'granted'}})}})()""")
    m = login(ctx, "kiesx"); m.goto(DASH); m.wait_for_selector("[data-km-push-aan]:visible"); shot(m, "push-uit"); m.click("text=Zet meldingen aan"); m.wait_for_selector("[data-km-push-proef]:visible"); shot(m, "push-aan"); ok("alleen de knoppen die nu passen", not m.locator("[data-km-push-aan]").is_visible() and m.locator("[data-km-push-uit]").is_visible()); ok("sleutel van 65 bytes", m.evaluate("window.__o.applicationServerKey.length") == 65); ok("toestel bewaard", php(f"echo count({O}::van([{x}]));") == "1")
    m.click("text=Stuur een proefmelding"); m.wait_for_timeout(1500); ok("seintje verstuurd", len(binnen) == 1, binnen); pad, kop, body = binnen[-1]; ok("niets in het seintje zelf", body == b"" and pad == "/toestel1" and kop.get("TTL") == "14400")
    from cryptography.hazmat.primitives.asymmetric import ec; from cryptography.hazmat.primitives.asymmetric.utils import encode_dss_signature; from cryptography.hazmat.primitives import hashes
    a = kop["Authorization"]; tok, sl = a.split("t=")[1].split(", k="); hd, pl, sg = tok.split("."); s = b64(sg); ec.EllipticCurvePublicKey.from_encoded_point(ec.SECP256R1(), b64(sl)).verify(encode_dss_signature(int.from_bytes(s[:32], "big"), int.from_bytes(s[32:], "big")), f"{hd}.{pl}".encode(), ec.ECDSA(hashes.SHA256())); c = json.loads(b64(pl)); ok("handtekening klopt", len(s) == 64 and c["aud"] == NEP and c["sub"].startswith("http"), c)
    fouteh = int(php(f"$n=0; $r=new ReflectionMethod('{V}','rauw'); $k=openssl_pkey_new(['curve_name'=>'prime256v1','private_key_type'=>OPENSSL_KEYTYPE_EC]); for($q=0;$q<600;$q++){{openssl_sign('x'.$q,$d,$k,OPENSSL_ALGO_SHA256); if(strlen($r->invoke(null,$d))!==64)$n++;}} echo $n;")); ok("handtekening altijd 64 bytes", fouteh == 0, fouteh)
    haal = lambda: k.request.post(f"{B}/wp-json/klusmaat-push/v1/ophalen", data=json.dumps({"adres": f"{NEP}/toestel1"}), headers={"Content-Type": "application/json"}).json()
    l = haal(); ok("telefoon haalt de tekst op", len(l) == 1 and l[0]["titel"] == "Het werkt", l); ok("daarna is hij weg", haal() == []); ok("zonder goed adres niets", k.request.post(f"{B}/wp-json/klusmaat-push/v1/ophalen", data=json.dumps({"adres": "x"}), headers={"Content-Type": "application/json"}).json() == [])
    ok("aanzetten kan alleen als klusser", k.request.post(f"{B}/wp-json/klusmaat-push/v1/aan", data=json.dumps({"adres": f"{NEP}/q"}), headers={"Content-Type": "application/json"}).status in (401, 403))
    # Een echte werkbon geeft een melding
    k.goto(B + "/werkbon/?klus=lekkage"); k.select_option("#km-plaats_id", label="Wouw"); k.fill("#km-omschrijving", "Geheim adres lekt de kraan"); k.click("[data-km-volgende]")
    for f, w in dict(naam="Piet Geheim", email="geheim@example.com", telefoon="0612345678", adres="Dorp 9", postcode="4724 AA").items(): k.fill("#km-" + f, w)
    k.wait_for_timeout(3200); v = len(binnen); k.click("text=Werkbon versturen"); k.wait_for_load_state(); k.wait_for_timeout(1500); l = haal(); ok("nieuwe klus geeft een melding", len(binnen) == v + 1 and l and "Nieuwe klus: Lekkage in Wouw" == l[0]["titel"], l); ok("zonder gegevens van de klant", "Geheim" not in json.dumps(l) and "Dorp 9" not in json.dumps(l))
    antwoord["code"] = 410; php(f"{V}::stuur([{x}],'a','b','c');"); ok("ingetrokken toestel wordt gewist", php(f"echo count({O}::van([{x}]));") == "0"); antwoord["code"] = 201
    m.goto(DASH); m.wait_for_selector("[data-km-push-uit]:visible"); ok("toestel meldt zich vanzelf weer", php(f"echo count({O}::van([{x}]));") == "1"); m.click("text=Zet meldingen uit"); m.wait_for_selector("[data-km-push-aan]:visible"); ok("uitzetten wist het adres", php(f"echo count({O}::van([{x}]));") == "0")
    # De echte werker in de browser. Zonder scherm toont Chromium geen meldingen, dus we kijken wat de werker wil tonen.
    php(f"{O}::bewaar({x},'{NEP}/toestel2'); {O}::zet((int){O}::van([{x}])[0]['id'],'Titel','Tekst','{DASH}');")
    w = ctx.service_workers[0]; ok("werker is actief op de site", w.url == B + "/klusmaat-meldingen.js"); DUW = """async adres => { const uit = []; ServiceWorkerRegistration.prototype.showNotification = async (t, o) => { uit.push(t + '|' + o.body + '|' + o.data.url) }; PushManager.prototype.getSubscription = async () => adres ? { endpoint: adres } : null; let p; const e = new ExtendableEvent('push'); Object.defineProperty(e, 'waitUntil', { value: x => { p = x } }); self.dispatchEvent(e); await p; return uit }"""
    ok("werker haalt de tekst op en toont hem", w.evaluate(DUW, NEP + "/toestel2") == ["Titel|Tekst|" + DASH]); r = w.evaluate(DUW, NEP + "/toestel2"); ok("is er niets, dan de algemene melding", len(r) == 1 and r[0].startswith("Nieuws op Klusmaat"), r); r = w.evaluate(DUW, ""); ok("ook zonder aanmelding", r[0].startswith("Nieuws op Klusmaat"), r)

    print("Cijfers"); a = login(b.new_context(viewport={"width": 1280, "height": 900}), "beheer", "beheer"); a.goto(B + "/wp-admin/admin.php?page=klusmaat-cijfers&dagen=365"); shot(a, "cijfers"); T = a.inner_text(".wrap"); ok("cijfers per plaats, vak en gat", all(w in T for w in ("Per plaats", "Per vak", "Waar klussers ontbreken", "Wouw")))
    rij = a.locator("table >> nth=0").locator("tr", has_text="Wouw").locator("td"); n = int(php("echo $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$wpdb->prefix.'klusmaat_aanvragen WHERE proef=0 AND plaats_id=%d', get_term_by('name','Wouw','klusmaat_plaats')->term_id));")); ok("aantal klopt met de database", int(rij.nth(1).inner_text()) == n, rij.all_inner_texts())
    e = b.new_context(**tel); e2 = login(e, "beheer", "beheer"); e2.goto(B + "/wp-admin/admin.php?page=klusmaat-cijfers"); ok("cijfers passen op een telefoon", e2.evaluate("document.documentElement.scrollWidth") <= 392)
    a.goto(B + "/wp-admin/admin.php?page=klusmaat-cijfers"); a.click("text=Tel vanaf nu"); a.wait_for_load_state(); T = a.inner_text(".wrap"); ok("opnieuw tellen: oude klussen tellen niet mee", a.inner_text(".km-teller >> nth=0").startswith("0") and "tellen niet mee" in T, T[:200])
    a.click("text=Tel alles weer mee"); a.wait_for_load_state(); ok("terug te draaien", not a.inner_text(".km-teller >> nth=0").startswith("0"))
    w = klusser("kiesweg", "Willem Weg"); telt = lambda: int(php("echo count(Klusmaat\\Core\\Wp\\Plugin::kern()->klussers->overzicht('goedgekeurd'));")); voor = telt(); php(f"require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user({w});"); a.goto(B + "/wp-admin/admin.php?page=klusmaat-klussers"); ok("verwijderde klusser telt niet meer mee en staat niet in de lijst", telt() == voor - 1 and f"Onbekend ({w})" not in a.inner_text(".wrap"))
    b.close()
finally:
    os.remove(MU)
einde()
