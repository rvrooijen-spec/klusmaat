#!/usr/bin/env python3
"""Test uitgave 18: beveiliging van alle beheeracties, koppen, inlogrem, snelheid en het scherm Livegang.
Gebruik: python3 wordpress/tests/site/veilig.py <map van opzetten.sh> [adres] [map voor schermafdrukken]"""
import glob, os, re
from playwright.sync_api import sync_playwright
from _hulp import *
php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\");")
R = os.path.realpath(os.path.join(os.path.dirname(__file__), "../../plugins"))
acties = sorted(set(re.findall(r"admin_post_([a-z_]+)'", " ".join(open(f).read() for f in glob.glob(R + "/*/src/**/*.php", recursive=True)))) - {"klusmaat_updates_"})
acties += ["klusmaat_updates_" + a for a in ("nu", "auto")]

with sync_playwright() as p:
    b = p.chromium.launch(); print("Beheeracties"); u = klusser("veilig", "Vera Veilig"); v = lambda: php("$i=get_option('klusmaat_instellingen'); echo md5(serialize([$i, get_option('klusmaat_mail'), get_option('klusmaat_chat'), get_option('klusmaat_beoordelingen'), $wpdb->get_var('SELECT COUNT(*) FROM '.$wpdb->prefix.'klusmaat_logboek')]));"); voor = v()
    kl, ad, gast = login(b.new_context(), "veilig"), login(b.new_context(), "beheer", "beheer"), b.new_context().new_page()
    for a in acties:
        f = {"action": a, "user_id": str(u), "id": "1", "klus_id": "1", "wijziging": "blokkeren", "grond": "regels"}
        for wie, q in (("klusser", kl), ("gast", gast), ("beheerder zonder bewijs", ad)):
            r = q.request.post(B + "/wp-admin/admin-post.php", form=f, max_redirects=0)
            if wie == "gast": good = r.status in (200, 302, 400, 403) and "Opgeslagen" not in r.text()
            else: good = r.status in (400, 403) or (wie == "klusser" and r.status == 302 and "mijn-klussen" in r.headers.get("location", ""))
            good or ok(f"{a} als {wie}", False, f"{r.status} {r.headers.get('location')}")
    ok(f"{len(acties)} acties weigeren wie niet mag", True); ok("er is niets veranderd", v() == voor)
    print("Koppen en inloggen"); h = gast.request.get(B + "/").headers; ok("koppen op gewone pagina's", h.get("x-frame-options") == "SAMEORIGIN" and h.get("x-content-type-options") == "nosniff" and "strict-origin" in h.get("referrer-policy", ""), h)
    i, t = klus(); h = gast.request.get(f"{B}/mijn-klus/?k={t}").headers; ok("persoonlijke pagina: geen verwijzing, niet bewaren", h.get("referrer-policy") == "no-referrer" and "no-store" in h.get("cache-control", ""), h)
    ok("xmlrpc staat uit", "faultCode" in gast.request.post(B + "/xmlrpc.php", data="<methodCall><methodName>wp.getUsersBlogs</methodName><params></params></methodCall>").text()); ok("versie van WordPress niet zichtbaar", 'name="generator"' not in gast.request.get(B + "/").text())
    for n in range(21): r = gast.request.post(B + "/wp-login.php", form={"log": "beheer", "pwd": "fout%d" % n, "wp-submit": "x"})
    r = gast.request.post(B + "/wp-login.php", form={"log": "beheer", "pwd": "beheer", "wp-submit": "x"}, max_redirects=0); ok("na 20 fouten even klaar, ook met het goede wachtwoord", r.status == 200 and "Te veel pogingen" in r.text(), r.status); ok("wie al binnen is, merkt niets", ad.goto(B + "/wp-admin/admin.php?page=klusmaat").status == 200 and "Systeemcontrole" in ad.inner_text("body")); php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\");")
    print("Snelheid")
    for pad in ("/", "/werkbon/", "/schilder/roosendaal/", "/blog/"):
        c = b.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2); q = c.new_page(); q.goto(B + pad); q.wait_for_timeout(900)
        g = q.evaluate("(()=>{const l=[...performance.getEntriesByType('navigation'),...performance.getEntriesByType('resource')];return {n:l.length,b:l.reduce((s,x)=>s+x.encodedBodySize,0)}})()")
        m = q.evaluate("new Promise(r=>{let l=0,s=0;new PerformanceObserver(e=>e.getEntries().forEach(x=>l=x.startTime)).observe({type:'largest-contentful-paint',buffered:true});new PerformanceObserver(e=>e.getEntries().forEach(x=>{if(!x.hadRecentInput)s+=x.value})).observe({type:'layout-shift',buffered:true});setTimeout(()=>r([l,s]),300)})")
        ok(f"{pad}: {g['b'] // 1024} kB in {g['n']} verzoeken, verschuiving {m[1]:.3f}", g["b"] < 900 * 1024 and m[1] < 0.1, m); c.close()
    print("Livegang"); ad.goto(B + "/wp-admin/admin.php?page=klusmaat-livegang"); D and ad.screenshot(path=f"{D}/livegang.png", full_page=True); T = ad.inner_text(".wrap"); ok("ziet wat er mist", "Mist nog: Naam van je bedrijf" in T and "geen https" in T, T[:300])
    ad.check("[name='klaar[]'][value=jurist]"); ad.click(".wrap button:text-is('Opslaan')"); ad.wait_for_load_state(); ok("vinkje bewaard", ad.is_checked("[name='klaar[]'][value=jurist]")); php("delete_option('klusmaat_livegang');")
    b.close()
einde()
