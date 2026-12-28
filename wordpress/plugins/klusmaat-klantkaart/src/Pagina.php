<?php
declare(strict_types=1);

namespace Klusmaat\Klantkaart;

use Klusmaat\Core\Telefoon;
use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;
use Klusmaat\Core\Wp\WpCatalogus;

/**
 * De klantkaart. Bewust een kale pagina buiten het thema om: geen statistieken, geen chat, geen scripts van anderen.
 * Bekijken kan met de link. Iets doen kan alleen als beheerder.
 */
final class Pagina
{
    private const MELDINGEN = [
        'notitie' => 'Notitie bewaard.', 'gesloten' => 'De klus is gesloten.', 'was_gesloten' => 'Deze klus was al gesloten.',
        'nieuw' => 'De oude links werken niet meer. Je kijkt nu via een nieuwe link.',
    ];

    public static function haken(): void
    {
        add_action('init', [Opslag::class, 'bijwerken'], 20);
        add_action('wp_loaded', [self::class, 'start'], 20);
        add_filter('klusmaat_klantkaart_url', static fn (string $u, int $klus): string => $u !== '' ? $u : Link::maak($klus), 10, 2);
        add_action('klusmaat_gegevens_gewist', static function (array $ids): void {
            Opslag::wisNotities(array_map('intval', $ids));
        });
        add_action('klusmaat_dagelijks', [Opslag::class, 'opruimen'], 20);
        add_filter('klusmaat_logboek_acties', static fn (array $l): array => $l + ['klantkaart_bekeken' => 'Klantkaart bekeken via link', 'klantkaart_notitie' => 'Notitie bij klant bewaard', 'klantkaart_ingetrokken' => 'Links van klantkaart ongeldig gemaakt']);
        // Foto's van de klus horen bij de kaart, ook zonder inloggen en ook als de site nog besloten is.
        add_filter('klusmaat_foto_mag', static fn (bool $mag, int $klus): bool => $mag || self::fotoKlus() === $klus, 10, 2);
        add_filter('klusmaat_besloten_binnen', static fn ($b) => $b === true || self::fotoKlus() > 0 ? true : $b);
        add_action('admin_init', static function (): void {
            if (function_exists('wp_add_privacy_policy_content')) {
                wp_add_privacy_policy_content('Klusmaat Klantkaart', '<p>Wij openen je gegevens via een beveiligde link die na ' . Link::DAGEN . ' dagen verloopt. We houden bij wanneer zo\'n link is geopend.</p>');
            }
        });
    }

