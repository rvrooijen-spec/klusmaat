<?php
declare(strict_types=1);

namespace Klusmaat\Beoordelingen;

use Klusmaat\Core\Aanvragen;
use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;

/** Het beoordelingsformulier: op de klantpagina van een gesloten klus en via de link in de mail. */
final class Formulier
{
    /** @var array<string,string> */
    private static array $fouten = [];
    /** @var array<string,string> */
    private static array $waarden = [];
    private static string $melding = '';
    private static bool $gelukt = false;

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'verwerk'], 2);
        add_shortcode('klusmaat_beoordelen', [self::class, 'pagina']);
        add_filter('klusmaat_mijnklus_gesloten', static fn (string $h, array $klus, string $token): string => $h . self::blok((int) $klus['id'], 'k', $token), 10, 3);
    }

    /** Welke gesloten klus hoort bij deze link? 0 als de link niet klopt of de klus nog open is. */
    private static function klus(string $soort, string $token): int
    {
        if ($soort === 'b') {
            return Opslag::klusBijLink($token);
        }
        $k = $token !== '' ? Kern::kern()->aanvragen->voorKlant($token) : null;
        return $k !== null && $k['status'] === 'gesloten' ? (int) $k['id'] : 0;
    }

    public static function verwerk(): void
    {
        if (!Start::isPagina() && !Kern::isPagina('mijn_klus')) {
            return;
        }
        Beveiliging::privekoppen();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_POST['km_actie'] ?? '') !== 'beoordelen') { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }
        $p = wp_unslash($_POST);
        $s = static fn (string $k): string => is_string($p[$k] ?? null) ? $p[$k] : '';
        if (!wp_verify_nonce($s('km_nonce'), 'km_beoordelen')) {
            self::$melding = 'Het scherm was verlopen. Probeer het opnieuw.';
            return;
        }
        if (!Beveiliging::mag('beoordelen', 30)) {
            self::$melding = 'Je hebt dit te vaak geprobeerd. Probeer het over een uur opnieuw.';
            return;
        }
        $id = Start::isPagina() ? self::klus('b', $s('b')) : self::klus('k', $s('k'));
        if ($id === 0) {
            self::$melding = 'Deze link klopt niet of is verlopen.';
            return;
        }
        $open = Opslag::open($id);
        $uid = count($open) === 1 ? $open[0] : absint($s('klusser'));
        $cijfer = absint($s('cijfer'));
        $max = Instellingen::sterren() ? 5 : 10;
        $tekst = trim(sanitize_textarea_field($s('tekst')));
        self::$waarden = ['klusser' => (string) $uid, 'cijfer' => (string) $cijfer, 'tekst' => $tekst];
        if (!in_array($uid, $open, true)) {
            self::$fouten['klusser'] = 'Kies de klusser die je wilt beoordelen.';
        }
        if ($cijfer < 1 || $cijfer > $max) {
            self::$fouten['cijfer'] = 'Kies een cijfer van 1 tot ' . $max . '.';
        }
        if (mb_strlen($tekst) > 800) {
            self::$fouten['tekst'] = 'Houd het onder de 800 tekens.';
        } elseif (Aanvragen::bevatContactgegevens($tekst)) {
            self::$fouten['tekst'] = 'Zet hier geen telefoonnummer of e-mailadres in.';
        }
        if (self::$fouten !== []) {
            self::$melding = 'Controleer de gemarkeerde velden.';
            return;
        }
        self::$gelukt = Opslag::voegToe($id, $uid, $cijfer * (Instellingen::sterren() ? 2 : 1), $tekst);
        if (!self::$gelukt) {
            self::$melding = 'Je hebt deze klusser al beoordeeld.';
        }
        self::$waarden = [];
    }

    public static function pagina(): string
    {
        $token = isset($_REQUEST['b']) && is_string($_REQUEST['b']) ? wp_unslash($_REQUEST['b']) : ''; // phpcs:ignore WordPress.Security
        $id = self::klus('b', $token);
        $kop = '<h1 class="km-paginatitel">Hoe ging het?</h1>';
        if ($id === 0) {
            return Weergave::pagina($kop . '<p class="km-inleiding">Deze link klopt niet of is verlopen. Je kunt ook beoordelen via de persoonlijke link van je klus.</p>');
        }
        return Weergave::pagina($kop . self::blok($id, 'b', $token));
    }

    public static function blok(int $aanvraagId, string $soort, string $token): string
    {
        $open = Opslag::open($aanvraagId);
        $al = Opslag::aantalVan($aanvraagId);
        $h = '';
        if (self::$gelukt) {
            $h .= Weergave::melding('Bedankt. Je beoordeling is opgeslagen.', 'goed');
        } elseif (self::$melding !== '') {
            $h .= Weergave::melding(self::$melding);
        }
        if ($open === []) {
            return $al > 0 && !self::$gelukt ? $h . '<p>Je hebt deze klus al beoordeeld. Bedankt.</p>' : $h;
        }
        $namen = [];
        foreach ($open as $uid) {
            $u = get_userdata($uid);
            $namen[(string) $uid] = $u ? $u->display_name : 'Klusser ' . $uid;
        }
        $form = '<form class="km-bon" method="post" action="' . esc_url(Start::isPagina() ? Start::url() : Kern::url('mijn_klus')) . '" novalidate>' . Weergave::verborgen('beoordelen', 'km_beoordelen') . '<input type="hidden" name="' . $soort . '" value="' . esc_attr($token) . '">';
        $kop = count($open) === 1 ? 'Hoe ging het met ' . reset($namen) . '?' : ($al > 0 ? 'Wil je nog iemand beoordelen?' : 'Hoe ging het?');
        $form .= '<div class="km-bon-kop"><h2>' . esc_html($kop) . '</h2></div>';
        if (count($open) > 1) {
            $form .= Weergave::keuzerondjes('klusser', 'Over welke klusser gaat het?', $namen, self::$waarden['klusser'] ?? '', self::$fouten);
        }
        $form .= self::schaal(self::$waarden['cijfer'] ?? '', self::$fouten['cijfer'] ?? '');
        $form .= Weergave::tekstvak('tekst', 'Wil je er iets bij zeggen? Mag leeg blijven.', self::$waarden['tekst'] ?? '', self::$fouten, 'Bijvoorbeeld: kwam op tijd, werkte netjes en ruimde alles op.', 'De klusser leest dit ook. Noem geen namen of adressen.');
        $form .= Weergave::knop('Beoordeling versturen') . '</form>';
        // Al een bedankje gezien en er zijn er nog meer? Dan klein aanbieden, niet opdringen.
        return $h . (self::$gelukt || ($al > 0 && self::$fouten === []) ? '<details class="km-weg km-nogeen"><summary>Nog een klusser van deze klus beoordelen</summary>' . $form . '</details>' : $form);
    }

    private static function schaal(string $gekozen, string $fout): string
    {
        $ster = Instellingen::sterren();
        $max = $ster ? 5 : 10;
        $h = '<fieldset class="km-keuze"' . ($fout !== '' ? ' aria-describedby="km-cijfer-fout"' : '') . '><legend class="km-label">' . ($ster ? 'Hoeveel sterren geef je?' : 'Welk cijfer geef je?') . '</legend><div class="km-schaal">';
        for ($n = 1; $n <= $max; $n++) {
            $h .= '<label class="km-schakel"><input type="radio" name="cijfer" value="' . $n . '"' . checked($gekozen, (string) $n, false) . '><span>' . $n . ($ster ? '<span class="screen-reader-text"> ' . ($n === 1 ? 'ster' : 'sterren') . '</span>' : '') . '</span></label>';
        }
        return $h . '</div><p class="km-hulp-klein">1 is slecht, ' . $max . ' is heel goed.</p>' . ($fout !== '' ? '<p class="km-fout" id="km-cijfer-fout">' . esc_html($fout) . '</p>' : '') . '</fieldset>';
    }
}
