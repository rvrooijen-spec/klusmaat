<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

/** Eén gesprek per klus en klusser. Het ontstaat bij het eerste bericht. */
final class Opslag
{
    private const VERSIE = '1';

    public static function tabel(string $t = 'gesprekken'): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_' . $t;
    }

    public static function bijwerken(): void
    {
        global $wpdb;
        if (get_option('klusmaat_gesprekken_db') === self::VERSIE) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::tabel() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  aanvraag_id bigint(20) unsigned NOT NULL,
  klusser_id bigint(20) unsigned NOT NULL,
  aangemaakt_op datetime NOT NULL,
  klant_las bigint(20) unsigned NOT NULL DEFAULT 0,
  klusser_las bigint(20) unsigned NOT NULL DEFAULT 0,
  klant_gemaild bigint(20) unsigned NOT NULL DEFAULT 0,
  klusser_gemaild bigint(20) unsigned NOT NULL DEFAULT 0,
  gestopt_op datetime DEFAULT NULL,
  gemeld_op datetime DEFAULT NULL,
  gemeld_door varchar(10) NOT NULL DEFAULT '',
  gemeld_reden text NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY klus_klusser (aanvraag_id,klusser_id),
  KEY klusser_id (klusser_id)
) $c;");
        dbDelta('CREATE TABLE ' . self::tabel('gesprek_berichten') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  gesprek_id bigint(20) unsigned NOT NULL,
  van varchar(10) NOT NULL,
  tekst text NOT NULL,
  aangemaakt_op datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY gesprek_id (gesprek_id,id)
) $c;");
        update_option('klusmaat_gesprekken_db', self::VERSIE, true);
    }

    /** @return array<string,mixed>|null */
    public static function van(int $klus, int $klusser): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE aanvraag_id = %d AND klusser_id = %d', $klus, $klusser), ARRAY_A) ?: null;
    }

    /** @return array<string,mixed>|null */
    public static function opId(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE id = %d', $id), ARRAY_A) ?: null;
    }

    /** Haalt het gesprek op en maakt het zo nodig. Twee tegelijk geeft toch één gesprek. */
    public static function maak(int $klus, int $klusser): ?array
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . self::tabel() . " (aanvraag_id, klusser_id, aangemaakt_op, gemeld_reden) VALUES (%d, %d, %s, '')", $klus, $klusser, gmdate('Y-m-d H:i:s')));
        return self::van($klus, $klusser);
    }

    public static function schrijf(int $gesprek, string $van, string $tekst): int
    {
        global $wpdb;
        $ok = $wpdb->insert(self::tabel('gesprek_berichten'), ['gesprek_id' => $gesprek, 'van' => $van, 'tekst' => $tekst, 'aangemaakt_op' => gmdate('Y-m-d H:i:s')]);
        return $ok ? (int) $wpdb->insert_id : 0;
    }

    /** De laatste 200 berichten, of alles na een nummer. @return list<array<string,mixed>> */
    public static function berichten(int $gesprek, int $na = 0): array
    {
        global $wpdb;
        return array_reverse((array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::tabel('gesprek_berichten') . ' WHERE gesprek_id = %d AND id > %d ORDER BY id DESC LIMIT 200', $gesprek, $na), ARRAY_A));
    }

    /** Onthoudt tot waar iemand las. Schuift alleen vooruit en nooit voorbij het laatste bericht. */
    public static function gelezen(int $gesprek, string $kant, int $tot): void
    {
        global $wpdb;
        $k = $kant === 'klant' ? 'klant_las' : 'klusser_las';
        $wpdb->query($wpdb->prepare('UPDATE ' . self::tabel() . " SET $k = %d WHERE id = %d AND $k < %d", $tot, $gesprek, $tot));
    }

    /** Het nieuwste bericht dat deze kant nog niet zag, of 0. */
    public static function nieuwste(array $g, string $kant): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM ' . self::tabel('gesprek_berichten') . ' WHERE gesprek_id = %d AND van <> %s AND id > %d', $g['id'], $kant, $g[$kant . '_las']));
    }

    public static function aantalNieuw(?array $g, string $kant): int
    {
        global $wpdb;
        return $g === null ? 0 : (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::tabel('gesprek_berichten') . ' WHERE gesprek_id = %d AND van <> %s AND id > %d', $g['id'], $kant, $g[$kant . '_las']));
    }

    /** Gesprekken van deze klusser met ongelezen berichten. @return list<array<string,mixed>> */
    public static function ongelezenVan(int $klusser): array
    {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare('SELECT g.aanvraag_id, COUNT(*) n FROM ' . self::tabel() . ' g JOIN ' . self::tabel('gesprek_berichten') . " b ON b.gesprek_id = g.id AND b.van = 'klant' AND b.id > g.klusser_las WHERE g.klusser_id = %d GROUP BY g.id, g.aanvraag_id ORDER BY MAX(b.id) DESC", $klusser), ARRAY_A);
    }

    /** @param array<string,mixed> $w */
    public static function zet(int $gesprek, array $w): bool
    {
        global $wpdb;
        return $wpdb->update(self::tabel(), $w, ['id' => $gesprek]) !== false;
    }

    /** Overzicht zonder inhoud. @return list<array<string,mixed>> */
    public static function lijst(int $n = 100): array
    {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare('SELECT g.*, COUNT(b.id) aantal, MAX(b.aangemaakt_op) laatste FROM ' . self::tabel() . ' g LEFT JOIN ' . self::tabel('gesprek_berichten') . ' b ON b.gesprek_id = g.id GROUP BY g.id ORDER BY (g.gemeld_op IS NOT NULL) DESC, MAX(b.id) DESC LIMIT %d', $n), ARRAY_A);
    }

    private static function wis(string $waar): void
    {
        global $wpdb;
        // phpcs:disable WordPress.DB.PreparedSQL -- $waar bestaat uit vaste tekst en gehele getallen
        $wpdb->query('DELETE b FROM ' . self::tabel('gesprek_berichten') . ' b JOIN ' . self::tabel() . " g ON g.id = b.gesprek_id WHERE $waar");
        $wpdb->query('DELETE g FROM ' . self::tabel() . " g WHERE $waar");
        // phpcs:enable
    }

    /** @param list<int> $klussen */
    public static function wisKlussen(array $klussen): void
    {
        $ids = implode(',', array_filter(array_map('intval', $klussen)));
        if ($ids !== '') {
            self::wis("g.aanvraag_id IN ($ids)");
        }
    }

    public static function wisKlusser(int $uid): void
    {
        self::wis('g.klusser_id = ' . $uid);
    }

    /** Zijn de klantgegevens na de bewaartermijn gewist, dan gaan de berichten mee. */
    public static function opruimen(): void
    {
        self::wis('g.aanvraag_id IN (SELECT id FROM ' . self::tabel('aanvragen') . ' WHERE geanonimiseerd_op IS NOT NULL)');
    }
}
