<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

use Klusmaat\Core\Wp\Beveiliging;

/**
 * Adressen onder /wp-json/klusmaat-chat/v1/.
 * Een bezoeker heeft geen account: de sleutel van zijn gesprek gaat mee in een kop, nooit in het adres.
 */
final class Api
{
    public const MAX_TEKENS = 1000;

    public static function haken(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes(): void
    {
        $open = '__return_true';
        register_rest_route('klusmaat-chat/v1', '/berichten', [
            ['methods' => 'GET', 'callback' => [self::class, 'lees'], 'permission_callback' => $open],
            ['methods' => 'POST', 'callback' => [self::class, 'schrijf'], 'permission_callback' => $open],
        ]);
        register_rest_route('klusmaat-chat/v1', '/telegram', [
            'methods' => 'POST', 'callback' => [self::class, 'telegram'],
            'permission_callback' => static fn (\WP_REST_Request $r): bool => Koppeling::geheimKlopt((string) $r->get_header('X-Telegram-Bot-Api-Secret-Token')),
        ]);
    }

    private static function antwoord(array $data, int $code = 200): \WP_REST_Response
    {
        $r = new \WP_REST_Response($data, $code);
        $r->header('Cache-Control', 'no-store, private');
        $r->header('X-Robots-Tag', 'noindex');
        return $r;
    }

    private static function aan(): bool
    {
        return Instellingen::alle()['aan'] && Koppeling::klaar();
    }

    public static function lees(\WP_REST_Request $r): \WP_REST_Response
    {
        $i = Instellingen::alle();
        $uit = ['berichten' => [], 'bekend' => false, 'welkom' => $i[$i['aanwezig'] ? 'tekst_aanwezig' : 'tekst_afwezig']];
        $g = Opslag::opSleutel((string) $r->get_header('X-Klusmaat-Chat'));
        if ($g === null) {
            return self::antwoord($uit);
        }
        if (self::aan()) {
            Opslag::gezien((int) $g['id']);
            Koppeling::haalOp();
            if (Opslag::wachtend() > 0 && !wp_next_scheduled('klusmaat_chat_verstuur')) {
                wp_schedule_single_event(time(), 'klusmaat_chat_verstuur');
            }
        }
        $uit['bekend'] = true;
        $uit['berichten'] = array_map([self::class, 'vorm'], Opslag::berichten((int) $g['id'], absint($r->get_param('na'))));
        return self::antwoord($uit);
    }

    /** @param array<string,mixed> $b */
    private static function vorm(array $b): array
    {
        return ['id' => (int) $b['id'], 'van' => $b['van'], 'tekst' => $b['tekst'], 'tijd' => wp_date('H:i', (int) strtotime($b['aangemaakt_op'] . ' UTC'))];
    }

    public static function schrijf(\WP_REST_Request $r): \WP_REST_Response
    {
        if (!self::aan()) {
            return self::antwoord(['fout' => 'De chat staat nu uit.'], 503);
        }
        // Met een foto komt het als formulier binnen, anders als JSON.
        $p = $r->get_json_params() ?: $r->get_body_params();
        $p = is_array($p) ? $p : [];
        $bestand = $r->get_file_params()['foto'] ?? null;
        $tekst = self::schoon(is_string($p['tekst'] ?? null) ? $p['tekst'] : '');
        if (!empty($p['website'])) {
            return self::antwoord(['fout' => 'Versturen lukte niet. Probeer het opnieuw.'], 400);
        }
        if ($tekst === '' && !is_array($bestand)) {
            return self::antwoord(['fout' => 'Typ eerst je vraag.'], 400);
        }
        if (mb_strlen($tekst) > self::MAX_TEKENS) {
            return self::antwoord(['fout' => 'Je bericht is te lang. Maximaal ' . self::MAX_TEKENS . ' tekens.'], 400);
        }
        $druk = ['fout' => 'Je hebt veel berichten gestuurd. Probeer het over een uur weer.'];
        if (!Beveiliging::mag('chat', 60)) {
            return self::antwoord($druk, 429);
        }
        $g = Opslag::opSleutel((string) $r->get_header('X-Klusmaat-Chat'));
        $sleutel = '';
        if ($g !== null && $g['geblokkeerd']) {
            return self::antwoord(['fout' => 'Dit gesprek is gesloten.'], 403);
        }
        $foto = '';
        if (is_array($bestand)) {
            if (!Beveiliging::mag('chat_foto', 10)) {
                return self::antwoord(['fout' => 'Je hebt veel foto\'s gestuurd. Probeer het over een uur weer.'], 429);
            }
            [$foto, $fout] = Foto::bewaar($bestand);
            if ($foto === '') {
                return self::antwoord(['fout' => $fout], 400);
            }
        }
        if ($g === null) {
            // Rem per bezoeker, en een rem voor de hele site zodat je telefoon niet volloopt.
            if (!Beveiliging::mag('chat_nieuw', 5)) {
                Foto::wis($foto);
                return self::antwoord($druk, 429);
            }
            if (Opslag::nieuweGesprekken(HOUR_IN_SECONDS) >= (int) apply_filters('klusmaat_chat_max_nieuw_per_uur', 60)) {
                Foto::wis($foto);
                return self::antwoord(['fout' => 'Het is nu te druk in de chat. Probeer het later nog eens.'], 429);
            }
            [$id, $sleutel] = Opslag::nieuw(self::pagina(is_string($p['pagina'] ?? null) ? $p['pagina'] : ''));
        } else {
            $id = (int) $g['id'];
        }
        // Tekst en foto zijn twee berichten: een bijschrift in Telegram is korter dan wat iemand hier mag typen.
        $klaar = [];
        $delen = $tekst !== '' ? [[$tekst, '']] : [];
        if ($foto !== '') {
            $delen[] = ['Foto gestuurd', $foto];
        }
        foreach ($delen as [$t, $f]) {
            $nr = $id > 0 ? Opslag::vraag($id, $t, $f) : 0;
            if ($nr > 0) {
                $klaar[] = ['id' => $nr, 'van' => 'bezoeker', 'tekst' => $t, 'tijd' => wp_date('H:i'), 'foto' => $f !== ''];
            }
        }
        if ($klaar === []) {
            Foto::wis($foto);
            return self::antwoord(['fout' => 'Versturen lukte niet. Probeer het opnieuw.'], 500);
        }
        Koppeling::verstuurWachtende();
        $uit = ['berichten' => $klaar];
        return self::antwoord($sleutel !== '' ? $uit + ['sleutel' => $sleutel] : $uit, 201);
    }

    /** Platte tekst: regeleinden blijven, onzichtbare stuurtekens gaan weg. HTML wordt nergens uitgevoerd, dus "<" mag blijven staan. */
    public static function schoon(string $t): string
    {
        $t = str_replace(["\r\n", "\r"], "\n", wp_check_invalid_utf8($t));
        $t = (string) preg_replace('/(?![\n\t])[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $t);
        return trim((string) preg_replace("/\n{3,}/", "\n\n", $t));
    }

    /** Alleen het pad, zonder ?-deel: daar kan een persoonlijke link in zitten. */
    private static function pagina(string $p): string
    {
        $pad = (string) wp_parse_url($p, PHP_URL_PATH);
        return preg_match('#^/[a-z0-9/_-]*$#i', $pad) ? $pad : '';
    }

    public static function telegram(\WP_REST_Request $r): \WP_REST_Response
    {
        $u = $r->get_json_params();
        if (is_array($u)) {
            Koppeling::verwerk($u);
        }
        return self::antwoord(['ok' => true]);
    }
}
