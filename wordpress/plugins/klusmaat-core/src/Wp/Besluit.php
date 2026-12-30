<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\KlusmaatFout;

/**
 * Waarom een klusser is geblokkeerd of afgekeurd, en wat hij daartegen kan doen.
 * Een online platform moet dat uitleggen en ruimte geven voor bezwaar (P2B-verordening, artikel 4, en de DSA, artikel 17).
 * De redenen staan ook in de voorwaarden. Verander je ze hier, verander ze dan daar.
 */
final class Besluit
{
    private const META = 'klusmaat_besluit';
    public const GRONDEN = [
        'gegevens' => 'Je gegevens kloppen niet of zijn niet compleet.',
        'past_niet' => 'Je werk of werkgebied past niet bij Klusmaat.',
        'klachten' => 'We kregen klachten over je werk of je gedrag.',
        'cijfer' => 'Je beoordelingen blijven te laag.',
        'klantgegevens' => 'Je gebruikte gegevens van klanten waarvoor ze niet bedoeld zijn.',
        'regels' => 'Je hield je niet aan onze voorwaarden.',
        'wet' => 'We hebben aanwijzingen dat je de wet overtreedt.',
    ];

    private static string $fout = '';

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'bezwaarVerwerken'], 2);
        add_action('admin_post_klusmaat_bezwaar', [self::class, 'antwoord']);
        add_action('klusmaat_klusser_status_gewijzigd', static function (int $uid, string $status): void {
            if ($status === 'goedgekeurd') {
                delete_user_meta($uid, self::META);
            }
        }, 1, 2);
        add_filter('klusmaat_mail_typen', static fn (array $t): array => $t + [
            'beheer_bezwaar' => ['doelgroep' => 'beheer', 'naam' => 'Klusser maakt bezwaar', 'aan' => true, 'uitleg' => 'Als een geblokkeerde of afgekeurde klusser het er niet mee eens is.', 'onderwerp' => 'Bezwaar van {naam}', 'intro' => '{naam} is het niet eens met je besluit. Lees het bezwaar en geef antwoord.', 'variabelen' => '{naam}'],
            'klusser_bezwaar' => ['doelgroep' => 'klusser', 'naam' => 'Antwoord op bezwaar', 'aan' => true, 'uitleg' => 'Als je op een bezwaar antwoordt en bij je besluit blijft. Laat je de klusser weer toe, dan krijgt hij de mail Klusser goedgekeurd.', 'onderwerp' => 'Antwoord op je bezwaar', 'intro' => 'We hebben je bezwaar bekeken, {voornaam}. We blijven bij ons besluit.', 'variabelen' => '{voornaam}'],
        ]);
        add_filter('klusmaat_logboek_acties', static fn (array $a): array => $a + ['klusser_bezwaar' => 'Klusser maakt bezwaar', 'klusser_bezwaar_afgewezen' => 'Bezwaar afgewezen']);
    }

    /** @return array{status:string,grond:string,uitleg:string,op:int,bezwaar:string,bezwaar_op:int,antwoord:string,antwoord_op:int}|null */
    public static function van(int $uid): ?array
    {
        $b = get_user_meta($uid, self::META, true);
        return is_array($b) && isset(self::GRONDEN[$b['grond'] ?? '']) ? $b + ['status' => '', 'uitleg' => '', 'op' => 0, 'bezwaar' => '', 'bezwaar_op' => 0, 'antwoord' => '', 'antwoord_op' => 0] : null;
    }

    /** Blokkeren of afkeuren. Kan alleen met een reden. De klusser krijgt die per mail en ziet hem op Mijn klussen. */
    public static function neem(int $uid, string $status, string $grond, string $uitleg, int $beheerder): void
    {
        if (!isset(self::GRONDEN[$grond])) {
            throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Kies een reden. De klusser heeft er recht op die te weten.');
        }
        $k = Plugin::kern()->klussers;
        $status === 'geblokkeerd' ? $k->blokkeren($uid, $beheerder, $grond) : $k->afkeuren($uid, $beheerder, $grond);
        update_user_meta($uid, self::META, ['status' => $status, 'grond' => $grond, 'uitleg' => mb_substr(trim($uitleg), 0, 1000), 'op' => time()]);
        do_action('klusmaat_klusser_status_gewijzigd', $uid, $status, $beheerder);
    }

    /** Als rijen voor in de mail en op het scherm. @return list<array{0:string,1:string}> */
    public static function rijen(int $uid): array
    {
        $b = self::van($uid);
        return $b === null ? [] : array_merge([['Reden', self::GRONDEN[$b['grond']]]], $b['uitleg'] !== '' ? [['Uitleg', $b['uitleg']]] : [], [['Besloten op', Weergave::tijdstip((int) $b['op']) . ' uur']]);
    }

    // De klusser

    public static function bezwaarVerwerken(): void
    {
        if (($_POST['km_actie'] ?? '') !== 'bezwaar' || !Plugin::isPagina('dashboard') || !is_user_logged_in()) {
            return;
        }
        $uid = get_current_user_id();
        $p = wp_unslash($_POST);
        $b = self::van($uid);
        $tekst = is_string($p['bezwaar'] ?? null) ? trim(sanitize_textarea_field($p['bezwaar'])) : '';
        if (!wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_bezwaar')) {
            self::$fout = 'Het scherm was verlopen. Probeer het opnieuw.';
        } elseif ($b === null || $b['bezwaar'] !== '') {
            self::$fout = 'Je bezwaar is al verstuurd.';
        } elseif (mb_strlen($tekst) < 10 || mb_strlen($tekst) > 2000) {
            self::$fout = 'Leg uit waarom je het er niet mee eens bent, in 10 tot 2000 tekens.';
        }
        if (self::$fout !== '') {
            return;
        }
        update_user_meta($uid, self::META, ['bezwaar' => $tekst, 'bezwaar_op' => time()] + $b);
        Plugin::kern()->logboek->schrijf('klusser', $uid, 'klusser_bezwaar', 'klusser', $uid);
        do_action('klusmaat_klusser_bezwaar', $uid);
        $naar = (string) apply_filters('klusmaat_beheer_email', (string) get_option('admin_email'));
        do_action('klusmaat_mail_stuur', 'beheer_bezwaar', $naar, ['naam' => (string) wp_get_current_user()->display_name, '_knop' => ['Lees het bezwaar', admin_url('admin.php?page=klusmaat-klussers&klusser=' . $uid)]]);
        wp_safe_redirect(Plugin::url('dashboard', ['bezwaar' => 'ok']), 303);
        exit;
    }

    /** Op Mijn klussen van een geblokkeerde of afgekeurde klusser. */
    public static function voorKlusser(int $uid): string
    {
        $b = self::van($uid);
        if ($b === null) {
            return '';
        }
        $dl = static fn (array $rijen): string => '<dl class="km-gegevens">' . implode('', array_map(static fn (array $r): string => '<dt>' . esc_html($r[0]) . '</dt><dd>' . nl2br(esc_html($r[1])) . '</dd>', $rijen)) . '</dl>';
        $h = '<div class="km-bon"><div class="km-bon-kop"><h2>Waarom</h2></div>' . $dl(self::rijen($uid)) . '</div><div class="km-bon" id="km-bezwaar"><div class="km-bon-kop"><h2>Niet mee eens?</h2></div>';
        if ($b['bezwaar'] !== '') {
            $h .= $dl(array_merge([['Jouw bezwaar', $b['bezwaar']]], $b['antwoord'] !== '' ? [['Ons antwoord', $b['antwoord']]] : [])) . ($b['antwoord'] === '' ? '<p>We hebben je bezwaar ontvangen. Je krijgt antwoord per mail, binnen 14 dagen.</p>' : '');
        } else {
            $h .= (self::$fout !== '' ? Weergave::melding(self::$fout) : '') . '<p>Leg uit waarom dit niet klopt. We kijken er opnieuw naar en antwoorden binnen 14 dagen.</p><form method="post" action="' . esc_url(Plugin::url('dashboard')) . '#km-bezwaar" novalidate>'
                . Weergave::verborgen('bezwaar', 'km_bezwaar') . Weergave::tekstvak('bezwaar', 'Jouw bezwaar', is_string($_POST['bezwaar'] ?? null) ? wp_unslash($_POST['bezwaar']) : '', []) . Weergave::knop('Bezwaar versturen') . '</form>'; // phpcs:ignore WordPress.Security.NonceVerification
        }
        return $h . '<p class="km-hulp-klein">Komen we er samen niet uit? Dan kun je naar de rechter. Je kunt ook melding doen bij de <a href="https://www.acm.nl/">ACM</a>.</p></div>';
    }

    // Het beheer

    public static function beheerKaart(int $uid): string
    {
        $status = Plugin::kern()->klussers->status($uid);
        $namen = ['nieuw' => 'Nieuw', 'goedgekeurd' => 'Goedgekeurd', 'afgekeurd' => 'Afgekeurd', 'geblokkeerd' => 'Geblokkeerd'];
        $f = static fn (string $actie, string $in): string => '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . $actie . '"><input type="hidden" name="user_id" value="' . $uid . '">' . wp_nonce_field($actie, '_wpnonce', true, false) . $in . '</form>';
        $h = '<div class="km-kaart" id="besluit"><h2>Toelaten of blokkeren</h2><p>Nu: <strong>' . esc_html($namen[$status] ?? (string) $status) . '</strong></p>';
        foreach (self::rijen($uid) as [$kop, $w]) {
            $h .= '<p><strong>' . esc_html($kop) . ':</strong> ' . nl2br(esc_html($w)) . '</p>';
        }
        $b = self::van($uid);
        if ($b !== null && $b['bezwaar'] !== '') {
            $h .= '<div class="notice notice-warning inline"><p><strong>Bezwaar van ' . esc_html(Weergave::tijdstip((int) $b['bezwaar_op'])) . ' uur</strong></p><p>' . nl2br(esc_html($b['bezwaar'])) . '</p></div>';
            $h .= $b['antwoord'] !== '' ? '<p><strong>Jouw antwoord:</strong> ' . nl2br(esc_html($b['antwoord'])) . '</p>'
                : '<p>Eens met de klusser? Druk dan op Goedkeuren. Blijf je bij je besluit? Leg dan uit waarom. Doe dat binnen 14 dagen.</p>' . $f('klusmaat_bezwaar', '<p><label for="km-antwoord">Antwoord aan de klusser</label><br><textarea id="km-antwoord" name="antwoord" rows="4" class="large-text" required minlength="10" maxlength="2000"></textarea></p><button class="button">Bezwaar afwijzen en antwoord sturen</button>');
        }
        if ($status !== 'goedgekeurd') {
            $h .= $f('klusmaat_klusser_status', '<input type="hidden" name="wijziging" value="goedkeuren">' . ($status === 'nieuw' ? '<p><label><input type="checkbox" name="nagekeken" value="1" required> Ik heb het KVK-nummer opgezocht. Naam en adres kloppen, en een CO-certificaat staat in het register als de klusser zegt dat hij er een heeft.</label></p>' : '') . '<p><button class="button button-primary">Goedkeuren</button></p>');
        }
        if ($status !== 'geblokkeerd') {
            $keuze = '<option value="">Kies een reden</option>';
            foreach (self::GRONDEN as $g => $t) {
                $keuze .= '<option value="' . $g . '">' . esc_html($t) . '</option>';
            }
            $af = $status === 'nieuw';
            $h .= $f('klusmaat_klusser_status', '<input type="hidden" name="terug" value="1"><input type="hidden" name="wijziging" value="' . ($af ? 'afkeuren' : 'blokkeren') . '"><p><label for="km-grond">Reden</label><br><select id="km-grond" name="grond" required>' . $keuze . '</select></p><p><label for="km-uitleg">Uitleg voor de klusser</label><br><textarea id="km-uitleg" name="uitleg" rows="3" class="large-text" maxlength="1000"></textarea><span class="description">Schrijf op wat er is gebeurd. Zet er geen gegevens van klanten in. De klusser krijgt dit per mail en kan bezwaar maken.</span></p><button class="button">' . ($af ? 'Afkeuren' : 'Blokkeren') . '</button>');
        }
        return $h . '</div>';
    }

    public static function antwoord(): void
    {
        if (!current_user_can(Plugin::BEHEER)) {
            wp_die('Je hebt hier geen toegang toe.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_bezwaar');
        $uid = absint($_POST['user_id'] ?? 0);
        $tekst = mb_substr(trim(sanitize_textarea_field(wp_unslash((string) ($_POST['antwoord'] ?? '')))), 0, 2000);
        $b = self::van($uid);
        $u = get_userdata($uid);
        $goed = $b !== null && $u && $b['bezwaar'] !== '' && $b['antwoord'] === '' && mb_strlen($tekst) >= 10;
        if ($goed) {
            update_user_meta($uid, self::META, ['antwoord' => $tekst, 'antwoord_op' => time()] + $b);
            Plugin::kern()->logboek->schrijf('beheerder', get_current_user_id(), 'klusser_bezwaar_afgewezen', 'klusser', $uid);
            do_action('klusmaat_mail_stuur', 'klusser_bezwaar', $u->user_email, ['naam' => $u->display_name, '_blokken' => [['kop' => 'Ons antwoord', 'rijen' => [['Uitleg', $tekst]]]], '_slot' => ['Ben je het er nog steeds niet mee eens? Dan kun je naar de rechter. Je kunt ook melding doen bij de ACM, via acm.nl.']]);
        }
        wp_safe_redirect(add_query_arg(['page' => 'klusmaat-klussers', 'klusser' => $uid, 'km_melding' => rawurlencode($goed ? 'Je antwoord is verstuurd.' : 'Schrijf een antwoord van minstens 10 tekens.'), 'km_soort' => $goed ? 'goed' : 'fout'], admin_url('admin.php')));
        exit;
    }
}
