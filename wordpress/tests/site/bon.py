#!/usr/bin/env python3
"""Test uitgave 21: de werkbon op de homepage opent op zijn plek, zonder dat de pagina opnieuw laadt.
Gebruik: python3 wordpress/tests/site/bon.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
from playwright.sync_api import sync_playwright
from _hulp import *
php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\"); update_option('klusmaat_chat', array_merge((array)get_option('klusmaat_chat',[]),['aan'=>1])); $m=(array)get_option('klusmaat_mail',[]); $m['testmodus']=1; update_option('klusmaat_mail',$m);")
KLUS, PLAATS = "#km-klustype_id", "#km-plaats_id"

with sync_playwright() as p:
    b = p.chromium.launch(); q = b.new_context(viewport={"width": 390, "height": 844}).new_page(); js = []; q.on("pageerror", lambda e: js.append(str(e)))
    laadt = []; q.on("request", lambda r: r.is_navigation_request() and laadt.append(r.url))
    vorm, lijst = q.locator(".km-bon-plek form"), q.locator(".km-hero-onder > .km-stapel")
    gekozen = lambda s: q.evaluate("s=>document.querySelector(s).selectedOptions[0].text", s)
    print("Openen"); q.goto(B + "/"); laadt.clear(); q.select_option("#km-plaats", label="Wouw"); q.click(".km-rij:has-text('Schilderwerk')"); vorm.wait_for(state="visible")
    ok("geen nieuwe pagina", laadt == [], laadt); ok("lijst maakt plaats voor blad 1", not lijst.is_visible() and q.locator(".km-stapel-formulier").is_visible() and not q.locator(".km-bon-blad2").is_visible())
    ok("vak: klussen van dat vak bovenaan, nog niets gekozen", gekozen(KLUS) == "Kies schilderwerk" and q.input_value(KLUS) == "" and q.get_attribute(KLUS + " optgroup >> nth=0", "label") == "Schilderwerk", gekozen(KLUS))
    ok("plaats gaat mee", gekozen(PLAATS) == "Wouw"); ok("adres hoort bij de werkbon", "/werkbon/?klus=schilderwerk" in q.url, q.url); ok("aandacht op het formulier en in beeld", q.evaluate("document.activeElement.textContent") == "Blad 1: de klus" and 0 <= q.evaluate("document.querySelector('.km-bon-plek').getBoundingClientRect().top") < 300)
    q.wait_for_timeout(400); ok("chatknop wijkt", not q.locator(".km-chat-knop").is_visible()); ok("past op de telefoon", q.evaluate("document.documentElement.scrollWidth") <= 390)

    print("Terug en een andere klus"); q.fill("#km-omschrijving", "BONTEST de kraan lekt al dagen"); q.go_back(); ok("terugknop toont de lijst", lijst.is_visible() and not vorm.is_visible() and "werkbon" not in q.url)
    q.go_forward(); ok("vooruit toont het formulier, tekst staat er nog", vorm.is_visible() and q.input_value("#km-omschrijving").startswith("BONTEST")); q.click("text=Terug naar alle klussen"); lijst.wait_for(state="visible"); ok("knop terug", not vorm.is_visible())
    q.click(".km-rijen .km-rij-balk"); vorm.wait_for(state="visible"); q.go_back(); lijst.wait_for(state="visible"); q.evaluate("document.querySelector(\"a[href*='klus=lekkage']\").click()"); vorm.wait_for(state="visible"); ok("klus verderop op de pagina: meteen gekozen", gekozen(KLUS) == "Lekkage", gekozen(KLUS)); ok("formulier in beeld", 0 <= q.evaluate("document.querySelector('.km-bon-plek').getBoundingClientRect().top") < 300)
    ok("nog steeds dezelfde pagina", laadt == [], laadt)

    print("Invullen en versturen"); q.click("[data-km-volgende]"); ok("blad 2", q.locator(".km-bon-blad2").is_visible() and "Lekkage in Wouw" in q.inner_text(".km-bon-samen")); q.go_back(); ok("terug naar blad 1, niet naar de lijst", q.locator(".km-stapel-formulier").is_visible() and vorm.is_visible()); q.click("[data-km-volgende]")
    q.fill("#km-telefoon", "06-1234 5678"); ok("nummer in vaste vorm", q.input_value("#km-telefoon") == "0612345678", q.input_value("#km-telefoon"))
    for k, v in dict(naam="Bon Test", email="bon@example.com", adres="Dorp 1", postcode="4724 AA").items(): q.fill("#km-" + k, v)
    q.wait_for_timeout(3000); q.click("text=Werkbon versturen"); q.wait_for_url("**/werkbon/**"); q.wait_for_load_state(); ok("verstuurd", "verstuurd" in q.inner_text("h1"), q.inner_text("h1")); ok("geen fouten in het script", js == [], js)

    print("Als het niet lukt"); m = b.new_context().new_page(); m.goto(B + "/"); m.route("**/werkbon/**", lambda r: r.continue_() if r.request.is_navigation_request() else r.fulfill(status=200, body="<p>Even wachten</p>")); m.click(".km-rij:has-text('Tuinwerk')"); m.wait_for_url("**/werkbon/?klus=tuinwerk*"); ok("dan opent de gewone werkbon", m.inner_text("h1") == "Vul je werkbon in" and m.evaluate("s=>document.querySelector(s).selectedOptions[0].text", KLUS) == "Kies tuinwerk")
    z = b.new_context(java_script_enabled=False).new_page(); z.goto(B + "/"); z.click(".km-rij:has-text('Elektra')"); ok("zonder script ook", "/werkbon/?klus=elektra" in z.url and z.locator("form.km-bladen").count() == 1)
    n = b.new_context().new_page(); n.goto(B + "/"); n.click(".km-rij >> nth=1"); n.locator(".km-bon-plek form").wait_for(state="visible"); n.reload(); ok("vernieuwen geeft de gewone werkbon", n.inner_text("h1") == "Vul je werkbon in")
    php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}klusmaat_aanvragen WHERE omschrijving LIKE 'BONTEST%'\");"); b.close()
einde()
