<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\Telefoon;

/**
 * Direct contact tussen klant en klusser: bellen en WhatsApp.
 * De klusser ziet het nummer van de klant na het oppakken. Andersom alleen als de klusser dat zelf aanzet: het is zijn nummer.
 */
final class Contact
{
    public const META = 'klusmaat_direct_contact';

    public static function haken(): void
    {
        add_filter('klusmaat_klant_ziet_klusser', [self::class, 'bijKlant'], 15, 3);
        add_filter('klusmaat_dashboard_blokken', [self::class, 'keuze'], 5, 2);
        add_action('template_redirect', [self::class, 'opslaan'], 6);
    }

    /**
     * Knoppen voor WhatsApp en bellen. WhatsApp hoort bij het mobiele nummer; een vast nummer kun je alleen bellen.
     *
     * @param array{mobiel:string, vast:string} $nummers zie Telefoon::van()
     */
    public static function knoppen(array $nummers, string $tekst): string
    {
        ['mobiel' => $m, 'vast' => $v] = $nummers;
        $h = '';
        if (Telefoon::mobiel($m) || Telefoon::buitenlands($m)) {
            $n = Telefoon::internationaal($m);
            $h = '<a class="km-knop" href="' . esc_url('https://wa.me/' . $n . '?text=' . rawurlencode($tekst)) . '" target="_blank" rel="noopener noreferrer">WhatsApp</a> '
                . '<a class="km-knop km-knop-rand" href="' . esc_url('tel:+' . $n, ['tel']) . '">Bellen</a> ';
        }
        if (Telefoon::vast($v) || Telefoon::buitenlands($v)) {
            $h .= '<a class="km-knop' . ($h !== '' ? ' km-knop-rand' : '') . '" href="' . esc_url('tel:+' . Telefoon::internationaal($v), ['tel']) . '">' . ($h !== '' ? 'Bel vast nummer' : 'Bellen') . '</a>';
        }
        return $h === '' ? '' : '<p class="km-acties km-direct">' . trim($h) . '</p>';
    }

    /** @return array{mobiel:string, vast:string} */
    private static function vanKlusser(int $uid): array
    {
        return Telefoon::van(['telefoon' => (string) get_user_meta($uid, 'klusmaat_telefoon', true)]);
    }

    /** @param array<string,mixed> $klus */
    private static function titel(array $klus): string
    {
        return mb_strtolower(WpCatalogus::naam((int) $klus['klustype_id'], WpCatalogus::KLUSTYPE)) . ' in ' . WpCatalogus::naam((int) $klus['plaats_id'], WpCatalogus::PLAATS);
    }

    /** @param array<string,mixed> $klus klus die deze klusser heeft opgepakt */
    public static function naarKlant(array $klus): string
    {
        $n = Telefoon::van($klus);
        return self::knoppen($n, 'Hoi ' . $klus['naam'] . ', met ' . wp_get_current_user()->display_name . '. Ik heb je klus op Klusmaat opgepakt: ' . self::titel($klus) . '. Wanneer komt het jou uit?')
            . ($n['mobiel'] === '' && $n['vast'] !== '' ? '<p class="km-hulp-klein">Deze klant gaf alleen een vast nummer op. Appen kan dus niet.</p>' : '');
    }

    /** Mag de klant deze klusser rechtstreeks bereiken? */
    public static function open(int $uid): bool
    {
        return (bool) get_user_meta($uid, self::META, true) && self::knoppen(self::vanKlusser($uid), '') !== '' && Plugin::kern()->klussers->status($uid) === 'goedgekeurd';
    }

    /** @param array<string,mixed> $klus */
    public static function bijKlant(string $h, int $uid, array $klus): string
    {
        $u = self::open($uid) ? get_userdata($uid) : false;
        return $u ? $h . self::knoppen(self::vanKlusser($uid), 'Hoi ' . $u->display_name . ', je hebt mijn klus op Klusmaat opgepakt: ' . self::titel($klus) . '. Wanneer kun je komen kijken?') : $h;
    }

    public static function keuze(string $h, int $uid): string
    {
        $aan = (bool) get_user_meta($uid, self::META, true);
        return $h . '<h2 class="km-sectiekop km-klein" id="km-contact">Mogen klanten jou bellen of appen?</h2>'
            . (($_GET['contact'] ?? '') === 'ok' ? Weergave::melding($aan ? 'Aan. Klanten van klussen die jij oppakt, zien nu knoppen om je te bellen of te appen.' : 'Uit. Klanten zien je nummer niet.', 'goed') : '') // phpcs:ignore WordPress.Security.NonceVerification
            . '<form method="post" action="' . esc_url(Plugin::url('dashboard')) . '">' . Weergave::verborgen('direct_contact', 'km_direct_contact')
            . '<label class="km-optie"><input type="checkbox" name="aan" value="1"' . checked($aan, true, false) . '><span>Ja, geef mijn nummer aan klanten van klussen die ik oppak</span></label>'
            . '<p class="km-hulp-klein">Andere bezoekers zien je nummer nooit.</p>' . Weergave::knop('Opslaan') . '</form>';
    }

    public static function opslaan(): void
    {
        if (($_POST['km_actie'] ?? '') !== 'direct_contact' || !Plugin::isPagina('dashboard') || !is_user_logged_in() || !wp_verify_nonce((string) wp_unslash($_POST['km_nonce'] ?? ''), 'km_direct_contact')) {
            return;
        }
        $uid = get_current_user_id();
        if (Plugin::kern()->klussers->status($uid) === 'goedgekeurd') {
            update_user_meta($uid, self::META, empty($_POST['aan']) ? 0 : 1);
        }
        wp_safe_redirect(Plugin::url('dashboard', ['contact' => 'ok']) . '#km-contact', 303);
        exit;
    }
}
