<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\KlusmaatFout;

/** De klant kiest op zijn eigen pagina wie de klus doet. De klus sluit, de anderen krijgen bericht en zien zijn gegevens niet meer. */
final class Keuze
{
    private static string $melding = '';
    private static string $soort = 'goed';
    /** Klusser waarvoor de klant nog ja moet zeggen, of 0. */
    private static int $bevestig = 0;

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'verwerk'], 2);
        add_action('klusmaat_klus_gekozen', [self::class, 'mailGekozen'], 10, 2);
        add_action('klusmaat_klus_heropend', [self::class, 'mailHeropend'], 10, 2);
        add_filter('klusmaat_klant_ziet_klusser', static fn (string $h, int $uid, array $klus = [], string $token = ''): string => $klus === [] ? $h : $h . self::knop($klus, $uid, $token), 9, 4);
        $v = '{voornaam} {klus_soort} {plaats}';
        add_filter('klusmaat_mail_typen', static fn (array $t): array => $t + [
            'klusser_gekozen' => ['doelgroep' => 'klusser', 'naam' => 'De klant koos jou', 'aan' => true, 'uitleg' => 'Als de klant op zijn pagina deze klusser kiest.', 'onderwerp' => 'De klant koos jou: {klus_soort} in {plaats}', 'intro' => 'Goed nieuws, {voornaam}. De klant wil dat jij de klus doet: {klus_soort} in {plaats}. Neem contact op en spreek de dag en de prijs af.', 'variabelen' => $v],
            'klusser_niet_gekozen' => ['doelgroep' => 'klusser', 'naam' => 'De klant koos een ander', 'aan' => true, 'uitleg' => 'Naar de andere klussers die de klus hadden opgepakt.', 'onderwerp' => 'De klant koos een andere klusser', 'intro' => 'De klant heeft voor de klus {klus_soort} in {plaats} een andere klusser gekozen, {voornaam}. Je hoeft geen contact meer op te nemen.', 'variabelen' => $v],
            'klusser_heropend' => ['doelgroep' => 'klusser', 'naam' => 'Klus staat weer open', 'aan' => true, 'uitleg' => 'Als de klant zijn keuze terugdraait. Gaat naar iedereen die de klus had opgepakt.', 'onderwerp' => 'De klus {klus_soort} in {plaats} staat weer open', 'intro' => 'De klant zoekt toch verder voor de klus {klus_soort} in {plaats}, {voornaam}. Je ziet zijn gegevens weer bij Mijn klussen.', 'variabelen' => $v],
        ]);
        add_filter('klusmaat_mail_voorbeeld', static fn (array $w, string $type): array => in_array($type, ['klusser_gekozen', 'klusser_heropend'], true) ? $w + ['_knop' => ['Naar mijn klussen', Plugin::url('dashboard')]] : $w, 10, 2);
    }

    public static function verwerk(): void
    {
        $actie = (string) ($_POST['km_actie'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification -- hieronder
        if (!in_array($actie, ['klusser_kiezen', 'keuze_terug'], true) || !Plugin::isPagina('mijn_klus')) {
            return;
        }
        $p = wp_unslash($_POST);
        $token = is_string($p['k'] ?? null) ? $p['k'] : '';
        self::$soort = 'fout';
        if (!wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_keuze')) {
            self::$melding = 'Het scherm was verlopen. Probeer het opnieuw.';
            return;
        }
        try {
            if ($actie === 'keuze_terug') {
                [$id, $was] = Plugin::kern()->aanvragen->heropen($token);
                do_action('klusmaat_klus_heropend', $id, $was);
                self::$soort = 'goed';
                self::$melding = 'Je klus staat weer open.' . (Plugin::kern()->aanvragen->klussersVan($id) === [] ? '' : ' De klussers hebben bericht gekregen.');
                return;
            }
            $uid = absint($p['klusser'] ?? 0);
            if (($p['zeker'] ?? '') !== '1') {
                self::$bevestig = $uid;
                self::$soort = 'goed';
                return;
            }
            $id = Plugin::kern()->aanvragen->kies($token, $uid);
            if ($id === 0) {
                self::$melding = 'Deze klus is al gesloten.';
                return;
            }
            do_action('klusmaat_klus_gekozen', $id, $uid);
            do_action('klusmaat_klus_gesloten', $id, 'gekozen');
            self::$soort = 'goed';
            self::$melding = 'Je hebt gekozen voor ' . self::naam($uid) . '. De andere klussers krijgen bericht.';
        } catch (KlusmaatFout $f) {
            self::$melding = $f->getMessage();
        }
    }

    private static function naam(int $uid): string
    {
        $u = get_userdata($uid);
        return $u ? $u->display_name : 'deze klusser';
    }

    private static function form(string $actie, string $token, string $in): string
    {
        return '<form method="post" action="' . esc_url(Plugin::url('mijn_klus')) . '#km-keuze">' . Weergave::verborgen($actie, 'km_keuze') . '<input type="hidden" name="k" value="' . esc_attr($token) . '">' . $in . '</form>';
    }

    /** Bij elke klusser op de klantpagina. @param array<string,mixed> $klus */
    public static function knop(array $klus, int $uid, string $token): string
    {
        if ((int) $klus['gekozen_id'] === $uid) {
            return '<p><strong>Deze klusser doet je klus.</strong></p>';
        }
        return $klus['status'] !== 'open' ? '' : self::form('klusser_kiezen', $token, '<input type="hidden" name="klusser" value="' . $uid . '"><button class="km-knop km-knop-kies" type="submit">Kies ' . esc_html(self::naam($uid)) . '</button>');
    }

    public static function melding(): string
    {
        return '<div id="km-keuze">' . (self::$melding !== '' ? Weergave::melding(self::$melding, self::$soort) : '') . '</div>';
    }

    /** De klant koos iemand, maar die is nog niet klaar. Dan hoort de beoordeling niet vooraan. @param array<string,mixed> $klus */
    public static function nogBezig(array $klus): bool
    {
        foreach ($klus['klussers'] as $r) {
            if ((int) $r['user_id'] === (int) $klus['gekozen_id']) {
                return $r['stand'] !== 'klaar';
            }
        }
        return false;
    }

    /** Boven de lijst met klussers: uitleg, de vraag of je het zeker weet, of je keuze. @param array<string,mixed> $klus */
    public static function blok(array $klus, string $token): string
    {
        $h = '';
        $gekozen = (int) $klus['gekozen_id'];
        if ($gekozen > 0) {
            if (apply_filters('klusmaat_keuze_vast', false, (int) $klus['id'], $gekozen)) {
                return $h;
            }
            return $h . '<details class="km-vast"><summary>Gaat het toch niet door met ' . esc_html(self::naam($gekozen)) . '?</summary><p>Laat het hem eerst zelf weten. Zet daarna je klus weer open. De andere klussers krijgen bericht en kunnen je weer bellen.</p>' . self::form('keuze_terug', $token, '<button class="km-knop km-knop-rand" type="submit">Zet mijn klus weer open</button>') . '</details>';
        }
        if ($klus['status'] !== 'open' && Plugin::kern()->aanvragen->magHeropen((int) $klus['id']) && !apply_filters('klusmaat_keuze_vast', false, (int) $klus['id'], 0)) {
            return $h . '<details class="km-vast"><summary>Toch nog een klusser nodig?</summary><p>Zet je klus weer open. Klussers uit de buurt kunnen hem dan weer oppakken.</p>' . self::form('keuze_terug', $token, '<button class="km-knop km-knop-rand" type="submit">Zet mijn klus weer open</button>') . '</details>';
        }
        if ($klus['status'] !== 'open' || $klus['klussers'] === []) {
            return $h;
        }
        if (self::$bevestig > 0 && in_array(self::$bevestig, array_map(static fn (array $r): int => (int) $r['user_id'], $klus['klussers']), true)) {
            $n = esc_html(self::naam(self::$bevestig));
            return $h . '<div class="km-bon km-bon-geel" id="km-zeker" tabindex="-1"><div class="km-bon-kop"><h2>Doet ' . $n . ' je klus?</h2></div><ul><li>Je klus sluit. Er komen geen nieuwe klussers meer bij.</li><li>De andere klussers krijgen bericht en zien je gegevens niet meer.</li><li>Prijs en dag spreek je zelf met ' . $n . ' af.</li></ul>'
                . self::form('klusser_kiezen', $token, '<input type="hidden" name="klusser" value="' . self::$bevestig . '"><input type="hidden" name="zeker" value="1"><div class="km-acties">' . Weergave::knop('Ja, ik kies ' . self::naam(self::$bevestig)) . '<a class="km-knop km-knop-rand" href="' . esc_url(Plugin::url('mijn_klus', ['k' => $token])) . '">Nee, terug</a></div>') . '</div><script>document.getElementById("km-zeker").focus();</script>';
        }
        return $h . '<p>Weet je wie je klus gaat doen? Kies hem hieronder. De anderen bellen je dan niet meer.</p>';
    }

    // Mail

    /** @return array<string,mixed> */
    private static function gegevens(int $klus, \WP_User $u): array
    {
        $k = Plugin::kern()->aanvragen->volledig($klus) ?? ['klustype_id' => 0, 'plaats_id' => 0];
        return ['naam' => $u->display_name, 'klus_soort' => WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE), 'plaats' => WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS)];
    }

    public static function mailGekozen(int $klus, int $gekozen): void
    {
        foreach (Plugin::kern()->aanvragen->klussersVan($klus) as $uid) {
            $u = get_userdata($uid);
            if (!$u) {
                continue;
            }
            $wel = $uid === $gekozen;
            do_action('klusmaat_mail_stuur', $wel ? 'klusser_gekozen' : 'klusser_niet_gekozen', $u->user_email, self::gegevens($klus, $u) + ($wel ? ['_knop' => ['Bekijk de klus', Plugin::url('dashboard') . '#klus-' . $klus]] : ['_slot' => ['Er komen vast weer klussen die bij je passen. Je ziet ze op Mijn klussen.']]));
        }
    }

    public static function mailHeropend(int $klus, int $was): void
    {
        foreach (Plugin::kern()->aanvragen->klussersVan($klus) as $uid) {
            $u = get_userdata($uid);
            if ($u) {
                do_action('klusmaat_mail_stuur', 'klusser_heropend', $u->user_email, self::gegevens($klus, $u) + ['_knop' => ['Naar mijn klussen', Plugin::url('dashboard')], '_slot' => [$uid === $was ? 'De klant had eerst jou gekozen. Weet je niet waarom het niet doorgaat? Vraag het hem gerust.' : 'Wil je de klus nog doen? Neem dan snel contact op.']]);
            }
        }
    }
}
