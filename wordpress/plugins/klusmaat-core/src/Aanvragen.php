<?php
declare(strict_types=1);

namespace Klusmaat\Core;

/**
 * Klus-aanvragen. Twee regels staan hier centraal:
 * 1. De persoonlijke link van de klant bestaat alleen als hash in de database.
 * 2. Gegevens van de klant komen pas uit de database als de klusser de klus heeft opgepakt.
 */
final class Aanvragen
{
    /** Velden die elke goedgekeurde klusser mag zien. */
    private const OPENBAAR = 'id, klustype_id, plaats_id, omschrijving, gewenst_moment, status, max_klussers, opgepakt_aantal, aangemaakt_op, gekozen_id, proef';
    /** Wat een klusser zelf bijhoudt over een klus die hij oppakte. */
    public const STANDEN = ['gebeld', 'afspraak', 'klaar', 'niet'];
    /** De klusser gaf de klus terug. Hij telt dan niet meer mee en ziet de gegevens van de klant niet meer. */
    public const TERUG = 'terug';
    /** Velden die pas na het oppakken zichtbaar zijn. */
    private const CONTACT = 'naam, email, telefoon, telefoon_vast, adres, postcode, bel_momenten';

    public function __construct(
        private Database $db,
        private Config $config,
        private Logboek $logboek,
        private ?Catalogus $catalogus = null,
    ) {
    }

    /**
     * Plaatst een klus. Geeft het id en de persoonlijke link-sleutel terug. Die sleutel
     * wordt nergens bewaard en is daarna niet meer op te vragen.
     * Een eigen $token (minstens 32 geheime bytes) zorgt dat dezelfde klus nooit twee keer in de lijst komt: de database neemt hem maar één keer aan.
     *
     * @param array<string,mixed> $invoer
     * @return array{id:int, token:string}
     */
    public function plaats(array $invoer, ?string $token = null, bool $proef = false): array
    {
        $schoon = $this->valideer($invoer);
        if ($token === null || preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        }
        $id = $this->db->insert(
            'INSERT INTO ' . $this->db->tabel('aanvragen') . ' (token_hash, klustype_id, plaats_id, omschrijving, gewenst_moment, naam, email, telefoon, telefoon_vast, adres, postcode, bel_momenten, status, max_klussers, opgepakt_aantal, aangemaakt_op, proef) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)',
            [
                self::hashToken($token), $schoon['klustype_id'], $schoon['plaats_id'], $schoon['omschrijving'], $schoon['gewenst_moment'],
                $schoon['naam'], $schoon['email'], $schoon['telefoon'], $schoon['telefoon_vast'], $schoon['adres'], $schoon['postcode'], $schoon['bel_momenten'],
                'open', $schoon['max_klussers'], gmdate('Y-m-d H:i:s'), $proef ? 1 : 0,
            ]
        );
        $this->logboek->schrijf('klant', 0, 'klus_geplaatst', 'aanvraag', $id, ['plaats_id' => $schoon['plaats_id'], 'klustype_id' => $schoon['klustype_id']]);
        return ['id' => $id, 'token' => $token];
    }

    /** Controleert de invoer zonder iets op te slaan. @param array<string,mixed> $invoer @return array<string,string> fouten per veld */
    public function fouten(array $invoer): array
    {
        try {
            $this->valideer($invoer);
            return [];
        } catch (KlusmaatFout $f) {
            return array_map('strval', $f->velden);
        }
    }

    /** De klusser heeft deze klus opgepakt en mag dus zien wat erbij hoort. */
    public function heeftOpgepakt(int $aanvraagId, int $userId): bool
    {
        $status = $this->db->fetchValue('SELECT status FROM ' . $this->db->tabel('klussers') . ' WHERE user_id = ?', [$userId]);
        return $status === 'goedgekeurd' && $this->isOpgepakt($aanvraagId, $userId) && !$this->isAfgevallen($aanvraagId, $userId);
    }

