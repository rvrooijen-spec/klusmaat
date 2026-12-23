<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/**
 * Verbindt één Telegram-account met de chat.
 *
 * Twee manieren om antwoorden te krijgen:
 * - webhook: Telegram levert een antwoord direct af. Vereist een openbare site met https.
 * - ophalen: de site vraagt zelf bij Telegram, telkens als een bezoeker met een open chat kijkt. Werkt overal, ook op een testsite.
 */
final class Koppeling
{
    private const OPTIE = 'klusmaat_chat_telegram';

    public static function haken(): void
    {
        add_action('init', [Opslag::class, 'bijwerken']);
        add_action('klusmaat_chat_verstuur', [self::class, 'verstuurWachtende']);
        add_action('klusmaat_dagelijks', static function (): void {
            Opslag::wisOude((int) Instellingen::alle()['bewaar_dagen']);
        });
    }

    /** @return array<string,mixed> */
    public static function stand(): array
    {
        $o = get_option(self::OPTIE, []);
        return array_merge(['token' => '', 'bot' => '', 'chat' => 0, 'naam' => '', 'code' => '', 'code_tot' => 0, 'wijze' => '', 'geheim' => '', 'offset' => 0], is_array($o) ? $o : []);
    }

    /** @param array<string,mixed> $nieuw */
    private static function bewaar(array $nieuw): void
    {
        update_option(self::OPTIE, array_merge(self::stand(), $nieuw), true);
    }

    /** Liever in wp-config.php: define('KLUSMAAT_TELEGRAM_TOKEN', '...'); dan staat hij niet in de database. */
    public static function token(): string
    {
        return defined('KLUSMAAT_TELEGRAM_TOKEN') ? (string) KLUSMAAT_TELEGRAM_TOKEN : (string) self::stand()['token'];
    }

    public static function klaar(): bool
    {
        return self::token() !== '' && (int) self::stand()['chat'] !== 0;
    }

    public static function meldFout(string $fout): void
    {
        if ((string) get_option('klusmaat_chat_fout', '') !== $fout) {
            update_option('klusmaat_chat_fout', $fout, false);
        }
    }

    /** Controleert de token en zet een nieuwe koppelcode klaar. Geeft een foutmelding of ''. */
    public static function verbind(string $token): string
    {
        if (!preg_match('/^\d{5,}:[A-Za-z0-9_-]{30,}$/', $token)) {
            return 'Dit lijkt geen bot-token. Hij ziet eruit als 123456789:AAE… en komt van @BotFather.';
        }
        $r = Telegram::roep('getMe', [], $token);
        if (!$r['ok']) {
            return $r['fout'];
        }
        self::bewaar([
            'token' => defined('KLUSMAAT_TELEGRAM_TOKEN') ? '' : $token, 'bot' => (string) ($r['result']['username'] ?? ''), 'chat' => 0, 'naam' => '', 'offset' => 0,
        ]);
        self::nieuweCode();
        self::kiesWijze();
        return '';
    }

    public static function nieuweCode(): void
    {
        self::bewaar(['code' => bin2hex(random_bytes(12)), 'code_tot' => time() + HOUR_IN_SECONDS]);
    }

    public static function koppelLink(): string
    {
        $s = self::stand();
        return $s['bot'] !== '' && $s['code'] !== '' && $s['code_tot'] > time() ? 'https://t.me/' . $s['bot'] . '?start=' . $s['code'] : '';
    }

    /** Webhook als de site openbaar https heeft, anders ophalen. Geeft een melding als de webhook niet lukte. */
    public static function kiesWijze(): string
    {
        $url = rest_url('klusmaat-chat/v1/telegram');
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        $openbaar = str_starts_with($url, 'https://') && str_contains($host, '.') && !filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/\.(local|test|localhost)$/', $host);
        if ($openbaar) {
            $geheim = bin2hex(random_bytes(24));
            self::bewaar(['geheim' => $geheim]); // eerst bewaren: Telegram kan direct na het instellen al leveren
            $r = Telegram::roep('setWebhook', ['url' => $url, 'secret_token' => $geheim, 'allowed_updates' => ['message'], 'max_connections' => 2]);
            if ($r['ok']) {
                self::bewaar(['wijze' => 'webhook']);
                return '';
            }
        }
        Telegram::roep('deleteWebhook');
        self::bewaar(['wijze' => 'ophalen']);
        return $openbaar ? 'Direct afleveren lukte niet. De site haalt antwoorden nu zelf op. ' . $r['fout'] : '';
    }

