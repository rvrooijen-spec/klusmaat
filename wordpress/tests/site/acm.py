#!/usr/bin/env python3
"""Test de regels van de ACM: voorwaarden, privacy, meldformulier, reden en bezwaar bij blokkeren, vaste beoordelingen.
Gebruik: python3 wordpress/tests/site/acm.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
from playwright.sync_api import sync_playwright
from _hulp import *

php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\"); $m=(array)get_option('klusmaat_mail',[]); $m['testmodus']=1; update_option('klusmaat_mail',$m); Klusmaat\\Core\\Wp\\Plugin::activeer(); delete_option('klusmaat_regels_teksten'); foreach(['voorwaarden','privacy'] as $k){wp_update_post(['ID'=>get_option('klusmaat_paginas')[$k],'post_content'=>'Deze pagina volgt voordat Klusmaat open gaat.']);} Klusmaat\\Regels\\Teksten::bijwerken();")
LOG = "$wpdb->prefix.'klusmaat_mail_log'"
def mail(t): return php(f"echo $wpdb->get_var($wpdb->prepare('SELECT bericht FROM '.{LOG}.' WHERE type=%s ORDER BY id DESC LIMIT 1','{t}'));")
def aantal(t): return int(php(f"echo (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.{LOG}.' WHERE type=%s','{t}'));") or 0)
def shot(q, n):
    if D: q.screenshot(path=f"{D}/{n}.png", full_page=True)


with sync_playwright() as p:
    b = p.chromium.launch(); q = b.new_context(viewport={"width": 390, "height": 844}).new_page()
    print("Teksten")
    for s in ("voorwaarden", "privacy"):
        q.goto(f"{B}/{s}/"); t = q.inner_text("main"); shot(q, s)
        ok(f"{s}: tekst staat er", len(t) > 3000 and "volgt voordat" not in t.split("Wie")[0]); ok(f"{s}: geen losse codes", "[klusmaat" not in t and "{" not in t); ok(f"{s}: eerlijk over ontbrekende gegevens", "voordat Klusmaat open gaat" in t)
        ok(f"{s}: links kloppen", all(q.request.get(a).status == 200 for a in q.eval_on_selector_all("main a[href*='localhost']", "e=>e.map(a=>a.href)")))
    ok("alle redenen staan in de voorwaarden", php("$t=do_shortcode(get_post(get_option('klusmaat_paginas')['voorwaarden'])->post_content); $n=0; foreach(Klusmaat\\Core\\Wp\\Besluit::GRONDEN as $g) $n+=str_contains($t,esc_html($g))?0:1; echo $n;") == "0")
    ok("eigen tekst van de beheerder blijft staan", php("$id=get_option('klusmaat_paginas')['privacy']; $oud=get_post($id)->post_content; wp_update_post(['ID'=>$id,'post_content'=>'Mijn eigen tekst']); $s=get_option('klusmaat_regels_teksten'); $s['versie']='0'; update_option('klusmaat_regels_teksten',$s); Klusmaat\\Regels\\Teksten::bijwerken(); echo get_post($id)->post_content; wp_update_post(['ID'=>$id,'post_content'=>wp_slash($oud)]);") == "Mijn eigen tekst")
    q.goto(B + "/werkbon/"); ok("werkbon verwijst naar privacy en voorwaarden", q.locator(".km-pagina a[href*='/privacy/']").count() == 1 and q.locator(".km-pagina a[href*='/voorwaarden/']").count() == 1)

    print("Melden")
    q.goto(B + "/"); ok("link in de voet", q.locator("footer a:has-text('Iets melden')").count() == 1)
    q.click("footer a:has-text('Iets melden')"); shot(q, "melden"); q.wait_for_timeout(3200); q.click("text=Melding versturen"); q.wait_for_load_state(); ok("leeg geweigerd", q.locator(".km-fout").count() == 3, q.locator(".km-fout").count())
    q.check("[name=soort][value=beoordeling]"); q.fill("#km-tekst", "Deze beoordeling gaat over iemand anders."); q.fill("#km-naam", "Mia Melder"); q.fill("#km-email", "mia@example.com"); q.check("[name=eerlijk]")
    q.wait_for_timeout(3200); q.click("text=Melding versturen"); q.wait_for_load_state(); ok("melding verstuurd", "Bedankt" in q.inner_text("h1"), q.inner_text(".km-pagina")[:200]); q.wait_for_timeout(500)
    ok("melder en beheer krijgen mail", "iemand anders" in mail("melder_ontvangen") and aantal("beheer_melding") > 0); ok("naam van de melder niet in de mail aan beheer", "Mia" not in mail("beheer_melding"))
    ca = b.new_context(); a = login(ca, "beheer", "beheer"); a.goto(B + "/wp-admin/admin.php?page=klusmaat-meldingen"); shot(a, "beheer-meldingen"); k = a.locator(".km-kaart", has_text="Mia Melder").first
    k.locator("select").select_option("weg"); k.locator("textarea").fill("Je hebt gelijk. De beoordeling telt niet meer mee."); k.locator("button").click(); a.wait_for_load_state(); a.wait_for_timeout(400)
    ok("besluit met uitleg gemaild", "Je hebt gelijk" in mail("melder_besluit") and "acm.nl" in mail("melder_besluit")); ok("niet nog eens te besluiten", a.locator(".km-kaart", has_text="Mia Melder").first.locator("form").count() == 0)
    ok("naam gaat na een jaar weg", php("$wpdb->query('UPDATE '.Klusmaat\\Regels\\Meldpunt::tabel().\" SET besloten_op='2020-01-01'\"); do_action('klusmaat_dagelijks'); echo $wpdb->get_var('SELECT COUNT(*) FROM '.Klusmaat\\Regels\\Meldpunt::tabel().\" WHERE email='mia@example.com'\");") == "0")

    print("Blokkeren met reden en bezwaar")
    u = klusser("acmtest", "Bas Bezwaar"); pr = q.goto(B + php(f"echo str_replace(home_url(),'',Klusmaat\\Profiel\\Gegevens::url({u}));")); ok("profiel heeft meldlink", q.locator("a:has-text('Meld het')").count() == 1, pr.status); profiel = q.url
    a.goto(f"{B}/wp-admin/admin.php?page=klusmaat-klussers"); a.locator("tr", has_text="Bas Bezwaar").locator("a:text-is('Blokkeren')").click(); a.wait_for_load_state(); kaart = a.locator("#besluit")
    r = a.request.post(f"{B}/wp-admin/admin-post.php", form={"action": "klusmaat_klusser_status", "_wpnonce": kaart.locator("[name=_wpnonce]").last.input_value(), "user_id": str(u), "wijziging": "blokkeren"}); ok("zonder reden kan niet", php(f"echo Klusmaat\\Core\\Wp\\Plugin::kern()->klussers->status({u});") == "goedgekeurd")
    kaart.locator("#km-grond").select_option("klachten"); kaart.locator("#km-uitleg").fill("Twee klanten wachtten voor niets."); kaart.locator("button:text-is('Blokkeren')").click(); a.wait_for_load_state(); a.wait_for_timeout(400); shot(a, "beheer-besluit")
    m = mail("klusser_geblokkeerd"); ok("mail met reden en uitweg", "klachten over je werk" in m and "wachtten voor niets" in m and "bezwaar" in m)
    ok("profiel van de site", q.goto(profiel).status == 404)
    ck = b.new_context(viewport={"width": 390, "height": 844}); d = login(ck, "acmtest"); d.goto(B + "/mijn-klussen/"); shot(d, "geblokkeerd"); ok("klusser ziet de reden", "wachtten voor niets" in d.inner_text(".km-pagina"))
    d.fill("#km-bezwaar textarea, textarea#km-bezwaar", "Ik was ziek en heb beide klanten afgebeld."); d.click("text=Bezwaar versturen"); d.wait_for_load_state(); ok("bezwaar verstuurd", "bezwaar is verstuurd" in d.inner_text(".km-pagina") and "afgebeld" in d.inner_text(".km-pagina")); ok("maar één keer", d.locator("button:has-text('Bezwaar versturen')").count() == 0); d.wait_for_timeout(400); ok("beheer krijgt mail", aantal("beheer_bezwaar") > 0)
    a.goto(f"{B}/wp-admin/admin.php?page=klusmaat-klussers&klusser={u}"); ok("beheer leest bezwaar", "afgebeld" in a.inner_text("#besluit")); a.fill("#km-antwoord", "De klanten zeggen dat er niet is gebeld."); a.click("text=Bezwaar afwijzen en antwoord sturen"); a.wait_for_load_state(); a.wait_for_timeout(400)
    d.goto(B + "/mijn-klussen/"); ok("antwoord bij de klusser", "niet is gebeld" in d.inner_text(".km-pagina") and "niet is gebeld" in mail("klusser_bezwaar"))
    a.goto(f"{B}/wp-admin/admin.php?page=klusmaat-klussers&klusser={u}"); a.click("#besluit button:text-is('Goedkeuren')"); a.wait_for_load_state(); ok("weer toegelaten, reden weg", php(f"echo Klusmaat\\Core\\Wp\\Plugin::kern()->klussers->status({u}).'|'.get_user_meta({u},'klusmaat_besluit',true);") == "goedgekeurd|")

    print("Beoordeling staat vast")
    i, t = klus(); php(f"$k=Klusmaat\\Core\\Wp\\Plugin::kern(); $k->oppakken->uitvoeren({i},{u}); $k->aanvragen->sluitenMetLink('{t}'); Klusmaat\\Beoordelingen\\Opslag::voegToe({i},{u},2,'Kwam te laat.');")
    a.goto(f"{B}/wp-admin/admin.php?page=klusmaat-beoordelingen&klusser={u}"); shot(a, "beheer-beoordelingen"); ok("cijfer en tekst niet te wijzigen", a.locator("tbody [name=cijfer], tbody textarea, tbody [name=verwijder]").count() == 0 and "Kwam te laat" in a.inner_text("tbody"))
    a.locator("tbody [name=status]").select_option("verborgen"); a.locator("tbody button").click(); a.wait_for_load_state(); g = f"echo json_encode(Klusmaat\\Beoordelingen\\Opslag::gemiddelde({u}));"
    ok("niet meetellen zonder reden kan niet", '"aantal":1' in php(g) and "Kies een reden" in a.inner_text(".wrap")); a.locator("tbody [name=status]").select_option("verborgen"); a.locator("tbody [name=reden]").select_option("verkeerd"); a.locator("tbody button").click(); a.wait_for_load_state(); ok("met reden wel", '"aantal":0' in php(g))
    b.close()
einde()
