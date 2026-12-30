#!/usr/bin/env python3
"""Test de hele keten: werkbon met foto's, oppakken, bedrijfsprofiel, projecten, beoordelen en de drempel.

Gebruik: python3 wordpress/tests/site/keten.py <site-url> <pad naar WordPress> [map voor schermafdrukken]
Verandert gegevens en maakt accounts aan: nooit op de echte site draaien. Verwacht beheer/beheer en mail in testmodus.
"""
import io, re, subprocess, sys, time
from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright

B, WP = sys.argv[1].rstrip("/"), sys.argv[2]
D = sys.argv[3] if len(sys.argv) > 3 else None
fout = 0
nr = str(int(time.time()))[-6:]  # kort: een lange reeks lijkt op een telefoonnummer en wordt geweigerd


def ok(naam, goed, extra=""):
    global fout
    print(("ok   " if goed else "FOUT ") + naam + ("" if goed else "  -> " + str(extra)[:500]))
    fout += not goed


def php(code):
    r = subprocess.run(["php", "-r", f'require "{WP}/wp-load.php"; global $wpdb; {code}'], capture_output=True, text=True)
    return r.stdout.strip()


def foto(kleur, draai=False):
    """JPEG met GPS in de EXIF. draai: de foto ligt op zijn kant, zoals een telefoon hem opslaat."""
    im = Image.new("RGB", (1200, 800), kleur); ImageDraw.Draw(im).rectangle((0, 0, 200, 799), fill="white")
    ex = Image.Exif(); ex[0x0112] = 6 if draai else 1; ex.get_ifd(0x8825)[1] = "N"; ex.get_ifd(0x8825)[2] = (51.0, 31.0, 0.0)
    b = io.BytesIO(); im.save(b, "JPEG", exif=ex, quality=90)
    return b.getvalue()


def bestand(n, data): return {"name": n, "mimeType": "image/jpeg", "buffer": data}


php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\"); update_option('klusmaat_beoordelingen', ['min_drempel'=>1,'schaal'=>'cijfer']); $m=(array)get_option('klusmaat_mail',[]); $m['testmodus']=1; update_option('klusmaat_mail',$m); $i=(array)get_option('klusmaat_instellingen',[]); $i['credits_aan']=0; $i['max_klussers']=3; $i['max_klussers_klant']=8; update_option('klusmaat_instellingen',$i);")
code = php("echo get_option('klusmaat_besloten_code');")
php("require_once ABSPATH.'wp-admin/includes/user.php'; foreach(get_users(['search'=>'*@example.com','search_columns'=>['user_email']]) as $u) if(in_array($u->display_name,['Anna Klus','Bram Klus'],true)) wp_delete_user($u->ID);")
klussers = {}
for n in ("Anna", "Bram"):
    klussers[n] = php(f"$s=get_term_by('name','Loodgieterswerk','klusmaat_klustype')->term_id; $p=get_term_by('name','Wouw','klusmaat_plaats')->term_id; $u=wp_insert_user(['user_login'=>'{n.lower()}{nr}','user_email'=>'{n.lower()}{nr}@example.com','user_pass'=>'keten','display_name'=>'{n} Klus','role'=>Klusmaat\\Core\\Wp\\Plugin::ROL_KLUSSER]); Klusmaat\\Core\\Wp\\Bedrijf::bewaar($u,['bedrijf'=>'{n} Loodgieters {nr}','kvk'=>'12345678','adres'=>'Klusstraat 1','postcode'=>'4701 AB','woonplaats'=>'Roosendaal']); Klusmaat\\Core\\Wp\\Bedrijf::bewaarAntwoorden($u,['sinds'=>'2015','verzekerd'=>'ja','co'=>'nee','voorrijkosten'=>'nee','offerte'=>'ja','tijden'=>['doordeweeks']]); update_user_meta($u,'klusmaat_plaatsen',[$p]); update_user_meta($u,'klusmaat_soorten',[$s]); $k=Klusmaat\\Core\\Wp\\Plugin::kern()->klussers; $k->aanmelden($u); $k->goedkeuren($u,1); echo $u;")

