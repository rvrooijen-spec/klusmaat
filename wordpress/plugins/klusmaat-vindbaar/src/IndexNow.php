<?php
declare(strict_types=1);

namespace Klusmaat\Vindbaar;

/**
 * IndexNow: meldt nieuwe en gewijzigde pagina's meteen bij Bing, Yandex, Seznam en Naver.
 * Bing is ook de bron voor de zoekfunctie van ChatGPT en Copilot, dus dit helpt AI-antwoorden actueel te houden.
 * Google doet niet mee aan IndexNow; daar gaat het via de sitemap en Search Console.
 *
 * Er wordt alleen gemeld op een openbare productiesite (WP_ENVIRONMENT_TYPE production en zoekmachines toegestaan).
 */
final class IndexNow
{
    private const EINDPUNT = 'https://api.indexnow.org/indexnow';
    private const LOG = 'klusmaat_vindbaar_indexnow_log';

    /** @var array<string,true> */
    private static array $wachtrij = [];

    public static function haken(): void
    {
        add_action('init', [self::class, 'regel']);
        add_filter('query_vars', static fn (array $v): array => array_merge($v, ['km_indexnow']));
        add_action('template_redirect', [self::class, 'sleutelbestand'], 0);
        add_filter('redirect_canonical', static fn (mixed $naar): mixed => get_query_var('km_indexnow') ? false : $naar);
        add_action('transition_post_status', [self::class, 'berichtGewijzigd'], 10, 3);
        // Een goedgekeurde klusser kan plaatspagina's indexeerbaar maken: meld die dan.
        add_action('klusmaat_klusser_status_gewijzigd', static function (): void {
            foreach (self::lokaal() as $u) {
                self::$wachtrij[$u] = true;
            }
        });
        add_action('shutdown', [self::class, 'verstuur']);
    }

    public static function activeer(): void
    {
        self::sleutel();
        self::regel();
        flush_rewrite_rules(false);
    }

    /** De sleutel: 32 tekens, eenmalig gemaakt en bewaard. */
    public static function sleutel(): string
    {
        $i = Instellingen::alle();
        if (!preg_match('/^[a-f0-9]{32}$/', (string) $i['indexnow_sleutel'])) {
            $i['indexnow_sleutel'] = bin2hex(random_bytes(16));
            update_option(Instellingen::OPTIE, $i);
        }
        return (string) $i['indexnow_sleutel'];
    }

    public static function regel(): void
    {
        add_rewrite_rule('^([a-f0-9]{32})\.txt$', 'index.php?km_indexnow=$matches[1]', 'top');
    }

    /** Zoekmachines controleren de sleutel via https://site/<sleutel>.txt. */
    public static function sleutelbestand(): void
    {
        $gevraagd = (string) get_query_var('km_indexnow');
        if ($gevraagd === '') {
            return;
        }
        if (!hash_equals(self::sleutel(), $gevraagd)) {
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
            return;
        }
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo self::sleutel(); // phpcs:ignore WordPress.Security.EscapeOutput -- alleen hex.
        exit;
    }

    public static function magMelden(): bool
    {
        return (bool) Instellingen::alle()['indexnow']
            && (string) get_option('blog_public') === '1'
            && wp_get_environment_type() === 'production';
    }

    public static function berichtGewijzigd(string $nieuw, string $oud, \WP_Post $post): void
    {
        if (!in_array($post->post_type, ['page', 'klusmaat_artikel'], true) || wp_is_post_revision($post) || wp_is_post_autosave($post)) {
            return;
        }
        // Gepubliceerd, bijgewerkt of juist weggehaald: in alle gevallen moet de zoekmachine opnieuw kijken.
        if ($nieuw === 'publish' || $oud === 'publish') {
            $url = get_permalink($post);
            if ($url && !self::prive((int) $post->ID)) {
                self::$wachtrij[$url] = true;
            }
        }
    }

    private static function prive(int $id): bool
    {
        $paginas = get_option('klusmaat_paginas', []);
        foreach (['werkbon', 'mijn_klus', 'inloggen', 'dashboard'] as $k) {
            if (is_array($paginas) && (int) ($paginas[$k] ?? 0) === $id) {
                return true;
            }
        }
        return in_array(get_post_field('post_name', $id), ['lokaal', 'hulp'], true); // sjabloonpagina's
    }

    public static function verstuur(): void
    {
        if (self::$wachtrij === [] || !self::magMelden()) {
            return;
        }
        self::meld(array_keys(self::$wachtrij));
        self::$wachtrij = [];
    }

    /**
     * @param list<string> $urls
     * @return array{code:int,bericht:string}
     */
    public static function meld(array $urls): array
    {
        $host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        $urls = array_values(array_unique(array_filter($urls, static fn ($u) => wp_parse_url((string) $u, PHP_URL_HOST) === $host)));
        if ($urls === []) {
            return ['code' => 0, 'bericht' => 'Geen adressen om te melden.'];
        }
        $antwoord = wp_remote_post(self::EINDPUNT, [
            'timeout' => 8,
            'blocking' => true,
            'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
            'body' => wp_json_encode([
                'host' => $host,
                'key' => self::sleutel(),
                'keyLocation' => home_url('/' . self::sleutel() . '.txt'),
                'urlList' => array_slice($urls, 0, 10000),
            ]),
        ]);
        $code = is_wp_error($antwoord) ? 0 : (int) wp_remote_retrieve_response_code($antwoord);
        $bericht = match (true) {
            is_wp_error($antwoord) => 'Niet verstuurd: ' . $antwoord->get_error_message(),
            $code === 200, $code === 202 => count($urls) . ' adressen gemeld.',
            $code === 403 => 'Sleutel niet gevonden of niet geldig. Controleer of het sleutelbestand bereikbaar is.',
            $code === 422 => 'Adressen horen niet bij deze site.',
            $code === 429 => 'Te veel meldingen. Later opnieuw.',
            default => 'Antwoord ' . $code . '.',
        };
        $log = get_option(self::LOG, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, ['tijd' => time(), 'aantal' => count($urls), 'code' => $code, 'bericht' => $bericht]);
        update_option(self::LOG, array_slice($log, 0, 10), false);
        return ['code' => $code, 'bericht' => $bericht];
    }

    /** @return list<array{tijd:int,aantal:int,code:int,bericht:string}> */
    public static function log(): array
    {
        $log = get_option(self::LOG, []);
        return is_array($log) ? $log : [];
    }

    /** @return list<string> Indexeerbare plaatspagina's. */
    public static function lokaal(): array
    {
        if (!class_exists(\Klusmaat\Lokaal\Sitemap::class)) {
            return [];
        }
        return array_column((new \Klusmaat\Lokaal\Sitemap())->get_url_list(1), 'loc');
    }

    /** @return list<string> Alle openbare, indexeerbare adressen van de site. */
    public static function alle(): array
    {
        $urls = [home_url('/')];
        $ids = get_posts(['post_type' => ['page', 'klusmaat_artikel'], 'post_status' => 'publish', 'posts_per_page' => 2000, 'fields' => 'ids', 'no_found_rows' => true]);
        foreach ($ids as $id) {
            if (!self::prive((int) $id) && (int) get_option('page_on_front') !== (int) $id) {
                $urls[] = (string) get_permalink((int) $id);
            }
        }
        $urls = array_merge($urls, self::lokaal());
        if (class_exists(\Klusmaat\Hulp\Sitemap::class)) {
            $urls = array_merge($urls, array_column((new \Klusmaat\Hulp\Sitemap())->get_url_list(1), 'loc'));
        }
        return array_values(array_unique($urls));
    }
}
