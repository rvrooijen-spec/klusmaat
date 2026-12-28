<?php
declare(strict_types=1);

namespace Klusmaat\Spotlight;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;
use Klusmaat\Profiel\Gegevens;
use Klusmaat\Profiel\Pagina as Profiel;

/** De regels: wie mag een plek huren, waar, en wat gebeurt er bij aan- en uitzetten. */
final class Plekken
{
    /** Waarom deze klusser geen plek kan huren, of ''. */
    public static function bezwaar(int $uid): string
    {
        if (!Gegevens::openbaar($uid)) {
            return 'Zet eerst je bedrijfsprofiel op de site. Je plek verwijst daarnaartoe.';
        }
        $i = Instellingen::alle();
        if (class_exists(\Klusmaat\Beoordelingen\Opslag::class)) {
            $g = \Klusmaat\Beoordelingen\Opslag::gemiddelde($uid);
            if ($g['aantal'] > 0 && $g['gemiddeld'] < $i['min_cijfer']) {
                return 'Een plek is er alleen voor klussers met gemiddeld minstens een ' . number_format($i['min_cijfer'], 1, ',', '') . '. Geld koopt bij ons geen goede naam.';
            }
        }
        return '';
    }

    public static function titel(int $soort, int $plaats): string
    {
        return WpCatalogus::naam($soort, WpCatalogus::KLUSTYPE) . ' in ' . WpCatalogus::naam($plaats, WpCatalogus::PLAATS);
    }

    /**
     * Pagina's waar deze klusser nu een plek kan huren. Alleen als er genoeg klussers staan:
     * bij twee namen onder elkaar betaal je voor niets.
     *
     * @return array<string,string> "vak-plaats" => naam
     */
    public static function keuze(int $uid): array
    {
        $i = Instellingen::alle();
        $eigen = array_map('intval', (array) (get_user_meta($uid, 'klusmaat_soorten', true) ?: []));
        $loopt = [];
        foreach (Opslag::lijst('', $uid) as $r) {
            if ($r['status'] === 'aangevraagd' || ($r['status'] === 'actief' && $r['tot'] >= Opslag::vandaag())) {
                $loopt[$r['soort_id'] . '-' . $r['plaats_id']] = true;
            }
        }
        $uit = [];
        foreach (WpCatalogus::soorten() as $s) {
            foreach (in_array($s->term_id, $eigen, true) ? Gegevens::plaatsen($uid) : [] as $p) {
                $k = $s->term_id . '-' . $p->term_id;
                if (!isset($loopt[$k]) && count(Profiel::klussersVoor($s->term_id, $p->term_id)) >= $i['min_klussers'] && self::vrij($s->term_id, $p->term_id, $i['dagen'])) {
                    $uit[$k] = $s->name . ' in ' . $p->name;
                }
            }
        }
        return $uit;
    }

    public static function vrij(int $soort, int $plaats, int $dagen): bool
    {
        return Opslag::bezet($soort, $plaats, Opslag::vandaag(), Opslag::vandaag($dagen - 1)) < Instellingen::alle()['plekken'];
    }

    public static function vraagAan(int $uid, string $keuze): string
    {
        $i = Instellingen::alle();
        if (!$i['aan'] || Kern::kern()->klussers->status($uid) !== 'goedgekeurd' || ($b = self::bezwaar($uid)) !== '') {
            return $b ?? 'Dit kan nu niet.';
        }
        if (!isset(self::keuze($uid)[$keuze])) {
            return 'Deze plek is net bezet of hoort niet bij jouw vakken en plaatsen. Kies een andere.';
        }
        [$s, $p] = array_map('intval', explode('-', $keuze));
        $id = Opslag::nieuw(['klusser_id' => $uid, 'soort_id' => $s, 'plaats_id' => $p, 'status' => 'aangevraagd', 'dagen' => $i['dagen'], 'prijs' => (int) $i['prijs']]);
        if ($id === 0) {
            return 'Aanvragen lukte niet. Probeer het opnieuw.';
        }
        Kern::kern()->logboek->schrijf('klusser', $uid, 'spotlight_aangevraagd', 'spotlight', $id);
        $k = Beheer::kaart($id);
        apply_filters('klusmaat_beheer_bericht', false, "Spotlight aangevraagd\n\n" . $k['tekst'], ['vak' => 'opdrachten', 'knoppen' => $k['knoppen']]);
        return '';
    }

    /** Zet een aanvraag aan, vanaf vandaag. Geeft een fout terug of ''. */
    public static function zetAan(int $id, int $beheerder): string
    {
        $r = Opslag::een($id);
        if ($r === null || $r['status'] !== 'aangevraagd') {
            return 'Hierover is al besloten.';
        }
        if (!self::vrij((int) $r['soort_id'], (int) $r['plaats_id'], (int) $r['dagen'])) {
            return 'Er is op deze pagina geen plek vrij in deze periode.';
        }
        Opslag::zet($id, ['status' => 'actief', 'van' => Opslag::vandaag(), 'tot' => Opslag::vandaag((int) $r['dagen'] - 1)]);
        self::klaar($id, 'spotlight_aan', $beheerder, 'klusser_spotlight_aan');
        return '';
    }

    public static function wijsAf(int $id, int $beheerder): string
    {
        $r = Opslag::een($id);
        if ($r === null || $r['status'] !== 'aangevraagd') {
            return 'Hierover is al besloten.';
        }
        Opslag::zet($id, ['status' => 'afgewezen']);
        self::klaar($id, 'spotlight_afgewezen', $beheerder, 'klusser_spotlight_afgewezen');
        return '';
    }

    public static function stop(int $id, int $beheerder): void
    {
        $r = Opslag::een($id);
        if ($r !== null && $r['status'] === 'actief') {
            Opslag::zet($id, ['status' => 'gestopt']);
            self::klaar($id, 'spotlight_gestopt', $beheerder, '');
        }
    }

    public static function klaar(int $id, string $actie, int $beheerder, string $mail): void
    {
        Kern::kern()->logboek->schrijf('beheerder', $beheerder, $actie, 'spotlight', $id);
        do_action('litespeed_purge_all'); // de openbare pagina's veranderen
        if ($mail !== '') {
            self::mail($id, $mail);
        }
    }

    public static function mail(int $id, string $type): void
    {
        $r = Opslag::een($id);
        $u = $r ? get_userdata((int) $r['klusser_id']) : false;
        if ($u) {
            do_action('klusmaat_mail_stuur', $type, $u->user_email, ['naam' => $u->display_name, 'pagina' => self::titel((int) $r['soort_id'], (int) $r['plaats_id']), 'tot' => self::dag((string) $r['tot']), 'klikken' => (int) $r['klikken'], '_knop' => ['Naar Mijn klussen', Kern::url('dashboard')]]);
        }
    }

    public static function dag(string $datum): string
    {
        return $datum === '' ? '' : explode(',', \Klusmaat\Core\Wp\Weergave::tijdstip((int) strtotime($datum . ' 12:00 UTC')))[0];
    }

    /** Dagelijks: drie dagen voor het einde een bericht. Verlengen gebeurt nooit vanzelf. */
    public static function dagelijks(): void
    {
        foreach (Opslag::lijst('actief') as $r) {
            if (!$r['herinnerd'] && $r['tot'] >= Opslag::vandaag() && $r['tot'] <= Opslag::vandaag(3) && (int) $r['dagen'] > 3) {
                Opslag::zet((int) $r['id'], ['herinnerd' => 1]);
                self::mail((int) $r['id'], 'klusser_spotlight_eindigt');
            }
        }
    }
}
