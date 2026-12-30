<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/** Klusmaat > Livegang: wat er klaar moet zijn voordat de site open mag. De site kijkt zelf na wat hij kan; de rest vink je af. */
final class Livegang
{
    private const OPTIE = 'klusmaat_livegang';
    private const ZELF = [
        'naam' => ['Definitieve naam en domein gekozen', 'Verhuizen kan daarna nog, maar links in mails en Google beginnen dan opnieuw.'],
        'jurist' => ['Voorwaarden en privacyverklaring nagekeken door een jurist', 'Vraag ook of de gegevens van klussers op de goede plek staan volgens de regels van de ACM.'],
        'mail' => ['Testmail gezien in Outlook, Gmail en iCloud', 'Kijk ook bij de ongewenste mail. Een testmail stuur je bij Klusmaat > Mail.'],
        'vakman' => ['Blogartikelen en tekeningen nagekeken door een vakman', 'Vooral elektra en gas. Wat niet met een bron is bevestigd, staat in docs/blog-controle.md.'],
        'lokaal' => ['Teksten per plaats nagelezen', 'Kloppen de wijken en details? Zie Klusmaat > Lokale pagina\'s.'],
        'hosting' => ['Afspraken met de hosting', 'Is er een dagelijkse reservekopie, en heb je een verwerkersovereenkomst?'],
        'proef' => ['Zelf een klus geplaatst en opgepakt op je telefoon', 'Doe het een keer als klant en een keer als klusser.'],
        'tellen' => ['Opnieuw beginnen met tellen', 'Druk op de dag zelf op Tel vanaf nu bij Klusmaat > Cijfers. Testklussen tellen dan niet mee.'],
    ];

    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Livegang', 'Livegang', Plugin::BEHEER, 'klusmaat-livegang', [self::class, 'scherm']);
        }, 50);
        add_action('admin_post_klusmaat_livegang', [self::class, 'bewaar']);
    }

    /** @return list<array{0:string,1:string,2:string,3:string}> stand (goed, let_op, fout), naam, uitleg, adres */
    public static function controles(): array
    {
        $i = Instellingen::alle();
        $r = [];
        $scherm = static fn (string $p): string => admin_url('admin.php?page=' . $p);
        $m = Platform::mist();
        $r[] = [$m === [] ? 'goed' : 'fout', 'Jouw bedrijfsgegevens', $m === [] ? 'Compleet.' : 'Mist nog: ' . implode(', ', $m) . '. Zonder deze gegevens mag de site niet open.', $scherm('klusmaat-instellingen')];

        if (class_exists(\Klusmaat\Mail\Instellingen::class)) {
            global $wpdb;
            $e = \Klusmaat\Mail\Instellingen::alle();
            $van = strtolower((string) substr((string) strrchr((string) $e['afzender_email'], '@'), 1));
            $site = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
            $eigen = $van !== '' && ($van === $site || str_ends_with($site, '.' . $van) || str_ends_with($van, '.' . preg_replace('/^www\./', '', $site)));
            $r[] = [!empty($e['testmodus']) ? 'fout' : ($eigen ? 'goed' : 'let_op'), 'Afzender van de mail', !empty($e['testmodus']) ? 'De testmodus staat aan. Er gaat geen mail uit.' : 'Mail komt van ' . $e['afzender_email'] . '.' . ($eigen ? '' : ' Dat adres hoort niet bij dit domein, dus de mail belandt sneller bij ongewenst.'), $scherm('klusmaat-mail')];
            $f = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . \Klusmaat\Mail\Log::tabel() . " WHERE status = 'mislukt' AND tijd > %s", gmdate('Y-m-d H:i:s', time() - WEEK_IN_SECONDS)));
            $r[] = [$f === 0 ? 'goed' : 'fout', 'Mislukte mails', $f === 0 ? 'Geen in de laatste 7 dagen.' : $f . ' in de laatste 7 dagen. Kijk in het logboek van de mail.', $scherm('klusmaat-mail')];
        } else {
            $r[] = ['fout', 'Mail', 'De plugin Klusmaat Mail staat uit.', admin_url('plugins.php')];
        }

        $k = Cijfers::haal(1)['klussers'];
        $leeg = array_values(array_filter(WpCatalogus::plaatsen(), static fn (\WP_Term $p): bool => empty($k[$p->term_id])));
        $n = count(Plugin::kern()->klussers->overzicht('goedgekeurd'));
        $r[] = [$n === 0 ? 'fout' : ($leeg === [] ? 'goed' : 'let_op'), 'Klussers', $n === 0 ? 'Er is nog geen goedgekeurde klusser. Een klant krijgt dan geen reactie.' : $n . ' goedgekeurd.' . ($leeg === [] ? ' Elke plaats heeft er minstens één.' : ' Nog niemand in: ' . implode(', ', array_map(static fn (\WP_Term $p): string => $p->name, $leeg)) . '.'), $scherm('klusmaat-cijfers')];
        $r[] = [!$i['credits_aan'] || (int) $i['kosten_per_klus'] === 0 ? 'goed' : 'let_op', 'Kosten voor klussers', !$i['credits_aan'] || (int) $i['kosten_per_klus'] === 0 ? 'Oppakken is gratis.' : 'Oppakken kost credits, maar kopen kan nog niet op de site.', $scherm('klusmaat-instellingen')];

        $c = get_option('klusmaat_controle');
        $oud = !is_array($c) || (int) $c['tijd'] < time() - 2 * DAY_IN_SECONDS;
        $r[] = [$oud ? 'fout' : (empty($c['meldingen']) ? 'goed' : 'fout'), 'Dagelijkse taken', $oud ? 'De dagelijkse controle draaide de laatste 2 dagen niet. Klussen verlopen dan niet en oude gegevens blijven staan.' : (empty($c['meldingen']) ? 'Draaien, en de gegevens kloppen.' : 'De controle vond iets. Zie Overzicht.'), $scherm('klusmaat')];
        $r[] = [str_starts_with(home_url(), 'https://') ? 'goed' : 'fout', 'Beveiligde verbinding', str_starts_with(home_url(), 'https://') ? 'De site gebruikt https.' : 'De site gebruikt geen https. Dan mag je geen klantgegevens vragen.', admin_url('options-general.php')];
        $r[] = [defined('WP_DEBUG') && WP_DEBUG && (!defined('WP_DEBUG_DISPLAY') || WP_DEBUG_DISPLAY) ? 'fout' : 'goed', 'Foutmeldingen', defined('WP_DEBUG') && WP_DEBUG && (!defined('WP_DEBUG_DISPLAY') || WP_DEBUG_DISPLAY) ? 'Bezoekers kunnen technische fouten zien. Zet WP_DEBUG_DISPLAY uit in wp-config.php.' : 'Bezoekers zien geen technische fouten.', ''];
        $r[] = [get_option('klusmaat_triggers') === 'aan' ? 'goed' : 'let_op', 'Logboek beschermd', get_option('klusmaat_triggers') === 'aan' ? 'De database weigert wijzigingen in het logboek.' : 'De host geeft hier geen rechten voor. De site let er zelf op.', ''];

        // Deze drie horen pas op de dag zelf goed te staan.
        $dicht = is_plugin_active('klusmaat-besloten/klusmaat-besloten.php');
        $r[] = [$dicht ? 'let_op' : 'goed', 'Site open', $dicht ? 'De site is nog dicht. Zet op de dag zelf de plugin Klusmaat Besloten uit.' : 'Iedereen kan de site zien.', admin_url('plugins.php')];
        $v = is_plugin_active('klusmaat-vindbaar/klusmaat-vindbaar.php');
        $r[] = [$v ? 'goed' : 'let_op', 'Vindbaar in Google en Bing', $v ? 'Klusmaat Vindbaar staat aan. Volg de lijst daar.' : 'Zet op de dag zelf Klusmaat Vindbaar aan en volg de lijst op dat scherm.', $v ? $scherm('klusmaat-vindbaar') : admin_url('plugins.php')];
        $r[] = [get_option('blog_public') ? 'goed' : 'let_op', 'Zoekmachines toegestaan', get_option('blog_public') ? 'WordPress houdt zoekmachines niet tegen.' : 'WordPress vraagt zoekmachines om weg te blijven. Zet dat op de dag zelf uit bij Instellingen > Lezen.', admin_url('options-reading.php')];
        return $r;
    }

    public static function bewaar(): void
    {
        if (!current_user_can(Plugin::BEHEER)) {
            wp_die('Je hebt hier geen toegang toe.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_livegang');
        update_option(self::OPTIE, array_values(array_intersect(array_keys(self::ZELF), array_map('strval', array_filter((array) ($_POST['klaar'] ?? []), 'is_scalar')))), false);
        wp_safe_redirect(add_query_arg(['page' => 'klusmaat-livegang', 'km_melding' => rawurlencode('Opgeslagen.')], admin_url('admin.php')));
        exit;
    }

    public static function scherm(): void
    {
        $klaar = (array) get_option(self::OPTIE, []);
        $lijst = self::controles();
        $rest = count(array_filter($lijst, static fn (array $r): bool => $r[0] === 'fout')) + count(array_diff(array_keys(self::ZELF), $klaar));
        echo '<div class="wrap km-adm"><h1>Livegang</h1><p>' . ($rest === 0 ? '<strong>Alles is klaar.</strong> Doe op de dag zelf de punten met "Let op".' : 'Nog <strong>' . (int) $rest . '</strong> ' . ($rest === 1 ? 'punt' : 'punten') . ' te doen voordat de site open mag.') . '</p>';
        echo '<h2>Dit kijkt de site zelf na</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>Stand</th><th>Punt</th><th>Uitleg</th></tr></thead><tbody>';
        foreach ($lijst as [$s, $naam, $uitleg, $url]) {
            [$t, $kleur] = ['goed' => ['Goed', '#1F6B3A'], 'let_op' => ['Let op', '#7a5200'], 'fout' => ['Te doen', '#9E1B1B']][$s];
            echo '<tr><td><strong style="color:' . esc_attr($kleur) . '">' . esc_html($t) . '</strong></td><td>' . esc_html($naam) . '</td><td>' . esc_html($uitleg) . ($url !== '' && $s !== 'goed' ? ' <a href="' . esc_url($url) . '">Openen</a>' : '') . '</td></tr>';
        }
        echo '</tbody></table><h2>Dit doe je zelf</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_livegang">';
        wp_nonce_field('klusmaat_livegang');
        foreach (self::ZELF as $k => [$naam, $uitleg]) {
            echo '<p><label><input type="checkbox" name="klaar[]" value="' . esc_attr($k) . '"' . checked(in_array($k, $klaar, true), true, false) . '> <strong>' . esc_html($naam) . '</strong></label><br><span class="km-klein">' . esc_html($uitleg) . '</span></p>';
        }
        echo '<p><button class="button button-primary">Opslaan</button></p></form></div>';
    }
}