    /** De klant koos een andere klusser. Dan ziet deze klusser de gegevens van de klant niet meer. */
    private function isAfgevallen(int $aanvraagId, int $userId): bool
    {
        return !in_array((int) $this->db->fetchValue('SELECT gekozen_id FROM ' . $this->db->tabel('aanvragen') . ' WHERE id = ?', [$aanvraagId]), [0, $userId], true);
    }

    /** Wie de klant kan beoordelen: de klusser die hij koos, of anders iedereen die de klus oppakte. @return list<int> */
    public function teBeoordelen(int $aanvraagId): array
    {
        $gekozen = (int) $this->db->fetchValue('SELECT gekozen_id FROM ' . $this->db->tabel('aanvragen') . ' WHERE id = ?', [$aanvraagId]);
        return $gekozen > 0 ? [$gekozen] : $this->klussersVan($aanvraagId);
    }

    /** De klant kiest wie zijn klus doet. De klus sluit dan. Geeft het nummer van de klus, of 0 als het niet meer kan. */
    public function kies(string $token, int $klusserId): int
    {
        return (int) $this->db->transactional(function () use ($token, $klusserId): int {
            $id = (int) $this->db->fetchValue('SELECT id FROM ' . $this->db->tabel('aanvragen') . ' WHERE token_hash = ?', [self::hashToken($token)]);
            if ($id === 0) {
                throw new KlusmaatFout(KlusmaatFout::NIET_GEVONDEN, 'Deze klus is niet gevonden.');
            }
            if (!$this->isOpgepakt($id, $klusserId)) {
                throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Deze klusser heeft je klus niet opgepakt.');
            }
            $goed = $this->db->execute('UPDATE ' . $this->db->tabel('aanvragen') . " SET status = 'gesloten', gesloten_op = ?, gekozen_id = ? WHERE id = ? AND status = 'open'", [gmdate('Y-m-d H:i:s'), $klusserId, $id]) === 1;
            if ($goed) {
                $this->logboek->schrijf('klant', 0, 'klusser_gekozen', 'aanvraag', $id, ['klusser' => $klusserId]);
            }
            return $goed ? $id : 0;
        });
    }

    /** Kan de klant deze klus zelf weer openen? Niet als het beheer hem sloot of als zijn gegevens al gewist zijn. */
    public function magHeropen(int $aanvraagId): bool
    {
        $k = $this->db->fetchRow('SELECT status, gekozen_id, geanonimiseerd_op FROM ' . $this->db->tabel('aanvragen') . ' WHERE id = ?', [$aanvraagId]);
        if ($k === null || $k['status'] !== 'gesloten' || $k['geanonimiseerd_op'] !== null) {
            return false;
        }
        return (int) $k['gekozen_id'] > 0 || in_array($this->db->fetchValue('SELECT actor_type FROM ' . $this->db->tabel('logboek') . " WHERE object_type = 'aanvraag' AND object_id = ? AND actie = 'klus_gesloten' ORDER BY id DESC LIMIT 1", [$aanvraagId]), ['klant', 'systeem'], true);
    }

    /** De gekozen klusser valt toch af, of de klant sloot te vroeg. De klus gaat weer open voor iedereen. Geeft het nummer van de klus en wie er gekozen was. @return array{0:int,1:int} */
    public function heropen(string $token): array
    {
        return $this->db->transactional(function () use ($token): array {
            $k = $this->db->fetchRow('SELECT id, gekozen_id FROM ' . $this->db->tabel('aanvragen') . ' WHERE token_hash = ?', [self::hashToken($token)]);
            if ($k === null || !$this->magHeropen((int) $k['id'])) {
                throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Deze klus kan niet weer open.');
            }
            $this->db->execute('UPDATE ' . $this->db->tabel('aanvragen') . " SET status = 'open', gesloten_op = NULL, gekozen_id = 0, verlengd_op = ?, vraag_op = NULL WHERE id = ?", [gmdate('Y-m-d H:i:s'), (int) $k['id']]);
            $this->logboek->schrijf('klant', 0, 'klus_heropend', 'aanvraag', (int) $k['id'], ['klusser' => (int) $k['gekozen_id']]);
            return [(int) $k['id'], (int) $k['gekozen_id']];
        });
    }

