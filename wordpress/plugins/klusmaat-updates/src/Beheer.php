<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/** Klusmaat > Updates. */
final class Beheer
{
    private const PAGINA = 'klusmaat-updates';

    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            $ouder = isset($GLOBALS['admin_page_hooks']['klusmaat']) ? 'klusmaat' : 'tools.php';
            add_submenu_page($ouder, 'Updates', 'Updates', 'update_plugins', self::PAGINA, [self::class, 'scherm']);
        }, 45);
        foreach (['nu', 'terug', 'auto', 'toegang', 'uitloggen'] as $a) {
            add_action('admin_post_klusmaat_updates_' . $a, [self::class, $a]);
        }
        add_action('admin_notices', [self::class, 'melding']);
    }

    private static function url(): string
    {
        return add_query_arg('page', self::PAGINA, admin_url(isset($GLOBALS['admin_page_hooks']['klusmaat']) || is_plugin_active('klusmaat-core/klusmaat-core.php') ? 'admin.php' : 'tools.php'));
    }

    private static function eis(string $a): void
    {
        if (!current_user_can('update_plugins')) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_updates_' . $a);
    }

    /** @param array{0:bool,1:string} $r */
    private static function klaar(array $r): void
    {
        set_transient('klusmaat_updates_uitslag_' . get_current_user_id(), $r, 300);
        wp_safe_redirect(self::url());
        exit;
    }

    public static function nu(): void
    {
        self::eis('nu');
        self::klaar(Bijwerker::draai(true));
    }

    public static function terug(): void
    {
        self::eis('terug');
        self::klaar(Bijwerker::vorigeTerug());
    }

    public static function auto(): void
    {
        self::eis('auto');
        $aan = empty($_POST['aan']) ? 0 : 1; // phpcs:ignore WordPress.Security.NonceVerification -- gecontroleerd in eis()
        Stand::zet(['auto' => $aan]);
        self::klaar([true, $aan ? 'Updates komen er weer vanzelf op.' : 'Updates komen er niet meer vanzelf op. Je ziet hier wel dat er een klaarstaat.']);
    }

    /** Alleen een echte beheerder gaat over de toegang, niet het account van Claude zelf. */
    private static function eisBeheerder(): void
    {
        if (!current_user_can('promote_users')) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
    }

    public static function toegang(): void
    {
        self::eis('toegang');
        self::eisBeheerder();
        $aan = !empty($_POST['aan']); // phpcs:ignore WordPress.Security.NonceVerification -- gecontroleerd in eis()
        Toegang::zetAan($aan);
        self::klaar([true, $aan ? 'Claude kan weer inloggen.' : 'Claude kan niet meer inloggen en is nu uitgelogd.']);
    }

    public static function uitloggen(): void
    {
        self::eis('uitloggen');
        self::eisBeheerder();
        Toegang::uitloggen();
        self::klaar([true, 'Claude is uitgelogd.']);
    }

    private static function toonToegang(): void
    {
        $s = Stand::alles();
        echo '<h2>Toegang voor Claude</h2><p>' . ($s['toegang'] ? 'Claude kan inloggen om de site na te lopen, zonder jouw wachtwoord. Elke keer geeft hij dat vrij via GitHub. Je krijgt dan bericht op Telegram en na 8 uur stopt het vanzelf.' : 'Staat uit. Claude kan niet inloggen.')
            . ' Gebruikers, wachtwoorden, plugins installeren en algemene WordPress-instellingen kan hij niet wijzigen.</p>';
        echo '<p>Laatst ingelogd: ' . esc_html(self::tijd((int) ($s['toegang_log'][0] ?? 0))) . '. ' . (Toegang::binnen() ? '<strong>Nu ingelogd.</strong>' : 'Nu niet ingelogd.') . '</p>';
        if (current_user_can('promote_users')) {
            // phpcs:disable WordPress.Security.EscapeOutput -- knop() ontsnapt zelf
            echo '<p>' . self::knop('toegang', $s['toegang'] ? 'Toegang uitzetten' : 'Toegang aanzetten', '', '', $s['toegang'] ? '' : '<input type="hidden" name="aan" value="1">');
            echo (Toegang::binnen() ? self::knop('uitloggen', 'Claude nu uitloggen') : '') . '</p>';
            // phpcs:enable
        }
    }

    public static function melding(): void
    {
        if (!current_user_can('update_plugins') || (get_current_screen()->id ?? '') === '' || str_contains((string) get_current_screen()->id, self::PAGINA)) {
            return;
        }
        $s = Stand::alles();
        $h = $s['historie'][0] ?? null;
        $lees = ' <a href="' . esc_url(self::url()) . '">Bekijk het bij Updates.</a>';
        if ($s['overslaan'] && $h && $h['uitslag'] === 'mislukt') {
            echo '<div class="notice notice-error"><p><strong>Een update van Klusmaat is niet gelukt.</strong>' . $lees . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        } elseif ($s['nieuw'] && !$s['auto']) {
            echo '<div class="notice notice-info"><p>Er staat een update van Klusmaat klaar.' . $lees . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        } elseif ($s['contact'] && $s['contact'] < time() - 3 * DAY_IN_SECONDS) {
            echo '<div class="notice notice-warning"><p>Klusmaat heeft al drie dagen niet naar updates kunnen kijken.' . $lees . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    private static function tijd(int $t): string
    {
        return $t > 0 ? wp_date('j F Y, H:i', $t) . ' uur' : 'nog nooit';
    }

    private static function knop(string $a, string $tekst, string $soort = '', string $vraag = '', string $extra = ''): string
    {
        return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:0 8px 8px 0"' . ($vraag !== '' ? ' onsubmit="return confirm(' . esc_attr((string) wp_json_encode($vraag)) . ')"' : '') . '>'
            . '<input type="hidden" name="action" value="klusmaat_updates_' . $a . '">' . wp_nonce_field('klusmaat_updates_' . $a, '_wpnonce', true, false) . $extra
            . '<button class="button ' . $soort . '">' . esc_html($tekst) . '</button></form>';
    }

    public static function scherm(): void
    {
        $s = Stand::alles();
        $k = 'klusmaat_updates_uitslag_' . get_current_user_id();
        $r = get_transient($k);
        delete_transient($k);
        echo '<div class="wrap km-adm"><h1>Updates</h1>';
        if (is_array($r)) {
            echo '<div class="notice notice-' . ($r[0] ? 'success' : 'error') . '"><p>' . nl2br(esc_html($r[1])) . '</p></div>';
        }
        echo '<p>' . ($s['auto'] ? 'Nieuwe versies komen er vanzelf op. Je site kijkt elk uur, zodra er een bezoeker is.' : 'Nieuwe versies komen er <strong>niet</strong> vanzelf op.') . ' Na elke update bezoekt de site haar eigen pagina\'s. Doet er een het niet meer, dan komt de vorige versie terug.</p>';
        echo '<table class="widefat striped" style="max-width:720px"><tbody>';
        foreach ([
            'Nu op de site' => $s['nummer'] ? 'Uitgave ' . $s['nummer'] : 'Nog niet vergeleken',
            'Staat klaar' => $s['nieuw'] ? 'Uitgave ' . $s['nieuw']['nummer'] . ($s['nieuw']['titel'] !== '' ? ': ' . $s['nieuw']['titel'] : '') . ((int) $s['nieuw']['nummer'] === (int) $s['overslaan'] ? ' (overgeslagen)' : '') : 'Niets, je bent bij',
            'Laatst gekeken' => self::tijd((int) $s['gekeken']),
            'Laatste contact met GitHub' => self::tijd((int) $s['contact']),
        ] + ($s['fout'] !== '' ? ['Laatste probleem' => $s['fout']] : []) as $kop => $w) {
            echo '<tr><td><strong>' . esc_html($kop) . '</strong></td><td>' . esc_html($w) . '</td></tr>';
        }
        echo '</tbody></table><p style="margin-top:16px">';
        // phpcs:disable WordPress.Security.EscapeOutput -- knop() ontsnapt zelf
        echo self::knop('nu', 'Nu kijken en bijwerken', 'button-primary');
        echo self::knop('auto', $s['auto'] ? 'Vanzelf bijwerken uitzetten' : 'Vanzelf bijwerken aanzetten', '', '', $s['auto'] ? '' : '<input type="hidden" name="aan" value="1">');
        if (Wissel::kanTerug()) {
            echo self::knop('terug', 'Vorige versie terugzetten', '', 'De vorige versie van de Klusmaat-plugins terugzetten? Klussen, klussers en teksten blijven staan.');
        }
        // phpcs:enable
        echo '</p><p class="description">Bijwerken kan een minuut duren. Laat het scherm zolang open.</p>';
        self::toonToegang();
        echo '<h2>Eerdere updates</h2>';
        if ($s['historie'] === []) {
            echo '<p>Er is nog geen update geweest.</p></div>';
            return;
        }
        echo '<table class="widefat striped km-stapel"><thead><tr><th>Wanneer</th><th>Uitgave</th><th>Uitslag</th><th>Wat</th></tr></thead><tbody>';
        foreach ($s['historie'] as $h) {
            echo '<tr><td data-kop="Wanneer">' . esc_html(self::tijd((int) $h['tijd'])) . '</td><td data-kop="Uitgave">' . (int) $h['nummer'] . '</td><td data-kop="Uitslag">' . esc_html(ucfirst((string) $h['uitslag'])) . '</td><td data-kop="Wat">' . esc_html((string) $h['tekst'])
                . ($h['delen'] ? '<br><span class="description">' . esc_html(implode(', ', $h['delen'])) . '</span>' : '') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
