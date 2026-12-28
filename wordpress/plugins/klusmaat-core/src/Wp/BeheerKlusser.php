<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\Telefoon;

/** Een klusser toevoegen of wijzigen vanuit het beheer. Zonder wachtwoord te kennen: de klusser stelt dat zelf in via een link. */
final class BeheerKlusser
{
    public static function haken(): void
    {
        add_action('admin_post_klusmaat_klusser_bewaar', [self::class, 'bewaar']);
        add_action('admin_post_klusmaat_klusser_link', [self::class, 'maakLink']);
    }

    private static function url(array $args): string
    {
        return add_query_arg(['page' => 'klusmaat-klussers'] + $args, admin_url('admin.php'));
    }

    private static function sleutel(): string
    {
        return 'km_klusser_form_' . get_current_user_id();
    }

    /** @param array<string,mixed> $p @return array{0:array<string,mixed>,1:list<string>} */
    private static function lees(array $p, int $uid): array
    {
        $w = [
            'naam' => trim(sanitize_text_field((string) ($p['naam'] ?? ''))),
            'email' => sanitize_email((string) ($p['email'] ?? '')),
            'telefoon' => Telefoon::normaal((string) ($p['telefoon'] ?? '')),
            'plaatsen' => array_values(array_unique(array_map('absint', (array) ($p['plaatsen'] ?? [])))),
            'soorten' => array_values(array_unique(array_map('absint', (array) ($p['soorten'] ?? [])))),
        ] + Bedrijf::lees($p);
        $cat = new WpCatalogus();
        $w['plaatsen'] = array_values(array_filter($w['plaatsen'], static fn (int $i): bool => $cat->plaatsBestaat($i)));
        $w['soorten'] = array_values(array_filter($w['soorten'], static fn (int $i): bool => $cat->klustypeBestaat($i)));
        $f = [];
        if (mb_strlen($w['naam']) < 2 || mb_strlen($w['naam']) > 80) {
            $f[] = 'Vul een naam in van 2 tot 80 tekens.';
        }
        $bestaat = is_email($w['email']) ? email_exists($w['email']) : false;
        if (!is_email($w['email'])) {
            $f[] = 'Vul een geldig e-mailadres in.';
        } elseif ($bestaat && (int) $bestaat !== $uid) {
            $f[] = 'Met dit e-mailadres is al een account.';
        }
        if (!Telefoon::mobiel($w['telefoon'])) {
            $f[] = 'Vul een 06-nummer in. Het begint met 06 en heeft 10 cijfers.';
        }
        // Bedrijf en adres mogen leeg blijven: de klusser vult ze dan zelf aan voordat hij kan oppakken. Wat er staat, moet wel kloppen.
        $f = array_merge($f, array_values(array_intersect_key(Bedrijf::controleer($w), array_filter(array_intersect_key($w, Bedrijf::VELDEN)))));
        if ($w['plaatsen'] === []) {
            $f[] = 'Kies minstens één plaats.';
        }
        if ($w['soorten'] === []) {
            $f[] = 'Kies minstens één soort klus.';
        }
        return [$w, $f];
    }

