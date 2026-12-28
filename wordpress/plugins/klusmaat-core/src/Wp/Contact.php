<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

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

    /** 06 12345678 en +31 6 12345678 worden 31612345678; andere landen blijven zoals ze zijn. */
    public static function nummer(string $t): string
    {
        $n = (string) preg_replace('/^00/', '', (string) preg_replace('/\D+/', '', $t));
        return (string) preg_replace('/^(?:31)?0(?=\d{9}$)/', '31', $n);
    }

    /** Knoppen voor WhatsApp en bellen. WhatsApp alleen bij een Nederlands mobiel nummer. */
    public static function knoppen(string $telefoon, string $tekst): string
    {
        $n = self::nummer($telefoon);
        if (strlen($n) < 9) {
            return '';
        }
        $app = preg_match('/^316\d{8}$/', $n) === 1;
        return '<p class="km-acties km-direct">' . ($app ? '<a class="km-knop" href="' . esc_url('https://wa.me/' . $n . '?text=' . rawurlencode($tekst)) . '" target="_blank" rel="noopener noreferrer">WhatsApp</a> ' : '')
            . '<a class="km-knop' . ($app ? ' km-knop-rand' : '') . '" href="' . esc_url('tel:+' . $n, ['tel']) . '">Bellen</a></p>';
    }

    /** @param array<string,mixed> $klus */
    private static function titel(array $klus): string
    {
        return mb_strtolower(WpCatalogus::naam((int) $klus['klustype_id'], WpCatalogus::KLUSTYPE)) . ' in ' . WpCatalogus::naam((int) $klus['plaats_id'], WpCatalogus::PLAATS);
    }

    /** @param array<string,mixed> $klus klus die deze klusser heeft opgepakt */
    public static function naarKlant(array $klus): string
    {
        return self::knoppen((string) $klus['telefoon'], 'Hoi ' . $klus['naam'] . ', met ' . wp_get_current_user()->display_name . '. Ik heb je klus op Klusmaat opgepakt: ' . self::titel($klus) . '. Wanneer komt het jou uit?');
    }

    /** Mag de klant deze klusser rechtstreeks bereiken? */
    public static function open(int $uid): bool
    {
        return (bool) get_user_meta($uid, self::META, true) && strlen(self::nummer((string) get_user_meta($uid, 'klusmaat_telefoon', true))) >= 9 && Plugin::kern()->klussers->status($uid) === 'goedgekeurd';
    }

    /** @param array<string,mixed> $klus */
    public static function bijKlant(string $h, int $uid, array $klus): string
    {
        $u = self::open($uid) ? get_userdata($uid) : false;
        return $u ? $h . self::knoppen((string) get_user_meta($uid, 'klusmaat_telefoon', true), 'Hoi ' . $u->display_name . ', je hebt mijn klus op Klusmaat opgepakt: ' . self::titel($klus) . '. Wanneer kun je komen kijken?') : $h;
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
