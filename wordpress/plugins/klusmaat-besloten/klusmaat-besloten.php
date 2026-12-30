<?php
/**
 * Plugin Name: Klusmaat Besloten
 * Description: Houdt de site dicht tijdens de testfase. Bezoekers zien "Klusmaat komt eraan". Jij en je testers komen erin door in te loggen of via de toegangslink onder Klusmaat > Besloten. Telegram, cron en het beheer blijven werken. Zet deze plugin uit bij de livegang.
 * Version: 0.1.3
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Requires PHP: 8.1
 * Text Domain: klusmaat-besloten
 */

defined('ABSPATH') || exit;

final class Klusmaat_Besloten
{
    private const OPTIE = 'klusmaat_besloten_code';
    private const KOEKJE = 'klusmaat_toegang';

    public static function start(): void
    {
        // Cacheplugins mogen nu niets bewaren: anders krijgt een buitenstaander de pagina die een tester net opende.
        defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
        add_action('init', static fn () => do_action('litespeed_control_set_nocache', 'klusmaat besloten'));
        add_action('init', [self::class, 'toegangslink'], 1);
        add_action('template_redirect', [self::class, 'poort'], 0);
        add_filter('wp_robots', static fn (array $r): array => ['noindex' => true, 'nofollow' => true], 999);
        add_filter('robots_txt', static fn (): string => "User-agent: *\nDisallow: /\n", 999);
        add_action('send_headers', static function (): void {
            header('X-Robots-Tag: noindex, nofollow', true);
        });
        add_action('admin_menu', static function (): void {
            $ouder = isset($GLOBALS['admin_page_hooks']['klusmaat']) ? 'klusmaat' : 'options-general.php';
            add_submenu_page($ouder, 'Besloten', 'Besloten', 'manage_options', 'klusmaat-besloten', [self::class, 'scherm']);
        }, 40);
        add_action('admin_post_klusmaat_besloten_nieuw', [self::class, 'nieuweCode']);
        add_action('admin_notices', static function (): void {
            if (current_user_can('manage_options')) {
                echo '<div class="notice notice-warning"><p><strong>Klusmaat is besloten.</strong> Alleen ingelogde gebruikers en mensen met de toegangslink zien de site. Zet de plugin Klusmaat Besloten uit bij de livegang.</p></div>';
            }
        });
    }

    public static function code(): string
    {
        $c = (string) get_option(self::OPTIE, '');
        if (!preg_match('/^[a-z0-9]{12}$/', $c)) {
            $c = substr(bin2hex(random_bytes(8)), 0, 12);
            update_option(self::OPTIE, $c, false);
        }
        return $c;
    }

    private static function teken(): string
    {
        return hash_hmac('sha256', self::code(), wp_salt('auth'));
    }

    /** ?toegang=<code> zet een koekje voor 30 dagen en stuurt door naar dezelfde pagina zonder code. */
    public static function toegangslink(): void
    {
        $gegeven = isset($_GET['toegang']) ? sanitize_key(wp_unslash($_GET['toegang'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if ($gegeven === '' || !hash_equals(self::code(), $gegeven)) {
            return;
        }
        setcookie(self::KOEKJE, self::teken(), ['expires' => time() + 30 * DAY_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        wp_safe_redirect(remove_query_arg('toegang'));
        exit;
    }

    private static function binnen(): bool
    {
        if (is_user_logged_in()) {
            return true;
        }
        // De site zelf mag erin, bijvoorbeeld om na een update haar eigen pagina's te bekijken.
        if (apply_filters('klusmaat_besloten_binnen', false) === true) {
            return true;
        }
        $k = isset($_COOKIE[self::KOEKJE]) ? (string) $_COOKIE[self::KOEKJE] : '';
        return $k !== '' && hash_equals(self::teken(), $k);
    }

    public static function poort(): void
    {
        if (self::binnen() || is_robots() || is_favicon() || (defined('DOING_CRON') && DOING_CRON)) {
            return;
        }
        // Klussers met een account moeten kunnen inloggen.
        if (class_exists(\Klusmaat\Core\Wp\Plugin::class) && \Klusmaat\Core\Wp\Plugin::isPagina('inloggen')) {
            return;
        }
        status_header(503);
        header('Retry-After: 86400');
        nocache_headers();
        $titel = esc_html(get_bloginfo('name') ?: 'Klusmaat');
        echo '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>' . $titel . ' komt eraan</title>'
            . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#E3E6DF;color:#161B26;font:18px/1.5 system-ui,sans-serif;padding:24px}'
            . '.bon{background:#FCFCF9;max-width:520px;padding:32px;box-shadow:8px 8px 0 #F4E8A0,16px 16px 0 #F2CBCB}h1{margin:0 0 12px;font-size:clamp(30px,6vw,44px);line-height:1.05}'
            . 'p{margin:0;color:#4B5260}.band{display:inline-block;background:#F5DC00;padding:2px 8px;margin-bottom:16px;font-weight:700}</style></head>'
            . '<body><main class="bon"><span class="band">Binnenkort</span><h1>' . $titel . ' komt eraan.</h1><p>Klussers uit Roosendaal, Bergen op Zoom en omgeving. We testen nog even.</p></main></body></html>';
        exit;
    }

    public static function nieuweCode(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_besloten_nieuw');
        delete_option(self::OPTIE);
        self::code();
        wp_safe_redirect(add_query_arg('page', 'klusmaat-besloten', admin_url(isset($GLOBALS['admin_page_hooks']['klusmaat']) ? 'admin.php' : 'options-general.php')));
        exit;
    }

    public static function scherm(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $link = add_query_arg('toegang', self::code(), home_url('/'));
        echo '<div class="wrap"><h1>Besloten</h1><p>De site is dicht voor bezoekers en zoekmachines. Wie deze link opent, kan 30 dagen rondkijken op dat toestel:</p>'
            . '<p><input type="text" class="large-text code" readonly value="' . esc_attr($link) . '" onclick="this.select()"></p>'
            . '<p>Deel hem alleen met testers. Een nieuwe code maakt de oude link ongeldig; wie al binnen was, moet dan de nieuwe link openen.</p>'
            . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_besloten_nieuw">';
        wp_nonce_field('klusmaat_besloten_nieuw');
        submit_button('Nieuwe code maken', 'secondary', 'submit', false);
        echo '</form><h2>Wat blijft werken</h2><ul style="list-style:disc;padding-left:20px"><li>Beheer en inloggen (ook /inloggen/ voor klussers).</li><li>Telegram-chat en andere koppelingen via de REST-API.</li><li>Geplande taken (cron).</li></ul>'
            . '<h2>Bij de livegang</h2><p>Zet deze plugin uit. Controleer daarna onder Instellingen &gt; Lezen dat zoekmachines de site mogen bekijken.</p></div>';
    }
}

Klusmaat_Besloten::start();
