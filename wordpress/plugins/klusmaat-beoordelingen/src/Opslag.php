<?php
declare(strict_types=1);

namespace Klusmaat\Beoordelingen;

use Klusmaat\Core\Wp\Plugin as Kern;

/** Beoordelingen en de losse links waarmee een klant via de mail kan beoordelen. */
final class Opslag
{
    public const STATUS = ['nieuw' => 'Nieuw', 'zichtbaar' => 'Gelezen, mag openbaar', 'verborgen' => 'Telt niet mee'];
    public const LAAG = 'klusmaat_beoordeling_laag';
    private const VRIJ = 'klusmaat_beoordeling_vrij';
    private const LINK_DAGEN = 60;

    public static function tabel(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_beoordelingen';
    }

    private static function links(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_beoordeel_links';
    }

    public static function maakTabellen(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::tabel() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  aanvraag_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  cijfer tinyint(3) unsigned NOT NULL,
  tekst text NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'nieuw',
  reden varchar(12) NOT NULL DEFAULT '',
  aangemaakt_op datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY klus_klusser (aanvraag_id,user_id),
  KEY user_id (user_id)
) {$c};");
        dbDelta('CREATE TABLE ' . self::links() . " (
  aanvraag_id bigint(20) unsigned NOT NULL,
  token_hash char(64) NOT NULL,
  verloopt_op datetime NOT NULL,
  PRIMARY KEY  (token_hash),
  KEY aanvraag_id (aanvraag_id)
) {$c};");
    }

    /** Klussers van deze klus die nog geen beoordeling hebben. @return list<int> */
    public static function open(int $aanvraagId): array
    {
        global $wpdb;
        $al = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT user_id FROM ' . self::tabel() . ' WHERE aanvraag_id = %d', $aanvraagId)));
        return array_values(array_diff(Kern::kern()->aanvragen->teBeoordelen($aanvraagId), $al));
    }

    public static function aantalVan(int $aanvraagId): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::tabel() . ' WHERE aanvraag_id = %d', $aanvraagId));
    }

    /** De unieke sleutel in de database voorkomt een dubbele beoordeling, ook bij twee keer klikken. */
    public static function voegToe(int $aanvraagId, int $uid, int $cijfer, string $tekst): bool
    {
        global $wpdb;
        $oud = $wpdb->suppress_errors(true);
        $ok = $wpdb->insert(self::tabel(), ['aanvraag_id' => $aanvraagId, 'user_id' => $uid, 'cijfer' => $cijfer, 'tekst' => $tekst, 'status' => 'nieuw', 'aangemaakt_op' => gmdate('Y-m-d H:i:s')]);
        $wpdb->suppress_errors($oud);
        if ($ok) {
            Kern::kern()->logboek->schrijf('klant', 0, 'beoordeling_gegeven', 'klusser', $uid, ['klus' => $aanvraagId, 'cijfer' => $cijfer]);
            self::toets($uid, true);
            do_action('klusmaat_beoordeling_gegeven', $aanvraagId, $uid, $cijfer);
        }
        return (bool) $ok;
    }

    /** Waarom een beoordeling niet meetelt. Een laag cijfer is geen reden. */
    public const REDENEN = ['nep' => 'De klant heeft de klus niet echt gehad', 'verkeerd' => 'Gaat over een andere klusser', 'taal' => 'Beledigend, discriminerend of bedreigend', 'prive' => 'Er staan privégegevens in', 'verzoek' => 'De klant vroeg er zelf om'];

    /** Cijfer en tekst staan vast zodra de klant ze verstuurt. Alleen of een beoordeling meetelt kan veranderen, en niet meetellen kan alleen met een reden. */
    public static function zetStatus(int $id, string $status, string $reden, int $beheerder): bool
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE id = %d', $id), ARRAY_A);
        if (!$r || !isset(self::STATUS[$status]) || ($status === 'verborgen' && !isset(self::REDENEN[$reden]))) {
            return false;
        }
        $reden = $status === 'verborgen' ? $reden : '';
        $wpdb->update(self::tabel(), ['status' => $status, 'reden' => $reden], ['id' => $id]);
        Kern::kern()->logboek->schrijf('beheerder', $beheerder, 'beoordeling_gewijzigd', 'klusser', (int) $r['user_id'], array_filter(['klus' => (int) $r['aanvraag_id'], 'cijfer' => (int) $r['cijfer'], 'status' => $status, 'waarom' => $reden]));
        self::toets((int) $r['user_id']);
        return true;
    }

    /** @return array{gemiddeld:float,aantal:int} */
    public static function gemiddelde(int $uid): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT AVG(cijfer) g, COUNT(*) n FROM ' . self::tabel() . " WHERE user_id = %d AND status <> 'verborgen'", $uid), ARRAY_A);
        return ['gemiddeld' => round((float) ($r['g'] ?? 0), 2), 'aantal' => (int) ($r['n'] ?? 0)];
    }

    /** @return list<array<string,mixed>> */
    public static function lijst(int $uid = 0, string $status = '', int $limiet = 50): array
    {
        global $wpdb;
        $waar = ['1=1'];
        $p = [];
        if ($uid > 0) {
            $waar[] = 'b.user_id = %d';
            $p[] = $uid;
        }
        if ($status !== '') {
            $waar[] = 'b.status = %s';
            $p[] = $status;
        }
        $p[] = $limiet;
        return $wpdb->get_results($wpdb->prepare('SELECT b.*, a.klustype_id, a.plaats_id, a.naam klant FROM ' . self::tabel() . " b LEFT JOIN {$wpdb->prefix}klusmaat_aanvragen a ON a.id = b.aanvraag_id WHERE " . implode(' AND ', $waar) . ' ORDER BY b.id DESC LIMIT %d', $p), ARRAY_A) ?: [];
    }

    /**
     * Onder de drempel? Dan "In beoordeling", met bericht aan beheer en klusser. Laat de beheerder hem weer toe,
     * dan blijft dat zo tot er een nieuwe beoordeling komt waarmee hij nog steeds onder de drempel zit.
     */
    public static function toets(int $uid, bool $nieuweBeoordeling = false): void
    {
        $i = Instellingen::alle();
        $g = self::gemiddelde($uid);
        $laag = $g['aantal'] >= $i['min_drempel'] && $g['gemiddeld'] < $i['drempel'];
        $was = (bool) get_user_meta($uid, self::LAAG, true);
        if (!$laag) {
            if ($was) {
                delete_user_meta($uid, self::LAAG);
                delete_user_meta($uid, self::VRIJ);
                do_action('klusmaat_klusser_pauze_gewijzigd');
            }
            return;
        }
        if ($was && !($nieuweBeoordeling && get_user_meta($uid, self::VRIJ, true))) {
            return;
        }
        update_user_meta($uid, self::LAAG, time());
        delete_user_meta($uid, self::VRIJ);
        do_action('klusmaat_klusser_pauze_gewijzigd');
        Kern::kern()->logboek->schrijf('systeem', 0, 'klusser_onder_drempel', 'klusser', $uid, ['gemiddeld' => $g['gemiddeld'], 'aantal' => $g['aantal']]);
        $u = get_userdata($uid);
        if ($u) {
            $ctx = ['naam' => $u->display_name, 'cijfer' => Instellingen::tekst($g['gemiddeld']), 'aantal' => $g['aantal']];
            do_action('klusmaat_mail_stuur', 'klusser_drempel', $u->user_email, $ctx + ['_knop' => ['Bekijk je beoordelingen', Kern::url('dashboard')], '_slot' => $i['pauze'] ? ['Tot die tijd zie je geen nieuwe klussen. Klussen die je al hebt opgepakt, kun je gewoon afmaken.'] : []]);
            $naar = class_exists(\Klusmaat\Mail\Instellingen::class) ? (string) \Klusmaat\Mail\Instellingen::alle()['beheer_email'] : (string) get_option('admin_email');
            do_action('klusmaat_mail_stuur', 'beheer_drempel', $naar, $ctx + ['_knop' => ['Naar de klusser', admin_url('admin.php?page=klusmaat-klussers&klusser=' . $uid)], '_slot' => $i['pauze'] ? ['De klusser krijgt geen nieuwe klussen tot jij hem weer toelaat.'] : []]);
        }
    }

    /** Staat de klusser op "In beoordeling", dus zonder nieuwe klussen? */
    public static function opPauze(int $uid): bool
    {
        return Instellingen::alle()['pauze'] && get_user_meta($uid, self::LAAG, true) && !get_user_meta($uid, self::VRIJ, true);
    }

    public static function laatToe(int $uid, int $beheerder): void
    {
        update_user_meta($uid, self::VRIJ, time());
        do_action('klusmaat_klusser_pauze_gewijzigd');
        Kern::kern()->logboek->schrijf('beheerder', $beheerder, 'klusser_weer_toegelaten', 'klusser', $uid);
    }

    /** Na een andere drempel of schaal: iedereen opnieuw bekijken. */
    public static function toetsAlles(): void
    {
        global $wpdb;
        foreach ($wpdb->get_col('SELECT DISTINCT user_id FROM ' . self::tabel()) as $uid) {
            self::toets((int) $uid);
        }
    }

    // Links voor in de mail. Net als de klantlink bestaat hier alleen een hash van.

    public static function maakLink(int $aanvraagId): string
    {
        global $wpdb;
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::links() . ' WHERE verloopt_op < %s', gmdate('Y-m-d H:i:s')));
        // Een link per mail: na de herinnering werkt de link uit de eerste mail ook nog.
        $wpdb->insert(self::links(), ['aanvraag_id' => $aanvraagId, 'token_hash' => hash('sha256', $token), 'verloopt_op' => gmdate('Y-m-d H:i:s', time() + self::LINK_DAGEN * DAY_IN_SECONDS)]);
        return $token;
    }

    public static function klusBijLink(string $token): int
    {
        global $wpdb;
        return $token === '' ? 0 : (int) $wpdb->get_var($wpdb->prepare('SELECT aanvraag_id FROM ' . self::links() . ' WHERE token_hash = %s AND verloopt_op > %s', hash('sha256', $token), gmdate('Y-m-d H:i:s')));
    }

    /** Verzoek om verwijdering van een klant: het cijfer blijft, de woorden en de link gaan weg. @param list<int> $ids */
    public static function wisTeksten(array $ids): void
    {
        global $wpdb;
        foreach ($ids as $id) {
            $wpdb->update(self::tabel(), ['tekst' => ''], ['aanvraag_id' => (int) $id]);
            $wpdb->delete(self::links(), ['aanvraag_id' => (int) $id]);
        }
    }
}
