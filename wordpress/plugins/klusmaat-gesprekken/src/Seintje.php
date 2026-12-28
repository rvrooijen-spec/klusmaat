<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;

/**
 * Mail bij een ongelezen bericht. Niet per bericht: er gaat er één, en pas weer één als de ontvanger heeft gelezen en er daarna iets nieuws komt.
 * De tekst van het bericht staat niet in de mail.
 */
final class Seintje
{
    public const HAAK = 'klusmaat_gesprek_seintje';

    public static function haken(): void
    {
        add_action(self::HAAK, [self::class, 'stuur'], 10, 2);
        add_filter('klusmaat_mail_typen', [self::class, 'typen']);
        add_filter('klusmaat_mail_voorbeeld', static fn (array $v, string $type): array => in_array($type, ['klant_nieuw_bericht', 'klusser_nieuw_bericht'], true) ? $v + ['_knop' => ['Lees het bericht', home_url('/gesprek/')], 'van' => 'Jan de Vries'] : $v, 10, 2);
    }

    public static function plan(int $gesprek, string $aan): void
    {
        if (!wp_next_scheduled(self::HAAK, [$gesprek, $aan])) {
            wp_schedule_single_event(time() + Instellingen::alle()['mail_na_minuten'] * MINUTE_IN_SECONDS, self::HAAK, [$gesprek, $aan]);
        }
    }

    public static function stuur(int $gesprek, string $aan): void
    {
        $g = Opslag::opId($gesprek);
        if ($g === null || !empty($g['gestopt_op']) || !in_array($aan, ['klant', 'klusser'], true) || ($nr = Opslag::nieuwste($g, $aan)) === 0 || (int) $g[$aan . '_gemaild'] > (int) $g[$aan . '_las']) {
            return; // al gelezen, of er ligt nog een mail waar niet op is gekeken
        }
        $k = Kern::kern()->aanvragen->volledig((int) $g['aanvraag_id']);
        $u = get_userdata((int) $g['klusser_id']);
        if ($k === null || !$u || !empty($k['geanonimiseerd_op']) || Kern::kern()->klussers->status((int) $u->ID) !== 'goedgekeurd') {
            return;
        }
        $klant = $aan === 'klant';
        $naar = $klant ? (string) $k['email'] : $u->user_email;
        if (!is_email($naar)) {
            return;
        }
        Opslag::zet($gesprek, [$aan . '_gemaild' => $nr]);
        do_action('klusmaat_mail_stuur', $klant ? 'klant_nieuw_bericht' : 'klusser_nieuw_bericht', $naar, [
            'naam' => $klant ? (string) $k['naam'] : $u->display_name, 'van' => $klant ? $u->display_name : (string) $k['naam'],
            'klus_soort' => WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE), 'plaats' => WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS),
            '_knop' => ['Lees het bericht', $klant ? Pagina::klantUrl((int) $k['id'], (int) $u->ID) : Pagina::klusserUrl((int) $k['id'])],
            '_slot' => [$klant ? 'Deel deze link niet. Wie hem heeft, kan het gesprek lezen.' : 'Je moet ingelogd zijn om het bericht te lezen.'],
        ]);
    }

    /** @param array<string,mixed> $t @return array<string,mixed> */
    public static function typen(array $t): array
    {
        $v = '{voornaam} {van} {klus_soort} {plaats}';
        return $t + [
            'klant_nieuw_bericht' => ['doelgroep' => 'klant', 'naam' => 'Nieuw bericht van een klusser', 'aan' => true, 'uitleg' => 'Als de klant een bericht een paar minuten niet heeft gelezen. Eén mail, ook bij meer berichten.', 'onderwerp' => 'Nieuw bericht van {van}', 'intro' => '{van} heeft je een bericht gestuurd over je klus ({klus_soort} in {plaats}), {voornaam}.', 'variabelen' => $v],
            'klusser_nieuw_bericht' => ['doelgroep' => 'klusser', 'naam' => 'Nieuw bericht van een klant', 'aan' => true, 'uitleg' => 'Als de klusser een bericht een paar minuten niet heeft gelezen. Eén mail, ook bij meer berichten.', 'onderwerp' => 'Nieuw bericht van {van}', 'intro' => '{van} heeft je een bericht gestuurd over de klus {klus_soort} in {plaats}, {voornaam}.', 'variabelen' => $v],
        ];
    }
}
