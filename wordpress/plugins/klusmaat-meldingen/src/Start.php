<?php
declare(strict_types=1);

namespace Klusmaat\Meldingen;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Wijziging;

/** Hangt aan de gebeurtenissen van de kern en handelt de knoppen af. */
final class Start
{
    public static function haken(): void
    {
        Wachtrij::haken();
        add_action('klusmaat_klus_geplaatst', static function ($id): void {
            Wachtrij::zet('klus', (int) $id);
        }, 50);
        add_action('klusmaat_klusser_aangemeld', static function ($id): void {
            Wachtrij::zet('klusser', (int) $id);
        }, 50);
        add_action('klusmaat_klusser_wijziging_gevraagd', static function ($id): void {
            Wachtrij::zet('wijziging', (int) $id);
        }, 50);
        add_action('klusmaat_klus_opgepakt', static function ($klus, $uid): void {
            Wachtrij::zet('opgepakt', (int) $klus, (string) (int) $uid);
        }, 50, 2);
        add_action('klusmaat_klus_gesloten', static function ($klus, $door): void {
            if ($door === 'klant') {
                Wachtrij::zet('gesloten', (int) $klus);
            }
        }, 50, 2);
        add_action('klusmaat_beoordeling_gegeven', static function ($klus, $uid, $cijfer): void {
            Wachtrij::zet('cijfer', (int) $klus, (int) $uid . '.' . (int) $cijfer);
        }, 50, 3);
        add_filter('klusmaat_telegram_opdrachten', static fn (array $l): array => $l + ['klussen' => 'Open klussen', 'klussers' => 'Klussers die op goedkeuring wachten'], 10);
        add_filter('klusmaat_telegram_menu', static function (array $m): array {
            $m['regels'][] = 'Open klussen: ' . Kern::kern()->aanvragen->overzichtBeheer('open', 1, 0)['totaal'];
            $m['regels'][] = 'Klussers die wachten: ' . count(Kern::kern()->klussers->overzicht('nieuw'));
            $m['regels'][] = 'Klussers die gegevens willen wijzigen: ' . count(Wijziging::wachtend());
            $m['knoppen'][] = [['Klussen', 'klussen'], ['Klussers', 'klussers']];
            return $m;
        }, 10);
        add_filter('klusmaat_telegram_actie', static fn ($uit, string $naam, string $gegeven) => $uit ?? (in_array($naam, ['wijziging_goed', 'wijziging_af'], true) ? self::wijziging($gegeven, $naam === 'wijziging_goed') : null), 9, 3);
        add_filter('klusmaat_telegram_actie', static fn ($uit, string $naam, string $gegeven) => $uit ?? self::actie($naam, (int) $gegeven), 10, 3);
    }

    /** @return array<string,mixed>|null */
    private static function actie(string $naam, int $id): ?array
    {
        switch ($naam) {
            case 'klussen':
                return self::klussen();
            case 'klussers':
                return self::klussers();
            case 'klus':
                return Kaart::klus($id) ?? ['melding' => 'Deze klus bestaat niet meer.', 'knoppen' => []];
            case 'klusser':
                return Kaart::klusser($id) ?? ['melding' => 'Deze klusser bestaat niet meer.', 'knoppen' => []];
            case 'klus_sluitvraag':
                return ['melding' => 'Klussers kunnen deze klus dan niet meer oppakken. Je kunt hem niet heropenen. Zeker weten?', 'knoppen' => [[['Ja, sluit klus', "klus_sluit:$id", 'danger'], ['Nee', "klus:$id"]]]];
            case 'klus_sluit':
                $goed = Kern::kern()->aanvragen->sluitenDoorBeheerder($id, self::ik());
                if ($goed) {
                    do_action('klusmaat_klus_gesloten', $id, 'beheer');
                }
                return ['melding' => $goed ? "Klus $id is gesloten." : 'Deze klus was al gesloten.'] + (Kaart::klus($id) ?? ['knoppen' => []]);
            case 'klusser_goedvraag':
                return ['melding' => 'Deze klusser kan dan klussen oppakken en ziet daarvan de gegevens van de klant. Zeker weten?', 'knoppen' => [[['Ja, keur goed', "klusser_goed:$id", 'success'], ['Nee', "klusser:$id"]]]];
            case 'klusser_afvraag':
                return ['melding' => 'Deze klusser krijgt dan geen klussen. Terugdraaien kan in het beheer. Zeker weten?', 'knoppen' => [[['Ja, keur af', "klusser_af:$id", 'danger'], ['Nee', "klusser:$id"]]]];
            case 'klusser_goed':
            case 'klusser_af':
                return self::besluit($id, $naam === 'klusser_goed');
        }
        return null;
    }

