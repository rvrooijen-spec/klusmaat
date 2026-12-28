<?php
declare(strict_types=1);

namespace Klusmaat\Spotlight;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;

/** Het blok op Mijn klussen: uitleg, eigen plekken met hun cijfers, en aanvragen. */
final class Klusser
{
    private static string $melding = '';
    private static bool $goed = false;

    public static function haken(): void
    {
        add_filter('klusmaat_dashboard_blokken', [self::class, 'blok'], 20, 2);
        add_action('template_redirect', [self::class, 'verwerk'], 6);
    }

    public static function verwerk(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !Kern::isPagina('dashboard') || !is_user_logged_in() || !isset($_POST['km_spotlight'])) {
            return;
        }
        $p = wp_unslash($_POST);
        $uid = get_current_user_id();
        if (!wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_spotlight')) {
            self::$melding = 'Het scherm was verlopen. Probeer het opnieuw.';
            return;
        }
        if ($p['km_spotlight'] === 'intrekken') {
            $r = Opslag::een(absint($p['id'] ?? 0));
            if ($r && (int) $r['klusser_id'] === $uid && $r['status'] === 'aangevraagd') {
                Opslag::zet((int) $r['id'], ['status' => 'ingetrokken']);
                Kern::kern()->logboek->schrijf('klusser', $uid, 'spotlight_ingetrokken', 'spotlight', (int) $r['id']);
            }
            [self::$goed, self::$melding] = [true, 'Je aanvraag is ingetrokken.'];
            return;
        }
        $fout = Plekken::vraagAan($uid, (string) ($p['plek'] ?? ''));
        [self::$goed, self::$melding] = $fout === '' ? [true, 'Je aanvraag is binnen. Je betaalt nog niets. We nemen contact met je op.'] : [false, $fout];
    }

    private static function formulier(string $doe, string $in): string
    {
        return '<form method="post" action="' . esc_url(Kern::url('dashboard')) . '#km-spotlight"><input type="hidden" name="km_spotlight" value="' . esc_attr($doe) . '">' . wp_nonce_field('km_spotlight', 'km_nonce', false, false) . $in . '</form>';
    }

    public static function blok(string $h, int $uid): string
    {
        $i = Instellingen::alle();
        $eigen = array_slice(array_filter(Opslag::lijst('', $uid), static fn (array $r): bool => !in_array($r['status'], ['ingetrokken', 'afgewezen'], true)), 0, 6);
        if (!$i['aan'] && $eigen === []) {
            return $h;
        }
        $h .= '<h2 class="km-sectiekop km-klein" id="km-spotlight">Bovenaan staan</h2>';
        if (self::$melding !== '') {
            $h .= Weergave::melding(self::$melding, self::$goed ? 'goed' : 'fout');
        }
        if ($eigen !== []) {
            $h .= '<ul class="km-lijst">';
            foreach ($eigen as $r) {
                $klik = (int) $r['klikken'] === 1 ? '1 bezoeker opende je profiel' : (int) $r['klikken'] . ' bezoekers openden je profiel';
                $stand = match (true) {
                    $r['status'] === 'aangevraagd' => 'Aangevraagd, ' . Instellingen::euro((int) $r['prijs']) . ' voor ' . (int) $r['dagen'] . ' dagen.',
                    $r['status'] === 'gestopt' => 'Gestopt. ' . $klik . '.',
                    $r['tot'] < Opslag::vandaag() => 'Afgelopen op ' . Plekken::dag((string) $r['tot']) . '. ' . $klik . '.',
                    default => 'Loopt tot en met ' . Plekken::dag((string) $r['tot']) . '. Tot nu toe: ' . $klik . '.',
                };
                $h .= '<li><strong>' . esc_html(Plekken::titel((int) $r['soort_id'], (int) $r['plaats_id'])) . '</strong><br>' . esc_html($stand)
                    . ($r['status'] === 'aangevraagd' ? self::formulier('intrekken', '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="km-knop km-knop-rand" type="submit">Trek aanvraag in</button>') : '') . '</li>';
            }
            $h .= '</ul>';
        }
        if (!$i['aan']) {
            return $h;
        }
        $h .= '<div class="km-bon km-spotlight"><p>Op de pagina van je vak in een plaats staan alle klussers in een volgorde die elke dag wisselt. Je kunt de bovenste plek huren: ' . esc_html(Instellingen::euro((int) $i['prijs'])) . ' voor ' . (int) $i['dagen'] . ' dagen.</p>'
            . '<ul><li>Bij je naam staat "' . esc_html(Tonen::LABEL) . '".</li><li>Je krijgt geen extra klussen en ziet klussen niet eerder dan anderen.</li><li>De plek stopt vanzelf. Je zit nergens aan vast.</li></ul>';
        $b = Plekken::bezwaar($uid);
        $k = $b === '' ? Plekken::keuze($uid) : [];
        if ($b !== '') {
            $h .= '<p><strong>' . esc_html($b) . '</strong></p>';
        } elseif ($k === []) {
            $h .= '<p>Nu is er voor jouw vakken en plaatsen geen plek te huur. Er staan daar nog te weinig klussers, of de plek is bezet. Zolang er weinig klussers staan, valt iedereen al op.</p>';
        } else {
            $o = '';
            foreach ($k as $w => $n) {
                $o .= '<option value="' . esc_attr($w) . '">' . esc_html($n) . '</option>';
            }
            $h .= self::formulier('aanvragen', '<label class="km-label" for="km-plek">Welke pagina?</label><select class="km-veld" id="km-plek" name="plek">' . $o . '</select><p class="km-hulp-klein">Je betaalt nog niets. We nemen eerst contact met je op.</p>' . Weergave::knop('Vraag deze plek aan'));
        }
        return $h . '</div>';
    }
}
