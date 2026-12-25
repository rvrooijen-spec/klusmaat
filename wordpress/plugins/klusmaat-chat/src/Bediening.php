<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/**
 * Knoppen en opdrachten in Telegram.
 *
 * Een knop heeft een korte code: "naam" of "naam:gegeven". Wat er gebeurt hangt nooit af van wat er in het bericht staat,
 * maar van de stand op de site op dat moment. Een oude knop kan dus geen kwaad.
 *
 * Een actie geeft een array terug:
 * - melding: korte tekst die even in beeld komt
 * - tekst:   nieuwe tekst van het bericht (weglaten = tekst blijft)
 * - knoppen: rijen van [tekst, code of https-adres, kleur?]; kleur is primary, success of danger
 * - nieuw:   true = als nieuw bericht in plaats van het oude te wijzigen
 *
 * Andere plugins doen mee met de filters klusmaat_telegram_actie, klusmaat_telegram_opdrachten en klusmaat_telegram_menu.
 */
final class Bediening
{
    private const OPDRACHTEN = ['menu' => 'Overzicht met knoppen', 'chats' => 'Gesprekken met bezoekers'];
    private const SLOT = ['weg' => 'Zet jezelf op afwezig', 'terug' => 'Zet jezelf op aanwezig', 'uitleg' => 'Zo werkt het'];

    /** @return array<string,string> */
    public static function opdrachten(): array
    {
        return self::OPDRACHTEN + array_filter((array) apply_filters('klusmaat_telegram_opdrachten', []), 'is_string') + self::SLOT;
    }

    /** De lijst achter de menuknop in Telegram. Alleen zichtbaar voor de gekoppelde telefoon. */
    public static function zetOpdrachten(): bool
    {
        $l = [];
        foreach (self::opdrachten() as $k => $uitleg) {
            $l[] = ['command' => $k, 'description' => $uitleg];
        }
        return Telegram::roep('setMyCommands', ['commands' => $l, 'scope' => ['type' => 'chat', 'chat_id' => (int) Koppeling::stand()['chat']]])['ok'];
    }

    /** Een getypte opdracht, zonder schuine streep. Geeft false als hij niet bestaat. */
    public static function opdracht(string $naam, int $onderwerp): bool
    {
        if (!isset(self::opdrachten()[$naam])) {
            return false;
        }
        $r = self::probeer($naam, '', []);
        self::stuur($onderwerp, $r['tekst'] ?? $r['melding'] ?? 'Klaar.', $r['knoppen'] ?? []);
        return true;
    }

    /** @param list<list<array{0:string,1:string,2?:string}>> $knoppen @param array<string,mixed> $extra */
    public static function stuur(int $onderwerp, string $tekst, array $knoppen = [], array $extra = []): int
    {
        return Telegram::stuur((int) Koppeling::stand()['chat'], $tekst, ($onderwerp > 0 ? ['message_thread_id' => $onderwerp] : []) + $extra + Telegram::toetsen($knoppen));
    }

