<?php
declare(strict_types=1);

namespace Klusmaat\Push;

/**
 * Stuurt een seintje via de meldingsdienst van de browser (Web Push, RFC 8030), ondertekend met een eigen sleutel (VAPID, RFC 8292).
 * In het seintje zelf staat niets. De telefoon haalt de tekst daarna bij onze site op, dus Google of Apple leest niet mee.
 */
final class Verzender
{
    private const SLEUTEL = 'klusmaat_push_sleutel';
    /** @var list<array{0:list<int>,1:string,2:string,3:string}> */
    private static array $rij = [];

    /** @return array{pem:string,openbaar:string} */
    private static function sleutel(): array
    {
        $s = get_option(self::SLEUTEL);
        if (is_array($s) && !empty($s['pem']) && !empty($s['openbaar'])) {
            return $s;
        }
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($k === false || !openssl_pkey_export($k, $pem)) {
            throw new \RuntimeException('De server kan geen sleutel maken.');
        }
        $e = openssl_pkey_get_details($k)['ec'];
        $s = ['pem' => $pem, 'openbaar' => self::b64("\x04" . str_pad($e['x'], 32, "\0", STR_PAD_LEFT) . str_pad($e['y'], 32, "\0", STR_PAD_LEFT))];
        // Twee verzoeken tegelijk mogen niet elk een eigen sleutel bewaren: dan werkt een van de twee aanmeldingen nooit.
        return add_option(self::SLEUTEL, $s, '', false) ? $s : (array) get_option(self::SLEUTEL);
    }

    public static function openbaar(): string
    {
        try {
            return (string) self::sleutel()['openbaar'];
        } catch (\Throwable $e) {
            error_log('Klusmaat Push: ' . $e->getMessage());
            return '';
        }
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** OpenSSL geeft de handtekening als DER; de meldingsdienst wil twee getallen van 32 bytes. */
    private static function rauw(string $der): string
    {
        $p = 2 + (ord($der[1]) > 128 ? ord($der[1]) - 128 : 0);
        $uit = '';
        for ($i = 0; $i < 2; $i++) {
            $l = ord($der[$p + 1]);
            $uit .= str_pad(ltrim(substr($der, $p + 2, $l), "\0"), 32, "\0", STR_PAD_LEFT);
            $p += 2 + $l;
        }
        return $uit;
    }

    private static function bewijs(string $adres): string
    {
        static $klaar = [];
        $u = wp_parse_url($adres);
        $voor = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
        if (!isset($klaar[$voor])) {
            $s = self::sleutel();
            $deel = self::b64('{"typ":"JWT","alg":"ES256"}') . '.' . self::b64((string) wp_json_encode(['aud' => $voor, 'exp' => time() + 12 * HOUR_IN_SECONDS, 'sub' => home_url('/')], JSON_UNESCAPED_SLASHES));
            openssl_sign($deel, $hand, $s['pem'], OPENSSL_ALGO_SHA256);
            $klaar[$voor] = 'vapid t=' . $deel . '.' . self::b64(self::rauw($hand)) . ', k=' . $s['openbaar'];
        }
        return $klaar[$voor];
    }

    /** Zet een melding klaar. Hij gaat weg nadat de bezoeker zijn pagina heeft. @param list<int> $uids */
    public static function meld(array $uids, string $titel, string $tekst, string $url): void
    {
        if ($uids === []) {
            return;
        }
        if (self::$rij === []) {
            add_action('shutdown', [self::class, 'afloop'], 5);
        }
        self::$rij[] = [$uids, $titel, $tekst, $url];
    }

    public static function afloop(): void
    {
        ignore_user_abort(true);
        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $f) {
            if (function_exists($f)) {
                $f();
                break;
            }
        }
        foreach (self::$rij as [$uids, $titel, $tekst, $url]) {
            try {
                self::stuur($uids, $titel, $tekst, $url);
            } catch (\Throwable $e) {
                error_log('Klusmaat Push: ' . $e->getMessage());
            }
        }
        self::$rij = [];
    }

    /** @param list<int> $uids @return int aantal toestellen dat het seintje kreeg */
    public static function stuur(array $uids, string $titel, string $tekst, string $url): int
    {
        $goed = 0;
        foreach (array_chunk(Opslag::van($uids), 25) as $groep) {
            $vragen = [];
            foreach ($groep as $r) {
                if (!Opslag::geldig($r['adres'])) {
                    continue;
                }
                Opslag::zet((int) $r['id'], $titel, $tekst, $url);
                $vragen[(int) $r['id']] = ['url' => $r['adres'], 'type' => 'POST', 'headers' => ['TTL' => '14400', 'Urgency' => 'high', 'Content-Length' => '0', 'Authorization' => self::bewijs($r['adres'])], 'data' => ''];
            }
            if ($vragen === []) {
                continue;
            }
            foreach (\WpOrg\Requests\Requests::request_multiple($vragen, ['timeout' => 8, 'connect_timeout' => 5, 'follow_redirects' => false, 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt']) as $id => $a) {
                $code = $a instanceof \WpOrg\Requests\Response ? (int) $a->status_code : 0;
                if ($code >= 200 && $code < 300) {
                    $goed++;
                } elseif ($code === 404 || $code === 410) {
                    Opslag::wis([(int) $id]); // de klusser zette meldingen uit in zijn browser
                } else {
                    error_log('Klusmaat Push: antwoord ' . $code . ($a instanceof \Throwable ? ' ' . $a->getMessage() : ''));
                }
            }
        }
        return $goed;
    }
}
