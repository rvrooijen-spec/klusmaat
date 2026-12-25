<?php
declare(strict_types=1);

namespace Klusmaat\Klantkaart;

/** Per klus: de versie van de link en de eigen notitie. */
final class Opslag
{
    private const VERSIE = '1';

    public static function tabel(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_klantkaart';
    }

    public static function bijwerken(): void
    {
        global $wpdb;
        if (get_option('klusmaat_klantkaart_db') === self::VERSIE) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::tabel() . " (
  aanvraag_id bigint(20) unsigned NOT NULL,
  versie int(10) unsigned NOT NULL DEFAULT 1,
  notitie text NOT NULL,
  notitie_op datetime DEFAULT NULL,
  PRIMARY KEY  (aanvraag_id)
) {$wpdb->get_charset_collate()};");
        update_option('klusmaat_klantkaart_db', self::VERSIE, true);
    }

    /** @return array<string,mixed>|null */
    private static function rij(int $klus): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::tabel() . ' WHERE aanvraag_id = %d', $klus), ARRAY_A) ?: null;
    }

    public static function versie(int $klus): int
    {
        return (int) (self::rij($klus)['versie'] ?? 1);
    }

    /** @return array{0:string,1:string} tekst en moment (UTC) */
    public static function notitie(int $klus): array
    {
        $r = self::rij($klus);
        return [(string) ($r['notitie'] ?? ''), (string) ($r['notitie_op'] ?? '')];
    }

    public static function bewaarNotitie(int $klus, string $tekst): bool
    {
        global $wpdb;
        return $wpdb->query($wpdb->prepare('INSERT INTO ' . self::tabel() . ' (aanvraag_id, versie, notitie, notitie_op) VALUES (%d, 1, %s, %s) ON DUPLICATE KEY UPDATE notitie = VALUES(notitie), notitie_op = VALUES(notitie_op)', $klus, $tekst, gmdate('Y-m-d H:i:s'))) !== false;
    }

    public static function trekIn(int $klus): bool
    {
        global $wpdb;
        return $wpdb->query($wpdb->prepare('INSERT INTO ' . self::tabel() . " (aanvraag_id, versie, notitie) VALUES (%d, 2, '') ON DUPLICATE KEY UPDATE versie = versie + 1", $klus)) !== false;
    }

    /** De rij blijft staan zodat oude links ongeldig blijven. @param list<int> $klussen */
    public static function wisNotities(array $klussen): void
    {
        global $wpdb;
        foreach ($klussen as $k) {
            $wpdb->update(self::tabel(), ['notitie' => '', 'notitie_op' => null], ['aanvraag_id' => (int) $k]);
        }
    }

    /** Zijn de klantgegevens na de bewaartermijn gewist, dan gaat de notitie mee. */
    public static function opruimen(): void
    {
        global $wpdb;
        $wpdb->query('UPDATE ' . self::tabel() . " n JOIN {$wpdb->prefix}klusmaat_aanvragen a ON a.id = n.aanvraag_id SET n.notitie = '', n.notitie_op = NULL WHERE a.geanonimiseerd_op IS NOT NULL AND n.notitie <> ''");
    }
}