with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    js = []

    def scherm(login=None):
        c = b.new_context(viewport={"width": 390, "height": 844}); q = c.new_page()
        q.on("pageerror", lambda e: js.append(str(e)) if "ViewTransition" not in str(e) else None)
        q.goto(B + "/?toegang=" + code)
        if login:
            q.goto(B + "/wp-login.php"); q.wait_for_timeout(500); q.fill("#user_login", login[0]); q.fill("#user_pass", login[1]); q.click("#wp-submit"); q.wait_for_load_state()
        return q

    foto_af = lambda q, n: D and q.screenshot(path=f"{D}/{n}.png", full_page=True)
    klant, anna, bram, baas = scherm(), scherm((f"anna{nr}", "keten")), scherm((f"bram{nr}", "keten")), scherm(("beheer", "beheer"))
    T = lambda q: q.inner_text("body")

    # Werkbon met foto's
    klant.goto(B + "/werkbon/?klus=lekkage")
    klant.select_option("[name=plaats_id]", label="Wouw"); klant.fill("[name=omschrijving]", f"KETEN{nr} kraan in de keuken lekt")
    ok("klant kiest 3 tot 8 klussers", klant.eval_on_selector_all("[name=max_klussers] option", "e=>e.map(x=>x.value)") == [str(i) for i in range(3, 9)])
    klant.select_option("[name=max_klussers]", "5")
    klant.set_input_files("#km-fotos", [bestand("a.jpg", foto("red", True)), bestand("b.jpg", foto("green")), bestand("c.jpg", foto("blue"))]); klant.wait_for_selector(".km-fotorij img >> nth=2")
    foto_af(klant, "werkbon"); klant.click("[data-km-volgende]"); klant.get_by_label("Avond (17 tot 20 uur)").check()
    for l, v in (("Naam", "Karel Klant"), ("E-mailadres", f"karel{nr}@example.com"), ("06-nummer", "0600000000"), ("Straat en huisnummer", "Teststraat 1"), ("Postcode", "fout")): klant.get_by_label(l, exact=True).fill(v)
    klant.wait_for_timeout(3500); klant.click("text=Werkbon versturen"); klant.wait_for_load_state()
    ok("foutje elders: foto's blijven staan", klant.locator("[name='km_foto_klaar[]']").count() == 3 and "geldige postcode" in T(klant), T(klant)[:300])
    ok("en de andere keuzes ook", klant.input_value("[name=max_klussers]") == "5" and klant.get_by_label("Avond (17 tot 20 uur)").is_checked())
    klant.click("[data-km-terug]"); klant.locator("[name='km_foto_weg[]']").nth(2).check(); klant.click("[data-km-volgende]"); klant.get_by_label("Postcode", exact=True).fill("4724 AA"); klant.wait_for_timeout(3500); klant.click("text=Werkbon versturen"); klant.wait_for_load_state()
    ok("werkbon verstuurd", "Je werkbon is verstuurd" in T(klant), klant.locator(".km-fout").all_inner_texts()); link = klant.input_value("#km-link")
    kid = php(f"echo $wpdb->get_var(\"SELECT id FROM {{$wpdb->prefix}}klusmaat_aanvragen WHERE omschrijving LIKE 'KETEN{nr}%'\");")
    klant.goto(link); t = T(klant); ok("klant ziet beltijd, aantal en 2 foto's", "Avond (17 tot 20 uur)" in t and "0 van maximaal 5" in t and klant.locator(".km-bon .km-fotorij img").count() == 2, t[:600]); foto_af(klant, "mijn-klus")
    url = klant.get_attribute(".km-bon .km-fotorij a", "href"); r = klant.request.get(url); im = Image.open(io.BytesIO(r.body()))
    ok("foto staat rechtop en zonder locatie", im.size[1] > im.size[0] and len(im.getexif()) == 0, (im.size, dict(im.getexif())))
    zonder = re.sub(r"[&?]k=[^&]+", "", url)
    if "?" not in zonder: zonder = zonder.replace("&", "?", 1)
    ok("foto dicht zonder link", klant.request.get(zonder).status == 404)
    ok("foto dicht voor klusser die niet oppakte", anna.request.get(zonder).status == 404)
    naam = php(f"echo $wpdb->get_var(\"SELECT bestand FROM {{$wpdb->prefix}}klusmaat_fotos WHERE aanvraag_id={kid} LIMIT 1\");")
    ok("bestand niet rechtstreeks te openen", klant.request.get(f"{B}/wp-content/uploads/klusmaat-fotos/{naam}").status in (403, 404))

    # 66 MB is meer dan de testserver aanneemt (post_max_size 64M).
    r = klant.request.post(B + "/werkbon/", multipart={"km_actie": "werkbon_versturen", "km_fotos[]": bestand("groot.jpg", b"x" * (66 * 1024 * 1024))}, timeout=60000)
    ok("te grote upload: duidelijke uitleg", "samen te groot" in r.text(), r.status)

    # Profiel: vakwerk bepaalt de lijst
    anna.goto(B + "/mijn-klussen/"); t = T(anna); ok("klusser ziet klus met aantal foto's, zonder beltijd en gegevens", f"KETEN{nr}" in t and "2 foto" in t and "Teststraat" not in t and "Avond" not in t, t[:700])
    ok("dashboard wijst op het profiel", "Profiel invullen" in t)
    anna.goto(B + "/mijn-profiel/?deel=werk"); foto_af(anna, "profiel-werk"); lek = anna.get_by_label("Lekkage", exact=True); ok("vakwerk staat eerst aan", lek.is_checked())
    lek.uncheck(force=True); anna.click("button:text-is('Opslaan')"); anna.wait_for_load_state(); anna.goto(B + "/mijn-klussen/"); ok("vakwerk uit: klus verdwijnt", f"KETEN{nr}" not in T(anna))
    anna.goto(B + "/mijn-profiel/?deel=werk"); k = anna.locator("fieldset:has(legend:text-is('Loodgieterswerk')) [data-km-alles]"); k.click(); ok("knop alles aan werkt", anna.get_by_label("Lekkage", exact=True).is_checked() and k.inner_text() == "Alles uit")
    anna.click("button:text-is('Opslaan')"); anna.wait_for_load_state(); anna.goto(B + "/mijn-klussen/"); ok("vakwerk aan: klus terug", f"KETEN{nr}" in T(anna))
    anna.goto(B + "/mijn-profiel/"); anna.fill("[name=over]", "Ik los lekkages op in oude en nieuwe huizen. Bel me op 0612345678 voor een afspraak."); anna.click("button:text-is('Opslaan')"); anna.wait_for_load_state()
    ok("telefoonnummer in profiel geweigerd", "Zet hier geen telefoonnummer" in T(anna))
    anna.fill("[name=over]", "Ik los lekkages op in oude en nieuwe huizen. Ik werk alleen en maak af waar ik aan begin."); anna.set_input_files("#km-logo", bestand("l.jpg", foto("orange"))); anna.wait_for_selector(".km-fotorij img"); anna.click("button:text-is('Opslaan')"); anna.wait_for_load_state()
    ok("profiel opgeslagen", "opgeslagen" in T(anna), T(anna)[:300]); pad = f"{B}/bedrijf/anna-loodgieters-{nr}/"
    ok("profiel nog dicht voor anderen", klant.goto(pad).status == 404); ok("eigenaar ziet voorbeeld", anna.goto(pad).status == 200 and "staat niet op de site" in T(anna))
    anna.goto(B + "/mijn-profiel/"); anna.get_by_label("Zet mijn profiel op de site").check(); anna.click("button:text-is('Opslaan')"); anna.wait_for_load_state()

    # Projecten
    anna.goto(B + "/mijn-profiel/?deel=projecten"); anna.click("text=Voeg project toe"); anna.wait_for_load_state(); anna.fill("[name=titel]", "Badkamer lekvrij"); anna.fill("[name=info]", "Oude leiding vervangen en de muur weer dicht gemaakt."); anna.click("button:text-is('Toevoegen')"); anna.wait_for_load_state()
    ok("project zonder foto: nette fout, tekst blijft", "minstens één foto" in T(anna) and anna.input_value("[name=titel]") == "Badkamer lekvrij")
    anna.set_input_files("#km-fotos", [bestand("p.jpg", foto("purple")), bestand("q.jpg", foto("teal"))]); anna.wait_for_selector(".km-fotorij img >> nth=1"); anna.click("button:text-is('Toevoegen')"); anna.wait_for_load_state(); ok("project toegevoegd", "staat op je profiel" in T(anna), T(anna)[:300])
    anna.click("text=Voeg project toe"); anna.wait_for_load_state(); anna.fill("[name=titel]", "Geheim concept"); anna.click("text=Bewaar als concept"); anna.wait_for_load_state(); ok("concept bewaard", "bewaard als concept" in T(anna)); foto_af(anna, "projecten")
    r = klant.goto(pad); t = T(klant); ok("openbaar profiel met project, zonder concept en zonder gegevens", r.status == 200 and "Badkamer lekvrij" in t and "Geheim" not in t and "Wouw" in t and f"anna{nr}@" not in t and "Cijfer" not in t, t[:600]); foto_af(klant, "bedrijf")
    ok("profiel niet in Google zolang dat uit staat", "noindex" in (klant.get_attribute("meta[name=robots]", "content") or "")); ok("canonical klopt", klant.get_attribute("link[rel=canonical]", "href") == pad if klant.locator("link[rel=canonical]").count() else True)
    klant.goto(B + "/loodgieter/wouw/"); ok("klusser staat op de plaatspagina", klant.locator(f"a[href='{pad}']").count() == 1); klant.goto(B + "/schilder/wouw/"); ok("maar niet bij een ander vak", klant.locator(f"a[href='{pad}']").count() == 0)
    ok("andermans project niet te openen", "Badkamer lekvrij" not in (bram.goto(B + "/mijn-profiel/?deel=projecten&project=" + php("echo get_posts(['post_type'=>'klusmaat_project','title'=>'Badkamer lekvrij','fields'=>'ids'])[0];")), T(bram))[1])

    # Oppakken en beoordelen
    for q in (anna, bram):
        q.goto(B + "/mijn-klussen/"); q.locator(f"li.km-klus:has-text('KETEN{nr}') button").click(); q.wait_for_load_state(); q.click("text=Ja, ik pak hem op"); q.wait_for_load_state()
    t = T(anna); ok("na oppakken: beltijd, adres en foto's", "Avond (17 tot 20 uur)" in t and "Teststraat 1" in t and anna.locator(".km-klus .km-fotorij img").count() == 2, t[:700]); foto_af(anna, "dashboard")
    ok("foto open voor klusser die oppakte", anna.request.get(zonder).status == 200)
    klant.goto(link); t = T(klant); ok("klant ziet profiel en cijferregel", "Bekijk Anna Loodgieters" in t and "Nog geen beoordelingen" in t, t[:800]); ok("beoordelen kan nog niet", "Hoe ging het" not in t)
    klant.click("button:text-is('Klus sluiten')"); klant.wait_for_load_state(); klant.click("text=Ja, sluit mijn klus"); klant.wait_for_load_state(); ok("na sluiten: formulier", "Hoe ging het" in T(klant)); foto_af(klant, "beoordelen")
    klant.click("text=Beoordeling versturen"); klant.wait_for_load_state(); ok("leeg versturen geeft fouten", "Kies de klusser" in T(klant) and "Kies een cijfer" in T(klant))
    klant.get_by_label("Anna Klus").check(); klant.locator("[name=cijfer][value='9']").check(force=True); klant.fill("[name=tekst]", "Kwam op tijd en werkte netjes."); klant.click("text=Beoordeling versturen"); klant.wait_for_load_state(); ok("beoordeling opgeslagen", "Bedankt" in T(klant), T(klant)[:300]); foto_af(klant, "bedankt")
    ok("cijfer telt mee bij de klant", "Cijfer: 9,0 (1 beoordeling)" in T(klant), T(klant)[-900:])
    anna.goto(B + "/mijn-klussen/"); ok("klusser ziet eigen beoordeling zonder klantnaam", "Kwam op tijd" in T(anna) and "9,0" in T(anna) and "Karel" not in anna.inner_text("li.km-klus:has-text('Kwam op tijd')"))
    klant.goto(pad); ok("niet openbaar zolang dat uit staat", "Kwam op tijd" not in T(klant) and "9,0" not in T(klant))

    # Tweede klus: link per mail, drempel
    tok = php(f"$t=Klusmaat\\Beoordelingen\\Opslag::maakLink({kid}); echo $t;")
    klant.goto(B + "/beoordelen/?b=onzin"); ok("onbekende maillink geweigerd", "klopt niet" in T(klant))
    klant.goto(B + "/beoordelen/?b=" + tok); s = klant.locator("summary:has-text('Nog een klusser')"); s.click() if s.count() else None
    klant.locator("[name=cijfer][value='3']").check(force=True); klant.click("text=Beoordeling versturen"); klant.wait_for_load_state(); ok("beoordelen via maillink", "Bedankt" in T(klant), T(klant)[:300])
    baas.goto(B + "/wp-admin/admin.php?page=klusmaat-klussers"); t = T(baas); ok("beheer ziet drempelwaarschuwing", "Onder je drempel" in t and "Bram Klus" in t, t[:500])
    bram.goto(B + "/mijn-klussen/"); ok("klusser in beoordeling ziet dat en houdt zijn klus", "in beoordeling" in T(bram) and f"KETEN{nr}" in T(bram), T(bram)[:400])
    baas.goto(B + f"/wp-admin/admin.php?page=klusmaat-klussers&klusser={klussers['Bram']}"); foto_af(baas, "beheer-klusser"); baas.click("text=Weer toelaten"); baas.wait_for_load_state(); bram.goto(B + "/mijn-klussen/"); ok("weer toegelaten", "in beoordeling" not in T(bram) and "Weer toelaten" not in T(baas))
    mails = php("echo implode('|',$wpdb->get_col(\"SELECT type FROM {$wpdb->prefix}klusmaat_mail_log ORDER BY id DESC LIMIT 12\"));")
    ok("mails over de drempel", "klusser_drempel" in mails and "beheer_drempel" in mails, mails)
    baas.goto(B + "/wp-admin/admin.php?page=klusmaat-beoordelingen"); foto_af(baas, "beheer-beoordelingen"); rij = baas.locator("tr:has-text('Bram Klus')").first; rij.locator("[name=status]").select_option("verborgen"); rij.locator("[name=reden]").select_option("nep"); rij.locator("button.button").click(); baas.wait_for_load_state()
    ok("telt niet mee: waarschuwing weg", "Bram Klus" not in (baas.inner_text(".notice-warning:has-text('drempel')") if baas.locator(".notice-warning:has-text('drempel')").count() else ""))
    rij = baas.locator("tr:has-text('Anna Klus')").first; rij.locator("[name=status]").select_option("zichtbaar"); rij.locator("button.button").click(); baas.wait_for_load_state()
    baas.get_by_label("Iedereen, op het bedrijfsprofiel").check(); baas.get_by_label("1 tot 5 sterren").check(); baas.locator("form:has([name=schaal]) button").click(); baas.wait_for_load_state()
    klant.goto(pad); ok("openbaar aan en sterren: op het profiel", "Kwam op tijd" in T(klant) and "4,5 van 5 sterren" in T(klant), T(klant)[:500])
    w = baas.evaluate("document.documentElement.scrollWidth"); ok("beheer past op een telefoon", w <= 392, w)
    baas.goto(B + "/wp-admin/admin.php?page=klusmaat-klussen"); ok("beheer ziet foto's en beltijd", baas.locator(f"tr:has-text('KETEN{nr}') img").count() == 2 and "avond" in T(baas))
    baas.goto(B + "/wp-admin/edit.php?post_type=klusmaat_project"); ok("projecten in het beheer", "Badkamer lekvrij" in T(baas))
    baas.goto(B + f"/wp-admin/admin.php?page=klusmaat-klussers&klusser={klussers['Anna']}"); baas.click("text=Van de site halen"); baas.wait_for_load_state(); ok("beheer haalt profiel weg", klant.goto(pad).status == 404)

    # Vraag per mail, verwijderverzoek
    php(f"$wpdb->query('DELETE FROM '.$wpdb->prefix.'klusmaat_beoordelingen WHERE aanvraag_id={kid}'); do_action('klusmaat_beoordeling_vraag',{kid}); do_action('shutdown');")
    ok("klant krijgt vraag om beoordeling", "klant_beoordeling" in php("echo implode('|',$wpdb->get_col(\"SELECT type FROM {$wpdb->prefix}klusmaat_mail_log ORDER BY id DESC LIMIT 3\"));"))
    ok("één herinnering gepland, daarna niets", php(f"echo wp_next_scheduled('klusmaat_beoordeling_vraag',[{kid},1])?1:0; do_action('klusmaat_beoordeling_vraag',{kid},1); echo wp_next_scheduled('klusmaat_beoordeling_vraag',[{kid},2])?1:0;") == "10")
    php(f"Klusmaat\\Core\\Wp\\Privacy::wis('karel{nr}@example.com');")
    ok("verwijderverzoek wist foto's", php(f"echo $wpdb->get_var('SELECT COUNT(*) FROM '.$wpdb->prefix.'klusmaat_fotos WHERE aanvraag_id={kid}');") == "0" and subprocess.run(["test", "-e", f"{WP}/wp-content/uploads/klusmaat-fotos/{naam}"]).returncode == 1)
    ok("logboek klopt", php("echo count(Klusmaat\\Core\\Wp\\Plugin::kern()->logboek->verifieer());") == "0")
    ok("geen scriptfouten", not js, js)
print(f"\n{fout} fout(en)"); sys.exit(1 if fout else 0)
