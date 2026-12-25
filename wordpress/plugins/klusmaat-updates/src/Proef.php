<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/**
 * De site bezoekt zichzelf, vóór en na een update. Elke aanvraag draait de nieuwe code vanaf nul.
 * Een eenmalige sleutel (10 minuten geldig) laat de site zien dat het verzoek van haarzelf komt.
 */
final class Proef
{
    private const OPTIE = 'klusmaat_updates_proef';
    private const KOP = 'X-Klusmaat-Proef';
    private const ACTIE = 'klusmaat_updates_stap';
    private static string $sleutel = '';
    private static ?bool $geldig = null;

    public static function haken(): void
    {
        if (empty($_SERVER['HTTP_X_KLUSMAAT_PROEF'])) {
            return;
        }
        // De plugin Besloten laat de site zelf binnen, zodat de echte pagina's worden bekeken.
        add_filter('klusmaat_besloten_binnen', static fn (bool $b): bool => $b || self::geldig());
        // Na een update werken de plugins hun tabellen en pagina's bij. Dat mag alleen een beheerder, dus speelt dit ene verzoek voor beheerder.
        add_action('init', static function (): void {
            if (wp_doing_ajax() && ($_REQUEST['action'] ?? '') === self::ACTIE && self::geldig()) { // phpcs:ignore WordPress.Security.NonceVerification
                $wie = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID']);
                wp_set_current_user((int) ($wie[0] ?? 0));
            }
        }, 0);
        foreach (['wp_ajax_', 'wp_ajax_nopriv_'] as $h) {
            add_action($h . self::ACTIE, [self::class, 'stap']);
        }
    }

    public static function geldig(): bool
    {
        if (self::$geldig === null) {
            $o = get_option(self::OPTIE);
            $k = (string) wp_unslash($_SERVER['HTTP_X_KLUSMAAT_PROEF'] ?? '');
            self::$geldig = is_array($o) && time() < (int) $o['tot'] && strlen($k) === 64 && hash_equals((string) $o['hash'], hash('sha256', $k));
        }
        return self::$geldig;
    }

    public static function begin(): void
    {
        self::$sleutel = bin2hex(random_bytes(32));
        update_option(self::OPTIE, ['hash' => hash('sha256', self::$sleutel), 'tot' => time() + 600], false);
    }

    public static function eind(): void
    {
        self::$sleutel = '';
        delete_option(self::OPTIE);
    }

    /** Ontvangende kant. Alles wat hier draait, is de nieuwe code. */
    public static function stap(): void
    {
        if (!self::geldig()) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        $taak = sanitize_key($_POST['taak'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification
        $uit = ['goed' => true, 'problemen' => []];
        if ($taak === 'activeren') {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            foreach (explode(',', (string) wp_unslash($_POST['namen'] ?? '')) as $n) { // phpcs:ignore WordPress.Security.NonceVerification
                if (preg_match('/^klusmaat-[a-z0-9-]+$/', $n)) {
                    $r = activate_plugin($n . '/' . $n . '.php');
                    if (is_wp_error($r)) {
                        $uit['problemen'][] = $n . ' kon niet aan: ' . $r->get_error_message();
                    }
                }
            }
        } elseif ($taak === 'melden') {
            Bijwerker::bezorg();
        } else {
            $uit['problemen'] = array_values(array_map('strval', (array) apply_filters('klusmaat_updates_controle', [])));
        }
        $uit['actief'] = array_values((array) get_option('active_plugins', []));
        wp_send_json($uit);
    }

    /** @param array<string,string> $velden @return array<string,mixed> */
    public static function vraag(string $taak, array $velden = []): array
    {
        $r = self::bezoek(admin_url('admin-ajax.php'), ['action' => self::ACTIE, 'taak' => $taak] + $velden);
        $j = json_decode($r['tekst'], true);
        if ($r['code'] !== 200 || !is_array($j) || empty($j['goed'])) {
            throw new Storing('Het beheer geeft geen goed antwoord (' . ($r['fout'] ?: 'code ' . $r['code']) . ').');
        }
        return $j;
    }

    /** @param array<string,string>|null $velden @return array{code:int,tekst:string,fout:string} */
    private static function bezoek(string $url, ?array $velden = null): array
    {
        Wissel::levensteken();
        $r = wp_remote_request(add_query_arg('km_proef', (string) wp_rand(), $url), [
            'method' => $velden === null ? 'GET' : 'POST', 'body' => $velden, 'timeout' => 45, 'redirection' => 0,
            'headers' => [self::KOP => self::$sleutel, 'Cache-Control' => 'no-cache'],
            'sslverify' => apply_filters('https_local_ssl_verify', false),
        ]);
        return is_wp_error($r) ? ['code' => 0, 'tekst' => '', 'fout' => $r->get_error_message()]
            : ['code' => (int) wp_remote_retrieve_response_code($r), 'tekst' => (string) wp_remote_retrieve_body($r), 'fout' => ''];
    }

    /** @return array<string,string> naam => adres */
    private static function paginas(): array
    {
        $p = ['De voorpagina' => home_url('/'), 'Het inlogscherm' => wp_login_url()];
        foreach (array_slice((array) get_option('klusmaat_paginas', []), 0, 6, true) as $naam => $id) {
            if (get_post_status((int) $id) === 'publish') {
                $p['De pagina ' . str_replace('_', ' ', (string) $naam)] = (string) get_permalink((int) $id);
            }
        }
        return (array) apply_filters('klusmaat_updates_paginas', $p);
    }

    /** @return array<string,array{url:string,goed:bool,code:int}> */
    public static function meetPaginas(): array
    {
        $uit = [];
        foreach (self::paginas() as $naam => $url) {
            $r = self::bezoek($url);
            $heel = ($r['code'] >= 300 && $r['code'] < 400) || (stripos($r['tekst'], '</html>') !== false && stripos($r['tekst'], 'Fatal error') === false && !str_contains($r['tekst'], 'wp-die-message') && !self::wachtscherm($r['tekst']));
            $uit[$naam] = ['url' => $url, 'goed' => $r['code'] > 0 && $r['code'] < 500 && $heel, 'code' => $r['code']];
        }
        return $uit;
    }

    /** Hosting met botbescherming toont soms eerst een wachtscherm. Dat is niet de pagina zelf, dus telt het niet als goed. */
    private static function wachtscherm(string $t): bool
    {
        return stripos($t, 'request is being verified') !== false || stripos($t, '<title>One moment, please') !== false || stripos($t, '<title>Just a moment') !== false;
    }

    /**
     * Vergelijkt met de meting van vóór de update. Wat toen al stuk was, telt niet mee.
     *
     * @param array<string,array{url:string,goed:bool,code:int}> $voor
     * @param array<string,array{url:string,goed:bool,code:int}> $na
     * @return list<string>
     */
    public static function achteruit(array $voor, array $na): array
    {
        $uit = [];
        foreach ($voor as $naam => $v) {
            $n = $na[$naam] ?? null;
            if ($v['goed'] && ($n === null || !$n['goed'] || $n['code'] !== $v['code'])) {
                $uit[] = $naam . ' doet het niet meer (code ' . ($n['code'] ?? 0) . ').';
            }
        }
        return $uit;
    }
}
