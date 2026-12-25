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
                $v = is_array($v) ? (string) wp_json_encode($v) : (string) $v;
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
    public static function stuurFoto(int $chat, string $foto, string $bijschrift, array $knoppen = []): int
    {
        $r = $foto === '' ? ['ok' => false, 'result' => null, 'fout' => '', 'code' => 400] : Onderwerpen::in('chats', static fn (array $plek): array => self::roep('sendPhoto', ['chat_id' => $chat, 'caption' => $bijschrift] + $plek + self::toetsen($knoppen), null, 20, $foto));
        if ($r['ok']) {
            Koppeling::meldFout('');
            return (int) ($r['result']['message_id'] ?? 0);
        }
        if ($r['code'] === 400) {
            return Onderwerpen::stuur('chats', $bijschrift . "\n\nDe foto kon niet worden doorgestuurd. Vraag de bezoeker om hem opnieuw te sturen.", $knoppen);
        }
        Koppeling::meldFout($r['fout']);
        return 0;
    }

    /**
     * Rijen knoppen in de vorm die Telegram wil. Elke knop: [tekst, code of https-adres, kleur?].
     *
     * @param list<list<array{0:string,1:string,2?:string}>> $rijen
     * @return array<string,mixed>
     */
    public static function toetsen(array $rijen): array
    {
        $uit = [];
        foreach ($rijen as $rij) {
            $r = [];
            foreach ((array) $rij as $k) {
                $doel = (string) ($k[1] ?? '');
                if ($doel === '' || (!preg_match('#^https?://#', $doel) && strlen($doel) > 64)) {
                    continue;
                }
                $knop = ['text' => (string) $k[0], preg_match('#^https?://#', $doel) ? 'url' : 'callback_data' => $doel];
                if (in_array($k[2] ?? '', ['primary', 'success', 'danger'], true)) {
                    $knop['style'] = $k[2];
                }
                $r[] = $knop;
            }
            if ($r !== []) {
                $uit[] = $r;
            }
        }
        return $uit === [] ? [] : ['reply_markup' => ['inline_keyboard' => $uit]];
    }

    /** Platte tekst, met het volledige antwoord van Telegram. @param array<string,mixed> $extra */
    public static function bericht(int $chat, string $tekst, array $extra = []): array
    {
        return self::roep('sendMessage', ['chat_id' => $chat, 'text' => mb_substr($tekst, 0, 4000), 'link_preview_options' => ['is_disabled' => true]] + $extra);
    }

    /** Het berichtnummer, of 0 als het niet lukte. Onthoudt de fout voor het beheer. @param array<string,mixed> $r */
    public static function nummer(array $r): int
    {
        Koppeling::meldFout($r['ok'] ? '' : (string) $r['fout']);
        return $r['ok'] ? (int) ($r['result']['message_id'] ?? 0) : 0;
    }

    /** Stuurt platte tekst. Geeft het berichtnummer terug, of 0 als het niet lukte. @param array<string,mixed> $extra */
    public static function stuur(int $chat, string $tekst, array $extra = []): int
    {
        return self::nummer(self::bericht($chat, $tekst, $extra));
    }
}
