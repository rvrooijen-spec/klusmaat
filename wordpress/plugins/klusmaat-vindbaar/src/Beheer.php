<?php
declare(strict_types=1);

namespace Klusmaat\Vindbaar;

/** Klusmaat > Vindbaar: instellingen en een controlelijst voor Google, Bing en AI. */
final class Beheer
{
    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Vindbaar', 'Vindbaar', 'manage_options', 'klusmaat-vindbaar', [self::class, 'scherm']);
        }, 30);
        add_action('admin_post_klusmaat_vindbaar', [self::class, 'opslaan']);
        add_action('admin_post_klusmaat_indexnow', [self::class, 'alles']);
    }

    private static function terug(string $melding): void
    {
        wp_safe_redirect(add_query_arg(['page' => 'klusmaat-vindbaar', 'km_melding' => rawurlencode($melding)], admin_url('admin.php')));
        exit;
    }

    public static function opslaan(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_vindbaar');
        update_option(Instellingen::OPTIE, Instellingen::schoon(wp_unslash($_POST))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- schoon() controleert elk veld.
        self::terug('Opgeslagen.');
    }

    public static function alles(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_indexnow');
        if (!IndexNow::magMelden()) {
            self::terug('Niet gemeld: dit is geen openbare productiesite, of IndexNow staat uit.');
        }
        $r = IndexNow::meld(IndexNow::alle());
        self::terug($r['bericht']);
    }

    private static function regel(bool $goed, string $tekst, string $hulp = ''): string
    {
        return '<tr><td style="width:28px;font-size:18px">' . ($goed ? '&#10003;' : '&#9675;') . '</td><td><strong>' . esc_html($tekst) . '</strong>'
            . ($hulp !== '' ? '<br><span class="description">' . wp_kses($hulp, ['a' => ['href' => [], 'target' => [], 'rel' => []], 'code' => []]) . '</span>' : '') . '</td></tr>';
    }

    public static function scherm(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $i = Instellingen::alle();
        $sleutel = IndexNow::sleutel();
        $openbaar = (string) get_option('blog_public') === '1';
        $productie = wp_get_environment_type() === 'production';
        $rm = defined('RANK_MATH_VERSION');
        $andere = defined('WPSEO_VERSION') || defined('SEOPRESS_VERSION') || defined('AIOSEO_VERSION');
        $sitemap = $rm ? home_url('/sitemap_index.xml') : home_url('/wp-sitemap.xml');

        echo '<div class="wrap"><h1>Vindbaar</h1>';
        if (!empty($_GET['km_melding'])) { // phpcs:ignore WordPress.Security.NonceVerification -- alleen een melding.
            echo '<div class="notice notice-info"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['km_melding']))) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
        }

        echo '<h2>Controlelijst</h2><table class="widefat striped" style="max-width:900px"><tbody>';
        echo self::regel($openbaar, 'Zoekmachines mogen de site bekijken', $openbaar ? '' : 'Instellingen &gt; Lezen: vink "Zoekmachines ontmoedigen" uit bij de livegang.');
        echo self::regel($rm || !$andere, $rm ? 'Rank Math staat aan en werkt samen met Klusmaat' : ($andere ? 'Er staat een andere SEO-plugin aan' : 'Nog geen SEO-plugin'),
            $rm ? 'Vak-, plaats- en hulppagina\'s staan in de sitemap van Rank Math; op die pagina\'s doen de Klusmaat-plugins zelf titel en schema.'
                : ($andere ? 'Alleen Rank Math is getest met Klusmaat. Gebruik er één, nooit twee.' : 'De Klusmaat-plugins regelen nu zelf titel, beschrijving en schema. Rank Math (gratis) is de aanrader voor de gewone pagina\'s.'));
        echo self::regel(true, 'Sitemap', '<a href="' . esc_url($sitemap) . '" target="_blank" rel="noopener">' . esc_html($sitemap) . '</a>. Dien deze in bij Search Console en Bing Webmaster Tools.');
        echo self::regel($i['google_verificatie'] !== '', 'Google Search Console gekoppeld', '<a href="https://search.google.com/search-console" target="_blank" rel="noopener">Search Console</a>: voeg de site toe, kies "HTML-tag" en plak de code hieronder.');
        echo self::regel($i['bing_verificatie'] !== '', 'Bing Webmaster Tools gekoppeld', 'Bing is ook de bron van ChatGPT en Copilot. <a href="https://www.bing.com/webmasters" target="_blank" rel="noopener">Bing Webmaster Tools</a> kan de site ook overnemen uit Search Console.');
        echo self::regel((bool) $i['indexnow'] && $openbaar && $productie, 'IndexNow meldt wijzigingen meteen', $productie ? 'Sleutelbestand: <a href="' . esc_url(home_url('/' . $sleutel . '.txt')) . '" target="_blank" rel="noopener">' . esc_html($sleutel) . '.txt</a>' : 'Staat klaar, maar meldt pas op de echte site (<code>WP_ENVIRONMENT_TYPE</code> is nu ' . esc_html(wp_get_environment_type()) . ').');
        echo self::regel(class_exists(\Klusmaat\Ai\Llms::class), 'Overzicht voor AI-zoekmachines', class_exists(\Klusmaat\Ai\Llms::class) ? '<a href="' . esc_url(home_url('/llms.txt')) . '" target="_blank" rel="noopener">llms.txt</a>, via Klusmaat AI.' : 'Zet de plugin Klusmaat AI aan.');
        echo self::regel($i['tag_id'] !== '', 'Google-tag voor metingen en advertenties', $i['tag_id'] !== '' ? 'Tag ' . esc_html($i['tag_id']) . ($i['toestemming_wachten'] ? ', wacht op toestemming.' : ', zonder te wachten op toestemming.') : 'Nog geen tag. Zonder tag kun je Google Ads niet goed sturen.');
        echo self::regel(defined('CMPLZ_VERSION'), 'Cookiebanner', defined('CMPLZ_VERSION') ? 'Complianz staat aan.' : 'Nodig zodra er een tag staat: Complianz (gratis) geeft de toestemming door aan Google.');
        echo '</tbody></table>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_vindbaar">';
        wp_nonce_field('klusmaat_vindbaar');
        $veld = static function (string $naam, string $label, string $hulp, string $voorbeeld = '') use ($i): void {
            echo '<tr><th scope="row"><label for="' . esc_attr($naam) . '">' . esc_html($label) . '</label></th><td><input class="regular-text" id="' . esc_attr($naam) . '" name="' . esc_attr($naam) . '" value="' . esc_attr((string) $i[$naam]) . '" placeholder="' . esc_attr($voorbeeld) . '"><p class="description">' . esc_html($hulp) . '</p></td></tr>';
        };
        $vink = static function (string $naam, string $label, string $hulp) use ($i): void {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td><label><input type="checkbox" name="' . esc_attr($naam) . '" value="1"' . checked((int) $i[$naam], 1, false) . '> Aan</label><p class="description">' . esc_html($hulp) . '</p></td></tr>';
        };
        echo '<h2>Zoekmachines</h2><table class="form-table" role="presentation">';
        $veld('google_verificatie', 'Code Google Search Console', 'Alleen de code uit de HTML-tag, het deel tussen content="...".');
        $veld('bing_verificatie', 'Code Bing Webmaster Tools', 'Alleen de code uit de meta-tag msvalidate.01.');
        $vink('indexnow', 'IndexNow', 'Meldt nieuwe en gewijzigde pagina\'s meteen bij Bing en andere zoekmachines. Google gebruikt de sitemap.');
        echo '</table><h2>Metingen en Google Ads</h2><table class="form-table" role="presentation">';
        $veld('tag_id', 'Google-tag', 'Een Google Tag Manager-container (GTM-...), Google Analytics 4 (G-...) of Google Ads (AW-...).', 'GTM-XXXXXXX');
        $veld('ads_werkbon', 'Ads-conversie: werkbon verstuurd', 'Uit Google Ads: AW-nummer/label. Alleen nodig zonder Tag Manager; met Tag Manager gebruik je de gebeurtenis werkbon_verstuurd.', 'AW-123456789/AbCdEf');
        $veld('ads_klusser', 'Ads-conversie: klusser aangemeld', 'Zelfde vorm. Gebeurtenis: klusser_aangemeld.', 'AW-123456789/GhIjKl');
        $vink('toestemming_wachten', 'Wachten op toestemming', 'Consent Mode v2: Google meet pas na toestemming via de cookiebanner. Laat dit aan; zonder kun je in strijd zijn met de AVG.');
        echo '</table>';
        submit_button('Opslaan');
        echo '</form>';

        echo '<h2>Alles opnieuw melden</h2><p>Stuur alle openbare pagina\'s in één keer naar IndexNow, bijvoorbeeld direct na de livegang. Gaat alleen op de echte site.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_indexnow">';
        wp_nonce_field('klusmaat_indexnow');
        submit_button('Meld ' . count(IndexNow::alle()) . ' pagina\'s', 'secondary', 'submit', false);
        echo '</form>';
        $log = IndexNow::log();
        if ($log !== []) {
            echo '<h3>Laatste meldingen</h3><ul>';
            foreach ($log as $r) {
                echo '<li>' . esc_html(wp_date('j M Y H:i', (int) $r['tijd']) . ': ' . $r['bericht']) . '</li>';
            }
            echo '</ul>';
        }
        echo '<h2>Wat er gemeten wordt</h2><ul style="list-style:disc;padding-left:20px">'
            . '<li><code>werkbon_verstuurd</code> met soort klus en plaats. Geen naam, adres, telefoon, e-mail of persoonlijke link.</li>'
            . '<li><code>klusser_aangemeld</code>, zonder gegevens.</li>'
            . '<li>Nooit op Mijn klus, Inloggen of het dashboard (behalve direct na aanmelden). Beheerders tellen niet mee.</li>'
            . '<li>Van het adres alleen het pad en de herkomst (utm, gclid). Wat iemand typte in zoekvelden gaat niet naar Google.</li></ul></div>';
    }
}
