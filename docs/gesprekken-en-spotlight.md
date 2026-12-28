# Gesprekken en spotlight

## Direct contact (kern, `Contact.php`)

- Bellen en WhatsApp staan voorop, de chat staat eronder als keuze: "Liever contact via de chat? Klik hier".
- De klusser ziet het nummer van de klant na het oppakken. De klant ziet het nummer van de klusser alleen als die dat aanzet op Mijn klussen. Standaard uit, en nooit op het openbare profiel.
- De knop WhatsApp staat er alleen bij een 06-nummer, met een eerste zin die klaarstaat.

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
