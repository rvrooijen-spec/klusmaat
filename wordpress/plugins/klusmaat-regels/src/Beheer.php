<?php
declare(strict_types=1);

namespace Klusmaat\Regels;

use Klusmaat\Core\Wp\Platform;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;

/** Klusmaat > Meldingen: lezen en afhandelen, met uitleg aan de melder. */
final class Beheer
{
    private const PAGINA = 'klusmaat-meldingen';

    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            $n = self::open();
            add_submenu_page('klusmaat', 'Meldingen', 'Meldingen' . ($n > 0 ? ' <span class="awaiting-mod">' . $n . '</span>' : ''), Kern::BEHEER, self::PAGINA, [self::class, 'scherm']);
        }, 13);
        add_action('admin_post_km_melding', [self::class, 'besluit']);
        add_filter('klusmaat_telegram_menu', static function (array $m): array {
            $n = self::open();
            $m['regels'][] = 'Meldingen die wachten: ' . $n;
            return $m;
        }, 12);
    }

    private static function open(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Meldpunt::tabel() . " WHERE besluit = ''");
    }

    public static function besluit(): void
    {
        if (!current_user_can(Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('km_melding');
        $goed = Meldpunt::besluit(absint($_POST['id'] ?? 0), sanitize_key((string) ($_POST['besluit'] ?? '')), sanitize_textarea_field(wp_unslash((string) ($_POST['uitleg'] ?? ''))), get_current_user_id());
        wp_safe_redirect(add_query_arg(['page' => self::PAGINA, 'km_melding' => rawurlencode($goed ? 'Afgehandeld.' : 'Kies een besluit en leg het uit in minstens 10 tekens.'), 'km_soort' => $goed ? 'goed' : 'fout'], admin_url('admin.php')));
        exit;
    }

    public static function scherm(): void
    {
        global $wpdb;
        echo '<div class="wrap km-adm"><h1>Meldingen</h1><p>Hier komen meldingen en klachten binnen via <a href="' . esc_url(Meldpunt::url()) . '">het meldformulier</a>. Handel elke melding af binnen 14 dagen en leg je besluit uit. De melder krijgt die uitleg per mail.</p>';
        if (Platform::mist() !== []) {
            echo '<div class="notice notice-warning inline"><p>De voorwaarden en de privacyverklaring staan op de site, maar je bedrijfsgegevens ontbreken nog. <a href="' . esc_url(admin_url('admin.php?page=klusmaat-instellingen')) . '">Vul ze in</a>. Laat de teksten nakijken door een jurist voordat Klusmaat open gaat.</p></div>';
        }
        $lijst = (array) $wpdb->get_results('SELECT * FROM ' . Meldpunt::tabel() . " ORDER BY besluit = '' DESC, id DESC LIMIT 100", ARRAY_A);
        if ($lijst === []) {
            echo '<p>Er zijn geen meldingen.</p></div>';
            return;
        }
        foreach ($lijst as $m) {
            $dagen = (int) floor((time() - (int) strtotime($m['aangemaakt_op'] . ' UTC')) / DAY_IN_SECONDS);
            echo '<div class="km-kaart"><h2>Melding ' . (int) $m['id'] . ': ' . esc_html(Meldpunt::SOORTEN[$m['soort']] ?? $m['soort']) . '</h2><p class="km-klein">' . esc_html(Weergave::datum((string) $m['aangemaakt_op'])) . ($m['besluit'] === '' ? '. ' . ($dagen > 14 ? '<strong>Te laat: al ' . $dagen . ' dagen.</strong>' : 'Nog ' . (14 - $dagen) . ' dagen.') : '') . '</p>';
            echo ($m['waar'] !== '' ? '<p><strong>Waar:</strong> ' . esc_html((string) $m['waar']) . '</p>' : '') . '<p>' . nl2br(esc_html((string) $m['tekst'])) . '</p>';
            echo '<p><strong>Van:</strong> ' . esc_html(trim($m['naam'] . ' ' . $m['email']) ?: 'niet ingevuld') . '</p>';
            if ($m['besluit'] !== '') {
                echo '<p><strong>' . esc_html(Meldpunt::BESLUITEN[$m['besluit']] ?? '') . '</strong> op ' . esc_html(Weergave::datum((string) $m['besloten_op'])) . '<br>' . nl2br(esc_html((string) $m['uitleg'])) . '</p></div>';
                continue;
            }
            $id = (int) $m['id'];
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_melding"><input type="hidden" name="id" value="' . $id . '">';
            wp_nonce_field('km_melding');
            echo '<p><label for="b' . $id . '">Besluit</label><br><select id="b' . $id . '" name="besluit" required><option value="">Kies een besluit</option>';
            foreach (Meldpunt::BESLUITEN as $k => $t) {
                echo '<option value="' . esc_attr($k) . '">' . esc_html($t) . '</option>';
            }
            echo '</select></p><p><label for="u' . $id . '">Uitleg' . ($m['email'] !== '' ? ' aan de melder' : '') . '</label><br><textarea id="u' . $id . '" name="uitleg" rows="4" class="large-text" required minlength="10" maxlength="3000"></textarea></p><p><button class="button button-primary">Afhandelen</button></p></form></div>';
        }
        echo '</div>';
    }
}
