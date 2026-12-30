<?php
declare(strict_types=1);

namespace Klusmaat\Regels;

use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;

/**
 * Het meldformulier: iets melden dat niet mag of niet klopt, of een klacht indienen. Zonder account (DSA, artikel 16).
 * Elke melding krijgt een besluit met uitleg. Wie een e-mailadres geeft, krijgt een bevestiging en het besluit per mail.
 */
final class Meldpunt
{
    private const VERSIE = '1';
    private const PAGINA = 'klusmaat_melden_pagina';
    public const SOORTEN = [
        'profiel' => 'Een profiel of foto van een klusser', 'beoordeling' => 'Een beoordeling', 'klusser' => 'Een klusser die zich niet aan zijn afspraken houdt',
        'klant' => 'Een klant of een klus', 'gegevens' => 'Mijn gegevens of privacy', 'besluit' => 'Een besluit van Klusmaat', 'site' => 'De site of iets anders',
    ];
    public const BESLUITEN = ['weg' => 'Weggehaald of aangepast', 'maatregel' => 'Maatregel genomen', 'niets' => 'Niets veranderd', 'beantwoord' => 'Beantwoord'];
    private const WISSEN_NA = 365;

    /** @var array<string,string> */
    private static array $fouten = [];
    /** @var array<string,string> */
    private static array $w = [];
    private static string $melding = '';
    private static int $klaar = 0;

    public static function haken(): void
    {
        add_action('init', [self::class, 'bijwerken'], 25);
        add_action('template_redirect', [self::class, 'verwerk'], 2);
        add_shortcode('klusmaat_melden', [self::class, 'scherm']);
        add_shortcode('klusmaat_meldlink', static fn (): string => esc_url(self::url()));
        add_shortcode('klusmaat_privacylink', static fn (): string => esc_url(Kern::url('privacy')));
        add_shortcode('klusmaat_contactlink', static fn (): string => esc_url(Kern::url('contact')));
        add_filter('body_class', static fn (array $k): array => self::isPagina() ? array_merge($k, ['klusmaat-pagina']) : $k);
        add_filter('wp_robots', static fn (array $r): array => self::isPagina() ? ['noindex' => true] : $r, 30);
        add_filter('klusmaat_deel_pagina', static fn (mixed $p): mixed => self::isPagina() ? false : $p);
        add_filter('wp_sitemaps_posts_query_args', static function (array $a): array {
            $a['post__not_in'] = array_merge((array) ($a['post__not_in'] ?? []), array_filter([(int) get_option(self::PAGINA, 0)]));
            return $a;
        }, 20);
        add_filter('klusmaat_profiel_onderaan', static fn (string $h, int $uid): string => $h . '<p class="km-hulp-klein"><a href="' . esc_url(self::url(['soort' => 'profiel', 'waar' => 'Profiel ' . $uid])) . '" rel="nofollow">Klopt er iets niet op dit profiel? Meld het</a></p>', 90, 2);
        add_filter('klusmaat_contact_onderaan', static fn (string $h): string => $h . '<h2>Iets melden of een klacht</h2><p>Zie je iets dat niet mag of niet klopt, of heb je een klacht? <a href="' . esc_url(self::url()) . '">Vul het meldformulier in</a>. Je krijgt antwoord binnen 14 dagen.</p>');
        add_action('klusmaat_dagelijks', [self::class, 'opruimen'], 30);
        add_filter('wp_privacy_personal_data_exporters', static fn (array $l): array => $l + ['klusmaat-meldingen' => ['exporter_friendly_name' => 'Klusmaat meldingen', 'callback' => [self::class, 'exporteer']]]);
        add_filter('wp_privacy_personal_data_erasers', static fn (array $l): array => $l + ['klusmaat-meldingen' => ['eraser_friendly_name' => 'Klusmaat meldingen', 'callback' => [self::class, 'wis']]]);
        add_filter('klusmaat_mail_typen', static fn (array $t): array => $t + [
            'melder_ontvangen' => ['doelgroep' => 'klant', 'naam' => 'Melding ontvangen', 'aan' => true, 'uitleg' => 'Naar wie iets meldt en zijn e-mailadres invult.', 'onderwerp' => 'We hebben je melding ontvangen', 'intro' => 'Bedankt voor je melding. We bekijken hem en je krijgt binnen 14 dagen antwoord.', 'variabelen' => '{nummer}'],
            'melder_besluit' => ['doelgroep' => 'klant', 'naam' => 'Besluit over een melding', 'aan' => true, 'uitleg' => 'Als je een melding afhandelt. Een online platform moet dit laten weten.', 'onderwerp' => 'Antwoord op je melding', 'intro' => 'We hebben je melding bekeken. Dit is ons antwoord.', 'variabelen' => '{nummer}'],
            'beheer_melding' => ['doelgroep' => 'beheer', 'naam' => 'Nieuwe melding of klacht', 'aan' => true, 'uitleg' => 'Bij elke melding via het formulier.', 'onderwerp' => 'Nieuwe melding: {soort}', 'intro' => 'Er is een melding binnengekomen over: {soort}. Handel hem af binnen 14 dagen.', 'variabelen' => '{soort} {nummer}'],
        ]);
        add_filter('klusmaat_mail_voorbeeld', static fn (array $v, string $type): array => str_starts_with($type, 'melder_') || $type === 'beheer_melding' ? $v + ['nummer' => 12, 'soort' => 'een beoordeling'] : $v, 10, 2);
        add_filter('klusmaat_logboek_acties', static fn (array $a): array => $a + ['melding_ontvangen' => 'Melding ontvangen', 'melding_afgehandeld' => 'Melding afgehandeld']);
    }

