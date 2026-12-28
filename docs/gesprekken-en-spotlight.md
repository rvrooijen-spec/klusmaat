# Gesprekken en spotlight

## Direct contact (kern, `Contact.php`)

- Bellen en WhatsApp staan voorop, de chat staat eronder als keuze: "Liever contact via de chat? Klik hier".
- Na het oppakken zien klant en klusser elkaars nummer. Een nummer staat nooit op het openbare profiel.
- De knop WhatsApp hoort bij het 06-nummer (ook een buitenlands mobiel nummer), met een eerste zin die klaarstaat. Een vast nummer kun je alleen bellen.

## Telefoonnummers (kern, `Telefoon.php`)

- Klant: 06-nummer of vast nummer, een van de twee is verplicht. Klusser: alleen 06.
- Vaste vorm: alleen cijfers. Nederlands zonder landcode (0612345678), buitenlands met 00 in plaats van +.
- Het script in `Weergave::nummerScript()` doet dit tijdens het typen, `Telefoon::normaal()` op de server. Wijzig je de een, wijzig dan ook de ander.
- Lees nummers van een klus altijd via `Telefoon::van()`: oude klussen hebben soms een vast nummer in het 06-vak.
- Test: `tests/site/telefoon.py`.
- Heeft een klant alleen een vast nummer, dan vraagt zijn kluspagina (en de pagina na het versturen) om een 06-nummer, zodat klussers kunnen appen.

## Gegevens van een klusser wijzigen (kern, `Wijziging.php`)

- De klusser vraagt op Mijn klussen een nieuwe naam, e-mailadres of 06-nummer aan. De oude gegevens blijven gelden tot de beheerder goedkeurt, in Telegram of bij Klussers.
- Elk verzoek heeft een eigen nummer: een oude knop keurt nooit een nieuwer verzoek goed.
- In Telegram en in de mail naar de beheerder staan het nieuwe nummer en adres niet volledig.
- De uitslag gaat per mail naar het oude en het nieuwe adres.
- Plaatsen, vakken en de tekst en foto's van het bedrijfsprofiel past de klusser zelf aan, zonder goedkeuring.
- Test: `tests/site/wijziging.py`.

## Bedrijf en vragen van een klusser (kern, `Bedrijf.php`)

- Verplicht: bedrijfsnaam, KVK-nummer, adres, postcode en woonplaats. Wijzigen gaat met goedkeuring, via `Wijziging.php`.
- Verplicht: antwoorden over ervaring, verzekering, CO-certificaat, voorrijkosten, prijs komen geven en werktijden. Die past de klusser zelf aan.
- Zolang er iets ontbreekt, kan een klusser geen klus oppakken (`Bedrijf::belet()`).
- Op het profiel staan bedrijfsnaam, KVK-nummer en antwoorden. De klant van een opgepakte klus ziet ook adres, e-mail en telefoon.
- Het profiel gebruikt de goedgekeurde bedrijfsnaam en het KVK-nummer.
- Test: `tests/site/bedrijf.py`.

## Gesprekken (klusmaat-gesprekken)

- Eén gesprek per klus en klusser, pas nadat de klusser de klus heeft opgepakt.
- De klant komt binnen met een ondertekende link (`/gesprek/?g=...`), de klusser met zijn account (`/gesprek/?klus=...`).
- Schrijven kan tot 30 dagen na het sluiten van de klus (instelbaar). Klanten sluiten vaak zodra ze iemand hebben gekozen, en dan begint het afspreken pas.
- Mail na 5 minuten ongelezen (instelbaar), één per keer, zonder de tekst van het bericht. Staat de mail in de testmodus, dan zegt de pagina eerlijk dat er geen mail komt.
- De klant kan stoppen en weer verdergaan. Beiden kunnen het gesprek melden.
- De beheerder ziet dat er een gesprek is, maar leest het alleen na een melding. Dat lezen komt in het logboek.
- Berichten verdwijnen samen met de gegevens van de klus.

## Spotlight (klusmaat-spotlight)

- Een klusser huurt de bovenste plek in de lijst met klussers op een pagina zoals /loodgieter/wouw/. Meer krijgt hij niet: geen klussen eerder of extra.
- Het label "Betaalde positie" en de zin boven de lijst zijn vast. De ACM vindt dat bezoekers betaalde resultaten moeten herkennen, en uit haar onderzoek blijkt dat dit label duidelijker is dan "gesponsord".
- Staat uit tot de eigenaar een prijs invult.
- Pas te huur vanaf 4 zichtbare klussers op die pagina, één plek per pagina, en alleen met gemiddeld minstens een 7,0 (alles instelbaar).
- Aanvragen gaat via Mijn klussen, aanzetten via Telegram of het beheer. Betalen gaat buiten de site om tot Mollie er is.
- Klikken worden geteld, één per bezoeker per dag, zonder robots en zonder eigen klikken.
- Stopt vanzelf en verlengt nooit vanzelf.

Tests: `tests/site/gesprekken.py` en `tests/site/spotlight.py`.

## Regels van de ACM (kern, `Platform.php`)

Bron: acm.nl, Bedrijfsgegevens vermelden en Reviews en beoordelingen gebruiken (gelezen op 28 december 2026).

- Bij elke klusser die een klus oppakt: bedrijfsnaam, KVK-nummer, adres, e-mail, telefoon, en dat het een bedrijf is.
- Bij wie de klant moet zijn: op de klantpagina, kort op de werkbon en op het profiel.
- Volgorde van klussers op een plaatspagina: altijd uitgelegd, ook als er geen betaalde plek is.
- Beoordelingen: uitleg over het cijfer staat bij het cijfer.
- Klusmaat zelf: in te vullen bij Klusmaat > Instellingen. De contactpagina toont het pas als alles compleet is.
- Haal deze onderdelen niet weg zonder overleg met Co.
