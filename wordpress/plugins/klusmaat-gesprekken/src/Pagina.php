<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;
use Klusmaat\Core\Wp\WpCatalogus;

/** De pagina met het gesprek, en de verwijzingen ernaartoe bij de klant en de klusser. Werkt ook zonder JavaScript. */
final class Pagina
{
    public const OPTIE = 'klusmaat_gesprek_pagina';
    private static ?Toegang $wie = null;
    private static string $fout = '';
    private static string $tekst = '';

    public static function haken(): void
    {
        add_shortcode('klusmaat_gesprek', [self::class, 'inhoud']);
        add_action('template_redirect', [self::class, 'start'], 5);
        add_filter('body_class', static fn (array $k): array => self::is() ? array_merge($k, ['klusmaat-pagina']) : $k);
        add_filter('wp_robots', static fn (array $r): array => self::is() ? ['noindex' => true, 'nofollow' => true] : $r, 30);
        foreach (['klusmaat_deel_pagina', 'klusmaat_chat_zichtbaar'] as $f) {
            add_filter($f, static fn (mixed $x): mixed => self::is() ? false : $x);
        }
        // Het adres bevat de link van de klant. Die mag nooit naar een statistiekdienst.
        add_filter('klusmaat_tag_uitgesloten', static fn (bool $u): bool => $u || self::is());
        add_filter('wp_sitemaps_posts_query_args', static function (array $a): array {
            $a['post__not_in'] = array_merge((array) ($a['post__not_in'] ?? []), array_filter([(int) get_option(self::OPTIE, 0)]));
            return $a;
        }, 20);
        add_action('wp_enqueue_scripts', static function (): void {
            if (self::is()) {
                foreach (['css', 'js'] as $s) {
                    $v[$s] = (string) filemtime(dirname(KLUSMAAT_GESPREKKEN_BESTAND) . '/assets/gesprek.' . $s);
                }
                wp_enqueue_style('klusmaat-gesprek', plugins_url('assets/gesprek.css', KLUSMAAT_GESPREKKEN_BESTAND), [], $v['css']);
                wp_enqueue_script('klusmaat-gesprek', plugins_url('assets/gesprek.js', KLUSMAAT_GESPREKKEN_BESTAND), [], $v['js'], ['in_footer' => true, 'strategy' => 'defer']);
            }
        }, 20);
        add_filter('klusmaat_klant_ziet_klusser', [self::class, 'bijKlant'], 20, 3);
        add_filter('klusmaat_klus_details', [self::class, 'bijKlusser'], 30, 3);
        add_filter('klusmaat_dashboard_boven', [self::class, 'opDashboard'], 5, 2);
    }

    public static function is(): bool
    {
        $id = (int) get_option(self::OPTIE, 0);
        return $id > 0 && is_page($id);
    }

    /** @param array<string,mixed> $a */
    private static function basis(array $a): string
    {
        return add_query_arg($a, (string) get_permalink((int) get_option(self::OPTIE, 0)));
    }

    public static function klantUrl(int $klus, int $klusser): string
    {
        return self::basis(['g' => Toegang::token($klus, $klusser)]);
    }

    public static function klusserUrl(int $klus): string
    {
        return self::basis(['klus' => $klus]);
    }

    private static function eigenUrl(Toegang $w): string
    {
        return $w->kant === 'klant' ? self::basis(['g' => $w->token]) : self::klusserUrl((int) $w->klus['id']);
    }

    private static function nieuw(int $n): string
    {
        return $n === 0 ? '' : ' (' . $n . ' nieuw)';
    }

    /** Bellen of appen gaat voor. De chat is er voor wie dat liever niet doet. @param array<string,mixed>|null $g */
    private static function regel(string $url, ?array $g, string $kant, bool $direct): string
    {
        $n = Opslag::aantalNieuw($g, $kant);
        if ($n > 0) {
            return '<p class="km-gesprek-regel"><a href="' . esc_url($url) . '"><strong>Open de chat' . self::nieuw($n) . '</strong></a></p>';
        }
        return '<p class="km-gesprek-regel km-hulp-klein">' . ($direct ? 'Direct contact opnemen is sneller. ' : 'De klusser belt of appt je. ') . '<a href="' . esc_url($url) . '">' . ($g === null ? 'Liever contact via de chat? Klik hier' : 'Verder in de chat? Klik hier') . '</a></p>';
    }

    /** @param array<string,mixed> $klus */
    public static function bijKlant(string $h, int $uid, array $klus): string
    {
        $g = Opslag::van((int) $klus['id'], $uid);
        if (!Instellingen::alle()['aan'] && $g === null) {
            return $h;
        }
        return $h . self::regel(self::klantUrl((int) $klus['id'], $uid), $g, 'klant', \Klusmaat\Core\Wp\Contact::open($uid));
    }

    /** @param array<string,mixed> $klus */
    public static function bijKlusser(string $h, array $klus, string $kijker): string
    {
        if ($kijker !== 'klusser') {
            return $h;
        }
        $g = Opslag::van((int) $klus['id'], get_current_user_id());
        if (!Instellingen::alle()['aan'] && $g === null) {
            return $h;
        }
        return $h . self::regel(self::klusserUrl((int) $klus['id']), $g, 'klusser', true);
    }

