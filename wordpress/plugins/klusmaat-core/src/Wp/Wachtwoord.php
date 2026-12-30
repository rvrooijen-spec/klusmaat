<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/** Wachtwoord vergeten, op de eigen inlogpagina. De sleutel is die van WordPress: één keer te gebruiken en 24 uur geldig. */
final class Wachtwoord
{
    private const MIN = 12;
    /** @var array<string,string> */
    private static array $fouten = [];
    private static string $melding = '';
    private static string $soort = 'fout';
    private static string $email = '';
    private static bool $klaar = false;

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'verwerk'], 2);
        add_filter('klusmaat_mail_typen', static fn (array $t): array => $t + [
            'klusser_wachtwoord' => ['doelgroep' => 'klusser', 'naam' => 'Nieuw wachtwoord kiezen', 'aan' => true, 'uitleg' => 'Als een klusser op "Wachtwoord vergeten" drukt. Zet deze niet uit: zonder deze mail komt hij er niet meer in.', 'onderwerp' => 'Kies een nieuw wachtwoord', 'intro' => 'Je hebt gevraagd om een nieuw wachtwoord, {voornaam}. Kies het met de knop hieronder. De knop werkt 24 uur en één keer.', 'variabelen' => '{voornaam}'],
            'klusser_wachtwoord_klaar' => ['doelgroep' => 'klusser', 'naam' => 'Wachtwoord is gewijzigd', 'aan' => true, 'uitleg' => 'Direct nadat een klusser een nieuw wachtwoord koos. Zo merkt hij het als iemand anders dat deed.', 'onderwerp' => 'Je wachtwoord is gewijzigd', 'intro' => 'Je hebt een nieuw wachtwoord gekozen voor Klusmaat, {voornaam}.', 'variabelen' => '{voornaam}'],
        ]);
        add_filter('klusmaat_mail_voorbeeld', static fn (array $v, string $type): array => $type === 'klusser_wachtwoord' ? $v + ['_knop' => ['Kies een nieuw wachtwoord', Plugin::url('inloggen')]] : $v, 10, 2);
    }

    public static function gevraagd(): bool
    {
        return isset($_GET['wachtwoord']) && in_array($_GET['wachtwoord'], ['vergeten', 'nieuw'], true); // phpcs:ignore WordPress.Security.NonceVerification
    }

    /** Link waarmee deze klusser zelf een wachtwoord kiest. Een nieuwe link maakt de vorige ongeldig. Leeg als het niet lukt. */
    public static function link(\WP_User $u): string
    {
        $s = get_password_reset_key($u);
        return is_string($s) ? Plugin::url('inloggen', ['wachtwoord' => 'nieuw', 'sleutel' => $u->ID . '-' . $s]) : '';
    }

    /** Alleen klussers. Een beheerder stelt zijn wachtwoord in via WordPress zelf. */
    private static function klusser(string $w): ?\WP_User
    {
        [$id, $s] = explode('-', $w . '-', 2);
        $u = get_userdata(absint($id));
        if (!$u || !Plugin::isKlusser($u) || rtrim($s, '-') === '') {
            return null;
        }
        $ok = check_password_reset_key(rtrim($s, '-'), $u->user_login);
        return $ok instanceof \WP_User ? $ok : null;
    }

    public static function verwerk(): void
    {
        if (!Plugin::isPagina('inloggen') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $p = wp_unslash($_POST);
        $actie = (string) ($p['km_actie'] ?? '');
        if ($actie !== 'wachtwoord_vragen' && $actie !== 'wachtwoord_kiezen') {
            return;
        }
        if (!wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_' . $actie)) {
            self::$melding = 'Het scherm was verlopen. Probeer het opnieuw.';
            return;
        }
        $actie === 'wachtwoord_vragen' ? self::vraag($p) : self::kies($p);
    }

    /** @param array<string,mixed> $p */
    private static function vraag(array $p): void
    {
        self::$email = is_string($p['email'] ?? null) ? trim($p['email']) : '';
        if (($spam = Beveiliging::controleer($p, 1)) !== null) {
            self::$melding = $spam;
            return;
        }
        if (!is_email(self::$email)) {
            self::$fouten['email'] = 'Vul een geldig e-mailadres in.';
            return;
        }
        if (!Beveiliging::mag('wachtwoord', 5)) {
            self::$melding = 'Je hebt dit te vaak gevraagd. Probeer het over een uur opnieuw.';
            return;
        }
        // Altijd hetzelfde antwoord: zo kan niemand uitzoeken wie hier een account heeft.
        self::$klaar = true;
        $u = get_user_by('email', self::$email);
        // Hooguit één mail per 5 minuten naar hetzelfde adres, wie er ook op de knop drukt.
        if (!$u || !Plugin::isKlusser($u) || get_transient('km_ww_' . $u->ID)) {
            return;
        }
        set_transient('km_ww_' . $u->ID, 1, 5 * MINUTE_IN_SECONDS);
        $url = self::link($u);
        if ($url !== '') {
            do_action('klusmaat_mail_stuur', 'klusser_wachtwoord', $u->user_email, ['naam' => $u->display_name, '_knop' => ['Kies een nieuw wachtwoord', $url], '_slot' => ['Heb je dit niet gevraagd? Dan hoef je niets te doen. Je oude wachtwoord blijft werken.']]);
        }
    }

    /** @param array<string,mixed> $p */
    private static function kies(array $p): void
    {
        if (!Beveiliging::mag('wachtwoord_kiezen', 20)) {
            self::$melding = 'Dit is te vaak geprobeerd. Probeer het over een uur opnieuw.';
            return;
        }
        $u = self::klusser(is_string($p['sleutel'] ?? null) ? $p['sleutel'] : '');
        if ($u === null) {
            return; // de pagina legt uit dat de link niet meer werkt
        }
        $ww = is_string($p['wachtwoord'] ?? null) ? $p['wachtwoord'] : '';
        if (mb_strlen($ww) < self::MIN) {
            self::$fouten['wachtwoord'] = 'Kies een wachtwoord van minstens ' . self::MIN . ' tekens.';
            return;
        }
        remove_action('after_password_reset', 'wp_password_change_notification');
        reset_password($u, $ww);
        \WP_Session_Tokens::get_instance($u->ID)->destroy_all();
        Plugin::kern()->logboek->schrijf('klusser', $u->ID, 'wachtwoord_gekozen', 'klusser', $u->ID);
        do_action('klusmaat_mail_stuur', 'klusser_wachtwoord_klaar', $u->user_email, ['naam' => $u->display_name, '_slot' => ['Was jij dit niet? Antwoord dan meteen op deze mail.']]);
        wp_set_current_user($u->ID);
        wp_set_auth_cookie($u->ID, true, is_ssl());
        wp_safe_redirect(Plugin::url('dashboard', ['wachtwoord' => 'ok']));
        exit;
    }

    public static function pagina(): string
    {
        $m = self::$melding !== '' ? Weergave::melding(self::$melding, self::$soort) : '';
        if ($_GET['wachtwoord'] === 'nieuw') { // phpcs:ignore WordPress.Security.NonceVerification
            $w = is_string($_REQUEST['sleutel'] ?? null) ? wp_unslash($_REQUEST['sleutel']) : ''; // phpcs:ignore WordPress.Security.NonceVerification
            if (self::klusser($w) === null) {
                return Weergave::pagina('<h1 class="km-paginatitel">Deze link werkt niet meer</h1><p class="km-inleiding">Een link werkt 24 uur en maar één keer. Vraag een nieuwe aan.</p><p class="km-acties"><a class="km-knop" href="' . esc_url(Plugin::url('inloggen', ['wachtwoord' => 'vergeten'])) . '">Nieuwe link aanvragen</a></p>');
            }
            return Weergave::pagina('<h1 class="km-paginatitel">Kies een wachtwoord</h1>' . $m . '<form class="km-bon km-formulier-smal" method="post" action="' . esc_url(Plugin::url('inloggen', ['wachtwoord' => 'nieuw'])) . '" novalidate>' . Weergave::verborgen('wachtwoord_kiezen', 'km_wachtwoord_kiezen') . '<input type="hidden" name="sleutel" value="' . esc_attr($w) . '">'
                . Weergave::veld('wachtwoord', 'Nieuw wachtwoord', '', self::$fouten, 'password', ['autocomplete' => 'new-password'], 'Minstens ' . self::MIN . ' tekens. Je bent daarna meteen ingelogd.') . Weergave::knop('Wachtwoord opslaan') . '</form>');
        }
        if (self::$klaar) {
            return Weergave::pagina('<h1 class="km-paginatitel">Kijk in je mail</h1><p class="km-inleiding">Hoort er een klusseraccount bij ' . esc_html(self::$email) . ', dan krijg je nu een mail met een knop om een nieuw wachtwoord te kiezen.</p><p>Niets ontvangen na een paar minuten? Kijk bij je ongewenste mail. Staat hij daar ook niet, neem dan <a href="' . esc_url(Plugin::url('contact')) . '">contact</a> met ons op.</p>');
        }
        return Weergave::pagina('<h1 class="km-paginatitel">Wachtwoord vergeten?</h1><p class="km-inleiding">Vul het e-mailadres in waarmee je inlogt. Je krijgt een mail om een nieuw wachtwoord te kiezen.</p>' . $m . '<form class="km-bon km-formulier-smal" method="post" action="' . esc_url(Plugin::url('inloggen', ['wachtwoord' => 'vergeten'])) . '" novalidate>' . Weergave::verborgen('wachtwoord_vragen', 'km_wachtwoord_vragen') . Beveiliging::honeypotVeld() . Beveiliging::tijdVeld()
            . Weergave::veld('email', 'E-mailadres', self::$email, self::$fouten, 'email', ['autocomplete' => 'username', 'inputmode' => 'email']) . Weergave::knop('Stuur mij een mail') . '<p class="km-hulp-klein"><a href="' . esc_url(Plugin::url('inloggen')) . '">Terug naar inloggen</a></p></form>');
    }
}
