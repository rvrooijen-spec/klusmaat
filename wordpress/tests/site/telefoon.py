"""Test de telefoonvelden: vaste vorm tijdens het typen, 06 of vast bij de klant, 06 verplicht bij de klusser.
Gebruik: python3 telefoon.py <map met wp> [http://localhost:8099] [map voor afdrukken]"""
import time
from playwright.sync_api import sync_playwright
from _hulp import bedrijf_invullen, ok, php, login, einde, B, D

T = lambda q: q.inner_text("body")
php("$wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%km_%'\");")
with sync_playwright() as p:
    b = p.chromium.launch(); js = []
    c = b.new_context(viewport={"width": 390, "height": 844}); q = c.new_page(); q.on("pageerror", lambda e: js.append(str(e)))
    q.goto(B + "/werkbon/?klus=lekkage"); q.select_option("[name=plaats_id]", label="Wouw"); q.fill("[name=omschrijving]", "TELTEST de kraan in de keuken lekt"); q.click("[data-km-volgende]"); m, v = q.locator("#km-telefoon"), q.locator("#km-telefoon_vast")
    ok("vast nummer staat dicht", not v.is_visible() and m.evaluate("e=>e.required"))
    if D: q.locator(".km-bon-blad2").screenshot(path=D + "/tel-dicht.png")
    for typ, uit in (("06 12 34 56 78", "0612345678"), ("+31 6 12345678", "0612345678"), ("+31(0)612345678", "0612345678"), ("0031612345678", "0612345678"), ("31612345678", "0612345678"), ("+32 470 12 34 56", "0032470123456"), ("+32(0)470123456", "0032470123456")):
        m.fill(""); m.press_sequentially(typ); ok(f"typen: {typ}", m.input_value() == uit, m.input_value())
    m.fill("+31 (0)6 1234 5678"); ok("plakken of automatisch invullen", m.input_value() == "0612345678", m.input_value())
    m.evaluate("e=>e.setSelectionRange(4,4)"); q.keyboard.press("Backspace"); q.keyboard.type("9"); ok("midden in het nummer verbeteren kan", m.input_value() == "0619345678", m.input_value())
    q.fill("[name=naam]", "Tel Test"); q.fill("[name=email]", "tel@example.com"); q.fill("[name=adres]", "Teststraat 1"); q.fill("[name=postcode]", "4724 AA")
    m.fill(""); q.wait_for_timeout(3500); q.click("text=Werkbon versturen"); q.wait_for_load_state()
    ok("geen van beide: fout, en het vaste vak gaat open", "Vul je 06-nummer in. Heb je dat niet?" in T(q) and v.is_visible(), q.locator(".km-fout").all_inner_texts())
    v.press_sequentially("0165-12 34 56"); ok("vast nummer in vaste vorm, 06 niet meer verplicht", v.input_value() == "0165123456" and not m.evaluate("e=>e.required") and "mag leeg blijven" in q.inner_text("label[for=km-telefoon]") and not q.locator("#km-telefoon-fout").is_visible())
    if D: q.locator(".km-bon-blad2").screenshot(path=D + "/tel-open.png")
    q.click(".km-vast summary"); q.wait_for_timeout(200); ok("dichtklappen: leeg en 06 weer verplicht", v.input_value() == "" and m.evaluate("e=>e.required")); q.click(".km-vast summary"); q.wait_for_timeout(100); ok("openen zet de cursor klaar", v.evaluate("e=>e===document.activeElement"))
    v.fill("0165 123456"); ok("past op een telefoon", q.evaluate("document.documentElement.scrollWidth<=innerWidth")); q.wait_for_timeout(3500); q.click("text=Werkbon versturen"); q.wait_for_load_state()
    ok("werkbon met alleen een vast nummer", "Je werkbon is verstuurd" in T(q), q.locator(".km-fout").all_inner_texts()); q.goto(q.input_value("#km-link")); ok("klant ziet zijn nummer", "0165123456" in T(q))
    ok("zo bewaard", php("$r=$wpdb->get_row(\"SELECT telefoon,telefoon_vast FROM {$wpdb->prefix}klusmaat_aanvragen WHERE omschrijving LIKE 'TELTEST%' ORDER BY id DESC LIMIT 1\"); echo $r->telefoon.'|'.$r->telefoon_vast;") == "|0165123456")
    # Zonder script doet de server het
    z = b.new_context(java_script_enabled=False).new_page(); z.goto(B + "/werkbon/?klus=lekkage"); z.select_option("[name=plaats_id]", label="Wouw"); z.fill("[name=omschrijving]", "TELTEST zonder script lekt het ook"); z.fill("[name=naam]", "Tel Test"); z.fill("[name=email]", "tel@example.com"); z.fill("[name=telefoon]", "+31 6 12 34 56 78"); z.fill("[name=adres]", "Teststraat 1"); z.fill("[name=postcode]", "4724 AA")
    time.sleep(3.5); z.click("text=Werkbon versturen"); ok("zonder script: ook goed bewaard", "verstuurd" in T(z) and php("echo $wpdb->get_var(\"SELECT telefoon FROM {$wpdb->prefix}klusmaat_aanvragen WHERE omschrijving LIKE 'TELTEST zonder%' ORDER BY id DESC LIMIT 1\");") == "0612345678")
    # Klusser: alleen 06
    q.goto(B + "/klusser-worden/"); k = q.locator("#km-telefoon"); ok("klusser: geen vast nummer te kiezen", q.locator("#km-telefoon_vast").count() == 0 and "06-nummer" in T(q))
    mail = f"tel{int(time.time())}@example.com"; q.fill("[name=naam]", "Tel Klusser"); q.fill("[name=email]", mail); q.fill("[name=wachtwoord]", "een-lang-wachtwoord"); q.locator("[name='plaatsen[]']").first.check(); q.locator("[name='soorten[]']").first.check(); q.check("[name=akkoord]"); bedrijf_invullen(q)
    for fout in ("0165 123456", "+32 470 12 34 56", ""):
        k.fill(fout); q.wait_for_timeout(3500); q.fill("[name=wachtwoord]", "een-lang-wachtwoord"); q.click("button:text-is('Aanmelden')"); q.wait_for_load_state(); ok(f"klusser: '{fout}' geweigerd", "Vul je 06-nummer in" in T(q), T(q)[:400])
    k.fill("+31 6 87654321"); q.fill("[name=wachtwoord]", "een-lang-wachtwoord"); q.wait_for_timeout(3500); q.click("button:text-is('Aanmelden')"); q.wait_for_load_state()
    ok("klusser: 06 goed bewaard", php(f"echo get_user_meta(get_user_by('email','{mail}')->ID,'klusmaat_telefoon',true);") == "0687654321", T(q)[:400])
    a = login(b.new_context(), "beheer", "beheer"); a.goto(B + "/wp-admin/admin.php?page=klusmaat-klussers&klusser=" + php(f"echo get_user_by('email','{mail}')->ID;")); a.fill("#km-telefoon", "+31 6 11112222"); ok("beheer: zelfde vorm", a.input_value("#km-telefoon") == "0611112222")
    a.fill("#km-telefoon", "0165 123456"); a.click("button:text-is('Opslaan')"); a.wait_for_load_state(); ok("beheer: vast nummer geweigerd", "Vul een 06-nummer in" in T(a))
    ok("geen fouten in de browser", not js, js); b.close()
php(f"require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user(get_user_by('email','{mail}')->ID); $wpdb->query(\"DELETE FROM {{$wpdb->prefix}}klusmaat_aanvragen WHERE omschrijving LIKE 'TELTEST%'\");")
einde()
