# Klusmaat huisstijl, richting D "Werkbon" (versie 1.3, 22 december 2026)

Basis voor ALLES wat Klusmaat toont (pagina's, formulieren, klusserschermen, e-mails, beheer). Volledig huisstijlboek: Claude Docs, "Klusmaat huisstijlboek" (https://claude.ai/code/artifact/bfad6b5f-22aa-4822-b19a-5196ebcdef3a). Visueel voorbeeld: ontwerpcanvas https://claude.ai/artifact/1hwd4b9V9frJ4XLCPGL2ty (borden "D"). Bij verschil gaat het boek voor. Afwijken: eerst het boek aanpassen.

Wijziging 1.1: foto's leiden (richting A "Bon op de foto"). De regel "geen stockfoto's" is vervangen door de fotoregels hieronder.

## Idee
De homepage is een werkbon met doorslagen (voorblad Papier, daarachter geel en roze). Gedrukt = wat Klusmaat zegt, in pen = wat de klant invult. Past een stijlkeuze niet bij de werkbon, dan hoort hij er niet in. Sinds 1.1 ligt de werkbon als papieren blad over een grote foto: het beeld laat het werk zien, de bon is de ingang.

## Kleur
Beton #E3E6DF (pagina) · Papier #FCFCF9 · Inkt #161B26 (tekst, knoppen) · Potlood #4B5260 (hulptekst) · Balpen #2547B5 (alleen invulling en links) · Doorslag geel #F4E8A0 · Doorslag roze #F2CBCB (alleen blad-achtergrond) · Markeerstift #F5DC00 (klusserband, max 1 per scherm) · Veldlijn #767B70 (invoerlijnen, >= 3:1) · Rijlijn #C9CEC4 (alleen decoratief) · Fout #9E1B1B · Goed #1F6B3A. Witte tekst alleen op Inkt.

## Type
Archivo (variabel, koppen breedte 125 gewicht 850, tekst 17 tot 18 px) voor gedrukt. Kalam voor in pen: velden, klusnamen op de bon, stapcijfers, en het opschrift op een fototegel. Zinsvorm, geen kapitalen. Zelf hosten (woff2).

## Vorm
Hoeken 0, links uitgelijnd, max breedte 1160 (formulier en vragen 860), zijmarge 24, geen kaartjes-raster, geen zachte schaduwen, geen gradienten, geen emoji. Foto's staan scherp en recht, zonder rand-effecten, filters of verlopen. Tekst op een foto staat nooit direct op het beeld maar op een Papier-strook.

## Delen en afwisseling (1.2)

- Deelknoppen zijn tekstknoppen met een rand, hoeken 0, minimaal 44 px hoog. WhatsApp is de gevulde knop. Geen merklogo's en geen scripts van derden.
- Nooit een persoonlijke link delen: altijd een openbare pagina.
- Plek: onder en boven een artikel, onder plaats- en vakpagina's, blog en klusser worden, op de home en na het versturen van een werkbon.
- Home wisselt af: foto, lijst, papier, fotoband met Papier-strook. Seizoensblok wisselt vanzelf per kwartaal.

### Deelblad (1.3)
- Grote deelblokken tonen een voorbeeld van het plaatje, een berichtveld in pen-letter en drie voorstellen. De bezoeker past het bericht zelf aan.
- WhatsApp, X en e-mail nemen dat bericht over. Facebook en LinkedIn nemen alleen de link aan: het bericht wordt gekopieerd, met de melding om het te plakken.
- "Meer" opent het deelmenu van de telefoon, met plaatje als de telefoon dat kan. Zo komt het ook bij Instagram en Messenger.
- Deelplaatje: 1200×630, foto boven, Papier-strook met titel. Maken met themamap `tools/deelbeeld.py`. Onder 300 kB.
- Elke gedeelde link krijgt `utm_source` en `utm_medium=delen`. De canonieke URL blijft schoon.

## Foto's
- Wat: werk, handen, gereedschap, materiaal en huizen. Geen poserende mensen, geen gezichten, niets dat kan doorgaan voor een klusser van Klusmaat.
- Herkomst: eigen foto's van echte klussen hebben voorkeur. Rechtenvrije stockfoto's (Unsplash, Pexels, Pixabay, met commerciële licentie) zijn toegestaan als startbeeld en worden vervangen zodra er eigen beeld is. Stock wordt nooit voorgesteld als klus in Roosendaal of Bergen op Zoom.
- Kleur: neutraal en daglicht, geen sterke filters. Past de foto niet bij Beton en Papier, dan niet gebruiken.
- Techniek: WebP in 800, 1600 en 2400 px breed, vaste breedte en hoogte, Nederlandse alt-tekst die beschrijft wat je ziet. Het beeld bovenaan laadt direct (niet lui), de rest lui. Hero max 200 kB.
- Zonder foto moet elke pagina er goed uitzien: een fotoplek is optioneel en verdwijnt als het bestand ontbreekt.
- Fotolijst: van elke foto staan bron, licentie en link in docs/fotolijst.md.
- Tekeningen in de blogstappen blijven; de foto is voor kop en sfeer, de tekening legt de stap uit.

## Taal
Nederlands (nl-NL), je-vorm, kort en feitelijk. Zeg: klus, klusser, werkbon, blad 1 en 2, oppakken, persoonlijke link. Niet: opdracht, professional, claimen, account (voor klanten). Geen beloftes over wat nog niet bestaat (chat, reviews).

## Nooit
Creme met terracotta, zwart met neon, ronde hoeken, nummers voor iets zonder volgorde, nep-statistieken, een tweede stapel doorslagen of tweede markeerband op een scherm, een kopie van het uiterlijk van een concurrent, een foto met tekst direct op het beeld, een stockfoto als bewijs van echt werk.
