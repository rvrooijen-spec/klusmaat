<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

use Klusmaat\Core\Wp\Plugin as Kern;

/** De knop en het venster rechtsonder. Zonder gekoppelde telefoon staat er niets: een chat waar niemand leest is erger dan geen chat. */
final class Venster
{
    public static function haken(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'bestanden']);
        add_action('wp_footer', [self::class, 'toon'], 5);
        add_filter('body_class', static fn (array $k): array => self::zichtbaar() ? array_merge($k, ['km-heeft-chat']) : $k);
    }

    public static function zichtbaar(): bool
    {
        static $z = null;
        return $z ??= (bool) apply_filters('klusmaat_chat_zichtbaar', self::bepaal());
    }

    private static function bepaal(): bool
    {
        $i = Instellingen::alle();
        if (!$i['aan'] || !Koppeling::klaar() || is_404() || is_search()) {
            return false;
        }
        foreach (['werkbon', 'mijn_klus', 'inloggen', 'dashboard'] as $prive) {
            if (Kern::isPagina($prive)) {
                return false;
            }
        }
        return in_array(self::groep(), $i['paginas'], true);
    }

    private static function groep(): string
    {
        return match (true) {
            is_front_page() => 'home',
            (string) get_query_var('km_lp') !== '' => 'lokaal',
            (string) get_query_var('km_hulp') !== '' => 'hulp',
            is_singular('klusmaat_artikel') || is_page('blog') => 'blog',
            Kern::isPagina('klusser_worden') => 'klusser_worden',
            Kern::isPagina('contact') => 'contact',
            default => 'overig',
        };
    }

    public static function bestanden(): void
    {
        if (!self::zichtbaar()) {
            return;
        }
        foreach (['css', 'js'] as $s) {
            $v[$s] = (string) filemtime(dirname(KLUSMAAT_CHAT_BESTAND) . "/assets/chat.$s");
        }
        wp_enqueue_style('klusmaat-chat', plugins_url('assets/chat.css', KLUSMAAT_CHAT_BESTAND), [], $v['css']);
        wp_enqueue_script('klusmaat-chat', plugins_url('assets/chat.js', KLUSMAAT_CHAT_BESTAND), [], $v['js'], ['in_footer' => true, 'strategy' => 'defer']);
    }

    public static function toon(): void
    {
        if (!self::zichtbaar()) {
            return;
        }
        $i = Instellingen::alle();
        $wa = Instellingen::nummer((string) $i['whatsapp']);
        // hidden: zonder JavaScript werkt de chat niet, dus dan ook geen dode knop.
        echo '<div class="km-chat" id="km-chat" hidden data-api="' . esc_url(rest_url('klusmaat-chat/v1/berichten')) . '">'
            . '<button type="button" class="km-chat-knop" aria-expanded="false" aria-controls="km-chat-venster">' . esc_html($i['tekst_knop']) . '<span class="km-chat-teller" hidden></span></button>'
            . '<section class="km-chat-venster" id="km-chat-venster" aria-labelledby="km-chat-kop" hidden>'
            . '<div class="km-chat-balk"><h2 id="km-chat-kop">' . esc_html($i['tekst_kop']) . '</h2><button type="button" class="km-chat-dicht">Sluiten</button></div>'
            . '<div class="km-chat-lijst" role="log" aria-label="Berichten" tabindex="0"><p class="km-chat-van-ons km-chat-welkom">' . esc_html($i['tekst_aanwezig']) . '</p></div>'
            . '<form class="km-chat-form" novalidate><label for="km-chat-tekst">Je vraag</label>'
            . '<textarea id="km-chat-tekst" rows="2" maxlength="' . Api::MAX_TEKENS . '" aria-describedby="km-chat-uitleg km-chat-fout"></textarea>'
            . '<input type="text" name="website" class="km-chat-val" tabindex="-1" autocomplete="off" aria-hidden="true">'
            . '<p class="km-chat-gekozen" role="status" hidden><span></span> <button type="button">Haal weg</button></p>'
            . '<p class="km-chat-fout" id="km-chat-fout" role="alert" hidden></p>'
            . '<div class="km-chat-acties"><button type="submit">Verstuur</button>'
            . (Foto::kan() ? '<span class="km-chat-foto"><input type="file" id="km-chat-foto" accept="image/jpeg,image/png,image/webp"><label for="km-chat-foto">Voeg foto toe</label></span>' : '')
            . ($wa !== '' ? '<a href="' . esc_url('https://wa.me/' . $wa) . '" target="_blank" rel="noopener nofollow">Liever via WhatsApp</a>' : '')
            . '</div><p class="km-chat-uitleg" id="km-chat-uitleg">' . esc_html($i['tekst_privacy'])
            . ' <a href="' . esc_url(Kern::url('privacy')) . '">Privacy</a></p></form></section></div>';
    }
}
