<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

final class Instellingen
{
    public const OPTIE = 'klusmaat_gesprekken';
    public const STANDAARD = ['aan' => 1, 'dagen_na_sluiten' => 30, 'mail_na_minuten' => 5];

    /** @return array{aan:int,dagen_na_sluiten:int,mail_na_minuten:int} */
    public static function alle(): array
    {
        $o = get_option(self::OPTIE, []);
        return self::schoon((is_array($o) ? $o : []) + self::STANDAARD);
    }

    /** @param array<string,mixed> $p */
    public static function schoon(array $p): array
    {
        return ['aan' => empty($p['aan']) ? 0 : 1, 'dagen_na_sluiten' => max(0, min(365, (int) ($p['dagen_na_sluiten'] ?? 30))), 'mail_na_minuten' => max(1, min(120, (int) ($p['mail_na_minuten'] ?? 5)))];
    }

    /** Gaat er echt mail de deur uit? In de testmodus niet, en dan beloven we ook niets. */
    public static function mailWerkt(): bool
    {
        return class_exists(\Klusmaat\Mail\Instellingen::class) && empty(\Klusmaat\Mail\Instellingen::alle()['testmodus']);
    }
}
