<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;

/** Klusmaat > Gesprekken. Je ziet dat er een gesprek is. Lezen kan alleen na een melding, en dat komt in het logboek. */
final class Beheer
{
    private const PAGINA = 'klusmaat-gesprekken';

    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Gesprekken', 'Gesprekken', Kern::BEHEER, self::PAGINA, [self::class, 'scherm']);
        }, 12);
        add_action('admin_post_km_gesprekken_instellen', [self::class, 'instellen']);
        add_action('admin_post_km_gesprek_klaar', [self::class, 'klaar']);
        add_filter('klusmaat_logboek_acties', static fn (array $a): array => $a + ['gesprek_gestopt' => 'Klant stopte gesprek', 'gesprek_hervat' => 'Klant hervatte gesprek', 'gesprek_gemeld' => 'Gesprek gemeld', 'gesprek_gelezen' => 'Gemeld gesprek gelezen', 'gesprek_afgehandeld' => 'Melding over gesprek afgehandeld']);
    }

    private static function url(array $a = []): string
    {
        return add_query_arg(['page' => self::PAGINA] + $a, admin_url('admin.php'));
    }

    public static function gemeld(Toegang $w, string $reden): void
    {
        $id = (int) $w->gesprek['id'];
        Opslag::zet($id, ['gemeld_op' => gmdate('Y-m-d H:i:s'), 'gemeld_door' => $w->kant, 'gemeld_reden' => $reden]);
        Kern::kern()->logboek->schrijf($w->kant, $w->kant === 'klusser' ? $w->klusser : 0, 'gesprek_gemeld', 'aanvraag', (int) $w->klus['id'], ['klusser' => $w->klusser]);
        // De inhoud en de reden gaan niet naar Telegram.
        apply_filters('klusmaat_beheer_bericht', false, 'Gesprek gemeld door de ' . $w->kant . "\n\nKlus " . (int) $w->klus['id'] . ', klusser ' . Toegang::klusserNaam($w->klusser) . '. De reden staat in het beheer.', ['vak' => 'opdrachten', 'knoppen' => [[['Lees de melding', self::url(['gesprek' => $id])]]]]);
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
        self::eis('km_gesprekken_instellen');
        update_option(Instellingen::OPTIE, Instellingen::schoon(wp_unslash($_POST) + ['aan' => 0]), false);
        wp_safe_redirect(self::url(['ok' => 1]));
        exit;
    }

    public static function klaar(): void
    {
        self::eis('km_gesprek_klaar');
        $g = Opslag::opId(absint($_POST['gesprek'] ?? 0));
        if ($g !== null) {
            Opslag::zet((int) $g['id'], ['gemeld_op' => null, 'gemeld_door' => '', 'gemeld_reden' => '']);
            Kern::kern()->logboek->schrijf('beheerder', get_current_user_id(), 'gesprek_afgehandeld', 'aanvraag', (int) $g['aanvraag_id']);
        }
        wp_safe_redirect(self::url(['ok' => 1]));
        exit;
    }

    public static function scherm(): void
    {
        echo '<div class="wrap km-adm"><h1>Gesprekken</h1>';
        if (isset($_GET['ok'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-success"><p>Bewaard.</p></div>';
        }
        $g = isset($_GET['gesprek']) ? Opslag::opId(absint($_GET['gesprek'])) : null; // phpcs:ignore WordPress.Security.NonceVerification
        $g !== null ? self::een($g) : self::lijst();
        echo '</div>';
    }

    /** @param array<string,mixed> $g */
    private static function een(array $g): void
    {
        echo '<p><a href="' . esc_url(self::url()) . '">Alle gesprekken</a></p><h2>Klus ' . (int) $g['aanvraag_id'] . ' met ' . esc_html(Toegang::klusserNaam((int) $g['klusser_id'])) . '</h2>';
        if (empty($g['gemeld_op'])) {
            echo '<p>Dit gesprek is niet gemeld. Berichten tussen klant en klusser zijn privé, dus je kunt ze niet lezen.</p>';
            return;
        }
        Kern::kern()->logboek->schrijf('beheerder', get_current_user_id(), 'gesprek_gelezen', 'aanvraag', (int) $g['aanvraag_id'], ['klusser' => (int) $g['klusser_id']]);
        echo '<div class="notice notice-warning inline"><p><strong>Gemeld door de ' . esc_html((string) $g['gemeld_door']) . '</strong> op ' . esc_html(Weergave::datum((string) $g['gemeld_op'])) . '</p><p>' . nl2br(esc_html((string) $g['gemeld_reden'])) . '</p></div><table class="widefat striped"><tbody>';
        foreach (Opslag::berichten((int) $g['id']) as $b) {
            echo '<tr><td style="width:180px"><strong>' . esc_html(ucfirst((string) $b['van'])) . '</strong><br>' . esc_html(Weergave::datum((string) $b['aangemaakt_op'])) . '</td><td>' . nl2br(esc_html((string) $b['tekst'])) . '</td></tr>';
        }
        echo '</tbody></table><p>Dat je dit gesprek leest, staat in het logboek. Een klusser blokkeren doe je bij <a href="' . esc_url(admin_url('admin.php?page=klusmaat-klussers&klusser=' . (int) $g['klusser_id'])) . '">Klussers</a>.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_gesprek_klaar"><input type="hidden" name="gesprek" value="' . (int) $g['id'] . '">';
        wp_nonce_field('km_gesprek_klaar');
        echo '<button class="button button-primary">Melding is afgehandeld</button></form>';
    }

    private static function lijst(): void
    {
        $i = Instellingen::alle();
        if (!Instellingen::mailWerkt()) {
            echo '<div class="notice notice-warning inline"><p><strong>Er gaat nog geen mail uit.</strong> Een klant merkt een nieuw bericht dus alleen als hij zelf kijkt. Zet de mail aan voordat je klanten toelaat.</p></div>';
        }
        echo '<p>Een klant en een klusser kunnen elkaar berichten sturen zodra de klusser de klus heeft opgepakt. Je kunt een gesprek alleen lezen als een van de twee het meldt.</p><table class="widefat striped"><thead><tr><th>Klus</th><th>Klusser</th><th>Berichten</th><th>Laatste</th><th>Stand</th></tr></thead><tbody>';
        $l = Opslag::lijst();
        foreach ($l as $g) {
            echo '<tr><td>' . (int) $g['aanvraag_id'] . '</td><td>' . esc_html(Toegang::klusserNaam((int) $g['klusser_id'])) . '</td><td>' . (int) $g['aantal'] . '</td><td>' . esc_html($g['laatste'] ? Weergave::datum((string) $g['laatste']) : '-') . '</td><td>'
                . (!empty($g['gemeld_op']) ? '<a class="button button-primary" href="' . esc_url(self::url(['gesprek' => (int) $g['id']])) . '">Gemeld, lees</a>' : (!empty($g['gestopt_op']) ? 'Gestopt door de klant' : 'Loopt')) . '</td></tr>';
        }
        echo ($l === [] ? '<tr><td colspan="5">Nog geen gesprekken.</td></tr>' : '') . '</tbody></table><h2>Instellingen</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_gesprekken_instellen">';
        wp_nonce_field('km_gesprekken_instellen');
        echo '<p><label><input type="checkbox" name="aan" value="1"' . checked($i['aan'], 1, false) . '> Berichten sturen staat aan</label></p>'
            . '<p><label>Na het sluiten van de klus nog <input type="number" name="dagen_na_sluiten" min="0" max="365" value="' . (int) $i['dagen_na_sluiten'] . '" style="width:80px"> dagen berichten sturen</label></p>'
            . '<p><label>Mail als een bericht <input type="number" name="mail_na_minuten" min="1" max="120" value="' . (int) $i['mail_na_minuten'] . '" style="width:80px"> minuten ongelezen is</label></p><p><button class="button button-primary">Opslaan</button></p></form>';
    }
}
