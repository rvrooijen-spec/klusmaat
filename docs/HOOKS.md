# Haken van klusmaat-core voor child-plugins

Child-plugins (klusmaat-blog, klusmaat-mail, klusmaat-lokaal) hangen aan de core met `Requires Plugins: klusmaat-core`. De core kent hen niet; de afhankelijkheid loopt één kant op.

| Haak | Soort | Argumenten |
|---|---|---|
| klusmaat_klus_geplaatst | actie | $id, $token, $email (de enige plek waar het token in leesbare vorm bestaat) |
| klusmaat_klusser_aangemeld | actie | $userId |
| klusmaat_klusser_status_gewijzigd | actie | $userId, 'goedgekeurd'/'afgekeurd'/'geblokkeerd', $beheerderId |
| klusmaat_klus_opgepakt | actie | $klusId, $userId, $resultaat (kosten, saldo) |
| klusmaat_klus_teruggegeven | actie | $klusId, $userId: de klusser doet de klus toch niet, zijn plek is vrij |
| klusmaat_klus_gesloten | actie | $klusId, 'klant'/'beheer'/'verlopen' (geen antwoord op de vraag of de klus nog open moet) |
| klusmaat_mail_aan | filter (klusmaat-mail) | true, $type: staat deze mail aan |
| klusmaat_controle_mislukt | actie | $meldingen |
| klusmaat_dagelijks | cron | - |
| klusmaat_dashboard_blokken | filter | $html, $userId; geeft html terug |
| klusmaat_max_klussers | filter | geeft het maximum aantal klussers per klus uit de instellingen; thema en klusmaat-ai tonen het in hun teksten |
| klusmaat_hoofdplaatsen | filter (thema) | slugs van de plaatsen die op de home groot staan; standaard roosendaal en bergen-op-zoom |
| klusmaat_max_klussers_klant | filter | hoogste aantal klussers dat de klant zelf mag kiezen; niet hoger dan klusmaat_max_klussers betekent: geen keuze |
| klusmaat_werkbon_na_omschrijving / klusmaat_werkbon_fouten | filter | $html, $fouten: extra velden op de werkbon / $fouten, $post: die velden controleren |
| klusmaat_klus_details | filter | $html, $klus, 'klant'/'klusser'/'beheer', $token; klusser alleen na oppakken |
| klusmaat_open_klus_details | filter | $html, $klus; ook voor klussers die nog niet oppakten, dus nooit gegevens van de klant |
| klusmaat_mijnklus_gesloten | filter | $html, $klus, $token: op de klantpagina van een gesloten klus |
| klusmaat_klant_ziet_klusser | filter | $html, $userId, $klus, $token: op de kaart van een klusser op de klantpagina. Volgorde: cijfer 5, contact 7, chat 8, kiezen 9, profiel 10, gegevens 12 |
| klusmaat_dashboard_boven | filter | $html, $userId |
| klusmaat_klusser_pauze | filter | $uitleg, $userId; geef tekst terug en de klusser krijgt geen nieuwe klussen. Vraag het op met `Plugin::pauze($uid)`. Verandert het, roep dan actie klusmaat_klusser_pauze_gewijzigd aan |
| klusmaat_klusser_wijziging_gevraagd | actie | $userId: klusser wil naam, e-mail of 06-nummer wijzigen (zie Wijziging::open) |
| klusmaat_klusser_wijziging_besloten | actie | $userId, $goed, $oud, $velden: de beheerder heeft beslist |
| klusmaat_beheer_klusser_regel / klusmaat_beheer_klusser_blokken | filter | $html, $userId: in de klusserslijst / op het scherm van één klusser |
| klusmaat_logboek_acties | filter | code => leesbare naam |
| klusmaat_gegevens_gewist | actie | $klusIds; verwijder wat je over deze klussen bewaart |
| klusmaat_mail_stuur | actie (klusmaat-mail) | $type, $naar, $ctx (_blokken, _knop, _slot); meld het type aan met filter klusmaat_mail_typen |
| klusmaat_lokaal_blokken | filter (klusmaat-lokaal) | $html, $soortId, $plaats |
| klusmaat_profiel_onder_naam / klusmaat_profiel_onderaan | filter (klusmaat-profiel) | $html, $userId |
| klusmaat_chat_zichtbaar | filter (klusmaat-chat) | true/false: staat de chat op deze pagina |
| klusmaat_chat_max_nieuw_per_uur | filter (klusmaat-chat) | rem op nieuwe gesprekken voor de hele site, standaard 60 |
| klusmaat_beheer_bericht | filter | $klaar, $tekst, $opties: stuur de beheerder een bericht; geeft true terug als het is aangenomen (klusmaat-chat doet dit via Telegram). $opties mag weg: `vak` (opdrachten, updates of chats; standaard updates) en `knoppen` (rijen van [tekst, code of https-adres, kleur?]) |
| klusmaat_telegram_actie | filter | $uit, $naam, $gegeven: iemand drukt op knop "naam:gegeven" of typt /naam. Geef null als hij niet van jou is, anders melding, tekst, knoppen en eventueel nieuw (zie klusmaat-chat/src/Bediening.php) |
| klusmaat_telegram_opdrachten | filter | opdracht => uitleg; komt in het menu van Telegram. Nieuwe opdracht: hoog Koppeling::INRICHTING op, dan stelt Telegram zich na de update opnieuw in |
| klusmaat_profiel_betaald | filter (klusmaat-profiel) | [], $soortId, $plaatsId, $klussers: geef uid => [url, label] terug en die klusser staat bovenaan met dat label (klusmaat-spotlight) |
| klusmaat_tag_uitgesloten | filter (klusmaat-vindbaar) | true houdt de statistiektag van deze pagina weg. Verplicht voor elke pagina met een persoonlijke link in het adres |
| klusmaat_klantkaart_url | filter | $url, $klusId: adres van de klantkaart (klusmaat-klantkaart). Leeg als die plugin uit staat |
| klusmaat_foto_mag | filter | false, $klusId: true laat dit verzoek de foto's van die klus zien |
| klusmaat_telegram_menu | filter | regels en knoppen van /menu |
| klusmaat_telegram_gebruiker | filter | nummer van de beheerder namens wie een knop handelt; voor het logboek |
| klusmaat_besloten_binnen | filter (klusmaat-besloten) | true laat dit verzoek de besloten site zien |
| klusmaat_updates_controle | filter (klusmaat-updates) | lijst met problemen na een update; niet leeg = vorige versie terug |
| klusmaat_updates_paginas | filter (klusmaat-updates) | naam => adres van pagina's die voor en na een update worden bekeken |
| klusmaat_updates_klaar | actie (klusmaat-updates) | $nummer, $onderdelen |
| klusmaat_llms_regels / klusmaat_llms_vragen | filter (klusmaat-ai) | regels en veelgestelde vragen van /llms.txt aanpassen |

