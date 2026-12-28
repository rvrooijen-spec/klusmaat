#!/usr/bin/env python3
"""Test de klantkaart: link zonder inloggen, knoppen op slot, inloggen, acties, intrekken en verlopen.

Gebruik: python3 wordpress/tests/site/klantkaart.py <map van opzetten.sh> [http://localhost:8099] [map voor schermafdrukken]
"""
import re, subprocess, sys
from playwright.sync_api import sync_playwright
MAP = sys.argv[1]; B = (sys.argv[2] if len(sys.argv) > 2 else "http://localhost:8099").rstrip("/"); D = sys.argv[3] if len(sys.argv) > 3 else None
fout = 0


def ok(n, c, x=""):
    global fout
    print(("  ok    " if c else "  FOUT  ") + n + ("" if c else f"  -> {str(x)[:500]}"), flush=True); fout += not c


def php(c):
    r = subprocess.run(["php", "-d", "display_errors=0", "-r", f'define("DISABLE_WP_CRON",true); require "{MAP}/wp/wp-load.php"; global $wpdb; {c}'], capture_output=True, text=True)
    return r.stdout.strip() or r.stderr[-300:]


def klus(tel="06 12345678", vast=""):
    return int(php("$s=get_terms(['taxonomy'=>'klusmaat_klustype','hide_empty'=>false,'childless'=>true])[0]->term_id; $p=get_term_by('name','Wouw','klusmaat_plaats')->term_id; echo Klusmaat\\Core\\Wp\\Plugin::kern()->aanvragen->plaats(['klustype_id'=>$s,'plaats_id'=>$p,'omschrijving'=>'De schutting <b>ligt</b> om','gewenst_moment'=>'flexibel','naam'=>'Karel Klant','email'=>'karel@example.com','telefoon'=>'%s','telefoon_vast'=>'%s','adres'=>'Dorpsstraat 1','postcode'=>'4724 AA'])['id'];" % (tel, vast)))


