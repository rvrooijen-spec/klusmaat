<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\Telefoon;

/**
 * Een klusser past zelf zijn naam en contactgegevens aan. De beheerder keurt dat eerst goed; tot dan blijven de oude gegevens staan.
 * Er staat hooguit één verzoek open. Elk verzoek heeft een eigen nummer, zodat een oude knop nooit een nieuwer verzoek goedkeurt.
 */
final class Wijziging
{
    public const META = 'klusmaat_wijziging';
    public const UITSLAG = 'klusmaat_wijziging_uitslag';
    public const VELDEN = ['naam' => 'Naam', 'email' => 'E-mailadres', 'telefoon' => '06-nummer'] + Bedrijf::VELDEN;
    /** @var array<string,string> */
    private static array $fouten = [];
    /** @var array<string,string> */
    private static array $waarden = [];

    public static function haken(): void
    {
        add_filter('klusmaat_dashboard_blokken', static fn (string $h, int $uid): string => $h . self::blok($uid) . Bedrijf::blok($uid), 4, 2);
        add_action('template_redirect', [self::class, 'opslaan'], 6);
        add_action('admin_post_klusmaat_wijziging', [self::class, 'beheerBesluit']);
        add_filter('klusmaat_beheer_klusser_regel', static fn (string $h, int $uid): string => $h . (self::open($uid) === null ? '' : '<br><strong><a href="' . esc_url(self::beheerUrl($uid)) . '">Wil gegevens wijzigen</a></strong>'), 1, 2);
        add_filter('klusmaat_logboek_acties', static fn (array $a): array => $a + [
            'wijziging_gevraagd' => 'Klusser wil gegevens wijzigen', 'wijziging_ingetrokken' => 'Klusser trok wijziging in',
            'wijziging_goedgekeurd' => 'Wijziging goedgekeurd', 'wijziging_afgekeurd' => 'Wijziging afgekeurd', 'klus_nummer_toegevoegd' => 'Klant voegde 06-nummer toe',
        ]);
    }

    public static function beheerUrl(int $uid): string
    {
        return admin_url('admin.php?page=klusmaat-klussers&klusser=' . $uid);
    }

    /** @return array<string,string> per veld uit VELDEN */
    public static function huidig(int $uid): array
    {
        $u = get_userdata($uid);
        return ['naam' => $u ? $u->display_name : '', 'email' => $u ? $u->user_email : '', 'telefoon' => Telefoon::normaal((string) get_user_meta($uid, 'klusmaat_telefoon', true))] + Bedrijf::van($uid);
    }

    /** Het verzoek dat nog wacht. Alleen velden die echt anders zijn dan nu. @return array{nr:int, op:string, velden:array<string,string>}|null */
    public static function open(int $uid): ?array
    {
        $w = get_user_meta($uid, self::META, true);
        if (!is_array($w) || !is_array($w['velden'] ?? null)) {
            return null;
        }
        $velden = array_diff_assoc(array_intersect_key(array_map('strval', $w['velden']), self::VELDEN), self::huidig($uid));
        return $velden === [] ? null : ['nr' => (int) $w['nr'], 'op' => (string) $w['op'], 'velden' => $velden];
    }

    /** @return list<int> */
    public static function wachtend(): array
    {
        $ids = array_map('intval', get_users(['meta_key' => self::META, 'fields' => 'ID', 'number' => 200])); // phpcs:ignore WordPress.DB.SlowDBQuery
        return array_values(array_filter($ids, static fn (int $id): bool => self::open($id) !== null));
    }

