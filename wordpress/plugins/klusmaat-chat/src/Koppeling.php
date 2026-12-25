<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/**
 * Verbindt één Telegram-account met de site. Knoppen en opdrachten staan in Bediening, de onderwerpen in Onderwerpen.
 *
 * Twee manieren om antwoorden te krijgen:
 * - webhook: Telegram levert een antwoord direct af. Vereist een openbare site met https.
 * - ophalen: de site vraagt zelf bij Telegram, telkens als een bezoeker met een open chat kijkt. Werkt overal, ook op een testsite.
 */
final class Koppeling
{
    private const OPTIE = 'klusmaat_chat_telegram';
    /** Ophogen als Telegram opnieuw moet worden ingesteld, bijvoorbeeld voor een nieuw soort bericht of een nieuwe opdracht. */
    private const INRICHTING = 2;
    private const SOORTEN = ['message', 'callback_query'];

    public static function haken(): void
    {
        add_action('init', [Opslag::class, 'bijwerken']);
        add_action('klusmaat_chat_verstuur', [self::class, 'verstuurWachtende']);
        add_action('klusmaat_chat_inrichten', [self::class, 'inrichten']);
        add_action('init', static function (): void {
            if (self::klaar() && (int) self::stand()['inrichting'] !== self::INRICHTING && !get_transient('klusmaat_chat_inrichten') && !wp_next_scheduled('klusmaat_chat_inrichten')) {
                wp_schedule_single_event(time(), 'klusmaat_chat_inrichten');
            }
        }, 30);
        add_action('klusmaat_dagelijks', static function (): void {
            if (self::klaar() && !Onderwerpen::gesplitst()) {
                Onderwerpen::splits(); // lukt pas als Threaded Mode aan staat
            }
            Opslag::wisOude((int) Instellingen::alle()['bewaar_dagen']);
        });
    }

    /** @return array<string,mixed> */
    public static function stand(): array
    {
        $o = get_option(self::OPTIE, []);
        return array_merge(['token' => '', 'bot' => '', 'chat' => 0, 'naam' => '', 'code' => '', 'code_tot' => 0, 'wijze' => '', 'geheim' => '', 'offset' => 0, 'onderwerpen' => [], 'inrichting' => 0, 'gebruiker' => 0], is_array($o) ? $o : []);
    }

