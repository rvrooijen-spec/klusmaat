<?php
declare(strict_types=1);

namespace Klusmaat\Hulp;

/**
 * De klusvragen. Sleutel = slug van de categorie in de catalogus.
 * titel en lead: kop van de pagina. woorden: zo vragen mensen erom (eigen inschatting, geen gemeten zoekvolume).
 * varianten: [zoekzinnen, kop, eerste alinea] voor een preciezere vraag. De tekst van de bezoeker zelf komt nooit op de pagina.
 */
final class Vragen
{
    public const LIJST = [
        'lekkage' => [
            'vak' => 'loodgieter', 'titel' => 'Lekkage: wat doe je nu?', 'naam' => 'Lekkage',
            'lead' => 'Eerst het water stoppen, dan pas zoeken waar het vandaan komt.',
            'woorden' => ['lekkage', 'lek', 'lekt', 'water op de vloer', 'vochtplek', 'waterschade', 'leiding lek', 'leiding gesprongen'],
            'nu' => 'Draai de hoofdkraan dicht. Komt het water bij stopcontacten of lampen, schakel dan die groep uit in de meterkast. Zet een emmer neer en haal spullen weg.',
            'uitleg' => "Water loopt vaak een heel eind voor je het ziet. Een natte plek op het plafond kan komen van een badkamer, een leiding in de vloer of van het dak. Maak meteen foto's, ook voor je verzekering.\n\nTest of er een waterleiding lekt: draai alle kranen dicht en kijk naar de watermeter. Draait hij door, dan verdwijnt er ergens water.",
            'bon' => ['Waar je het water ziet en sinds wanneer', 'Of de hoofdkraan al dicht is', 'Of het na regen erger wordt', 'Of je huurt: meld het dan ook bij je verhuurder'],
            'zelf' => 'Een losse koppeling onder de gootsteen kun je soms aandraaien. Zit het lek in een muur, vloer of plafond, laat het dan zoeken voor iemand gaat breken.',
            'varianten' => [
                'plafond' => [['lekkage plafond', 'plafond nat', 'vlek op plafond', 'water uit plafond'], 'Lekkage aan het plafond?', 'Zie je een natte of bruine plek boven je, kijk dan eerst wat erboven zit: badkamer, leiding of dak.'],
                'dak' => [['daklekkage', 'dak lekt', 'lekkage dak'], 'Lekt je dak?', 'Vang het water op en ga bij regen of wind niet zelf het dak op. Zet "dak" in je omschrijving, niet iedere klusser doet dakwerk.'],
            ],
        ],
        'kraan-en-toilet' => [
            'vak' => 'loodgieter', 'titel' => 'Kraan of toilet kapot', 'naam' => 'Kraan en toilet',
            'lead' => 'Een druppende kraan of doorlopend toilet lijkt klein, maar kost elke dag water.',
            'woorden' => ['kraan', 'toilet', 'wc', 'stortbak', 'mengkraan', 'douchekraan', 'toiletpot'],
            'nu' => 'Spuit er water uit, draai dan het stopkraantje onder de wasbak of bij het toilet dicht. Zit dat er niet, gebruik de hoofdkraan.',
            'uitleg' => "Bij een mengkraan zit de oorzaak meestal in het binnenwerk. Een toilet dat blijft lopen heeft vaak een versleten afdichting of een vlotter die niet goed staat.\n\nWeet je het merk, noteer het. Onderdelen verschillen per merk en type, en zo hoeft de loodgieter niet twee keer te komen.",
            'bon' => ['Merk of een omschrijving van de kraan of stortbak', 'Wat er precies gebeurt: druppen, lopen, niet doorspoelen', 'Of je zelf al een nieuwe kraan hebt gekocht', 'Of het stopkraantje werkt'],
            'zelf' => 'Een kraan vervangen kun je zelf als de stopkraantjes goed sluiten en de aansluitingen bereikbaar zijn. Zit alles vast of kalk je ertegen aan, stop dan op tijd.',
            'varianten' => [
                'druppelt' => [['kraan druppelt', 'lekkende kraan', 'kraan lekt', 'druppende kraan'], 'Druppelt je kraan?', 'Meestal is een onderdeel in de kraan versleten. Vervangen kan vaak zonder nieuwe kraan.'],
                'loopt' => [['wc loopt door', 'toilet loopt door', 'toilet blijft lopen', 'stortbak loopt', 'wc blijft lopen'], 'Blijft je toilet doorlopen?', 'Kijk in de stortbak of de vlotter vrij beweegt en of de afdichting onderin goed sluit.'],
                'vervangen' => [['kraan vervangen', 'nieuwe kraan', 'toilet vervangen', 'nieuw toilet', 'wc plaatsen'], 'Nieuwe kraan of nieuw toilet laten plaatsen', 'Zeg of je het onderdeel zelf koopt en of de oude mee moet.'],
            ],
        ],
        'afvoer-ontstoppen' => [
            'vak' => 'loodgieter', 'titel' => 'Afvoer verstopt', 'naam' => 'Afvoer ontstoppen',
            'lead' => 'Loopt het water niet weg? Kijk eerst of het om één afvoer gaat of om alle.',
            'woorden' => ['afvoer', 'verstopt', 'verstopping', 'ontstoppen', 'riool', 'water loopt niet weg', 'stinkt uit de afvoer'],
            'nu' => 'Komt er vuil water omhoog, gebruik dan geen kraan, douche of toilet meer tot het verholpen is.',
            'uitleg' => "Eén trage afvoer zit meestal dicht vlak bij het putje of in de zwanenhals. Borrelen en stinken meerdere afvoeren tegelijk, dan zit de prop verder in de leiding of het riool.\n\nGiet geen chemische ontstopper in een afvoer die helemaal dicht zit. Het blijft staan en is gevaarlijk voor wie daarna aan de leiding werkt.",
            'bon' => ['Welke afvoer: gootsteen, douche, toilet of buiten', 'Of er meer afvoeren traag zijn', 'Wat je al hebt geprobeerd, ook welke middelen', 'Hoe oud het huis ongeveer is'],
            'zelf' => 'De zwanenhals schoonmaken en een plopper gebruiken kun je zelf. Voor een verstopte hoofdleiding is een veer of spuit nodig.',
            'varianten' => [
                'gootsteen' => [['gootsteen verstopt', 'wasbak verstopt', 'keuken afvoer'], 'Gootsteen verstopt?', 'Vet en etensresten hopen zich op in de zwanenhals. Zet er een bak onder en draai hem los.'],
                'toilet' => [['wc verstopt', 'toilet verstopt'], 'Toilet verstopt?', 'Spoel niet nog een keer als het water hoog staat. Probeer eerst een plopper.'],
                'douche' => [['douche verstopt', 'doucheputje', 'bad loopt niet leeg', 'douche loopt niet weg'], 'Loopt je douche niet weg?', 'Vaak zijn haren en zeepresten in het putje de oorzaak. Haal het rooster en het zeefje eruit.'],
            ],
        ],
        'verwarming' => [
            'vak' => 'loodgieter', 'titel' => 'Verwarming doet het niet', 'naam' => 'Verwarming',
            'lead' => 'Kijk eerst of het één radiator is of het hele huis.',
            'woorden' => ['verwarming', 'radiator', 'cv', 'ketel', 'geen warm water', 'thermostaat', 'vloerverwarming'],
            'nu' => 'Ruik je gas: geen vlam of schakelaar gebruiken, naar buiten en bel 0800-9009. Hoofdpijn of duizelig bij de ketel: naar buiten en bel 112.',
            'uitleg' => "Werk aan een cv-ketel op gas mag alleen door een bedrijf met CO-certificaat. Vraag daar altijd naar voor iemand de ketel openmaakt.\n\nRadiatoren ontluchten, water bijvullen volgens de handleiding en de batterijen van de thermostaat vervangen mag je zelf.",
            'bon' => ['Merk en type ketel, en de foutcode als die er is', 'Welke radiatoren koud blijven', 'De waterdruk op de meter', 'Wanneer de laatste onderhoudsbeurt was'],
            'zelf' => 'Ontluchten en bijvullen kun je zelf. Alles aan de ketel en de gasleiding laat je aan een gecertificeerd bedrijf.',
            'varianten' => [
                'koud' => [['radiator koud', 'radiator wordt niet warm', 'verwarming niet warm', 'radiator ontluchten', 'radiator tikt'], 'Radiator blijft koud?', 'Vaak zit er lucht in. Ontlucht de radiator en controleer daarna de waterdruk.'],
                'storing' => [['cv storing', 'ketel storing', 'foutcode', 'geen warm water'], 'Storing aan de cv-ketel?', 'Noteer de foutcode op het display en kijk wat de handleiding erover zegt. Herstart hooguit één keer.'],
            ],
        ],
        'binnen-schilderen' => [
            'vak' => 'schilder', 'titel' => 'Binnen laten schilderen', 'naam' => 'Binnen schilderen',
            'lead' => 'Muren, plafonds, deuren en kozijnen: zeg wat wel en niet mee moet.',
            'woorden' => ['schilderen', 'schilder', 'muur verven', 'verven', 'plafond witten', 'sausen', 'deuren lakken', 'kozijnen schilderen'],
            'uitleg' => "De prijs hangt vooral af van de ondergrond. Een gladde witte muur overschilderen is iets anders dan eerst behang verwijderen, gaten vullen en gronden.\n\nSpreek af wie de verf koopt, wie de meubels verplaatst en hoeveel lagen erop gaan. Dan vergelijk je klussers eerlijk.",
            'bon' => ['Aantal kamers en ongeveer de vierkante meters', 'Muren, plafond, deuren of kozijnen', 'Huidige ondergrond en kleur', 'Of de ruimte leeg is'],
            'zelf' => 'Een slaapkamer sausen kun je in een weekend zelf. Trapgaten, hoge plafonds en strak lakwerk zijn lastiger.',
            'varianten' => [
                'plafond' => [['plafond witten', 'plafond schilderen', 'plafond sausen'], 'Plafond laten witten', 'Vlekken van roet of lekkage hebben eerst een isolerende grondlaag nodig, anders komen ze terug.'],
                'lakwerk' => [['deuren lakken', 'kozijnen schilderen', 'trap schilderen', 'trap verven', 'lakwerk'], 'Deuren, kozijnen of trap laten lakken', 'Goed schuren en ontvetten bepaalt of de lak blijft zitten. Zet het aantal deuren en kozijnen op je bon.'],
            ],
        ],
        'buiten-schilderen' => [
            'vak' => 'schilder', 'titel' => 'Buiten laten schilderen', 'naam' => 'Buiten schilderen',
            'lead' => 'Buitenschilderwerk vraagt droog weer. Plan op tijd.',
            'woorden' => ['buiten schilderen', 'buitenschilderwerk', 'gevel schilderen', 'gevel verven', 'boeidelen', 'dakgoot schilderen', 'houtrot'],
            'uitleg' => "Schilderen kan als het droog is en niet te koud, meestal van het voorjaar tot in de vroege herfst. Druk zijn de schilders vooral in de zomer.\n\nBladderende verf en zacht hout wachten niet: vocht trekt er verder in en dan wordt herstel duurder.",
            'bon' => ['Welke delen: kozijnen, deuren, boeidelen, gevel', 'Hoogte en of er een steiger kan staan', 'Zichtbare schade of houtrot', 'Wanneer het klaar moet zijn'],
            'zelf' => 'Een schutting of lage deur kun je zelf. Werk op hoogte laat je beter over aan iemand met de juiste steiger.',
            'varianten' => [
                'houtrot' => [['houtrot', 'rot kozijn', 'kozijn rot'], 'Houtrot in je kozijn?', 'Druk met een schroevendraaier in het hout. Is het zacht, dan moet het eerst hersteld worden voor er verf op kan.'],
            ],
        ],
        'behangen' => [
            'vak' => 'schilder', 'titel' => 'Behang laten plakken of verwijderen', 'naam' => 'Behangen',
            'lead' => 'Zeg of het oude behang eraf is. Dat scheelt veel werk.',
            'woorden' => ['behang', 'behangen', 'behanger', 'vliesbehang', 'fotobehang', 'glasvezelbehang', 'behang verwijderen'],
            'uitleg' => "Vliesbehang plak je met lijm op de muur en is later droog te verwijderen. Papierbehang werkt anders en vraagt meer handigheid.\n\nKoop je zelf behang, kies dan rollen met hetzelfde productienummer en reken op snijverlies bij een patroon.",
            'bon' => ['Aantal wanden en de hoogte', 'Soort behang', 'Of oud behang verwijderd moet worden', 'Of de muur glad is'],
            'zelf' => 'Eén rechte wand met vliesbehang is goed zelf te doen. Schuine wanden en patronen kosten oefening.',
            'varianten' => [
                'eraf' => [['behang verwijderen', 'behang afstomen', 'behang eraf'], 'Oud behang laten verwijderen', 'Meerdere lagen en geverfd behang gaan er het moeilijkst af. Zeg of je weet wat eronder zit.'],
            ],
        ],
        'plamuren-en-stucwerk' => [
            'vak' => 'schilder', 'titel' => 'Muren gladmaken: plamuur en stucwerk', 'naam' => 'Plamuren en stucwerk',
            'lead' => 'Gaatjes vullen is iets anders dan een hele wand stucen.',
            'woorden' => ['stucen', 'stucwerk', 'stukadoor', 'plamuren', 'muur glad', 'scheur in de muur', 'gat in de muur', 'spachtelputz'],
            'uitleg' => "Vraag om het gewenste resultaat: klaar voor behang of klaar om te sausen. Dat laatste moet gladder en kost meer tijd.\n\nHuizen van vóór 1994 kunnen asbest bevatten. Twijfel je over oude platen of lagen, laat ze eerst onderzoeken en ga niet schuren of breken.",
            'bon' => ['Aantal wanden of vierkante meters', 'Glad voor verf of klaar voor behang', 'Wat er nu op de muur zit', 'Of de ruimte bewoond is'],
            'zelf' => 'Kleine gaten en naden kun je zelf vullen. Een hele wand strak krijgen is vakwerk.',
            'varianten' => [
                'scheur' => [['scheur in de muur', 'scheur plafond', 'gat in de muur', 'gat in muur'], 'Scheur of gat in de muur?', 'Wordt een scheur breder of loopt hij door het metselwerk, laat dan eerst naar de oorzaak kijken.'],
            ],
        ],
        'snoeien-en-hagen' => [
            'vak' => 'tuinman', 'titel' => 'Heg of boom laten snoeien', 'naam' => 'Snoeien en hagen',
            'lead' => 'Zeg hoe hoog en hoe lang, en of het afval mee moet.',
            'woorden' => ['snoeien', 'heg', 'haag', 'coniferen', 'boom snoeien', 'boom kappen', 'struiken'],
            'uitleg' => "Van ongeveer maart tot half juli broeden vogels. Zit er een nest in de haag, dan moet snoeien wachten.\n\nVoor het kappen van een boom kan een vergunning nodig zijn. Kijk eerst bij de gemeente, zeker bij een dikke of oude boom.",
            'bon' => ['Lengte en hoogte van de haag', 'Aantal en grootte van bomen of struiken', 'Of het snoeiafval mee moet', 'Of er een achterom is'],
            'zelf' => 'Een lage haag knip je zelf. Hoge takken en bomen bij het huis laat je doen.',
            'varianten' => [
                'haag' => [['heg snoeien', 'haag knippen', 'heg knippen', 'coniferen snoeien'], 'Heg laten knippen', 'Eén of twee keer per jaar houdt een haag dicht. Zet de lengte en hoogte op je bon.'],
                'boom' => [['boom kappen', 'boom verwijderen', 'boom snoeien', 'stronk verwijderen'], 'Boom snoeien of weghalen', 'Zet de hoogte erbij en wat eronder staat: schuur, schutting of kabels.'],
            ],
        ],
        'bestraten' => [
            'vak' => 'tuinman', 'titel' => 'Terras of pad laten bestraten', 'naam' => 'Bestraten',
            'lead' => 'De ondergrond bepaalt of je tegels over een paar jaar nog vlak liggen.',
            'woorden' => ['bestraten', 'bestrating', 'terras', 'tegels leggen', 'oprit', 'klinkers', 'stratenmaker', 'verzakte tegels'],
            'uitleg' => "Vraag hoe de ondergrond wordt gemaakt: verdichten, een laag zand en water dat van het huis wegloopt.\n\nMinder tegels en wat groen ertussen helpt bij zware buien, omdat het water de grond in kan.",
            'bon' => ['Oppervlakte in vierkante meters', 'Wat er nu ligt en of het weg moet', 'Of je de tegels al hebt', 'Breedte van de doorgang naar de tuin'],
            'zelf' => 'Een klein pad kun je zelf leggen. Een oprit waar een auto op staat vraagt een stevige fundering.',
            'varianten' => [
                'verzakt' => [['verzakte tegels', 'tegels verzakt', 'terras verzakt', 'oprit verzakt'], 'Verzakte tegels of oprit?', 'Meestal kunnen de stenen eruit, de ondergrond bijgevuld en alles terug.'],
            ],
        ],
        'gras-en-onderhoud' => [
            'vak' => 'tuinman', 'titel' => 'Tuinonderhoud en gras', 'naam' => 'Gras en onderhoud',
            'lead' => 'Eenmalig opknappen of elke maand iemand: zeg wat je zoekt.',
            'woorden' => ['tuin', 'tuinman', 'gras', 'gazon', 'maaien', 'onkruid', 'tuinonderhoud', 'bladeren', 'graszoden'],
            'uitleg' => "Bij een verwilderde tuin is de eerste beurt het meeste werk. Daarna is bijhouden een stuk goedkoper.\n\nSpreek af wat blijft staan. Wat voor jou een plant is, kan voor een ander onkruid lijken.",
            'bon' => ['Grootte van de tuin', 'Eenmalig of terugkerend', 'Of groenafval mee moet', 'Of er een achterom en stroom is'],
            'zelf' => 'Maaien en wieden kun je zelf. Een nieuw gazon leggen vraagt goed egaliseren.',
            'varianten' => [
                'verwilderd' => [['tuin opknappen', 'verwilderde tuin', 'tuin leeghalen', 'tuin winterklaar'], 'Tuin laten opknappen', 'Stuur bij het eerste contact een paar foto\'s. Dan weet de klusser hoeveel afval er komt.'],
                'gazon' => [['gras maaien', 'nieuw gazon', 'graszoden leggen'], 'Gras laten maaien of leggen', 'Zet de oppervlakte op je bon en of er nu al gras ligt.'],
            ],
        ],
        'schutting-en-tuinhuis' => [
            'vak' => 'tuinman', 'titel' => 'Schutting of tuinhuis laten plaatsen', 'naam' => 'Schutting en tuinhuis',
            'lead' => 'Overleg met de buren voor er een paal de grond in gaat.',
            'woorden' => ['schutting', 'tuinhuis', 'schuur', 'overkapping', 'tuinpoort', 'hek', 'schutting omgewaaid'],
            'uitleg' => "Achter in de tuin mag een schutting meestal tot 2 meter zonder vergunning, aan de voorkant tot 1 meter. Controleer jouw situatie in het Omgevingsloket.\n\nKies palen die bij de wind en de grond passen. Beton gaat langer mee dan hout in natte grond.",
            'bon' => ['Lengte en hoogte', 'Materiaal: hout, composiet of beton', 'Of de oude schutting weg moet', 'Of je het materiaal al hebt'],
            'zelf' => 'Een paar schermen plaatsen kun je met zijn tweeën. Een tuinhuis op fundering is meer werk.',
            'varianten' => [
                'storm' => [['schutting omgewaaid', 'schutting kapot', 'storm schade schutting'], 'Schutting omgewaaid?', 'Zet losse delen plat zodat niemand zich bezeert, maak foto\'s en meld het bij je verzekering.'],
                'tuinhuis' => [['tuinhuis plaatsen', 'schuur bouwen', 'overkapping plaatsen'], 'Tuinhuis of overkapping laten plaatsen', 'Zet de maten erbij en of er al een vlakke vloer ligt.'],
            ],
        ],
        'lampen-en-stopcontacten' => [
            'vak' => 'elektricien', 'titel' => 'Lamp of stopcontact laten plaatsen', 'naam' => 'Lampen en stopcontacten',
            'lead' => 'Zeg hoeveel punten en of de bedrading in de muur moet.',
            'woorden' => ['lamp', 'lamp ophangen', 'stopcontact', 'schakelaar', 'verlichting', 'spotjes', 'dimmer', 'buitenlamp'],
            'nu' => 'Is een stopcontact warm, zwart of ruikt het: gebruik het niet en zet de groep uit.',
            'uitleg' => "Werk in de badkamer, keuken en buiten heeft strengere eisen door water. Laat dat doen.\n\nEen extra stopcontact kan vaak vanaf een bestaand punt, maar niet als die groep al vol zit.",
            'bon' => ['Aantal lampen, schakelaars of stopcontacten', 'In welke ruimte', 'Inbouw of opbouw', 'Of je de materialen al hebt'],
            'zelf' => 'Een lamp ophangen kun je zelf met de groep uit en na controle met een spanningstester. Bij twijfel niet doen.',
            'varianten' => [
                'spots' => [['spotjes', 'inbouwspots', 'spots plaatsen'], 'Inbouwspots laten plaatsen', 'Er moet genoeg ruimte boven het plafond zijn. Zet het soort plafond op je bon.'],
                'stopcontact' => [['extra stopcontact', 'stopcontact plaatsen', 'stopcontact bijmaken', 'stopcontact kapot'], 'Stopcontact bijmaken of vervangen', 'Zeg hoeveel erbij moeten en waar de dichtstbijzijnde bestaande zit.'],
            ],
        ],
        'groepenkast' => [
            'vak' => 'elektricien', 'titel' => 'Groepenkast vervangen of uitbreiden', 'naam' => 'Groepenkast',
            'lead' => 'Inductie, laadpaal of zonnepanelen vragen vaak om een zwaardere of nieuwe kast.',
            'woorden' => ['groepenkast', 'meterkast', 'extra groep', 'inductie aansluiten', 'krachtstroom', 'laadpaal', 'aardlekschakelaar'],
            'uitleg' => "Dit is geen zelfklus. Een fout in de groepenkast kan brand of een schok geven.\n\nHeb je voor je plannen een zwaardere hoofdaansluiting nodig, dan vraag je die aan bij de netbeheerder. Dat kan lang duren, dus begin op tijd.",
            'bon' => ['Foto of omschrijving van de huidige kast', 'Aantal groepen nu', 'Wat erbij komt', 'Of je huurt of in een appartement woont'],
            'zelf' => 'Niet zelf doen. Laat een vakman de kast openmaken.',
            'varianten' => [
                'inductie' => [['inductie aansluiten', 'inductie groep', 'perilex', 'kookplaat aansluiten'], 'Inductiekookplaat laten aansluiten', 'Kijk in de handleiding welke aansluiting de plaat nodig heeft en zet dat op je bon.'],
                'laadpaal' => [['laadpaal', 'wallbox', 'auto opladen'], 'Laadpaal laten aansluiten', 'Zet erbij waar de auto staat en hoe ver dat van de meterkast is.'],
            ],
        ],
        'storing-zoeken' => [
            'vak' => 'elektricien', 'titel' => 'Stroomstoring in huis', 'naam' => 'Storing zoeken',
            'lead' => 'Kijk eerst of de buren wel stroom hebben.',
            'woorden' => ['storing', 'stroomstoring', 'stroom uit', 'geen stroom', 'aardlek slaat uit', 'stop slaat door', 'stoppen slaan door', 'stop eruit', 'kortsluiting'],
            'nu' => 'Brandlucht of rook uit de meterkast: hoofdschakelaar uit als dat veilig kan, naar buiten en bel 112.',
            'uitleg' => "Zitten de buren ook zonder stroom, bel dan 0800-9009. Alleen bij jou? Haal alle stekkers uit de groep, zet de schakelaar terug en sluit de apparaten één voor één aan.\n\nSlaat de groep weer uit zonder iets ingeplugd, stop dan met proberen.",
            'bon' => ['Welke ruimtes geen stroom hebben', 'Welke schakelaar omlaag staat', 'Wat er aanstond', 'Of het vaker gebeurt'],
            'zelf' => 'Een kapot apparaat opsporen kun je zelf. Een fout in de leidingen niet.',
            'varianten' => [
                'aardlek' => [['aardlek slaat uit', 'aardlekschakelaar', 'aardlek'], 'Aardlekschakelaar slaat uit?', 'Vaak is één apparaat de oorzaak, bijvoorbeeld iets met een verwarmingselement of iets buiten.'],
            ],
        ],
        'meubels-in-elkaar-zetten' => [
            'vak' => 'monteur', 'titel' => 'Meubels in elkaar laten zetten', 'naam' => 'Meubels in elkaar zetten',
            'lead' => 'Zet merk en aantal pakketten op je bon, dan weet de monteur hoeveel tijd het kost.',
            'woorden' => ['meubels', 'kast in elkaar zetten', 'bed monteren', 'ikea', 'montage', 'monteren', 'bureau', 'kledingkast'],
            'uitleg' => "Controleer de pakketten voor de afspraak. Een ontbrekend onderdeel betekent een tweede bezoek.\n\nHoge kasten horen aan de muur vast, zeker met kinderen in huis.",
            'bon' => ['Merk en soort meubel', 'Aantal pakketten', 'Verdieping en trap', 'Of de verpakking mee moet'],
            'zelf' => 'Een lage kast kun je zelf. Schuifdeurkasten tot het plafond doe je niet alleen.',
            'varianten' => [
                'kast' => [['kast in elkaar zetten', 'kledingkast monteren', 'pax', 'schuifdeurkast'], 'Kast in elkaar laten zetten', 'Meet de hoogte van de kamer. Sommige kasten moet je liggend bouwen en daarna kantelen.'],
            ],
        ],
        'keuken-en-kasten' => [
            'vak' => 'monteur', 'titel' => 'Keuken of kast laten monteren', 'naam' => 'Keuken en kasten',
            'lead' => 'Plaatsen is één klus. Water, gas en stroom aansluiten is vaak een tweede.',
            'woorden' => ['keuken', 'keuken plaatsen', 'keukenmontage', 'aanrechtblad', 'inbouwkast', 'keukenkastje', 'vaatwasser'],
            'uitleg' => "Zet vooraf op een tekening waar kraan, afvoer, kookplaat en stopcontacten komen.\n\nGas aansluiten en nieuwe groepen horen bij een gecertificeerd vakman. Vraag wat de monteur zelf doet.",
            'bon' => ['Nieuwe keuken of aanpassing', 'Of leidingen verplaatst moeten worden', 'Of de oude keuken weg moet', 'Wanneer alles geleverd wordt'],
            'zelf' => 'Deurtjes, grepen en scharnieren kun je zelf. Een werkblad uitzagen is snel een dure fout.',
            'varianten' => [
                'vaatwasser' => [['vaatwasser aansluiten', 'vaatwasser inbouwen', 'vaatwasser plaatsen'], 'Vaatwasser laten aansluiten', 'Kijk of er al een aansluiting voor water, afvoer en stroom is.'],
                'deurtje' => [['keukenkastje', 'scharnier', 'deurtje hangt scheef', 'lade kapot'], 'Keukendeurtje of la kapot?', 'Vaak is alleen een scharnier of geleider aan vervanging toe. Zet het merk erbij.'],
            ],
        ],
        'planken-en-tv-ophangen' => [
            'vak' => 'monteur', 'titel' => 'Tv, planken en spiegels ophangen', 'naam' => 'Planken en tv ophangen',
            'lead' => 'Het soort muur bepaalt de pluggen en schroeven.',
            'woorden' => ['ophangen', 'plank', 'tv ophangen', 'spiegel', 'schilderij', 'gordijnrail', 'boren', 'tv beugel'],
            'uitleg' => "Klop op de muur: hol klinkt als gipsplaat, dof als steen of beton. Zwaar in gips vraagt speciale pluggen of een achterliggende regel.\n\nBoor niet recht boven of onder een stopcontact of schakelaar, daar lopen vaak leidingen.",
            'bon' => ['Wat er moet hangen en het gewicht', 'Soort muur', 'Of kabels uit het zicht moeten', 'Of je de beugel al hebt'],
            'zelf' => 'Een lichte plank kun je zelf. Een grote tv aan een holle wand laat je beter doen.',
            'varianten' => [
                'tv' => [['tv ophangen', 'tv aan de muur', 'tv beugel'], 'Tv aan de muur laten hangen', 'Zet de maat en het gewicht van de tv op je bon, en of er een draaibare beugel moet komen.'],
                'gordijn' => [['gordijnrail', 'gordijnen ophangen', 'rolgordijn'], 'Gordijnrail of rolgordijn laten ophangen', 'Meet de breedte en zeg of het in het plafond of aan de muur moet.'],
            ],
        ],
    ];
}
