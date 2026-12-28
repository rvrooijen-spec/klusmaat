<?php
declare(strict_types=1);

namespace Klusmaat\Core;

/**
 * Telefoonnummers in één vaste vorm: alleen cijfers. Nederlands zonder landcode (0612345678),
 * buitenlands met 00 in plaats van + (0032470123456). Het script in Weergave::nummerScript() doet hetzelfde tijdens het typen.
 */
final class Telefoon
{
    public const FOUT_LEEG = 'Vul je 06-nummer in. Heb je dat niet? Vul dan hieronder je vaste nummer in.';
    public const FOUT_MOBIEL = 'Dit is geen geldig 06-nummer. Het begint met 06 en heeft 10 cijfers.';
    public const FOUT_IS_VAST = 'Dit is geen 06-nummer. Vul je vaste nummer hieronder in.';
    public const FOUT_VAST = 'Dit is geen geldig vast nummer. Vul het in met het netnummer, bijvoorbeeld 0165123456.';

    public static function normaal(string $t): string
    {
        $t = trim($t);
        $plus = str_starts_with($t, '+') || str_starts_with($t, '(+');
        $n = ($plus ? '00' : '') . preg_replace('/\D+/', '', $t);
        $n = (string) preg_replace('/^00310?(?=[1-9])/', '0', $n);
        // De (0) in +32 (0)470 hoort er niet bij als je de landcode gebruikt.
        $n = (string) preg_replace('/^00(32|33|44|49)0/', '00$1', $n);
        $n = (string) preg_replace('/^31(?=[1-9]\d{8}$)/', '0', $n);
        return (string) preg_replace('/^(?=6\d{8}$)/', '0', $n);
    }

    public static function mobiel(string $n): bool
    {
        return preg_match('/^06\d{8}$/', $n) === 1;
    }

    public static function vast(string $n): bool
    {
        return preg_match('/^0(?:[1-57]\d|8[58])\d{7}$/', $n) === 1;
    }

    public static function buitenlands(string $n): bool
    {
        return preg_match('/^00(?!31)[1-9]\d{7,13}$/', $n) === 1;
    }

    /**
     * De nummers van een klant. Eén van de twee is genoeg; is er een vast nummer, dan mag het 06-nummer leeg blijven.
     *
     * @return array{telefoon:string, telefoon_vast:string, fouten:array<string,string>}
     */
    public static function controleer(string $telefoon, string $vast): array
    {
        $m = self::normaal($telefoon);
        $v = self::normaal($vast);
        if ($m === '' && self::mobiel($v)) {
            [$m, $v, $vast] = [$v, '', '']; // een 06-nummer in het verkeerde vak
        }
        $f = [];
        if (trim($telefoon) !== '' && $m === '') {
            $f['telefoon'] = self::FOUT_MOBIEL;
        } elseif ($m === '' && trim($vast) === '') {
            $f['telefoon'] = self::FOUT_LEEG;
        } elseif ($m !== '' && !self::mobiel($m) && !self::buitenlands($m)) {
            $f['telefoon'] = self::vast($m) ? self::FOUT_IS_VAST : self::FOUT_MOBIEL;
        }
        if (trim($vast) !== '' && !self::vast($v) && !self::buitenlands($v)) {
            $f['telefoon_vast'] = self::FOUT_VAST;
        }
        return ['telefoon' => $m, 'telefoon_vast' => $v, 'fouten' => $f];
    }

    /**
     * De nummers van een bewaarde klus, in de vaste vorm. Oude klussen hebben soms een vast nummer in het 06-vak.
     *
     * @param array<string,mixed> $klus
     * @return array{mobiel:string, vast:string}
     */
    public static function van(array $klus): array
    {
        $m = self::normaal((string) ($klus['telefoon'] ?? ''));
        $v = self::normaal((string) ($klus['telefoon_vast'] ?? ''));
        return $v === '' && self::vast($m) ? ['mobiel' => '', 'vast' => $m] : ['mobiel' => $m, 'vast' => $v];
    }

    /** @param array<string,mixed> $klus */
    public static function tekst(array $klus): string
    {
        return implode(' of ', array_filter(self::van($klus)));
    }

    /** Alleen cijfers met landcode, voor tel:+ en wa.me. */
    public static function internationaal(string $t): string
    {
        $n = self::normaal($t);
        return str_starts_with($n, '00') ? substr($n, 2) : (string) preg_replace('/^0/', '31', $n);
    }
}
