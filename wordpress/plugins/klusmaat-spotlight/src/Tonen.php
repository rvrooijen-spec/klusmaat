<?php
declare(strict_types=1);

namespace Klusmaat\Spotlight;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Profiel\Gegevens;

/**
 * De betaalde plek op de pagina van een vak in een plaats.
 * Het label is vast en niet uit te zetten: een bezoeker moet altijd zien dat voor deze plek is betaald.
 */
final class Tonen
{
    public const LABEL = 'Betaalde positie';

    public static function haken(): void
    {
        add_filter('klusmaat_profiel_betaald', [self::class, 'boven'], 10, 4);
        add_action('template_redirect', [self::class, 'klik'], 1);
    }

    /**
     * @param array<int,array{url:string,label:string}> $uit
     * @param list<int> $klussers wie er nu op de pagina staan: goedgekeurd, zichtbaar en niet op pauze
     */
    public static function boven(array $uit, int $soort, int $plaats, array $klussers): array
    {
        $i = Instellingen::alle();
        foreach ($i['aan'] ? Opslag::actief($soort, $plaats) : [] as $r) {
            $uid = (int) $r['klusser_id'];
            if (in_array($uid, $klussers, true) && count($uit) < $i['plekken'] && Plekken::bezwaar($uid) === '') {
                $uit[$uid] = ['url' => add_query_arg('km_spot', (int) $r['id'], home_url('/')), 'label' => self::LABEL];
            }
        }
        return $uit;
    }

    /** Telt klikken, zodat een klusser ziet wat zijn plek opleverde. Zonder gegevens van de bezoeker te bewaren. */
    public static function klik(): void
    {
        $id = absint($_GET['km_spot'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification
        if ($id === 0) {
            return;
        }
        \Klusmaat\Core\Wp\Beveiliging::privekoppen();
        $r = Opslag::een($id);
        $naar = $r && Gegevens::openbaar((int) $r['klusser_id']) ? Gegevens::url((int) $r['klusser_id']) : '';
        $robot = preg_match('/bot|crawl|spider|slurp|preview|curl|python|headless-check/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'bot')) === 1;
        $eigen = is_user_logged_in() && (current_user_can(Kern::BEHEER) || ($r && get_current_user_id() === (int) $r['klusser_id']));
        // Eén bezoeker telt per dag één keer mee.
        if ($naar !== '' && !$robot && !$eigen && $r['status'] === 'actief' && $r['tot'] >= Opslag::vandaag()) {
            $slot = 'km_spot_' . $id . '_' . substr(hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . Opslag::vandaag(), wp_salt('auth')), 0, 20);
            if (!get_transient($slot)) {
                set_transient($slot, 1, DAY_IN_SECONDS);
                Opslag::klik($id);
            }
        }
        wp_safe_redirect($naar !== '' ? $naar : home_url('/'), 302);
        exit;
    }
}