    public static function opDashboard(string $h, int $uid): string
    {
        $l = Opslag::ongelezenVan($uid);
        if ($l === []) {
            return $h;
        }
        $r = '';
        foreach (array_slice($l, 0, 5) as $x) {
            $k = Kern::kern()->aanvragen->volledig((int) $x['aanvraag_id']);
            if ($k !== null) {
                $r .= '<li><a href="' . esc_url(self::klusserUrl((int) $k['id'])) . '">' . esc_html($k['naam'] . ', ' . mb_strtolower(WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE))) . '</a> (' . (int) $x['n'] . ' nieuw)</li>';
            }
        }
        return '<div class="km-melding km-melding-goed" role="status"><p>Je hebt nieuwe berichten van klanten</p><ul>' . $r . '</ul></div>' . $h;
    }

    public static function start(): void
    {
        if (!self::is()) {
            return;
        }
        Beveiliging::privekoppen();
        $p = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? wp_unslash($_POST) : []; // phpcs:ignore WordPress.Security.NonceVerification -- hieronder
        $bron = $p !== [] ? $p : wp_unslash($_GET); // phpcs:ignore WordPress.Security.NonceVerification
        $token = is_string($bron['g'] ?? null) ? $bron['g'] : '';
        $klus = absint($bron['klus'] ?? 0);
        if ($token === '' && $klus > 0 && !is_user_logged_in()) {
            wp_safe_redirect(Kern::url('inloggen'));
            exit;
        }
        $w = self::$wie = $token !== '' ? Toegang::alsKlant($token) : Toegang::alsKlusser($klus);
        if ($w === null) {
            status_header(404);
            return;
        }
        if ($p === []) {
            return;
        }
        // Bij de klant is zijn link het bewijs. De klusser heeft een account en dus een nonce nodig.
        if ($w->kant === 'klusser' && !wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_gesprek_' . $klus)) {
            self::$fout = 'Het scherm was verlopen. Probeer het opnieuw.';
            self::$tekst = (string) ($p['tekst'] ?? '');
            return;
        }
        $klaar = '';
        switch ((string) ($p['km_doe'] ?? '')) {
            case 'stuur':
                [$nr, self::$fout] = $w->stuur((string) ($p['tekst'] ?? ''));
                if ($nr === 0) {
                    self::$tekst = (string) ($p['tekst'] ?? '');
                    return;
                }
                break;
            case 'stop':
            case 'hervat':
                if ($w->kant === 'klant' && ($w->gesprek ??= Opslag::maak((int) $w->klus['id'], $w->klusser)) !== null) {
                    $stop = $p['km_doe'] === 'stop';
                    Opslag::zet((int) $w->gesprek['id'], ['gestopt_op' => $stop ? gmdate('Y-m-d H:i:s') : null]);
                    Kern::kern()->logboek->schrijf('klant', 0, $stop ? 'gesprek_gestopt' : 'gesprek_hervat', 'aanvraag', (int) $w->klus['id'], ['klusser' => $w->klusser]);
                }
                break;
            case 'meld':
                if ($w->gesprek !== null && empty($w->gesprek['gemeld_op'])) {
                    Beheer::gemeld($w, mb_substr(sanitize_textarea_field((string) ($p['reden'] ?? '')), 0, 1000));
                }
                $klaar = 'gemeld';
        }
        wp_safe_redirect(add_query_arg(array_filter(['gedaan' => $klaar]), self::eigenUrl($w)) . '#km-gesprek', 303);
        exit;
    }

    private static function verborgen(Toegang $w, string $doe): string
    {
        return '<input type="hidden" name="km_doe" value="' . esc_attr($doe) . '">' . ($w->kant === 'klant' ? '<input type="hidden" name="g" value="' . esc_attr($w->token) . '">'
            : '<input type="hidden" name="klus" value="' . (int) $w->klus['id'] . '">' . wp_nonce_field('km_gesprek_' . (int) $w->klus['id'], 'km_nonce', false, false));
    }

    public static function inhoud(): string
    {
        $w = self::$wie;
        if ($w === null) {
            return Weergave::pagina('<h1 class="km-paginatitel">Gesprek niet gevonden</h1><p class="km-inleiding">Deze link klopt niet, of het gesprek is gewist. Open het gesprek opnieuw via je persoonlijke link of via Mijn klussen.</p>');
        }
        $naam = $w->naam();
        $klus = mb_strtolower(WpCatalogus::naam((int) $w->klus['klustype_id'], WpCatalogus::KLUSTYPE)) . ' in ' . WpCatalogus::naam((int) $w->klus['plaats_id'], WpCatalogus::PLAATS);
        $s = Api::stand($w);
        $actie = esc_url(self::basis([]));
        $h = '<h1 class="km-paginatitel">Gesprek met ' . esc_html($naam) . '</h1><p class="km-inleiding">Over je klus: ' . esc_html($klus) . '.</p>';
        if ($w->kant === 'klusser') {
            $h = str_replace('Over je klus', 'Over de klus', $h) . '<p class="km-hulp-klein"><a href="' . esc_url(Kern::url('dashboard')) . '">Terug naar Mijn klussen</a></p>';
        }
        if (($_GET['gedaan'] ?? '') === 'gemeld') { // phpcs:ignore WordPress.Security.NonceVerification -- alleen een vaste tekst
            $h .= Weergave::melding('Bedankt voor je melding. Klusmaat leest dit gesprek en neemt zo nodig contact met je op.', 'goed');
        }
        $data = ['api' => rest_url('klusmaat-gesprekken/v1/berichten'), 'token' => $w->token, 'klus' => $w->kant === 'klusser' ? (int) $w->klus['id'] : '', 'nonce' => $w->kant === 'klusser' ? wp_create_nonce('wp_rest') : '', 'gelezen' => $s['gelezen']];
        $h .= '<div class="km-bon km-gesprek" id="km-gesprek"';
        foreach ($data as $k => $v) {
            $h .= ' data-' . $k . '="' . esc_attr((string) $v) . '"';
        }
        $h .= '><div class="km-gesprek-lijst" role="log" aria-label="Berichten" tabindex="0">';
        foreach ($s['berichten'] as $b) {
            $h .= '<p class="' . ($b['mij'] ? 'km-van-mij' : 'km-van-ander') . '" data-id="' . $b['id'] . '">' . esc_html($b['tekst']) . '<time>' . esc_html($b['wie'] . ', ' . $b['tijd']) . '</time></p>';
        }
        $h .= '</div><p class="km-gesprek-leeg"' . ($s['berichten'] === [] ? '' : ' hidden') . '>Nog geen berichten. Spreek bijvoorbeeld af wanneer ' . ($w->kant === 'klant' ? esc_html($naam) . ' kan komen kijken.' : 'je kunt komen kijken.') . '</p>';
        $h .= '<p class="km-hulp-klein km-gesprek-gelezen" hidden>Gelezen</p>';

        $h .= '<p class="km-gesprek-dicht"' . ($s['dicht'] === '' ? ' hidden' : '') . '>' . esc_html($s['dicht']) . '</p>';
        $h .= '<form method="post" action="' . $actie . '" class="km-gesprek-form"' . ($s['dicht'] === '' ? '' : ' hidden') . '>' . self::verborgen($w, 'stuur')
            . '<label class="km-label" for="km-bericht">Je bericht</label><textarea class="km-veld' . (self::$fout !== '' ? ' km-veld-fout' : '') . '" id="km-bericht" name="tekst" rows="3" maxlength="' . Api::MAX_TEKENS . '" required aria-describedby="km-gesprek-fout">' . esc_textarea(self::$tekst) . '</textarea>'
            . '<p class="km-fout" id="km-gesprek-fout" role="alert"' . (self::$fout === '' ? ' hidden' : '') . '>' . esc_html(self::$fout) . '</p><p class="km-acties">' . Weergave::knop('Verstuur') . '</p></form></div>';

        $h .= '<p class="km-hulp-klein">' . (Instellingen::mailWerkt()
            ? 'Ben je weg als er een antwoord komt? Dan krijg je een mail.'
            : 'Je krijgt nog geen mail bij een nieuw bericht. Kijk hier dus af en toe zelf.') . ($w->kant === 'klant' ? ' Bewaar deze pagina, bijvoorbeeld als bladwijzer. Deel de link niet: wie hem heeft, kan meelezen.' : '') . '</p>';

        $zeker = static fn (string $kop, string $in, bool $weg = false): string => '<details class="km-gesprek-meer"' . ($weg ? ' hidden' : '') . '><summary>' . $kop . '</summary>' . $in . '</details>';
        $gestopt = !empty($w->gesprek['gestopt_op']);
        if ($w->kant === 'klant') {
            $h .= $gestopt
                ? '<form method="post" action="' . $actie . '">' . self::verborgen($w, 'hervat') . Weergave::knop('Ga weer verder met dit gesprek') . '</form>'
                : $zeker('Stop dit gesprek', '<p>' . esc_html($naam) . ' kan je hier dan geen berichten meer sturen. Je telefoonnummer heeft de klusser wel. Je kunt later weer verdergaan.</p><form method="post" action="' . $actie . '">' . self::verborgen($w, 'stop') . Weergave::knop('Ja, stop') . '</form>');
        }
        // Zonder berichten valt er niets te melden. Het script toont dit blok na het eerste bericht.
        $h .= empty($w->gesprek['gemeld_op'])
                ? $zeker('Klopt er iets niet? Meld het', '<p>Klusmaat leest een gesprek alleen na een melding. Vertel wat er aan de hand is.</p><form method="post" action="' . $actie . '">' . self::verborgen($w, 'meld') . '<label class="km-label" for="km-reden">Wat is er gebeurd?</label><textarea class="km-veld" id="km-reden" name="reden" rows="3" maxlength="1000" required></textarea>' . Weergave::knop('Verstuur melding') . '</form>', $s['berichten'] === [])
            : '<p class="km-hulp-klein">Dit gesprek is gemeld bij Klusmaat.</p>';
        return Weergave::pagina($h);
    }
}
