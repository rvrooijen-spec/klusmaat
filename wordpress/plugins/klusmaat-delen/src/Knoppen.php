<?php
declare(strict_types=1);

namespace Klusmaat\Delen;

/**
 * Deelknoppen. Het zijn gewone links: er wordt niets van Facebook of anderen geladen.
 * Persoonlijke adressen (mijn klus, dashboard) worden nooit gedeeld: het adres is altijd een openbare pagina.
 */
final class Knoppen
{
    private static bool $klusGeplaatst = false;

    public static function haken(): void
    {
        add_shortcode('klusmaat_delen', [self::class, 'shortcode']);
        add_action('klusmaat_klus_geplaatst', static function (): void {
            self::$klusGeplaatst = true; // het token gebruiken we bewust niet
        });
        add_filter('the_content', [self::class, 'bijInhoud'], 30);
        add_action('wp_head', [self::class, 'stijl'], 31);
        add_action('wp_footer', [self::class, 'script']);
    }

    public static function shortcode(mixed $a = []): string
    {
        $a = shortcode_atts([
            'kop' => 'Ken je iemand met een klus?',
            'uitleg' => 'Stuur Klusmaat door. Gratis voor wie een klus plaatst.',
            'tekst' => 'Klus in of om het huis? Zet hem op de werkbon bij Klusmaat.',
        ], (array) $a, 'klusmaat_delen');
        return self::blok(home_url('/'), (string) $a['tekst'], (string) $a['kop'], (string) $a['uitleg']);
    }

    public static function blok(string $url, string $tekst, string $kop = '', string $uitleg = ''): string
    {
        $u = rawurlencode($url);
        $links = [
            'WhatsApp' => 'https://wa.me/?text=' . rawurlencode($tekst . ' ' . $url),
            'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
            'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u,
            'X' => 'https://twitter.com/intent/tweet?url=' . $u . '&text=' . rawurlencode($tekst),
            'E-mail' => 'mailto:?subject=' . rawurlencode($tekst) . '&body=' . rawurlencode($tekst . "\n\n" . $url),
        ];
        $h = '<div class="km-delen' . ($kop === '' ? ' km-delen-kort' : '') . '">';
        if ($kop !== '') {
            $h .= '<h2 class="km-delen-kop">' . esc_html($kop) . '</h2>';
        }
        if ($uitleg !== '') {
            $h .= '<p>' . esc_html($uitleg) . '</p>';
        }
        $h .= '<ul class="km-delen-lijst" aria-label="Delen">';
        foreach ($links as $naam => $href) {
            $nieuw = $naam === 'E-mail' ? '' : ' target="_blank" rel="noopener noreferrer"';
            $h .= '<li><a class="km-deel km-deel-' . esc_attr(sanitize_title($naam)) . '" href="' . esc_url($href, ['https', 'mailto']) . '"' . $nieuw . '>' . esc_html($naam) . '</a></li>';
        }
        $h .= '<li><button type="button" class="km-deel" data-km-deelkopie="' . esc_url($url) . '">Kopieer link</button></li>';
        // Het deelmenu van de telefoon (Messenger, Signal, Instagram en de rest). Alleen zichtbaar als de browser het kan.
        $h .= '<li hidden><button type="button" class="km-deel" data-km-deelmeer="' . esc_url($url) . '" data-tekst="' . esc_attr($tekst) . '">Meer</button></li>';
        return $h . '</ul></div>';
    }

