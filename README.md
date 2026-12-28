# Klusmaat (werknaam)

Klusplatform voor Roosendaal, Bergen op Zoom en de dorpen tot ongeveer 10 km eromheen. Alleen Nederland.
Klanten zetten hun klus zonder te registreren op een werkbon. Goedgekeurde klussers pakken hem op en nemen contact op.

**Stand (december 2026):** gebouwd op WordPress, tak `wordpress-kern`. De oude versie op Supabase en Vercel (map `supabase/`, `public/`, `vercel.json`, tak `main`) wordt niet meer gebruikt en blijft alleen als archief staan.

## Onderdelen

Alles staat in `wordpress/`. Eén kernplugin, losse child-plugins die elk zonder de andere kunnen (behalve de kern), en een thema.

| Map | Wat |
|---|---|
| `themes/klusmaat-theme` | Blokthema in huisstijl D (Werkbon): homepage, kop, voet, foto's, lettertypen |
| `plugins/klusmaat-core` | Werkbon, persoonlijke link, klusser aanmelden en goedkeuren, oppakken met credits, beheer, privacy |
| `plugins/klusmaat-mail` | Twaalf soorten mail, meldingen voor klussers, afmelden, log |
| `plugins/klusmaat-lokaal` | Vakpagina's (`/schilder/`) en vak-in-plaatspagina's (`/schilder/roosendaal/`) met indexregel |
| `plugins/klusmaat-hulp` | Pagina's per klusvraag (`/hulp/lekkage/`) en de zoekbalk |
| `plugins/klusmaat-blog` | Stappenplannen en tips (`/blog/`), met tekeningen per stap |
| `plugins/klusmaat-delen` | Deelknoppen, deelplaatjes, titel en beschrijving, Open Graph en schema |
| `plugins/klusmaat-winkel` | Gereedschap in de artikelen linkt naar een webwinkel (nu Praxis) |
| `plugins/klusmaat-ai` | `/llms.txt`, volledige citeerbaarheid voor AI-zoekmachines, keuze om AI-training te blokkeren |
| `plugins/klusmaat-vindbaar` | Search Console en Bing koppelen, IndexNow, Google-tag met toestemmingsmodus en conversies, samenwerking met Rank Math |
| `plugins/klusmaat-besloten` | Houdt de site dicht in de testfase: bezoekers zien "komt eraan", testers komen erin met inloggen of een toegangslink |
| `plugins/klusmaat-gesprekken` | Berichten tussen klant en klusser, zonder account voor de klant |
| `plugins/klusmaat-spotlight` | Betaalde bovenste plek op een vak- en plaatspagina; staat uit tot er een prijs is |
| `plugins/klusmaat-klantkaart` | Klantgegevens per klus op één pagina met eigen link; knoppen werken na inloggen |
| `plugins/klusmaat-meldingen` | Nieuwe klussen en klussers in Telegram, onder Opdrachten, met knoppen om ze af te handelen |
| `plugins/klusmaat-chat` | Chat rechtsonder op de site; vragen en foto's komen in Telegram op de telefoon, antwoorden verschijnen op de site |

Haken tussen kern en child-plugins: `docs/HOOKS.md`. Huisstijl: `docs/huisstijl-richting-d-werkbon.md`. Vindbaarheid: `docs/seo-plan-klusmaat.md`. Advertenties: `docs/sea-plan-klusmaat.md`.

## Testen

- **Kernlogica:** `php wordpress/tests/run.php` (38 tests, zonder WordPress).
- **Echte site:** `bash wordpress/tests/site/opzetten.sh /tmp/km-test` (met `KM_RANKMATH=1` ervoor ook Rank Math) zet WordPress 6.9.1 met MariaDB op, met het thema en alle plugins. Daarna doorloopt `python3 wordpress/tests/site/controle.py http://localhost:8099 /tmp/km-test/wp/wp-content/debug.log` alle pagina's op kapotte links, PHP-meldingen, titels, koppen, beschrijvingen en alt-teksten.
- **In een submap:** start `router.php` met `KM_MAP=/klus` en geef `controle.py` het adres met `/klus` mee. Dan meldt hij ook links die buiten de map wijzen. Op 24 december 2026 zo getest, ook op Apache met `.htaccess`.
- **Telegram:** `python3 wordpress/tests/site/telegram.py /tmp/km-test` test onderwerpen, knoppen en meldingen, ook met een nagebootste server.
- **Chat:** `python3 wordpress/tests/site/chat.py /tmp/km-test` test de chat van begin tot eind met een nagebootste Telegram-server (nodig: playwright en Chrome).
- **Voorbeeldversie om rond te klikken:** `python3 wordpress/tests/site/voorbeeld.py /tmp/km-voorbeeld` maakt van de draaiende testsite een statische kopie met werkende links en een gele strook "voorbeeldversie". Formulieren versturen en inloggen werken daarin niet. Die kopie staat als privé-artifact "Klusmaat voorbeeld" in Claude.
- Op 22 december 2026 zo getest: alle pagina's laden zonder PHP-meldingen en zonder problemen in de controle. Werkbon versturen, persoonlijke link, klusser aanmelden, goedkeuren, inloggen en oppakken (met controle van de kosten) werken op MariaDB. Toegankelijkheid gecontroleerd met axe op telefoon-breedte: geen meldingen.

## Eén zip voor WordPress

`bash wordpress/tools/pakket.sh klusmaat-installatie.zip` maakt een plugin die bij het activeren het thema en alle Klusmaat-plugins neerzet en zichzelf uitschakelt. Uploaden bij Plugins > Plugin toevoegen > Plugin uploaden. Getest op WordPress 7.2.

## Testsite op cPanel

Zie `docs/installeren-cpanel.md`: één zip uploaden, uitpakken in `wp-content`, plugins aanzetten. De testsite staat in de submap `/klus/`. De plugin Klusmaat Besloten houdt de site dicht tot de livegang.

## Installeren op de echte site

1. Upload het thema (`klusmaat-theme.zip` uit een GitHub-release, of de map) en activeer het.
2. Upload de plugins en activeer eerst `klusmaat-core`, daarna de rest.
3. Verwijder de voorbeeldpagina's van WordPress ("Sample Page", "Hello world!").
4. Stel in onder Klusmaat: instellingen (credits, maximaal aantal klussers, contactadres), Lokaal (teksten controleren), Winkel, AI en Vindbaar (Search Console, Bing, Google-tag).
5. Vul Privacy, Voorwaarden en Contact in. Nu staat daar een tijdelijke tekst.
6. Installeer Rank Math en doorloop of sla de wizard over (anders doet Rank Math niets). Laat de sitemap-module aan. Koppel Search Console en Bing en dien /sitemap_index.xml in. Zet in wp-config.php `WP_ENVIRONMENT_TYPE` op production, dan meldt IndexNow wijzigingen.
7. Chat: maak in Telegram bij @BotFather een bot, plak de token onder Klusmaat > Chat en open de koppellink op je telefoon. Zonder koppeling staat er geen chat op de site. Neem de voorbeeldtekst (Instellingen > Privacy > Beleidsgids) over in de privacyverklaring.
8. Cookiebanner (Complianz) voordat de Google-tag aan gaat.

## Updates

De site werkt thema en plugins zelf bij met Klusmaat Updates. Zie `docs/updates.md`. Werken na livegang: `UPDATES.md` (nog geschreven voor de oude versie op Supabase; de regels over staging, back-ups en de smoke-test gelden ook voor WordPress).
