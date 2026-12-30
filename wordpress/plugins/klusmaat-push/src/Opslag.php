<?php
declare(strict_types=1);

namespace Klusmaat\Push;

/** Welke telefoons en computers meldingen willen, en welke berichten er voor hen klaarstaan. */
final class Opslag
{
    private const VERSIE = '1';
    private const MAX_PER_KLUSSER = 5;

    public static function tabel(string $t = 'push'): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_' . $t;
    }

    public static function bijwerken(): void
    {
        global $wpdb;
        if (get_option('klusmaat_push_db') === self::VERSIE) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::tabel() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  adres text NOT NULL,
  adres_hash char(64) NOT NULL,
  aangemaakt_op datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY adres_hash (adres_hash),
  KEY user_id (user_id)
) $c;");
        dbDelta('CREATE TABLE ' . self::tabel('push_berichten') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  push_id bigint(20) unsigned NOT NULL,
  titel varchar(120) NOT NULL,
  tekst varchar(250) NOT NULL,
  url varchar(300) NOT NULL,
  aangemaakt_op datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY push_id (push_id)
) $c;");
        update_option('klusmaat_push_db', self::VERSIE, true);
    }

    /**
     * Alleen de meldingsdiensten van de browsers zelf. Anders kan iemand de site naar elk adres laten bellen.
     */
    public static function geldig(string $adres): bool
    {
        $u = wp_parse_url($adres);
        $host = strtolower((string) ($u['host'] ?? ''));
        $goed = ($u['scheme'] ?? '') === 'https' && !isset($u['port']) && !isset($u['user']) && preg_match('/(^|\.)(fcm\.googleapis\.com|push\.apple\.com|push\.services\.mozilla\.com|notify\.windows\.com)$/', $host) === 1;
        return strlen($adres) <= 1000 && (bool) apply_filters('klusmaat_push_adres_geldig', $goed, $adres);
    }

    public static function bewaar(int $uid, string $adres): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('INSERT INTO ' . self::tabel() . ' (user_id, adres, adres_hash, aangemaakt_op) VALUES (%d, %s, %s, %s) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)', $uid, $adres, hash('sha256', $adres), gmdate('Y-m-d H:i:s')));
        // Een oude telefoon blijft anders eeuwig staan.
        $ids = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . self::tabel() . ' WHERE user_id = %d ORDER BY id DESC LIMIT 50 OFFSET %d', $uid, self::MAX_PER_KLUSSER));
        self::wis(array_map('intval', $ids));
    }

    /** @param list<int> $ids */
    public static function wis(array $ids): void
    {
        global $wpdb;
        foreach ($ids as $id) {
            $wpdb->delete(self::tabel(), ['id' => $id]);
            $wpdb->delete(self::tabel('push_berichten'), ['push_id' => $id]);
        }
    }

    public static function wisAdres(int $uid, string $adres): void
    {
        global $wpdb;
        self::wis(array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . self::tabel() . ' WHERE user_id = %d AND adres_hash = %s', $uid, hash('sha256', $adres)))));
    }

    public static function wisKlusser(int $uid): void
    {
        self::wis(array_map(static fn (array $r): int => (int) $r['id'], self::van([$uid])));
    }

    /** @param list<int> $uids @return list<array{id:string,adres:string}> */
    public static function van(array $uids): array
    {
        global $wpdb;
        return $uids === [] ? [] : (array) $wpdb->get_results('SELECT id, adres FROM ' . self::tabel() . ' WHERE user_id IN (' . implode(',', array_map('intval', $uids)) . ') LIMIT 1000', ARRAY_A);
    }

    public static function zet(int $id, string $titel, string $tekst, string $url): void
    {
        global $wpdb;
        $wpdb->insert(self::tabel('push_berichten'), ['push_id' => $id, 'titel' => mb_substr($titel, 0, 120), 'tekst' => mb_substr($tekst, 0, 250), 'url' => mb_substr($url, 0, 300), 'aangemaakt_op' => gmdate('Y-m-d H:i:s')]);
    }

    /** De telefoon haalt zijn berichten op met zijn eigen adres. Dat kent alleen die telefoon. Daarna zijn ze weg. @return list<array<string,string>> */
    public static function haal(string $adres): array
    {
        global $wpdb;
        $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . self::tabel() . ' WHERE adres_hash = %s', hash('sha256', $adres)));
        if ($id === 0) {
            return [];
        }
        $r = (array) $wpdb->get_results($wpdb->prepare('SELECT id, titel, tekst, url FROM ' . self::tabel('push_berichten') . ' WHERE push_id = %d ORDER BY id LIMIT 5', $id), ARRAY_A);
        foreach ($r as &$b) {
            $wpdb->delete(self::tabel('push_berichten'), ['id' => (int) $b['id']]);
            unset($b['id']);
        }
        return array_values($r);
    }

    public static function opruimen(): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::tabel('push_berichten') . ' WHERE aangemaakt_op < %s', gmdate('Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS)));
    }
}
