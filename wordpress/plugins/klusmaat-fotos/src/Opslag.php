<?php
declare(strict_types=1);

namespace Klusmaat\Fotos;

use Klusmaat\Core\Wp\Beeld;

/** Welke foto bij welke klus hoort. Zolang de werkbon niet is verstuurd, is een foto een concept (aanvraag_id 0). */
final class Opslag
{
    private const VERSIE = '1';

    public static function tabel(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_fotos';
    }

    public static function map(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/klusmaat-fotos';
    }

    public static function bijwerken(): void
    {
        if (get_option('klusmaat_fotos_db') === self::VERSIE) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::tabel() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  aanvraag_id bigint(20) unsigned NOT NULL DEFAULT 0,
  bestand char(52) NOT NULL,
  aangemaakt_op datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY bestand (bestand),
  KEY aanvraag_id (aanvraag_id)
) " . $wpdb->get_charset_collate() . ';');
        update_option('klusmaat_fotos_db', self::VERSIE, true);
    }

    public static function concept(string $bestand): void
    {
        global $wpdb;
        $wpdb->insert(self::tabel(), ['aanvraag_id' => 0, 'bestand' => $bestand, 'aangemaakt_op' => gmdate('Y-m-d H:i:s')]);
    }

    /** Alleen bestaande concepten blijven over: niemand kan de foto van een andere klus aan de zijne hangen. @param list<string> $namen @return list<string> */
    public static function concepten(array $namen): array
    {
        global $wpdb;
        $namen = array_values(array_unique(array_filter($namen, [Beeld::class, 'geldigeNaam'])));
        if ($namen === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($namen), '%s'));
        return array_map('strval', $wpdb->get_col($wpdb->prepare('SELECT bestand FROM ' . self::tabel() . " WHERE aanvraag_id = 0 AND bestand IN ({$ph}) ORDER BY id", $namen)));
    }

    /** @param list<string> $namen */
    public static function koppel(array $namen, int $aanvraagId): void
    {
        global $wpdb;
        foreach ($namen as $n) {
            $wpdb->update(self::tabel(), ['aanvraag_id' => $aanvraagId], ['bestand' => $n, 'aanvraag_id' => 0]);
        }
    }

    /** @return list<array{id:string,bestand:string}> */
    public static function van(int $aanvraagId): array
    {
        global $wpdb;
        return $aanvraagId > 0 ? $wpdb->get_results($wpdb->prepare('SELECT id, bestand FROM ' . self::tabel() . ' WHERE aanvraag_id = %d ORDER BY id', $aanvraagId), ARRAY_A) : [];
    }

    /** @return array{aanvraag_id:string,bestand:string}|null */
    public static function een(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT aanvraag_id, bestand FROM ' . self::tabel() . ' WHERE id = %d AND aanvraag_id > 0', $id), ARRAY_A);
    }

    /** @param list<string> $namen */
    public static function wisNamen(array $namen): void
    {
        global $wpdb;
        foreach ($namen as $n) {
            Beeld::wis(self::map(), $n);
            $wpdb->delete(self::tabel(), ['bestand' => $n]);
        }
    }

    public static function wisVan(int $aanvraagId): void
    {
        self::wisNamen(array_column(self::van($aanvraagId), 'bestand'));
    }

    /** Dagelijks: vergeten concepten (na een dag) en foto's van klussen die al een tijd dicht zijn. */
    public static function opruimen(int $dagen): void
    {
        global $wpdb;
        $namen = $wpdb->get_col($wpdb->prepare('SELECT bestand FROM ' . self::tabel() . ' WHERE aanvraag_id = 0 AND aangemaakt_op < %s', gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)));
        $oud = $wpdb->get_col($wpdb->prepare('SELECT f.bestand FROM ' . self::tabel() . " f JOIN {$wpdb->prefix}klusmaat_aanvragen a ON a.id = f.aanvraag_id WHERE a.geanonimiseerd_op IS NOT NULL OR (a.status = 'gesloten' AND a.gesloten_op < %s)", gmdate('Y-m-d H:i:s', time() - $dagen * DAY_IN_SECONDS)));
        self::wisNamen(array_merge($namen, $oud));
    }
}
