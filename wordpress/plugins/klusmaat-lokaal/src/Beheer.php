<?php
declare(strict_types=1);

namespace Klusmaat\Lokaal;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;

/** Klusmaat > Lokaal: overzicht van alle plaats- en vakpagina's, met per plaats of vak een eigen bewerkscherm. */
final class Beheer
{
    private const PAGINA = 'klusmaat-lokaal';

    public static function haken(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 20);
        add_action('admin_post_km_lokaal_opslaan', [self::class, 'opslaan']);
        add_filter('manage_edit-' . WpCatalogus::PLAATS . '_columns', [self::class, 'kolommen']);
        add_filter('manage_' . WpCatalogus::PLAATS . '_custom_column', [self::class, 'kolom'], 10, 3);
        add_action(WpCatalogus::PLAATS . '_add_form_fields', static function (): void {
            echo '<p class="description">Na het toevoegen schrijf je de teksten voor deze plaats bij Klusmaat &gt; Lokaal.</p>';
        });
    }

    public static function menu(): void
    {
        add_submenu_page('klusmaat', 'Lokale pagina\'s', 'Lokale pagina\'s', Kern::BEHEER, self::PAGINA, [self::class, 'scherm']);
    }

    private static function link(array $args = []): string
    {
        return add_query_arg(['page' => self::PAGINA] + $args, admin_url('admin.php'));
    }

    // Kolom op het scherm Plaatsen

    /** @param array<string,string> $k */
    public static function kolommen(array $k): array
    {
        return $k + ['km_teksten' => 'Teksten op de site'];
    }

    public static function kolom(mixed $inhoud, string $kolom, int $termId): mixed
    {
        if ($kolom !== 'km_teksten') {
            return $inhoud;
        }
        $t = get_term($termId, WpCatalogus::PLAATS);
        if (!$t instanceof \WP_Term) {
            return $inhoud;
        }
        [$klaar, $totaal] = Gegevens::gevuld($t->slug);
        return '<a href="' . esc_url(self::link(['plaats' => $t->slug])) . '">' . ($klaar === $totaal ? 'Compleet' : '<strong>' . $klaar . ' van ' . $totaal . '</strong> klaar') . '</a>';
    }

    // Opslaan

    public static function opslaan(): void
    {
        if (!current_user_can(Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('km_lokaal_opslaan');
        $p = wp_unslash($_POST);
        update_option(Gegevens::OPTIE, Gegevens::voegSamen($p), false);
        $terug = ['opgeslagen' => 1];
        foreach (['plaats' => 'terug_plaats', 'vak' => 'terug_vak'] as $naam => $veld) {
            if (!empty($p[$veld])) {
                $terug[$naam] = sanitize_key((string) $p[$veld]);
            }
        }
        wp_safe_redirect(self::link($terug));
        exit;
    }

    // Schermen

    public static function scherm(): void
    {
        if (!current_user_can(Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        echo '<div class="wrap km-adm km-lok"><style>.km-lok textarea{width:100%;max-width:60rem}.km-lok .km-vak{background:#fff;border:1px solid #c3c4c7;padding:12px 16px 16px;margin:0 0 16px;max-width:62rem}.km-lok .km-vak h2{margin:.2em 0 .4em;font-size:1.15em}.km-lok .km-goed{color:#00691c;font-weight:600}.km-lok .km-kort{color:#8a2424;font-weight:600}.km-lok .km-kruis td{white-space:nowrap}.km-lok .km-rij{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 16px}@media(max-width:782px){.km-lok .km-kruis.km-stapel tr{display:grid;grid-template-columns:repeat(3,1fr)}.km-lok .km-kruis.km-stapel td:first-child{grid-column:1/-1}}</style>';
        $plaats = isset($_GET['plaats']) ? Gegevens::plaats(sanitize_key(wp_unslash((string) $_GET['plaats']))) : null;
        $vak = isset($_GET['vak']) ? sanitize_key(wp_unslash((string) $_GET['vak'])) : '';
        if ($plaats !== null) {
            self::plaatsScherm($plaats);
        } elseif (isset(Gegevens::BEROEPEN[$vak])) {
            self::vakScherm($vak);
        } else {
            self::overzicht();
        }
        echo '</div>';
    }

    private static function opgeslagen(): void
    {
        if (!empty($_GET['opgeslagen'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Opgeslagen.</p></div>';
        }
    }

    private static function formulier(array $verborgen = []): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_lokaal_opslaan">';
        wp_nonce_field('km_lokaal_opslaan');
        foreach ($verborgen as $n => $v) {
            echo '<input type="hidden" name="' . esc_attr($n) . '" value="' . esc_attr($v) . '">';
        }
    }

    private static function overzicht(): void
    {
        $o = Gegevens::opties();
        $plaatsen = Gegevens::plaatsen();
        $inIndex = 0;
        $klaar = 0;
        $totaal = 0;
        $rijen = '';
        foreach ($plaatsen as $p) {
            $rijen .= '<tr><td><strong><a href="' . esc_url(self::link(['plaats' => $p['slug']])) . '">' . esc_html($p['naam']) . '</a></strong></td>';
            foreach (Gegevens::BEROEPEN as $b => $def) {
                $w = Gegevens::woorden((string) ($o['combo'][$b . '|' . $p['slug']] ?? ''));
                $index = Gegevens::indexeerbaar($b, $p['slug'])[0];
                $goed = $w >= $o['min_woorden'];
                $totaal++;
                $klaar += $goed ? 1 : 0;
                $inIndex += $index ? 1 : 0;
                $rijen .= '<td><a href="' . esc_url(self::link(['plaats' => $p['slug']]) . '#vak-' . $b) . '" class="' . ($goed ? 'km-goed' : 'km-kort') . '">' . ($goed ? 'Tekst klaar' : ($w === 0 ? 'Leeg' : $w . ' woorden')) . '</a>' . ($index ? '<br><small>Mag in Google</small>' : '') . '</td>';
            }
            $rijen .= '</tr>';
        }
        $rijen .= '<tr><td><strong>Algemeen</strong></td>';
        foreach (array_keys(Gegevens::BEROEPEN) as $b) {
            $goed = Gegevens::indexeerbaar($b, null)[0];
            $rijen .= '<td><a href="' . esc_url(self::link(['vak' => $b])) . '" class="' . ($goed ? 'km-goed' : 'km-kort') . '">' . ($goed ? 'Tekst klaar' : 'Te kort') . '</a>' . ($goed ? '<br><small>Mag in Google</small>' : '') . '</td>';
        }
        $rijen .= '</tr>';

        echo '<h1>Lokale pagina\'s</h1>';
        self::opgeslagen();
        echo '<p><strong>' . $klaar . ' van ' . $totaal . '</strong> plaatspagina\'s hebben genoeg eigen tekst. Kies een plaats om de teksten te lezen of aan te passen.</p>';
        echo '<table class="widefat striped km-kruis"><thead><tr><th>Plaats</th>';
        foreach (Gegevens::BEROEPEN as $def) {
            echo '<th>' . esc_html($def[0]) . '</th>';
        }
        echo '</tr></thead><tbody>' . $rijen . '</tbody></table>';
        echo '<h2>Wanneer komt een pagina in Google?</h2><p style="max-width:60rem">Een plaatspagina mag in Google als hij genoeg eigen tekst heeft én er een goedgekeurde klusser is voor die plaats en dat vak. Nu zijn dat er ' . $inIndex . '. Bezoekers van de site kunnen alle pagina\'s gewoon openen. Zo ziet Google geen stapel pagina\'s zonder aanbod.</p>';
        self::formulier();
        echo '<p><label>Minimaal aantal woorden per plaatspagina <input type="number" name="min_woorden" value="' . (int) $o['min_woorden'] . '" min="40" max="1000" class="small-text"></label></p><p><label>Minimaal aantal woorden per algemene vakpagina <input type="number" name="min_woorden_hub" value="' . (int) $o['min_woorden_hub'] . '" min="20" max="1000" class="small-text"></label></p>';
        echo '<p><button class="button" type="submit">Grenzen opslaan</button></p></form>';
        echo '<p><a class="button" href="' . esc_url(admin_url('edit-tags.php?taxonomy=' . WpCatalogus::PLAATS . '&post_type=klusmaat_klus')) . '">Plaats toevoegen of hernoemen</a></p>';
    }

    /** Knoppen om naar een andere plaats of een ander vak te gaan. */
    private static function wissel(string $actief): void
    {
        echo '<p><a href="' . esc_url(self::link()) . '">&larr; Alle lokale pagina\'s</a></p><div class="km-rij">';
        foreach (Gegevens::plaatsen() as $p) {
            echo '<a class="button' . ($actief === $p['slug'] ? ' button-primary" aria-current="page' : '') . '" href="' . esc_url(self::link(['plaats' => $p['slug']])) . '">' . esc_html($p['naam']) . '</a>';
        }
        echo '</div>';
    }

    private static function tekstveld(string $naam, string $id, string $tekst, int $min, int $rijen, string $label): void
    {
        $w = Gegevens::woorden($tekst);
        echo '<label class="screen-reader-text" for="' . esc_attr($id) . '">' . esc_html($label) . '</label><textarea id="' . esc_attr($id) . '" name="' . esc_attr($naam) . '" rows="' . $rijen . '" data-min="' . $min . '">' . esc_textarea($tekst) . '</textarea>';
        echo '<p class="description"><span data-telt="' . esc_attr($id) . '">' . $w . '</span> woorden' . ($min > 0 ? ', minimaal ' . $min . ' nodig' : '') . '. Een lege regel begint een nieuwe alinea.</p>';
    }

    private static function plaatsScherm(array $p): void
    {
        $o = Gegevens::opties();
        echo '<h1>Teksten voor ' . esc_html($p['naam']) . '</h1>';
        self::opgeslagen();
        self::wissel($p['slug']);
        self::formulier(['terug_plaats' => $p['slug']]);
        echo '<div class="km-vak"><h2>Over ' . esc_html($p['naam']) . '</h2><p>Staat onder "Klussen in ' . esc_html($p['naam']) . '" op alle pagina\'s van deze plaats.</p>';
        self::tekstveld('plaats[' . $p['slug'] . ']', 'km-over', (string) ($o['plaats'][$p['slug']] ?? ''), 0, 4, 'Over ' . $p['naam']);
        echo '</div>';
        foreach (Gegevens::BEROEPEN as $b => $def) {
            [$mag, $reden] = Gegevens::indexeerbaar($b, $p['slug']);
            $n = Gegevens::klussers($b, $p['id']);
            echo '<div class="km-vak" id="vak-' . esc_attr($b) . '"><h2>' . esc_html($def[0] . ' in ' . $p['naam']) . '</h2><p><a href="' . esc_url(Pagina::url($b, $p['slug'])) . '" target="_blank">Bekijk de pagina</a> &middot; ' . $n . ($n === 1 ? ' goedgekeurde klusser' : ' goedgekeurde klussers') . ' &middot; ' . ($mag ? '<span class="km-goed">Mag in Google</span>' : 'Nog niet in Google: ' . esc_html($reden)) . '</p>';
            self::tekstveld('combo[' . $b . '|' . $p['slug'] . ']', 'km-t-' . $b, (string) ($o['combo'][$b . '|' . $p['slug']] ?? ''), (int) $o['min_woorden'], 10, $def[0] . ' in ' . $p['naam']);
            echo '</div>';
        }
        echo '<p><button class="button button-primary button-hero" type="submit">Teksten voor ' . esc_html($p['naam']) . ' opslaan</button></p></form>';
        self::teller();
    }

    private static function vakScherm(string $b): void
    {
        $o = Gegevens::opties();
        $def = Gegevens::BEROEPEN[$b];
        echo '<h1>' . esc_html($def[0]) . ': algemene pagina</h1>';
        self::opgeslagen();
        self::wissel('');
        self::formulier(['terug_vak' => $b]);
        echo '<div class="km-vak"><p><a href="' . esc_url(Pagina::url($b)) . '" target="_blank">Bekijk de pagina</a></p>';
        self::tekstveld('beroep[' . $b . ']', 'km-vaktekst', (string) ($o['beroep'][$b] ?? ''), (int) $o['min_woorden_hub'], 10, $def[0]);
        echo '</div><p><button class="button button-primary button-hero" type="submit">Opslaan</button></p></form>';
        self::teller();
    }

    /** Telt woorden mee tijdens het typen. */
    private static function teller(): void
    {
        echo "<script>document.querySelectorAll('.km-lok textarea[data-min]').forEach(function(t){var s=document.querySelector('[data-telt=\"'+t.id+'\"]');var f=function(){var n=(t.value.match(/\\p{L}[\\p{L}\\p{N}'-]*/gu)||[]).length;s.textContent=n;s.className=+t.dataset.min&&n<+t.dataset.min?'km-kort':'';};t.addEventListener('input',f);f();});</script>";
    }
}
