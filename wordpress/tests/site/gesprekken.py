#!/usr/bin/env python3
"""Test de berichten tussen klant en klusser. Gebruik: python3 wordpress/tests/site/gesprekken.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
import json, re, urllib.error, urllib.request
from playwright.sync_api import sync_playwright
from _hulp import *

php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\"); delete_option('klusmaat_gesprekken'); $m=(array)get_option('klusmaat_mail',[]); $m['testmodus']=1; update_option('klusmaat_mail',$m); $i=(array)get_option('klusmaat_instellingen',[]); $i['credits_aan']=0; update_option('klusmaat_instellingen',$i); wp_unschedule_hook('klusmaat_gesprek_seintje');")
A, V = klusser("gsanna", "Anna Klus"), klusser("gsvreemd", "Vera Vreemd")
kid, tok = klus()
API = B + "/wp-json/klusmaat-gesprekken/v1/berichten"


def api(kop=None, data=None, q=""):
    r = urllib.request.Request(API + q, data=None if data is None else json.dumps(data).encode(), headers={"Content-Type": "application/json", **(kop or {})})
    try:
        x = urllib.request.urlopen(r, timeout=20); return x.status, json.loads(x.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read())


gesprek = lambda v="*": php(f"echo $wpdb->get_var(\"SELECT {v} FROM {{$wpdb->prefix}}klusmaat_gesprekken WHERE aanvraag_id={kid} AND klusser_id={A}\");")
mails = lambda t: int(php(f"echo $wpdb->get_var(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}klusmaat_mail_log WHERE type='{t}'\");") or 0)
seintje = lambda wie: php(f"do_action('klusmaat_gesprek_seintje', (int)$wpdb->get_var(\"SELECT id FROM {{$wpdb->prefix}}klusmaat_gesprekken WHERE aanvraag_id={kid} AND klusser_id={A}\"), '{wie}');")
klink = lambda u: php(f"echo Klusmaat\\Gesprekken\\Pagina::klantUrl({kid},{u});")
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"]); js = []
    tel = {"viewport": {"width": 390, "height": 844}}
    ka = login(b.new_context(**tel), "gsanna"); vr = login(b.new_context(**tel), "gsvreemd"); kl = b.new_context(**tel).new_page()
    for q in (ka, kl): q.on("pageerror", lambda e: js.append(str(e)) if "ViewTransition" not in str(e) else None)
    T = lambda q: q.inner_text("body")
    DASH = php("echo Klusmaat\\Core\\Wp\\Plugin::url('dashboard');")
    print("Toegang")
    r = kl.goto(klink(A)); ok("voor het oppakken bestaat er geen gesprek", r.status == 404 and "Karel" not in T(kl), r.status)
    ka.goto(B + "/mijn-klussen/"); ka.goto(php("echo Klusmaat\\Core\\Wp\\Plugin::url('dashboard');"))
    php(f"$r=Klusmaat\\Core\\Wp\\Plugin::kern()->oppakken->uitvoeren({kid},{A}); do_action('klusmaat_klus_opgepakt',{kid},{A},$r);")
    kl.goto(php(f"echo Klusmaat\\Core\\Wp\\Plugin::url('mijn_klus',['k'=>'{tok}']);")); ok("klusser gaf zijn nummer niet vrij: geen knoppen, wel de chat", kl.locator(".km-direct").count() == 0 and "De klusser belt of appt je. Liever contact via de chat? Klik hier" in T(kl), T(kl)[-600:])
    ka.goto(DASH); ok("klusser: WhatsApp en bellen voorop, chat als keuze", ka.locator(".km-direct a").all_inner_texts() == ["WhatsApp", "Bellen"] and "Direct contact opnemen is sneller. Liever contact via de chat? Klik hier" in T(ka), T(ka)[-1500:])
    wa = ka.get_attribute(".km-direct a >> nth=0", "href"); ok("WhatsApp gaat naar het nummer van de klant, met een eerste zin", wa.startswith("https://wa.me/31612345678?text=Hoi%20Karel%20Klant%2C%20met%20Anna%20Klus") and ka.get_attribute(".km-direct a >> nth=1", "href") == "tel:+31612345678", wa)
    php(f"update_user_meta({A},'klusmaat_telefoon','06 87654321');"); ka.check("[name=aan]"); ka.click("form:has([name=aan]) button"); ka.wait_for_load_state(); ok("klusser zet zijn nummer aan", "Klanten van klussen die jij oppakt" in T(ka) and ka.is_checked("[name=aan]"))
    kl.reload(); ok("klant kan de klusser nu appen en bellen", kl.locator(".km-direct a").all_inner_texts() == ["WhatsApp", "Bellen"] and "wa.me/31687654321" in kl.get_attribute(".km-direct a >> nth=0", "href") and "Direct contact opnemen is sneller" in T(kl), T(kl)[-600:])
    ok("het nummer staat niet op zijn openbare profiel", "87654321" not in kl.request.get(php(f"echo Klusmaat\\Profiel\\Gegevens::url({A});")).text())
    ok("klantpagina past op een telefoon", kl.evaluate("document.documentElement.scrollWidth<=innerWidth"))
    if D: ka.goto(DASH); ka.screenshot(path=D + "/contact-klusser.png", full_page=True); kl.screenshot(path=D + "/contact-klant.png", full_page=True)
    php(f"update_user_meta({A},'klusmaat_telefoon','0165 123456');"); kl.reload(); ok("vast nummer: alleen bellen", kl.locator(".km-direct a").all_inner_texts() == ["Bellen"])
    kl.click("text=Liever contact via de chat"); kl.wait_for_load_state(); u = kl.url
    ok("klant is binnen zonder account", "Gesprek met Anna Klus" in T(kl) and "Nog geen berichten" in T(kl), T(kl)[:400])
    h = kl.request.get(u).headers; ok("niet in Google, niet bewaard, geen adres doorgegeven", "noindex" in h.get("x-robots-tag", "") and "no-store" in h.get("cache-control", "") and h.get("referrer-policy") == "no-referrer", h)
    ok("geen chatknop en geen statistiek op deze pagina", kl.locator("#km-chat").count() == 0 and "apply_filters('klusmaat_tag_uitgesloten'" in open(MAP + "/wp/wp-content/plugins/klusmaat-vindbaar/src/Tag.php").read() and "googletagmanager" not in kl.content())
    ok("eerlijk zolang er geen mail gaat", "nog geen mail" in T(kl))
    t = re.search(r"g=([^&#]+)", u)[1]
    ok("aangepaste link: dicht", kl.request.get(u.replace(f"-{A}-", f"-{V}-")).status == 404 and api({"X-Klusmaat-Gesprek": t[:-1] + ("0" if t[-1] != "0" else "1")})[0] == 403)
    r = vr.goto(php(f"echo Klusmaat\\Gesprekken\\Pagina::klusserUrl({kid});")); ok("andere klusser: dicht", r.status == 404 and "Karel" not in T(vr)); ok("zonder iets: dicht", api()[0] == 403 and api(q=f"?klus={kid}")[0] == 403)

    print("Praten")
    kl.fill("#km-bericht", "Hoi <b>Anna</b>, kun je dinsdag?"); kl.click("text=Verstuur >> nth=0"); kl.wait_for_selector(".km-van-mij")
    ok("melden kan meteen na het eerste bericht", kl.locator("text=Klopt er iets niet").is_visible())
    ok("bericht staat er meteen, als platte tekst", "Hoi <b>Anna</b>" in kl.inner_text(".km-van-mij") and kl.input_value("#km-bericht") == "" and kl.url == u)
    ka.goto(php("echo Klusmaat\\Core\\Wp\\Plugin::url('dashboard');")); ok("klusser ziet het op Mijn klussen", "nieuwe berichten van klanten" in T(ka) and "Open de chat (1 nieuw)" in T(ka), T(ka)[:500])
    if D: ka.screenshot(path=D + "/gesprek-dashboard.png", full_page=True)
    ka.click("text=Open de chat"); ka.wait_for_load_state(); ok("klusser leest het", "Gesprek met Karel Klant" in T(ka) and "Hoi <b>Anna</b>" in ka.inner_text(".km-van-ander"))
    ka.fill("#km-bericht", "Dinsdag om tien uur kan."); ka.click("text=Verstuur >> nth=0"); ka.wait_for_selector(".km-van-mij")
    kl.wait_for_selector(".km-van-ander", timeout=15000); ok("antwoord komt vanzelf binnen bij de klant", "Dinsdag om tien uur" in kl.inner_text(".km-van-ander"))
    ka.wait_for_selector(".km-gesprek-gelezen:not([hidden])", timeout=15000); ok("klusser ziet dat het gelezen is", True)
    ok("past op een telefoon", kl.evaluate("document.documentElement.scrollWidth<=innerWidth") and ka.evaluate("document.documentElement.scrollWidth<=innerWidth"))
    if D: kl.screenshot(path=D + "/gesprek-klant.png", full_page=True)
    zj = b.new_context(java_script_enabled=False, **tel).new_page(); zj.goto(u); zj.fill("#km-bericht", "Zonder script"); zj.click("text=Verstuur >> nth=0"); zj.wait_for_load_state(); ok("werkt ook zonder JavaScript", "Zonder script" in zj.inner_text(".km-gesprek-lijst"), T(zj)[:400])
    ok("leeg en te lang geweigerd", api({"X-Klusmaat-Gesprek": t}, {"tekst": " \n "})[0] == 400 and "te lang" in api({"X-Klusmaat-Gesprek": t}, {"tekst": "a" * 1501})[1]["fout"])
    c, r = api({"X-Klusmaat-Gesprek": t}); ok("klant krijgt geen gegevens van de klusser mee", c == 200 and "example.com" not in json.dumps(r) and "klusser_id" not in json.dumps(r), r)
    ka.request.get(B + "/"); n = len(r["berichten"]); x = ka.request.post(php(f"echo Klusmaat\\Gesprekken\\Pagina::klusserUrl({kid});"), form={"km_doe": "stuur", "klus": str(kid), "tekst": "vals"}); ok("klusser zonder nonce verstuurt niets", len(api({"X-Klusmaat-Gesprek": t})[1]["berichten"]) == n)

    print("Mail")
    kl.goto("about:blank"); ka.goto("about:blank"); n = mails("klant_nieuw_bericht")
    php(f"wp_set_current_user({A}); Klusmaat\\Gesprekken\\Toegang::alsKlusser({kid})->stuur('Ben je er nog?');"); ok("seintje staat gepland", php("echo count(array_filter(_get_cron_array(), fn($x)=>isset($x['klusmaat_gesprek_seintje'])));") != "0")
    seintje("klant"); php(f"wp_set_current_user({A}); Klusmaat\\Gesprekken\\Toegang::alsKlusser({kid})->stuur('Hallo?');"); seintje("klant")
    ok("één mail voor twee ongelezen berichten", mails("klant_nieuw_bericht") == n + 1, mails("klant_nieuw_bericht") - n)
    m = php("echo $wpdb->get_var(\"SELECT CONCAT_WS(' ',l.onderwerp,l.bericht) FROM {$wpdb->prefix}klusmaat_mail_log l WHERE type='klant_nieuw_bericht' ORDER BY id DESC LIMIT 1\");")
    ok("mail heeft een werkende link en geen tekst van het bericht", t in m and "Ben je er nog" not in m, m[:300])
    api({"X-Klusmaat-Gesprek": t}); seintje("klant"); ok("gelezen: geen mail", mails("klant_nieuw_bericht") == n + 1)

    print("Stoppen en melden")
    kl.goto(u); kl.click("text=Stop dit gesprek"); kl.click("text=Ja, stop"); kl.wait_for_load_state(); ok("klant stopt het gesprek", "Je hebt dit gesprek gestopt" in T(kl) and not kl.locator(".km-gesprek-form").is_visible(), T(kl)[-500:])
    ok("klusser kan niets meer sturen", "gestopt" in php(f"wp_set_current_user({A}); echo Klusmaat\\Gesprekken\\Toegang::alsKlusser({kid})->stuur('Toch')[1];"))
    kl.click("text=Ga weer verder"); kl.wait_for_load_state(); ok("en kan weer verder", kl.locator(".km-gesprek-form").is_visible())
    ba = login(b.new_context(viewport={"width": 1100, "height": 900}), "beheer", "beheer"); gid = gesprek("id"); BU = f"{B}/wp-admin/admin.php?page=klusmaat-gesprekken"
    ba.goto(BU + f"&gesprek={gid}"); ok("beheerder kan een gewoon gesprek niet lezen", "privé" in T(ba) and "Dinsdag" not in ba.content())
    kl.click("text=Klopt er iets niet"); kl.fill("#km-reden", "Hij vraagt vooruit geld"); kl.click("text=Verstuur melding"); kl.wait_for_load_state(); ok("klant meldt het", "Bedankt voor je melding" in T(kl))
    ba.goto(BU + f"&gesprek={gid}"); ok("daarna wel, met de reden, en dat staat in het logboek", "vooruit geld" in T(ba) and "Dinsdag om tien" in T(ba) and int(php("echo $wpdb->get_var(\"SELECT COUNT(*) FROM {$wpdb->prefix}klusmaat_logboek WHERE actie='gesprek_gelezen'\");")) > 0)
    ba.click("text=Melding is afgehandeld"); ba.wait_for_load_state(); ba.goto(BU + f"&gesprek={gid}"); ok("afgehandeld: weer dicht", "Dinsdag" not in ba.content())

    print("Sluiten en wissen")
    php(f"Klusmaat\\Core\\Wp\\Plugin::kern()->aanvragen->sluitenDoorBeheerder({kid},1);"); ok("na sluiten van de klus kun je nog afspreken", api({"X-Klusmaat-Gesprek": t})[1]["dicht"] == "")
    php(f"$wpdb->query(\"UPDATE {{$wpdb->prefix}}klusmaat_aanvragen SET gesloten_op='2026-01-01 10:00:00' WHERE id={kid}\");"); ok("een maand later alleen nog lezen", "al een tijd gesloten" in api({"X-Klusmaat-Gesprek": t})[1]["dicht"])
    e = php("echo wp_json_encode(Klusmaat\\Gesprekken\\Start::export('karel@example.com'));"); ok("klant kan zijn berichten opvragen", "Zonder script" in e)
    php("Klusmaat\\Core\\Wp\\Privacy::wis('karel@example.com');"); ok("gegevens gewist: gesprek weg", gesprek("COUNT(*)") == "0" and php(f"echo $wpdb->get_var(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}klusmaat_gesprek_berichten WHERE gesprek_id={gid}\");") == "0" and api({"X-Klusmaat-Gesprek": t})[0] == 403)
    ok("geen fouten in de browser", not js, js); b.close()
einde()
