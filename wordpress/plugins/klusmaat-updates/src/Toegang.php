<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/**
 * Laat Claude inloggen zonder wachtwoord.
 *
 * 1. Een browser opent wp-login.php?action=klusmaat_toegang en krijgt een geheim koekje. Op het scherm staat alleen het controlegetal daarvan.
 * 2. Dat controlegetal komt, met een korte geldigheid, in toegang.json op de tak "uitgave" in GitHub. Dat kan alleen wie daar mag schrijven,
 *    en die kan ook al code op de site zetten. Er komt dus geen nieuwe sleutel bij.
 * 3. De site leest de goedkeuring en laat alleen de browser met het bijbehorende koekje binnen, één keer.
 *
 * Het account mag bijna alles wat een beheerder mag, maar kan geen beheerders of zijn eigen toegang wijzigen, geen code bewerken
 * en niet met een wachtwoord inloggen.
 */
final class Toegang
{
    public const NAAM = 'claude';
    private const ROL = 'klusmaat_claude';
    private const ACTIE = 'klusmaat_toegang';
    private const KOEKJE = 'km_toegang';
    private const DUUR = 8 * HOUR_IN_SECONDS;
    /** Ophogen als de rechten hieronder veranderen; dan krijgt een bestaand account ze meteen. */
    private const RECHTEN = 2;
    /** Rechten die een beheerder wel heeft en dit account niet. Code wijzigen gaat via GitHub, zodat er altijd een vorige versie is. */
    private const NIET = ['edit_plugins', 'edit_themes', 'edit_files', 'delete_site'];

    public static function haken(): void
    {
        add_action('login_form_' . self::ACTIE, [self::class, 'scherm']);
        // Alleen via de goedkeuring hierboven. Geen wachtwoord, geen reset, geen applicatiewachtwoord.
        add_filter('authenticate', static fn ($u) => $u instanceof \WP_User && self::is($u->ID) ? new \WP_Error('geen_toegang', 'De inloggegevens kloppen niet.') : $u, 999);
        add_filter('allow_password_reset', static fn ($mag, $id) => self::is((int) $id) ? false : $mag, 99, 2);
        add_filter('wp_is_application_passwords_available_for_user', static fn (bool $mag, \WP_User $u): bool => $mag && !self::is($u->ID), 99, 2);
        add_filter('auth_cookie_expiration', static fn (int $d, int $id): int => self::is($id) ? self::DUUR : $d, 99, 2);
        // Uit is uit, ook als er nog een sessie zou lopen.
        add_filter('user_has_cap', static fn (array $heeft, array $c, array $a, \WP_User $u): array => self::is($u->ID) && !self::aan() ? [] : $heeft, 99, 4);
        // Een beheerder wijzigen, verwijderen of maken kan dit account niet. En ook niet zijn eigen rol.
        add_filter('map_meta_cap', static function (array $nodig, string $recht, int $wie, array $a): array {
            if (in_array($recht, ['edit_user', 'delete_user', 'remove_user', 'promote_user'], true) && self::is($wie)) {
                $doel = (int) ($a[0] ?? 0);
                if ($doel === $wie || self::beheerder($doel)) {
                    return ['do_not_allow'];
                }
            }
            return $nodig;
        }, 99, 4);
        add_filter('editable_roles', static function (array $rollen): array {
            if (self::is(get_current_user_id())) {
                unset($rollen['administrator'], $rollen[self::ROL]);
            }
            return $rollen;
        }, 99);
        add_filter('pre_update_option_default_role', static fn ($nieuw, $oud) => self::is(get_current_user_id()) && in_array($nieuw, ['administrator', self::ROL], true) ? $oud : $nieuw, 99, 2);
        add_action('init', static function (): void {
            $s = Stand::alles();
            if ($s['toegang_id'] && (int) $s['toegang_rechten'] !== self::RECHTEN) {
                self::account();
            }
        }, 1);
    }

    public static function aan(): bool
    {
        return (bool) Stand::alles()['toegang'];
    }

    private static function is(int $id): bool
    {
        return $id > 0 && $id === (int) Stand::alles()['toegang_id'];
    }

    private static function beheerder(int $id): bool
    {
        $u = $id > 0 ? get_userdata($id) : false;
        return $u && in_array('administrator', $u->roles, true);
    }

    /** Alleen een echte beheerder gaat over deze toegang. */
    public static function magRegelen(): bool
    {
        return self::beheerder(get_current_user_id());
    }

    public static function zetAan(bool $aan): void
    {
        Stand::zet(['toegang' => $aan ? 1 : 0]);
        if (!$aan) {
            self::uitloggen();
        }
    }

