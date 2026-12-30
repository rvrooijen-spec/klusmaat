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

    /** Adres met herkomst, zodat je later in de statistiek ziet welk kanaal werkt. De canonieke URL blijft schoon. */
    private static function metHerkomst(string $url, string $kanaal): string
    {
        return add_query_arg(['utm_source' => $kanaal, 'utm_medium' => 'delen'], $url);
    }

    /**
     * Zonder kop: alleen de knoppen. Met kop: een deelblad met voorbeeld van het kaartje en een bericht dat je zelf aanpast.
     * De knoppen zijn gewone links, dus ze werken ook zonder JavaScript.
     */
    public static function blok(string $url, string $tekst, string $kop = '', string $uitleg = ''): string
    {
        static $nr = 0;
        $nr++;
        $vol = $kop !== '';
        $h = '<div class="km-delen' . ($vol ? '' : ' km-delen-kort') . '" data-km-delen data-url="' . esc_url($url) . '" data-tekst="' . esc_attr($tekst) . '">';
        if ($vol) {
            // Dicht als je er langs scrolt. Het hele deelblad vulde op een telefoon bijna een scherm.
            $h .= '<h2 class="km-delen-kop">' . esc_html($kop) . '</h2><details class="km-delen-uit"><summary class="km-deel">Deel deze pagina</summary>';
            if ($uitleg !== '') {
                $h .= '<p>' . esc_html($uitleg) . '</p>';
            }
            $beeld = Meta::deelbeeld($url);
            $h .= '<div class="km-delen-blad">';
            if ($beeld !== null) {
                $h .= '<figure class="km-delen-kaart"><img src="' . esc_url($beeld[0]) . '" width="' . (int) $beeld[1] . '" height="' . (int) $beeld[2] . '" alt="Voorbeeld van het plaatje bij je bericht" loading="lazy" data-km-beeld>'
                    . '<figcaption>' . esc_html((string) wp_parse_url(home_url('/'), PHP_URL_HOST)) . ' · <a href="' . esc_url($beeld[0]) . '" download>Bewaar het plaatje</a></figcaption></figure>';
            }
            $h .= '<div class="km-delen-bericht"><label for="km-deeltekst-' . $nr . '">Jouw bericht</label><textarea id="km-deeltekst-' . $nr . '" rows="3" maxlength="240">' . esc_textarea($tekst) . '</textarea>';
            $h .= '<div class="km-delen-tips" hidden>';
            foreach (self::voorstellen($url, $tekst) as $naam => $voorstel) {
                $h .= '<button type="button" data-km-tip="' . esc_attr($voorstel) . '">' . esc_html($naam) . '</button>';
            }
            $h .= '</div></div></div>';
        }
        $u = static fn (string $k): string => self::metHerkomst($url, $k);
        $links = [
            'whatsapp' => ['WhatsApp', 'https://wa.me/?text=' . rawurlencode($tekst . ' ' . $u('whatsapp'))],
            'facebook' => ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($u('facebook'))],
            'linkedin' => ['LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($u('linkedin'))],
            'x' => ['X', 'https://twitter.com/intent/tweet?url=' . rawurlencode($u('x')) . '&text=' . rawurlencode($tekst)],
            'email' => ['E-mail', 'mailto:?subject=' . rawurlencode($tekst) . '&body=' . rawurlencode($tekst . "\n\n" . $u('email'))],
        ];
        $h .= '<ul class="km-delen-lijst" aria-label="Delen">';
        foreach ($links as $kanaal => [$naam, $href]) {
            $nieuw = $kanaal === 'email' ? '' : ' target="_blank" rel="noopener noreferrer"';
            $h .= '<li><a class="km-deel km-deel-' . $kanaal . '" data-km-kanaal="' . $kanaal . '" href="' . esc_url($href, ['https', 'mailto']) . '"' . $nieuw . '>' . $naam . '</a></li>';
        }
        $h .= '<li hidden><button type="button" class="km-deel" data-km-kopie>Kopieer link</button></li>';
        // Het deelmenu van de telefoon (Instagram, Messenger, Signal en de rest), met het plaatje erbij als dat kan.
        $h .= '<li hidden><button type="button" class="km-deel" data-km-meer>Meer</button></li>';
        return $h . '</ul><p class="km-delen-melding" role="status" aria-live="polite"></p>' . ($vol ? '</details>' : '') . '</div>';
    }

    /** @return array<string,string> Knoptekst => bericht. Past bij de pagina die je deelt. */
    private static function voorstellen(string $url, string $tekst): array
    {
        if (str_contains($url, '/klusser-worden')) {
            return ['Standaard' => $tekst, 'Tip een vakman' => 'Iets voor jou? Klussen uit de buurt oppakken via Klusmaat:', 'Kort' => 'Klusser gezocht in de buurt:'];
        }
        if (str_contains($url, '/blog')) {
            return ['Standaard' => $tekst, 'Tip' => 'Handig om te weten voor je zelf begint:', 'Samen doen' => 'Zullen we dit samen aanpakken?'];
        }
        return [
            'Standaard' => $tekst,
            'Tip een buur' => 'Buurtip: op Klusmaat zet je je klus op de werkbon en klussers uit de buurt nemen contact op.',
            'Ik zoek hulp' => 'Ik heb een klus. Weet jij iemand? Of kijk even mee:',
        ];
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
            return $inhoud . self::blok($url, $titel, 'Handig voor een ander?', 'Stuur dit artikel door.');
        }
        $beroep = (string) get_query_var('km_lp');
        if ($beroep !== '' && !is_404() && class_exists(\Klusmaat\Lokaal\Pagina::class)) {
            $plaats = (string) get_query_var('km_pl');
            $url = \Klusmaat\Lokaal\Pagina::url($beroep, $plaats !== '' ? $plaats : null);
            return $inhoud . self::omhulsel(self::blok($url, 'Zoek je een ' . lcfirst((string) preg_replace('/\s*[|–-]\s*Klusmaat.*$/u', '', wp_specialchars_decode(wp_get_document_title(), ENT_QUOTES))) . '? Zet je klus op de werkbon bij Klusmaat.', 'Ken je iemand die dit zoekt?'));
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
        echo '<style id="km-delen">.km-delen-vak{max-width:860px;margin:0 auto 24px;padding:0}.km-delen-uit>summary{list-style:none;width:max-content}.km-delen-uit>summary::-webkit-details-marker{display:none}.km-delen-uit[open]>summary{margin-bottom:16px}.km-delen{border-top:2px solid var(--km-inkt,#161B26);padding-top:16px;margin-top:8px}'
            . '.km-delen-kort{border:0;padding:0;margin:0 0 20px}.km-delen-kop{font-size:1.4rem;margin:0 0 8px}.km-delen p{margin:0 0 12px}'
            . '.km-delen-lijst{display:flex;flex-wrap:wrap;gap:8px;list-style:none;margin:0;padding:0}.km-delen-lijst li{margin:0}'
            . '.km-deel{display:inline-flex;align-items:center;min-height:44px;padding:0 14px;border:2px solid var(--km-inkt,#161B26);border-radius:0;background:var(--km-papier,#FCFCF9);color:var(--km-inkt,#161B26)!important;font:600 15px/1 var(--wp--preset--font-family--archivo,Archivo,sans-serif);text-decoration:none;cursor:pointer}'
            . '.km-delen-blad{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:16px;margin:0 0 12px}.km-delen-kaart{margin:0;border:2px solid var(--km-inkt,#161B26);background:var(--km-papier,#FCFCF9);align-self:start}'
            . '.km-delen-kaart img{display:block;width:100%;height:auto}.km-delen-kaart figcaption{padding:8px 10px;font-size:14px}.km-delen-kaart figcaption a{display:inline-block;padding:6px 0}.km-delen-bericht label{display:block;font-size:14px;margin-bottom:4px}'
            . '.km-delen-bericht textarea{box-sizing:border-box;width:100%;padding:10px 12px;border:2px solid var(--km-veldlijn,#767B70);border-radius:0;background:var(--km-papier,#FCFCF9);color:var(--km-balpen,#2547B5);font:700 20px/1.35 var(--km-font-pen,Kalam,cursive);resize:vertical}'
            . '.km-delen-tips{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}.km-delen-tips[hidden]{display:none}.km-delen-tips button{min-height:44px;padding:0 10px;border:1px solid var(--km-inkt,#161B26);background:transparent;color:inherit;font:inherit;font-size:14px;cursor:pointer}'
            . '.km-delen-tips button[aria-pressed=true]{background:var(--km-inkt,#161B26);color:#fff}.km-delen-melding{min-height:1.4em;margin:8px 0 0!important;font-size:14px;color:var(--km-goed,#1F6B3A)}'
            . '@media(max-width:640px){.km-delen-blad{grid-template-columns:minmax(0,1fr)}}'
            . '.km-deel:hover,.km-deel:focus-visible{background:var(--km-markeer,#F5DC00)}.km-deel-whatsapp{background:var(--km-inkt,#161B26);color:#fff!important}.km-deel-whatsapp:hover,.km-deel-whatsapp:focus-visible{color:var(--km-inkt,#161B26)!important}</style>' . "\n";
    }

    public static function script(): void
    {
        ?>
<script data-km-deel>
(function () {
    var bestanden = {};
    function bericht(blok) {
        var veld = blok.querySelector('textarea');
        return veld && veld.value.trim() ? veld.value.trim() : blok.getAttribute('data-tekst');
    }
    function adres(blok, kanaal) {
        var u = new URL(blok.getAttribute('data-url'), location.href);
        u.searchParams.set('utm_source', kanaal);
        u.searchParams.set('utm_medium', 'delen');
        return u.toString();
    }
    function meld(blok, tekst) { blok.querySelector('.km-delen-melding').textContent = tekst; }
    function kopieer(tekst, blok, gelukt) {
        var mislukt = function () { meld(blok, 'Kopiëren lukt niet in deze browser.'); };
        if (!navigator.clipboard) { mislukt(); return; }
        navigator.clipboard.writeText(tekst).then(function () { meld(blok, gelukt); }, mislukt);
    }
    document.querySelectorAll('[data-km-delen]').forEach(function (blok) {
        var kopie = blok.querySelector('[data-km-kopie]');
        kopie.parentNode.hidden = false;
        var tips = blok.querySelector('.km-delen-tips');
        if (tips) { tips.hidden = false; }
        if (!navigator.share) { return; }
        blok.querySelector('[data-km-meer]').parentNode.hidden = false;
        // Het plaatje alvast ophalen zodra het deelblad opengaat: delen moet direct na de tik gebeuren.
        var img = blok.querySelector('[data-km-beeld]'), uit = blok.querySelector('.km-delen-uit');
        if (img && navigator.canShare) {
            (uit || blok).addEventListener(uit ? 'toggle' : 'pointerover', function () { fetch(img.src).then(function (r) { return r.blob(); }).then(function (b) {
                bestanden[img.src] = new File([b], 'klusmaat.jpg', { type: 'image/jpeg' });
            }).catch(function () {}); }, { once: true });
        }
    });
    document.addEventListener('click', function (e) {
        var doel = e.target.closest('[data-km-kanaal],[data-km-kopie],[data-km-meer],[data-km-tip]');
        if (!doel) { return; }
        var blok = doel.closest('[data-km-delen]');
        var tekst = bericht(blok);
        if (doel.hasAttribute('data-km-tip')) {
            blok.querySelector('textarea').value = doel.getAttribute('data-km-tip');
            blok.querySelectorAll('[data-km-tip]').forEach(function (k) { k.setAttribute('aria-pressed', String(k === doel)); });
            return;
        }
        if (doel.hasAttribute('data-km-kopie')) {
            kopieer(adres(blok, 'link'), blok, 'Link gekopieerd.');
            return;
        }
        if (doel.hasAttribute('data-km-meer')) {
            var img = blok.querySelector('[data-km-beeld]');
            var data = { text: tekst, url: adres(blok, 'meer') };
            var bestand = img && bestanden[img.src];
            if (bestand && navigator.canShare({ files: [bestand] })) {
                data = { files: [bestand], text: tekst + ' ' + data.url };
            }
            navigator.share(data).catch(function () {});
            return;
        }
        var k = doel.getAttribute('data-km-kanaal');
        var u = adres(blok, k);
        var t = encodeURIComponent(tekst);
        if (k === 'whatsapp') { doel.href = 'https://wa.me/?text=' + encodeURIComponent(tekst + ' ' + u); }
        if (k === 'x') { doel.href = 'https://twitter.com/intent/tweet?url=' + encodeURIComponent(u) + '&text=' + t; }
        if (k === 'email') { doel.href = 'mailto:?subject=' + t + '&body=' + encodeURIComponent(tekst + '\n\n' + u); }
        // Facebook en LinkedIn nemen alleen de link aan. Zet het bericht daarom klaar om te plakken.
        if ((k === 'facebook' || k === 'linkedin') && blok.querySelector('textarea')) {
            kopieer(tekst, blok, 'Je bericht is gekopieerd. Plak het boven de link.');
        }
    });
})();
</script>
        <?php
    }
}