    /** De klusser houdt bij hoe het met zijn klus staat. Een datum hoort alleen bij een afspraak. */
    public function zetStand(int $aanvraagId, int $userId, string $stand, string $datum = ''): void
    {
        if (!$this->heeftOpgepakt($aanvraagId, $userId) || ($stand !== '' && !in_array($stand, self::STANDEN, true))) {
            throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Dit kan niet bij deze klus.');
        }
        if ($stand === 'afspraak' && $datum !== '' && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
            throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Vul een geldige datum in.');
        }
        $this->db->execute('UPDATE ' . $this->db->tabel('ontgrendelingen') . ' SET stand = ?, stand_op = ?, afspraak_op = ? WHERE aanvraag_id = ? AND user_id = ?', [$stand, gmdate('Y-m-d H:i:s'), $stand === 'afspraak' && $datum !== '' ? $datum : null, $aanvraagId, $userId]);
        $this->logboek->schrijf('klusser', $userId, 'klus_stand', 'aanvraag', $aanvraagId, ['stand' => $stand === '' ? 'leeg' : $stand]);
    }

    /** @return list<int> Klussers die deze klus hebben opgepakt, in volgorde. */
    public function klussersVan(int $aanvraagId): array
    {
        return array_map(static fn (array $r): int => (int) $r['user_id'], $this->db->fetchAll('SELECT user_id FROM ' . $this->db->tabel('ontgrendelingen') . ' WHERE aanvraag_id = ? AND stand <> ? ORDER BY id', [$aanvraagId, self::TERUG]));
    }

    /**
     * Wat de klant ziet via zijn link. Null bij een onbekende link.
     *
     * @return array<string,mixed>|null
     */
    public function voorKlant(string $token): ?array
    {
        $rij = $this->db->fetchRow(
            'SELECT ' . self::OPENBAAR . ', ' . self::CONTACT . ', gesloten_op, geanonimiseerd_op, verlengd_op, vraag_op FROM ' . $this->db->tabel('aanvragen') . ' WHERE token_hash = ?',
            [self::hashToken($token)]
        );
        if ($rij === null) {
            return null;
        }
        $alle = $this->db->fetchAll(
            'SELECT user_id, aangemaakt_op, stand, afspraak_op FROM ' . $this->db->tabel('ontgrendelingen') . ' WHERE aanvraag_id = ? ORDER BY id',
            [(int) $rij['id']]
        );
        $rij['klussers'] = array_values(array_filter($alle, static fn (array $r): bool => $r['stand'] !== self::TERUG));
        $rij['teruggegeven'] = array_values(array_filter($alle, static fn (array $r): bool => $r['stand'] === self::TERUG));
        return $rij;
    }

    /** De klant sluit zijn eigen klus. Geeft waar als de klus nu gesloten is. */
    public function sluitenMetLink(string $token): bool
    {
        $rij = $this->db->fetchRow('SELECT id FROM ' . $this->db->tabel('aanvragen') . ' WHERE token_hash = ?', [self::hashToken($token)]);
        if ($rij === null) {
            throw new KlusmaatFout(KlusmaatFout::NIET_GEVONDEN, 'Deze klus is niet gevonden.');
        }
        return $this->sluiten((int) $rij['id'], 'klant', 0);
    }

