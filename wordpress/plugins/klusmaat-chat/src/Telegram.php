<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/** Kale aanroepen van de Telegram Bot API. */
final class Telegram
{
    /**
     * @param array<string,mixed> $velden
     * @return array{ok:bool, result:mixed, fout:string, code:int}
     */
    public static function roep(string $methode, array $velden = [], ?string $token = null, int $wacht = 8, string $foto = ''): array
    {
        $token ??= Koppeling::token();
        if ($token === '') {
            return ['ok' => false, 'result' => null, 'fout' => 'Er is nog geen bot-token ingevuld.', 'code' => 0];
        }
        $basis = rtrim((string) apply_filters('klusmaat_chat_api', 'https://api.telegram.org'), '/');
        $soort = 'application/json';
        $inhoud = (string) wp_json_encode((object) $velden);
        if ($foto !== '') {
            $grens = 'km' . bin2hex(random_bytes(16));
            $soort = 'multipart/form-data; boundary=' . $grens;
            $inhoud = '';
            foreach ($velden as $k => $v) {
                $inhoud .= "--$grens\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
            }
            $inhoud .= "--$grens\r\nContent-Disposition: form-data; name=\"photo\"; filename=\"foto.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n$foto\r\n--$grens--\r\n";
        }
        $r = wp_remote_post($basis . '/bot' . $token . '/' . $methode, ['timeout' => $wacht, 'redirection' => 0, 'headers' => ['Content-Type' => $soort], 'body' => $inhoud]);
        if (is_wp_error($r)) {
            // De token zit in het adres en mag nooit in een melding of log komen.
            return ['ok' => false, 'result' => null, 'fout' => 'Telegram is niet bereikbaar: ' . str_replace($token, '(token)', $r->get_error_message()), 'code' => 0];
        }
        $j = json_decode((string) wp_remote_retrieve_body($r), true);
        $ok = is_array($j) && ($j['ok'] ?? false) === true;
        return [
            'ok' => $ok, 'result' => $ok ? ($j['result'] ?? null) : null, 'code' => (int) wp_remote_retrieve_response_code($r),
            'fout' => $ok ? '' : 'Telegram meldt: ' . (is_array($j) ? (string) ($j['description'] ?? 'onbekende fout') : 'geen leesbaar antwoord'),
        ];
    }

    /** Stuurt een foto (JPEG-bytes). Weigert Telegram juist deze foto, dan komt er een tekstbericht voor in de plaats. */
    public static function stuurFoto(int $chat, string $foto, string $bijschrift): int
    {
        $r = $foto === '' ? ['ok' => false, 'code' => 400] : self::roep('sendPhoto', ['chat_id' => $chat, 'caption' => $bijschrift], null, 20, $foto);
        if ($r['ok']) {
            Koppeling::meldFout('');
            return (int) ($r['result']['message_id'] ?? 0);
        }
        if ($r['code'] === 400) {
            return self::stuur($chat, $bijschrift . "\n\nDe foto kon niet worden doorgestuurd. Vraag de bezoeker om hem opnieuw te sturen.");
        }
        Koppeling::meldFout($r['fout']);
        return 0;
    }

    /** Stuurt platte tekst. Geeft het berichtnummer terug, of 0 als het niet lukte. */
    public static function stuur(int $chat, string $tekst): int
    {
        $r = self::roep('sendMessage', ['chat_id' => $chat, 'text' => $tekst, 'link_preview_options' => ['is_disabled' => true]]);
        if (!$r['ok']) {
            Koppeling::meldFout($r['fout']);
            return 0;
        }
        Koppeling::meldFout('');
        return (int) ($r['result']['message_id'] ?? 0);
    }
}
