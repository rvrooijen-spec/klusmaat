<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\Aanvragen;

/**
 * Wat we van een klusser willen weten.
 * - VELDEN: bedrijf en adres. Wijzigen gaat via Wijziging, dus met goedkeuring. Een klant ziet ze als de klusser zijn klus oppakt; op het openbare profiel staan alleen bedrijfsnaam en KVK-nummer.
 * - Vragen: verzekering, voorrijkosten enzovoort. Klanten zien de antwoorden; de klusser past ze zelf aan.
 * Alles is verplicht. Zolang er iets ontbreekt, kan een klusser geen klus oppakken.
 */
final class Bedrijf
{
    public const VELDEN = ['bedrijf' => 'Bedrijfsnaam', 'kvk' => 'KVK-nummer', 'adres' => 'Straat en huisnummer', 'postcode' => 'Postcode', 'woonplaats' => 'Woonplaats'];
    public const ANTWOORDEN = 'klusmaat_antwoorden';
    public const TIJDEN = ['doordeweeks' => 'Doordeweeks overdag', 'avond' => 'Doordeweeks in de avond', 'zaterdag' => 'Zaterdag', 'zondag' => 'Zondag'];
    /** Vraag, mogelijke antwoorden, en hoe een klant het antwoord ziet (leeg = niet tonen). */
    private const VRAGEN = [
        'verzekerd' => ['Heb je een aansprakelijkheidsverzekering voor je bedrijf?', ['ja' => 'Ja', 'nee' => 'Nee'], ['ja' => 'Is verzekerd voor schade', 'nee' => 'Heeft geen aansprakelijkheidsverzekering']],
        'co' => ['Heb je een CO-certificaat voor werk aan cv-ketels, geisers en gashaarden?', ['ja' => 'Ja', 'nee' => 'Nee. Dat werk doe ik dan niet, want zonder certificaat mag het niet.'], ['ja' => 'Heeft een CO-certificaat voor gastoestellen', 'nee' => '']],
        'voorrijkosten' => ['Reken je voorrijkosten?', ['nee' => 'Nee', 'ja' => 'Ja', 'soms' => 'Soms. Dat vertel ik vooraf.'], ['nee' => 'Rekent geen voorrijkosten', 'ja' => 'Rekent voorrijkosten', 'soms' => 'Rekent soms voorrijkosten en vertelt dat vooraf']],
        'offerte' => ['Kom je gratis kijken om een prijs te geven?', ['ja' => 'Ja', 'nee' => 'Nee', 'soms' => 'Alleen bij grotere klussen'], ['ja' => 'Komt gratis kijken voor een prijs', 'nee' => 'Rekent kosten om een prijs te komen geven', 'soms' => 'Komt bij grotere klussen gratis kijken voor een prijs']],
    ];
    /** @var array<string,string> */
    private static array $fouten = [];
    /** @var array<string,mixed> */
    private static array $waarden = [];

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'opslaan'], 6);
        add_filter('klusmaat_dashboard_boven', [self::class, 'waarschuwing'], 1, 2);
        add_filter('klusmaat_klant_ziet_klusser', static fn (string $h, int $uid): string => $h . self::voorKlant($uid), 12, 2);
        add_filter('klusmaat_beheer_klusser_blokken', static fn (string $h, int $uid): string => $h . self::beheerKaart($uid), 1, 2);
        add_filter('klusmaat_beheer_klusser_regel', static fn (string $h, int $uid): string => $h . (self::mist($uid) === [] ? '' : '<br><span class="km-klein">Gegevens nog niet compleet</span>'), 2, 2);
        add_filter('klusmaat_open_klus_details', static function (string $h, array $k): string {
            $t = get_term((int) $k['klustype_id'], WpCatalogus::KLUSTYPE);
            return $t instanceof \WP_Term && $t->slug === 'verwarming' && (self::antwoorden(get_current_user_id())['co'] ?? '') !== 'ja'
                ? $h . '<p class="km-hulp-klein">Let op: werk aan een gasketel mag alleen met een CO-certificaat. Volgens jouw gegevens heb je dat niet.</p>' : $h;
        }, 10, 2);
    }

    /** @return array<string,string> */
    public static function van(int $uid): array
    {
        return array_combine(array_keys(self::VELDEN), array_map(static fn (string $k): string => (string) get_user_meta($uid, 'klusmaat_' . $k, true), array_keys(self::VELDEN)));
    }

    /** @param array<string,string> $w */
    public static function bewaar(int $uid, array $w): void
    {
        foreach (array_intersect_key($w, self::VELDEN) as $k => $v) {
            update_user_meta($uid, 'klusmaat_' . $k, wp_slash($v));
        }
    }

    /** @return array<string,mixed> */
    public static function antwoorden(int $uid): array
    {
        $a = get_user_meta($uid, self::ANTWOORDEN, true);
        return is_array($a) ? $a : [];
    }

    /** @param array<string,mixed> $a */
    public static function bewaarAntwoorden(int $uid, array $a): void
    {
        update_user_meta($uid, self::ANTWOORDEN, array_intersect_key($a, self::VRAGEN + ['sinds' => 1, 'tijden' => 1]));
    }

    /** Haalt de velden uit een formulier en zet ze in de vaste vorm. @param array<string,mixed> $p @return array<string,string> */
    public static function lees(array $p): array
    {
        $t = static fn (string $k): string => is_scalar($p[$k] ?? null) ? trim(sanitize_text_field((string) $p[$k])) : '';
        $pc = strtoupper((string) preg_replace('/\s+/', '', $t('postcode')));
        return ['bedrijf' => $t('bedrijf'), 'kvk' => (string) preg_replace('/[\s.\-]+/', '', $t('kvk')), 'adres' => $t('adres'), 'postcode' => preg_match('/^\d{4}[A-Z]{2}$/', $pc) ? substr($pc, 0, 4) . ' ' . substr($pc, 4) : $t('postcode'), 'woonplaats' => $t('woonplaats')];
    }

    /** @param array<string,string> $w @return array<string,string> */
    public static function controleer(array $w): array
    {
        $f = [];
        if (mb_strlen($w['bedrijf']) < 2 || mb_strlen($w['bedrijf']) > 80) {
            $f['bedrijf'] = 'Vul de naam van je bedrijf in, zoals die bij de KVK staat.';
        } elseif (Aanvragen::bevatContactgegevens($w['bedrijf'])) {
            $f['bedrijf'] = 'Zet hier geen telefoonnummer of e-mailadres in.';
        }
        if (preg_match('/^\d{8}$/', $w['kvk']) !== 1) {
            $f['kvk'] = 'Vul je KVK-nummer in. Dat heeft 8 cijfers.';
        }
        if (mb_strlen($w['adres']) < 3 || mb_strlen($w['adres']) > 190 || preg_match('/\d/', $w['adres']) !== 1) {
            $f['adres'] = 'Vul je straat en huisnummer in.';
        }
        if (preg_match('/^[1-9]\d{3} [A-Z]{2}$/', $w['postcode']) !== 1) {
            $f['postcode'] = 'Vul een geldige postcode in, bijvoorbeeld 4701 AB.';
        }
        if (mb_strlen($w['woonplaats']) < 2 || mb_strlen($w['woonplaats']) > 80) {
            $f['woonplaats'] = 'Vul je woonplaats in.';
        }
        return $f;
    }

    /** @param array<string,mixed> $p @return array{0:array<string,mixed>,1:array<string,string>} antwoorden en fouten */
    public static function leesAntwoorden(array $p): array
    {
        $a = $f = [];
        foreach (self::VRAGEN as $k => [, $opties]) {
            $a[$k] = is_string($p[$k] ?? null) && isset($opties[$p[$k]]) ? $p[$k] : '';
            if ($a[$k] === '') {
                $f[$k] = 'Kies een antwoord.';
            }
        }
        $a['sinds'] = is_scalar($p['sinds'] ?? null) ? trim((string) $p['sinds']) : '';
        if (preg_match('/^(19|20)\d{2}$/', $a['sinds']) !== 1 || (int) $a['sinds'] < 1950 || (int) $a['sinds'] > (int) wp_date('Y')) {
            $f['sinds'] = 'Vul een jaar in, bijvoorbeeld 2015.';
        }
        $a['tijden'] = array_values(array_intersect(array_keys(self::TIJDEN), array_filter((array) ($p['tijden'] ?? []), 'is_string')));
        if ($a['tijden'] === []) {
            $f['tijden'] = 'Kies minstens één moment.';
        }
        return [$a, $f];
    }

    /** Wat er nog ontbreekt, als leesbare namen. Leeg = compleet. @return list<string> */
    public static function mist(int $uid): array
    {
        $m = array_values(array_intersect_key(self::VELDEN, array_filter(self::van($uid), static fn (string $v): bool => $v === '')));
        return self::leesAntwoorden(self::antwoorden($uid))[1] === [] ? $m : array_merge($m, ['antwoorden voor klanten']);
    }

    /** Waarom deze klusser nog niet kan oppakken. Leeg = het mag. */
    public static function belet(int $uid): string
    {
        $m = self::mist($uid);
        if ($m === []) {
            return '';
        }
        $wacht = array_values(array_intersect_key(self::VELDEN, Wijziging::open($uid)['velden'] ?? []));
        $nog = array_values(array_diff($m, $wacht));
        return $nog === [] ? 'We kijken je gegevens na. Daarna kun je klussen oppakken.' : 'Vul eerst je gegevens aan. Daarna kun je klussen oppakken. Dit mist nog: ' . mb_strtolower(implode(', ', $nog)) . '.';
    }

    public static function waarschuwing(string $h, int $uid): string
    {
        $b = str_replace('kvk', 'KVK', self::belet($uid));
        return $b === '' ? $h : '<div class="km-melding km-melding-fout"><p>' . esc_html($b) . '</p>' . (str_starts_with($b, 'Vul') ? '<p><a href="#km-gegevens">Naar mijn gegevens</a></p>' : '') . '</div>' . $h;
    }

    // Formulier

    /** @param array<string,mixed> $w @param array<string,string> $f */
    public static function velden(array $w, array $f): string
    {
        $extra = ['bedrijf' => ['autocomplete' => 'organization'], 'kvk' => ['inputmode' => 'numeric', 'maxlength' => '12', 'autocomplete' => 'off'], 'adres' => ['autocomplete' => 'street-address'], 'postcode' => ['autocomplete' => 'postal-code'], 'woonplaats' => ['autocomplete' => 'address-level2']];
        $hulp = ['bedrijf' => 'Je bedrijfsnaam en KVK-nummer mogen ook op je profiel.', 'adres' => 'Pak je een klus op, dan ziet die klant je adres, e-mailadres en 06-nummer. Dat hoort bij de regels voor online platforms. Andere bezoekers zien ze niet.'];
        $h = '';
        foreach (self::VELDEN as $k => $label) {
            $h .= Weergave::veld($k, $label, (string) ($w[$k] ?? ''), $f, 'text', $extra[$k], $hulp[$k] ?? '');
        }
        return $h;
    }

    /** @param array<string,mixed> $a @param array<string,string> $f */
    public static function vragen(array $a, array $f): string
    {
        $h = Weergave::veld('sinds', 'Sinds welk jaar doe je dit werk?', (string) ($a['sinds'] ?? ''), $f, 'text', ['inputmode' => 'numeric', 'maxlength' => '4', 'autocomplete' => 'off']);
        foreach (self::VRAGEN as $k => [$vraag, $opties]) {
            $h .= Weergave::keuzerondjes($k, $vraag, $opties, (string) ($a[$k] ?? ''), $f);
        }
        return $h . Weergave::aanvinken('tijden', 'Wanneer werk je?', self::TIJDEN, (array) ($a['tijden'] ?? []), $f);
    }

    public static function opslaan(): void
    {
        if (($_POST['km_actie'] ?? '') !== 'antwoorden' || !Plugin::isPagina('dashboard') || !is_user_logged_in()) {
            return;
        }
        $uid = get_current_user_id();
        $naar = static function (string $m): never {
            wp_safe_redirect(Plugin::url('dashboard', ['antwoorden' => $m]) . '#km-antwoorden', 303);
            exit;
        };
        if (!wp_verify_nonce((string) wp_unslash($_POST['km_nonce'] ?? ''), 'km_antwoorden') || !in_array(Plugin::kern()->klussers->status($uid), ['nieuw', 'goedgekeurd'], true)) {
            $naar('verlopen');
        }
        [self::$waarden, self::$fouten] = self::leesAntwoorden(wp_unslash($_POST));
        if (self::$fouten === []) {
            self::bewaarAntwoorden($uid, self::$waarden);
            $naar('ok');
        }
    }

    public static function blok(int $uid): string
    {
        $a = self::$fouten !== [] ? self::$waarden : self::antwoorden($uid);
        $leeg = self::leesAntwoorden(self::antwoorden($uid))[1] !== [];
        $m = ['ok' => ['Opgeslagen. Klanten zien dit nu.', 'goed'], 'verlopen' => ['Het scherm was verlopen. Probeer het opnieuw.', 'fout']][(string) ($_GET['antwoorden'] ?? '')] ?? null; // phpcs:ignore WordPress.Security.NonceVerification -- alleen een vaste tekst
        $h = '<h2 class="km-sectiekop km-klein" id="km-antwoorden">Wat klanten over je zien</h2>' . (self::$fouten !== [] ? Weergave::melding('Controleer de gemarkeerde velden.') : ($m ? Weergave::melding(...$m) : ''));
        $h .= '<div class="km-bon">' . ($leeg ? '<p>Beantwoord deze vragen. Klanten zien de antwoorden als je hun klus oppakt, en op je profiel.</p>' : self::lijst($uid));
        return $h . '<details class="km-vast"' . ($leeg || self::$fouten !== [] ? ' open' : '') . '><summary>' . ($leeg ? 'Vragen' : 'Antwoorden wijzigen') . '</summary><form method="post" action="' . esc_url(Plugin::url('dashboard')) . '#km-antwoorden" novalidate>'
            . Weergave::verborgen('antwoorden', 'km_antwoorden') . self::vragen($a, self::$fouten) . Weergave::knop('Opslaan') . '</form></details></div>';
    }

    // Tonen

    /** Wat een klant leest. Het zijn antwoorden van de klusser zelf; wij controleren ze niet allemaal. @return list<string> */
    public static function regels(int $uid): array
    {
        $a = self::antwoorden($uid);
        if (self::leesAntwoorden($a)[1] !== []) {
            return [];
        }
        $r = ['Doet dit werk sinds ' . $a['sinds']];
        foreach (self::VRAGEN as $k => [, , $klant]) {
            $r[] = $klant[$a[$k]];
        }
        $r[] = 'Werkt ' . mb_strtolower(implode(', ', array_intersect_key(self::TIJDEN, array_flip($a['tijden']))));
        return array_values(array_filter($r));
    }

    public static function lijst(int $uid): string
    {
        $r = self::regels($uid);
        return $r === [] ? '' : '<ul class="km-weetjes">' . implode('', array_map(static fn (string $x): string => '<li>' . esc_html($x) . '</li>', $r)) . '</ul>';
    }

    /** Op de klantpagina, bij een klusser die de klus heeft opgepakt: wie is dit bedrijf en hoe bereik je het. Ook als de klusser later stopt: de afspraak kan er al zijn. */
    private static function voorKlant(int $uid): string
    {
        $v = self::van($uid);
        $lijst = self::lijst($uid);
        $u = Wijziging::huidig($uid);
        $rijen = ['Bedrijf' => $v['bedrijf'] === $u['naam'] ? '' : $v['bedrijf'], 'KVK-nummer' => $v['kvk'], 'Adres' => trim($v['adres'] . ', ' . $v['postcode'] . ' ' . $v['woonplaats'], ', '), 'E-mail' => $u['email'], 'Telefoon' => $u['telefoon']];
        $dl = '';
        foreach (array_filter($rijen) as $kop => $w) {
            $dl .= '<dt>' . $kop . '</dt><dd>' . ($kop === 'E-mail' ? '<a href="mailto:' . esc_attr($w) . '">' . esc_html($w) . '</a>' : ($kop === 'Telefoon' ? '<a href="' . esc_url('tel:+' . \Klusmaat\Core\Telefoon::internationaal($w), ['tel']) . '">' . esc_html($w) . '</a>' : esc_html($w))) . '</dd>';
        }
        return ($v['bedrijf'] === '' ? '' : '<dl class="km-gegevens km-wie">' . $dl . '</dl>') . ($lijst === '' ? '' : '<details class="km-vast"><summary>Wat deze klusser zelf aangeeft</summary>' . $lijst . '</details>');
    }

    /** Andere klussers met hetzelfde KVK-nummer. Kan kloppen (twee mensen van één bedrijf), maar kijk het na. @return list<int> */
    public static function zelfdeKvk(int $uid, string $kvk): array
    {
        return $kvk === '' ? [] : array_values(array_diff(array_map('intval', get_users(['meta_key' => 'klusmaat_kvk', 'meta_value' => $kvk, 'fields' => 'ID', 'number' => 5])), [$uid])); // phpcs:ignore WordPress.DB.SlowDBQuery
    }

    public static function beheerKaart(int $uid): string
    {
        $v = self::van($uid);
        $m = self::mist($uid);
        $a = self::antwoorden($uid);
        $h = '<div class="km-kaart"><h2>Bedrijf controleren</h2>' . ($m === [] ? '' : '<p><strong>Mist nog:</strong> ' . esc_html(implode(', ', $m)) . '. Tot dat is ingevuld, kan deze klusser geen klus oppakken.</p>');
        if ($v['kvk'] !== '') {
            $h .= '<p>KVK-nummer ' . esc_html($v['kvk']) . ' van ' . esc_html($v['bedrijf']) . '. <a href="' . esc_url('https://www.kvk.nl/zoeken/?q=' . rawurlencode($v['kvk'])) . '" target="_blank" rel="noopener noreferrer">Zoek op bij de KVK</a>. Kijk of naam en adres kloppen.</p>';
        }
        foreach (self::zelfdeKvk($uid, $v['kvk']) as $ander) {
            $h .= '<p><strong>Let op:</strong> dit KVK-nummer hoort ook bij <a href="' . esc_url(Wijziging::beheerUrl($ander)) . '">' . esc_html(Wijziging::huidig($ander)['naam']) . '</a>.</p>';
        }
        if (($a['co'] ?? '') === 'ja') {
            $h .= '<p>Zegt een CO-certificaat te hebben. <a href="https://register.tlokb.nl/co/certificaathouder" target="_blank" rel="noopener noreferrer">Zoek op in het register</a>.</p>';
        }
        $r = self::regels($uid);
        return $h . ($r === [] ? '' : '<p><strong>Dit zien klanten:</strong></p><ul class="ul-disc"><li>' . implode('</li><li>', array_map('esc_html', $r)) . '</li></ul>') . '</div>';
    }
}