    public static function ontkoppel(): void
    {
        if (self::token() !== '') {
            Telegram::roep('deleteWebhook');
        }
        delete_option(self::OPTIE);
        self::meldFout('');
    }

    public static function activeer(): void
    {
        Opslag::activeer();
        if (self::klaar()) {
            self::kiesWijze(); // was al gekoppeld: aflevering weer aanzetten
        }
    }

    public static function deactiveer(): void
    {
        // De koppeling blijft bewaard; alleen de aflevering stopt.
        if (self::token() !== '') {
            Telegram::roep('deleteWebhook');
            self::bewaar(['wijze' => 'ophalen']);
        }
        wp_clear_scheduled_hook('klusmaat_chat_verstuur');
    }

    public static function geheimKlopt(string $gegeven): bool
    {
        $s = self::stand();
        return $s['wijze'] === 'webhook' && $s['geheim'] !== '' && hash_equals((string) $s['geheim'], $gegeven);
    }

    /** Haalt antwoorden op bij Telegram, hooguit eens per drie seconden. */
    public static function haalOp(bool $nu = false): string
    {
        if (self::token() === '' || self::stand()['wijze'] === 'webhook' || !Opslag::slot()) {
            return '';
        }
        try {
            if (!$nu && (int) get_option('klusmaat_chat_gehaald', 0) > time() - 3) {
                return '';
            }
            update_option('klusmaat_chat_gehaald', time(), true);
            $r = Telegram::roep('getUpdates', ['offset' => (int) self::stand()['offset'], 'timeout' => 0, 'limit' => 50, 'allowed_updates' => ['message']], null, 6);
            if (!$r['ok']) {
                self::meldFout($r['fout']);
                return $r['fout'];
            }
            foreach ((array) $r['result'] as $u) {
                self::verwerk((array) $u);
                self::bewaar(['offset' => (int) ($u['update_id'] ?? 0) + 1]);
            }
            return '';
        } finally {
            Opslag::slotLos();
        }
    }

