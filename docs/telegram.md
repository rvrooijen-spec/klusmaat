# Telegram

Eén bot, één gekoppelde telefoon, drie onderwerpen in hetzelfde gesprek.

| Onderwerp | Wat er binnenkomt | Knoppen |
|---|---|---|
| Opdrachten | nieuwe klus, nieuwe klusser, klus opgepakt, klus gesloten door de klant, beoordeling | klant bekijken, klus sluiten, klusser goedkeuren of afkeuren |
| Updates | nieuwe versie van de site, mislukte update, Claude logt in | kijken, bijwerken, vorige versie terug, Claude uitloggen |
| Klantchats | vragen en foto's van bezoekers | beantwoorden, snel antwoord, teruglezen, blokkeren |

Opdrachten: /menu, /chats, /klussen, /klussers, /updates, /weg, /terug, /uitleg.

## Onderwerpen aanzetten

Alleen de eigenaar van de bot kan dat: BotFather-app > de bot > Bot Settings > Threads Settings > Threaded Mode aan. Daarna in het gesprek op Splits op tikken, of bij Klusmaat > Chat. Zonder die stap komt alles in één gesprek binnen; de knoppen werken dan ook.

## Vaste regels

- Naam, adres, telefoon en e-mail van klanten staan nooit in een bericht. De knop Klant bekijken opent de klantkaart: een eigen link per klus, 30 dagen geldig, zonder inloggen te lezen. Wie de link heeft, ziet dus de gegevens. Intrekken kan op de kaart. Alle knoppen op de kaart vragen een beheerder die is ingelogd.
- Alleen de gekoppelde telefoon kan iets: afzender en gesprek moeten allebei kloppen, en het geheim van de webhook ook.
- Een knop kijkt altijd naar de stand van nu. Wat niet terug te draaien is, vraagt eerst om een ja.
- Wat je bij Opdrachten of Updates typt, gaat nooit naar een klant. Lopen er meer gesprekken, dan vraagt de bot voor wie een tekst is.
- Een klant wacht nooit op Telegram. Is Telegram weg, dan volgen er nog zes pogingen.

Wie de telefoon in handen heeft, kan dus klussers goedkeuren. Zet een code op Telegram.