    public static function bijInhoud(string $inhoud): string
    {
        if (!in_the_loop() || !is_main_query()) {
            return $inhoud;
        }
        if (self::$klusGeplaatst) {
            return $inhoud . self::omhulsel(self::blok(home_url('/'), 'Ik heb net een klus geplaatst bij Klusmaat. Handig als jij er ook een hebt.', 'Ken je nog iemand met een klus?'));
        }
        if (is_singular('klusmaat_artikel')) {
            $url = (string) get_permalink();
            $titel = wp_strip_all_tags(get_the_title());
            return self::blok($url, $titel) . $inhoud . self::blok($url, $titel, 'Handig voor een ander?', 'Stuur dit artikel door.');
        }
        $beroep = (string) get_query_var('km_lp');
        if ($beroep !== '' && !is_404() && class_exists(\Klusmaat\Lokaal\Pagina::class)) {
            $plaats = (string) get_query_var('km_pl');
            $url = \Klusmaat\Lokaal\Pagina::url($beroep, $plaats !== '' ? $plaats : null);
            return $inhoud . self::omhulsel(self::blok($url, wp_strip_all_tags(wp_get_document_title()), 'Ken je iemand die dit zoekt?'));
        }
        $blog = (int) get_option('klusmaat_blog_pagina', 0);
        if ($blog > 0 && is_page($blog)) {
            return $inhoud . self::omhulsel(self::blok((string) get_permalink($blog), 'Stappenplannen en tips om zelf te klussen', 'Deel de blog'));
        }
        if (is_page('klusser-worden')) {
            $url = (string) get_permalink();
            return $inhoud . self::omhulsel(self::blok($url, 'Handig met je handen? Meld je aan als klusser bij Klusmaat.', 'Ken je een handige buur?', 'Stuur de aanmeldpagina door.'));
        }
        return $inhoud;
    }

    private static function omhulsel(string $blok): string
    {
        return '<div class="km-delen-vak">' . $blok . '</div>';
    }

    public static function stijl(): void
    {
        echo '<style id="km-delen">.km-delen-vak{max-width:860px;margin:0 auto 48px;padding:0 16px}.km-delen{border-top:2px solid var(--km-inkt,#161B26);padding-top:16px;margin-top:8px}'
            . '.km-delen-kort{border:0;padding:0;margin:0 0 20px}.km-delen-kop{font-size:1.4rem;margin:0 0 8px}.km-delen p{margin:0 0 12px}'
            . '.km-delen-lijst{display:flex;flex-wrap:wrap;gap:8px;list-style:none;margin:0;padding:0}.km-delen-lijst li{margin:0}'
            . '.km-deel{display:inline-flex;align-items:center;min-height:44px;padding:0 14px;border:2px solid var(--km-inkt,#161B26);border-radius:0;background:var(--km-papier,#FCFCF9);color:var(--km-inkt,#161B26)!important;font:600 15px/1 var(--wp--preset--font-family--archivo,Archivo,sans-serif);text-decoration:none;cursor:pointer}'
            . '.km-deel:hover,.km-deel:focus-visible{background:var(--km-markeer,#F5DC00)}.km-deel-whatsapp{background:var(--km-inkt,#161B26);color:#fff!important}.km-deel-whatsapp:hover,.km-deel-whatsapp:focus-visible{color:var(--km-inkt,#161B26)!important}</style>' . "\n";
    }

    public static function script(): void
    {
        ?>
<script>
(function () {
    if (navigator.share) {
        document.querySelectorAll('[data-km-deelmeer]').forEach(function (k) { k.parentNode.hidden = false; });
    }
    document.addEventListener('click', function (e) {
        var meer = e.target.closest('[data-km-deelmeer]');
        if (meer) {
            navigator.share({ text: meer.getAttribute('data-tekst'), url: meer.getAttribute('data-km-deelmeer') }).catch(function () {});
            return;
        }
        var kopie = e.target.closest('[data-km-deelkopie]');
        if (!kopie) { return; }
        var url = kopie.getAttribute('data-km-deelkopie');
        var klaar = function () { kopie.textContent = 'Gekopieerd'; };
        var handmatig = function () { window.prompt('Kopieer deze link', url); };
        if (navigator.clipboard) { navigator.clipboard.writeText(url).then(klaar, handmatig); } else { handmatig(); }
    });
})();
</script>
        <?php
    }
}
