<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

use Klusmaat\Core\Wp\Plugin as Kern;

/**
 * Wie mag dit gesprek zien, en als wie?
 * De klant met zijn link: klus en klusser met een handtekening die alleen deze site kan maken. De klusser met zijn account.
 * In beide gevallen moet de klusser de klus echt hebben opgepakt.
 */
final class Toegang
{
    /** @param array<string,mixed> $klus @param array<string,mixed>|null $gesprek */
    private function __construct(public readonly string $kant, public readonly array $klus, public readonly int $klusser, public ?array $gesprek, public readonly string $token)
    {
    }

    private static function teken(string $deel): string
    {
        return substr(hash_hmac('sha256', 'km-gesprek|' . $deel, wp_salt('auth')), 0, 48);
    }

    public static function token(int $klus, int $klusser): string
    {
        return $klus . '-' . $klusser . '-' . self::teken($klus . '-' . $klusser);
    }

    public static function alsKlant(string $token): ?self
    {
        if (!preg_match('/^((\d{1,12})-(\d{1,12}))-([a-f0-9]{48})$/', $token, $d) || !hash_equals(self::teken($d[1]), $d[4])) {
            return null;
        }
        return self::maak('klant', (int) $d[2], (int) $d[3], $token);
    }

    public static function alsKlusser(int $klus): ?self
    {
        $uid = get_current_user_id();
        return $uid > 0 && Kern::kern()->aanvragen->heeftOpgepakt($klus, $uid) ? self::maak('klusser', $klus, $uid, '') : null;
    }

    private static function maak(string $kant, int $klus, int $klusser, string $token): ?self
    {
        $k = Kern::kern()->aanvragen->volledig($klus);
        if ($k === null || !empty($k['geanonimiseerd_op']) || !in_array($klusser, Kern::kern()->aanvragen->klussersVan($klus), true)) {
            return null;
        }
        return new self($kant, $k, $klusser, Opslag::van($klus, $klusser), $token);
    }

    public function ander(): string
    {
        return $this->kant === 'klant' ? 'klusser' : 'klant';
    }

    /** Naam van de ander, zoals die op het scherm staat. */
    public function naam(): string
    {
        return $this->kant === 'klusser' ? (string) $this->klus['naam'] : self::klusserNaam($this->klusser);
    }

    public static function klusserNaam(int $uid): string
    {
        $u = get_userdata($uid);
        return $u ? $u->display_name : 'Klusser';
    }

    /** Waarom schrijven nu niet kan, of '' als het kan. Lezen kan altijd. */
    public function dicht(): string
    {
        $i = Instellingen::alle();
        if (!$i['aan']) {
            return 'Berichten sturen staat nu uit.';
        }
        if (Kern::kern()->klussers->status($this->klusser) !== 'goedgekeurd') {
            return 'Deze klusser is niet meer actief bij Klusmaat.';
        }
        if (!empty($this->gesprek['gestopt_op'])) {
            return $this->kant === 'klant' ? 'Je hebt dit gesprek gestopt.' : 'De klant heeft dit gesprek gestopt.';
        }
        // Een klant sluit zijn klus vaak zodra hij een klusser heeft gekozen. Dan begint het afspreken pas.
        if ($this->klus['status'] !== 'open' && strtotime((string) ($this->klus['gesloten_op'] ?? '') . ' UTC') + $i['dagen_na_sluiten'] * DAY_IN_SECONDS < time()) {
            return 'Deze klus is al een tijd gesloten. Je kunt het gesprek nog lezen.';
        }
        return '';
    }

    /** @return array{0:int,1:string} nummer van het bericht en een foutmelding */
    public function stuur(string $ruw): array
    {
        $tekst = self::schoon($ruw);
        if ($tekst === '') {
            return [0, 'Typ eerst je bericht.'];
        }
        if (mb_strlen($tekst) > Api::MAX_TEKENS) {
            return [0, 'Je bericht is te lang. Maximaal ' . Api::MAX_TEKENS . ' tekens.'];
        }
        if (($dicht = $this->dicht()) !== '') {
            return [0, $dicht];
        }
        if (!\Klusmaat\Core\Wp\Beveiliging::mag('gesprek', 120)) {
            return [0, 'Je hebt veel berichten gestuurd. Probeer het over een uur weer.'];
        }
        $this->gesprek ??= Opslag::maak((int) $this->klus['id'], $this->klusser);
        $nr = $this->gesprek === null ? 0 : Opslag::schrijf((int) $this->gesprek['id'], $this->kant, $tekst);
        if ($nr === 0) {
            return [0, 'Versturen lukte niet. Probeer het opnieuw.'];
        }
        Seintje::plan((int) $this->gesprek['id'], $this->ander());
        return [$nr, ''];
    }

    /** Platte tekst. Onzichtbare stuurtekens gaan weg; HTML wordt nergens uitgevoerd. */
    private static function schoon(string $t): string
    {
        $t = str_replace(["\r\n", "\r"], "\n", wp_check_invalid_utf8($t));
        $t = (string) preg_replace('/(?![\n\t])[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $t);
        return trim((string) preg_replace("/\n{3,}/", "\n\n", $t));
    }
}