    /** @param array<string,string> $w @return array<string,string> fouten per veld */
    private static function controleer(array $w, int $uid): array
    {
        $f = [];
        if (mb_strlen($w['naam']) < 2 || mb_strlen($w['naam']) > 80) {
            $f['naam'] = 'Vul je naam in.';
        }
        $van = is_email($w['email']) ? (email_exists($w['email']) ?: username_exists($w['email'])) : false;
        if (!is_email($w['email'])) {
            $f['email'] = 'Vul een geldig e-mailadres in.';
        } elseif ($van && (int) $van !== $uid) {
            $f['email'] = 'Dit e-mailadres kun je niet gebruiken. Kies een ander adres.';
        }
        if (!Telefoon::mobiel($w['telefoon'])) {
            $f['telefoon'] = 'Vul je 06-nummer in. Het begint met 06 en heeft 10 cijfers.';
        }
        return $f + Bedrijf::controleer($w);
    }

    // Klusser

    public static function opslaan(): void
    {
        $actie = (string) ($_POST['km_actie'] ?? '');
        if (!in_array($actie, ['gegevens_wijzigen', 'wijziging_intrekken'], true) || !Plugin::isPagina('dashboard') || !is_user_logged_in()) {
            return;
        }
        $uid = get_current_user_id();
        $post = wp_unslash($_POST);
        $naar = static function (string $m): never {
            wp_safe_redirect(Plugin::url('dashboard', ['gegevens' => $m]) . '#km-gegevens', 303);
            exit;
        };
        if (!wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_gegevens') || !in_array(Plugin::kern()->klussers->status($uid), ['nieuw', 'goedgekeurd'], true)) {
            $naar('verlopen');
        }
        if ($actie === 'wijziging_intrekken') {
            if (delete_user_meta($uid, self::META)) {
                Plugin::kern()->logboek->schrijf('klusser', $uid, 'wijziging_ingetrokken', 'klusser', $uid);
            }
            $naar('ingetrokken');
        }
        $tekst = static fn (string $k): string => is_scalar($post[$k] ?? null) ? trim(sanitize_text_field((string) $post[$k])) : '';
        self::$waarden = ['naam' => $tekst('naam'), 'email' => $tekst('email'), 'telefoon' => Telefoon::normaal($tekst('telefoon'))] + Bedrijf::lees($post);
        self::$fouten = self::controleer(self::$waarden, $uid);
        if (self::$fouten !== []) {
            return; // het formulier komt terug met de fouten erbij
        }
        $velden = array_diff_assoc(self::$waarden, self::huidig($uid));
        if ($velden === []) {
            $naar('gelijk');
        }
        if (!Beveiliging::mag('wijziging', 10)) {
            $naar('vaak');
        }
        if ((self::open($uid)['velden'] ?? []) === $velden) {
            $naar('verstuurd');
        }
        update_user_meta($uid, self::META, wp_slash(['nr' => random_int(100000, 999999999), 'op' => gmdate('Y-m-d H:i:s'), 'velden' => $velden]));
        delete_user_meta($uid, self::UITSLAG);
        Plugin::kern()->logboek->schrijf('klusser', $uid, 'wijziging_gevraagd', 'klusser', $uid, ['velden' => implode(', ', array_keys($velden))]);
        do_action('klusmaat_klusser_wijziging_gevraagd', $uid);
        $naar('verstuurd');
    }

