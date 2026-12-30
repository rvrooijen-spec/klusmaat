<?php
declare(strict_types=1);

namespace Klusmaat\Beoordelingen;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;

final class Start
{
    private const VERSIE = '0.2.0';
    private const PAGINA = 'klusmaat_beoordelen_pagina';

    public static function haken(): void
    {
        add_action('init', [self::class, 'bijwerken'], 20);
        Formulier::haken();
        Tonen::haken();
        Beheer::haken();
        add_action('klusmaat_klus_gesloten', [self::class, 'gesloten'], 10, 2);
        // Koos de klant een klusser, dan begint het werk pas. Vraag het als de klusser zegt dat hij klaar is, en anders na een maand.
        add_action('klusmaat_klus_gekozen', static function (int $klus): void {
            wp_schedule_single_event(time() + 30 * DAY_IN_SECONDS, 'klusmaat_beoordeling_vraag', [$klus]);
        });
        add_action('klusmaat_klus_klaar', static function (int $klus, int $uid): void {
            if (in_array($uid, Opslag::open($klus), true) && (int) (Kern::kern()->aanvragen->volledig($klus)['gekozen_id'] ?? 0) === $uid) {
                wp_clear_scheduled_hook('klusmaat_beoordeling_vraag', [$klus]);
                wp_schedule_single_event(time() + Instellingen::alle()['mail_na_dagen'] * DAY_IN_SECONDS + MINUTE_IN_SECONDS, 'klusmaat_beoordeling_vraag', [$klus]);
            }
        }, 10, 2);
        // Al beoordeeld? Dan is de keuze definitief.
        add_filter('klusmaat_keuze_vast', static fn (bool $v, int $klus): bool => $v || Opslag::aantalVan($klus) > 0, 10, 2);
        add_action('klusmaat_klus_heropend', static function (int $klus): void {
            wp_clear_scheduled_hook('klusmaat_beoordeling_vraag', [$klus]);
        });
        add_action('klusmaat_beoordeling_vraag', [self::class, 'vraag'], 10, 2);
        add_filter('klusmaat_klusser_pauze', static fn (string $t, int $uid): string => $t === '' && Opslag::opPauze($uid) ? 'Je account is in beoordeling. Je gemiddelde beoordeling is lager dan we willen, dus je ziet nu geen nieuwe klussen. We nemen contact met je op. Klussen die je al hebt opgepakt, kun je gewoon afmaken.' : $t, 10, 2);
        add_action('klusmaat_gegevens_gewist', [Opslag::class, 'wisTeksten']);
        add_filter('klusmaat_mail_typen', [self::class, 'mails']);
        add_filter('klusmaat_mail_voorbeeld', static function (array $v, string $type): array {
            $knop = ['klant_beoordeling' => ['Geef je beoordeling', home_url('/beoordelen/?b=voorbeeld')], 'klant_beoordeling_nogmaals' => ['Geef je beoordeling', home_url('/beoordelen/?b=voorbeeld')], 'klusser_drempel' => ['Bekijk je beoordelingen', Kern::url('dashboard')], 'beheer_drempel' => ['Naar de klusser', admin_url('admin.php?page=klusmaat-klussers')]][$type] ?? null;
            return $knop ? $v + ['_knop' => $knop, 'cijfer' => Instellingen::tekst(5.3), 'aantal' => 4] : $v;
        }, 10, 2);
        add_filter('body_class', static fn (array $k): array => self::isPagina() ? array_merge($k, ['klusmaat-pagina']) : $k);
        add_filter('wp_robots', static fn (array $r): array => self::isPagina() ? ['noindex' => true, 'nofollow' => true] : $r, 30);
        add_filter('klusmaat_tag_uitgesloten', static fn (bool $u): bool => $u || self::isPagina());
        add_filter('klusmaat_deel_pagina', static fn (mixed $p): mixed => self::isPagina() ? false : $p);
        add_filter('wp_sitemaps_posts_query_args', static function (array $a): array {
            $a['post__not_in'] = array_merge((array) ($a['post__not_in'] ?? []), array_filter([(int) get_option(self::PAGINA, 0)]));
            return $a;
        }, 20);
    }

    public static function bijwerken(): void
    {
        if (get_option('klusmaat_beoordelingen_versie') === self::VERSIE) {
            return;
        }
        Opslag::maakTabellen();
        if (get_post_status((int) get_option(self::PAGINA, 0)) !== 'publish') {
            $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Beoordelen', 'post_name' => 'beoordelen', 'post_content' => '[klusmaat_beoordelen]']);
            if ($id && !is_wp_error($id)) {
                update_option(self::PAGINA, (int) $id, true);
            }
        }
        update_option('klusmaat_beoordelingen_versie', self::VERSIE, true);
    }

