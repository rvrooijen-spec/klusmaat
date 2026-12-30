#!/usr/bin/env python3
"""Test uitgave 22: proefklusser, bevestigen, teruggeven, heropenen, aanmelden in stappen en geen dubbele klussen.
Gebruik: python3 wordpress/tests/site/proef.py <map van opzetten.sh> [adres]"""
from playwright.sync_api import sync_playwright
from _hulp import *
php("$wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%km_rl_%'\");")
T=lambda q:q.inner_text("body")
with sync_playwright() as p:
  b=p.chromium.launch(); c=b.new_context(viewport={"width":390,"height":844}); q=c.new_page(); js=[]; q.on("pageerror",lambda e:js.append(str(e)))
  q.goto(B+"/wp-login.php"); q.wait_for_timeout(500); q.fill("#user_login","beheer"); q.fill("#user_pass","beheer"); q.click("#wp-submit"); q.wait_for_load_state()
  q.goto(B+"/wp-admin/admin.php?page=klusmaat-proef"); q.click("text=Start met nieuwe klussen"); q.wait_for_load_state()
  ok("op dashboard als proefklusser","Je kijkt als proefklusser" in T(q) and "/mijn-klussen" in q.url,q.url)
  ok("precies 3 proefklussen",q.locator("button:text-is('Oppakken')").count()==3,q.locator("button:text-is('Oppakken')").count())
  q.locator("button:text-is('Oppakken')").nth(2).click(); q.locator("text=Klus oppakken?").wait_for(); ok("eerst bevestigen","Klus oppakken?" in T(q) and "Proefklant" not in q.inner_text("main")); 
  q.click("text=Ja, ik pak hem op"); q.wait_for_load_state(); ok("opgepakt, gegevens zichtbaar","Proefklant" in q.inner_text("main"))
  k=c.new_page(); k.goto(q.locator(".km-proefbalk a:has-text('Klant 1')").get_attribute("href")); ok("klant ziet klusser","Proefbedrijf" in T(k),T(k)[:600])
  k.click("button:text-is('Klus sluiten')"); k.wait_for_load_state(); ok("sluiten vraagt eerst","Klus sluiten?" in T(k) and "Gesloten" not in T(k)); k.click("text=Ja, sluit mijn klus"); k.wait_for_load_state(); ok("gesloten","Je klus is gesloten" in T(k))
  k.click("text=Toch nog een klusser nodig?"); k.click("text=Zet mijn klus weer open"); k.wait_for_load_state(); ok("weer open","staat weer open" in T(k),T(k)[:300])
  q.goto(B+"/mijn-klussen/"); q.click("text=Doe je deze klus toch niet?"); q.click("text=Geef de klus terug"); q.wait_for_load_state(); ok("teruggegeven","teruggegeven" in T(q) and "Proefklant" not in q.inner_text("main"),q.inner_text("main")[:300]); ok("niet nog eens aangeboden",q.locator("button:text-is('Oppakken')").count()==2)
  k.reload(); k.goto(k.url); ok("klant ziet dat","doet je klus toch niet" in T(k) and "0 van maximaal" in T(k))
  q.goto(B+"/bedrijf-bewerken/"); 
  q.goto(B+"/wp-admin/admin.php?page=klusmaat-klussen"); ok("beheer blijft beheer, proef niet in lijst","Proefklant" not in T(q) and q.locator("#adminmenu").count()==1); q.goto(B+"/wp-admin/admin.php?page=klusmaat-klussers"); ok("niet bij klussers","Proefklusser" not in q.inner_text("#wpbody"))
  klusser("reva","Janssen Loodgieters"); klus(); l=login(b.new_context(),"reva"); l.goto(B+"/mijn-klussen/"); ok("echte klusser ziet geen proefklus","hoofdkraan is dicht" not in T(l)); ok("menu zonder Klusser worden","Klusser worden" not in l.inner_text("header"))
  z=b.new_context(); y=z.new_page(); z.add_cookies([{"name":"klusmaat_proef","value":"1","url":B}]); y.goto(B+"/mijn-klussen/"); ok("koekje alleen is niets waard","/inloggen" in y.url,y.url)
  z2=l.context; z2.add_cookies([{"name":"klusmaat_proef","value":"1","url":B}]); l.goto(B+"/mijn-klussen/"); ok("klusser met koekje blijft zichzelf","proefklusser" not in T(l))
  ok("proefklusser kan geen echte klus oppakken",php("try{Klusmaat\\Core\\Wp\\Plugin::kern()->oppakken->uitvoeren((int)$wpdb->get_var(\"SELECT id FROM {$wpdb->prefix}klusmaat_aanvragen WHERE status='open' AND proef=0 LIMIT 1\"), Klusmaat\\Core\\Wp\\Proef::uid());echo 'FOUT';}catch(Throwable $e){echo $e->getMessage();}")=="Deze klus is niet gevonden.")
  q.goto(B+"/mijn-klussen/"); q.click("text=Stop de proef"); q.wait_for_load_state(); ok("stop","klusmaat-proef" in q.url,q.url); q.goto(B+"/"); ok("balk weg, nog ingelogd","Je kijkt als" not in T(q) and "Uitloggen" in T(q))
  ok("geen scriptfouten",[x for x in js if "ViewTransition" not in x]==[],js)
  a=b.new_context(viewport={"width":390,"height":844}).new_page(); a.on("pageerror",lambda e:js.append(str(e)))
  a.goto(B+"/klusser-worden/"); a.click("button:visible:text-is('Volgende')"); ok("stap 1 leeg: fouten",a.locator(".km-fout:visible").count()==9,a.locator(".km-fout:visible").all_inner_texts()); 
  for n,v in dict(naam="Piet Proef",bedrijf="Piet Klus",kvk="12345678",adres="Straat 1",postcode="4701ab",woonplaats="Roosendaal",email="pietstap@gmial.com",telefoon="0612345678",wachtwoord="een-lang-wachtwoord").items(): a.fill(f"[name={n}]",v)
  a.click("button:visible:text-is('Volgende')"); ok("stap 2",a.locator("text=Stap 2 van 3").is_visible()); a.click("text=Alles aan"); a.click("button:visible:text-is('Volgende')"); ok("soorten verplicht",a.locator(".km-fout:visible").count()==1); a.locator("[name='soorten[]']").first.check(); a.click("button:visible:text-is('Volgende')"); ok("stap 3",a.locator("text=Stap 3 van 3").is_visible())
  a.go_back(); ok("terugknop: stap 2",a.locator("text=Stap 2 van 3").is_visible()); a.click("button:visible:text-is('Volgende')"); a.fill("[name=sinds]","2015")
  for n,v in {"verzekerd":"ja","co":"nee","voorrijkosten":"nee","offerte":"ja"}.items(): a.check(f"[name={n}][value={v}]")
  a.check("[name='tijden[]'][value=avond]"); a.check("[name=akkoord]"); a.wait_for_timeout(3300); a.click("button:text-is('Aanmelden')"); a.wait_for_load_state(); ok("typfout in mail: terug bij stap 1 met voorstel","Bedoel je pietstap@gmail.com?" in T(a) and a.locator("text=Stap 1 van 3").is_visible(),T(a)[:500])
  ok("geen scriptfouten 2",[x for x in js if "ViewTransition" not in x]==[],js)
  N=lambda:php("echo $wpdb->get_var(\"SELECT COUNT(*) FROM {$wpdb->prefix}klusmaat_aanvragen WHERE omschrijving LIKE 'DUBBELTEST%'\");")
  d=b.new_context(viewport={"width":390,"height":844}).new_page(); d.goto(B+"/werkbon/"); d.select_option("#km-klustype_id",label="Lekkage"); d.select_option("#km-plaats_id",label="Roosendaal"); d.fill("#km-omschrijving","DUBBELTEST lekkage gootsteen"); d.click("[data-km-volgende]"); d.wait_for_timeout(3300)
  for n,v in dict(naam="Dub Bel",email="dub@example.com",telefoon="0612345678",adres="Teststraat",postcode="4701AA").items(): d.fill("#km-"+n,v)
  d.click("text=Werkbon versturen"); d.wait_for_load_state(); ok("huisnummer verplicht","Vul je straat en huisnummer in" in T(d) and N()=="0"); d.fill("#km-adres","Teststraat 1"); d.wait_for_timeout(3300); d.click("text=Werkbon versturen"); d.wait_for_load_state(); ok("geplaatst",N()=="1"); link=d.input_value("#km-link")
  d.reload(); d.wait_for_load_state(); ok("vernieuwen: nog steeds een klus, zelfde link",N()=="1" and d.input_value("#km-link")==link and "had je al verstuurd" in T(d),N())
  d.go_back(); d.wait_for_timeout(3300)
  if d.locator("[data-km-volgende]").is_visible(): d.click("[data-km-volgende]")
  if d.locator("text=Werkbon versturen").is_visible(): d.click("text=Werkbon versturen"); d.wait_for_load_state()
  ok("terug en opnieuw versturen: nog steeds een klus",N()=="1",N())
  php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}klusmaat_aanvragen WHERE omschrijving LIKE 'DUBBELTEST%'\");"); b.close()
einde()
