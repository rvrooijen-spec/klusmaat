<?php
declare(strict_types=1);

namespace Klusmaat\Push;

use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;

final class Start
{
    public static function haken(): void
    {
        add_action('init', [Opslag::class, 'bijwerken'], 20);
        add_action('wp_loaded', [self::class, 'bestanden'], 5);
        add_action('rest_api_init', [self::class, 'api']);
        add_action('delete_user', [Opslag::class, 'wisKlusser']);
        add_action('klusmaat_dagelijks', [Opslag::class, 'opruimen'], 20);
        add_action('klusmaat_klusser_status_gewijzigd', static function (int $uid, string $status): void {
            if ($status !== 'goedgekeurd') {
                Opslag::wisKlusser($uid);
            }
        }, 20, 2);
        Dashboard::haken();
        $titel = static function (int $klus): ?array {
            $k = Kern::kern()->aanvragen->volledig($klus);
            return $k === null ? null : [$k, WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE) . ' in ' . WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS)];
        };
        // Nooit gegevens van de klant in een melding: die staat ook op een vergrendeld scherm.
        add_action('klusmaat_klus_geplaatst', static function ($id) use ($titel): void {
            [$k, $t] = $titel((int) $id) ?? [null, ''];
            if ($k !== null) {
                Verzender::meld(Kern::passend($k), 'Nieuwe klus: ' . $t, 'Er zijn nog ' . (int) $k['max_klussers'] . ' plekken. Bekijk hem en pak hem op.', Kern::url('dashboard'));
            }
        }, 60);
        add_action('klusmaat_klus_gekozen', static function (int $id, int $uid) use ($titel): void {
            [$k, $t] = $titel($id) ?? [null, ''];
            if ($k !== null) {
                Verzender::meld([$uid], 'De klant koos jou', $t . '. Neem contact op en spreek een dag af.', Kern::url('dashboard') . '#klus-' . $id);
            }
        }, 60, 2);
        add_action('klusmaat_klus_heropend', static function (int $id) use ($titel): void {
            [$k, $t] = $titel($id) ?? [null, ''];
            if ($k !== null) {
                Verzender::meld(Kern::kern()->aanvragen->klussersVan($id), 'Klus staat weer open', $t . '. De klant zoekt toch verder.', Kern::url('dashboard') . '#klus-' . $id);
            }
        }, 60);
    }

    /** Twee bestanden die in de map van de site zelf moeten staan. Een browser neemt een script voor meldingen alleen daar aan. */
    public static function bestanden(): void
    {
        $pad = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $basis = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/') . '/';
        if ($pad === $basis . 'klusmaat-meldingen.js') {
            header('Content-Type: text/javascript; charset=utf-8');
            header('Cache-Control: no-cache');
            header('X-Content-Type-Options: nosniff');
            echo 'var KM=' . wp_json_encode(['api' => rest_url('klusmaat-push/v1/ophalen'), 'dash' => Kern::url('dashboard'), 'icoon' => plugins_url('assets/icoon-192.png', KLUSMAAT_PUSH_BESTAND)], JSON_UNESCAPED_SLASHES) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput
            readfile(dirname(KLUSMAAT_PUSH_BESTAND) . '/assets/werker.js');
            exit;
        }
        if ($pad === $basis . 'klusmaat.webmanifest') {
            header('Content-Type: application/manifest+json; charset=utf-8');
            header('Cache-Control: max-age=3600');
            $i = static fn (int $m, string $doel): array => ['src' => plugins_url('assets/icoon-' . $m . '.png', KLUSMAAT_PUSH_BESTAND), 'sizes' => $m . 'x' . $m, 'type' => 'image/png', 'purpose' => $doel];
            echo wp_json_encode(['name' => 'Klusmaat voor klussers', 'short_name' => 'Klusmaat', 'lang' => 'nl-NL', 'start_url' => Kern::url('dashboard'), 'scope' => home_url('/'), 'display' => 'standalone', 'background_color' => '#E3E6DF', 'theme_color' => '#E3E6DF', 'icons' => [$i(192, 'any'), $i(512, 'any'), $i(512, 'maskable')]], JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    public static function api(): void
    {
        $klusser = static fn (): bool => is_user_logged_in() && Kern::kern()->klussers->status(get_current_user_id()) === 'goedgekeurd';
        $adres = ['adres' => ['type' => 'string', 'required' => true]];
        $fout = static fn (string $t, int $c = 400): \WP_Error => new \WP_Error('klusmaat_push', $t, ['status' => $c]);
        register_rest_route('klusmaat-push/v1', '/aan', ['methods' => 'POST', 'permission_callback' => $klusser, 'args' => $adres, 'callback' => static function (\WP_REST_Request $r) use ($fout): array|\WP_Error {
            if (!Opslag::geldig((string) $r['adres'])) {
                return $fout('Deze browser wordt niet ondersteund.');
            }
            Opslag::bewaar(get_current_user_id(), (string) $r['adres']);
            return ['aan' => true];
        }]);
        register_rest_route('klusmaat-push/v1', '/uit', ['methods' => 'POST', 'permission_callback' => $klusser, 'args' => $adres, 'callback' => static function (\WP_REST_Request $r): array {
            Opslag::wisAdres(get_current_user_id(), (string) $r['adres']);
            return ['aan' => false];
        }]);
        register_rest_route('klusmaat-push/v1', '/proef', ['methods' => 'POST', 'permission_callback' => $klusser, 'callback' => static function () use ($fout): array|\WP_Error {
            if (!Beveiliging::mag('push_proef', 10)) {
                return $fout('Je hebt dit te vaak geprobeerd. Probeer het over een uur opnieuw.', 429);
            }
            return Verzender::stuur([get_current_user_id()], 'Het werkt', 'Zo ziet een melding van Klusmaat eruit.', Kern::url('dashboard')) > 0 ? ['gestuurd' => true] : $fout('De melding kon niet worden verstuurd. Zet meldingen uit en weer aan.', 502);
        }]);
        // Het adres is het bewijs: een lange, geheime tekst die alleen deze telefoon kent.
        register_rest_route('klusmaat-push/v1', '/ophalen', ['methods' => 'POST', 'permission_callback' => '__return_true', 'args' => $adres, 'callback' => static function (\WP_REST_Request $r): \WP_REST_Response {
            $a = new \WP_REST_Response(Beveiliging::mag('push_ophalen', 300) ? Opslag::haal((string) $r['adres']) : []);
            $a->header('Cache-Control', 'no-store');
            return $a;
        }]);
    }
}