    public static function blok(int $uid): string
    {
        $nu = self::huidig($uid);
        $w = self::open($uid);
        $h = '<h2 class="km-sectiekop km-klein" id="km-gegevens">Mijn gegevens</h2>';
        $m = [
            'verstuurd' => ['Verstuurd. We kijken je wijziging na. Tot die tijd blijven je oude gegevens staan.', 'goed'], 'ingetrokken' => ['Je wijziging is ingetrokken.', 'goed'],
            'gelijk' => ['Er is niets veranderd.', 'goed'], 'vaak' => ['Je hebt dit te vaak gedaan. Probeer het over een uur opnieuw.', 'fout'], 'verlopen' => ['Het scherm was verlopen. Probeer het opnieuw.', 'fout'],
        ][(string) ($_GET['gegevens'] ?? '')] ?? null; // phpcs:ignore WordPress.Security.NonceVerification -- alleen een vaste tekst
        if (self::$fouten !== []) {
            $h .= Weergave::melding('Controleer de gemarkeerde velden.');
        } elseif ($m !== null) {
            $h .= Weergave::melding(...$m);
        }
        $uitslag = (string) get_user_meta($uid, self::UITSLAG, true);
        if ($w === null && $uitslag === 'afgekeurd') {
            $h .= '<p>Je laatste wijziging is niet goedgekeurd. Je oude gegevens zijn gebleven.</p>';
        }
        $h .= '<div class="km-bon"><dl class="km-gegevens">';
        foreach (self::VELDEN as $k => $label) {
            $h .= '<dt>' . $label . '</dt><dd>' . esc_html($nu[$k] !== '' ? $nu[$k] : 'Nog niet ingevuld') . (isset($w['velden'][$k]) ? '<br><span class="km-hulp-klein">Wacht op goedkeuring: ' . esc_html($w['velden'][$k]) . '</span>' : '') . '</dd>';
        }
        $h .= '</dl>';
        if ($w !== null) {
            $h .= '<form method="post" action="' . esc_url(Plugin::url('dashboard')) . '#km-gegevens">' . Weergave::verborgen('wijziging_intrekken', 'km_gegevens') . '<button class="km-knop km-knop-rand" type="submit">Trek wijziging in</button></form>';
        }
        $v = self::$fouten !== [] ? self::$waarden : array_merge($nu, $w['velden'] ?? []);
        return $h . '<details class="km-vast"' . (self::$fouten !== [] || ($w === null && in_array('', $nu, true)) ? ' open' : '') . '><summary>Gegevens wijzigen</summary><form method="post" action="' . esc_url(Plugin::url('dashboard')) . '#km-gegevens" novalidate>' . Weergave::verborgen('gegevens_wijzigen', 'km_gegevens')
            . Weergave::veld('naam', 'Naam', $v['naam'], self::$fouten, 'text', ['autocomplete' => 'name'])
            . Weergave::veld('email', 'E-mailadres', $v['email'], self::$fouten, 'email', ['autocomplete' => 'email', 'inputmode' => 'email'])
            . Weergave::veld('telefoon', '06-nummer', $v['telefoon'], self::$fouten, 'tel', ['autocomplete' => 'tel', 'inputmode' => 'tel', 'data-km-tel' => '1'])
            . Bedrijf::velden($v, self::$fouten)
            . '<p class="km-hulp-klein">Wij kijken je wijziging eerst na. Tot die tijd blijven je oude gegevens staan.</p>' . Weergave::knop('Vraag wijziging aan') . '</form></details></div>' . Weergave::nummerScript();
    }

    // Beheer

