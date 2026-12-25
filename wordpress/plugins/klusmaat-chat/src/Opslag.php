<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/** Gesprekken en berichten in eigen tabellen. Tijden in UTC. Van de sleutel van de bezoeker bewaren we alleen de hash. */
final class Opslag
{
    private const VERSIE = '2';

    private static function g(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_chat_gesprek';
    }

    private static function b(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'klusmaat_chat_bericht';
    }

    public static function nu(int $verschil = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $verschil);
    }

    public static function activeer(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::g() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  sleutel char(64) NOT NULL,
  pagina varchar(200) NOT NULL DEFAULT '',
  aangemaakt_op datetime NOT NULL,
  laatste_vraag datetime NOT NULL,
  laatst_gezien datetime NOT NULL,
  geblokkeerd tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY sleutel (sleutel),
  KEY laatste_vraag (laatste_vraag)
) $c;");
        // tg_status: '' = niets te doen, wacht = nog naar Telegram, bezig = wordt nu verstuurd, ok = aangekomen.
        dbDelta('CREATE TABLE ' . self::b() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  gesprek_id bigint(20) unsigned NOT NULL,
  van varchar(10) NOT NULL,
  tekst text NOT NULL,
  foto varchar(80) NOT NULL DEFAULT '',
  aangemaakt_op datetime NOT NULL,
  tg_status varchar(8) NOT NULL DEFAULT '',
  tg_poging datetime DEFAULT NULL,
  tg_chat bigint(20) DEFAULT NULL,
  tg_bericht bigint(20) DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY gesprek (gesprek_id,id),
  KEY status (tg_status),
  UNIQUE KEY telegram (tg_chat,tg_bericht)
) $c;");
        update_option('klusmaat_chat_db', self::VERSIE, true);
    }

    public static function bijwerken(): void
    {
        if (get_option('klusmaat_chat_db') !== self::VERSIE) {
            self::activeer();
        }
    }

    /** @return array{0:int,1:string} nummer en sleutel van het nieuwe gesprek */
    public static function nieuw(string $pagina): array
    {
        global $wpdb;
        $sleutel = bin2hex(random_bytes(32));
        $nu = self::nu();
        $wpdb->insert(self::g(), ['sleutel' => hash('sha256', $sleutel), 'pagina' => mb_substr($pagina, 0, 200), 'aangemaakt_op' => $nu, 'laatste_vraag' => $nu, 'laatst_gezien' => $nu]);
        return [(int) $wpdb->insert_id, $sleutel];
    }

    /** @return array<string,mixed>|null */
    public static function opSleutel(string $sleutel): ?array
    {
        global $wpdb;
        if (!preg_match('/^[a-f0-9]{64}$/', $sleutel)) {
            return null;
        }
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::g() . ' WHERE sleutel = %s', hash('sha256', $sleutel)), ARRAY_A) ?: null;
    }

    /** @return array<string,mixed>|null */
    public static function gesprek(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::g() . ' WHERE id = %d', $id), ARRAY_A) ?: null;
    }

    public static function vraag(int $gesprek, string $tekst, string $foto = ''): int
    {
        global $wpdb;
        $nu = self::nu();
        $wpdb->insert(self::b(), ['gesprek_id' => $gesprek, 'van' => 'bezoeker', 'tekst' => $tekst, 'foto' => $foto, 'aangemaakt_op' => $nu, 'tg_status' => 'wacht']);
        $id = (int) $wpdb->insert_id;
        $wpdb->update(self::g(), ['laatste_vraag' => $nu, 'laatst_gezien' => $nu], ['id' => $gesprek]);
        return $id;
    }

    /** Antwoord van Klusmaat. False als Telegram hetzelfde bericht al eerder aanleverde. */
    public static function antwoord(int $gesprek, string $tekst, ?int $chat = null, ?int $bericht = null): bool
    {
        global $wpdb;
        if ($chat !== null && self::gesprekVan($chat, (int) $bericht) !== 0) {
            return false;
        }
        $stil = $wpdb->suppress_errors(true); // de unieke sleutel vangt twee gelijktijdige leveringen op
        $ok = $wpdb->insert(self::b(), ['gesprek_id' => $gesprek, 'van' => 'klusmaat', 'tekst' => $tekst, 'aangemaakt_op' => self::nu(), 'tg_chat' => $chat, 'tg_bericht' => $bericht]);
        $wpdb->suppress_errors($stil);
        return (bool) $ok;
    }

    /** Bij welk gesprek hoort dit Telegram-bericht? 0 = onbekend. */
    public static function gesprekVan(int $chat, int $bericht): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT gesprek_id FROM ' . self::b() . ' WHERE tg_chat = %d AND tg_bericht = %d', $chat, $bericht));
    }

    /** @return list<int> gesprekken met een vraag in het laatste uur */
    public static function lopend(): array
    {
        global $wpdb;
        return array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . self::g() . ' WHERE geblokkeerd = 0 AND laatste_vraag > %s LIMIT 2', self::nu(-HOUR_IN_SECONDS))));
    }

    /** @return list<array<string,mixed>> */
    public static function berichten(int $gesprek, int $na = 0): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT id, van, tekst, aangemaakt_op, tg_status FROM ' . self::b() . ' WHERE gesprek_id = %d AND id > %d ORDER BY id LIMIT 500', $gesprek, $na), ARRAY_A) ?: [];
    }

    public static function aantalVragen(int $gesprek): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::b() . " WHERE gesprek_id = %d AND van = 'bezoeker'", $gesprek));
    }

    public static function nieuweGesprekken(int $seconden): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::g() . ' WHERE aangemaakt_op > %s', self::nu(-$seconden)));
    }

    public static function gezien(int $gesprek): void
    {
        global $wpdb;
        $wpdb->update(self::g(), ['laatst_gezien' => self::nu()], ['id' => $gesprek]);
    }

    /** Is de bezoeker van de site af? @param array<string,mixed> $g */
    public static function weg(array $g): bool
    {
        return strtotime($g['laatst_gezien'] . ' UTC') < time() - 90;
    }

    public static function blokkeer(int $gesprek, bool $aan): void
    {
        global $wpdb;
        $wpdb->update(self::g(), ['geblokkeerd' => $aan ? 1 : 0], ['id' => $gesprek]);
    }

    /** Pakt het oudste wachtende bericht, zodat twee bezoeken tegelijk het nooit dubbel versturen. @return array<string,mixed>|null */
    public static function claim(): ?array
    {
        global $wpdb;
        $b = self::b();
        // Bleef een verzending halverwege hangen (server gestopt), dan mag het na twee minuten opnieuw.
        $wpdb->query($wpdb->prepare("UPDATE $b SET tg_status = 'wacht' WHERE tg_status = 'bezig' AND tg_poging < %s", self::nu(-120)));
        for ($i = 0; $i < 5; $i++) {
            $id = (int) $wpdb->get_var("SELECT id FROM $b WHERE tg_status = 'wacht' ORDER BY id LIMIT 1");
            if ($id === 0) {
                return null;
            }
            if ($wpdb->query($wpdb->prepare("UPDATE $b SET tg_status = 'bezig', tg_poging = %s WHERE id = %d AND tg_status = 'wacht'", self::nu(), $id))) {
                return $wpdb->get_row($wpdb->prepare("SELECT * FROM $b WHERE id = %d", $id), ARRAY_A);
            }
        }
        return null;
    }

    public static function klaar(int $id, int $chat, int $bericht): void
    {
        global $wpdb;
        $wpdb->update(self::b(), ['tg_status' => 'ok', 'tg_chat' => $chat, 'tg_bericht' => $bericht, 'foto' => ''], ['id' => $id]);
    }

    public static function opnieuw(int $id): void
    {
        global $wpdb;
        $wpdb->update(self::b(), ['tg_status' => 'wacht'], ['id' => $id]);
    }

    public static function wachtend(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::b() . " WHERE tg_status IN ('wacht','bezig')");
    }

    /** @return list<array<string,mixed>> */
    public static function laatste(int $n = 50): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT g.*, (SELECT tekst FROM ' . self::b() . ' b WHERE b.gesprek_id = g.id ORDER BY b.id DESC LIMIT 1) AS laatste, (SELECT van FROM ' . self::b() . ' b WHERE b.gesprek_id = g.id ORDER BY b.id DESC LIMIT 1) AS laatste_van FROM ' . self::g() . ' g ORDER BY g.laatste_vraag DESC LIMIT %d', $n), ARRAY_A) ?: [];
    }

    public static function wis(int $gesprek): void
    {
        global $wpdb;
        foreach ($wpdb->get_col($wpdb->prepare('SELECT foto FROM ' . self::b() . " WHERE gesprek_id = %d AND foto <> ''", $gesprek)) as $f) {
            Foto::wis($f);
        }
        $wpdb->delete(self::b(), ['gesprek_id' => $gesprek]);
        $wpdb->delete(self::g(), ['id' => $gesprek]);
    }

    public static function wisOude(int $dagen): void
    {
        global $wpdb;
        $voor = self::nu(-$dagen * DAY_IN_SECONDS);
        foreach ($wpdb->get_col($wpdb->prepare('SELECT b.foto FROM ' . self::b() . ' b JOIN ' . self::g() . " g ON g.id = b.gesprek_id WHERE b.foto <> '' AND g.laatste_vraag < %s", $voor)) as $f) {
            Foto::wis($f);
        }
        $wpdb->query($wpdb->prepare('DELETE b FROM ' . self::b() . ' b JOIN ' . self::g() . ' g ON g.id = b.gesprek_id WHERE g.laatste_vraag < %s', $voor));
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::g() . ' WHERE laatste_vraag < %s', $voor));
    }

    /** Slot in de database: één bezoek tegelijk haalt berichten op bij Telegram. */
    public static function slot(): bool
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', self::g())) === 1;
    }

    public static function slotLos(): void
    {
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::g()));
    }
}
