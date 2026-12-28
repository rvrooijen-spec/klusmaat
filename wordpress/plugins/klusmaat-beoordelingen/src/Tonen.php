<?php
declare(strict_types=1);

namespace Klusmaat\Beoordelingen;

use Klusmaat\Core\Wp\Weergave;
use Klusmaat\Core\Wp\WpCatalogus;

/** Waar het cijfer te zien is: bij de klant van de klus, op het profiel (alleen als dat aan staat) en bij de klusser zelf. */
final class Tonen
{
    public static function haken(): void
    {
        add_filter('klusmaat_klant_ziet_klusser', static function (string $h, int $uid): string {
            return Instellingen::alle()['bij_klant'] ? $h . '<br>' . esc_html(self::regel($uid)) . self::uitleg($uid) : $h;
        }, 5, 2);
        add_filter('klusmaat_profiel_onder_naam', static function (string $h, int $uid): string {
            return Instellingen::alle()['openbaar'] ? $h . '<p>' . esc_html(self::regel($uid)) . '</p>' . self::uitleg($uid) : $h;
        }, 10, 2);
        add_filter('klusmaat_profiel_onderaan', [self::class, 'opProfiel'], 10, 2);
        add_filter('klusmaat_dashboard_blokken', [self::class, 'opDashboard'], 5, 2);
    }

    private static function regel(int $uid): string
    {
        $g = Opslag::gemiddelde($uid);
        if ($g['aantal'] < Instellingen::alle()['min_tonen']) {
            return 'Nog geen beoordelingen.';
        }
        return (Instellingen::sterren() ? 'Beoordeling: ' : 'Cijfer: ') . Instellingen::tekst($g['gemiddeld']) . ' (' . $g['aantal'] . ($g['aantal'] === 1 ? ' beoordeling' : ' beoordelingen') . ').';
    }

    /** Hoe het cijfer tot stand komt. De ACM vraagt dat bij beoordelingen. */
    private static function uitleg(int $uid): string
    {
        if (Opslag::gemiddelde($uid)['aantal'] < Instellingen::alle()['min_tonen']) {
            return '';
        }
        return '<details class="km-vast"><summary>Hoe komt dit cijfer tot stand?</summary><p class="km-hulp-klein">Het is het gemiddelde van alle beoordelingen via Klusmaat. Beoordelen kan alleen met de persoonlijke link van een klus, over een klusser die deze klus heeft opgepakt. Klanten krijgen er niets voor. Klusmaat kan een beoordeling buiten het cijfer laten, bijvoorbeeld als die nep is.</p></details>';
    }

    /** @param array<string,mixed> $r */
    private static function een(array $r): string
    {
        $wat = $r['klustype_id'] ? WpCatalogus::naam((int) $r['klustype_id'], WpCatalogus::KLUSTYPE) . ' in ' . WpCatalogus::naam((int) $r['plaats_id'], WpCatalogus::PLAATS) : 'Klus';
        return '<li class="km-klus"><div class="km-klus-kop"><strong>' . esc_html(Instellingen::tekst((float) $r['cijfer'])) . '</strong> ' . esc_html($wat) . '</div>' . ($r['tekst'] !== '' ? '<p>' . nl2br(esc_html((string) $r['tekst'])) . '</p>' : '') . '<p class="km-hulp-klein">' . esc_html(preg_replace('/, \d\d:\d\d uur$/', '', Weergave::datum((string) $r['aangemaakt_op']))) . '</p></li>';
    }

    /** Openbaar: alleen wat de beheerder heeft gelezen. Zonder naam van de klant. */
    public static function opProfiel(string $h, int $uid): string
    {
        if (!Instellingen::alle()['openbaar']) {
            return $h;
        }
        $lijst = Opslag::lijst($uid, 'zichtbaar', 10);
        if ($lijst === []) {
            return $h;
        }
        return $h . '<h2 class="km-sectiekop km-klein">Wat klanten zeggen</h2><p class="km-hulp-klein">Alleen klanten met een klus die via Klusmaat is opgepakt en gesloten, kunnen beoordelen.</p><ul class="km-klussen">' . implode('', array_map([self::class, 'een'], $lijst)) . '</ul>';
    }

    public static function opDashboard(string $h, int $uid): string
    {
        $h .= '<h2 class="km-sectiekop km-klein">Mijn beoordelingen</h2>';
        $lijst = Opslag::lijst($uid, '', 20);
        $lijst = array_values(array_filter($lijst, static fn (array $r): bool => $r['status'] !== 'verborgen'));
        if ($lijst === []) {
            return $h . '<p>Je hebt nog geen beoordelingen. Klanten kunnen je beoordelen zodra ze hun klus sluiten.</p>';
        }
        $g = Opslag::gemiddelde($uid);
        $h .= '<div class="km-saldo"><span class="km-saldo-getal">' . esc_html(number_format($g['gemiddeld'] / (Instellingen::sterren() ? 2 : 1), 1, ',', '')) . '</span> <span>gemiddeld uit ' . $g['aantal'] . ($g['aantal'] === 1 ? ' beoordeling' : ' beoordelingen') . '</span></div>';
        return $h . '<ul class="km-klussen">' . implode('', array_map([self::class, 'een'], $lijst)) . '</ul>';
    }
}
