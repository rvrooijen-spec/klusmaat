#!/usr/bin/env python3
"""Test uitgave 14: wachtwoord vergeten, geen plaats vooraf, postcode bij de plaats en klussen die verlopen.
Gebruik: python3 wordpress/tests/site/fouten.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
import re, time
from playwright.sync_api import sync_playwright
from _hulp import *

php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%' OR option_name LIKE '%km_ww_%'\"); $m=(array)get_option('klusmaat_mail',[]); $m['testmodus']=1; update_option('klusmaat_mail',$m); Klusmaat\\Core\\Wp\\Plugin::activeer();")
A = "Klusmaat\\Core\\Wp\\Plugin::kern()->aanvragen"
T = "$wpdb->prefix.'klusmaat_aanvragen'"


def mail(type_):
    """Inhoud van de laatste testmail van deze soort."""
    return php(f"echo $wpdb->get_var($wpdb->prepare('SELECT bericht FROM '.$wpdb->prefix.'klusmaat_mail_log WHERE type=%s ORDER BY id DESC LIMIT 1','{type_}'));")


def aantal(type_): return int(php(f"echo (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$wpdb->prefix.'klusmaat_mail_log WHERE type=%s','{type_}'));") or 0)
def shot(q, n):
    if D: q.screenshot(path=f"{D}/{n}.png", full_page=True)
def link(html, deel): return next((x.replace("&#038;", "&").replace("&amp;", "&") for x in re.findall(r'href="([^"]+)"', html) if deel in x), "")


with sync_playwright() as p:
    b = p.chromium.launch(); c = b.new_context(viewport={"width": 390, "height": 844}); q = c.new_page()
    q.on("console", lambda m: m.type == "error" and ok("geen fout in de browser", False, m.text))
    print("Plaats en postcode")
    q.goto(B + "/"); ok("geen plaats vooraf", q.input_value("[data-km-plaats]") == "" and "plaats=" not in q.get_attribute("a.km-rij", "href"))
    q.select_option("[data-km-plaats]", label="Wouw"); ok("gekozen plaats gaat mee", "plaats=" in q.get_attribute("a.km-rij", "href"))
    q.goto(B + "/werkbon/?klus=lekkage")

    def vul(plaats, pc):
        q.select_option("#km-plaats_id", label=plaats); q.fill("#km-omschrijving", "De kraan in de keuken lekt al een week")
        if q.locator("[data-km-volgende]:visible").count(): q.click("[data-km-volgende]")
        for k, v in dict(naam="Test Klant", email="klant14@example.com", telefoon="0612345678", adres="Dorp 1", postcode=pc).items(): q.fill("#km-" + k, v)
        q.wait_for_timeout(3200); q.click("text=Werkbon versturen"); q.wait_for_load_state()
    vul("Roosendaal", "4724 AA"); t = q.inner_text("#km-postcode-fout"); ok("postcode van een andere plaats", "hoort bij Wouw" in t, t); shot(q, "postcode")
    q.fill("#km-postcode", "1012 JS"); q.wait_for_timeout(3200); q.click("text=Werkbon versturen"); q.wait_for_load_state()
    ok("postcode buiten het gebied", "niet in jouw plaats" in q.inner_text("#km-postcode-fout"))
    q.fill("#km-postcode", "4701 AA"); q.wait_for_timeout(3200); q.click("text=Werkbon versturen"); q.wait_for_load_state()
    ok("goede postcode", "verstuurd" in q.inner_text("h1"), q.inner_text("h1"))

    print("Wachtwoord vergeten")
    uid = klusser("wwtest", "Wim Wachtwoord")
    q.goto(B + "/inloggen/"); q.click("text=Wachtwoord vergeten?"); shot(q, "vergeten")
    n = aantal("klusser_wachtwoord")
    q.fill("#km-email", "bestaatniet@example.com"); q.wait_for_timeout(1500); q.click("text=Stuur mij een mail"); q.wait_for_load_state(); onb = q.inner_text(".km-pagina").replace("bestaatniet", "X")
    ok("onbekend adres: geen mail", aantal("klusser_wachtwoord") == n)
    q.goto(B + "/inloggen/?wachtwoord=vergeten"); q.fill("#km-email", "wwtest@example.com"); q.wait_for_timeout(1500); q.click("text=Stuur mij een mail"); q.wait_for_load_state(); q.wait_for_timeout(800)
    ok("zelfde antwoord", q.inner_text(".km-pagina").replace("wwtest", "X") == onb)
    m = mail("klusser_wachtwoord"); u = link(m, "wachtwoord=nieuw"); ok("mail met link", u != "" and "Wim" in m, m[:300])
    q.goto(B + "/inloggen/?wachtwoord=vergeten"); q.fill("#km-email", "beheer@example.com"); q.wait_for_timeout(1500); n = aantal("klusser_wachtwoord"); q.click("text=Stuur mij een mail"); q.wait_for_load_state(); q.wait_for_timeout(500)
    ok("beheerder krijgt hier geen link", aantal("klusser_wachtwoord") == n)
    q.goto(u); shot(q, "kies"); q.fill("#km-wachtwoord", "kort"); q.click("text=Wachtwoord opslaan"); q.wait_for_load_state(); ok("te kort", q.locator("#km-wachtwoord-fout").count() == 1)
    q.fill("#km-wachtwoord", "nieuwwachtwoord14"); q.click("text=Wachtwoord opslaan"); q.wait_for_load_state()
    ok("meteen ingelogd", "mijn-klussen" in q.url and "opgeslagen" in q.inner_text(".km-pagina"), q.url)
    c2 = b.new_context(); r = c2.new_page(); r.goto(u); ok("link werkt één keer", "werkt niet meer" in r.inner_text("h1"))
    r.goto(B + "/inloggen/"); r.fill("#km-email", "wwtest@example.com"); r.fill("#km-wachtwoord", "nieuwwachtwoord14"); r.click(".km-pagina button:has-text('Inloggen')"); r.wait_for_load_state(); ok("inloggen met nieuw wachtwoord", "mijn-klussen" in r.url)
    ok("bevestiging per mail", aantal("klusser_wachtwoord_klaar") > 0)

    print("Verlopen")
    php(f"$wpdb->query('UPDATE '.{T}.\" SET status='gesloten', gesloten_op=UTC_TIMESTAMP() WHERE status='open'\");")
    i, t = klus(); D30 = "gmdate('Y-m-d H:i:s',time()-31*86400)"
    php("do_action('klusmaat_dagelijks');"); ok("nieuwe klus: niets", php(f"$k={A}->volledig({i}); echo $k['status'].'|'.$k['vraag_op'];") == "open|")
    php(f"$wpdb->update({T},['aangemaakt_op'=>{D30}],['id'=>{i}]);"); n = aantal("klant_nog_nodig")
    php("do_action('klusmaat_dagelijks');"); php("do_action('klusmaat_dagelijks');")
    ok("na 30 dagen één vraag", aantal("klant_nog_nodig") == n + 1); m = mail("klant_nog_nodig"); v = link(m, "v="); ok("link in de mail", v != "", m[:200])
    c3 = b.new_context(viewport={"width": 390, "height": 844}); k = c3.new_page(); k.goto(v); shot(k, "nog-nodig"); ok("eerst vragen", "Lekkage" in k.inner_text(".km-pagina") or "Loodgieter" in k.inner_text(".km-pagina"))
    ok("openen doet niets", php(f"echo {A}->volledig({i})['status'];") == "open")
    k2 = c3.new_page(); k2.goto(f"{B}/mijn-klus/?k={t}"); ok("ook op de klantpagina", "nog een klusser nodig" in k2.inner_text(".km-pagina")); shot(k2, "klantpagina")
    k.click("text=Ja, laat mijn klus open"); k.wait_for_load_state(); ok("verlengd", "blijft open" in k.inner_text(".km-pagina")); ok("teller opnieuw", php(f"$k={A}->volledig({i}); echo $k['status'].'|'.$k['vraag_op'].'|'.($k['verlengd_op']?'ja':'');") == "open||ja")
    php(f"$wpdb->update({T},['verlengd_op'=>{D30}],['id'=>{i}]);"); php("do_action('klusmaat_dagelijks');"); php(f"$wpdb->update({T},['vraag_op'=>gmdate('Y-m-d H:i:s',time()-15*86400)],['id'=>{i}]);")
    php("do_action('klusmaat_dagelijks');"); ok("zonder antwoord gesloten", php(f"echo {A}->volledig({i})['status'];") == "gesloten"); ok("klant krijgt bericht", aantal("klant_verlopen") > 0)
    k.goto(v); ok("oude link: al gesloten", "al gesloten" in k.inner_text("h1"))
    j, t2 = klus(); php(f"$wpdb->update({T},['aangemaakt_op'=>{D30}],['id'=>{j}]); do_action('klusmaat_dagelijks');"); k.goto(link(mail("klant_nog_nodig"), "v=")); k.click("text=Nee, sluit mijn klus"); k.wait_for_load_state()
    ok("klant sluit zelf", php(f"echo {A}->volledig({j})['status'];") == "gesloten")
    k.goto(v.replace(v[-6:], "aaaaaa")); ok("vervalste link", "werkt niet" in k.inner_text("h1"))
    k.goto(v.replace(f"v={i}-", f"v={j}-")); ok("link van een ander", "werkt niet" in k.inner_text("h1"))

    print("Beheer")
    a = login(b.new_context(), "beheer", "beheer"); a.goto(B + "/wp-admin/edit-tags.php?taxonomy=klusmaat_plaats&post_type=klusmaat_klus"); ok("postcodes in de lijst", "4724, 4702" in a.inner_text("#the-list"))
    a.goto(B + "/wp-admin/admin.php?page=klusmaat-instellingen"); ok("termijnen instelbaar", a.input_value("#verloop_dagen") == "30" and a.input_value("#verloop_wacht") == "14")
    b.close()
einde()
