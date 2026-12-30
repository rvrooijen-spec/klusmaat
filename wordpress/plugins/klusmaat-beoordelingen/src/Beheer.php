<?php
declare(strict_types=1);

namespace Klusmaat\Beoordelingen;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;
use Klusmaat\Core\Wp\WpCatalogus;

/** Klusmaat > Beoordelingen: lezen, met een reden laten vervallen, en instellen. */
final class Beheer
{
    private const PAGINA = 'klusmaat-beoordelingen';

    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Beoordelingen', 'Beoordelingen', Kern::BEHEER, self::PAGINA, [self::class, 'scherm']);
        }, 12);
        add_action('admin_post_km_beoordeling_instellen', [self::class, 'instellen']);
        add_action('admin_post_km_beoordeling_wijzig', [self::class, 'wijzig']);
        add_action('admin_post_km_beoordeling_toelaten', [self::class, 'toelaten']);
        add_filter('klusmaat_beheer_klusser_blokken', [self::class, 'blok'], 5, 2);
        add_filter('klusmaat_beheer_klusser_regel', static function (string $h, int $uid): string {
            $g = Opslag::gemiddelde($uid);
            if ($g['aantal'] === 0) {
                return $h;
            }
            return $h . '<br><a href="' . esc_url(self::url(['klusser' => $uid])) . '">' . esc_html(Instellingen::tekst($g['gemiddeld'])) . ' (' . $g['aantal'] . ')</a>' . (get_user_meta($uid, Opslag::LAAG, true) ? ' <strong style="color:#8a2424">' . (Opslag::opPauze($uid) ? 'In beoordeling' : 'Onder de drempel') . '</strong>' : '');
        }, 5, 2);
        add_action('admin_notices', [self::class, 'melding']);
        add_filter('klusmaat_logboek_acties', static fn (array $a): array => $a + ['beoordeling_gegeven' => 'Beoordeling gegeven', 'beoordeling_gewijzigd' => 'Beoordeling: telt wel of niet mee', 'beoordeling_verwijderd' => 'Beoordeling verwijderd', 'klusser_weer_toegelaten' => 'Klusser weer toegelaten', 'klusser_onder_drempel' => 'Klusser onder de drempel']);
    }

    private static function url(array $a = []): string
    {
        return add_query_arg(['page' => self::PAGINA] + $a, admin_url('admin.php'));
    }

    /** @return list<int> */
    private static function laag(): array
    {
        return array_map('intval', get_users(['meta_key' => Opslag::LAAG, 'fields' => 'ID', 'number' => 50]));
    }

    public static function melding(): void
    {
        $s = get_current_screen();
        if (!current_user_can(Kern::BEHEER) || !$s || !str_contains((string) $s->id, 'klusmaat') || ($ids = self::laag()) === []) {
            return;
        }
        $namen = array_map(static function (int $uid): string {
            $u = get_userdata($uid);
            return '<a href="' . esc_url(self::url(['klusser' => $uid])) . '">' . esc_html($u ? $u->display_name : 'Klusser ' . $uid) . '</a>';
        }, $ids);
        echo '<div class="notice notice-warning"><p><strong>Onder je drempel van ' . esc_html(Instellingen::tekst(Instellingen::alle()['drempel'])) . ':</strong> ' . implode(', ', $namen) . '. ' . (Instellingen::alle()['pauze'] ? 'Wie "In beoordeling" is, krijgt geen nieuwe klussen tot jij hem weer toelaat. ' : '') . 'Neem contact op en kijk samen wat er beter kan.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- namen zijn hierboven ontsnapt
    }

    private static function eis(string $nonce): void
    {
        if (!current_user_can(Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer($nonce);
    }

    public static function instellen(): void
    {
        self::eis('km_beoordeling_instellen');
        $p = wp_unslash($_POST);
        // De drempel wordt ingevuld in de schaal die op het scherm stond.
        if (($p['schaal_was'] ?? '') === 'sterren') {
            $p['drempel'] = 2 * (float) str_replace(',', '.', (string) ($p['drempel'] ?? 3));
        }
        update_option(Instellingen::OPTIE, Instellingen::schoon($p + ['bij_klant' => 0, 'openbaar' => 0, 'pauze' => 0, 'herinnering' => 0]), false);
        Opslag::toetsAlles();
        wp_safe_redirect(self::url(['ok' => 1]));
        exit;
    }

    public static function wijzig(): void
    {
        self::eis('km_beoordeling_wijzig');
        $p = wp_unslash($_POST);
        $goed = Opslag::zetStatus(absint($p['id'] ?? 0), (string) ($p['status'] ?? ''), (string) ($p['reden'] ?? ''), get_current_user_id());
        wp_safe_redirect(self::url(array_filter([$goed ? 'ok' : 'reden' => 1, 'klusser' => absint($p['terug'] ?? 0)])));
        exit;
    }

    public static function toelaten(): void
    {
        self::eis('km_beoordeling_toelaten');
        $uid = absint($_POST['klusser'] ?? 0);
        if (Opslag::opPauze($uid)) {
            Opslag::laatToe($uid, get_current_user_id());
        }
        wp_safe_redirect(admin_url('admin.php?page=klusmaat-klussers&klusser=' . $uid));
        exit;
    }

    /** Op het scherm van één klusser. */
    public static function blok(string $h, int $uid): string
    {
        $g = Opslag::gemiddelde($uid);
        $h .= '<div class="km-kaart"><h2>Beoordelingen</h2><p>' . ($g['aantal'] === 0 ? 'Nog geen beoordelingen.' : 'Gemiddeld <strong>' . esc_html(Instellingen::tekst($g['gemiddeld'])) . '</strong> uit ' . $g['aantal'] . '. <a href="' . esc_url(self::url(['klusser' => $uid])) . '">Bekijk ze</a>') . '</p>';
        if (Opslag::opPauze($uid)) {
            $h .= '<p><strong>In beoordeling.</strong> Deze klusser krijgt geen nieuwe klussen. Laat hem weer toe na jullie gesprek, of blokkeer hem in de lijst met klussers. Komt er daarna weer een lage beoordeling bij, dan begint dit opnieuw.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_beoordeling_toelaten"><input type="hidden" name="klusser" value="' . $uid . '">' . wp_nonce_field('km_beoordeling_toelaten', '_wpnonce', true, false) . '<button class="button button-primary">Weer toelaten</button></form>';
        }
        return $h . '</div>';
    }

    public static function scherm(): void
    {
        $i = Instellingen::alle();
        $ster = Instellingen::sterren();
        $uid = absint($_GET['klusser'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification
        $u = $uid ? get_userdata($uid) : null;
        echo '<div class="wrap km-adm"><h1>Beoordelingen' . ($u ? ' van ' . esc_html($u->display_name) : '') . '</h1>';
        if (isset($_GET['ok'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-success is-dismissible"><p>Opgeslagen.</p></div>';
        }
        if (isset($_GET['reden'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-error"><p>Niet opgeslagen. Kies een reden als een beoordeling niet mag meetellen.</p></div>';
        }
        echo '<p>Het cijfer en de tekst van een klant kun je niet aanpassen. Dat vraagt de ACM. Je kunt een beoordeling wel laten vervallen, maar alleen met een van de vaste redenen. Een laag cijfer is geen reden.</p>';
        if ($u) {
            $g = Opslag::gemiddelde($uid);
            echo '<p><a href="' . esc_url(self::url()) . '">&larr; Alle beoordelingen</a></p><p>Gemiddeld <strong>' . esc_html(Instellingen::tekst($g['gemiddeld'])) . '</strong> uit ' . $g['aantal'] . '. <a href="' . esc_url(admin_url('admin.php?page=klusmaat-klussers&klusser=' . $uid)) . '">Naar deze klusser</a></p>';
        }
        $lijst = Opslag::lijst($uid, '', 100);
        if ($lijst === []) {
            echo '<p>Nog geen beoordelingen. Een klant kan beoordelen zodra hij zijn klus sluit.</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th>Klusser</th><th>Klus</th><th>Klant</th><th>Beoordeling</th></tr></thead><tbody>';
            foreach ($lijst as $r) {
                $k = get_userdata((int) $r['user_id']);
                echo '<tr><td><a href="' . esc_url(self::url(['klusser' => (int) $r['user_id']])) . '"><strong>' . esc_html($k ? $k->display_name : 'Verwijderd') . '</strong></a></td>';
                echo '<td>Nr ' . (int) $r['aanvraag_id'] . '<br>' . esc_html($r['klustype_id'] ? WpCatalogus::naam((int) $r['klustype_id'], WpCatalogus::KLUSTYPE) . ' in ' . WpCatalogus::naam((int) $r['plaats_id'], WpCatalogus::PLAATS) : '-') . '<br><span class="km-klein">' . esc_html(Weergave::datum((string) $r['aangemaakt_op'])) . '</span></td>';
                echo '<td>' . esc_html((string) ($r['klant'] ?: 'Gewist')) . '</td><td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:block"><input type="hidden" name="action" value="km_beoordeling_wijzig"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="terug" value="' . $uid . '">' . wp_nonce_field('km_beoordeling_wijzig', '_wpnonce', true, false);
                echo '<p><strong>' . (int) $r['cijfer'] . ' van 10</strong></p>' . ($r['tekst'] !== '' ? '<p>' . nl2br(esc_html((string) $r['tekst'])) . '</p>' : '') . '<p><label class="screen-reader-text" for="st-' . (int) $r['id'] . '">Status</label><select id="st-' . (int) $r['id'] . '" name="status">';
                foreach (Opslag::STATUS as $s => $naam) {
                    echo '<option value="' . esc_attr($s) . '"' . selected($r['status'], $s, false) . '>' . esc_html($naam) . '</option>';
                }
                echo '</select> <label class="screen-reader-text" for="rd-' . (int) $r['id'] . '">Reden als hij niet meetelt</label><select id="rd-' . (int) $r['id'] . '" name="reden"><option value="">Reden, als hij niet meetelt</option>';
                foreach (Opslag::REDENEN as $s => $naam) {
                    echo '<option value="' . esc_attr($s) . '"' . selected($r['reden'], $s, false) . '>' . esc_html($naam) . '</option>';
                }
                echo '</select> <button class="button">Opslaan</button></p></form></td></tr>';
            }
            echo '</tbody></table>';
        }
        if ($u) {
            echo '</div>';
            return;
        }

        echo '<h2>Instellingen</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_beoordeling_instellen"><input type="hidden" name="schaal_was" value="' . esc_attr($i['schaal']) . '">';
        wp_nonce_field('km_beoordeling_instellen');
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row">Waarmee beoordelen klanten?</th><td><fieldset><label><input type="radio" name="schaal" value="cijfer"' . checked($ster, false, false) . '> Een cijfer van 1 tot 10</label><br><label><input type="radio" name="schaal" value="sterren"' . checked($ster, true, false) . '> 1 tot 5 sterren</label><p class="description">Wisselen kan altijd. Bestaande beoordelingen rekenen mee.</p></fieldset></td></tr>';
        echo '<tr><th scope="row">Wie ziet het cijfer?</th><td><fieldset><label><input type="checkbox" name="bij_klant" value="1"' . checked($i['bij_klant'], 1, false) . '> De klant, zodra die klusser zijn klus oppakt</label><br><label><input type="checkbox" name="openbaar" value="1"' . checked($i['openbaar'], 1, false) . '> Iedereen, op het bedrijfsprofiel</label><p class="description">Van teksten komen alleen die met "' . esc_html(Opslag::STATUS['zichtbaar']) . '" op het profiel.</p></fieldset></td></tr>';
        echo '<tr><th scope="row">Onder de drempel</th><td><label><input type="checkbox" name="pauze" value="1"' . checked($i['pauze'], 1, false) . '> Zet de klusser op "In beoordeling"</label><p class="description">Hij krijgt dan geen nieuwe klussen tot jij hem weer toelaat. Wat hij al heeft opgepakt, blijft staan. Uit: je krijgt alleen bericht.</p></td></tr>';
        echo '<tr><th scope="row">Herinnering</th><td><label><input type="checkbox" name="herinnering" value="1"' . checked($i['herinnering'], 1, false) . '> Vraag het na een week nog één keer</label></td></tr>';
        foreach ([
            ['drempel', 'Waarschuw onder', number_format($i['drempel'] / ($ster ? 2 : 1), 1, '.', ''), $ster ? 'In sterren, van 1 tot 5.' : 'In cijfers, van 1 tot 10.', 'step="0.1" min="1" max="' . ($ster ? 5 : 10) . '"'],
            ['min_drempel', 'Waarschuw vanaf dit aantal beoordelingen', (string) $i['min_drempel'], 'Zo telt één boze klant niet meteen te zwaar.', 'min="1" max="50"'],
            ['min_tonen', 'Toon het cijfer vanaf dit aantal beoordelingen', (string) $i['min_tonen'], '', 'min="1" max="50"'],
            ['mail_na_dagen', 'Vraag om een beoordeling na dit aantal dagen', (string) $i['mail_na_dagen'], 'Alleen als de klant zijn klus zelf sluit en nog niet heeft beoordeeld. Werkt zodra mail aan staat.', 'min="0" max="30"'],
        ] as [$n, $l, $v, $hulp, $attr]) {
            echo '<tr><th scope="row"><label for="' . $n . '">' . esc_html($l) . '</label></th><td><input id="' . $n . '" name="' . $n . '" type="number" ' . $attr . ' class="small-text" value="' . esc_attr($v) . '">' . ($hulp !== '' ? '<p class="description">' . esc_html($hulp) . '</p>' : '') . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- vaste attributen
        }
        echo '</tbody></table><p><button class="button button-primary">Opslaan</button></p></form></div>';
    }
}
