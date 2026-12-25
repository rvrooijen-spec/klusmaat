<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/** De knoppen onder berichten over updates. Klusmaat Chat stuurt ze; zonder die plugin gebeurt hier niets. */
final class Telegram
{
    /** Bijwerken en terugzetten vervangt bestanden. Dat gebeurt apart, zodat Telegram niet hoeft te wachten. */
    public const TAAK = 'klusmaat_updates_opdracht';

    public static function haken(): void
    {
        add_filter('klusmaat_telegram_actie', static fn ($uit, string $naam) => $uit ?? self::actie($naam), 10, 2);
        add_filter('klusmaat_telegram_opdrachten', static fn (array $l): array => $l + ['updates' => 'Versie van de site en updates'], 30);
        add_filter('klusmaat_telegram_menu', static function (array $m): array {
            $s = Stand::alles();
            $m['regels'][] = 'Site: uitgave ' . (int) $s['nummer'] . ($s['nieuw'] !== null ? ', er staat een update klaar' : '');
            $m['knoppen'][] = [['Updates', 'updates']];
            return $m;
        }, 30);
        add_action(self::TAAK, static function (string $wat): void {
            [$goed, $tekst] = $wat === 'terug' ? Bijwerker::vorigeTerug() : Bijwerker::draai(true);
            // draai() meldt een update zelf. Een vergeefse poging hoor je anders niet.
            if ($wat === 'terug' || (!$goed && Stand::alles()['bericht'] === null)) {
                Bijwerker::meld($tekst);
            }
        });
    }

    /** @return list<list<array{0:string,1:string,2?:string}>> */
    public static function knoppen(): array
    {
        $s = Stand::alles();
        $k = [];
        if ($s['nieuw'] !== null) {
            $k[] = [['Nu bijwerken', 'updates_nu', 'primary']];
        }
        $rij = [['Kijk of er iets nieuws is', 'updates_kijk']];
        if (Wissel::kanTerug()) {
            $rij[] = ['Vorige versie terug', 'updates_terugvraag'];
        }
        $k[] = $rij;
        if (Toegang::binnen()) {
            $k[] = [['Claude uitloggen', 'updates_claude_uit', 'danger']];
        }
        return $k;
    }

    private static function plan(string $wat): void
    {
        if (!wp_next_scheduled(self::TAAK, [$wat])) {
            wp_schedule_single_event(time() - 1, self::TAAK, [$wat]);
        }
        spawn_cron();
    }

    /** @return array<string,mixed>|null */
    private static function actie(string $naam): ?array
    {
        switch ($naam) {
            case 'updates':
                return self::scherm();
            case 'updates_kijk':
                wp_schedule_single_event(time() - 1, Bijwerker::NU);
                spawn_cron();
                return self::gedaan('De site kijkt nu of er iets nieuws is. Zo ja, dan krijg je hier bericht. Hoor je niets, dan ben je bij.');
            case 'updates_nu':
                self::plan('hand');
                return self::gedaan('De site werkt zich nu bij. Je krijgt zo bericht.');
            case 'updates_terugvraag':
                return ['melding' => 'De site gaat dan terug naar de versie van voor de laatste update. Zeker weten?', 'knoppen' => [[['Ja, zet terug', 'updates_terug', 'danger'], ['Nee', 'updates']]]];
            case 'updates_terug':
                if (!Wissel::kanTerug()) {
                    return ['melding' => 'Er is geen vorige versie meer.'] + self::scherm();
                }
                self::plan('terug');
                return self::gedaan('De vorige versie wordt teruggezet. Je krijgt zo bericht.');
            case 'updates_claude_uit':
                Toegang::uitloggen();
                return self::gedaan('Claude is uitgelogd.');
        }
        return null;
    }

    /** Zet de uitslag in het bericht zelf. Alleen een melding in beeld is zo weer weg. @return array<string,mixed> */
    private static function gedaan(string $t): array
    {
        return ['tekst' => $t . "\n\nGetikt om " . wp_date('H:i') . '.', 'knoppen' => [[['Updates', 'updates']]]];
    }

    /** @return array<string,mixed> */
    private static function scherm(): array
    {
        $s = Stand::alles();
        $tijd = static fn (int $t): string => $t > 0 ? (string) wp_date('j M H:i', $t) : 'nog nooit';
        $r = ['Je site draait uitgave ' . (int) $s['nummer'] . '.', 'Laatst gekeken: ' . $tijd((int) $s['gekeken']), 'Claude: ' . (Toegang::binnen() ? 'nu ingelogd' : 'niet ingelogd') . ' (laatst ' . $tijd((int) ($s['toegang_log'][0] ?? 0)) . ')'];
        if ($s['nieuw'] !== null) {
            $r[] = 'Klaar om te installeren: uitgave ' . (int) $s['nieuw']['nummer'] . ', ' . $s['nieuw']['titel'];
        }
        if ($s['fout'] !== '') {
            $r[] = 'Laatste fout: ' . $s['fout'];
        }
        return ['tekst' => implode("\n", $r), 'knoppen' => array_merge(self::knoppen(), [[['Naar het menu', 'menu']]])];
    }
}
