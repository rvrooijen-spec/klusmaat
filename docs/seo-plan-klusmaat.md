# SEO-plan Klusmaat

Doel: gevonden worden op "schilder Roosendaal", "loodgieter Bergen op Zoom" en op doe-het-zelf-vragen, zonder trucs die Google straft. Alleen Nederland, regio Roosendaal en Bergen op Zoom plus ongeveer 10 km.

## 1. Wat Google wil zien
- Elke pagina beantwoordt één zoekvraag en heeft eigen, echte inhoud.
- Plaatspagina's mogen alleen in de index als er echt iets te zeggen valt: eigen tekst en minstens één goedgekeurde klusser. Honderden bijna-gelijke pagina's met alleen een andere plaatsnaam zijn "doorway pages" en "scaled content abuse". Dat kan de hele site schaden.
- Snelle, schone, mobiele pagina's. Het thema is al licht: eigen lettertypes, geen zware scripts.
- Geen rich results beloven die er niet meer zijn: FAQ-resultaten zijn sinds mei 2026 weg en HowTo-resultaten staan al jaren niet meer in mobiel. De HowTo-markup van de blog blijft staan (geen kwaad), maar we rekenen er niet op.

## 2. URL-structuur
| Pagina | URL | Index? |
|---|---|---|
| Home | / | ja |
| Vakgebied | /schilder/ , /loodgieter/ , /tuinman/ , /elektricien/ , /monteur/ , /klusser/ | ja, bij genoeg eigen tekst |
| Vakgebied in plaats | /schilder/roosendaal/ enzovoort (6 x 10 = 60 mogelijk) | alleen als: genoeg unieke tekst én minstens 1 goedgekeurde klusser |
| Blog | /blog/ en /blog/<artikel>/ | ja |
| Klusser worden | /klusser-worden/ | ja |
| Hoe het werkt, privacy, voorwaarden, contact | eigen korte URL | ja |
| Werkbon, Mijn klus, Inloggen, Dashboard | /werkbon/ enz. | nee (noindex, niet in sitemap) |

Regels: korte woorden zonder jaartal of datum, kleine letters, streepjes, altijd met slash aan het eind, geen parameters in indexeerbare URL's (de blogfilters met ?soort= staan op noindex).

## 3. Zoekintenties en pagina's
- "schilder Roosendaal": vakgebied-in-plaats-pagina met uitleg, soorten klussen en een knop naar de werkbon.
- "lekkage hulp", "kraan vervangen zelf": blog (stappenplan of tip) met onderaan een link naar de vakgebied-pagina.
- "klusser worden Bergen op Zoom": /klusser-worden/.
Blogartikelen verwijzen naar de bijbehorende vakgebied-pagina en omgekeerd. Zo ontstaat een nette interne structuur zonder dubbele inhoud.

## 4. Technisch
- Eén titel (H1) per pagina, titel onder 60 tekens, beschrijving onder 155, canonieke URL, broodkruimels met BreadcrumbList.
- Schema: BreadcrumbList, WebPage, Service met areaServed (plaats) en BlogPosting/HowTo bij de blog. Geen sterren of beoordelingen die we niet hebben.
- Sitemap via WordPress zelf (wp-sitemap.xml), zonder gebruikers, termen en privépagina's, met de lokale pagina's die de index in mogen.
- robots.txt blijft standaard WordPress; privépagina's krijgen noindex via de meta-tag, niet via robots.txt (anders kan Google de noindex niet lezen).
- Taal nl-NL, één lang-attribuut (gecontroleerd).
- Later: Search Console koppelen, cookieloze statistiek (bijvoorbeeld Plausible of Simple Analytics), Core Web Vitals meten na livegang.

## 5. Zelf bouwen of een bestaande plugin
| Onderdeel | Keuze | Waarom |
|---|---|---|
| Titels, beschrijvingen, Open Graph, algemene sitemap | Bestaande plugin: Rank Math (gratis), alternatief SEOPress of Slim SEO | Dit is gewone standaard-SEO; die hoeven we niet na te bouwen. Maar één plugin, nooit twee. wordpress.org is hier geblokkeerd, dus installeren doet Co op de echte site. |
| Lokale pagina's, indexregels, interne links, schema van onze eigen pagina's | Zelf bouwen: plugin klusmaat-lokaal | Hangt aan onze eigen gegevens (plaatsen, soorten, klussers). Geen plugin kent die. |
| Blogmarkup | In klusmaat-blog | Hoort bij de artikelen |

klusmaat-lokaal werkt ook zonder SEO-plugin en regelt voor zijn eigen pagina's zelf titel, beschrijving, canonical, robots en schema. Gewone pagina's en blogartikelen laat het aan de SEO-plugin over.

## 6. Inhoudsplan
1. Start met de 5 vakgebieden + "klusser" en de 10 plaatsen (Roosendaal, Bergen op Zoom, Halsteren, Wouw, Heerle, Hoogerheide, Lepelstraat, Moerstraten, Nispen, Ossendrecht).
2. Schrijf eerst Roosendaal en Bergen op Zoom echt goed (minimaal 150 eigen woorden per combinatie: wat voor klussen komen daar vaak voor, hoe snel is er reactie, welke wijken). Pas daarna de dorpen.
3. Een combinatie gaat pas de index in als er een goedgekeurde klusser is die die plaats en dat vak heeft gekozen. Zo beloof je niets wat je niet kunt leveren.
4. Blog: begin met de 10 meest gezochte doe-het-zelf-klussen per vakgebied, met eigen foto's.