    /** De klus van een geldige kaartlink bij een foto, anders 0. */
    private static function fotoKlus(): int
    {
        $t = $_GET['kaart'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification -- de link zelf is het bewijs
        $l = isset($_GET['km_foto']) && is_string($t) && $t !== '' ? Link::lees($t) : null; // phpcs:ignore WordPress.Security.NonceVerification
        return $l !== null && (!$l['verlopen'] || self::baas()) ? $l['klus'] : 0;
    }

    private static function baas(): bool
    {
        return is_user_logged_in() && current_user_can(Kern::BEHEER);
    }

    public static function start(): void
    {
        $token = is_admin() ? null : Link::uitAdres();
        if ($token === null) {
            return;
        }
        Beveiliging::privekoppen();
        header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; font-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        $l = Link::lees($token);
        if ($l === null) {
            self::toon('Link werkt niet', '<h1 class="km-paginatitel">Deze link werkt niet</h1><p class="km-inleiding">Hij is niet compleet of ingetrokken. Open de klus opnieuw vanuit Telegram.</p>', 404);
        }
        if ($l['verlopen'] && !self::baas()) {
            self::toon('Link verlopen', '<h1 class="km-paginatitel">Deze link is verlopen</h1><p class="km-inleiding">Een link werkt ' . Link::DAGEN . ' dagen. Log in om de klant toch te bekijken, of open de klus opnieuw vanuit Telegram.</p><p class="km-acties"><a class="km-knop" href="' . esc_url(self::login($token)) . '">Inloggen</a></p>', 410);
        }
        $k = Kern::kern()->aanvragen->volledig($l['klus']);
        if ($k === null) {
            self::toon('Klus niet gevonden', '<h1 class="km-paginatitel">Deze klus bestaat niet meer</h1>', 404);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            self::verwerk($l['klus'], $token);
        }
        self::noteer($l['klus']);
        self::toon('Klus ' . $l['klus'], self::kaart($k, $token));
    }

    private static function adres(string $token): string
    {
        return home_url('/klantkaart/' . $token . '/');
    }

    private static function login(string $token): string
    {
        return wp_login_url(self::adres($token));
    }

    /** Wie de link opent, komt in het logboek. Hooguit één keer per uur per klus. */
    private static function noteer(int $klus): void
    {
        $slot = 'klusmaat_kaart_' . $klus . '_' . get_current_user_id();
        if (!get_transient($slot)) {
            set_transient($slot, 1, HOUR_IN_SECONDS);
            Kern::kern()->logboek->schrijf(self::baas() ? 'beheerder' : 'systeem', get_current_user_id(), 'klantkaart_bekeken', 'aanvraag', $klus);
        }
    }

    private static function verwerk(int $klus, string $token): never
    {
        $p = wp_unslash($_POST);
        if (!self::baas()) {
            wp_safe_redirect(self::login($token));
            exit;
        }
        if (!wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_kaart_' . $klus)) {
            self::toon('Verlopen', '<h1 class="km-paginatitel">Het scherm was verlopen</h1><p class="km-inleiding">Er is niets veranderd.</p><p class="km-acties"><a class="km-knop" href="' . esc_url(self::adres($token)) . '">Terug naar de klant</a></p>', 403);
        }
        $ik = get_current_user_id();
        $naar = self::adres($token);
        $m = '';
        switch ((string) ($p['km_actie'] ?? '')) {
            case 'notitie':
                Opslag::bewaarNotitie($klus, mb_substr(sanitize_textarea_field((string) ($p['notitie'] ?? '')), 0, 2000));
                Kern::kern()->logboek->schrijf('beheerder', $ik, 'klantkaart_notitie', 'aanvraag', $klus);
                $m = 'notitie';
                break;
            case 'sluiten':
                $goed = Kern::kern()->aanvragen->sluitenDoorBeheerder($klus, $ik);
                if ($goed) {
                    do_action('klusmaat_klus_gesloten', $klus, 'beheer');
                }
                $m = $goed ? 'gesloten' : 'was_gesloten';
                break;
            case 'intrekken':
                Opslag::trekIn($klus);
                Kern::kern()->logboek->schrijf('beheerder', $ik, 'klantkaart_ingetrokken', 'aanvraag', $klus);
                $naar = Link::maak($klus);
                $m = 'nieuw';
        }
        wp_safe_redirect($m !== '' ? add_query_arg('gedaan', $m, $naar) : $naar, 303);
        exit;
    }

    /** 06 12345678 en +31 6 12345678 worden 31612345678; andere landen blijven zoals ze zijn. */
    private static function slot(): string
    {
        return '<svg aria-hidden="true" width="16" height="18" viewBox="0 0 16 18"><path fill="none" stroke="currentColor" stroke-width="2" d="M4 8V5a4 4 0 0 1 8 0v3"/><path fill="currentColor" d="M1 8h14v10H1z"/></svg>';
    }

    /** Een knop die werkt na inloggen, en anders zichtbaar op slot staat. */
    private static function doe(string $tekst, string $url, bool $baas, bool $hoofd = false): string
    {
        if (!$baas) {
            return '<button type="button" class="kk-slot" disabled>' . self::slot() . esc_html($tekst) . '</button>';
        }
        return '<a class="km-knop' . ($hoofd ? '' : ' km-knop-rand') . '" href="' . esc_url($url, ['https', 'tel', 'mailto', 'http']) . '"' . (str_starts_with($url, 'http') ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . esc_html($tekst) . '</a>';
    }

    private static function formulier(string $actie, int $klus, string $token, string $inhoud): string
    {
        return '<form method="post" action="' . esc_url(self::adres($token)) . '">' . Weergave::verborgen($actie, 'km_kaart_' . $klus) . $inhoud . '</form>';
    }

    /** @param array<string,mixed> $k */
    private static function kaart(array $k, string $token): string
    {
        $id = (int) $k['id'];
        $baas = self::baas();
        $open = $k['status'] === 'open';
        $soort = WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE);
        $plaats = WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS);
        $gewist = (string) $k['email'] === '' && Telefoon::tekst($k) === '';
        $rij = static fn (string $kop, string $html): string => '<dt>' . $kop . '</dt><dd>' . $html . '</dd>';

        $h = '<h1 class="km-paginatitel">' . esc_html($gewist ? 'Klus ' . $id : (string) $k['naam']) . '</h1>';
        $m = self::MELDINGEN[(string) ($_GET['gedaan'] ?? '')] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification -- alleen een vaste tekst
        if ($m !== '' && $baas) {
            $h .= Weergave::melding($m, 'goed');
        }
        $h .= '<div class="km-bon"><div class="km-bon-kop"><h2>Klant</h2><span>Klus ' . $id . '</span></div>';
        $h .= $gewist ? '<p>De gegevens van deze klant zijn gewist.</p>' : '<dl class="km-gegevens">'
            . $rij('Naam', esc_html((string) $k['naam'])) . $rij('Telefoon', esc_html(Telefoon::tekst($k))) . $rij('E-mail', esc_html((string) $k['email']))
            . $rij('Adres', esc_html((string) $k['adres']) . '<br>' . esc_html($k['postcode'] . ' ' . $plaats)) . $rij('Bellen', esc_html(Weergave::belmomenten((string) $k['bel_momenten']))) . '</dl>';
        $h .= '</div>';

        // Knoppen
        $h .= '<section class="kk-doen" aria-labelledby="kk-doen"><h2 class="km-sectiekop km-klein" id="kk-doen">Wat wil je doen?</h2>';
        if (!$baas) {
            $h .= is_user_logged_in()
                ? '<p class="km-hulp-klein">Dit account mag hier niets wijzigen. Log in als beheerder.</p>'
                : '<p class="km-hulp-klein">De knoppen staan op slot. Log in om ze te gebruiken. Daarna kom je hier terug.</p>';
            $h .= '<p class="km-acties"><a class="km-knop" href="' . esc_url(self::login($token)) . '">Inloggen</a></p>';
        }
        if (!$gewist) {
            ['mobiel' => $mobiel, 'vast' => $vast] = Telefoon::van($k);
            $n = Telefoon::internationaal($mobiel !== '' ? $mobiel : $vast);
            $titel = mb_strtolower($soort) . ' in ' . $plaats;
            $h .= '<div class="kk-knoppen">' . self::doe('Bel klant', 'tel:+' . $n, $baas, true);
            if ($mobiel !== '' && $vast !== '') {
                $h .= self::doe('Bel vast nummer', 'tel:+' . Telefoon::internationaal($vast), $baas);
            }
            if (Telefoon::mobiel($mobiel) || Telefoon::buitenlands($mobiel)) {
                $h .= self::doe('WhatsApp', 'https://wa.me/' . $n . '?text=' . rawurlencode('Hoi ' . $k['naam'] . ', je hebt bij Klusmaat een klus geplaatst: ' . $titel . '.'), $baas);
            }
            $h .= self::doe('Mailen', 'mailto:' . $k['email'] . '?subject=' . rawurlencode('Je klus bij Klusmaat: ' . $titel), $baas)
                . self::doe('Route', 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($k['adres'] . ', ' . $k['postcode'] . ' ' . $plaats . ', Nederland'), $baas) . '</div>';
        }
        $h .= '</section>';

        // Klus
        $h .= '<div class="km-bon"><div class="km-bon-kop"><h2>' . esc_html($soort) . '</h2><span>' . ($open ? 'Open' : 'Gesloten') . '</span></div><dl class="km-gegevens">'
            . $rij('Plaats', esc_html($plaats)) . $rij('Wanneer', esc_html(Weergave::moment((string) $k['gewenst_moment'])))
            . $rij('Omschrijving', (string) $k['omschrijving'] !== '' ? nl2br(esc_html((string) $k['omschrijving'])) : 'Gewist')
            . $rij('Klussers', (int) $k['opgepakt_aantal'] . ' van maximaal ' . (int) $k['max_klussers']) . $rij('Geplaatst op', esc_html(Weergave::datum((string) $k['aangemaakt_op']))) . '</dl>'
            . (string) apply_filters('klusmaat_klus_details', '', $k, 'kaart', $token);
        if ($open) {
            $h .= $baas
                ? '<details class="kk-zeker"><summary>Klus sluiten</summary><p>Klussers kunnen hem dan niet meer oppakken. Terugdraaien kan niet.</p>' . self::formulier('sluiten', $id, $token, Weergave::knop('Ja, sluit deze klus')) . '</details>'
                : '<p class="km-acties">' . self::doe('Klus sluiten', '', false) . '</p>';
        }
        $h .= '</div>';

        // Klussers
        $h .= '<h2 class="km-sectiekop km-klein">Wie heeft de klus opgepakt?</h2>';
        $wie = Kern::kern()->aanvragen->klussersVan($id);
        if ($wie === []) {
            $h .= '<p>Nog niemand.</p>';
        } else {
            $h .= '<ul class="km-lijst">';
            foreach ($wie as $uid) {
                $u = get_userdata($uid);
                $tel = Telefoon::internationaal((string) get_user_meta($uid, 'klusmaat_telefoon', true));
                $h .= '<li class="kk-klusser"><strong>' . esc_html($u ? $u->display_name : 'Klusser die er niet meer is') . '</strong>' . ($u && $tel !== '' ? self::doe('Bel klusser', 'tel:+' . $tel, $baas) : '') . '</li>';
            }
            $h .= '</ul>';
        }

        // Notitie: alleen voor wie is ingelogd, want hier staan eigen woorden over een klant
        if (!$gewist) {
            [$tekst, $op] = Opslag::notitie($id);
            $h .= '<h2 class="km-sectiekop km-klein" id="kk-notitie">Eigen notitie</h2>';
            $h .= $baas
                ? '<div class="km-bon km-bon-geel">' . self::formulier('notitie', $id, $token, '<label class="km-label" for="kk-tekst">Alleen beheerders zien dit' . ($op !== '' ? '. Bewaard op ' . esc_html(Weergave::datum($op)) : '') . '</label><textarea class="km-veld" id="kk-tekst" name="notitie" rows="4" maxlength="2000">' . esc_textarea($tekst) . '</textarea>' . Weergave::knop('Bewaar notitie')) . '</div>'
                : '<p class="km-hulp-klein">' . ($tekst !== '' ? 'Er staat een notitie. Die zie je na inloggen.' : 'Een notitie maken kan na inloggen.') . '</p>';
        }
        $h .= '<p class="km-hulp-klein">Deel deze link niet: wie hem heeft, ziet de gegevens van de klant. Hij werkt ' . Link::DAGEN . ' dagen.</p>';
        if ($baas) {
            $h .= '<div class="km-acties">' . self::formulier('intrekken', $id, $token, '<button class="km-knop km-knop-rand" type="submit">Maak oude links ongeldig</button>') . '<a class="km-knop km-knop-rand" href="' . esc_url(admin_url('admin.php?page=klusmaat-klussen')) . '">Alle klussen in het beheer</a></div>';
        }
        return $h;
    }