    /** De klant had alleen een vast nummer en vult alsnog zijn 06-nummer aan. Geeft waar als het is toegevoegd. */
    public function voegMobielToe(string $token, string $nummer): bool
    {
        $rij = $this->voorKlant($token);
        if ($rij === null) {
            throw new KlusmaatFout(KlusmaatFout::NIET_GEVONDEN, 'Deze klus is niet gevonden.');
        }
        $n = Telefoon::normaal($nummer);
        if (!Telefoon::mobiel($n) && !Telefoon::buitenlands($n)) {
            throw new KlusmaatFout(KlusmaatFout::ONGELDIG, Telefoon::FOUT_MOBIEL, ['telefoon' => Telefoon::FOUT_MOBIEL]);
        }
        $nu = Telefoon::van($rij);
        if ($nu['mobiel'] !== '' || $rij['status'] !== 'open') {
            return false;
        }
        $goed = $this->db->execute('UPDATE ' . $this->db->tabel('aanvragen') . " SET telefoon = ?, telefoon_vast = ? WHERE id = ? AND status = 'open'", [$n, $nu['vast'], (int) $rij['id']]) === 1;
        if ($goed) {
            $this->logboek->schrijf('klant', 0, 'klus_nummer_toegevoegd', 'aanvraag', (int) $rij['id']);
        }
        return $goed;
    }

    public function sluitenDoorBeheerder(int $aanvraagId, int $beheerderId): bool
    {
        return $this->sluiten($aanvraagId, 'beheerder', $beheerderId);
    }

    /**
     * Wat een goedgekeurde klusser van één klus mag zien. Zonder oppakken: alleen de
     * openbare velden. Na oppakken ook de gegevens van de klant.
     *
     * @return array<string,mixed>
     */
    public function voorKlusser(int $aanvraagId, int $userId): array
    {
        $this->eisGoedgekeurd($userId);
        $rij = $this->db->fetchRow('SELECT ' . self::OPENBAAR . ' FROM ' . $this->db->tabel('aanvragen') . ' WHERE id = ? AND proef = (SELECT k.proef FROM ' . $this->db->tabel('klussers') . ' k WHERE k.user_id = ?)', [$aanvraagId, $userId]);
        if ($rij === null) {
            throw new KlusmaatFout(KlusmaatFout::NIET_GEVONDEN, 'Deze klus is niet gevonden.');
        }
        $rij = $this->metPlekken($rij);
        $rij['opgepakt'] = $this->isOpgepakt($aanvraagId, $userId);
        if ($rij['opgepakt'] && !$this->isAfgevallen($aanvraagId, $userId)) {
            $rij += $this->db->fetchRow('SELECT ' . self::CONTACT . ' FROM ' . $this->db->tabel('aanvragen') . ' WHERE id = ?', [$aanvraagId]) ?? [];
        }
        return $rij;
    }

    /**
     * Open klussen die voor deze klusser interessant zijn: in zijn plaatsen en vakgebieden en met
     * een vrije plek. Alleen openbare velden, nooit gegevens van de klant.
     *
     * @param list<int> $plaatsIds
     * @param list<int> $klustypeIds
     * @return list<array<string,mixed>>
     */
    public function lijstVoorKlusser(int $userId, array $plaatsIds, array $klustypeIds): array
    {
        $this->eisGoedgekeurd($userId);
        if ($plaatsIds === [] || $klustypeIds === []) {
            return [];
        }
        $plaatsen = implode(',', array_fill(0, count($plaatsIds), '?'));
        $typen = implode(',', array_fill(0, count($klustypeIds), '?'));
        $rijen = $this->db->fetchAll(
            'SELECT ' . self::OPENBAAR . ' FROM ' . $this->db->tabel('aanvragen')
            . " WHERE status = 'open' AND proef = (SELECT k.proef FROM " . $this->db->tabel('klussers') . " k WHERE k.user_id = ?) AND opgepakt_aantal < max_klussers AND plaats_id IN ({$plaatsen}) AND klustype_id IN ({$typen})"
            . ' AND NOT EXISTS (SELECT 1 FROM ' . $this->db->tabel('ontgrendelingen') . ' o WHERE o.aanvraag_id = ' . $this->db->tabel('aanvragen') . '.id AND o.user_id = ?)'
            . ' ORDER BY id DESC',
            [$userId, ...array_map('intval', $plaatsIds), ...array_map('intval', $klustypeIds), $userId]
        );
        return array_map(fn (array $r): array => $this->metPlekken($r), $rijen);
    }