Bruikbare hulpen: `Klusmaat\Core\Wp\Plugin::url($sleutel, $args)`, `Plugin::kern()` (aanvragen, credits, klussers), `WpCatalogus::plaatsen()/soorten()/categorieen()/soortVan()/metKinderen()`.
Contactgegevens van klanten gaan nooit naar een klusser buiten het dashboard.

Sinds uitgave 14 en 15:

| Haak | Soort | Uitleg |
|---|---|---|
| klusmaat_klusser_bezwaar | actie | $userId: een geblokkeerde of afgekeurde klusser maakt bezwaar |
| klusmaat_beheer_email | filter | adres voor mail aan de beheerder (klusmaat-mail) |
| klusmaat_contact_onderaan | filter | html onder aan de contactpagina |

Een klusser blokkeren of afkeuren gaat altijd via `Besluit::neem($uid, $status, $grond, $uitleg, $beheerder)`, nooit rechtstreeks via `kern()->klussers`: anders krijgt hij geen reden. Cijfer en tekst van een beoordeling wijzig je nooit.
De teksten van Voorwaarden en Privacy staan in `klusmaat-regels/teksten/`. Pas je ze aan, hoog dan `Teksten::VERSIE` op. Een pagina die de beheerder zelf heeft aangepast, blijft staan.

Sinds uitgave 17:

| Haak | Soort | Uitleg |
|---|---|---|
| klusmaat_klus_gekozen | actie | $klusId, $userId: de klant koos deze klusser. Daarna volgt klusmaat_klus_gesloten met 'gekozen' |
| klusmaat_klus_heropend | actie | $klusId, $wasGekozen: de klant draaide zijn keuze terug |
| klusmaat_klus_klaar | actie | $klusId, $userId: de klusser zette zijn klus op Klaar |
| klusmaat_keuze_vast | filter | false, $klusId, $gekozen: true als terugdraaien niet meer kan (klusmaat-beoordelingen) |
| klusmaat_push_adres_geldig | filter (klusmaat-push) | $goed, $adres: alleen voor tests |

`Plugin::passend($klus)` geeft de klussers bij wie een klus past. Koos de klant iemand, dan geeft de kern zijn gegevens niet meer aan de andere klussers.
Meldingen op een toestel (klusmaat-push): het seintje is leeg. De telefoon haalt de tekst op bij `/wp-json/klusmaat-push/v1/ophalen` en bewijst zich met zijn eigen adres. Zet nooit gegevens van een klant in een melding.
