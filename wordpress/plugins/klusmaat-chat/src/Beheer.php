<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

use Klusmaat\Core\Wp\Plugin as Kern;

/** Klusmaat > Chat: koppelen met Telegram, instellingen en de gesprekken. */
final class Beheer
{
    private const PAGINA = 'klusmaat-chat';
    /** Alleen een echte beheerder mag de koppeling en instellingen wijzigen: wie koppelt, leest alle gesprekken. */
    private const TECHNIEK = 'manage_options';
    private const TECHNISCH = ['token', 'controleer', 'aflevering', 'ontkoppel', 'splits', 'instellingen'];

    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Chat', 'Chat', Kern::BEHEER, self::PAGINA, [self::class, 'scherm']);
        }, 30);
        add_action('admin_post_klusmaat_chat', [self::class, 'actie']);
        add_action('admin_init', static function (): void {
            wp_add_privacy_policy_content('Klusmaat Chat', wp_kses_post('<h2>Chat en meldingen</h2><p>Plaats je een klus, dan krijgen wij daarvan een melding via Telegram: het soort klus, de plaats en je omschrijving. Je naam, adres, telefoonnummer en e-mailadres staan daar niet in. Meld je je aan als klusser, dan staan je naam, plaatsen en vakken in de melding.</p><p>Stel je een vraag in de chat, dan bewaren we je berichten en de pagina waarop je was. Je berichten gaan ook via Telegram naar onze telefoon. Telegram verwerkt ze dan op eigen servers, ook buiten de Europese Unie. Een foto die je meestuurt, wissen we van de site zodra hij in Telegram staat. Na ' . (int) Instellingen::alle()['bewaar_dagen'] . ' dagen zonder nieuwe vraag wissen we het gesprek op de site. In Telegram wissen we het zelf. Je browser onthoudt een sleutel, zodat je het gesprek terugziet als je terugkomt. We gebruiken voor de chat geen cookies.</p>'));
        });
    }

    private static function terug(string $melding, bool $goed = true, int $gesprek = 0): never
    {
        set_transient('km_chat_melding_' . get_current_user_id(), [$melding, $goed], 60);
        wp_safe_redirect(add_query_arg(array_filter(['page' => self::PAGINA, 'gesprek' => $gesprek]), admin_url('admin.php')));
        exit;
    }

    public static function actie(): void
    {
        $doe = sanitize_key((string) ($_POST['doe'] ?? ''));
        if (!current_user_can(in_array($doe, self::TECHNISCH, true) ? self::TECHNIEK : Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_chat_' . $doe);
        $p = wp_unslash($_POST);
        $id = absint($p['gesprek'] ?? 0);
        switch ($doe) {
            case 'token':
                $fout = Koppeling::verbind(defined('KLUSMAAT_TELEGRAM_TOKEN') ? Koppeling::token() : trim((string) ($p['token'] ?? '')));
                self::terug($fout ?: 'De bot werkt. Koppel nu je telefoon.', $fout === '');
            case 'controleer':
                $fout = Koppeling::haalOp(true);
                if (!Koppeling::klaar() && Koppeling::koppelLink() === '') {
                    Koppeling::nieuweCode();
                    self::terug('De koppellink was verlopen. Er staat een nieuwe klaar.', false);
                }
                self::terug($fout ?: (Koppeling::klaar() ? 'Je telefoon is gekoppeld. De chat staat nu op de site.' : 'Nog niet gekoppeld. Open de link op je telefoon en tik in Telegram op Start.'), Koppeling::klaar());
            case 'aflevering':
                $m = Koppeling::kiesWijze();
                self::terug($m ?: 'De aflevering is opnieuw ingesteld.', $m === '');
            case 'ontkoppel':
                Koppeling::ontkoppel();
                self::terug('Telegram is ontkoppeld. De chat staat niet meer op de site.');
            case 'splits':
                $fout = Onderwerpen::splits();
                self::terug($fout === '' ? 'Gelukt. Kijk in Telegram.' : 'Nog niet gelukt. ' . $fout, $fout === '');
            case 'test':
                $ok = Telegram::stuur((int) Koppeling::stand()['chat'], 'Testbericht van Klusmaat. De koppeling werkt.') > 0;
                self::terug($ok ? 'Testbericht verstuurd. Kijk op je telefoon.' : (string) get_option('klusmaat_chat_fout'), $ok);
            case 'instellingen':
                $nieuw = ['aan' => empty($p['aan']) ? 0 : 1, 'aanwezig' => empty($p['aanwezig']) ? 0 : 1, 'bewaar_dagen' => min(365, max(1, absint($p['bewaar_dagen'] ?? 30))),
                    'paginas' => array_values(array_intersect(array_map('strval', (array) ($p['paginas'] ?? [])), array_keys(Instellingen::PAGINAS)))];
                foreach (Instellingen::TEKSTEN + Instellingen::SNEL as $k => $_) {
                    $nieuw['tekst_' . $k] = sanitize_text_field((string) ($p['tekst_' . $k] ?? ''));
                }
                $wa = trim((string) ($p['whatsapp'] ?? ''));
                $nieuw['whatsapp'] = Instellingen::nummer($wa);
                Instellingen::bewaar($nieuw);
                $fout = $wa !== '' && $nieuw['whatsapp'] === '';
                self::terug($fout ? 'Opgeslagen, maar het WhatsApp-nummer klopt niet en is leeg gelaten. Gebruik een Nederlands nummer.' : 'Opgeslagen.', !$fout);
            case 'antwoord':
                $t = Api::schoon((string) ($p['tekst'] ?? ''));
                $ok = $t !== '' && Opslag::gesprek($id) !== null && Opslag::antwoord($id, $t);
                self::terug($ok ? 'Antwoord geplaatst.' : 'Typ eerst een antwoord.', $ok, $id);
            case 'blokkeer':
                $g = Opslag::gesprek($id);
                Opslag::blokkeer($id, empty($g['geblokkeerd']));
                self::terug(empty($g['geblokkeerd']) ? 'Gesprek geblokkeerd.' : 'Blokkade opgeheven.', true, $id);
            case 'wis':
                Opslag::wis($id);
                self::terug('Gesprek gewist op de site. Wis het zelf in Telegram.');
        }
        self::terug('Onbekende actie.', false);
    }

    private static function open(string $doe, int $gesprek = 0): string
    {
        return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:0 8px 8px 0"><input type="hidden" name="action" value="klusmaat_chat"><input type="hidden" name="doe" value="' . esc_attr($doe) . '">'
            . ($gesprek ? '<input type="hidden" name="gesprek" value="' . $gesprek . '">' : '') . wp_nonce_field('klusmaat_chat_' . $doe, '_wpnonce', true, false);
    }

    private static function knop(string $doe, string $tekst, string $klasse = '', string $vraag = '', int $gesprek = 0): string
    {
        return self::open($doe, $gesprek) . '<button class="button ' . esc_attr($klasse) . '"' . ($vraag !== '' ? ' onclick="return confirm(\'' . esc_js($vraag) . '\')"' : '') . '>' . esc_html($tekst) . '</button></form>';
    }

    private static function tijd(string $utc): string
    {
        return (string) wp_date('j M H:i', (int) strtotime($utc . ' UTC'));
    }

    // phpcs:disable WordPress.Security.EscapeOutput -- alles is hieronder of in open()/knop() ontsnapt.
    public static function scherm(): void
    {
        if (!current_user_can(Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        echo '<div class="wrap"><h1>Chat</h1>';
        $m = get_transient('km_chat_melding_' . get_current_user_id());
        if (is_array($m)) {
            delete_transient('km_chat_melding_' . get_current_user_id());
            echo '<div class="notice notice-' . ($m[1] ? 'success' : 'warning') . '"><p>' . esc_html($m[0]) . '</p></div>';
        }
        $id = absint($_GET['gesprek'] ?? 0);
        $g = $id ? Opslag::gesprek($id) : null;
        if ($g !== null) {
            self::gesprek($g);
        } else {
            if (current_user_can(self::TECHNIEK)) {
                self::koppeling();
                self::instellingen();
            }
            self::lijst();
        }
        echo '</div>';
    }

    private static function koppeling(): void
    {
        $s = Koppeling::stand();
        echo '<h2>Telegram op je telefoon</h2>';
        if (Koppeling::token() === '' || $s['bot'] === '') {
            echo '<ol><li>Open Telegram en zoek <a href="https://t.me/BotFather" target="_blank" rel="noopener">@BotFather</a> (met blauw vinkje).</li><li>Stuur <code>/newbot</code>. Kies een naam, bijvoorbeeld Klusmaat, en een gebruikersnaam die eindigt op <code>bot</code>.</li><li>Kopieer de token die je krijgt en plak hem hier. Deel hem met niemand: wie de token heeft, kan de bot overnemen.</li></ol>'
                . self::open('token') . (defined('KLUSMAAT_TELEGRAM_TOKEN') ? '<p>De token staat in wp-config.php.</p>' : '<label for="km-token">Bot-token</label> <input id="km-token" type="password" name="token" class="regular-text" autocomplete="off" required> ')
                . '<button class="button button-primary">Verbind bot</button></form>';
            return;
        }
        if (!Koppeling::klaar()) {
            $link = Koppeling::koppelLink();
            echo '<p>De bot <strong>@' . esc_html($s['bot']) . '</strong> werkt. Koppel nu je telefoon:</p>';
            if ($link !== '') {
                echo '<ol><li>Open deze link op je telefoon: <a href="' . esc_url($link) . '" target="_blank" rel="noopener">' . esc_html($link) . '</a></li><li>Tik in Telegram op Start.</li><li>Klik daarna hier op Controleer.</li></ol><p>De link werkt een uur en één keer. Deel hem niet: wie hem opent, krijgt de vragen.</p>';
            }
            echo self::knop('controleer', $link !== '' ? 'Controleer' : 'Maak een nieuwe koppellink', 'button-primary') . self::knop('ontkoppel', 'Andere bot gebruiken');
            return;
        }
        $fout = (string) get_option('klusmaat_chat_fout', '');
        echo '<table class="widefat striped" style="max-width:48rem"><tbody>'
            . '<tr><td>Bot</td><td>@' . esc_html($s['bot']) . '</td></tr><tr><td>Vragen gaan naar</td><td>' . esc_html($s['naam'] ?: 'je gekoppelde telefoon') . '</td></tr>'
            . '<tr><td>Antwoorden komen binnen</td><td>' . ($s['wijze'] === 'webhook' ? 'Direct (webhook)' : 'De site haalt ze op zolang een bezoeker de chat open heeft. Komt de site op een openbaar https-adres, klik dan op Aflevering opnieuw instellen.') . '</td></tr>'
            . '<tr><td>Wacht op verzending</td><td>' . Opslag::wachtend() . '</td></tr>'
            . '<tr><td>Onderwerpen</td><td>' . (Onderwerpen::gesplitst() ? 'Opdrachten, Updates en Klantchats staan apart' : 'Alles komt in één gesprek binnen') . '</td></tr>'
            . ($fout !== '' ? '<tr><td>Laatste fout</td><td><strong>' . esc_html($fout) . '</strong></td></tr>' : '');
        if ($s['wijze'] === 'webhook') {
            $w = Telegram::roep('getWebhookInfo', [], null, 4);
            if (!empty($w['result']['last_error_message'])) {
                echo '<tr><td>Laatste melding van Telegram</td><td>' . esc_html($w['result']['last_error_message'] . ' (' . wp_date('j M H:i', (int) $w['result']['last_error_date']) . ')') . '</td></tr>';
            }
        }
        echo '</tbody></table><p>' . self::knop('test', 'Stuur testbericht') . self::knop('aflevering', 'Aflevering opnieuw instellen') . self::knop('ontkoppel', 'Ontkoppel', '', 'Telegram ontkoppelen? De chat verdwijnt dan van de site.') . '</p>';
        if (!Onderwerpen::gesplitst()) {
            echo '<h3>Splits op in Opdrachten, Updates en Klantchats</h3><ol><li>Open op je telefoon <a href="https://t.me/BotFather?startapp" target="_blank" rel="noopener">de app van BotFather</a>.</li><li>Kies @' . esc_html($s['bot']) . ', dan Bot Settings, dan Threads Settings.</li><li>Zet Threaded Mode aan.</li><li>Klik hier op Splits op.</li></ol><p>' . self::knop('splits', 'Splits op', 'button-primary') . '</p>';
        }
    }

    private static function instellingen(): void
    {
        $i = Instellingen::alle();
        $rij = static fn (string $kop, string $veld): string => '<tr><th scope="row">' . $kop . '</th><td>' . $veld . '</td></tr>';
        $vink = static fn (string $naam, string $tekst, bool $aan, string $waarde = '1'): string => '<label style="display:block"><input type="checkbox" name="' . esc_attr($naam) . '" value="' . esc_attr($waarde) . '"' . checked($aan, true, false) . '> ' . esc_html($tekst) . '</label>';
        echo '<h2>Instellingen</h2>' . str_replace('display:inline-block;', '', self::open('instellingen')) . '<table class="form-table" role="presentation">';
        echo $rij('Chat', $vink('aan', 'Toon de chat op de site (pas zichtbaar als je telefoon is gekoppeld)', (bool) $i['aan']) . $vink('aanwezig', 'Ik ben aanwezig. Kan ook vanuit Telegram met /weg en /terug', (bool) $i['aanwezig']));
        $v = '';
        foreach (Instellingen::PAGINAS as $k => $naam) {
            $v .= $vink('paginas[]', $naam, in_array($k, $i['paginas'], true), $k);
        }
        echo $rij('Pagina\'s', '<fieldset><legend class="screen-reader-text">Pagina\'s</legend>' . $v . '</fieldset><p class="description">Nooit op Werkbon, Mijn klus, Inloggen en Mijn klussen.</p>');
        foreach (Instellingen::TEKSTEN + Instellingen::SNEL as $k => [$naam]) {
            echo $rij('<label for="km-t-' . $k . '">' . esc_html($naam) . '</label>', '<input id="km-t-' . $k . '" name="tekst_' . $k . '" class="large-text" value="' . esc_attr($i['tekst_' . $k]) . '">');
        }
        echo $rij('<label for="km-wa">WhatsApp-nummer</label>', '<input id="km-wa" name="whatsapp" class="regular-text" inputmode="tel" value="' . esc_attr($i['whatsapp']) . '"><p class="description">Mag leeg blijven. Ingevuld staat in de chat ook "Liever via WhatsApp". Elke bezoeker kan dit nummer dan zien.</p>');
        echo $rij('<label for="km-dagen">Gesprekken bewaren</label>', '<input id="km-dagen" type="number" min="1" max="365" name="bewaar_dagen" class="small-text" value="' . (int) $i['bewaar_dagen'] . '"> dagen na de laatste vraag');
        echo '</table><p><button class="button button-primary">Opslaan</button></p></form>';
    }

    private static function lijst(): void
    {
        echo '<h2>Gesprekken</h2>';
        $l = Opslag::laatste();
        if ($l === []) {
            echo '<p>Nog geen gesprekken.</p>';
            return;
        }
        echo '<table class="widefat striped"><thead><tr><th>Gesprek</th><th>Laatste vraag</th><th>Pagina</th><th>Laatste bericht</th></tr></thead><tbody>';
        foreach ($l as $g) {
            echo '<tr><td><a href="' . esc_url(add_query_arg(['page' => self::PAGINA, 'gesprek' => $g['id']], admin_url('admin.php'))) . '">Gesprek ' . (int) $g['id'] . '</a>' . ($g['geblokkeerd'] ? ' (geblokkeerd)' : '') . '</td><td>' . esc_html(self::tijd($g['laatste_vraag'])) . '</td><td>' . esc_html($g['pagina']) . '</td><td>'
                . ($g['laatste_van'] === 'bezoeker' ? '<strong>Nog geen antwoord:</strong> ' : 'Klusmaat: ') . esc_html(wp_html_excerpt((string) $g['laatste'], 90, '…')) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    /** @param array<string,mixed> $g */
    private static function gesprek(array $g): void
    {
        $id = (int) $g['id'];
        echo '<p><a href="' . esc_url(add_query_arg('page', self::PAGINA, admin_url('admin.php'))) . '">Terug naar alle gesprekken</a></p><h2>Gesprek ' . $id . '</h2><p>Begonnen ' . esc_html(self::tijd($g['aangemaakt_op'])) . ' op ' . esc_html($g['pagina'] ?: 'onbekende pagina') . '</p><table class="widefat striped" style="max-width:60rem"><tbody>';
        foreach (Opslag::berichten($id) as $b) {
            echo '<tr><td style="width:9rem">' . ($b['van'] === 'bezoeker' ? 'Bezoeker' : 'Klusmaat') . '<br><small>' . esc_html(self::tijd($b['aangemaakt_op'])) . '</small></td><td>' . nl2br(esc_html($b['tekst'])) . (in_array($b['tg_status'], ['wacht', 'bezig'], true) ? '<br><small>Nog niet in Telegram</small>' : '') . '</td></tr>';
        }
        echo '</tbody></table><div style="margin-top:16px">' . str_replace('display:inline-block;', '', self::open('antwoord', $id)) . '<p><label for="km-a">Antwoord</label><br><textarea id="km-a" name="tekst" rows="3" class="large-text" style="max-width:60rem" required></textarea></p><button class="button button-primary">Plaats antwoord</button></form></div><p>'
            . self::knop('blokkeer', $g['geblokkeerd'] ? 'Blokkade opheffen' : 'Blokkeer', '', '', $id) . self::knop('wis', 'Wis gesprek', '', 'Dit gesprek wissen? Dit kun je niet terugdraaien.', $id) . '</p>';
    }
}