    /**
     * De klussen die deze klusser heeft opgepakt, met gegevens van de klant.
     *
     * @return list<array<string,mixed>>
     */
    public function mijnKlussen(int $userId): array
    {
        $this->eisGoedgekeurd($userId);
        $a = $this->db->tabel('aanvragen');
        $o = $this->db->tabel('ontgrendelingen');
        $cols = implode(', ', array_map(fn (string $c): string => "a.{$c}", array_map('trim', explode(',', self::OPENBAAR . ',' . self::CONTACT))));
        $rijen = $this->db->fetchAll("SELECT {$cols}, o.kosten, o.aangemaakt_op AS opgepakt_op, o.stand, o.afspraak_op FROM {$o} o JOIN {$a} a ON a.id = o.aanvraag_id WHERE o.user_id = ? AND o.stand <> ? ORDER BY o.id DESC", [$userId, self::TERUG]);
        // Koos de klant iemand anders, dan gaan zijn gegevens niet meer mee. De klus zelf blijft in de lijst staan.
        $leeg = array_fill_keys(array_map('trim', explode(',', self::CONTACT)), '');
        return array_map(function (array $r) use ($userId, $leeg): array {
            $r['afgevallen'] = !in_array((int) $r['gekozen_id'], [0, $userId], true);
            return $this->metPlekken($r['afgevallen'] ? $leeg + $r : $r);
        }, $rijen);
    }

    /**
     * Alles van een klus, voor de beheerder. De aanroeper moet zelf controleren dat de gebruiker
     * beheerder is.
     *
     * @return array<string,mixed>|null
     */
    public function volledig(int $aanvraagId): ?array
    {
        return $this->db->fetchRow('SELECT ' . self::OPENBAAR . ', ' . self::CONTACT . ', gesloten_op, geanonimiseerd_op, verlengd_op, vraag_op FROM ' . $this->db->tabel('aanvragen') . ' WHERE id = ?', [$aanvraagId]);
    }

    /**
     * Overzicht voor het beheerscherm. De aanroeper moet zelf controleren dat de gebruiker beheerder is.
     *
     * @return array{rijen:list<array<string,mixed>>, totaal:int}
     */
    public function overzichtBeheer(?string $status, int $limiet, int $start): array
    {
        $a = $this->db->tabel('aanvragen');
        $waar = ' WHERE proef = 0' . ($status !== null ? ' AND status = ?' : '');
        $params = $status !== null ? [$status] : [];
        $totaal = (int) $this->db->fetchValue("SELECT COUNT(*) FROM {$a}{$waar}", $params);
        $rijen = $this->db->fetchAll(
            'SELECT ' . self::OPENBAAR . ', ' . self::CONTACT . ", gesloten_op, geanonimiseerd_op FROM {$a}{$waar} ORDER BY id DESC LIMIT " . max(1, $limiet) . ' OFFSET ' . max(0, $start),
            $params
        );
        return ['rijen' => $rijen, 'totaal' => $totaal];
    }