    /** De knop hoort bij één verzoek. Vroeg de klusser intussen iets anders, dan komt eerst de nieuwe versie in beeld. @return array<string,mixed> */
    private static function wijziging(string $gegeven, bool $goed): array
    {
        [$id, $nr] = array_map('intval', explode('.', $gegeven . '.0'));
        $r = Wijziging::besluit($id, $nr, $goed, self::ik());
        return ['melding' => Kaart::naam($id) . ': ' . $r['tekst']] + (Kaart::wijziging($id) ?? Kaart::klusser($id) ?? ['knoppen' => []]);
    }

    private static function ik(): int
    {
        return (int) apply_filters('klusmaat_telegram_gebruiker', 0);
    }

    /** Alleen voor wie nog wacht. Een oude knop kan zo nooit een blokkade opheffen. @return array<string,mixed> */
    private static function besluit(int $id, bool $goed): array
    {
        $k = Kern::kern()->klussers;
        if ($k->status($id) !== 'nieuw') {
            return ['melding' => 'Over deze klusser is al besloten.'] + (Kaart::klusser($id) ?? ['knoppen' => []]);
        }
        $goed ? $k->goedkeuren($id, self::ik()) : $k->afkeuren($id, self::ik(), 'via Telegram');
        do_action('klusmaat_klusser_status_gewijzigd', $id, $goed ? 'goedgekeurd' : 'afgekeurd', self::ik());
        return ['melding' => Kaart::naam($id) . ' is ' . ($goed ? 'goedgekeurd.' : 'afgekeurd.')] + (Kaart::klusser($id) ?? ['knoppen' => []]);
    }

    /** @return array<string,mixed> */
    private static function klussen(): array
    {
        $r = Kern::kern()->aanvragen->overzichtBeheer('open', 8, 0);
        $k = array_map(static fn (array $x): array => [[$x['id'] . '. ' . mb_strimwidth(Kaart::klusTitel($x), 0, 44, '…') . ' (' . (int) $x['opgepakt_aantal'] . '/' . (int) $x['max_klussers'] . ')', 'klus:' . $x['id']]], $r['rijen']);
        return ['tekst' => $k === [] ? 'Er staan geen klussen open.' : 'Open klussen: ' . $r['totaal'] . ($r['totaal'] > 8 ? '. Dit zijn de nieuwste acht.' : ''), 'knoppen' => array_merge($k, [[['Naar het menu', 'menu']]])];
    }

    /** @return array<string,mixed> */
    private static function klussers(): array
    {
        $l = Kern::kern()->klussers->overzicht('nieuw');
        $k = array_map(static fn (array $x): array => [[mb_strimwidth(Kaart::naam((int) $x['user_id']), 0, 50, '…'), 'klusser:' . $x['user_id']]], array_slice($l, 0, 8));
        return ['tekst' => $k === [] ? 'Er wacht niemand op goedkeuring.' : 'Wachten op goedkeuring: ' . count($l), 'knoppen' => array_merge($k, [[['Naar het menu', 'menu']]])];
    }
}
