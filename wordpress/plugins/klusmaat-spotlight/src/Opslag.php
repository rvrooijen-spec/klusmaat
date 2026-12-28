<?php
declare(strict_types=1);

namespace Klusmaat\Spotlight;

/** Een plek: klusser, vak, plaats en periode. De prijs wordt vastgelegd op het moment van aanvragen. */
final class Opslag
{
    public static function tabel(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_spotlight';
    }

    public static function bijwerken(): void
    {
        global $wpdb;
        if (get_option('klusmaat_spotlight_db') === '1') {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::tabel() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  klusser_id bigint(20) unsigned NOT NULL,
  soort_id bigint(20) unsigned NOT NULL,
  plaats_id bigint(20) unsigned NOT NULL,
  status varchar(12) NOT NULL,
  dagen smallint(5) unsigned NOT NULL,
  prijs int(10) unsigned NOT NULL,
  betaald tinyint(1) NOT NULL DEFAULT 0,
  van date DEFAULT NULL,
  tot date DEFAULT NULL,
  klikken int(10) unsigned NOT NULL DEFAULT 0,
  herinnerd tinyint(1) NOT NULL DEFAULT 0,
  aangemaakt_op datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY pagina (soort_id,plaats_id,status),
  KEY klusser_id (klusser_id)
) {$wpdb->get_charset_collate()};");
        update_option('klusmaat_spotlight_db', '1', true);
    }

    public static function vandaag(int $plus = 0): string
    {
        return (string) wp_date('Y-m-d', time() + $plus * DAY_IN_SECONDS);
    }

    /** @return array<string,mixed>|null */
    public static function een(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE id = %d', $id), ARRAY_A) ?: null;
    }

    /** @return list<array<string,mixed>> */
    public static function lijst(string $status = '', int $klusser = 0): array
    {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE (%s = %s OR status = %s) AND (%d = 0 OR klusser_id = %d) ORDER BY id DESC LIMIT 200', $status, '', $status, $klusser, $klusser), ARRAY_A);
    }

    /** Wat vandaag op deze pagina loopt, wie het eerst kwam bovenaan. @return list<array<string,mixed>> */
    public static function actief(int $soort, int $plaats): array
    {
        global $wpdb;
        $v = self::vandaag();
        return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::tabel() . " WHERE soort_id = %d AND plaats_id = %d AND status = 'actief' AND van <= %s AND tot >= %s ORDER BY van, id", $soort, $plaats, $v, $v), ARRAY_A);
    }

    /** Hoeveel plekken zijn in deze periode al bezet? */
    public static function bezet(int $soort, int $plaats, string $van, string $tot): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::tabel() . " WHERE soort_id = %d AND plaats_id = %d AND status = 'actief' AND van <= %s AND tot >= %s", $soort, $plaats, $tot, $van));
    }

    /** @param array<string,mixed> $w */
    public static function nieuw(array $w): int
    {
        global $wpdb;
        return $wpdb->insert(self::tabel(), $w + ['aangemaakt_op' => gmdate('Y-m-d H:i:s')]) ? (int) $wpdb->insert_id : 0;
    }

    /** @param array<string,mixed> $w */
    public static function zet(int $id, array $w): bool
    {
        global $wpdb;
        return $wpdb->update(self::tabel(), $w, ['id' => $id]) !== false;
    }

    public static function klik(int $id): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE ' . self::tabel() . ' SET klikken = klikken + 1 WHERE id = %d', $id));
    }

    public static function wisKlusser(int $uid): void
    {
        global $wpdb;
        $wpdb->delete(self::tabel(), ['klusser_id' => $uid]);
    }
}