    /**
     * Wist de gegevens van de klant bij gesloten klussen die al lang dicht zijn. De klus zelf (soort,
     * plaats, omschrijving) blijft staan voor de cijfers. Geeft het aantal geanonimiseerde klussen terug.
     */
    public function anonimiseerOudeKlussen(int $dagen): int
    {
        if ($dagen < 1) {
            throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Kies minstens 1 dag.');
        }
        $grens = gmdate('Y-m-d H:i:s', time() - $dagen * 86400);
        $nu = gmdate('Y-m-d H:i:s');
        return (int) $this->db->transactional(function () use ($grens, $nu, $dagen): int {
            $aantal = $this->db->execute(
                'UPDATE ' . $this->db->tabel('aanvragen') . " SET naam = '', email = '', telefoon = '', telefoon_vast = '', adres = '', postcode = '', bel_momenten = '', omschrijving = '', geanonimiseerd_op = ? WHERE status = 'gesloten' AND geanonimiseerd_op IS NULL AND gesloten_op IS NOT NULL AND gesloten_op < ?",
                [$nu, $grens]
            );
            if ($aantal > 0) {
                $this->logboek->schrijf('systeem', 0, 'klussen_geanonimiseerd', 'aanvraag', 0, ['aantal' => $aantal, 'dagen' => $dagen]);
            }
            return $aantal;
        });
    }

    // Verlopen: een open klus blijft niet eeuwig staan. Eerst vragen, dan pas sluiten.

    /** @return list<int> Open klussen waarvan de klant al zo lang niets liet horen, en aan wie het nog niet is gevraagd. */
    public function teVragen(int $dagen, int $limiet = 50): array
    {
        $rijen = $this->db->fetchAll(
            'SELECT id FROM ' . $this->db->tabel('aanvragen') . " WHERE status = 'open' AND proef = 0 AND vraag_op IS NULL AND COALESCE(verlengd_op, aangemaakt_op) < ? ORDER BY id LIMIT " . max(1, $limiet),
            [gmdate('Y-m-d H:i:s', time() - $dagen * 86400)]
        );
        return array_map(static fn (array $r): int => (int) $r['id'], $rijen);
    }

    /** Legt vast dat de vraag is gesteld. Onwaar als dat al zo was, dus de klant krijgt nooit twee mails. */
    public function markeerGevraagd(int $aanvraagId): bool
    {
        return $this->db->execute('UPDATE ' . $this->db->tabel('aanvragen') . " SET vraag_op = ? WHERE id = ? AND status = 'open' AND vraag_op IS NULL", [gmdate('Y-m-d H:i:s'), $aanvraagId]) === 1;
    }

    /** De klant heeft zijn klus nog nodig: de termijn begint opnieuw. */
    public function verleng(int $aanvraagId): bool
    {
        $goed = $this->db->execute('UPDATE ' . $this->db->tabel('aanvragen') . " SET verlengd_op = ?, vraag_op = NULL WHERE id = ? AND status = 'open'", [gmdate('Y-m-d H:i:s'), $aanvraagId]) === 1;
        if ($goed) {
            $this->logboek->schrijf('klant', 0, 'klus_verlengd', 'aanvraag', $aanvraagId);
        }
        return $goed;
    }

    /** Sluit klussen waarvan de klant na de vraag niets liet horen. @return list<int> */
    public function sluitVerlopen(int $wacht): array
    {
        $rijen = $this->db->fetchAll('SELECT id FROM ' . $this->db->tabel('aanvragen') . " WHERE status = 'open' AND vraag_op IS NOT NULL AND vraag_op < ? ORDER BY id LIMIT 200", [gmdate('Y-m-d H:i:s', time() - $wacht * 86400)]);
        return array_values(array_filter(array_map(static fn (array $r): int => (int) $r['id'], $rijen), fn (int $id): bool => $this->sluiten($id, 'systeem', 0)));
    }

    public function sluitenDoorKlant(int $aanvraagId): bool
    {
        return $this->sluiten($aanvraagId, 'klant', 0);
    }

