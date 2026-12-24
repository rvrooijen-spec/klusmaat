# Klusmaat installeren op cPanel (besloten testsite)

Voor een tijdelijk domein in de testfase. De site blijft dicht voor bezoekers en Google tot je de plugin Klusmaat Besloten uitzet.

De testsite staat in de submap `klus`: het adres is `https://jouwdomein.nl/klus/` en de map is `public_html/klus/`. De hoofdmap blijft zoals hij is.

## 1. Voorbereiden in cPanel
1. **PHP 8.1 of hoger** (8.2 of 8.3 is prima): cPanel > "Select PHP Version" of "MultiPHP Manager".
2. **https aan**: cPanel > "SSL/TLS Status" > "Run AutoSSL". Nodig voor inloggen en voor de Telegram-chat.
3. **WordPress installeren**: cPanel > "WordPress Manager" of "Softaculous" > WordPress. Kies het domein met https. Vul bij "In Directory" ("In map") `klus` in, zonder slash. Taal Nederlands, een eigen beheerdersnaam (niet "admin") en een sterk wachtwoord.

## 2. Klusmaat erop zetten
1. cPanel > "Bestandsbeheer" > ga naar de map van de site (`public_html/klus`) > `wp-content`.
2. "Uploaden": `klusmaat-installatie.zip`. Klik daarna met rechts op het bestand > "Uitpakken" in `wp-content`. Je krijgt dan de mappen in `plugins` en `themes`.
3. Verwijder het zip-bestand.

## 3. Aanzetten in WordPress (in deze volgorde)
1. **Plugins**: eerst **Klusmaat Besloten**, dan **Klusmaat Core**, daarna de rest van Klusmaat.
2. **Weergave > Thema's**: activeer **Klusmaat**.
3. **Instellingen > Permalinks**: kies "Berichtnaam" en sla op (ook als het al zo staat).
4. **Instellingen > Lezen**: vink "Zoekmachines ontmoedigen" aan zolang je test.
5. **Pagina's**: verwijder "Voorbeeldpagina". **Berichten**: verwijder "Hallo wereld!".

## 4. wp-config.php (via Bestandsbeheer, Bewerken)
Zet boven de regel `/* That's all, stop editing! */`:

```php
define('WP_ENVIRONMENT_TYPE', 'staging');
```

Zolang dit op staging staat, meldt IndexNow niets aan zoekmachines. Bij de livegang wordt het `production`.

## 5. Instellen
- **Klusmaat > Besloten**: kopieer de toegangslink. Open hem op je telefoon: dan kun je 30 dagen rondkijken zonder in te loggen.
- **Klusmaat > Instellingen**: credits, maximaal aantal klussers, contactadres.
- **Klusmaat > Chat**: Telegram koppelen.
- **Klusmaat > Lokaal**: teksten nalopen.

## Let op bij een submap
- Zoekmachines lezen alleen `robots.txt` in de hoofdmap van het domein. De instelling "AI-training blokkeren" werkt in `/klus/` dus niet. Klusmaat Besloten werkt wel: die zet noindex op elke pagina.
- Verhuist de site later naar een ander adres, dan veranderen alle links. Doe dat met een verhuisplugin en klik daarna op Klusmaat > Chat > Aflevering opnieuw instellen.

## 6. Wat nog niet hoeft in de testfase
Rank Math, Search Console, Google-tag, cookiebanner en IndexNow. Die komen bij de livegang (zie README, "Installeren op de echte site").

## 7. Bij de livegang
Plugin Klusmaat Besloten uitzetten, "Zoekmachines ontmoedigen" uitzetten, `WP_ENVIRONMENT_TYPE` op `production`, daarna de stappen in de README.