    /** Eén update van Telegram. @param array<string,mixed> $u */
    public static function verwerk(array $u): void
    {
        $m = $u['message'] ?? null;
        if (!is_array($m) || ($m['chat']['type'] ?? '') !== 'private') {
            return;
        }
        $chat = (int) ($m['chat']['id'] ?? 0);
        $id = (int) ($m['message_id'] ?? 0);
        $tekst = trim((string) ($m['text'] ?? ''));
        $s = self::stand();

        if (preg_match('/^\/start\s+(\S+)$/', $tekst, $t)) {
            if ($s['code'] !== '' && $s['code_tot'] > time() && hash_equals((string) $s['code'], $t[1])) {
                $naam = trim(($m['from']['first_name'] ?? '') . ' ' . ($m['from']['last_name'] ?? ''));
                self::bewaar(['chat' => $chat, 'naam' => sanitize_text_field($naam), 'code' => '', 'code_tot' => 0]);
                Telegram::stuur($chat, "Gekoppeld. Vragen van de site komen vanaf nu hier binnen.\n\n" . self::uitleg());
                self::verstuurWachtende();
            }
            return;
        }
        if ($chat === 0 || $chat !== (int) $s['chat']) {
            return; // onbekende afzender: niets doen en niets terugzeggen
        }

        $doel = Opslag::gesprekVan($chat, (int) ($m['reply_to_message']['message_id'] ?? 0));
        $opdracht = strtolower((string) preg_replace('/@\w+$/', '', $tekst));
        if ($opdracht === '/weg' || $opdracht === '/terug') {
            Instellingen::bewaar(['aanwezig' => $opdracht === '/terug' ? 1 : 0]);
            Telegram::stuur($chat, $opdracht === '/terug' ? 'Je staat weer op aanwezig.' : 'Je staat op afwezig. Bezoekers zien dat in de chat. Vragen komen hier nog wel binnen. Terug? Stuur /terug');
            return;
        }
        if ($opdracht === '/blokkeer') {
            if ($doel === 0) {
                Telegram::stuur($chat, 'Beantwoord een bericht van de bezoeker met /blokkeer. Dan weet ik welk gesprek je bedoelt.');
                return;
            }
            Opslag::blokkeer($doel, true);
            Telegram::stuur($chat, "Gesprek $doel is geblokkeerd. Terugdraaien kan op de site onder Klusmaat > Chat.");
            return;
        }
        if (str_starts_with($tekst, '/')) {
            Telegram::stuur($chat, self::uitleg());
            return;
        }
        if ($tekst === '') {
            Telegram::stuur($chat, 'Alleen tekst komt op de site aan. Foto\'s, spraak en bestanden niet.');
            return;
        }

        $los = false;
        if ($doel === 0 && empty($m['reply_to_message'])) {
            // Geen "Beantwoorden" gebruikt. Alleen raden als er maar één gesprek loopt.
            $lopend = Opslag::lopend();
            $doel = count($lopend) === 1 ? $lopend[0] : 0;
            $los = true;
        }
        $g = $doel ? Opslag::gesprek($doel) : null;
        if ($g === null) {
            Telegram::stuur($chat, 'Niet verstuurd: ik weet niet bij welk gesprek dit hoort. Houd het bericht van de bezoeker vast en kies Beantwoorden.');
            return;
        }
        if (!Opslag::antwoord($doel, $tekst, $chat, $id)) {
            return; // al eerder afgeleverd
        }
        $weg = strtotime($g['laatst_gezien'] . ' UTC') < time() - 90;
        if ($los || $weg) {
            Telegram::stuur($chat, trim(($los ? "Verstuurd naar gesprek $doel. " : '') . ($weg ? 'De bezoeker is nu niet op de site. Hij ziet je antwoord als hij terugkomt.' : '')));
        }
    }

    private static function uitleg(): string
    {
        return "Zo werkt het:\n- Houd een vraag vast en kies Beantwoorden. Je antwoord verschijnt op de site.\n- /weg zet je op afwezig, /terug op aanwezig.\n- Beantwoord een vraag met /blokkeer om dat gesprek te stoppen.";
    }

    /** Stuurt alles wat nog wacht naar Telegram. Lukt het niet, dan volgt later een nieuwe poging. */
    public static function verstuurWachtende(): void
    {
        if (!self::klaar()) {
            return;
        }
        $chat = (int) self::stand()['chat'];
        for ($i = 0; $i < 20 && ($b = Opslag::claim()) !== null; $i++) {
            $g = Opslag::gesprek((int) $b['gesprek_id']);
            $tekst = self::bericht($b, $g ?? []);
            $nummer = $b['foto'] !== '' ? Telegram::stuurFoto($chat, Foto::lees($b['foto']), $tekst) : Telegram::stuur($chat, $tekst);
            if ($nummer === 0) {
                Opslag::opnieuw((int) $b['id']);
                if (!wp_next_scheduled('klusmaat_chat_verstuur')) {
                    wp_schedule_single_event(time() + MINUTE_IN_SECONDS, 'klusmaat_chat_verstuur');
                }
                return;
            }
            Opslag::klaar((int) $b['id'], $chat, $nummer);
            Foto::wis($b['foto']);
        }
    }

    /** @param array<string,mixed> $b @param array<string,mixed> $g */
    private static function bericht(array $b, array $g): string
    {
        $eerste = Opslag::aantalVragen((int) $b['gesprek_id']) === 1;
        return ($eerste ? 'Nieuwe vraag, gesprek ' : 'Gesprek ') . $b['gesprek_id'] . ($eerste && !empty($g['pagina']) ? "\nPagina: " . $g['pagina'] : '') . "\n\n" . $b['tekst'];
    }
}
