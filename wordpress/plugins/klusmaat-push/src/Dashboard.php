<?php
declare(strict_types=1);

namespace Klusmaat\Push;

use Klusmaat\Core\Wp\Plugin as Kern;

/** Het blok op Mijn klussen waarmee een klusser meldingen op dit toestel aan- en uitzet. */
final class Dashboard
{
    public static function haken(): void
    {
        add_filter('klusmaat_dashboard_blokken', [self::class, 'blok'], 8, 2);
        add_action('wp_head', static function (): void {
            if (Kern::isPagina('dashboard')) {
                echo '<link rel="manifest" href="' . esc_url(home_url('/klusmaat.webmanifest')) . '"><link rel="apple-touch-icon" href="' . esc_url(plugins_url('assets/icoon-192.png', KLUSMAAT_PUSH_BESTAND)) . '"><meta name="apple-mobile-web-app-title" content="Klusmaat">' . "\n";
            }
        });
    }

    public static function blok(string $html, int $uid): string
    {
        $sleutel = Kern::kern()->klussers->status($uid) === 'goedgekeurd' ? Verzender::openbaar() : '';
        if ($sleutel === '') {
            return $html;
        }
        $js = dirname(KLUSMAAT_PUSH_BESTAND) . '/assets/dashboard.js';
        wp_enqueue_script('klusmaat-push', plugins_url('assets/dashboard.js', KLUSMAAT_PUSH_BESTAND), [], (string) filemtime($js), ['in_footer' => true, 'strategy' => 'defer']);
        return $html . '<h2 class="km-sectiekop km-klein" id="km-push-kop">Meldingen op dit toestel</h2><div class="km-bon" id="km-push" data-sleutel="' . esc_attr($sleutel) . '" data-werker="' . esc_url(home_url('/klusmaat-meldingen.js')) . '" data-map="' . esc_url(home_url('/')) . '" data-api="' . esc_url(rest_url('klusmaat-push/v1/')) . '" data-nonce="' . esc_attr(wp_create_nonce('wp_rest')) . '">'
            . '<p data-km-push-tekst>Krijg meteen een melding als er een klus is die bij je past, of als een klant jou kiest.</p>'
            . '<div data-km-push-iphone hidden><p>Op een iPhone of iPad moet Klusmaat eerst op je beginscherm staan.</p><ol><li>Open deze pagina in Safari.</li><li>Tik op de knop Deel en kies Zet op beginscherm.</li><li>Open Klusmaat vanaf je beginscherm, log in en zet hier de meldingen aan.</li></ol></div>'
            . '<div class="km-acties"><button class="km-knop" type="button" data-km-push-aan hidden>Zet meldingen aan</button><button class="km-knop" type="button" data-km-push-proef hidden>Stuur een proefmelding</button><button class="km-knop km-knop-rand" type="button" data-km-push-uit hidden>Zet meldingen uit</button></div>'
            . '<p class="km-hulp-klein" role="status" data-km-push-stand></p></div>';
    }
}
