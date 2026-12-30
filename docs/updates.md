# Updates van de WordPress-site

De plugin Klusmaat Updates haalt nieuwe versies zelf op. De site vraagt; niemand hoeft op de site in te loggen en er is geen sleutel.

## Een versie uitbrengen

1. Wijzig de code en verhoog het versienummer van elk onderdeel dat verandert.
2. Draai `tests/run.php`, `tests/site/keten.py` en bij wijzigingen aan de updater ook `tests/site/updates.py` op een testsite. Nooit op de echte site.
3. Leg vast en push naar `wordpress-kern`.
4. `python3 wordpress/tools/uitgave.py "Titel" -n "Wat er anders is, in gewone taal"`. De beheerder leest titel en punten in Telegram.
5. Open `<site>/wp-json/klusmaat/v1/updates/seintje`. De site kijkt dan meteen. Het antwoord noemt het nummer dat er nu op staat; open het een paar minuten later nog eens. Zonder seintje kijkt de site elk uur, zodra er een bezoeker is. GitHub kan een nieuwe lijst tot 5 minuten vasthouden.

Een gewone commit komt nooit op de site. Alleen de tak `uitgave` telt.

## Hoe het werkt

- `uitgave.json` op de tak `uitgave` noemt een nummer, een vaste commit en van elk bestand het sha256-controlegetal.
- De site haalt alleen gewijzigde bestanden op en weigert elk bestand dat niet klopt. Paden zijn beperkt tot `klusmaat-*` in plugins en themes van deze WordPress. Andere mappen op de hosting blijven ongemoeid.
- De nieuwe mappen worden eerst compleet klaargezet en dan verwisseld.
- Voor en na de wissel bezoekt de site haar eigen pagina's en het beheer. Bij achteruitgang komt alles terug en wordt die uitgave overgeslagen.
- Tijdens de wissel staat er een vangnet in `mu-plugins`. Stopt de server het proces, dan zet het vangnet bij een bezoek na 4 minuten de vorige versie terug.
- Nieuwe onderdelen gaan vanzelf aan, behalve Besloten en Vindbaar. Wat de beheerder verwijdert, komt niet terug.

## Inloggen zonder wachtwoord (voor Claude)

1. Open `<site>/wp-login.php?action=klusmaat_toegang` in de browser en lees het kenmerk.
2. `python3 wordpress/tools/toegang.py <kenmerk>`.
3. Wacht ongeveer 5 minuten (GitHub houdt het oude bestand zolang vast) en druk in dezelfde browser op "Kijk of het is goedgekeurd".

Keur alleen een kenmerk goed uit je eigen browser, nooit een dat iemand toestuurt. De sessie duurt 8 uur. Het account `claude` heeft geen bruikbaar wachtwoord en de rechten van een beheerder, behalve: beheerders wijzigen of maken, zijn eigen toegang regelen en code bewerken in WordPress (dat gaat via GitHub). De beheerder krijgt bij elke inlog bericht en kan de toegang uitzetten bij Klusmaat > Updates. Test: `tests/site/toegang.py`.

## Vaste regels

- **De database gaat niet mee terug.** Wijzig tabellen dus alleen toevoegend: de vorige versie moet met de nieuwe tabellen kunnen werken. Iets weghalen kan pas een uitgave later.
- Elke plugin en het thema houden de regel `Update URI`. Anders kan een vreemde plugin met dezelfde naam op wordpress.org hem overschrijven.
- Een plugin kan de controle uitbreiden met het filter `klusmaat_updates_controle` (teksten van problemen).
- Verhuist de code: `define('KLUSMAAT_UPDATES_BRON', 'https://.../');` in wp-config.php, met daar `uitgave.json` en `<commit>/plugins|themes/...`.
- Verandert de vorm van de lijst, verhoog dan `formaat` pas als de site al een updater heeft die hem kent.

## Risico

Wie in dit GitHub-account kan schrijven, kan code op de site zetten. Houd inloggen in twee stappen aan. Een handtekening op de uitgave is bewust weggelaten: er is geen vaste, veilige plek voor de sleutel buiten GitHub, en dan voegt hij niets toe.

## De kant van de klusser bekijken (proefklusser)

Een beheerder (ook Claude, na inloggen zonder wachtwoord) start hem bij Klusmaat > Proefklusser. Er is geen extra wachtwoord, link of sleutel.

- Hij blijft ingelogd als beheerder. Alleen op de gewone site kijkt hij mee als proefklusser. Stoppen kan in de zwarte balk bovenaan.
- De kern houdt proef en echt uit elkaar met de kolom `proef` bij klussen en klussers. De proefklusser ziet en krijgt nooit een echte klus, en andersom.
- Geen mail, geen Telegram, niet in de cijfers, niet op vak- en plaatspagina's.
- Test: `wordpress/tests/site/proef.py` en `wordpress/tests/ProefTest.php`.
