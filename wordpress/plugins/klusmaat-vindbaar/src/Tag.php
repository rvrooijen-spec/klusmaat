<?php
declare(strict_types=1);

namespace Klusmaat\Vindbaar;

/**
 * Google-tag (Google Tag Manager, Google Analytics 4 of Google Ads) met de toestemmingsmodus (Consent Mode v2).
 *
 * - Standaard staat alles op "geweigerd". Een cookiebanner (Complianz) zet het aan na toestemming.
 * - Nooit op pagina's met een persoonlijke link of klantgegevens: mijn klus, het dashboard en inloggen.
 * - Het gemeten adres bevat alleen het pad en utm-/gclid-velden. Wat een bezoeker zelf typte (?wat=, ?v=) gaat niet mee.
 * - Metingen: "werkbon_verstuurd" en "klusser_aangemeld", zonder naam, adres, telefoon, e-mail of link.
 */
final class Tag
{
    private static ?array $gebeurtenis = null;

    public static function haken(): void
    {
        add_action('wp_head', [self::class, 'kop'], 2);
        add_action('wp_body_open', [self::class, 'noscript'], 1);
        add_action('wp_footer', [self::class, 'gebeurtenis'], 99);
        add_action('klusmaat_klus_geplaatst', static function (): void {
            $soort = get_term(absint($_POST['klustype_id'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification -- al gecontroleerd door de kern.
            $plaats = get_term(absint($_POST['plaats_id'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification
            self::$gebeurtenis = ['naam' => 'werkbon_verstuurd', 'ads' => 'ads_werkbon', 'velden' => [
                'klus_soort' => $soort instanceof \WP_Term ? $soort->slug : '',
                'plaats' => $plaats instanceof \WP_Term ? $plaats->slug : '',
            ]];
        });
    }

    private static function id(): string
    {
        return (string) Instellingen::alle()['tag_id'];
    }

    /** Pagina's waar geen meetcode mag komen. */
    public static function uitgesloten(): bool
    {
        if (is_admin() || is_user_logged_in() && current_user_can('edit_posts')) {
            return true; // beheerders tellen niet mee
        }
        // Aanvullingen met een persoonlijke link in het adres sluiten hun pagina hier uit.
        if (apply_filters('klusmaat_tag_uitgesloten', false)) {
            return true;
        }
        if (!class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
            return false;
        }
        if (\Klusmaat\Core\Wp\Plugin::isPagina('mijn_klus') || \Klusmaat\Core\Wp\Plugin::isPagina('inloggen')) {
            return true;
        }
        // Het dashboard alleen direct na de aanmelding, om die te kunnen tellen.
        return \Klusmaat\Core\Wp\Plugin::isPagina('dashboard') && empty($_GET['welkom']); // phpcs:ignore WordPress.Security.NonceVerification
    }

    public static function kop(): void
    {
        $id = self::id();
        if ($id === '' || self::uitgesloten()) {
            return;
        }
        $wachten = (bool) Instellingen::alle()['toestemming_wachten'];
        // Consent Mode v2: eerst de standaard, dan pas de tag.
        $js = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
            . ($wachten
                ? 'gtag("consent","default",{ad_storage:"denied",ad_user_data:"denied",ad_personalization:"denied",analytics_storage:"denied",wait_for_update:500});'
                : '')
            . 'gtag("set","ads_data_redaction",true);gtag("set","url_passthrough",true);'
            // Alleen pad plus herkomstvelden meten.
            . '(function(){var u=new URL(location.href),s=new URLSearchParams();u.searchParams.forEach(function(v,k){if(/^(utm_[a-z]+|gclid|gbraid|wbraid)$/.test(k))s.set(k,v)});'
            . 'window.kmPagina=u.origin+u.pathname+(s.toString()?"?"+s:"");})();';
        if (str_starts_with($id, 'GTM-')) {
            $js .= 'dataLayer.push({page_location:window.kmPagina});'
                . '(function(w,d,s,l,i){w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer",' . wp_json_encode($id) . ');';
            echo '<script>' . $js . '</script>' . "\n";
            return;
        }
        $js .= 'gtag("js",new Date());gtag("config",' . wp_json_encode($id) . ',{page_location:window.kmPagina});';
        // Een Ads-conversie heeft de Ads-tag nodig, ook als de hoofdtag Analytics (G-) is.
        $i = Instellingen::alle();
        foreach (array_unique(array_filter([strtok((string) $i['ads_werkbon'], '/'), strtok((string) $i['ads_klusser'], '/')])) as $aw) {
            if ($aw !== $id) {
                $js .= 'gtag("config",' . wp_json_encode($aw) . ');';
            }
        }
        echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr($id) . '"></script>' . "\n";
        echo '<script>' . $js . '</script>' . "\n";
    }

    public static function noscript(): void
    {
        $id = self::id();
        if (str_starts_with($id, 'GTM-') && !self::uitgesloten()) {
            echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr($id) . '" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe></noscript>' . "\n";
        }
    }

    public static function gebeurtenis(): void
    {
        if (self::id() === '' || self::uitgesloten()) {
            return;
        }
        $g = self::$gebeurtenis;
        if ($g === null && class_exists(\Klusmaat\Core\Wp\Plugin::class) && \Klusmaat\Core\Wp\Plugin::isPagina('dashboard') && !empty($_GET['welkom'])) { // phpcs:ignore WordPress.Security.NonceVerification
            $g = ['naam' => 'klusser_aangemeld', 'ads' => 'ads_klusser', 'velden' => []];
        }
        if ($g === null) {
            return;
        }
        $velden = array_map('sanitize_key', $g['velden']);
        $js = 'window.dataLayer=window.dataLayer||[];dataLayer.push(' . wp_json_encode(['event' => $g['naam']] + $velden) . ');';
        if (!str_starts_with(self::id(), 'GTM-')) {
            $js .= 'gtag("event",' . wp_json_encode($g['naam']) . ',' . wp_json_encode((object) $velden) . ');';
            $ads = (string) Instellingen::alle()[$g['ads']];
            if ($ads !== '') {
                $js .= 'gtag("event","conversion",{send_to:' . wp_json_encode($ads) . '});';
            }
        }
        echo '<script>' . $js . '</script>' . "\n";
    }
}