    /** Iemand drukt op een knop. @param array<string,mixed> $q */
    public static function druk(array $q): void
    {
        $chat = (int) Koppeling::stand()['chat'];
        $m = is_array($q['message'] ?? null) ? $q['message'] : [];
        $qid = (string) ($q['id'] ?? '');
        if ($chat === 0 || (int) ($q['from']['id'] ?? 0) !== $chat || (int) ($m['chat']['id'] ?? 0) !== $chat || $qid === '') {
            return; // niet de gekoppelde telefoon
        }
        // Telegram levert hetzelfde soms twee keer af. Eén druk is één keer doen.
        $slot = 'klusmaat_tg_' . md5($qid);
        if (get_transient($slot)) {
            return;
        }
        set_transient($slot, 1, HOUR_IN_SECONDS);

        [$naam, $gegeven] = array_pad(explode(':', (string) ($q['data'] ?? ''), 2), 2, '');
        $r = self::probeer($naam, $gegeven, $m);
        Telegram::roep('answerCallbackQuery', ['callback_query_id' => $qid] + (empty($r['melding']) ? [] : ['text' => mb_substr((string) $r['melding'], 0, 190)]));

        $onderwerp = Koppeling::onderwerpVan($m);
        $tekst = isset($r['tekst']) ? (string) $r['tekst'] : null;
        if ($tekst !== null && (!empty($r['nieuw']) || !isset($m['text']))) {
            self::stuur($onderwerp, $tekst, $r['knoppen'] ?? [], $r['extra'] ?? []); // onder een foto past geen lange tekst
            return;
        }
        if ($tekst === null && !isset($r['knoppen'])) {
            return;
        }
        $velden = ['chat_id' => $chat, 'message_id' => (int) ($m['message_id'] ?? 0)] + (Telegram::toetsen($r['knoppen'] ?? []) ?: ['reply_markup' => ['inline_keyboard' => []]]);
        $u = $tekst !== null
            ? Telegram::roep('editMessageText', $velden + ['text' => mb_substr($tekst, 0, 4000), 'link_preview_options' => ['is_disabled' => true]])
            : Telegram::roep('editMessageReplyMarkup', $velden);
        if (!$u['ok'] && $tekst !== null && $u['code'] === 400 && !str_contains($u['fout'], 'not modified')) {
            self::stuur($onderwerp, $tekst, $r['knoppen'] ?? []); // bericht is te oud of gewist
        }
    }

    /** @param array<string,mixed> $m bericht waar de knop onder staat @return array<string,mixed> */
    private static function probeer(string $naam, string $gegeven, array $m): array
    {
        try {
            $r = self::eigen($naam, $gegeven, $m) ?? apply_filters('klusmaat_telegram_actie', null, $naam, $gegeven);
            return is_array($r) ? $r : ['melding' => 'Deze knop werkt niet meer.'];
        } catch (\Throwable $e) {
            error_log('Klusmaat Telegram: ' . $e->getMessage());
            return ['melding' => 'Dat lukte niet. Probeer het in het beheer op de site.'];
        }
    }

    /** @param array<string,mixed> $m @return array<string,mixed>|null */
    private static function eigen(string $naam, string $gegeven, array $m): ?array
    {
        $id = (int) $gegeven;
        switch ($naam) {
            case 'menu':
                return self::menu();
            case 'uitleg':
                return ['tekst' => self::uitleg(), 'knoppen' => [[['Naar het menu', 'menu']]]];
            case 'weg':
            case 'terug':
                Instellingen::bewaar(['aanwezig' => $naam === 'terug' ? 1 : 0]);
                return ['melding' => $naam === 'terug' ? 'Je staat weer op aanwezig.' : 'Je staat op afwezig. Bezoekers zien dat in de chat.'] + self::menu();
            case 'splits':
                $fout = Onderwerpen::splits();
                return $fout === ''
                    ? ['melding' => 'Gelukt.', 'tekst' => 'Gelukt. Alles komt vanaf nu binnen in Opdrachten, Updates of Klantchats.', 'knoppen' => [[['Naar het menu', 'menu']]]]
                    : ['melding' => 'Nog niet gelukt. ' . $fout] + Onderwerpen::uitnodiging();
            case 'chats':
                return self::chats();
            case 'naar':
                return self::naar($id, $m);
        }
        if (!in_array($naam, ['gesprek', 'antwoord', 'snel', 'snelstuur', 'blokvraag', 'blok', 'vrij', 'knoppen'], true)) {
            return null;
        }
        $g = Opslag::gesprek($id);
        if ($g === null) {
            return ['melding' => 'Dit gesprek is al gewist.', 'knoppen' => []];
        }
        switch ($naam) {
            case 'gesprek':
                return self::gesprek($g);
            case 'antwoord':
                if ($g['geblokkeerd']) {
                    return ['melding' => 'Dit gesprek is geblokkeerd.', 'knoppen' => self::onder($g)];
                }
                return ['tekst' => self::vraagTekst($id), 'nieuw' => true, 'extra' => ['reply_markup' => ['force_reply' => true, 'input_field_placeholder' => 'Antwoord aan gesprek ' . $id]]];
            case 'snel':
                $k = [];
                foreach (Instellingen::snel() as $n => $t) {
                    $k[] = [[mb_strimwidth($t, 0, 60, '…'), "snelstuur:$id.$n"]];
                }
                return ['knoppen' => array_merge($k, [[['Terug', "knoppen:$id"]]])];
            case 'snelstuur':
                $t = Instellingen::snel()[(int) (explode('.', $gegeven)[1] ?? 0)] ?? '';
                if ($t === '' || $g['geblokkeerd'] || !Opslag::antwoord($id, $t)) {
                    return ['melding' => 'Niet verstuurd.', 'knoppen' => self::onder($g)];
                }
                self::stuur(Koppeling::onderwerpVan($m), "Verstuurd naar gesprek $id: $t" . (Opslag::weg($g) ? "\n\nDe bezoeker is nu niet op de site. Hij ziet het als hij terugkomt." : ''));
                return ['melding' => 'Verstuurd.', 'knoppen' => self::onder($g)];
            case 'blokvraag':
                return ['melding' => 'De bezoeker kan dan niets meer sturen. Zeker weten?', 'knoppen' => [[['Ja, blokkeer', "blok:$id", 'danger'], ['Nee', "knoppen:$id"]]]];
            case 'blok':
            case 'vrij':
                Opslag::blokkeer($id, $naam === 'blok');
                return ['melding' => $naam === 'blok' ? "Gesprek $id is geblokkeerd." : 'De blokkade is eraf.', 'knoppen' => self::onder(['geblokkeerd' => $naam === 'blok'] + $g)];
            default:
                return ['knoppen' => self::onder($g)];
        }
    }