## 7. Meten
- Zichtbaarheid: vertoningen en klikken per pagina in Search Console.
- Ingevulde werkbonnen per pagina (bron van de bezoeker, zonder cookies).
- Aantal goedgekeurde klussers per plaats en vak (de echte beperking).
- Indexeerbare lokale pagina's: dit aantal staat in het beheerscherm Klusmaat > Lokaal.

## 8. Risico's
- Te veel dunne pagina's: opgevangen door de indexregel.
- Valse beloftes ("altijd binnen 1 uur"): niet gebruiken tot het klopt.
- Dubbele SEO-plugins: nooit twee tegelijk.
- Privacy: geen gegevens van klanten of klussers op indexeerbare pagina's.

## 9. Volgorde
1. Plugin klusmaat-lokaal (gebouwd): pagina's, regels, sitemap, schema.
2. Teksten Roosendaal en Bergen op Zoom staan klaar (zie 11). Co controleert ze.
3. Livegang, Search Console, sitemap indienen.
4. Rank Math installeren en instellen (sitemap van Rank Math uit als WordPress' eigen sitemap blijft, of andersom: één sitemap kiezen).
5. Maandelijks kijken welke pagina's vertoningen krijgen en uitbreiden.

## 10. Delen en voorbeeldkaartjes (plugin klusmaat-delen)
- Zolang er geen SEO-plugin aan staat, zet klusmaat-delen titel (home), beschrijving, Open Graph, deelbeeld en schema (Organization, WebSite, BlogPosting).
- Staat Rank Math, Yoast, SEOPress of Slim SEO aan, dan doet dat onderdeel niets. Stel dan daar de deelbeelden in.
- De home linkt nu naar alle plaats- en vakpagina's (interne links). Pagina's zonder eigen tekst of klusser blijven noindex.
- Plaats- en vakpagina's van Roosendaal en Bergen op Zoom en de startpagina hebben een eigen deelplaatje met titel. Dorpen krijgen de vakfoto.

## 11. Startteksten (klusmaat-lokaal 0.2.0)
- 6 vakteksten, 2 plaatsteksten en 12 combinatieteksten voor Roosendaal en Bergen op Zoom staan klaar. Elk apart geschreven, 131 tot 147 woorden per combinatie.
- Ze vullen alleen lege velden. Aanpassen: Klusmaat > Lokaal.
- Geen prijzen, reactietijden of klusaantallen erin. Controleer de lokale details (wijknamen, beschermd stadsgezicht) voor livegang.
- Pagina's blijven noindex tot er een goedgekeurde klusser is.

## 12. Klusvragen en zoeken (plugin klusmaat-hulp 0.1.0)
- 18 pagina's: /hulp/<klusvraag>/, plus het overzicht /hulp/. Elk met eigen tekst: wat je nu doet, uitleg, wat op de werkbon moet, zelf doen of niet.
- Geen combinaties met plaatsnamen: dat zouden doorway pages worden. Plaatspagina's blijven bij klusmaat-lokaal.
- Aanpassen aan de vraag: de eigen zoekbalk (?v=) en advertentielinks (?utm_term=) kiezen een passende kop. De canonieke URL blijft zonder parameters. Getypte tekst komt nooit op de pagina.
- Google geeft de zoekterm van een gewone zoekopdracht niet door. Daarop kan de site zich dus niet aanpassen.
- Zoekvragen zonder antwoord staan in Klusmaat > Zoekvragen. Termen met cijfers of e-mailadres worden niet bewaard. Noem dit in de privacyverklaring.
- De zoekwoorden zijn een inschatting, geen gemeten zoekvolume. Na livegang bijsturen met Search Console.
- Werk aan gasketels: verwijs naar een bedrijf met CO-certificaat.

## 13. Blogartikelen (klusmaat-blog 0.2.0)
- 15 artikelen staan in plugins/klusmaat-blog/artikelen/. Ze worden eenmalig geplaatst. Aanpassingen en verwijderingen op de site blijven staan.
- Onderwerpen gekozen op wat grote klussites en forums behandelen. Er zijn geen zoekvolumes gemeten.
- Feitencontrole per artikel: docs/blog-controle.md. Niet alles is met een bron bevestigd.
- Tekeningen per stap: zie 14. Eigen foto's maken de artikelen nog sterker.

## 14. Tekeningen bij het blog (klusmaat-blog 0.3.0)
- 69 bewegende SVG-tekeningen in plugins/klusmaat-blog/illustraties/: één per stap, en één per tipsartikel.
- Ze staan op de pagina zolang een stap geen eigen foto heeft. Een eigen foto gaat voor.
- Bezoekers kunnen de beweging stilzetten. Wie minder beweging heeft ingesteld, ziet stilstaande beelden.
- Aanpassen: tools/illustraties_stappen.py, daarna python3 illustraties.py. Verander je een staptitel, maak dan de tekeningen opnieuw.
- Het zijn schematische tekeningen. Laat een vakman ze nakijken samen met de teksten.

## 15. Winkellinks (plugin klusmaat-winkel 0.1.0)
- Gereedschap en materiaal in de artikelen linken naar een zoekpagina van Praxis. Dit is nog geen vaste productpagina.
- Beheer: Klusmaat > Winkel. Per artikel een eigen zoekwoord of productlink. De winkel kan worden gewisseld, ook naar een eigen webshop.
- Affiliate: Praxis heeft een programma via Awin (adverteerder 12222). Vul na toelating de affiliatelink in. Dan krijgen de links rel="sponsored" en staat er een advertentiemelding bij.
- De zoeklink (praxis.nl/search?text=) is door Co getest op 22-12-2026 en werkt.

## 16. AI-zoekmachines (plugin klusmaat-ai 0.1.0)
- AI-zoekmachines (ChatGPT, Claude, Perplexity, AI-overzichten van Google) lezen dezelfde signalen als Google. Er is geen aparte AI-tag.
- `/llms.txt` geeft in platte tekst de vaste feiten (werkgebied, gratis, geen registratie, maximum aantal klussers, wie wat ziet), alle indexeerbare pagina's met een regel uitleg en de veelgestelde vragen. Pagina's met noindex staan er niet in. Het maximum komt uit de instellingen.
- Indexeerbare pagina's krijgen `max-snippet:-1`, zodat ze volledig geciteerd mogen worden.
- Klusmaat > AI: AI-training blokkeren (GPTBot, ClaudeBot, Google-Extended en andere). Staat uit. Zoek-bots van AI worden nooit geblokkeerd. Werkt niet als er een los robots.txt-bestand op de server staat.
- llms.txt is geen officiële standaard. Het kost niets en schaadt niet.

## 17. Controle op een echte WordPress (22 december 2026)
- Alles getest in WordPress 6.9.1 met MariaDB: `wordpress/tests/site/opzetten.sh` en `controle.py`.
- Hersteld: dubbele, verborgen H1 ("Lokaal", "Hulp") op plugin-pagina's; dubbele kop- en voet-landmarks; homepage had dezelfde titel als /klusser/ (nu "Klus laten doen in Roosendaal en Bergen op Zoom | Klusmaat"); Contact, Privacy en Voorwaarden hadden geen beschrijving.
- "Maximaal drie" stond vast in de teksten terwijl het maximum instelbaar is. Nu volgt elke tekst de instelling.

## 18. Zoekmachines, Rank Math en advertenties koppelen (plugin klusmaat-vindbaar 0.1.0)
- **Klusmaat > Vindbaar** heeft een controlelijst en de koppelingen: code voor Google Search Console en Bing Webmaster Tools, IndexNow, Google-tag en Ads-conversies.
- **IndexNow** meldt nieuwe en gewijzigde pagina's meteen bij Bing en andere zoekmachines, ook als een goedgekeurde klusser plaatspagina's indexeerbaar maakt. Bing voedt ook de zoekfunctie van ChatGPT en Copilot. Google doet niet mee; daar gaat het via sitemap en Search Console. Meldt alleen op de echte site (`WP_ENVIRONMENT_TYPE` production).
- **Rank Math getest** (gratis versie, WordPress 6.9). Zonder brug ging het mis: Rank Math haalt alle robots-regels van WordPress weg (werkbon en plaatspagina's zonder klusser kregen "index"), zette op vak-, plaats- en hulppagina's de canonical naar /lokaal/ of /hulp/, en had in zijn sitemap juist de privépagina's en niet de vak- en hulppagina's. klusmaat-vindbaar zet dat recht. Getest met `KM_RANKMATH=1 bash wordpress/tests/site/opzetten.sh ...`: daarna geen problemen in `controle.py`.
- **Rank Math doet niets tot de wizard is doorlopen of overgeslagen.** Na installatie: wizard openen, account koppelen of overslaan. Laat de sitemap-module aan; de WordPress-sitemap gaat dan uit en die van Rank Math bevat alles.
- **Sitemap:** zonder Rank Math /wp-sitemap.xml, met Rank Math /sitemap_index.xml. Gewone berichten (Hello world), categorieën en tags staan er niet meer in; Klusmaat gebruikt ze niet. Pagina's hebben een datum van laatste wijziging.
- **Metingen:** Google-tag met Consent Mode v2 (pas meten na toestemming), nooit op Mijn klus, Inloggen of het dashboard, en zonder wat bezoekers in zoekvelden typten. Gebeurtenissen `werkbon_verstuurd` en `klusser_aangemeld` zonder persoonsgegevens. Een cookiebanner (Complianz) is nodig zodra de tag aan staat.
- **Snelheid:** lettertypen als woff2 (ongeveer 15 procent kleiner), het koplettertype en de hoofdfoto van de home laden meteen (preload).
- **Advertenties:** zie docs/sea-plan-klusmaat.md. Let op: Google laat in Nederland geen advertenties voor loodgieters toe.