    public static function uitloggen(): void
    {
        $id = (int) Stand::alles()['toegang_id'];
        if ($id > 0) {
            \WP_Session_Tokens::get_instance($id)->destroy_all();
        }
    }

    public static function binnen(): bool
    {
        $id = (int) Stand::alles()['toegang_id'];
        return $id > 0 && \WP_Session_Tokens::get_instance($id)->get_all() !== [];
    }

    /** @param array<string,mixed>|null $t inhoud van toegang.json */
    public static function goedgekeurd(?array $t, string $kenmerk, int $nu, string $gebruikt): bool
    {
        $tot = is_array($t) && is_int($t['tot'] ?? null) ? $t['tot'] : 0;
        return is_array($t) && ($t['formaat'] ?? 0) === 1 && is_string($t['kenmerk'] ?? null) && preg_match('/^[0-9a-f]{64}$/', $kenmerk) === 1
            && $tot > $nu && $tot <= $nu + 1800 && $kenmerk !== $gebruikt && hash_equals($kenmerk, $t['kenmerk']);
    }

    public static function scherm(): void
    {
        nocache_headers();
        if (!self::aan()) {
            wp_die('Deze toegang staat uit.', '', ['response' => 403]);
        }
        $geheim = (string) wp_unslash($_COOKIE[self::KOEKJE] ?? '');
        if (!preg_match('/^[0-9a-f]{64}$/', $geheim)) {
            $geheim = bin2hex(random_bytes(32));
            setcookie(self::KOEKJE, $geheim, ['expires' => time() + 3600, 'path' => SITECOOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict']);
        }
        $kenmerk = hash('sha256', $geheim);
        $uitleg = 'Nog niet goedgekeurd.';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (get_transient('klusmaat_toegang_rem')) {
                $uitleg = 'Even wachten. Probeer het over een kwart minuut opnieuw.';
            } else {
                set_transient('klusmaat_toegang_rem', 1, 15);
                if (self::goedgekeurd(Bron::toegang(), $kenmerk, time(), (string) Stand::alles()['toegang_gebruikt'])) {
                    self::laatBinnen($kenmerk);
                }
            }
        }
        login_header('Toegang voor Claude', '<p class="message">' . esc_html($uitleg) . '</p>');
        echo '<form method="post" action="' . esc_url(add_query_arg('action', self::ACTIE, wp_login_url())) . '"><p>Kenmerk van deze browser:</p><p><code style="word-break:break-all">' . esc_html($kenmerk) . '</code></p>'
            . '<p class="submit"><button class="button button-primary button-large">Kijk of het is goedgekeurd</button></p></form>';
        login_footer();
        exit;
    }

    private static function laatBinnen(string $kenmerk): never
    {
        $id = self::account();
        Stand::zet(['toegang_gebruikt' => $kenmerk, 'toegang_log' => array_slice(array_merge([time()], Stand::alles()['toegang_log']), 0, 20)]);
        setcookie(self::KOEKJE, '', ['expires' => 1, 'path' => SITECOOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict']);
        self::uitloggen();
        wp_set_auth_cookie($id, false);
        apply_filters('klusmaat_beheer_bericht', false, 'Claude is ingelogd op je site. De toegang stopt vanzelf na 8 uur. Eerder stoppen kan met de knop hieronder of bij Klusmaat > Updates.', ['vak' => 'updates', 'knoppen' => [[['Claude uitloggen', 'updates_claude_uit', 'danger']]]]);
        wp_safe_redirect(admin_url('admin.php?page=klusmaat-updates'));
        exit;
    }

    /** Maakt het account als het er nog niet is, en zet de rechten goed. */
    private static function account(): int
    {
        $rechten = array_diff_key(array_filter(get_role('administrator')?->capabilities ?? []), array_flip(self::NIET));
        remove_role(self::ROL);
        add_role(self::ROL, 'Claude (hulp bij beheer)', $rechten);
        $id = (int) Stand::alles()['toegang_id'];
        $u = $id > 0 ? get_userdata($id) : false;
        if (!$u) {
            $naam = self::NAAM;
            while (username_exists($naam)) {
                // Een bestaand account van iemand anders nooit overnemen.
                $naam = self::NAAM . '-' . strtolower(wp_generate_password(5, false));
            }
            $id = wp_insert_user(['user_login' => $naam, 'user_pass' => wp_generate_password(64, true, true), 'display_name' => 'Claude', 'role' => self::ROL]);
            if (is_wp_error($id)) {
                wp_die('Het account kon niet worden gemaakt.', '', ['response' => 500]);
            }
            Stand::zet(['toegang_id' => $id]);
        } else {
            $u->set_role(self::ROL);
        }
        Stand::zet(['toegang_rechten' => self::RECHTEN]);
        return $id;
    }
}
