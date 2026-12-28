#!/usr/bin/env python3
"""Test de betaalde plek. Gebruik: python3 wordpress/tests/site/spotlight.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
from playwright.sync_api import sync_playwright
from _hulp import *

php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}klusmaat_spotlight\"); delete_option('klusmaat_spotlight'); $wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_spot%'\"); foreach(get_users(['role'=>Klusmaat\\Core\\Wp\\Plugin::ROL_KLUSSER]) as $u){ delete_user_meta($u->ID, Klusmaat\\Profiel\\Gegevens::SLUG); }")
N = ["Aad Alfa", "Bea Beta", "Cor Gamma"]; ids = [klusser(f"sp{i}", n) for i, n in enumerate(N)]
DASH = php("echo Klusmaat\\Core\\Wp\\Plugin::url('dashboard');"); LOK = B + "/loodgieter/wouw/"
rij = lambda: php("$r=$wpdb->get_row(\"SELECT * FROM {$wpdb->prefix}klusmaat_spotlight ORDER BY id DESC LIMIT 1\"); echo $r?\"$r->status $r->prijs $r->klikken\":'';")
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"]); tel = {"viewport": {"width": 390, "height": 844}}
    T = lambda q: q.inner_text("body"); namen = lambda q: q.locator(".km-klusrijen .km-rij-naam").all_inner_texts()
    kl = login(b.new_context(**tel), "sp2"); ba = login(b.new_context(viewport={"width": 1200, "height": 900}), "beheer", "beheer"); gast = b.new_context(**tel).new_page()
    r = gast.goto(LOK); ok("gewone lijst met drie klussers", r.status == 200 and sorted(namen(gast)) == N, namen(gast)); ok("zonder label", "Betaalde positie" not in T(gast))
    kl.goto(DASH); ok("standaard uit: klusser ziet niets", "Bovenaan staan" not in T(kl))
    ba.goto(B + "/wp-admin/admin.php?page=klusmaat-spotlight"); f = ba.locator("form", has=ba.locator("input[value=km_spotlight_instellen]")); f.locator("[name=aan]").check(); f.locator("button").click(); ba.wait_for_load_state()
    ok("zonder prijs kan hij niet aan", "Vul eerst een prijs in" in T(ba) and "staat uit" in T(ba))
    f.locator("[name=aan]").check(); f.locator("[name=prijs]").fill("12,50"); f.locator("button").click(); ba.wait_for_load_state(); ok("met prijs gaat hij aan", "De spotlight staat aan" in T(ba))
    kl.goto(DASH); ok("te weinig klussers: niets te huur, met uitleg", "nog te weinig klussers" in T(kl) and kl.locator("#km-plek").count() == 0, T(kl)[-700:])
    ids.append(klusser("sp3", "Dirk Delta")); kl.goto(DASH); ok("vier klussers: te huur, prijs vooraf", kl.locator("#km-plek option").all_inner_texts() == ["Loodgieterswerk in Wouw"] and "€ 12,50 voor 30 dagen" in T(kl), T(kl)[-700:])
    if D: kl.screenshot(path=D + "/spotlight-klusser.png", full_page=True)
    kl.click("text=Vraag deze plek aan"); kl.wait_for_load_state(); ok("aangevraagd, nog niets betaald", rij() == "aangevraagd 1250 0" and "Je betaalt nog niets" in T(kl), rij()); gast.goto(LOK); ok("nog niet zichtbaar", "Betaalde positie" not in T(gast))
    ok("twee keer aanvragen kan niet", php(f"echo Klusmaat\\Spotlight\\Plekken::vraagAan({ids[2]}, get_term_by('name','Loodgieterswerk','klusmaat_klustype')->term_id.'-'.get_term_by('name','Wouw','klusmaat_plaats')->term_id);") != "")
    ok("andermans vak of plaats aanvragen kan niet", php(f"echo Klusmaat\\Spotlight\\Plekken::vraagAan({ids[0]}, get_term_by('name','Loodgieterswerk','klusmaat_klustype')->term_id.'-'.get_term_by('name','Nispen','klusmaat_plaats')->term_id);") != "")
    sid = php("echo $wpdb->get_var(\"SELECT MAX(id) FROM {$wpdb->prefix}klusmaat_spotlight\");"); tg = lambda a: php(f"echo wp_json_encode(apply_filters('klusmaat_telegram_actie', null, '{a}', '{sid}'), JSON_UNESCAPED_UNICODE);")
    ok("Telegram vraagt eerst om een ja", "Ja, zet aan" in tg("spot_aanvraag") and rij().startswith("aangevraagd")); x = tg("spot_aan"); ok("en zet hem dan aan", rij().startswith("actief") and "De plek staat aan" in x, x); ok("nog een keer drukken doet niets", "al besloten" in tg("spot_aan"))
    gast.goto(LOK); ok("bovenaan, één keer, met label en uitleg", namen(gast)[0] == "Cor Gamma" and sorted(namen(gast)) == N + ["Dirk Delta"] and gast.locator(".km-klusrijen li").first.inner_text().startswith("Betaalde positie") and "De bovenste plek is betaald" in T(gast), T(gast)[:900])
    a = gast.locator(".km-klusrijen a").first; ok("zoekmachines zien dat het betaald is", a.get_attribute("rel") == "sponsored nofollow")
    if D: gast.locator(".km-klusrijen").scroll_into_view_if_needed(); gast.screenshot(path=D + "/spotlight-lijst.png")
    ok("elders niet bovenaan", "Betaalde positie" not in gast.request.get(B + "/klusser/wouw/").text())
    a.click(); gast.wait_for_load_state(); ok("klik gaat naar het profiel en telt", "/bedrijf/cor-gamma/" in gast.url and rij().endswith(" 1"), (gast.url, rij())); gast.goto(f"{B}/?km_spot={sid}"); kl.goto(f"{B}/?km_spot={sid}"); ok("tweede klik en eigen klik tellen niet", rij().endswith(" 1"), rij())
    kl.goto(DASH); ok("klusser ziet zijn cijfers", "Loopt tot en met" in T(kl) and "1 bezoeker opende je profiel" in T(kl)); k0 = login(b.new_context(**tel), "sp0"); k0.goto(DASH); ok("bezette plek is niet te huur", k0.locator("#km-plek").count() == 0)
    php(f"$p=Klusmaat\\Profiel\\Gegevens::van({ids[2]}); $p['zichtbaar']=0; Klusmaat\\Profiel\\Gegevens::bewaar({ids[2]},$p);"); gast.goto(LOK); ok("profiel uit: plek weg", "Betaalde positie" not in T(gast)); ba.goto(B + "/wp-admin/admin.php?page=klusmaat-spotlight"); ok("beheer ziet waarom", "niet zichtbaar" in T(ba))
    php(f"$p=Klusmaat\\Profiel\\Gegevens::van({ids[2]}); $p['zichtbaar']=1; Klusmaat\\Profiel\\Gegevens::bewaar({ids[2]},$p);")
    if D: ba.screenshot(path=D + "/spotlight-beheer.png", full_page=True)
    php(f"$i=get_option('klusmaat_spotlight'); $i['min_cijfer']=9.5; update_option('klusmaat_spotlight',$i); $wpdb->insert($wpdb->prefix.'klusmaat_beoordelingen',['aanvraag_id'=>999001,'user_id'=>{ids[2]},'cijfer'=>8,'status'=>'nieuw','aangemaakt_op'=>gmdate('Y-m-d H:i:s')]);"); gast.goto(LOK); ok("te lage beoordeling: plek weg", php(f"echo Klusmaat\\Beoordelingen\\Opslag::gemiddelde({ids[2]})['aantal'];") == "1" and "Betaalde positie" not in T(gast)); php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}klusmaat_beoordelingen WHERE aanvraag_id=999001\");")
    php("$wpdb->query(\"UPDATE {$wpdb->prefix}klusmaat_spotlight SET tot=DATE_ADD(CURDATE(), INTERVAL 2 DAY)\"); $m=(array)get_option('klusmaat_mail',[]); $m['testmodus']=1; update_option('klusmaat_mail',$m); Klusmaat\\Spotlight\\Plekken::dagelijks(); Klusmaat\\Spotlight\\Plekken::dagelijks();"); ok("één keer bericht voor het einde", php("echo $wpdb->get_var(\"SELECT SUM(herinnerd) FROM {$wpdb->prefix}klusmaat_spotlight\");") == "1")
    php("$wpdb->query(\"UPDATE {$wpdb->prefix}klusmaat_spotlight SET van='2026-01-01', tot='2026-01-30'\");"); gast.goto(LOK); ok("stopt vanzelf", "Betaalde positie" not in T(gast)); kl.goto(DASH); ok("en is daarna weer te huur", "Afgelopen op 30 januari 2026" in T(kl) and kl.locator("#km-plek").count() == 1, T(kl)[-700:])
    ok("past op een telefoon", kl.evaluate("document.documentElement.scrollWidth<=innerWidth")); b.close()
php("delete_option('klusmaat_spotlight'); $wpdb->query(\"DELETE FROM {$wpdb->prefix}klusmaat_spotlight\");")
einde()
