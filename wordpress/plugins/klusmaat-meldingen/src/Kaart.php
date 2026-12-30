<?php
declare(strict_types=1);

namespace Klusmaat\Meldingen;

use Klusmaat\Core\Wp\Bedrijf;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;
use Klusmaat\Core\Wp\Wijziging;
use Klusmaat\Core\Wp\WpCatalogus;

/**
 * Hoe een klus of klusser er in Telegram uitziet. Altijd opgebouwd uit de stand van nu.
 * Naam, adres, telefoon en e-mail van klanten staan nooit in een bericht. Die staan op de klantkaart, achter een link die verloopt.
 */
final class Kaart
{
    /** @return array{tekst:string,knoppen:list<mixed>}|null null = er valt niets te melden */
    public static function melding(string $soort, int $id, string $extra): ?array
    {
        $k = match ($soort) {
            'klusser', 'bezwaar' => self::klusser($id),
            'wijziging' => self::wijziging($id),
            default => self::klus($id),
        };
        if ($k === null) {
            return null;
        }
        $kop = match ($soort) {
            'klus' => 'Nieuwe klus',
            'klusser' => 'Nieuwe klusser',
            'bezwaar' => 'Een klusser maakt bezwaar. Lees het in het beheer en antwoord binnen 14 dagen.',
            'wijziging' => '',
            'opgepakt' => 'Klus opgepakt door ' . self::naam((int) $extra),
            'gekozen' => 'Klant heeft gekozen voor ' . self::naam((int) $extra),
            'heropend' => 'Klant zet zijn klus weer open',
            'gesloten' => 'Klant heeft zijn klus gesloten',
            'cijfer' => self::cijfer($extra),
            default => '',
        };
        return ['tekst' => trim($kop . "\n\n" . $k['tekst']), 'knoppen' => $k['knoppen']];
    }

    private static function cijfer(string $extra): string
    {
        [$uid, $cijfer] = array_map('intval', explode('.', $extra . '.0'));
        return 'Beoordeling: een ' . $cijfer . ' van 10 voor ' . self::naam($uid) . (Kern::pauze($uid) !== '' ? "\nDeze klusser krijgt nu geen nieuwe klussen tot jij hem weer toelaat in het beheer." : '');
    }

    public static function naam(int $uid): string
    {
        $u = get_userdata($uid);
        return $u ? $u->display_name : 'een klusser die er niet meer is';
    }

