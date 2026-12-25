<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/** Wat de plugin onthoudt, in één optie. */
final class Stand
{
    public const OPTIE = 'klusmaat_updates';
    private const STANDAARD = [
        'auto' => 1,          // zelf installeren
        'gekeken' => 0,       // laatste poging om te kijken
        'contact' => 0,       // laatste keer dat GitHub antwoord gaf
        'nummer' => 0,        // uitgave die nu op de site staat
        'vorig_nummer' => 0,
        'overslaan' => 0,     // uitgave die mislukte of is teruggezet
        'nieuw' => null,      // uitgave die klaarstaat: nummer, titel, nieuws
        'fout' => '',
        'fout_gemeld' => '',
        'bekend' => [],       // onderdelen die hier ooit stonden; verwijder je er een, dan komt hij niet vanzelf terug
        'historie' => [],
        'bericht' => null,    // tekst en aantal pogingen
        'toegang' => 1,       // mag Claude inloggen na goedkeuring via GitHub?
        'toegang_id' => 0,
        'toegang_rechten' => 0,
        'toegang_gebruikt' => '',
        'toegang_log' => [],
    ];

    /** @return array<string,mixed> */
    public static function alles(): array
    {
        $o = get_option(self::OPTIE, []);
        return array_merge(self::STANDAARD, is_array($o) ? array_intersect_key($o, self::STANDAARD) : []);
    }

    /** @param array<string,mixed> $nieuw */
    public static function zet(array $nieuw): void
    {
        update_option(self::OPTIE, array_merge(self::alles(), $nieuw), true);
    }

    /** @param list<string> $delen */
    public static function schrijf(int $nummer, string $uitslag, string $tekst, array $delen = []): void
    {
        $h = self::alles()['historie'];
        array_unshift($h, ['tijd' => time(), 'nummer' => $nummer, 'uitslag' => $uitslag, 'tekst' => $tekst, 'delen' => $delen]);
        self::zet(['historie' => array_slice($h, 0, 30)]);
    }
}