link = lambda i: php(f"echo apply_filters('klusmaat_klantkaart_url','',{i});")
status = lambda i: php(f"echo $wpdb->get_var(\"SELECT status FROM {{$wpdb->prefix}}klusmaat_aanvragen WHERE id={i}\");")
i1, i2 = klus(), klus("", "0165 123456")
foto = php(f"$im=imagecreatetruecolor(60,40); $n=bin2hex(random_bytes(24)).'.jpg'; wp_mkdir_p(Klusmaat\\Fotos\\Opslag::map()); imagejpeg($im,Klusmaat\\Fotos\\Opslag::map().'/'.$n); Klusmaat\\Fotos\\Opslag::concept($n); Klusmaat\\Fotos\\Opslag::koppel([$n],{i1}); echo count(Klusmaat\\Fotos\\Opslag::van({i1}));")
subprocess.run(["php", f"{MAP}/wp-cli.phar", "--allow-root", f"--path={MAP}/wp", "plugin", "activate", "klusmaat-besloten"], capture_output=True)
try:
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
        q = b.new_context(viewport={"width": 390, "height": 844}).new_page(); extern = []
        q.on("request", lambda r: extern.append(r.url) if not r.url.startswith((B, "data:")) else None)
        js = []; q.on("console", lambda m: js.append(m.text) if m.type == "error" else None)
        T = lambda: q.inner_text("body"); u = link(i1)
        r = q.goto(u); t = T(); h = r.headers
        ok("open zonder inloggen, ook als de site besloten is", r.status == 200 and all(x in t for x in ("Karel Klant", "0612345678", "karel@example.com", "Dorpsstraat 1", "4724 AA Wouw", "<b>ligt</b>")), t[:500])
        ok("knoppen zichtbaar maar op slot", q.locator("button[disabled]").all_inner_texts() == ["Bel klant", "WhatsApp", "Mailen", "Route", "Klus sluiten"], q.locator("button").all_inner_texts())
        c = q.content(); ok("ook in de broncode geen werkende knop", not re.search(r"tel:|mailto:|wa\.me|google\.com|<form", c))
        ok("niet in Google, niet bewaard, geen adres doorgegeven", "noindex" in h["x-robots-tag"] and "no-store" in h["cache-control"] and h["referrer-policy"] == "no-referrer", h)
        ok("foto is te zien via de link", foto == "1" and q.evaluate("[...document.querySelectorAll('.km-fotorij img')].map(i=>i.scrollIntoView())&&1") and (q.wait_for_timeout(700) or q.evaluate("document.querySelector('.km-fotorij img').naturalWidth")) == 60, c[-900:])
        fu = q.get_attribute(".km-fotorij a", "href"); ok("foto dicht zonder link", q.request.get(re.sub(r"[&?]kaart=[^&]+", "", fu)).status in (404, 503))
        ok("past op een telefoon", q.evaluate("document.documentElement.scrollWidth<=innerWidth")); ok("niets van buiten geladen", not extern, extern); ok("geen fouten in de browser", not js, js)
        if D: q.evaluate("scrollTo(0,0)"); q.screenshot(path=D + "/kaart-slot.png", full_page=True)
        tok = u.rstrip("/").split("/")[-1]; d = tok.split("-")
        for n, x in (("ander klusnummer", "-".join([str(i2)] + d[1:])), ("latere einddatum", "-".join([d[0], str(int(d[1]) + 999999)] + d[2:])), ("andere handtekening", tok[:-1] + ("0" if tok[-1] != "0" else "1")), ("leeg", "")):
            r = q.goto(f"{B}/klantkaart/{x}"); ok(f"dicht: {n}", r.status == 404 and "Karel" not in T(), r.status)
        r = q.request.post(u, form={"km_actie": "sluiten"}); ok("sluiten zonder inloggen lukt niet", status(i1) == "open")
        q.goto(u); q.click("text=Inloggen"); q.wait_for_timeout(600); q.fill("#user_login", "beheer"); q.fill("#user_pass", "beheer"); q.click("#wp-submit"); q.wait_for_load_state()
        ok("na inloggen terug op de kaart, knoppen open", q.url == u and q.locator("button[disabled]").count() == 0, q.url)
        ok("bel, WhatsApp, mail en route kloppen", q.get_attribute("a:text-is('Bel klant')", "href") == "tel:+31612345678" and "wa.me/31612345678" in q.get_attribute("a:text-is('WhatsApp')", "href") and q.get_attribute("a:text-is('Mailen')", "href").startswith("mailto:karel@example.com?subject=") and "Dorpsstraat%201" in q.get_attribute("a:text-is('Route')", "href"))
        q.fill("#kk-tekst", "Belt liever na zes uur"); q.click("text=Bewaar notitie"); q.wait_for_load_state(); ok("notitie bewaard", "Notitie bewaard" in T() and q.input_value("#kk-tekst") == "Belt liever na zes uur")
        if D: q.screenshot(path=D + "/kaart-open.png", full_page=True)
        g = b.new_context().new_page(); g.goto(u); ok("notitie niet te lezen zonder inloggen", "na zes uur" not in g.content() and "Er staat een notitie" in g.inner_text("body"))
        q.click("summary"); q.click("text=Ja, sluit deze klus"); q.wait_for_load_state(); ok("klus gesloten", status(i1) == "gesloten" and "De klus is gesloten" in T())
        q.click("text=Maak oude links ongeldig"); q.wait_for_load_state(); n = q.url.split("?")[0]
        ok("intrekken: oude link dicht, nieuwe werkt", n != u and "Karel" in T() and g.goto(u).status == 404 and g.goto(n).status == 200, q.url)
        q.goto(link(i2)); ok("vast nummer: geen WhatsApp", q.locator("text=WhatsApp").count() == 0 and q.get_attribute("a:text-is('Bel klant')", "href") == "tel:+31165123456")
        oud = php(f"$f=new ReflectionMethod('Klusmaat\\Klantkaart\\Link','teken'); $f->setAccessible(true); $d='{i2}-1700000000-1'; echo home_url('/klantkaart/'.$d.'-'.$f->invoke(null,$d).'/');")
        r = g.goto(oud); ok("verlopen link: dicht, met uitleg", r.status == 410 and "Karel" not in g.content()); ok("verlopen link: beheerder ziet hem wel", q.goto(oud).status == 200 and "Karel" in T())
        ok("bekijken staat in het logboek", int(php(f"echo $wpdb->get_var(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}klusmaat_logboek WHERE actie='klantkaart_bekeken' AND object_id={i1}\");")) >= 1)
        php("Klusmaat\\Core\\Wp\\Privacy::wis('karel@example.com');"); g.goto(n); ok("na wissen staat er niets meer van de klant", not re.search("Karel|0612|06 12|Dorpsstraat|schutting", g.content()) and php(f"echo $wpdb->get_var(\"SELECT notitie FROM {{$wpdb->prefix}}klusmaat_klantkaart WHERE aanvraag_id={i1}\");") == "")
        b.close()
finally:
    subprocess.run(["php", f"{MAP}/wp-cli.phar", "--allow-root", f"--path={MAP}/wp", "plugin", "deactivate", "klusmaat-besloten"], capture_output=True)
print(f"\n{fout} mislukt." if fout else "\nAlles goed."); sys.exit(1 if fout else 0)
