<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/** Spamremmen en veilige antwoordkoppen voor de formulieren. */
final class Beveiliging
{
    /** Verborgen veld dat mensen niet zien en spambots wel invullen. */
    /** Inlognamen horen niet openbaar te zijn: sluit de lijst met gebruikers, auteurspagina's en de auteur in ingesloten berichten af. */
    public static function haken(): void
    {
        add_filter('rest_authentication_errors', static function (mixed $fout): mixed {
            $route = (string) ($GLOBALS['wp']->query_vars['rest_route'] ?? '');
            if (!is_wp_error($fout) && !is_user_logged_in() && preg_match('#^/wp/v2/users(/|$)#i', $route)) {
                return new \WP_Error('rest_forbidden', 'Niet openbaar.', ['status' => 401]);
            }
            return $fout;
        }, 100);
        add_action('template_redirect', static function (): void {
            if ((is_author() || isset($_GET['author'])) && !is_user_logged_in()) { // phpcs:ignore WordPress.Security.NonceVerification
                wp_safe_redirect(home_url('/'), 301);
                exit;
            }
        }, 0);
        add_filter('oembed_response_data', static function (array $d): array {
            unset($d['author_name'], $d['author_url']);
            return $d;
        });
        // WordPress vertelt bij inloggen welke helft fout was. Dat verraadt of een naam bestaat.
        add_filter('login_errors', static fn (string $f): string => isset($GLOBALS['errors']) && $GLOBALS['errors'] instanceof \WP_Error && array_intersect($GLOBALS['errors']->get_error_codes(), ['invalid_username', 'incorrect_password', 'invalid_email']) !== [] ? 'De inloggegevens kloppen niet.' : $f);
    }

    public static function honeypotVeld(): string
    {
        return '<div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true"><label>Laat dit veld leeg<input type="text" name="km_website" tabindex="-1" autocomplete="off" value=""></label></div>';
    }

    /** Zegt tegen cacheplugins (LiteSpeed Cache en andere) dat deze pagina nooit bewaard mag worden. */
    public static function nietBewaren(): void
    {
        defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
        do_action('litespeed_control_set_nocache', 'klusmaat');
    }

    /** Verborgen veld met het tijdstip waarop het formulier is getoond, ondertekend. */
    public static function tijdVeld(): string
    {
        self::nietBewaren(); // uit een cache zou het tijdstip verlopen zijn en weigert het formulier
        $t = time();
        return '<input type="hidden" name="km_t" value="' . esc_attr($t . '.' . self::teken($t)) . '">';
    }

    private static function teken(int $t): string
    {
        return substr(hash_hmac('sha256', 'km-tijd|' . $t, wp_salt('nonce')), 0, 20);
    }

    /** @return string|null Een foutmelding in gewone taal, of null als alles klopt. */
    public static function controleer(array $post, int $minSeconden = 3): ?string
    {
        if (!empty($post['km_website'])) {
            return 'Het formulier kon niet worden verstuurd. Probeer het opnieuw.';
        }
        $delen = explode('.', (string) ($post['km_t'] ?? ''), 2);
        $t = (int) ($delen[0] ?? 0);
        if ($t < 1 || !hash_equals(self::teken($t), (string) ($delen[1] ?? ''))) {
            return 'Het formulier is verlopen. Vul het opnieuw in.';
        }
        $verschil = time() - $t;
        if ($verschil < $minSeconden) {
            return 'Dat ging heel snel. Controleer je gegevens en verstuur opnieuw.';
        }
        if ($verschil > 12 * HOUR_IN_SECONDS) {
            return 'Het formulier is verlopen. Vul het opnieuw in.';
        }
        return null;
    }

    /**
     * Telt een poging en zegt of er nog ruimte is. De teller zit per bezoeker (gehasht IP-adres) in een transient.
     * Achter een proxy zoals Cloudflare: definieer KLUSMAAT_IP_HEADER, bijvoorbeeld 'HTTP_CF_CONNECTING_IP'.
     */
    public static function mag(string $soort, int $maxPerUur): bool
    {
        $ip = (string) ($_SERVER[defined('KLUSMAAT_IP_HEADER') ? KLUSMAAT_IP_HEADER : 'REMOTE_ADDR'] ?? '');
        $sleutel = 'km_rl_' . $soort . '_' . substr(hash_hmac('sha256', $ip, wp_salt('auth')), 0, 24);
        $n = (int) get_transient($sleutel);
        if ($n >= $maxPerUur) {
            return false;
        }
        set_transient($sleutel, $n + 1, HOUR_IN_SECONDS);
        return true;
    }

    /** Koppen voor pagina's met een persoonlijke link of persoonsgegevens: niet bewaren, niet indexeren, geen referrer. */
    public static function privekoppen(): void
    {
        self::nietBewaren();
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');
    }
}