    /** De knoppen onder een bericht van een bezoeker. @param array<string,mixed> $g @return list<list<array{0:string,1:string,2?:string}>> */
    public static function onder(array $g): array
    {
        $id = (int) $g['id'];
        return $g['geblokkeerd']
            ? [[['Lees terug', "gesprek:$id"], ['Blokkade opheffen', "vrij:$id"]]]
            : [[['Beantwoorden', "antwoord:$id", 'primary'], ['Snel antwoord', "snel:$id"]], [['Lees terug', "gesprek:$id"], ['Blokkeer', "blokvraag:$id"]]];
    }

    private static function vraagTekst(int $id): string
    {
        return "Je antwoord aan gesprek $id:";
    }

    /** Is dit een antwoord op "Je antwoord aan gesprek 12:" van de bot zelf? Geeft het gesprek, of 0. @param array<string,mixed> $op */
    public static function gevraagd(array $op): int
    {
        return !empty($op['from']['is_bot']) && preg_match('/^Je antwoord aan gesprek (\d+):$/', trim((string) ($op['text'] ?? '')), $t) ? (int) $t[1] : 0;
    }

    /** Losse tekst terwijl er meer gesprekken lopen: laat kiezen in plaats van gokken. */
    public static function kies(int $onderwerp, int $bericht): void
    {
        $k = [];
        foreach (Opslag::laatste(20) as $g) {
            if (!$g['geblokkeerd'] && count($k) < 6) {
                $k[] = [['Gesprek ' . $g['id'] . ': ' . mb_strimwidth((string) $g['laatste'], 0, 34, '…'), 'naar:' . $g['id']]];
            }
        }
        if ($k === []) {
            self::stuur($onderwerp, 'Er loopt geen gesprek met een bezoeker, dus dit is niet verstuurd.');
            return;
        }
        self::stuur($onderwerp, 'Nog niet verstuurd. Voor wie is dit?', array_merge($k, [[['Niet versturen', 'naar:0']]]), ['reply_parameters' => ['message_id' => $bericht, 'allow_sending_without_reply' => true]]);
    }

    /** @param array<string,mixed> $m @return array<string,mixed> */
    private static function naar(int $id, array $m): array
    {
        if ($id === 0) {
            return ['tekst' => 'Niet verstuurd.'];
        }
        $op = is_array($m['reply_to_message'] ?? null) ? $m['reply_to_message'] : [];
        $tekst = trim((string) ($op['text'] ?? ''));
        $g = Opslag::gesprek($id);
        if ($tekst === '' || $g === null || $g['geblokkeerd']) {
            return ['tekst' => 'Niet verstuurd. ' . ($tekst === '' ? 'Ik zie je tekst niet meer. Stuur hem nog een keer.' : 'Dit gesprek is gesloten.')];
        }
        if (!Opslag::antwoord($id, $tekst, (int) Koppeling::stand()['chat'], (int) ($op['message_id'] ?? 0))) {
            return ['tekst' => 'Dit antwoord was al verstuurd.'];
        }
        return ['tekst' => "Verstuurd naar gesprek $id." . (Opslag::weg($g) ? ' De bezoeker is nu niet op de site. Hij ziet je antwoord als hij terugkomt.' : '')];
    }