    /**
     * Geeft een zin terug over wat er is gebeurd. De aanroeper controleert zelf dat dit een beheerder is.
     *
     * @return array{goed:bool, tekst:string}
     */
    public static function besluit(int $uid, int $nr, bool $goed, int $beheerder): array
    {
        $w = self::open($uid);
        if ($w === null) {
            return ['goed' => false, 'tekst' => 'Er wacht geen wijziging meer van deze klusser.'];
        }
        if ($w['nr'] !== $nr) {
            return ['goed' => false, 'tekst' => 'De klusser heeft zijn wijziging intussen aangepast. Bekijk eerst de nieuwe versie.'];
        }
        $oud = self::huidig($uid);
        if ($goed) {
            $f = array_intersect_key(self::controleer(array_merge($oud, $w['velden']), $uid), $w['velden']);
            if ($f !== []) {
                return ['goed' => false, 'tekst' => 'Dit kan niet meer: ' . implode(' ', $f)];
            }
            $u = ['ID' => $uid];
            if (isset($w['velden']['naam'])) {
                $u += ['display_name' => $w['velden']['naam'], 'first_name' => $w['velden']['naam'], 'nickname' => $w['velden']['naam']];
            }
            if (isset($w['velden']['email'])) {
                $u['user_email'] = $w['velden']['email'];
                add_filter('send_email_change_email', '__return_false'); // Klusmaat stuurt een eigen mail, in het Nederlands
            }
            $r = count($u) > 1 ? wp_update_user(wp_slash($u)) : $uid;
            if (is_wp_error($r)) {
                return ['goed' => false, 'tekst' => 'Opslaan is niet gelukt: ' . $r->get_error_message()];
            }
            if (isset($w['velden']['telefoon'])) {
                update_user_meta($uid, 'klusmaat_telefoon', $w['velden']['telefoon']);
            }
            Bedrijf::bewaar($uid, $w['velden']);
        }
        delete_user_meta($uid, self::META);
        update_user_meta($uid, self::UITSLAG, $goed ? 'goedgekeurd' : 'afgekeurd');
        Plugin::kern()->logboek->schrijf('beheerder', $beheerder, $goed ? 'wijziging_goedgekeurd' : 'wijziging_afgekeurd', 'klusser', $uid, ['velden' => implode(', ', array_keys($w['velden']))]);
        do_action('klusmaat_klusser_wijziging_besloten', $uid, $goed, $oud, array_keys($w['velden']));
        if ($goed) {
            do_action('klusmaat_klusser_gewijzigd', $uid);
        }
        return ['goed' => true, 'tekst' => $goed ? 'Goedgekeurd. De nieuwe gegevens staan erin.' : 'Afgekeurd. De oude gegevens blijven staan.'];
    }

    public static function beheerBesluit(): void
    {
        $uid = absint($_POST['user_id'] ?? 0);
        if (!current_user_can(Plugin::BEHEER)) {
            wp_die('Je hebt hier geen toegang toe.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_wijziging_' . $uid);
        $u = get_userdata($uid);
        // Nooit een beheerder via dit scherm wijzigen, ook niet als die toevallig ook klusser is.
        $r = $u && Plugin::isKlusser($u) ? self::besluit($uid, absint($_POST['nr'] ?? 0), ($_POST['besluit'] ?? '') === 'goed', get_current_user_id()) : ['goed' => false, 'tekst' => 'Dit account is geen klusser.'];
        set_transient('km_wijziging_' . get_current_user_id(), $r, MINUTE_IN_SECONDS);
        wp_safe_redirect(self::beheerUrl($uid));
        exit;
    }

    /** Bovenaan het scherm van één klusser: oud en nieuw naast elkaar, met twee knoppen. */
    public static function beheerKaart(int $uid): string
    {
        $h = '';
        $r = get_transient('km_wijziging_' . get_current_user_id());
        if (is_array($r)) {
            delete_transient('km_wijziging_' . get_current_user_id());
            $h = '<div class="notice notice-' . ($r['goed'] ? 'success' : 'error') . '"><p>' . esc_html((string) $r['tekst']) . '</p></div>';
        }
        $w = self::open($uid);
        if ($w === null) {
            return $h;
        }
        $nu = self::huidig($uid);
        $h .= '<div class="km-kaart km-wijziging"><h2>Deze klusser wil gegevens wijzigen</h2><p class="km-klein">Gevraagd op ' . esc_html(Weergave::datum($w['op'])) . '</p>';
        foreach ($w['velden'] as $k => $nieuw) {
            $h .= '<p><strong>' . self::VELDEN[$k] . '</strong><br>Nu: ' . esc_html($nu[$k] !== '' ? $nu[$k] : 'niets') . '<br>Wordt: <strong>' . esc_html($nieuw) . '</strong></p>';
        }
        return $h . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_wijziging"><input type="hidden" name="user_id" value="' . $uid . '"><input type="hidden" name="nr" value="' . $w['nr'] . '">' . wp_nonce_field('klusmaat_wijziging_' . $uid, '_wpnonce', true, false)
            . '<button class="button button-primary" name="besluit" value="goed">Wijziging goedkeuren</button> <button class="button" name="besluit" value="af">Wijziging afkeuren</button></form></div>';
    }
}
