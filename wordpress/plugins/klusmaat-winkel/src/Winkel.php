<?php

namespace Klusmaat\Winkel;

/** Instellingen, beheerscherm en de links in de artikelen. */
final class Winkel
{
    private const OPTIE = 'klusmaat_winkel';

    public static function haken(): void
    {
        add_filter('klusmaat_artikel_item', [self::class, 'item'], 10, 2);
        add_filter('klusmaat_artikel_benodigd_na', [self::class, 'uitleg']);
        add_action('admin_menu', [self::class, 'menu'], 30);
        add_action('admin_post_klusmaat_winkel', [self::class, 'opslaan']);
    }

    /** @return array{naam:string,zoek:string,om:string,items:array<string,array{term:string,url:string}>} */
    private static function instellingen(): array
    {
        $o = get_option(self::OPTIE, []);
        $o = is_array($o) ? $o : [];
        return $o + ['naam' => 'Praxis', 'zoek' => Link::ZOEK_PRAXIS, 'om' => '', 'items' => []];
    }

    public static function item(string $html, string $item): string
    {
        $o = self::instellingen();
        $e = $o['items'][$item] ?? ['term' => '', 'url' => ''];
        $url = Link::maak($item, $e['term'], $e['url'], $o['zoek'], $o['om']);
        if ($url === '') {
            return $html;
        }
        $rel = ($o['om'] !== '' ? 'sponsored ' : '') . 'nofollow noopener';
        return '<a class="km-winkellink" href="' . esc_url($url) . '" target="_blank" rel="' . $rel . '">' . $html
            . '<span class="screen-reader-text"> bij ' . esc_html($o['naam']) . ' (opent in een nieuw tabblad)</span></a>';
    }

    public static function uitleg(string $h): string
    {
        $o = self::instellingen();
        $tekst = $o['om'] !== ''
            ? 'Dit zijn advertentielinks naar ' . $o['naam'] . '. Koop je iets, dan kan Klusmaat een vergoeding krijgen. Jij betaalt niet meer.'
            : 'De links gaan naar ' . $o['naam'] . '.';
        return $h . '<p class="km-winkeluitleg">' . esc_html($tekst) . '</p>';
    }

    public static function menu(): void
    {
        add_submenu_page('klusmaat', 'Winkel', 'Winkel', 'manage_options', 'klusmaat-winkel', [self::class, 'scherm']);
    }

    /** Alle namen van gereedschap en materiaal uit de artikelen. */
    private static function namen(): array
    {
        $namen = [];
        foreach (get_posts(['post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_km_artikel', 'fields' => 'ids']) as $id) {
            $g = get_post_meta($id, '_km_artikel', true);
            foreach (['gereedschap', 'materiaal'] as $k) {
                foreach ((array) ($g[$k] ?? []) as $n) {
                    $namen[(string) $n] = true;
                }
            }
        }
        $namen = array_keys($namen);
        natcasesort($namen);
        return $namen;
    }

    public static function scherm(): void
    {
        $o = self::instellingen();
        echo '<div class="wrap"><h1>Winkel</h1><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('klusmaat_winkel');
        echo '<input type="hidden" name="action" value="klusmaat_winkel"><table class="form-table">';
        foreach ([
            'naam' => ['Naam van de winkel', ''],
            'zoek' => ['Zoeklink', 'Zet {term} op de plek van het zoekwoord. Eigen winkel: bijvoorbeeld /winkel/?s={term}'],
            'om' => ['Affiliatelink', 'Leeg tot je een samenwerking hebt. Praxis loopt via Awin: https://www.awin1.com/cread.php?awinmid=12222&awinaffid=JOUW-NUMMER&ued={url}'],
        ] as $k => [$label, $hulp]) {
            echo '<tr><th scope="row"><label for="km-' . $k . '">' . esc_html($label) . '</label></th><td><input class="large-text" id="km-' . $k . '" name="' . $k . '" value="' . esc_attr($o[$k]) . '"><p class="description">' . esc_html($hulp) . '</p></td></tr>';
        }
        echo '</table><h2>Per artikel</h2><p>Vul een productlink in om precies naar dat product te linken. Leeg is zoeken op het zoekwoord.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Naam in het blog</th><th>Zoekwoord</th><th>Vaste productlink</th></tr></thead><tbody>';
        foreach (self::namen() as $i => $n) {
            $e = $o['items'][$n] ?? ['term' => '', 'url' => ''];
            echo '<tr><td>' . esc_html($n) . '<input type="hidden" name="n[' . $i . ']" value="' . esc_attr($n) . '"></td>'
                . '<td><input name="t[' . $i . ']" value="' . esc_attr($e['term']) . '" placeholder="' . esc_attr(Link::zoekterm($n) ?: 'geen link') . '"></td>'
                . '<td><input class="large-text" type="url" name="u[' . $i . ']" value="' . esc_attr($e['url']) . '"></td></tr>';
        }
        echo '</tbody></table>';
        submit_button('Opslaan');
        echo '</form></div>';
    }

    public static function opslaan(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_winkel');
        $p = wp_unslash($_POST);
        // {term} en {url} zouden door esc_url_raw verdwijnen, dus alleen tekst schoonmaken en het begin controleren.
        $sjabloon = static function (string $v): string {
            $v = trim(sanitize_text_field($v));
            return preg_match('#^(https://|/(?!/))#', $v) ? $v : '';
        };
        $items = [];
        foreach ((array) ($p['n'] ?? []) as $i => $n) {
            $term = sanitize_text_field((string) ($p['t'][$i] ?? ''));
            $url = esc_url_raw((string) ($p['u'][$i] ?? ''), ['https', 'http']);
            if ($term !== '' || $url !== '') {
                $items[sanitize_text_field((string) $n)] = ['term' => $term, 'url' => $url];
            }
        }
        update_option(self::OPTIE, [
            'naam' => sanitize_text_field((string) ($p['naam'] ?? '')) ?: 'Praxis',
            'zoek' => $sjabloon((string) ($p['zoek'] ?? '')) ?: Link::ZOEK_PRAXIS,
            'om' => $sjabloon((string) ($p['om'] ?? '')),
            'items' => $items,
        ], false);
        wp_safe_redirect(admin_url('admin.php?page=klusmaat-winkel'));
        exit;
    }
}
