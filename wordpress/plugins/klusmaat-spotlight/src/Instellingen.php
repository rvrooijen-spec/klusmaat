<?php
declare(strict_types=1);

namespace Klusmaat\Spotlight;

final class Instellingen
{
    public const OPTIE = 'klusmaat_spotlight';
    /** Staat uit, en zonder prijs kan hij niet aan: de prijs is een besluit van de eigenaar. */
    public const STANDAARD = ['aan' => 0, 'prijs' => '', 'dagen' => 30, 'plekken' => 1, 'min_klussers' => 4, 'min_cijfer' => 7.0];

    /** @return array{aan:int,prijs:?int,dagen:int,plekken:int,min_klussers:int,min_cijfer:float} prijs in centen, null = nog niet ingevuld */
    public static function alle(): array
    {
        $o = get_option(self::OPTIE, []);
        $o = (is_array($o) ? $o : []) + self::STANDAARD;
        $prijs = is_numeric($o['prijs']) ? max(0, min(100000, (int) $o['prijs'])) : null;
        $g = static fn (string $k, int $min, int $max): int => max($min, min($max, (int) $o[$k]));
        return ['aan' => !empty($o['aan']) && $prijs !== null ? 1 : 0, 'prijs' => $prijs, 'dagen' => $g('dagen', 1, 365), 'plekken' => $g('plekken', 1, 3), 'min_klussers' => $g('min_klussers', 2, 20), 'min_cijfer' => max(0.0, min(10.0, round((float) $o['min_cijfer'], 1)))];
    }

    /** "12,50" wordt 1250; leeg of onzin wordt null. */
    public static function centen(string $t): ?int
    {
        $t = str_replace(',', '.', trim(str_replace('€', '', $t)));
        return preg_match('/^\d{1,4}(\.\d{1,2})?$/', $t) ? (int) round(100 * (float) $t) : null;
    }

    public static function euro(int $centen): string
    {
        return $centen === 0 ? 'gratis' : '€ ' . number_format($centen / 100, 2, ',', '.');
    }
}
