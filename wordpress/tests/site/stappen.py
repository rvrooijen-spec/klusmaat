#!/usr/bin/env python3
"""Test uitgave 16: werkbon in twee stappen, kortere homepage, uitleg over goedkeuren, eigen plaatjes en de chatknop.
Gebruik: python3 wordpress/tests/site/stappen.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
from playwright.sync_api import sync_playwright
from _hulp import *
php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\"); update_option('klusmaat_chat', array_merge((array)get_option('klusmaat_chat',[]),['aan'=>1]));")
def shot(q, n, **k):
    if D: q.screenshot(path=f"{D}/{n}.png", **{"full_page": True, **k})


with sync_playwright() as p:
    b = p.chromium.launch(); q = b.new_context(viewport={"width": 390, "height": 844}).new_page(); fouten_js = []; q.on("pageerror", lambda e: fouten_js.append(str(e)))
    b1, b2 = q.locator(".km-stapel-formulier"), q.locator(".km-bon-blad2")
    print("Werkbon"); q.goto(B + "/werkbon/"); shot(q, "blad1"); ok("begint met alleen blad 1", b1.is_visible() and not b2.is_visible())
    q.click("[data-km-volgende]"); ok("eerst nakijken", b1.is_visible() and q.locator(".km-stapel-formulier .km-fout").count() == 3); ok("cursor bij de eerste fout", q.evaluate("document.activeElement.id") == "km-klustype_id"); shot(q, "blad1-fout")
    q.select_option("#km-klustype_id", label="Lekkage"); q.select_option("#km-plaats_id", label="Wouw"); q.fill("#km-omschrijving", "Bel mij op 0612345678 voor de kraan"); q.click("[data-km-volgende]"); ok("geen nummer in de omschrijving", "geen telefoonnummer" in q.inner_text("#km-omschrijving-fout"))
    q.fill("#km-omschrijving", "STAPTEST de kraan in de keuken lekt"); q.click("[data-km-volgende]"); shot(q, "blad2"); ok("dan blad 2", b2.is_visible() and not b1.is_visible() and "Lekkage in Wouw" in q.inner_text(".km-bon-samen")); ok("kop krijgt de aandacht", q.evaluate("document.activeElement.textContent") == "Blad 2: jij"); ok("bovenaan in beeld", 0 <= q.evaluate("document.querySelector('.km-bladen').getBoundingClientRect().top") < 60, q.evaluate("document.querySelector('.km-bladen').getBoundingClientRect().top"))
    q.fill("#km-naam", "Stap Test"); q.go_back(); ok("terugknop van de telefoon gaat naar blad 1", b1.is_visible() and "werkbon" in q.url); q.go_forward(); ok("en vooruit weer naar blad 2", b2.is_visible() and q.input_value("#km-naam") == "Stap Test")
    q.click("[data-km-terug]"); ok("knop terug", b1.is_visible() and q.input_value("#km-omschrijving").startswith("STAPTEST")); q.click("[data-km-volgende]")
    for k, v in dict(email="stap@example.com", telefoon="0612345678", adres="Dorp 1", postcode="4701 AA").items(): q.fill("#km-" + k, v)
    q.wait_for_timeout(3000); q.click("text=Werkbon versturen"); q.wait_for_load_state(); ok("fout op blad 2: je blijft daar", b2.is_visible() and "hoort bij Roosendaal" in q.inner_text("#km-postcode-fout")); ok("melding is te zien", q.locator(".km-melding-fout").is_visible())
    q.click("[data-km-terug]"); ok("terug werkt ook na een fout", b1.is_visible()); q.click("[data-km-volgende]"); q.fill("#km-postcode", "4724 AA"); q.wait_for_timeout(3000); q.click("text=Werkbon versturen"); q.wait_for_load_state(); ok("verstuurd", "verstuurd" in q.inner_text("h1"))
    ok("geen fouten in het script", fouten_js == [], fouten_js)
    z = b.new_context(java_script_enabled=False).new_page(); z.goto(B + "/werkbon/"); ok("zonder script: beide bladen", z.locator(".km-bon-blad2").is_visible() and z.locator(".km-stapel-formulier").is_visible() and not z.locator("[data-km-volgende]").is_visible())

    print("Homepage"); q.goto(B + "/"); h = q.evaluate("document.documentElement.scrollHeight/844"); shot(q, "home"); ok("hooguit 10 schermen op een telefoon", h <= 10, h); print(f"        ({h:.1f} schermen)")
    ok("goedgekeurd staat vooraan met uitleg", "KVK-nummer" in q.inner_text(".km-belofte >> nth=0")); q.click("text=Wat controleren we niet?"); q.wait_for_timeout(300); ok("antwoord klapt open", q.locator("#km-controle").is_visible())
    ok("één blok uit het blog", q.locator("h2:has-text('Eerst zelf proberen')").count() == 1 and q.locator("h2:has-text('Tips voor in huis')").count() == 0 and "Tips van klussers" not in q.content())
    d = b.new_context(viewport={"width": 1280, "height": 900}).new_page(); d.goto(B + "/"); shot(d, "home-breed"); ok("op een computer staan de vakken er nog", d.locator(".km-tegels").is_visible())
    d.goto(B + "/blog/"); s = d.eval_on_selector_all(".km-rij-beeld img", "e=>e.map(i=>i.getAttribute('src'))"); ok("elk artikel een eigen plaatje", len(s) == len(set(s)) >= 15, s)
    d.goto(B + "/blog/kitrand-badkamer-vervangen/"); ok("geen radiator bij de kitrand", d.locator("img[src*=loodgieterswerk]").count() == 0)

    print("Chatknop"); q.goto(B + "/werkbon/"); q.wait_for_timeout(500); kn = q.locator(".km-chat-knop"); ok("weg zolang het formulier in beeld is", not kn.is_visible()); q.evaluate("scrollTo(0,document.body.scrollHeight)"); q.wait_for_timeout(400)
    q.goto(B + "/"); q.wait_for_timeout(300); q.evaluate("scrollTo(0,4200)"); q.wait_for_timeout(400); q.evaluate("scrollTo(0,4000)"); q.wait_for_timeout(400); ok("wel verderop op de homepage", kn.is_visible())
    for w in (320, 360, 390):
        k = b.new_context(viewport={"width": w, "height": 740}).new_page()
        for u in ("/", "/werkbon/", "/klusser-worden/", "/melden/", "/voorwaarden/", "/blog/", "/inloggen/"):
            k.goto(B + u); br = k.evaluate("document.documentElement.scrollWidth"); br <= w or ok(f"{u} past op {w}", False, br)
    ok("alles past op 320, 360 en 390 breed", True)
    b.close()
einde()
