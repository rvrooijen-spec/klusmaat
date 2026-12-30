<?php
declare(strict_types=1);

namespace Klusmaat\Meldingen;

/**
 * Een klant of klusser wacht nooit op Telegram. De melding gaat weg als zijn pagina al klaar is.
 * Vooraf staat er een geplande poging klaar, zodat een melding ook aankomt als de server halverwege stopt of Telegram even weg is.
 */
final class Wachtrij
{
    public const HAAK = 'klusmaat_melding_stuur';
    /** Seconden tot de volgende poging. Daarna stopt het. */
    private const POGINGEN = [300, 900, 3600, 4 * 3600, 12 * 3600];
    /** @var list<array{0:int,1:array<int,mixed>}> */
    private static array $nu = [];

    public static function haken(): void
    {
        add_action(self::HAAK, static function (string $soort, int $id, string $extra, string $kenmerk, int $poging): void {
            if (!self::stuur($soort, $id, $extra) && isset(self::POGINGEN[$poging])) {
                wp_schedule_single_event(time() + self::POGINGEN[$poging], self::HAAK, [$soort, $id, $extra, $kenmerk, $poging + 1]);
            }
        }, 10, 5);
    }

    public static function zet(string $soort, int $id, string $extra = ''): void
    {
        // Een proef is niet echt, dus daar komt geen bericht van.
        if (\Klusmaat\Core\Wp\Proef::actief() || (in_array($soort, ['klus', 'opgepakt', 'gesloten', 'gekozen', 'heropend', 'cijfer'], true) ? \Klusmaat\Core\Wp\Proef::isKlus($id) : \Klusmaat\Core\Wp\Proef::is($id))) {
            return;
        }
        $taak = [$soort, $id, $extra, bin2hex(random_bytes(4)), 0];
        $tijd = time() + 120;
        wp_schedule_single_event($tijd, self::HAAK, $taak);
        if (self::$nu === []) {
            register_shutdown_function([self::class, 'afsluiten']);
        }
        self::$nu[] = [$tijd, $taak];
    }

    public static function afsluiten(): void
    {
        ignore_user_abort(true);
        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $f) {
            if (function_exists($f)) {
                $f();
                break;
            }
        }
        foreach (self::$nu as [$tijd, $taak]) {
            if (self::stuur($taak[0], $taak[1], $taak[2])) {
                wp_unschedule_event($tijd, self::HAAK, $taak);
            }
        }
        self::$nu = [];
    }

    private static function stuur(string $soort, int $id, string $extra): bool
    {
        try {
            $k = Kaart::melding($soort, $id, $extra);
            return $k === null || (bool) apply_filters('klusmaat_beheer_bericht', false, $k['tekst'], ['vak' => 'opdrachten', 'knoppen' => $k['knoppen']]);
        } catch (\Throwable $e) {
            error_log('Klusmaat Meldingen: ' . $e->getMessage());
            return false;
        }
    }
}