    /** @param array<string,mixed> $k */
    public static function klusTitel(array $k): string
    {
        return WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE) . ' in ' . WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS);
    }

    /** @return array{tekst:string,knoppen:list<mixed>}|null */
    public static function klus(int $id): ?array
    {
        $k = Kern::kern()->aanvragen->volledig($id);
        if ($k === null) {
            return null;
        }
        $open = $k['status'] === 'open';
        $r = ["Klus $id: " . self::klusTitel($k), ($open ? 'Open' : 'Gesloten') . ', ' . (int) $k['opgepakt_aantal'] . ' van ' . (int) $k['max_klussers'] . ' klussers', 'Wanneer: ' . Weergave::moment((string) $k['gewenst_moment'])];
        if (class_exists(\Klusmaat\Fotos\Opslag::class) && ($n = count(\Klusmaat\Fotos\Opslag::van($id))) > 0) {
            $r[] = 'Foto\'s: ' . $n;
        }
        if ((int) $k['opgepakt_aantal'] > 0) {
            $r[] = 'Opgepakt door: ' . implode(', ', array_map([self::class, 'naam'], Kern::kern()->aanvragen->klussersVan($id)));
        }
        $tekst = trim((string) $k['omschrijving']);
        return [
            'tekst' => implode("\n", $r) . "\n\n" . ($tekst !== '' ? mb_strimwidth($tekst, 0, 1500, '…') : 'De omschrijving is gewist.'),
            'knoppen' => array_merge([array_merge($open ? [['Sluit klus', "klus_sluitvraag:$id"]] : [], [['Klant bekijken', apply_filters('klusmaat_klantkaart_url', '', $id) ?: admin_url('admin.php?page=klusmaat-klussen')]])], [[['Open klussen', 'klussen']]]),
        ];
    }

    /** Het nieuwe e-mailadres en nummer staan er niet helemaal in: genoeg om te herkennen, de rest staat in het beheer. @return array{tekst:string,knoppen:list<mixed>}|null */
    public static function wijziging(int $id): ?array
    {
        $w = Wijziging::open($id);
        if ($w === null) {
            return null;
        }
        $r = [self::naam($id) . ' wil gegevens wijzigen', ''];
        foreach ($w['velden'] as $veld => $nieuw) {
            $r[] = match ($veld) {
                'naam' => 'Naam wordt: ' . $nieuw,
                'telefoon' => '06-nummer wordt een nummer dat eindigt op ' . substr($nieuw, -3),
                'email' => 'E-mailadres wordt: ' . mb_substr($nieuw, 0, 1) . '…' . strstr($nieuw, '@'),
                'bedrijf', 'kvk' => Wijziging::VELDEN[$veld] . ' wordt: ' . $nieuw,
                default => Wijziging::VELDEN[$veld] . ' verandert',
            };
        }
        $k = $id . '.' . $w['nr'];
        return ['tekst' => implode("\n", $r) . "\n\nTot jij beslist, blijven de oude gegevens staan.", 'knoppen' => [[['Goedkeuren', "wijziging_goed:$k", 'success'], ['Afkeuren', "wijziging_af:$k", 'danger']], [['Bekijk in het beheer', Wijziging::beheerUrl($id)]]]];
    }

    /** @return array{tekst:string,knoppen:list<mixed>}|null */
    public static function klusser(int $id): ?array
    {
        $status = Kern::kern()->klussers->status($id);
        if ($status === null || !get_userdata($id)) {
            return null;
        }
        $namen = static function (string $meta, string $tax) use ($id): string {
            $l = array_filter(array_map(static fn ($t): string => WpCatalogus::naam((int) $t, $tax), (array) get_user_meta($id, $meta, true)));
            return $l === [] ? 'niets gekozen' : mb_strimwidth(implode(', ', $l), 0, 400, '…');
        };
        $labels = ['nieuw' => 'Wacht op goedkeuring', 'goedgekeurd' => 'Goedgekeurd', 'afgekeurd' => 'Afgekeurd', 'geblokkeerd' => 'Geblokkeerd'];
        $k = $status === 'nieuw' ? [[['Goedkeuren', "klusser_goedvraag:$id", 'success'], ['Afkeuren', "klusser_afvraag:$id", 'danger']]] : [];
        $k[] = [['Bekijk in het beheer', admin_url('admin.php?page=klusmaat-klussers&klusser=' . $id)], ['Wachtende klussers', 'klussers']];
        $b = Bedrijf::van($id);
        $a = Bedrijf::antwoorden($id);
        $ja = static fn (string $x): string => ['ja' => 'ja', 'nee' => 'nee'][$a[$x] ?? ''] ?? 'niet ingevuld';
        $over = ($b['kvk'] !== '' ? "\n\nBedrijf: " . $b['bedrijf'] . "\nKVK: " . $b['kvk'] : "\n\nBedrijf en KVK: niet ingevuld") . (Bedrijf::zelfdeKvk($id, $b['kvk']) !== [] ? "\nLet op: dit KVK-nummer hoort ook bij een andere klusser." : '') . "\nVerzekerd: " . $ja('verzekerd') . "\nCO-certificaat: " . $ja('co');
        return ['tekst' => self::naam($id) . "\n" . ($labels[$status] ?? $status) . $over . "\n\nWerkt in: " . $namen('klusmaat_plaatsen', WpCatalogus::PLAATS) . "\nDoet: " . $namen('klusmaat_soorten', WpCatalogus::KLUSTYPE), 'knoppen' => $k];
    }
}
