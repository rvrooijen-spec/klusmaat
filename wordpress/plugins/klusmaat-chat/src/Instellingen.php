<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/** Instellingen van de chat. De bot-token en de gekoppelde telefoon staan apart (zie Koppeling). */
final class Instellingen
{
    public const OPTIE = 'klusmaat_chat';

    /** Groepen pagina's waarop de chat kan staan. Werkbon, Mijn klus, Inloggen en Mijn klussen staan er bewust niet in. */
    public const PAGINAS = [
        'home' => 'Home',
        'lokaal' => 'Vakken en plaatsen',
        'hulp' => 'Klusvragen (hulp)',
        'blog' => 'Blog',
        'klusser_worden' => 'Klusser worden',
        'contact' => 'Contact',
        'overig' => 'Andere openbare pagina\'s, zoals privacy en voorwaarden',
    ];

    public const TEKSTEN = [
        'knop' => ['Tekst op de knop', 'Stel je vraag'],
        'kop' => ['Kop van het venster', 'Chat met Klusmaat'],
        'aanwezig' => ['Eerste bericht als je er bent', 'Hoi! Stel je vraag, dan antwoorden we hier zodra we kunnen.'],
        'afwezig' => ['Eerste bericht als je er niet bent', 'We zijn er nu even niet. Stel je vraag gerust. Zet je telefoonnummer erbij als je liever gebeld wilt worden.'],
        'privacy' => ['Regel onder het tekstveld', 'Je bericht komt via Telegram bij ons binnen. Stuur geen wachtwoorden of bankgegevens.'],
    ];

    /** @return array<string,mixed> */
    public static function alle(): array
    {
        $o = get_option(self::OPTIE, []);
        $o = is_array($o) ? $o : [];
        $r = [
            'aan' => !empty($o['aan'] ?? 1) ? 1 : 0,
            'aanwezig' => !empty($o['aanwezig'] ?? 1) ? 1 : 0,
            'whatsapp' => (string) ($o['whatsapp'] ?? ''),
            'bewaar_dagen' => max(1, (int) ($o['bewaar_dagen'] ?? 30)),
            'paginas' => is_array($o['paginas'] ?? null) ? array_values(array_intersect($o['paginas'], array_keys(self::PAGINAS))) : ['home', 'lokaal', 'hulp', 'blog', 'klusser_worden', 'contact'],
        ];
        foreach (self::TEKSTEN as $k => [, $standaard]) {
            $r['tekst_' . $k] = trim((string) ($o['tekst_' . $k] ?? '')) ?: $standaard;
        }
        return $r;
    }

    /** @param array<string,mixed> $nieuw */
    public static function bewaar(array $nieuw): void
    {
        update_option(self::OPTIE, array_merge(self::alle(), $nieuw), true);
    }

    /** 06 12345678, +31 6 12345678 en 0031612345678 worden 31612345678. Leeg = ongeldig of niet ingevuld. */
    public static function nummer(string $n): string
    {
        $n = (string) preg_replace('/\D+/', '', $n);
        $n = (string) preg_replace('/^00/', '', $n);
        $n = (string) preg_replace('/^(31)?0(?=\d{9}$)/', '31', $n);
        return preg_match('/^31[1-9]\d{8}$/', $n) ? $n : '';
    }
}
