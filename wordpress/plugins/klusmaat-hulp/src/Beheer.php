<?php
declare(strict_types=1);

namespace Klusmaat\Hulp;

/** Klusmaat > Zoekvragen: wat bezoekers zochten zonder antwoord, en eigen zoekwoorden per klusvraag. */
final class Beheer
{
    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Zoekvragen', 'Zoekvragen', 'manage_options', 'klusmaat-hulp', [self::class, 'scherm']);
        }, 20);
        add_action('admin_post_klusmaat_hulp', [self::class, 'bewaar']);
    }

    public static function bewaar(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Geen toegang.', 403);
        }
        check_admin_referer('klusmaat_hulp');
        if (isset($_POST['wis'])) {
            delete_option(Pagina::GEMIST);
        } else {
            $uit = [];
            foreach (array_keys(Vragen::LIJST) as $slug) {
                $ruw = sanitize_textarea_field(wp_unslash((string) ($_POST['woorden'][$slug] ?? '')));
                $zinnen = array_values(array_filter(array_map([Zoek::class, 'normaal'], explode(',', $ruw))));
                if ($zinnen !== []) {
                    $uit[$slug] = array_slice($zinnen, 0, 50);
                }
            }
            update_option(Pagina::WOORDEN, $uit, false);
        }
        wp_safe_redirect(admin_url('admin.php?page=klusmaat-hulp&bewaard=1'));
        exit;
    }

    /** @param array<string,mixed> $v @return list<string> */
    private static function vast(array $v): array
    {
        $w = $v['woorden'] ?? [];
        foreach ($v['varianten'] ?? [] as $variant) {
            $w = array_merge($w, (array) ($variant[0] ?? []));
        }
        return array_values(array_unique($w));
    }

    public static function scherm(): void
    {
        $gemist = get_option(Pagina::GEMIST, []);
        $gemist = is_array($gemist) ? $gemist : [];
        arsort($gemist);
        $extra = Pagina::extra();
        echo '<div class="wrap"><h1>Zoekvragen</h1>';
        if (isset($_GET['bewaard'])) {
            echo '<div class="notice notice-success"><p>Opgeslagen.</p></div>';
        }
        echo '<h2>Gezocht zonder antwoord</h2><p>Voeg een term toe aan de goede klusvraag hieronder. Termen met cijfers of een e-mailadres bewaren we niet.</p>';
        if ($gemist === []) {
            echo '<p>Nog niets.</p>';
        } else {
            echo '<table class="widefat striped" style="max-width:520px"><thead><tr><th>Zoekterm</th><th>Keer</th></tr></thead><tbody>';
            foreach (array_slice($gemist, 0, 50, true) as $term => $n) {
                echo '<tr><td>' . esc_html((string) $term) . '</td><td>' . (int) $n . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_hulp">';
        wp_nonce_field('klusmaat_hulp');
        echo '<p><button class="button" name="wis" value="1">Lijst wissen</button></p><h2>Zoekwoorden per klusvraag</h2><p>Elke klusvraag kent al vaste zoekwoorden; die staan eronder. Het vak is alleen voor extra woorden die je zelf wilt toevoegen, gescheiden door komma\'s. Leeg laten mag.</p><table class="form-table">';
        foreach (Vragen::LIJST as $slug => $v) {
            echo '<tr><th><label for="w-' . esc_attr($slug) . '">' . esc_html($v['naam']) . '</label></th><td><textarea id="w-' . esc_attr($slug) . '" name="woorden[' . esc_attr($slug) . ']" rows="2" class="large-text" placeholder="Extra woorden, niet verplicht">' . esc_textarea(implode(', ', $extra[$slug] ?? [])) . '</textarea><p class="description"><strong>Kent al:</strong> ' . esc_html(implode(', ', self::vast($v))) . '</p><a href="' . esc_url(Pagina::url($slug)) . '">Bekijk pagina</a></td></tr>';
        }
        echo '</table>';
        submit_button('Opslaan', 'primary', 'opslaan');
        echo '</form></div>';
    }
}
