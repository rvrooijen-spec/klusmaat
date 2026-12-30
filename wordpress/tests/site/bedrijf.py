"""Test: adres, bedrijf, KVK en vragen van een klusser. Aanmelden, aanvullen, goedkeuren, oppakken en wat klanten zien.
Gebruik: python3 bedrijf.py <map met wp> [http://localhost:8099] [map voor afdrukken]"""
import time
from playwright.sync_api import sync_playwright
from _hulp import ok, php, klusser, klus, login, bedrijf_invullen, open_stappen, stuur_aanmelding, einde, B, D

T = lambda q: q.inner_text("body")
K = "Klusmaat\\Core\\Wp\\"
KLAAR = "Verstuurd. We kijken je wijziging na"
php("$wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%km_%'\"); $wpdb->query(\"DELETE FROM {$wpdb->usermeta} WHERE meta_key='klusmaat_kvk'\");")
DASH = php(f"echo {K}Plugin::url('dashboard');"); mail = f"bed{int(time.time())}@example.com"
C = klusser("kaal", "Kaal Klusser", profiel=False); php(f"foreach(array_keys({K}Bedrijf::VELDEN) as $k) delete_user_meta({C},'klusmaat_'.$k); delete_user_meta({C},'klusmaat_antwoorden'); update_user_meta({C},'klusmaat_telefoon','0613131313');")
i, t = klus(); L = B + "/wp-admin/admin.php?page=klusmaat-klussers"
with sync_playwright() as p:
    b = p.chromium.launch(); js = []; scherm = {"width": 390, "height": 844}
    print("Aanmelden")
    q = b.new_context(viewport=scherm).new_page(); q.on("pageerror", lambda e: js.append(str(e))); q.goto(B + "/klusser-worden/")
    if D: q.screenshot(path=D + "/bedrijf-aanmelden.png", full_page=True)
    ok("past op een telefoon", q.evaluate("document.documentElement.scrollWidth<=innerWidth")); open_stappen(q)
    def stuur():
        q.fill("[name=wachtwoord]", "een-lang-wachtwoord"); q.wait_for_timeout(3300); stuur_aanmelding(q)
    q.fill("[name=naam]", "Bea Bedrijf"); q.fill("[name=email]", mail); q.fill("[name=telefoon]", "0612121212"); q.locator("[name='plaatsen[]']").first.check(); q.locator("[name='soorten[]']").first.check(); q.check("[name=akkoord]"); stuur()
    f = q.locator(".km-fout").all_inner_texts(); ok("alles is verplicht", len(f) == 11, (len(f), f))
    bedrijf_invullen(q, kvk="1234", sinds="1812"); stuur(); f = q.locator(".km-fout").all_inner_texts(); ok("fout KVK en jaar geweigerd, rest blijft staan", len(f) == 2 and "8 cijfers" in f[0] + f[1] and q.input_value("[name=adres]") == "Klusstraat 12" and q.is_checked("[name=offerte][value=ja]"), f)
    q.fill("[name=kvk]", "8765 4321"); q.fill("[name=sinds]", "2015"); stuur(); ok("aangemeld", "Je aanmelding wordt bekeken" in T(q), q.locator(".km-fout").all_inner_texts())
    U = int(php(f"echo get_user_by('email','{mail}')->ID;")); ok("zo bewaard", php(f"echo implode('|',{K}Bedrijf::van({U}));") == "Test Klusbedrijf|87654321|Klusstraat 12|4701 AB|Roosendaal" and php(f"echo count({K}Bedrijf::mist({U}));") == "0")
    ok("ziet zijn gegevens ook voor goedkeuring", "Klusstraat 12" in T(q) and "Doet dit werk sinds 2015" in T(q))
    print("Klusser zonder gegevens")
    k = login(b.new_context(viewport=scherm), "kaal"); k.goto(DASH); ok("ziet wat er mist", "Dit mist nog: bedrijfsnaam, KVK-nummer, straat en huisnummer" in T(k), T(k)[:600])
    if D: k.screenshot(path=D + "/bedrijf-dashboard.png", full_page=True)
    rij = lambda: int(php(f"echo $wpdb->get_var(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}klusmaat_ontgrendelingen WHERE user_id={C}\");"))
    k.locator("button:text-is('Oppakken')").first.click(); k.wait_for_load_state(); ok("kan niet oppakken", rij() == 0 and "Vul eerst je gegevens aan" in T(k))
    for n, v in {"bedrijf": "Kaal & Zn", "kvk": "87654321", "adres": "Dorpsstraat 5", "postcode": "4724aa", "woonplaats": "Wouw"}.items(): k.fill(f"#km-{n}", v)
    k.click("text=Vraag wijziging aan"); k.wait_for_load_state(); ok("aangevraagd", KLAAR in T(k) and "Dit mist nog: antwoorden voor klanten" in T(k), T(k)[:900])
    k.click("#km-antwoorden ~ .km-bon button:text-is('Opslaan')"); k.wait_for_load_state(); ok("lege vragen: fouten", k.locator(".km-fout").count() == 6, k.locator(".km-fout").all_inner_texts())
    k.fill("[name=sinds]", "2010"); [k.check(f"[name={n}][value={v}]") for n, v in {"verzekerd": "nee", "co": "ja", "voorrijkosten": "soms", "offerte": "soms"}.items()]; k.check("[name='tijden[]'][value=avond]")
    k.click("#km-antwoorden ~ .km-bon button:text-is('Opslaan')"); k.wait_for_load_state(); ok("antwoorden meteen opgeslagen", "Opgeslagen. Klanten zien dit nu." in T(k) and "Heeft geen aansprakelijkheidsverzekering" in T(k))
    ok("nu alleen nog wachten op goedkeuring", "We kijken je gegevens na. Daarna kun je klussen oppakken." in T(k))
    print("Beheer")
    a = login(b.new_context(viewport=scherm), "beheer", "beheer"); a.goto(f"{L}&klusser={C}")
    ok("beheer ziet de aanvraag", "Dorpsstraat 5" in a.inner_text(".km-wijziging") and "4724 AA" in a.inner_text(".km-wijziging")); a.click("text=Wijziging goedkeuren"); a.wait_for_load_state()
    x = T(a); ok("bedrijf controleren: KVK, dubbel nummer, CO", "Zoek op bij de KVK" in x and "hoort ook bij Bea Bedrijf" in x and "Zoek op in het register" in x and "Mist nog" not in x, x[:1500])
    if D: a.screenshot(path=D + "/bedrijf-beheer.png", full_page=True)
    ok("beheer past op een telefoon", a.evaluate("document.documentElement.scrollWidth") <= 392)
    a.fill("#km-kvk", "12"); a.click("button:text-is('Opslaan') >> nth=0"); a.wait_for_load_state(); ok("beheer: fout KVK geweigerd", "8 cijfers" in T(a)); a.goto(f"{L}&klusser=nieuw"); ok("nieuwe klusser: bedrijf mag leeg", a.locator("#km-kvk[required]").count() == 0 and a.locator("#km-kvk").count() == 1)
    print("Klant")
    k.goto(DASH); ok("melding weg", "Vul eerst je gegevens aan" not in T(k) and "We kijken je gegevens na" not in T(k)); php(f"{K}Plugin::kern()->oppakken->uitvoeren({i},{C});")
    z = b.new_context(viewport=scherm).new_page(); z.goto(php(f"echo {K}Plugin::url('mijn_klus',['k'=>'{t}']);")); w = z.inner_text(".km-wie"); ok("klant ziet alles wat de ACM vraagt", all(s in w for s in ("Kaal & Zn", "87654321", "Dorpsstraat 5, 4724 AA Wouw", "kaal@example.com", "0613131313")), w)
    ok("en bij wie hij moet zijn", "Bij wie moet je zijn?" in T(z) and "Elke klusser op Klusmaat is een bedrijf" in T(z))
    z.click("text=Wat deze klusser zelf aangeeft"); ok("klant ziet de antwoorden", all(s in T(z) for s in ("Doet dit werk sinds 2010", "Heeft een CO-certificaat", "Rekent soms voorrijkosten", "Werkt doordeweeks in de avond")), T(z)[-900:])
    if D: z.screenshot(path=D + "/bedrijf-klant.png", full_page=True)
    k.goto(B + "/mijn-profiel/"); ok("profiel gebruikt dezelfde bedrijfsnaam", "Kaal & Zn, KVK 87654321" in T(k) and k.locator("[name=kvk]").count() == 0); k.fill("[name=over]", "Wij doen al jaren klussen in en om het huis, groot en klein."); k.check("[name=zichtbaar]"); k.click("button:text-is('Opslaan')"); k.wait_for_load_state()
    u = php(f"echo Klusmaat\\Profiel\\Gegevens::url({C});"); z.goto(u); ok("openbaar profiel: antwoorden wel, adres niet", "Goed om te weten" in T(z) and "KVK 87654321" in T(z) and "Dorpsstraat" not in z.content() and "4724" not in z.content() and "0613131313" not in z.content() and "kaal@" not in z.content() and "Dit is een bedrijf" in T(z), T(z)[:700])
    if D: z.screenshot(path=D + "/bedrijf-profiel.png", full_page=True)
    print("Klusmaat zelf")
    S = B + "/wp-admin/admin.php?page=klusmaat-instellingen"; oud = php("echo base64_encode(serialize(get_option('klusmaat_instellingen')));")
    a.goto(S); z.goto(B + "/contact/"); ok("contactpagina wacht tot alles is ingevuld", "Mist nog: Naam van je bedrijf" in T(a) and "Btw-nummer" not in T(z))
    for n, v in {"contact_email": "hallo@example.com", "eigen_naam": "Testbedrijf", "eigen_adres": "Testweg 1, 4701 AB Roosendaal", "eigen_kvk": "1234 5678", "eigen_btw": "nl123456789b01", "eigen_telefoon": "+31 165 123456", "eigen_tijden": "Werkdagen van 9 tot 17 uur"}.items(): a.fill(f"#{n}", v)
    a.click("button:text-is('Opslaan')"); a.wait_for_load_state(); z.reload(); x = T(z); ok("contactpagina compleet", all(s in x for s in ("Testbedrijf", "Testweg 1", "12345678", "NL123456789B01", "0165123456", "Werkdagen", "Waarvoor kun je bij ons terecht?")) and "volgt voordat" not in x and "Alles is ingevuld" in T(a), x[:900])
    ok("contactpagina past op een telefoon", z.evaluate("document.documentElement.scrollWidth<=innerWidth"))
    if D: z.screenshot(path=D + "/acm-contact.png", full_page=True)
    php(f"update_option('klusmaat_instellingen',unserialize(base64_decode('{oud}')));")
    e = php(f"echo json_encode({K}Privacy::exporteer('kaal@example.com'));"); ok("inzageverzoek bevat de klusser", "Dorpsstraat 5" in e, e[:300]); ok("geen fouten in de browser", not js, js); b.close()
php(f"require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user({C}); wp_delete_user({U}); $wpdb->query(\"DELETE FROM {{$wpdb->prefix}}klusmaat_aanvragen WHERE id={i}\");")
einde()
