<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\KlusmaatFout;

/**
 * De proefklusser: zo bekijkt een beheerder de kant van de klusser, zonder tweede wachtwoord en zonder uit te loggen.
 *
 * - Alleen wie als beheerder is ingelogd kan hem starten. Er is geen link of code die ook zonder dat werkt.
 * - De beheerder blijft ingelogd. Op de gewone site kijkt hij mee als proefklusser, in het beheer is hij gewoon zichzelf.
 * - De proefklusser ziet alleen proefklussen met verzonnen gegevens. Echte klussers en klanten zien hem en die klussen nooit.
 *   Die scheiding zit in de kern (kolom proef), niet hier.
 * - Er gaat geen mail en geen Telegram-bericht uit.
 */
final class Proef
{
    private const OPTIE = 'klusmaat_proef';
    private const KOEKJE = 'klusmaat_proef';
    private const NAAM = 'proefklusser';
    /** .invalid bestaat gegarandeerd niet, dus hier kan nooit post aankomen. */
    public const DOMEIN = '@klusmaat-proef.invalid';

    public static function haken(): void
    {
        add_filter('determine_current_user', [self::class, 'wie'], 99);
        add_action('init', [self::class, 'stop'], 1);
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Proefklusser', 'Proefklusser', Plugin::BEHEER, 'klusmaat-proef', [self::class, 'scherm']);
        }, 45);
        add_action('admin_post_klusmaat_proef', [self::class, 'start']);
        add_action('wp_body_open', [self::class, 'balk']);
        // Uitloggen als proefklusser betekent stoppen met de proef. De beheerder zelf blijft ingelogd.
        add_filter('logout_url', static fn (string $u): string => self::actief() ? self::stopUrl() : $u, 99);
        // Op dit account zelf kan niemand inloggen.
        add_filter('authenticate', static fn (mixed $u): mixed => $u instanceof \WP_User && $u->ID === self::uid() ? new \WP_Error('geen_toegang', 'De inloggegevens kloppen niet.') : $u, 999);
        add_filter('allow_password_reset', static fn (mixed $mag, mixed $id): mixed => (int) $id === self::uid() ? false : $mag, 99, 2);
        add_filter('wp_is_application_passwords_available_for_user', static fn (bool $mag, \WP_User $u): bool => $mag && $u->ID !== self::uid(), 99, 2);
    }

    /** @return array{uid:int,klussen:list<array{id:int,token:string}>} */
    private static function stand(): array
    {
        $o = get_option(self::OPTIE, []);
        return ['uid' => (int) ($o['uid'] ?? 0), 'klussen' => array_values((array) ($o['klussen'] ?? []))];
    }

    public static function uid(): int
    {
        return self::stand()['uid'];
    }

    public static function is(int $uid): bool
    {
        return $uid > 0 && $uid === self::uid();
    }

    public static function isKlus(int $klus): bool
    {
        return (int) (Plugin::kern()->aanvragen->volledig($klus)['proef'] ?? 0) === 1;
    }

    public static function actief(): bool
    {
        return isset($_COOKIE[self::KOEKJE]) && self::is(get_current_user_id());
    }

    /** Op de gewone site is een beheerder met een lopende proef de proefklusser. In het beheer verandert er niets. */
    public static function wie(mixed $id): mixed
    {
        if (!$id || !isset($_COOKIE[self::KOEKJE]) || is_admin() || ($GLOBALS['pagenow'] ?? '') === 'wp-login.php' || (defined('DOING_CRON') && DOING_CRON)) {
            return $id;
        }
        // Een aanvraag vanuit het beheer hoort bij de beheerder.
        if (str_contains((string) ($_SERVER['HTTP_REFERER'] ?? ''), '/wp-admin/') && str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), rest_get_url_prefix())) {
            return $id;
        }
        $uid = self::uid();
        return $uid > 0 && user_can((int) $id, Plugin::BEHEER) ? $uid : $id;
    }

    private static function stopUrl(): string
    {
        return add_query_arg('km_proef', 'stop', home_url('/'));
    }

    private static function koekje(bool $aan): void
    {
        setcookie(self::KOEKJE, $aan ? '1' : '', ['expires' => $aan ? 0 : 1, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    /** Stoppen haalt alleen het koekje weg. Dat kan geen kwaad, dus er is geen bevestiging nodig. */
    public static function stop(): void
    {
        if (($_GET['km_proef'] ?? '') === 'stop') { // phpcs:ignore WordPress.Security.NonceVerification
            self::koekje(false);
            wp_safe_redirect(isset($_COOKIE[self::KOEKJE]) ? admin_url('admin.php?page=klusmaat-proef') : home_url('/'));
            exit;
        }
    }

    public static function start(): void
    {
        if (!current_user_can(Plugin::BEHEER)) {
            wp_die('Je hebt hier geen toegang toe.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_proef');
        $uid = self::account();
        $s = self::stand();
        if (!empty($_POST['nieuw']) || $s['klussen'] === []) {
            self::gegevens($uid);
            self::klussen($uid, $s['klussen']);
        }
        self::koekje(true);
        wp_safe_redirect(Plugin::url('dashboard'));
        exit;
    }

    private static function account(): int
    {
        $uid = self::uid();
        if ($uid > 0 && get_userdata($uid) && Plugin::kern()->klussers->isProef($uid)) {
            return $uid;
        }
        $naam = self::NAAM;
        while (username_exists($naam)) {
            // Een bestaand account van iemand anders nooit overnemen.
            $naam = self::NAAM . '-' . strtolower(wp_generate_password(5, false));
        }
        $uid = wp_insert_user(['user_login' => $naam, 'user_email' => $naam . self::DOMEIN, 'user_pass' => wp_generate_password(64, true, true), 'display_name' => 'Proefklusser', 'nickname' => 'Proefklusser', 'role' => Plugin::ROL_KLUSSER, 'show_admin_bar_front' => 'false']);
        if (is_wp_error($uid)) {
            wp_die('De proefklusser kon niet worden gemaakt.', '', ['response' => 500]);
        }
        Plugin::kern()->klussers->maakProef($uid);
        update_option(self::OPTIE, ['uid' => $uid, 'klussen' => []], false);
        return $uid;
    }

    /** Zet de proefklusser terug naar het begin, ook als iemand in een vorige proef zijn gegevens heeft veranderd. */
    private static function gegevens(int $uid): void
    {
        update_user_meta($uid, 'klusmaat_plaatsen', array_map(static fn (\WP_Term $t): int => $t->term_id, WpCatalogus::plaatsen()));
        update_user_meta($uid, 'klusmaat_soorten', array_map(static fn (\WP_Term $t): int => $t->term_id, WpCatalogus::soorten()));
        update_user_meta($uid, 'klusmaat_telefoon', '0600000001');
        Bedrijf::bewaar($uid, ['bedrijf' => 'Proefbedrijf', 'kvk' => '00000000', 'adres' => 'Proefstraat 1', 'postcode' => '4701 AA', 'woonplaats' => 'Roosendaal']);
        Bedrijf::bewaarAntwoorden($uid, ['sinds' => '2015', 'verzekerd' => 'ja', 'co' => 'nee', 'voorrijkosten' => 'nee', 'offerte' => 'ja', 'tijden' => ['doordeweeks']]);
    }

    /** Drie nieuwe proefklussen. De vorige gaan dicht. @param list<array{id:int,token:string}> $oud */
    private static function klussen(int $uid, array $oud): void
    {
        $a = Plugin::kern()->aanvragen;
        foreach ($oud as $k) {
            try {
                $a->sluitenMetLink((string) $k['token']);
            } catch (KlusmaatFout) {
                continue;
            }
        }
        $nieuw = [];
        foreach ([['lekkage', 'wouw', 'Er druppelt water onder de gootsteen. De hoofdkraan is dicht.', 'zo_snel_mogelijk', '4724 AA'], ['binnen-schilderen', 'roosendaal', 'Woonkamer en gang schilderen, ongeveer 40 m2. De muren zijn al geplamuurd.', 'binnen_een_maand', '4701 AA'], ['planken-en-tv-ophangen', 'bergen-op-zoom', 'Een tv en drie planken ophangen aan een betonnen muur.', 'flexibel', '4611 AA']] as $n => [$soort, $plaats, $tekst, $moment, $pc]) {
            $s = get_term_by('slug', $soort, WpCatalogus::KLUSTYPE);
            $p = get_term_by('slug', $plaats, WpCatalogus::PLAATS);
            if (!$s instanceof \WP_Term || !$p instanceof \WP_Term) {
                continue;
            }
            $nieuw[] = $a->plaats(['klustype_id' => $s->term_id, 'plaats_id' => $p->term_id, 'omschrijving' => $tekst, 'gewenst_moment' => $moment, 'naam' => 'Proefklant ' . ($n + 1), 'email' => 'proefklant' . ($n + 1) . self::DOMEIN, 'telefoon' => '060000001' . $n, 'adres' => 'Proefstraat ' . ($n + 2), 'postcode' => $pc], null, true);
        }
        update_option(self::OPTIE, ['uid' => $uid, 'klussen' => $nieuw], false);
    }

    /** Bovenaan elke pagina, zodat niemand vergeet dat dit een proef is. */
    public static function balk(): void
    {
        if (!self::actief()) {
            return;
        }
        $h = '<div class="km-proefbalk" role="note" style="background:#161B26;color:#FCFCF9;padding:10px 24px;font:600 15px/1.5 Archivo,sans-serif;display:flex;flex-wrap:wrap;gap:4px 18px"><span>Je kijkt als proefklusser. Alles hier is verzonnen.</span><a style="color:#F5DC00" href="' . esc_url(Plugin::url('dashboard')) . '">Mijn klussen</a>';
        foreach (self::stand()['klussen'] as $n => $k) {
            $h .= '<a style="color:#F5DC00" href="' . esc_url(Plugin::url('mijn_klus', ['k' => (string) $k['token']])) . '">Klant ' . ($n + 1) . '</a>';
        }
        echo $h . '<a style="color:#F5DC00" href="' . esc_url(self::stopUrl()) . '">Stop de proef</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- hierboven ontsnapt
    }

    public static function scherm(): void
    {
        echo '<div class="wrap km-adm"><h1>Proefklusser</h1><p>Bekijk de site zoals een klusser hem ziet: klussen oppakken, teruggeven, de stand bijhouden en je profiel aanpassen. Je hoeft niet uit te loggen.</p>'
            . '<ul style="list-style:disc;padding-left:20px"><li>Alle klussen en klanten in de proef zijn verzonnen.</li><li>Echte klussers en klanten zien er niets van. De proef telt niet mee in de cijfers.</li><li>Er gaat geen mail en geen bericht in Telegram uit.</li></ul>'
            . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_proef">' . wp_nonce_field('klusmaat_proef', '_wpnonce', true, false)
            . '<p><button class="button button-primary button-large">Start de proef</button> <button class="button button-large" name="nieuw" value="1">Start met nieuwe klussen</button></p></form>'
            . '<p>Stoppen kan met de zwarte balk bovenaan de site. Daar staan ook de pagina\'s van de drie proefklanten.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
