#!/usr/bin/env python3
"""Test de beheerschermen: Lokaal, plaatsen, klussers, logboek, menu en weergave op een telefoon.

Gebruik: python3 wordpress/tests/site/beheer.py http://localhost:8095/klus [map voor schermafdrukken]
Verwacht een testsite met beheerder beheer/beheer. Verandert gegevens, dus nooit op de echte site draaien.
"""
import re, sys, time, urllib.error, urllib.request
from playwright.sync_api import sync_playwright

B = sys.argv[1].rstrip("/") if len(sys.argv) > 1 else "http://localhost:8099"
D = sys.argv[2] if len(sys.argv) > 2 else None
fout = 0


def ok(naam, goed, extra=""):
    global fout
    print(("ok   " if goed else "FOUT ") + naam + ("" if goed else "  -> " + str(extra)[:400]))
    fout += not goed


A = B + "/wp-admin/admin.php?page=klusmaat"
T = B + "/wp-admin/edit-tags.php?post_type=klusmaat_klus&taxonomy="
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    c = b.new_context(viewport={"width": 1280, "height": 900}); a = c.new_page()
    js = []; a.on("pageerror", lambda e: js.append(str(e)) if "ViewTransition" not in str(e) else None)  # melding van WordPress zelf
    a.goto(B + "/wp-login.php"); a.fill("#user_login", "beheer"); a.fill("#user_pass", "beheer"); a.click("#wp-submit"); a.wait_for_load_state()
    tekst = lambda: a.inner_text("#wpbody-content")

    # Lokaal
    a.goto(A + "-lokaal"); t = tekst()
    ok("alle plaatspagina's hebben tekst", "60 van 60" in t, t[:300])
    ok("geen lege of korte cel", a.locator(".km-kort").count() == 0)
    leeg = 0
    for h in a.eval_on_selector_all(".km-kruis tbody tr td:first-child a", "e=>e.map(x=>x.href)"):
        a.goto(h); leeg += a.eval_on_selector_all("textarea", "e=>e.filter(x=>!x.value.trim()).length")
    ok("geen leeg tekstvak bij een plaats", leeg == 0, leeg)
    a.goto(A + "-lokaal&plaats=wouw")
    oud = a.input_value("#km-t-schilder"); a.fill("#km-t-schilder", "Kort."); ok("teller telt mee", a.inner_text("[data-telt=km-t-schilder]") == "1")
    a.fill("#km-t-schilder", oud + "\n\nExtra regel."); a.click("text=Teksten voor Wouw opslaan"); a.wait_for_load_state()
    ok("bewaard en terug op dezelfde plaats", "Opgeslagen" in tekst() and a.input_value("#km-t-schilder").endswith("Extra regel."))
    a.goto(A + "-lokaal"); ok("andere plaatsen blijven staan na opslaan", "60 van 60" in tekst())

    # Slug wijzigen en terug
    def slug(van, naar):
        a.goto(T + "klusmaat_plaats"); a.click("a.row-title:text-is('Wouw')"); a.wait_for_load_state()
        a.fill("#slug", naar); a.click("input[type=submit]"); a.wait_for_load_state()
    slug("wouw", "wouw-dorp"); a.goto(A + "-lokaal&plaats=wouw-dorp")
    ok("teksten verhuizen mee met een nieuwe link", a.locator("#km-t-schilder").count() == 1 and a.input_value("#km-t-schilder").endswith("Extra regel."))
    slug("wouw-dorp", "wouw"); a.goto(A + "-lokaal&plaats=wouw"); a.fill("#km-t-schilder", oud); a.click("text=Teksten voor Wouw opslaan"); a.wait_for_load_state()

    # Plaatsen en soorten
    a.goto(T + "klusmaat_plaats")
    ok("Plaatsen staat in het menu en is actief", a.locator("#toplevel_page_klusmaat .wp-submenu li.current a:text-is('Plaatsen')").count() == 1)
    ok("geen loos beschrijvingsveld", not a.locator("#tag-description").is_visible())
    ok("kolom met teksten", a.locator("td.km_teksten:has-text('Compleet')").count() == 10)
    a.fill("#tag-name", "Testdorp"); a.click("#submit"); a.wait_for_selector("a.row-title:text-is('Testdorp')")
    a.goto(A + "-lokaal"); ok("nieuwe plaats verschijnt als leeg", a.locator("tr:has-text('Testdorp') .km-kort").count() == 6)
    tid = re.search(r"tag_ID=(\d+)", (a.goto(T + "klusmaat_plaats"), a.get_attribute("a.row-title:text-is('Testdorp')", "href"))[1]).group(1)

    # Klusser toevoegen
    mail = f"piet{int(time.time())}@example.com"
    a.goto(A + "-klussers&klusser=nieuw"); a.fill("#km-naam", "Piet Test"); a.fill("#km-email", mail); a.fill("#km-telefoon", "0600000002")
    a.click("button:text-is('Klusser toevoegen')"); a.wait_for_load_state()
    ok("zonder plaats een nette fout, invoer blijft", "minstens één plaats" in tekst() and a.input_value("#km-naam") == "Piet Test", tekst()[:300])
    a.check(f"input[name='plaatsen[]'][value='{tid}']"); a.locator("input[name='soorten[]']").first.check()
    a.click("button:text-is('Klusser toevoegen')"); a.wait_for_load_state(); ok("klusser toegevoegd", "Klusser toegevoegd" in tekst(), tekst()[:300])
    kurl = a.url.split("&bewaard")[0]
    a.fill("#km-naam", "Piet Gewijzigd"); a.click("button:text-is('Opslaan')"); a.wait_for_load_state(); ok("klusser gewijzigd", "Piet Gewijzigd" in a.inner_text("h1"))
    a.click("text=Link voor wachtwoord maken"); a.wait_for_load_state(); link = a.input_value("input[readonly]")
    a.reload(); ok("link maar één keer zichtbaar", a.locator("input[readonly]").count() == 0)
    k = b.new_context().new_page(); k.goto(link); k.fill("#km-wachtwoord", "proef-wachtwoord-lokaal-9"); k.click("text=Wachtwoord opslaan"); k.wait_for_load_state(); k.context.clear_cookies()
    k.goto(B + "/inloggen/"); k.fill("#km-email", mail); k.fill("#km-wachtwoord", "proef-wachtwoord-lokaal-9"); k.click(".km-pagina button:text-is('Inloggen')"); k.wait_for_load_state()
    ok("klusser kiest zelf wachtwoord en komt op zijn dashboard", "Open klussen in jouw regio" in k.inner_text("body"), k.inner_text("body")[:300])
    a.goto(A + "-klussers&klusser=1"); ok("beheerder is niet via dit scherm te wijzigen", "bestaat niet" in tekst())

    # Verwijderen van een plaats in gebruik
    a.goto(T + "klusmaat_plaats"); ok("plaats in gebruik heeft geen verwijderknop", a.locator(f"#tag-{tid} .delete").count() == 0)
    a.check(f"#cb-select-{tid}"); a.select_option("#bulk-action-selector-top", "delete"); a.once("dialog", lambda d: d.accept()); a.click("#doaction"); a.wait_for_load_state()
    ok("ook niet via bulkactie", "kan niet weg" in a.inner_text("body"), a.inner_text("body")[:200])
    a.goto(kurl); a.uncheck(f"input[name='plaatsen[]'][value='{tid}']"); a.locator("input[name='plaatsen[]']").first.check(); a.click("button:text-is('Opslaan')"); a.wait_for_load_state()
    a.goto(T + "klusmaat_plaats"); a.check(f"#cb-select-{tid}"); a.select_option("#bulk-action-selector-top", "delete"); a.once("dialog", lambda d: d.accept()); a.click("#doaction"); a.wait_for_load_state()
    ok("vrije plaats mag wel weg", a.locator("a.row-title:text-is('Testdorp')").count() == 0)
    a.goto(A + "-klussers"); a.locator("tr:has-text('Piet Gewijzigd') a:text-is('Blokkeren')").first.click(); a.wait_for_load_state(); a.select_option("#km-grond", "regels"); a.click("#besluit button:text-is('Blokkeren')"); a.wait_for_load_state()
    ok("knop Alle is actief", "button-primary" in a.get_attribute("a.button:text-is('Alle')", "class"))

    # Volgorde van soorten
    a.goto(T + "klusmaat_klustype"); a.click("a.row-title:has-text('Elektra')"); a.wait_for_load_state(); v = a.input_value("#km-volgorde")
    a.fill("#km-volgorde", "1"); a.click("input[type=submit]"); a.wait_for_load_state(); a.goto(T + "klusmaat_klustype")
    ok("volgorde is in te stellen", a.inner_text("tr:has(a.row-title:has-text('Elektra')) td.km_volgorde").strip().endswith("1"))
    a.click("a.row-title:has-text('Elektra')"); a.wait_for_load_state(); a.fill("#km-volgorde", v); a.click("input[type=submit]"); a.wait_for_load_state()

    a.goto(A + "-logboek"); t = tekst(); ok("logboek leesbaar", "Klusser aangemeld" in t and "{" not in t and "klusser_" not in t, t[:300])
    a.goto(A); ok("mailstatus klopt", "Niet ingesteld" not in tekst())
    a.goto(A + "-hulp"); ok("zoekvragen tonen vaste woorden", tekst().count("Kent al:") >= 15)

    # Telefoon
    m = b.new_context(viewport={"width": 390, "height": 844}, storage_state=c.storage_state()).new_page(); breed = []
    for s in ["", "-klussen", "-klussers", "-klussers&klusser=nieuw", "-logboek", "-instellingen", "-lokaal", "-lokaal&plaats=wouw", "-mail", "-chat", "-hulp", "-winkel", "-ai", "-vindbaar", "-besloten"]:
        m.goto(A + s); w = m.evaluate("document.documentElement.scrollWidth")
        if w > 392: breed.append((s, w))
        if D: m.screenshot(path=f"{D}/tel{s.replace('&','_').replace('=','_') or '-overzicht'}.png", full_page=True)
    ok("elk scherm past op een telefoon", not breed, breed)
    if D:
        for s in ["-lokaal", "-lokaal&plaats=wouw", "-klussers", "-logboek"]:
            a.goto(A + s); a.screenshot(path=f"{D}/pc{s.replace('&','_').replace('=','_')}.png", full_page=True)
    ok("geen scriptfouten", not js, js)

for pad in ["/wp-json/wp/v2/users", "/?rest_route=/wp/v2/users/1"]:
    try: code = urllib.request.urlopen(B + pad).status
    except urllib.error.HTTPError as e: code = e.code
    ok("gebruikerslijst dicht: " + pad, code == 401, code)
print(f"\n{fout} fout(en)"); sys.exit(1 if fout else 0)