    private static function toon(string $titel, string $html, int $code = 200): never
    {
        status_header($code);
        header('Content-Type: text/html; charset=utf-8');
        $css = get_theme_file_path('assets/css/klusmaat.css');
        // phpcs:disable WordPress.Security.EscapeOutput -- hierboven ontsnapt
        echo '<!doctype html><html lang="nl-NL"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow, noarchive"><meta name="referrer" content="no-referrer"><meta name="format-detection" content="telephone=no, email=no, address=no"><title>' . esc_html($titel) . ' | Klusmaat</title>';
        if (function_exists('wp_print_font_faces')) {
            wp_print_font_faces();
        }
        if (is_file($css)) {
            echo '<link rel="stylesheet" href="' . esc_url(get_theme_file_uri('assets/css/klusmaat.css') . '?v=' . filemtime($css)) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources
        }
        echo '<style>body{margin:0;background:#E3E6DF;color:#161B26;font-family:Archivo,system-ui,sans-serif;font-size:18px;line-height:1.5}*{box-sizing:border-box}'
            . '.kk-kop{padding:20px 24px;font-weight:800;font-size:24px;max-width:860px;margin:auto}.kk{max-width:860px;margin:auto;padding:0 24px 72px}.kk .km-bon{transform:none}'
            . '.kk-knoppen{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-top:16px}.kk-knoppen .km-knop{display:flex;align-items:center}.kk-doen p{margin:0 0 12px}'
            . '.kk-slot,.km-bon .kk-slot{display:inline-flex;align-items:center;gap:10px;min-height:56px;padding:14px 18px;font-family:inherit;font-size:18px;font-weight:700;line-height:1.2;color:#4B5260;background:transparent;border:2px dashed #767B70;border-radius:0;text-align:left;cursor:not-allowed}'
            . '.kk-slot svg{flex:none}.kk-klusser{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}'
            . '.kk-zeker{border-top:1px solid #C9CEC4;padding-top:12px;margin-top:16px}.kk-zeker summary{font-weight:700;cursor:pointer;min-height:44px;display:flex;align-items:center;text-decoration:underline}.kk textarea{width:100%;margin-bottom:12px}</style></head>'
            . '<body class="klusmaat-pagina"><header class="kk-kop">Klusmaat</header><main class="kk"><div class="km-pagina">' . $html . '</div></main></body></html>';
        // phpcs:enable
        exit;
    }
}