    /**
     * Wist de gegevens van de klant bij alle klussen met dit e-mailadres (verzoek tot verwijdering).
     * Geeft het aantal klussen terug. Open klussen worden eerst gesloten.
     */
    public function wisGegevensVanEmail(string $email, int $beheerderId): int
    {
        $email = trim($email);
        if ($email === '') {
            throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Vul een e-mailadres in.');
        }
        return (int) $this->db->transactional(function () use ($email, $beheerderId): int {
            $nu = gmdate('Y-m-d H:i:s');
            $aantal = $this->db->execute(
                'UPDATE ' . $this->db->tabel('aanvragen') . " SET naam = '', email = '', telefoon = '', telefoon_vast = '', adres = '', postcode = '', bel_momenten = '', omschrijving = '', status = 'gesloten', gesloten_op = COALESCE(gesloten_op, ?), geanonimiseerd_op = ? WHERE email = ? AND geanonimiseerd_op IS NULL",
                [$nu, $nu, $email]
            );
            $this->logboek->schrijf('beheerder', $beheerderId, 'gegevens_gewist_op_verzoek', 'aanvraag', 0, ['aantal' => $aantal]);
            return $aantal;
        });
    }

    /**
     * Alle gegevens die bij dit e-mailadres horen, voor een verzoek tot inzage.
     *
     * @return list<array<string,mixed>>
     */
    public function gegevensVanEmail(string $email): array
    {
        return $this->db->fetchAll(
            'SELECT id, klustype_id, plaats_id, omschrijving, gewenst_moment, naam, email, telefoon, telefoon_vast, adres, postcode, bel_momenten, status, aangemaakt_op, gesloten_op FROM ' . $this->db->tabel('aanvragen') . ' WHERE email = ? ORDER BY id',
            [trim($email)]
        );
    }

    /** Staan er telefoonnummers, e-mailadressen of lange cijferreeksen in de tekst? */
    public static function bevatContactgegevens(string $tekst): bool
    {
        if (preg_match('/\S+@\S+/u', $tekst) === 1) {
            return true;
        }
        return preg_match('/(?:\d[\s\-.]?){9,}/', $tekst) === 1;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function sluiten(int $aanvraagId, string $actorType, int $actorId): bool
    {
        return (bool) $this->db->transactional(function () use ($aanvraagId, $actorType, $actorId): bool {
            $geraakt = $this->db->execute('UPDATE ' . $this->db->tabel('aanvragen') . " SET status = 'gesloten', gesloten_op = ? WHERE id = ? AND status = 'open'", [gmdate('Y-m-d H:i:s'), $aanvraagId]);
            if ($geraakt === 1) {
                $this->logboek->schrijf($actorType, $actorId, 'klus_gesloten', 'aanvraag', $aanvraagId);
            }
            return $geraakt === 1;
        });
    }

    private function eisGoedgekeurd(int $userId): void
    {
        $status = $this->db->fetchValue('SELECT status FROM ' . $this->db->tabel('klussers') . ' WHERE user_id = ?', [$userId]);
        if ($status !== 'goedgekeurd') {
            throw new KlusmaatFout(KlusmaatFout::NIET_GOEDGEKEURD, 'Je account is nog niet goedgekeurd.');
        }
    }

    private function isOpgepakt(int $aanvraagId, int $userId): bool
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM ' . $this->db->tabel('ontgrendelingen') . ' WHERE aanvraag_id = ? AND user_id = ? AND stand <> ?', [$aanvraagId, $userId, self::TERUG]) > 0;
    }

    /** @param array<string,mixed> $rij */
    private function metPlekken(array $rij): array
    {
        $rij['plekken_vrij'] = max(0, (int) $rij['max_klussers'] - (int) $rij['opgepakt_aantal']);
        return $rij;
    }