    public static function isPagina(): bool
    {
        $id = (int) get_option(self::PAGINA, 0);
        return $id > 0 && is_page($id);
    }

    public static function url(array $a = []): string
    {
        return add_query_arg($a, (string) get_permalink((int) get_option(self::PAGINA, 0)));
    }

    /** Alleen als de klant zelf sluit: dan is de klus klaar of gestopt en weet hij hoe het ging. */
    public static function gesloten(int $klusId, string $door): void
    {
        if ($door === 'klant' && $klusId > 0 && Opslag::open($klusId) !== []) {
            wp_schedule_single_event(time() + Instellingen::alle()['mail_na_dagen'] * DAY_IN_SECONDS + MINUTE_IN_SECONDS, 'klusmaat_beoordeling_vraag', [$klusId]);
        }
    }

    public static function vraag(int $klusId, int $herinnering = 0): void
    {
        $k = Kern::kern()->aanvragen->volledig($klusId);
        if ($k === null || $k['status'] !== 'gesloten' || !is_email((string) $k['email']) || Opslag::aantalVan($klusId) > 0 || Opslag::open($klusId) === [] || !has_action('klusmaat_mail_stuur')) {
            return;
        }
        if ($herinnering === 0 && Instellingen::alle()['herinnering']) {
            wp_schedule_single_event(time() + WEEK_IN_SECONDS, 'klusmaat_beoordeling_vraag', [$klusId, 1]);
        }
        do_action('klusmaat_mail_stuur', $herinnering ? 'klant_beoordeling_nogmaals' : 'klant_beoordeling', (string) $k['email'], [
            'naam' => (string) $k['naam'], 'klus_soort' => WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE), 'plaats' => WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS),
            '_knop' => ['Geef je beoordeling', self::url(['b' => Opslag::maakLink($klusId)])],
            '_slot' => ['Het kost je een minuut. De klusser leest je beoordeling ook. Zo houden we alleen klussers over die hun werk goed doen.'],
        ]);
    }

    /** @param array<string,mixed> $t */
    public static function mails(array $t): array
    {
        return $t + [
            'klant_beoordeling' => ['doelgroep' => 'klant', 'naam' => 'Vraag om een beoordeling', 'aan' => true, 'uitleg' => 'Nadat de klant zijn klus sluit. Niet als hij al heeft beoordeeld.', 'onderwerp' => 'Hoe ging het met je klus?', 'intro' => 'Je klus ({klus_soort} in {plaats}) is gesloten, {voornaam}. Hoe ging het met de klusser?', 'variabelen' => '{voornaam} {klus_soort} {plaats}'],
            'klant_beoordeling_nogmaals' => ['doelgroep' => 'klant', 'naam' => 'Vraag om een beoordeling, herinnering', 'aan' => true, 'uitleg' => 'Eén keer, een week na de eerste vraag. Daarna stopt het.', 'onderwerp' => 'Nog even: hoe ging je klus?', 'intro' => 'Je hebt je klus ({klus_soort} in {plaats}) nog niet beoordeeld, {voornaam}. Wil je dat alsnog doen? Dit is de laatste keer dat we het vragen.', 'variabelen' => '{voornaam} {klus_soort} {plaats}'],
            'klusser_drempel' => ['doelgroep' => 'klusser', 'naam' => 'Beoordeling onder de drempel', 'aan' => true, 'uitleg' => 'Eén keer, als het gemiddelde onder de drempel zakt.', 'onderwerp' => 'Over je beoordelingen bij Klusmaat', 'intro' => 'Je gemiddelde beoordeling staat op {cijfer}, {voornaam}. Dat is lager dan we willen. We nemen contact met je op om te kijken wat er beter kan.', 'variabelen' => '{voornaam} {cijfer} {aantal}'],
            'beheer_drempel' => ['doelgroep' => 'beheer', 'naam' => 'Klusser onder de drempel', 'aan' => true, 'uitleg' => 'Tegelijk met de mail aan de klusser.', 'onderwerp' => 'Klusser onder de drempel: {naam}', 'intro' => '{naam} staat op {cijfer} uit {aantal} beoordelingen. De klusser heeft bericht gekregen dat jij contact opneemt.', 'variabelen' => '{naam} {cijfer} {aantal}'],
        ];
    }
}
