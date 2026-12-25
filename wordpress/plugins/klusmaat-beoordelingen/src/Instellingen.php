<?php
declare(strict_types=1);

namespace Klusmaat\Beoordelingen;

/** Alles wordt bewaard als cijfer van 1 tot 10. Met sterren telt elke ster voor 2, dus wisselen kan altijd. */
final class Instellingen
{
    public const OPTIE = 'klusmaat_beoordelingen';
    public const STANDAARD = ['schaal' => 'sterren', 'bij_klant' => 1, 'openbaar' => 0, 'min_tonen' => 1, 'drempel' => 6.0, 'min_drempel' => 3, 'mail_na_dagen' => 1, 'pauze' => 1, 'herinnering' => 1];

    /** @return array{schaal:string,bij_klant:int,openbaar:int,min_tonen:int,drempel:float,min_drempel:int,mail_na_dagen:int,pauze:int,herinnering:int} */
    public static function alle(): array
    {
        $o = get_option(self::OPTIE, []);
        return self::schoon((is_array($o) ? $o : []) + self::STANDAARD);
    }

    /** @param array<string,mixed> $p */
    public static function schoon(array $p): array
    {
        $g = static fn (string $k, int $min, int $max): int => max($min, min($max, (int) ($p[$k] ?? self::STANDAARD[$k])));
        return [
            'schaal' => ($p['schaal'] ?? '') === 'cijfer' ? 'cijfer' : 'sterren',
            'bij_klant' => empty($p['bij_klant']) ? 0 : 1, 'openbaar' => empty($p['openbaar']) ? 0 : 1, 'pauze' => empty($p['pauze']) ? 0 : 1, 'herinnering' => empty($p['herinnering']) ? 0 : 1,
            'min_tonen' => $g('min_tonen', 1, 50), 'min_drempel' => $g('min_drempel', 1, 50), 'mail_na_dagen' => $g('mail_na_dagen', 0, 30),
            'drempel' => max(1.0, min(10.0, round((float) str_replace(',', '.', (string) ($p['drempel'] ?? 6)), 1))),
        ];
    }

    public static function sterren(): bool
    {
        return self::alle()['schaal'] === 'sterren';
    }

    /** "8,2" of "4,1 van 5 sterren". */
    public static function tekst(float $cijfer): string
    {
        return self::sterren() ? number_format($cijfer / 2, 1, ',', '') . ' van 5 sterren' : number_format($cijfer, 1, ',', '');
    }
}