    /** @param array<string,mixed> $nieuw */
    public static function bewaar(array $nieuw): void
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
            'onderwerpen' => [], 'inrichting' => 0, 'gebruiker' => get_current_user_id(),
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
            $r = self::zetWebhook($geheim);
            if ($r['ok']) {
                self::bewaar(['wijze' => 'webhook']);
                return '';
            }
        }
        Telegram::roep('deleteWebhook');
        self::bewaar(['wijze' => 'ophalen']);
        return $openbaar ? 'Direct afleveren lukte niet. De site haalt antwoorden nu zelf op. ' . $r['fout'] : '';
    }

    private static function zetWebhook(string $geheim): array
    {
        return Telegram::roep('setWebhook', ['url' => rest_url('klusmaat-chat/v1/telegram'), 'secret_token' => $geheim, 'allowed_updates' => self::SOORTEN, 'max_connections' => 2]);
    }

    /** Na het koppelen en na een update van de plugin: knoppen, menu en onderwerpen regelen. Lukt het niet, dan later opnieuw. */
    public static function inrichten(): void
    {
        if (!self::klaar()) {
            return;
        }
        set_transient('klusmaat_chat_inrichten', 1, 10 * MINUTE_IN_SECONDS);
        $s = self::stand();
        if ($s['wijze'] === 'webhook') {
            $r = self::zetWebhook((string) $s['geheim']);
            if (!$r['ok']) {
                self::meldFout($r['fout']);
                return;
            }
        }
        if (!Bediening::zetOpdrachten()) {
            return;
        }
        if (Onderwerpen::splits() !== '') {
            $u = Onderwerpen::uitnodiging();
            if (Telegram::stuur((int) $s['chat'], $u['tekst'], Telegram::toetsen($u['knoppen'])) === 0) {
                return;
            }
        }
        self::bewaar(['inrichting' => self::INRICHTING]);
    }

    /** Namens welke beheerder gebeurt wat er in Telegram wordt getikt? Voor het logboek. */
    public static function gebruiker(): int
    {
        $id = (int) self::stand()['gebruiker'];
        if ($id > 0 && user_can($id, 'manage_options')) {
            return $id;
        }
        return (int) (get_users(['role' => 'administrator', 'orderby' => 'ID', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
    }

    /** Het onderwerp waar een bericht in staat; 0 = het gewone gesprek. @param array<string,mixed> $m */
    public static function onderwerpVan(array $m): int
    {
        return !empty($m['is_topic_message']) || self::stand()['onderwerpen'] !== [] ? (int) ($m['message_thread_id'] ?? 0) : 0;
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
        wp_clear_scheduled_hook('klusmaat_chat_inrichten');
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
            $r = Telegram::roep('getUpdates', ['offset' => (int) self::stand()['offset'], 'timeout' => 0, 'limit' => 50, 'allowed_updates' => self::SOORTEN], null, 6);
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
        if (is_array($u['callback_query'] ?? null)) {
            Bediening::druk($u['callback_query']);
            return;
        }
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
                Telegram::stuur($chat, "Gekoppeld. Vragen van de site komen vanaf nu hier binnen.\n\n" . Bediening::uitleg());
                self::inrichten();
                self::verstuurWachtende();
            }
            return;
        }
        if ($chat === 0 || $chat !== (int) $s['chat']) {
            return; // onbekende afzender: niets doen en niets terugzeggen
        }

        $onderwerp = self::onderwerpVan($m);
        $vak = Onderwerpen::vak($onderwerp);
        // In een onderwerp verwijst Telegram soms zelf naar het beginbericht. Dat is geen antwoord op iemand.
        $op = is_array($m['reply_to_message'] ?? null) && empty($m['reply_to_message']['forum_topic_created']) && (int) ($m['reply_to_message']['message_id'] ?? 0) !== $onderwerp ? $m['reply_to_message'] : [];
        $doel = $op === [] ? 0 : (Opslag::gesprekVan($chat, (int) ($op['message_id'] ?? 0)) ?: Bediening::gevraagd($op));

        if (str_starts_with($tekst, '/')) {
            $opdracht = strtolower((string) preg_replace('/^\/(\w+)(@\w+)?.*$/s', '$1', $tekst));
            if ($opdracht === 'blokkeer') {
                if ($doel === 0) {
                    Bediening::stuur($onderwerp, 'Beantwoord een bericht van de bezoeker met /blokkeer, of gebruik de knop eronder.');
                    return;
                }
                Opslag::blokkeer($doel, true);
                Bediening::stuur($onderwerp, "Gesprek $doel is geblokkeerd.", [[['Blokkade opheffen', "vrij:$doel"]]]);
                return;
            }
            Bediening::opdracht($opdracht, $onderwerp) || Bediening::opdracht('uitleg', $onderwerp);
            return;
        }
        if ($tekst === '') {
            if (array_intersect_key($m, array_flip(['photo', 'video', 'video_note', 'voice', 'audio', 'document', 'sticker', 'animation', 'location', 'contact'])) !== []) {
                Bediening::stuur($onderwerp, 'Alleen tekst komt op de site aan. Foto\'s, spraak en bestanden niet.');
            }
            return; // meldingen van Telegram zelf, zoals een nieuw onderwerp
        }
        if ($doel === 0 && $vak !== 'chats' && Onderwerpen::gesplitst()) {
            // Wat je bij Opdrachten of Updates typt, mag nooit bij een klant terechtkomen.
            Bediening::stuur($onderwerp, 'Dit is niet verstuurd. Een klant antwoord je in Klantchats. Hier werken de knoppen.', [[['Open het menu', 'menu']]]);
            return;
        }

        $los = false;
        if ($doel === 0) {
            // Geen "Beantwoorden" gebruikt. Alleen zelf invullen als er maar één gesprek loopt en je nergens op reageert.
            $lopend = Opslag::lopend();
            if ($op !== [] || count($lopend) !== 1) {
                Bediening::kies($onderwerp, $id);
                return;
            }
            $doel = $lopend[0];
            $los = true;
        }
        $g = Opslag::gesprek($doel);
        if ($g === null || $g['geblokkeerd']) {
            Bediening::stuur($onderwerp, $g === null ? 'Niet verstuurd: dit gesprek is al gewist.' : 'Niet verstuurd: dit gesprek is geblokkeerd.', $g === null ? [] : [[['Blokkade opheffen', "vrij:$doel"]]]);
            return;
        }
        if (!Opslag::antwoord($doel, $tekst, $chat, $id)) {
            return; // al eerder afgeleverd
        }
        $weg = Opslag::weg($g);
        if ($los || $weg) {
            Bediening::stuur($onderwerp, trim(($los ? "Verstuurd naar gesprek $doel. " : '') . ($weg ? 'De bezoeker is nu niet op de site. Hij ziet je antwoord als hij terugkomt.' : '')));
        }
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
            $knoppen = $g ? Bediening::onder($g) : [];
            $nummer = $b['foto'] !== '' ? Telegram::stuurFoto($chat, Foto::lees($b['foto']), $tekst, $knoppen) : Onderwerpen::stuur('chats', $tekst, $knoppen);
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