    public static function tabel(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_meldpunt';
    }

    public static function bijwerken(): void
    {
        global $wpdb;
        if (get_option('klusmaat_meldpunt_db') === self::VERSIE) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::tabel() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  soort varchar(20) NOT NULL,
  waar varchar(300) NOT NULL DEFAULT '',
  tekst text NOT NULL,
  naam varchar(120) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  aangemaakt_op datetime NOT NULL,
  besluit varchar(20) NOT NULL DEFAULT '',
  uitleg text NOT NULL,
  besloten_op datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY besloten_op (besloten_op)
) " . $wpdb->get_charset_collate() . ';');
        if (get_post_status((int) get_option(self::PAGINA, 0)) !== 'publish') {
            $bestaand = get_page_by_path('melden');
            $id = $bestaand instanceof \WP_Post ? $bestaand->ID : wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Melden', 'post_name' => 'melden', 'post_content' => '[klusmaat_melden]']);
            if ($id && !is_wp_error($id)) {
                update_option(self::PAGINA, (int) $id, true);
            }
        }
        update_option('klusmaat_meldpunt_db', self::VERSIE, true);
    }

    public static function isPagina(): bool
    {
        $id = (int) get_option(self::PAGINA, 0);
        return $id > 0 && is_page($id);
    }

    /** @param array<string,string> $a */
    public static function url(array $a = []): string
    {
        $id = (int) get_option(self::PAGINA, 0);
        return add_query_arg(array_map('rawurlencode', $a), $id > 0 ? (string) get_permalink($id) : home_url('/melden/'));
    }

    public static function verwerk(): void
    {
        global $wpdb;
        if (!self::isPagina() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $p = wp_unslash($_POST);
        $s = static fn (string $k): string => is_string($p[$k] ?? null) ? trim($p[$k]) : '';
        self::$w = ['soort' => sanitize_key($s('soort')), 'waar' => sanitize_text_field($s('waar')), 'tekst' => sanitize_textarea_field($s('tekst')), 'naam' => sanitize_text_field($s('naam')), 'email' => $s('email'), 'eerlijk' => $s('eerlijk')];
        if (!wp_verify_nonce($s('km_nonce'), 'km_melden')) {
            self::$melding = 'Het formulier is verlopen. Je tekst staat er nog; verstuur opnieuw.';
            return;
        }
        if (($spam = Beveiliging::controleer($p)) !== null) {
            self::$melding = $spam;
            return;
        }
        $f = [];
        if (!isset(self::SOORTEN[self::$w['soort']])) {
            $f['soort'] = 'Kies waar je melding over gaat.';
        }
        if (mb_strlen(self::$w['tekst']) < 10 || mb_strlen(self::$w['tekst']) > 3000) {
            $f['tekst'] = 'Vertel wat er aan de hand is, in 10 tot 3000 tekens.';
        }
        if (self::$w['email'] !== '' && !is_email(self::$w['email'])) {
            $f['email'] = 'Dit e-mailadres klopt niet. Vul het goed in, of laat het leeg.';
        }
        if (self::$w['eerlijk'] !== '1') {
            $f['eerlijk'] = 'Zet hier een vinkje.';
        }
        if ($f !== []) {
            self::$fouten = $f;
            self::$melding = 'Controleer de gemarkeerde velden.';
            return;
        }
        if (!Beveiliging::mag('melden', 5)) {
            self::$melding = 'Je hebt het afgelopen uur al meer meldingen gedaan. Probeer het over een uur opnieuw.';
            return;
        }
        $ok = $wpdb->insert(self::tabel(), ['soort' => self::$w['soort'], 'waar' => mb_substr(self::$w['waar'], 0, 300), 'tekst' => self::$w['tekst'], 'naam' => mb_substr(self::$w['naam'], 0, 120), 'email' => mb_substr(self::$w['email'], 0, 190), 'aangemaakt_op' => gmdate('Y-m-d H:i:s'), 'uitleg' => '']);
        if (!$ok) {
            self::$melding = 'Er ging iets mis aan onze kant. Je melding is niet verstuurd. Probeer het zo opnieuw.';
            return;
        }
        $nr = self::$klaar = (int) $wpdb->insert_id;
        Kern::kern()->logboek->schrijf('klant', 0, 'melding_ontvangen', 'melding', $nr, ['soort' => self::$w['soort']]);
        $soort = mb_strtolower(self::SOORTEN[self::$w['soort']]);
        if (self::$w['email'] !== '') {
            do_action('klusmaat_mail_stuur', 'melder_ontvangen', self::$w['email'], ['naam' => self::$w['naam'], 'nummer' => $nr, '_blokken' => [['kop' => 'Je melding', 'rijen' => [['Nummer', (string) $nr], ['Gaat over', self::SOORTEN[self::$w['soort']]], ['Wat je schreef', mb_strimwidth(self::$w['tekst'], 0, 600, '...')]]]]]);
        }
        do_action('klusmaat_mail_stuur', 'beheer_melding', (string) apply_filters('klusmaat_beheer_email', (string) get_option('admin_email')), ['nummer' => $nr, 'soort' => $soort, '_knop' => ['Bekijk de melding', admin_url('admin.php?page=klusmaat-meldingen')]]);
        // Geen naam en geen e-mailadres van de melder in Telegram.
        apply_filters('klusmaat_beheer_bericht', false, "Melding $nr\nOver: $soort" . (self::$w['waar'] !== '' ? "\nWaar: " . self::$w['waar'] : '') . "\n\n" . mb_strimwidth(self::$w['tekst'], 0, 1000, '…') . "\n\nHandel hem af binnen 14 dagen.", ['vak' => 'opdrachten', 'knoppen' => [[['Bekijk in het beheer', admin_url('admin.php?page=klusmaat-meldingen')]]]]);
    }

    public static function scherm(): string
    {
        if (self::$klaar > 0) {
            return Weergave::pagina('<h1 class="km-paginatitel">Bedankt voor je melding</h1><p class="km-inleiding">Je melding heeft nummer ' . self::$klaar . '. ' . (self::$w['email'] !== '' ? 'Je krijgt binnen 14 dagen antwoord per mail.' : 'Je gaf geen e-mailadres op, dus we kunnen je geen antwoord sturen. We bekijken je melding wel.') . '</p><p class="km-acties"><a class="km-knop" href="' . esc_url(home_url('/')) . '">Naar de homepage</a></p>');
        }
        // Vanaf een profiel staat al ingevuld waar het over gaat.
        $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? sanitize_text_field(wp_unslash($_GET[$k])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $w = self::$w + ['soort' => $g('soort'), 'waar' => $g('waar'), 'tekst' => '', 'naam' => '', 'email' => '', 'eerlijk' => ''];
        $f = self::$fouten;
        $h = '<h1 class="km-paginatitel">Iets melden</h1><p class="km-inleiding">Zie je iets dat niet mag of niet klopt, of heb je een klacht? Vertel het ons. Een mens bekijkt je melding.</p>' . (self::$melding !== '' ? Weergave::melding(self::$melding) : '');
        $h .= '<form class="km-bon km-formulier-smal" method="post" action="' . esc_url(self::url()) . '" novalidate>' . Weergave::verborgen('melden', 'km_melden') . Beveiliging::honeypotVeld() . Beveiliging::tijdVeld() . '<div class="km-bon-kop"><h2>Je melding</h2></div>';
        $h .= Weergave::keuzerondjes('soort', 'Waar gaat het over?', self::SOORTEN, $w['soort'], $f);
        $h .= Weergave::veld('waar', 'Waar zie je het?', $w['waar'], $f, 'text', ['autocomplete' => 'off'], 'Bijvoorbeeld het adres van de pagina, de naam van de klusser of het nummer van een melding. Mag leeg blijven.');
        $h .= Weergave::tekstvak('tekst', 'Wat is er aan de hand?', $w['tekst'], $f, '', 'Leg uit waarom het niet mag of niet klopt.');
        $h .= Weergave::veld('naam', 'Je naam', $w['naam'], $f, 'text', ['autocomplete' => 'name'], 'Mag leeg blijven.');
        $h .= Weergave::veld('email', 'E-mailadres', $w['email'], $f, 'email', ['autocomplete' => 'email', 'inputmode' => 'email'], 'Hier sturen we ons antwoord heen. Laat je het leeg, dan krijg je geen antwoord.');
        $fout = $f['eerlijk'] ?? '';
        $h .= '<div class="km-veldgroep"><label class="km-optie"><input type="checkbox" name="eerlijk" value="1"' . checked($w['eerlijk'], '1', false) . ($fout !== '' ? ' aria-invalid="true" aria-describedby="km-eerlijk-fout"' : '') . '><span>Wat ik hier schrijf, is volgens mij waar en compleet.</span></label>' . ($fout !== '' ? '<p class="km-fout" id="km-eerlijk-fout">' . esc_html($fout) . '</p>' : '') . '</div>';
        $h .= '<p class="km-hulp-klein">We vertellen degene over wie het gaat niet wie je bent. <a href="' . esc_url(Kern::url('privacy')) . '">Lees hoe we met je gegevens omgaan</a>.</p>';
        return Weergave::pagina($h . Weergave::knop('Melding versturen') . '</form><p class="km-hulp-klein">Is er direct gevaar? Bel 112.</p>');
    }

    /** @return array<string,mixed>|null */
    public static function een(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE id = %d', $id), ARRAY_A) ?: null;
    }

    public static function besluit(int $id, string $besluit, string $uitleg, int $beheerder): bool
    {
        global $wpdb;
        $m = self::een($id);
        $uitleg = mb_substr(trim($uitleg), 0, 3000);
        if ($m === null || $m['besluit'] !== '' || !isset(self::BESLUITEN[$besluit]) || mb_strlen($uitleg) < 10) {
            return false;
        }
        $wpdb->update(self::tabel(), ['besluit' => $besluit, 'uitleg' => $uitleg, 'besloten_op' => gmdate('Y-m-d H:i:s')], ['id' => $id]);
        Kern::kern()->logboek->schrijf('beheerder', $beheerder, 'melding_afgehandeld', 'melding', $id, ['besluit' => $besluit]);
        if (is_email((string) $m['email'])) {
            do_action('klusmaat_mail_stuur', 'melder_besluit', (string) $m['email'], ['naam' => (string) $m['naam'], 'nummer' => $id, '_blokken' => [['kop' => 'Ons besluit', 'rijen' => [['Melding', $id . ', ' . mb_strtolower(self::SOORTEN[$m['soort']] ?? 'anders')], ['Besluit', self::BESLUITEN[$besluit]], ['Uitleg', $uitleg]]]],
                '_slot' => ['Ben je het er niet mee eens? Antwoord op deze mail, dan kijken we er opnieuw naar. Je kunt ook naar de rechter, of melding doen bij de ACM via acm.nl. Een mens heeft dit besluit genomen.']]);
        }
        return true;
    }

    /** Een jaar na het besluit gaan naam en e-mailadres weg. */
    public static function opruimen(): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE ' . self::tabel() . " SET naam = '', email = '' WHERE (naam <> '' OR email <> '') AND besloten_op IS NOT NULL AND besloten_op < %s", gmdate('Y-m-d H:i:s', time() - self::WISSEN_NA * DAY_IN_SECONDS)));
    }

    /** @return array{data:list<array<string,mixed>>, done:bool} */
    public static function exporteer(string $email): array
    {
        global $wpdb;
        $d = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE email = %s', $email), ARRAY_A) as $m) {
            $d[] = ['group_id' => 'klusmaat-melding', 'group_label' => 'Meldingen', 'item_id' => 'melding-' . $m['id'], 'data' => [['name' => 'Naam', 'value' => $m['naam']], ['name' => 'Melding', 'value' => $m['tekst']], ['name' => 'Datum', 'value' => Weergave::datum((string) $m['aangemaakt_op'])], ['name' => 'Antwoord', 'value' => $m['uitleg']]]];
        }
        return ['data' => $d, 'done' => true];
    }

    /** @return array{items_removed:bool, items_retained:bool, messages:list<string>, done:bool} */
    public static function wis(string $email): array
    {
        global $wpdb;
        $n = (int) $wpdb->query($wpdb->prepare('UPDATE ' . self::tabel() . " SET naam = '', email = '' WHERE email = %s AND email <> ''", $email));
        return ['items_removed' => $n > 0, 'items_retained' => false, 'messages' => [], 'done' => true];
    }
}
