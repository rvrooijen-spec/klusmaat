<?php
declare(strict_types=1);

namespace Klusmaat\Spotlight;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;

/** Klusmaat > Spotlight, en de knoppen in Telegram. */
final class Beheer
{
    private const PAGINA = 'klusmaat-spotlight';

    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Spotlight', 'Spotlight', Kern::BEHEER, self::PAGINA, [self::class, 'scherm']);
        }, 12);
        add_action('admin_post_km_spotlight', [self::class, 'actie']);
        add_action('admin_post_km_spotlight_instellen', [self::class, 'instellen']);
        add_action('admin_post_km_spotlight_nieuw', [self::class, 'zelf']);
        add_filter('klusmaat_logboek_acties', static fn (array $a): array => $a + ['spotlight_aangevraagd' => 'Spotlight aangevraagd', 'spotlight_ingetrokken' => 'Aanvraag spotlight ingetrokken', 'spotlight_aan' => 'Spotlight aangezet', 'spotlight_afgewezen' => 'Spotlight afgewezen', 'spotlight_gestopt' => 'Spotlight gestopt', 'spotlight_betaald' => 'Betaling spotlight gewijzigd']);
        add_filter('klusmaat_telegram_actie', static fn ($uit, string $naam, string $gegeven) => $uit ?? self::telegram($naam, (int) $gegeven), 10, 3);
    }

    /** @return array{tekst:string,knoppen:list<mixed>}|null */
    public static function kaart(int $id): ?array
    {
        $r = Opslag::een($id);
        if ($r === null) {
            return null;
        }
        $u = get_userdata((int) $r['klusser_id']);
        $s = ['aangevraagd' => 'Wacht op jou', 'actief' => 'Aan tot en met ' . Plekken::dag((string) $r['tot']), 'afgewezen' => 'Afgewezen', 'gestopt' => 'Gestopt', 'ingetrokken' => 'Ingetrokken door de klusser'][$r['status']] ?? '';
        $k = $r['status'] === 'aangevraagd' ? [[['Zet aan', "spot_aanvraag:$id", 'success'], ['Wijs af', "spot_afvraag:$id", 'danger']]] : [];
        return ['tekst' => ($u ? $u->display_name : 'Klusser') . "\n" . Plekken::titel((int) $r['soort_id'], (int) $r['plaats_id']) . "\n" . Instellingen::euro((int) $r['prijs']) . ' voor ' . (int) $r['dagen'] . ' dagen, ' . ($r['betaald'] ? 'betaald' : 'niet betaald') . "\n" . $s, 'knoppen' => array_merge($k, [[['Open in het beheer', self::url()]]])];
    }

    /** @return array<string,mixed>|null */
    private static function telegram(string $naam, int $id): ?array
    {
        $ik = static fn (): int => (int) apply_filters('klusmaat_telegram_gebruiker', 0);
        $kaart = static fn (string $m = ''): array => array_filter(['melding' => $m]) + (self::kaart($id) ?? ['knoppen' => []]);
        return match ($naam) {
            'spot' => $kaart(),
            'spot_aanvraag' => ['melding' => 'De plek gaat vandaag in. Is er betaald of afgesproken hoe?', 'knoppen' => [[['Ja, zet aan', "spot_aan:$id", 'success'], ['Nee', "spot:$id"]]]],
            'spot_afvraag' => ['melding' => 'De klusser krijgt bericht dat het niet doorgaat. Zeker weten?', 'knoppen' => [[['Ja, wijs af', "spot_af:$id", 'danger'], ['Nee', "spot:$id"]]]],
            'spot_aan' => $kaart(Plekken::zetAan($id, $ik()) ?: 'De plek staat aan.'),
            'spot_af' => $kaart(Plekken::wijsAf($id, $ik()) ?: 'Afgewezen.'),
            default => null,
        };
    }

    private static function url(array $a = []): string
    {
        return add_query_arg(['page' => self::PAGINA] + $a, admin_url('admin.php'));
    }

    private static function eis(string $nonce): void
    {
        if (!current_user_can(Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer($nonce);
    }

    private static function terug(string $fout): never
    {
        set_transient('km_spotlight_' . get_current_user_id(), $fout, 60);
        wp_safe_redirect(self::url(['klaar' => 1]));
        exit;
    }

    public static function actie(): void
    {
        self::eis('km_spotlight');
        $id = absint($_POST['id'] ?? 0);
        $ik = get_current_user_id();
        $fout = '';
        switch (sanitize_key((string) ($_POST['doe'] ?? ''))) {
            case 'aan':
                $fout = Plekken::zetAan($id, $ik);
                break;
            case 'af':
                $fout = Plekken::wijsAf($id, $ik);
                break;
            case 'stop':
                Plekken::stop($id, $ik);
                break;
            case 'betaald':
                if ($r = Opslag::een($id)) {
                    Opslag::zet($id, ['betaald' => $r['betaald'] ? 0 : 1]);
                    Kern::kern()->logboek->schrijf('beheerder', $ik, 'spotlight_betaald', 'spotlight', $id, ['betaald' => $r['betaald'] ? 0 : 1]);
                }
        }
        self::terug($fout);
    }

    /** De beheerder zet zelf een plek neer, bijvoorbeeld na een telefoontje. */
    public static function zelf(): void
    {
        self::eis('km_spotlight_nieuw');
        $p = wp_unslash($_POST);
        $uid = absint($p['klusser'] ?? 0);
        $prijs = Instellingen::centen((string) ($p['prijs'] ?? ''));
        $dagen = max(1, min(365, absint($p['dagen'] ?? 30)));
        [$s, $pl] = array_map('intval', explode('-', (string) ($p['plek'] ?? '') . '-0'));
        $fout = match (true) {
            Kern::kern()->klussers->status($uid) !== 'goedgekeurd' => 'Kies een goedgekeurde klusser.',
            $prijs === null => 'Vul een prijs in, bijvoorbeeld 15 of 12,50. Gratis is 0.',
            !in_array($uid, \Klusmaat\Profiel\Pagina::klussersVoor($s, $pl), true) => 'Deze klusser staat niet op die pagina. Kijk of vak en plaats kloppen en of zijn profiel zichtbaar is.',
            ($b = Plekken::bezwaar($uid)) !== '' => $b,
            !Plekken::vrij($s, $pl, $dagen) => 'Er is op deze pagina geen plek vrij in deze periode.',
            default => '',
        };
        if ($fout === '') {
            $id = Opslag::nieuw(['klusser_id' => $uid, 'soort_id' => $s, 'plaats_id' => $pl, 'status' => 'actief', 'dagen' => $dagen, 'prijs' => (int) $prijs, 'betaald' => empty($p['betaald']) ? 0 : 1, 'van' => Opslag::vandaag(), 'tot' => Opslag::vandaag($dagen - 1)]);
            Plekken::klaar($id, 'spotlight_aan', get_current_user_id(), 'klusser_spotlight_aan');
        }
        self::terug($fout);
    }

    public static function instellen(): void
    {
        self::eis('km_spotlight_instellen');
        $p = wp_unslash($_POST);
        $prijs = Instellingen::centen((string) ($p['prijs'] ?? ''));
        update_option(Instellingen::OPTIE, ['aan' => empty($p['aan']) ? 0 : 1, 'prijs' => $prijs ?? '', 'dagen' => absint($p['dagen'] ?? 30), 'plekken' => absint($p['plekken'] ?? 1), 'min_klussers' => absint($p['min_klussers'] ?? 4), 'min_cijfer' => (float) str_replace(',', '.', (string) ($p['min_cijfer'] ?? '7'))], true);
        do_action('litespeed_purge_all');
        self::terug(!empty($p['aan']) && $prijs === null ? 'Vul eerst een prijs in. Zonder prijs blijft de spotlight uit. Gratis is 0.' : '');
    }

    private static function knop(int $id, string $doe, string $tekst, string $klasse = '', string $vraag = ''): string
    {
        return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline"' . ($vraag !== '' ? ' onsubmit="return confirm(\'' . esc_js($vraag) . '\')"' : '') . '><input type="hidden" name="action" value="km_spotlight"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="doe" value="' . $doe . '">' . wp_nonce_field('km_spotlight', '_wpnonce', true, false) . '<button class="button ' . $klasse . '">' . esc_html($tekst) . '</button></form> ';
    }

    public static function scherm(): void
    {
        $i = Instellingen::alle();
        // phpcs:disable WordPress.Security.EscapeOutput -- knop() ontsnapt zelf
        echo '<div class="wrap km-adm"><h1>Spotlight</h1>';
        if (isset($_GET['klaar']) && ($f = get_transient('km_spotlight_' . get_current_user_id())) !== false) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-' . ($f === '' ? 'success' : 'error') . '"><p>' . esc_html($f === '' ? 'Bewaard.' : (string) $f) . '</p></div>';
        }
        echo '<p>Een klusser huurt de bovenste plek op de pagina van een vak in een plaats. Bij zijn naam staat altijd "' . esc_html(Tonen::LABEL) . '". Dat label kun je niet uitzetten: bezoekers moeten zien dat er is betaald. Betalen regel je zelf, tot Mollie is gekoppeld.</p><p><strong>De spotlight staat ' . ($i['aan'] ? 'aan' : 'uit') . '.</strong></p>';
        echo '<table class="widefat striped"><thead><tr><th>Klusser</th><th>Pagina</th><th>Periode</th><th>Prijs</th><th>Klikken</th><th>Stand</th><th>Acties</th></tr></thead><tbody>';
        $l = Opslag::lijst();
        usort($l, static fn (array $a, array $b): int => ($b['status'] === 'aangevraagd') <=> ($a['status'] === 'aangevraagd') ?: (int) $b['id'] <=> (int) $a['id']);
        foreach ($l as $r) {
            $id = (int) $r['id'];
            $u = get_userdata((int) $r['klusser_id']);
            $loopt = $r['status'] === 'actief' && $r['tot'] >= Opslag::vandaag();
            $stand = ['aangevraagd' => 'Wacht op jou', 'actief' => $loopt ? 'Aan' : 'Afgelopen', 'afgewezen' => 'Afgewezen', 'gestopt' => 'Gestopt', 'ingetrokken' => 'Ingetrokken'][$r['status']] ?? '';
            if ($loopt && !in_array((int) $r['klusser_id'], \Klusmaat\Profiel\Pagina::klussersVoor((int) $r['soort_id'], (int) $r['plaats_id']), true)) {
                $stand = 'Aan, maar niet zichtbaar: zijn profiel staat uit, hij is op pauze of werkt hier niet meer';
            }
            echo '<tr><td>' . esc_html($u ? $u->display_name : 'Klusser ' . $r['klusser_id']) . '</td><td>' . esc_html(Plekken::titel((int) $r['soort_id'], (int) $r['plaats_id'])) . '</td><td>' . ($r['van'] ? esc_html(Plekken::dag((string) $r['van']) . ' tot en met ' . Plekken::dag((string) $r['tot'])) : (int) $r['dagen'] . ' dagen') . '</td><td>' . esc_html(Instellingen::euro((int) $r['prijs'])) . '<br>' . ($r['betaald'] ? 'Betaald' : 'Niet betaald') . '</td><td>' . (int) $r['klikken'] . '</td><td>' . esc_html($stand) . '</td><td>'
                . ($r['status'] === 'aangevraagd' ? self::knop($id, 'aan', 'Zet aan', 'button-primary') . self::knop($id, 'af', 'Wijs af') : '')
                . ($loopt ? self::knop($id, 'stop', 'Stop', '', 'Deze plek nu stoppen?') : '')
                . (in_array($r['status'], ['aangevraagd', 'actief', 'gestopt'], true) ? self::knop($id, 'betaald', $r['betaald'] ? 'Toch niet betaald' : 'Is betaald') : '') . '</td></tr>';
        }
        echo ($l === [] ? '<tr><td colspan="7">Nog geen aanvragen.</td></tr>' : '') . '</tbody></table>';

        echo '<h2>Zelf een plek neerzetten</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_spotlight_nieuw">' . wp_nonce_field('km_spotlight_nieuw', '_wpnonce', true, false) . '<p><label>Klusser <select name="klusser">';
        foreach (Kern::kern()->klussers->overzicht('goedgekeurd') as $k) {
            $u = get_userdata((int) $k['user_id']);
            echo $u ? '<option value="' . (int) $u->ID . '">' . esc_html($u->display_name) . '</option>' : '';
        }
        echo '</select></label> <label>Pagina <select name="plek">';
        foreach (WpCatalogus::soorten() as $s) {
            foreach (WpCatalogus::plaatsen() as $p) {
                echo '<option value="' . $s->term_id . '-' . $p->term_id . '">' . esc_html($s->name . ' in ' . $p->name) . '</option>';
            }
        }
        echo '</select></label></p><p><label>Dagen <input type="number" name="dagen" min="1" max="365" value="' . (int) $i['dagen'] . '" style="width:80px"></label> <label>Prijs in euro <input type="text" name="prijs" inputmode="decimal" value="' . esc_attr($i['prijs'] === null ? '' : number_format($i['prijs'] / 100, 2, ',', '')) . '" style="width:90px"></label> <label><input type="checkbox" name="betaald" value="1"> Is betaald</label></p><p><button class="button">Zet neer vanaf vandaag</button></p></form>';

        echo '<h2>Instellingen</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="km_spotlight_instellen">' . wp_nonce_field('km_spotlight_instellen', '_wpnonce', true, false)
            . '<p><label><input type="checkbox" name="aan" value="1"' . checked($i['aan'], 1, false) . '> De spotlight staat aan</label></p>'
            . '<p><label>Prijs in euro <input type="text" name="prijs" inputmode="decimal" value="' . esc_attr($i['prijs'] === null ? '' : number_format($i['prijs'] / 100, 2, ',', '')) . '" style="width:90px"></label> voor <label><input type="number" name="dagen" min="1" max="365" value="' . (int) $i['dagen'] . '" style="width:80px"> dagen</label></p>'
            . '<p><label>Betaalde plekken per pagina <input type="number" name="plekken" min="1" max="3" value="' . (int) $i['plekken'] . '" style="width:70px"></label></p>'
            . '<p><label>Pas te huur vanaf <input type="number" name="min_klussers" min="2" max="20" value="' . (int) $i['min_klussers'] . '" style="width:70px"> klussers op die pagina</label><br><span class="description">Bij weinig klussers valt iedereen al op. Dan verkoop je iets zonder waarde.</span></p>'
            . '<p><label>Laagste gemiddelde beoordeling <input type="text" name="min_cijfer" inputmode="decimal" value="' . esc_attr(number_format($i['min_cijfer'], 1, ',', '')) . '" style="width:70px"> van 10</label><br><span class="description">Telt pas als een klusser is beoordeeld. Zakt hij eronder, dan verdwijnt zijn plek tot het weer goed is.</span></p>'
            . '<p><button class="button button-primary">Opslaan</button></p></form></div>';
        // phpcs:enable
    }
}