    public static function bewaar(): void
    {
        if (!current_user_can(Plugin::BEHEER)) {
            wp_die('Je hebt hier geen toegang toe.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_klusser_bewaar');
        $p = wp_unslash($_POST);
        $uid = absint($p['user_id'] ?? 0);
        if ($uid > 0 && !self::isKlusser($uid)) {
            wp_die('Dit account is geen klusser.', '', ['response' => 400]);
        }
        [$w, $fouten] = self::lees($p, $uid);
        $nieuw = $uid === 0;
        if ($fouten === []) {
            $velden = ['user_email' => $w['email'], 'display_name' => $w['naam'], 'first_name' => $w['naam'], 'nickname' => $w['naam']];
            if (!$nieuw) {
                // De mail van WordPress over een gewijzigd adres is Engels van toon en hoort niet bij Klusmaat.
                add_filter('send_email_change_email', '__return_false');
            }
            $r = $nieuw
                ? wp_insert_user($velden + ['user_login' => $w['email'], 'user_pass' => wp_generate_password(32), 'role' => Plugin::ROL_KLUSSER, 'show_admin_bar_front' => 'false'])
                : wp_update_user($velden + ['ID' => $uid]);
            if (is_wp_error($r)) {
                $fouten[] = $r->get_error_message();
            } else {
                $uid = (int) $r;
            }
        }
        if ($fouten !== []) {
            set_transient(self::sleutel(), ['w' => $w, 'f' => $fouten], 5 * MINUTE_IN_SECONDS);
            wp_safe_redirect(self::url(['klusser' => $nieuw ? 'nieuw' : $uid, 'fout' => 1]));
            exit;
        }
        update_user_meta($uid, 'klusmaat_plaatsen', $w['plaatsen']);
        update_user_meta($uid, 'klusmaat_soorten', $w['soorten']);
        update_user_meta($uid, 'klusmaat_telefoon', $w['telefoon']);
        Bedrijf::bewaar($uid, $w);
        if ($nieuw) {
            $k = Plugin::kern()->klussers;
            $k->aanmelden($uid);
            if (!empty($p['meteen_goed'])) {
                $k->goedkeuren($uid, get_current_user_id());
            }
        }
        do_action('klusmaat_klusser_gewijzigd', $uid);
        wp_safe_redirect(self::url(['klusser' => $uid, 'bewaard' => $nieuw ? 'nieuw' : 1]));
        exit;
    }

    public static function maakLink(): void
    {
        if (!current_user_can(Plugin::BEHEER)) {
            wp_die('Je hebt hier geen toegang toe.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_klusser_link');
        $uid = absint($_POST['user_id'] ?? 0);
        $u = self::isKlusser($uid) ? get_userdata($uid) : false;
        $sleutel = $u ? get_password_reset_key($u) : null;
        if (!is_string($sleutel)) {
            wp_die('De link kon niet worden gemaakt.', '', ['response' => 400]);
        }
        // Eén keer tonen, alleen aan deze beheerder. De link staat nooit in het adres of het logboek.
        set_transient('km_klusser_link_' . get_current_user_id(), ['uid' => $uid, 'url' => network_site_url('wp-login.php?action=rp&key=' . $sleutel . '&login=' . rawurlencode($u->user_login), 'login')], 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect(self::url(['klusser' => $uid, 'link' => 1]));
        exit;
    }

    private static function isKlusser(int $uid): bool
    {
        $u = get_userdata($uid);
        // Nooit een beheerder via dit scherm wijzigen, ook niet als die toevallig ook klusser is.
        return $u !== false && Plugin::isKlusser($u) && Plugin::kern()->klussers->status($uid) !== null;
    }

    public static function scherm(string $wie): void
    {
        $uid = $wie === 'nieuw' ? 0 : absint($wie);
        if ($uid === 0 && $wie !== 'nieuw' || $uid > 0 && !self::isKlusser($uid)) {
            echo '<div class="wrap"><h1>Klusser</h1><p>Deze klusser bestaat niet.</p></div>';
            return;
        }
        $u = $uid ? get_userdata($uid) : null;
        $w = [
            'naam' => $u ? $u->display_name : '', 'email' => $u ? $u->user_email : '',
            'telefoon' => $u ? (string) get_user_meta($uid, 'klusmaat_telefoon', true) : '',
            'plaatsen' => $u ? array_map('intval', (array) get_user_meta($uid, 'klusmaat_plaatsen', true)) : [],
            'soorten' => $u ? array_map('intval', (array) get_user_meta($uid, 'klusmaat_soorten', true)) : [],
        ] + ($u ? Bedrijf::van($uid) : array_fill_keys(array_keys(Bedrijf::VELDEN), ''));
        echo '<div class="wrap km-adm"><h1>' . ($u ? esc_html($u->display_name) : 'Nieuwe klusser') . '</h1><p><a href="' . esc_url(self::url([])) . '">&larr; Alle klussers</a></p>';
        echo $u ? Wijziging::beheerKaart($uid) : '';
        if (isset($_GET['fout']) && is_array($t = get_transient(self::sleutel()))) {
            delete_transient(self::sleutel());
            $w = $t['w'];
            echo '<div class="notice notice-error"><p>' . implode('<br>', array_map('esc_html', $t['f'])) . '</p></div>';
        }
        if (isset($_GET['bewaard'])) {
            echo '<div class="notice notice-success"><p>' . ($_GET['bewaard'] === 'nieuw' ? 'Klusser toegevoegd. Maak hieronder een link waarmee hij zelf een wachtwoord kiest.' : 'Opgeslagen.') . '</p></div>';
        }
        $link = get_transient('km_klusser_link_' . get_current_user_id());
        if (isset($_GET['link']) && is_array($link) && (int) $link['uid'] === $uid) {
            delete_transient('km_klusser_link_' . get_current_user_id());
            echo '<div class="notice notice-success"><p><strong>Stuur deze link naar ' . esc_html($w['naam']) . '.</strong> Daarmee kiest hij zelf een wachtwoord. De link werkt 24 uur en je ziet hem maar één keer.</p><p><input type="text" readonly class="large-text code" onfocus="this.select()" value="' . esc_attr((string) $link['url']) . '" aria-label="Link om een wachtwoord te kiezen"></p></div>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_klusser_bewaar"><input type="hidden" name="user_id" value="' . $uid . '">';
        wp_nonce_field('klusmaat_klusser_bewaar');
        echo '<table class="form-table" role="presentation"><tbody>';
        foreach ([['naam', 'Naam', 'text'], ['email', 'E-mailadres', 'email'], ['telefoon', '06-nummer', 'tel']] as [$n, $l, $type]) {
            echo '<tr><th scope="row"><label for="km-' . $n . '">' . $l . '</label></th><td><input id="km-' . $n . '" name="' . $n . '" type="' . $type . '" class="regular-text" required' . ($n === 'telefoon' ? ' data-km-tel="1"' : '') . ' value="' . esc_attr((string) $w[$n]) . '">' . ($n === 'email' ? '<p class="description">Hiermee logt de klusser in.</p>' : '') . '</td></tr>';
        }
        foreach (Bedrijf::VELDEN as $n => $l) {
            echo '<tr><th scope="row"><label for="km-' . $n . '">' . $l . '</label></th><td><input id="km-' . $n . '" name="' . $n . '" type="text" class="regular-text" value="' . esc_attr((string) $w[$n]) . '">' . ($n === 'bedrijf' && !$u ? '<p class="description">Weet je dit nog niet? Laat het leeg, dan vult de klusser het zelf in.</p>' : '') . '</td></tr>';
        }
        foreach ([['plaatsen', 'Werkt in', WpCatalogus::plaatsen()], ['soorten', 'Doet', WpCatalogus::soorten()]] as [$n, $l, $termen]) {
            echo '<tr><th scope="row">' . $l . '</th><td><fieldset class="km-vinkjes"><legend class="screen-reader-text">' . $l . '</legend>';
            foreach ($termen as $t) {
                echo '<label><input type="checkbox" name="' . $n . '[]" value="' . (int) $t->term_id . '"' . checked(in_array((int) $t->term_id, $w[$n], true), true, false) . '> ' . esc_html($t->name) . '</label>';
            }
            echo '</fieldset></td></tr>';
        }
        if (!$u) {
            echo '<tr><th scope="row">Goedkeuren</th><td><label><input type="checkbox" name="meteen_goed" value="1" checked> Meteen goedkeuren</label></td></tr>';
        }
        echo '</tbody></table><p><button class="button button-primary">' . ($u ? 'Opslaan' : 'Klusser toevoegen') . '</button></p></form>' . Weergave::nummerScript();
        if ($u) {
            echo '<div class="km-kaart"><h2>Wachtwoord</h2><p>Jij ziet of kiest nooit een wachtwoord. Maak een link en stuur die zelf door, bijvoorbeeld via WhatsApp. Een nieuwe link maakt de vorige ongeldig.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_klusser_link"><input type="hidden" name="user_id" value="' . $uid . '">';
            wp_nonce_field('klusmaat_klusser_link');
            echo '<button class="button">Link voor wachtwoord maken</button></form></div>';
            echo (string) apply_filters('klusmaat_beheer_klusser_blokken', '', $uid);
        }
        echo '</div>';
    }
}