    /** @return array<string,mixed> */
    private static function menu(): array
    {
        $i = Instellingen::alle();
        $open = count(array_filter(Opslag::laatste(100), static fn (array $g): bool => !$g['geblokkeerd'] && $g['laatste_van'] === 'bezoeker'));
        $m = (array) apply_filters('klusmaat_telegram_menu', ['regels' => [], 'knoppen' => []]);
        $regels = array_merge((array) ($m['regels'] ?? []), [
            $open === 0 ? 'Klantchats: alles beantwoord' : 'Klantchats zonder antwoord: ' . $open,
            'Jij: ' . ($i['aanwezig'] ? 'aanwezig' : 'afwezig'),
        ]);
        $knoppen = array_merge((array) ($m['knoppen'] ?? []), [[['Klantchats', 'chats'], $i['aanwezig'] ? ['Zet op afwezig', 'weg'] : ['Zet op aanwezig', 'terug', 'success']]]);
        if (!Onderwerpen::gesplitst()) {
            $knoppen[] = [['Splits op in onderwerpen', 'splits']];
        }
        return ['tekst' => "Klusmaat, " . wp_date('j F H:i') . "\n\n" . implode("\n", $regels), 'knoppen' => array_merge($knoppen, [[['Ververs', 'menu']]])];
    }

    /** @return array<string,mixed> */
    private static function chats(): array
    {
        $k = [];
        foreach (Opslag::laatste(8) as $g) {
            $k[] = [[($g['geblokkeerd'] ? 'Geblokkeerd' : ($g['laatste_van'] === 'bezoeker' ? 'Wacht op jou' : 'Beantwoord')) . ', gesprek ' . $g['id'] . ': ' . mb_strimwidth((string) $g['laatste'], 0, 30, '…'), 'gesprek:' . $g['id']]];
        }
        return ['tekst' => $k === [] ? 'Er zijn nog geen gesprekken.' : 'De laatste gesprekken. Tik er een aan om te lezen en te antwoorden.', 'knoppen' => array_merge($k, [[['Naar het menu', 'menu']]])];
    }

    /** @param array<string,mixed> $g @return array<string,mixed> */
    private static function gesprek(array $g): array
    {
        $id = (int) $g['id'];
        $regels = [];
        foreach (array_slice(Opslag::berichten($id), -10) as $b) {
            $regels[] = ($b['van'] === 'bezoeker' ? 'Bezoeker' : 'Jij') . ', ' . wp_date('j M H:i', (int) strtotime($b['aangemaakt_op'] . ' UTC')) . "\n" . mb_strimwidth((string) $b['tekst'], 0, 300, '…');
        }
        $k = array_values(array_map(static fn (array $rij): array => array_values(array_filter($rij, static fn (array $x): bool => !str_starts_with($x[1], 'gesprek:'))), self::onder($g)));
        return ['tekst' => "Gesprek $id" . ($g['geblokkeerd'] ? ' (geblokkeerd)' : '') . ($g['pagina'] !== '' ? "\nPagina: " . $g['pagina'] : '') . "\n\n" . implode("\n\n", $regels), 'knoppen' => array_merge($k, [[['Alle gesprekken', 'chats']]])];
    }

    public static function uitleg(): string
    {
        return "Zo werkt het:\n- Onder elk bericht staan knoppen. Tik op Beantwoorden en typ je antwoord. Het verschijnt op de site.\n- Loopt er één gesprek, dan kun je ook meteen typen. Lopen er meer, dan vraag ik voor wie het is.\n- /menu geeft het overzicht.\n- /weg zet je op afwezig, /terug op aanwezig.";
    }
}