    /**
     * @param array<string,mixed> $invoer
     * @return array<string,mixed>
     */
    private function valideer(array $invoer): array
    {
        $fouten = [];
        $tekst = fn (string $k): string => is_scalar($invoer[$k] ?? null) ? trim((string) $invoer[$k]) : '';
        $lengte = fn (string $s): int => mb_strlen($s);

        $klustype = (int) ($invoer['klustype_id'] ?? 0);
        $plaats = (int) ($invoer['plaats_id'] ?? 0);
        if ($klustype < 1 || ($this->catalogus !== null && !$this->catalogus->klustypeBestaat($klustype))) {
            $fouten['klustype_id'] = 'Kies welke soort klus het is.';
        }
        if ($plaats < 1 || ($this->catalogus !== null && !$this->catalogus->plaatsBestaat($plaats))) {
            $fouten['plaats_id'] = 'Kies de plaats waar de klus gedaan moet worden.';
        }

        $omschrijving = $tekst('omschrijving');
        if ($lengte($omschrijving) < 10) {
            $fouten['omschrijving'] = 'Vertel wat er moet gebeuren, in minstens 10 tekens.';
        } elseif ($lengte($omschrijving) > 2000) {
            $fouten['omschrijving'] = 'Houd de omschrijving onder de 2000 tekens.';
        } elseif (self::bevatContactgegevens($omschrijving)) {
            $fouten['omschrijving'] = 'Zet hier geen telefoonnummer of e-mailadres in. Die vul je op het volgende blad in; klussers zien ze pas als ze je klus oppakken.';
        }

        $moment = $tekst('gewenst_moment');
        if (!in_array($moment, Config::MOMENTEN, true)) {
            $fouten['gewenst_moment'] = 'Kies wanneer de klus klaar moet zijn.';
        }

        $naam = $tekst('naam');
        if ($lengte($naam) < 2 || $lengte($naam) > 120) {
            $fouten['naam'] = 'Vul je naam in.';
        }

        $email = $tekst('email');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || $lengte($email) > 190) {
            $fouten['email'] = 'Vul een geldig e-mailadres in.';
        } elseif (($typefout = Email::fout($email)) !== '') {
            $fouten['email'] = $typefout;
        }

        $tel = Telefoon::controleer($tekst('telefoon'), $tekst('telefoon_vast'));
        $fouten += $tel['fouten'];

        $adres = $tekst('adres');
        if ($lengte($adres) < 3 || $lengte($adres) > 190 || preg_match('/\d/', $adres) !== 1) {
            $fouten['adres'] = 'Vul je straat en huisnummer in.';
        }

        $postcode = strtoupper(preg_replace('/\s+/', '', $tekst('postcode')) ?? '');
        if (preg_match('/^[1-9][0-9]{3}[A-Z]{2}$/', $postcode) !== 1) {
            $fouten['postcode'] = 'Vul een geldige postcode in, bijvoorbeeld 4701 AB.';
        } else {
            $postcode = substr($postcode, 0, 4) . ' ' . substr($postcode, 4);
        }

        $bel = array_values(array_intersect(Config::BELMOMENTEN, array_map('strval', array_filter((array) ($invoer['bel_momenten'] ?? []), 'is_scalar'))));

        $standaard = $this->config->maxKlussersPerKlus;
        $max = $standaard;
        if ($this->config->maxKlussersKlant > $standaard && $tekst('max_klussers') !== '') {
            $max = (int) $tekst('max_klussers');
            if ($max < $standaard || $max > $this->config->maxKlussersKlant) {
                $fouten['max_klussers'] = 'Kies een aantal van ' . $standaard . ' tot ' . $this->config->maxKlussersKlant . '.';
            }
        }

        if ($fouten !== []) {
            throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Controleer de gemarkeerde velden.', $fouten);
        }
        return [
            'klustype_id' => $klustype, 'plaats_id' => $plaats, 'omschrijving' => $omschrijving, 'gewenst_moment' => $moment,
            'naam' => $naam, 'email' => $email, 'telefoon' => $tel['telefoon'], 'telefoon_vast' => $tel['telefoon_vast'], 'adres' => $adres, 'postcode' => $postcode,
            'bel_momenten' => implode(',', $bel), 'max_klussers' => $max,
        ];
    }
}
