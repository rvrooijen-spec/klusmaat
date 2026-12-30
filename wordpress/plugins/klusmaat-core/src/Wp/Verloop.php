<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/**
 * Open klussen blijven niet eeuwig staan. Na een tijd krijgt de klant de vraag of zijn klus nog open moet.
 * Zonder antwoord sluit de klus. Zonder mail wordt er niets gevraagd en dus ook niets gesloten.
 */
final class Verloop
{
    private static string $melding = '';
    private static string $soort = 'goed';

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'verwerk'], 2);
        add_filter('klusmaat_mail_typen', static fn (array $t): array => $t + [
            'klant_nog_nodig' => ['doelgroep' => 'klant', 'naam' => 'Staat je klus nog open?', 'aan' => true, 'uitleg' => 'Eén keer, als een klus lang open staat. Staat deze mail uit, dan sluiten klussen niet meer vanzelf.', 'onderwerp' => 'Is je klus al gedaan?', 'intro' => 'Je klus ({klus_soort} in {plaats}) staat al {dagen} dagen open, {voornaam}. Heb je nog een klusser nodig?', 'variabelen' => '{voornaam} {klus_soort} {plaats} {dagen} {wacht}'],
            'klant_verlopen' => ['doelgroep' => 'klant', 'naam' => 'Klus vanzelf gesloten', 'aan' => true, 'uitleg' => 'Als de klant niet antwoordt op de vraag of zijn klus nog open moet staan.', 'onderwerp' => 'We hebben je klus gesloten', 'intro' => 'We hoorden niets van je, {voornaam}. Daarom hebben we je klus ({klus_soort} in {plaats}) gesloten. Klussers kunnen hem niet meer oppakken.', 'variabelen' => '{voornaam} {klus_soort} {plaats}'],
        ]);
        add_filter('klusmaat_mail_voorbeeld', static fn (array $v, string $type): array => $type === 'klant_nog_nodig' ? $v + ['dagen' => 30, '_knop' => ['Laat het ons weten', Plugin::url('mijn_klus', ['v' => 'voorbeeld'])]] : ($type === 'klant_verlopen' ? $v + ['_knop' => ['Nieuwe werkbon invullen', Plugin::url('werkbon')]] : $v), 10, 2);
    }

    // De link in de mail. De persoonlijke link van de klant bestaat nergens, dus deze is los daarvan: nummer, moment van de vraag en een handtekening.

    private static function teken(string $deel): string
    {
        return substr(hash_hmac('sha256', 'km-verloop|' . $deel, wp_salt('auth')), 0, 40);
    }

    /** @param array<string,mixed> $klus */
    private static function link(array $klus): string
    {
        $deel = (int) $klus['id'] . '-' . strtotime($klus['vraag_op'] . ' UTC');
        return Plugin::url('mijn_klus', ['v' => $deel . '-' . self::teken($deel)]);
    }

    private static function gegeven(): string
    {
        return is_string($_REQUEST['v'] ?? null) ? wp_unslash($_REQUEST['v']) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- de link zelf is het bewijs
    }

    public static function gevraagd(): bool
    {
        return self::gegeven() !== '';
    }

    /** De klus bij de link. Een oude link, van een eerdere vraag, werkt niet meer. @return array<string,mixed>|null */
    private static function klus(): ?array
    {
        if (!preg_match('/^((\d{1,12})-(\d{9,11}))-([a-f0-9]{40})$/', self::gegeven(), $m) || !hash_equals(self::teken($m[1]), $m[4])) {
            return null;
        }
        return Plugin::kern()->aanvragen->volledig((int) $m[2]);
    }

    public static function verwerk(): void
    {
        if (!Plugin::isPagina('mijn_klus') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !in_array($_POST['km_actie'] ?? '', ['klus_verlengen', 'klus_klaar'], true)) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }
        $p = wp_unslash($_POST);
        if (!wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_verloop')) {
            [self::$melding, self::$soort] = ['Het scherm was verlopen. Probeer het opnieuw.', 'fout'];
            return;
        }
        $klus = self::gevraagd() ? self::klus() : Plugin::kern()->aanvragen->voorKlant(is_string($p['k'] ?? null) ? $p['k'] : '');
        if ($klus === null) {
            return;
        }
        $id = (int) $klus['id'];
        if ($p['km_actie'] === 'klus_verlengen') {
            $goed = Plugin::kern()->aanvragen->verleng($id);
            self::$melding = $goed ? 'Je klus blijft open staan. Klussers kunnen hem gewoon blijven oppakken.' : 'Deze klus is al gesloten. Heb je nog een klusser nodig? Vul dan een nieuwe werkbon in.';
            self::$soort = $goed ? 'goed' : 'fout';
            return;
        }
        if (Plugin::kern()->aanvragen->sluitenDoorKlant($id)) {
            do_action('klusmaat_klus_gesloten', $id, 'klant');
        }
        self::$melding = 'Je klus is gesloten. Klussers kunnen hem niet meer oppakken.';
    }

    /** De pagina achter de knop in de mail. Eerst laten kiezen: mailprogramma's openen links soms vanzelf. */
    public static function pagina(): string
    {
        $klus = self::klus();
        $kop = '<h1 class="km-paginatitel">Heb je nog een klusser nodig?</h1>';
        if (self::$melding !== '') {
            return Weergave::pagina($kop . Weergave::melding(self::$melding, self::$soort) . (self::$soort === 'fout' ? self::nieuweBon() : ''));
        }
        if ($klus === null || $klus['status'] !== 'open') {
            return Weergave::pagina('<h1 class="km-paginatitel">' . ($klus === null ? 'Deze link werkt niet' : 'Je klus is al gesloten') . '</h1><p class="km-inleiding">Heb je nog een klusser nodig? Vul dan een nieuwe werkbon in.</p>' . self::nieuweBon());
        }
        if (empty($klus['vraag_op'])) {
            return Weergave::pagina($kop . '<p class="km-inleiding">Je hebt al laten weten dat je klus open blijft. Je hoeft niets te doen.</p>');
        }
        return Weergave::pagina($kop . '<p class="km-inleiding">Je klus: ' . esc_html(self::titel($klus)) . '.</p>' . self::knoppen('<input type="hidden" name="v" value="' . esc_attr(self::gegeven()) . '">', $klus));
    }

    private static function nieuweBon(): string
    {
        return '<p class="km-acties"><a class="km-knop" href="' . esc_url(Plugin::url('werkbon')) . '">Nieuwe werkbon</a></p>';
    }

    /** @param array<string,mixed> $klus */
    private static function titel(array $klus): string
    {
        return WpCatalogus::naam((int) $klus['klustype_id'], WpCatalogus::KLUSTYPE) . ' in ' . WpCatalogus::naam((int) $klus['plaats_id'], WpCatalogus::PLAATS);
    }

    /** @param array<string,mixed> $klus */
    private static function sluitOp(array $klus): string
    {
        $d = Weergave::tijdstip(strtotime($klus['vraag_op'] . ' UTC') + (int) Instellingen::alle()['verloop_wacht'] * DAY_IN_SECONDS);
        return (string) strstr($d, ',', true);
    }

    /** @param array<string,mixed> $klus */
    private static function knoppen(string $verborgen, array $klus): string
    {
        $f = static fn (string $actie, string $knop): string => '<form method="post" action="' . esc_url(Plugin::url('mijn_klus')) . '">' . Weergave::verborgen($actie, 'km_verloop') . $verborgen . $knop . '</form>';
        return '<div class="km-bon km-bon-geel"><p>Laat het ons weten. Horen we niets, dan sluiten we je klus rond ' . esc_html(self::sluitOp($klus)) . '.</p><div class="km-acties">' . $f('klus_verlengen', Weergave::knop('Ja, laat mijn klus open')) . $f('klus_klaar', '<button class="km-knop km-knop-rand" type="submit">Nee, sluit mijn klus</button>') . '</div></div>';
    }

    /** Dezelfde vraag op de klantpagina. @param array<string,mixed> $klus */
    public static function blok(array $klus, string $token): string
    {
        $h = self::$melding !== '' ? Weergave::melding(self::$melding, self::$soort) : '';
        return $klus['status'] !== 'open' || empty($klus['vraag_op']) ? $h : $h . '<h2 class="km-sectiekop km-klein">Heb je nog een klusser nodig?</h2>' . self::knoppen('<input type="hidden" name="k" value="' . esc_attr($token) . '">', $klus);
    }

    /** Elke dag: vragen wat lang open staat, en sluiten waar geen antwoord op kwam. */
    public static function dagelijks(): void
    {
        $i = Instellingen::alle();
        $a = Plugin::kern()->aanvragen;
        foreach ($a->sluitVerlopen((int) $i['verloop_wacht']) as $id) {
            do_action('klusmaat_klus_gesloten', $id, 'verlopen');
            if (($k = $a->volledig($id)) !== null && is_email((string) $k['email'])) {
                do_action('klusmaat_mail_stuur', 'klant_verlopen', (string) $k['email'], self::mailgegevens($k) + ['_knop' => ['Nieuwe werkbon invullen', Plugin::url('werkbon')], '_slot' => ['Heb je toch nog een klusser nodig? Vul dan een nieuwe werkbon in.']]);
            }
        }
        if (!has_action('klusmaat_mail_stuur') || !apply_filters('klusmaat_mail_aan', true, 'klant_nog_nodig')) {
            return;
        }
        foreach ($a->teVragen((int) $i['verloop_dagen']) as $id) {
            if (!$a->markeerGevraagd($id) || ($k = $a->volledig($id)) === null) {
                continue;
            }
            do_action('klusmaat_mail_stuur', 'klant_nog_nodig', (string) $k['email'], self::mailgegevens($k) + [
                'dagen' => (int) $i['verloop_dagen'], 'wacht' => (int) $i['verloop_wacht'], '_knop' => ['Laat het ons weten', self::link($k)],
                '_slot' => ['Heb je nog een klusser nodig, dan laten we je klus open staan. Horen we niets, dan sluiten we hem rond ' . self::sluitOp($k) . '. Zo word je niet meer gebeld over een klus die al klaar is.'],
            ]);
        }
    }

    /** @param array<string,mixed> $k @return array<string,string> */
    private static function mailgegevens(array $k): array
    {
        return ['naam' => (string) $k['naam'], 'klus_soort' => WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE), 'plaats' => WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS)];
    }
}
