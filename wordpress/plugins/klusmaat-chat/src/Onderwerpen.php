<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/**
 * Verdeelt het gesprek met de bot in drie onderwerpen: Opdrachten, Updates en Klantchats.
 *
 * Dat kan pas als de eigenaar bij @BotFather "Threaded Mode" aanzet; een bot kan dat niet zelf. Zolang dat uit staat,
 * komt alles in één gesprek binnen en werkt de rest gewoon.
 */
final class Onderwerpen
{
    /** vak => naam, kleur (vaste keuzes van Telegram), eerste bericht. */
    public const VAKKEN = [
        'opdrachten' => ['Opdrachten', 16766590, 'Hier komen nieuwe klussen en nieuwe klussers binnen. Je handelt ze af met de knoppen.'],
        'updates' => ['Updates', 7322096, 'Hier lees je wat er aan de site verandert en wanneer Claude inlogt.'],
        'chats' => ['Klantchats', 9367192, 'Hier komen de vragen van bezoekers binnen. Tik op Beantwoorden en typ je antwoord. Het verschijnt op de site.'],
    ];

    public static function nummer(string $vak): int
    {
        return (int) (((array) Koppeling::stand()['onderwerpen'])[$vak] ?? 0);
    }

    /** Welk vak hoort bij dit onderwerp? Leeg = geen van de drie. */
    public static function vak(int $onderwerp): string
    {
        return $onderwerp > 0 ? (string) array_search($onderwerp, array_map('intval', (array) Koppeling::stand()['onderwerpen']), true) : '';
    }

    public static function gesplitst(): bool
    {
        return array_diff_key(self::VAKKEN, array_filter((array) Koppeling::stand()['onderwerpen'])) === [];
    }

    private static function onthoud(string $vak, int $nummer): void
    {
        Koppeling::bewaar(['onderwerpen' => array_filter([$vak => $nummer] + (array) Koppeling::stand()['onderwerpen'])]);
    }

    /** Maakt de onderwerpen die er nog niet zijn. Geeft een uitleg terug als het niet lukt, anders ''. */
    public static function splits(): string
    {
        if (self::gesplitst()) {
            return '';
        }
        $ik = Telegram::roep('getMe');
        if (!$ik['ok']) {
            return $ik['fout'];
        }
        if (empty($ik['result']['has_topics_enabled'])) {
            return 'Threaded Mode staat nog uit bij @BotFather.';
        }
        if (!Opslag::slot()) {
            return 'Ik ben er al mee bezig. Probeer het zo nog eens.';
        }
        try {
            foreach (array_keys(self::VAKKEN) as $vak) {
                if (self::nummer($vak) === 0 && ($fout = self::maak($vak)) !== '') {
                    return $fout;
                }
            }
        } finally {
            Opslag::slotLos();
        }
        return '';
    }

    private static function maak(string $vak): string
    {
        [$naam, $kleur, $welkom] = self::VAKKEN[$vak];
        $chat = (int) Koppeling::stand()['chat'];
        $r = Telegram::roep('createForumTopic', ['chat_id' => $chat, 'name' => $naam, 'icon_color' => $kleur]);
        $nr = (int) ($r['result']['message_thread_id'] ?? 0);
        if (!$r['ok'] || $nr === 0) {
            return $r['fout'] ?: 'Telegram gaf geen onderwerp terug.';
        }
        self::onthoud($vak, $nr);
        // Een leeg onderwerp laat Telegram niet zien.
        Telegram::stuur($chat, $welkom, ['message_thread_id' => $nr]);
        return '';
    }

    /**
     * Doet een aanroep in het juiste onderwerp. Is het onderwerp gewist, dan komt er een nieuw; kan dat niet, dan gaat het
     * bericht naar het gewone gesprek. Een bericht mag nooit verdwijnen door een ontbrekend onderwerp.
     *
     * @param callable(array<string,int>):array{ok:bool,result:mixed,fout:string,code:int} $doe
     */
    public static function in(string $vak, callable $doe): array
    {
        $nr = self::nummer($vak);
        $r = $doe($nr > 0 ? ['message_thread_id' => $nr] : []);
        if ($r['ok'] || $nr === 0 || $r['code'] !== 400 || !preg_match('/thread|topic|forum/i', $r['fout'])) {
            return $r;
        }
        self::onthoud($vak, 0);
        $nr = self::maak($vak) === '' ? self::nummer($vak) : 0;
        return $doe($nr > 0 ? ['message_thread_id' => $nr] : []);
    }

    /** @param list<list<array{0:string,1:string,2?:string}>> $knoppen */
    public static function stuur(string $vak, string $tekst, array $knoppen = []): int
    {
        $chat = (int) Koppeling::stand()['chat'];
        $vak = isset(self::VAKKEN[$vak]) ? $vak : 'updates';
        return Telegram::nummer(self::in($vak, static fn (array $plek): array => Telegram::bericht($chat, $tekst, $plek + Telegram::toetsen($knoppen))));
    }

    /** Uitleg voor de ene stap die alleen de eigenaar van de bot kan doen. */
    public static function uitnodiging(): array
    {
        return [
            'tekst' => "Dit gesprek kan in drie onderwerpen: Opdrachten, Updates en Klantchats. Telegram laat alleen jou dat aanzetten, één keer:\n\n1. Tik op Open BotFather.\n2. Kies @" . Koppeling::stand()['bot'] . ", dan Bot Settings, dan Threads Settings.\n3. Zet Threaded Mode aan.\n4. Kom hier terug en tik op Splits op.",
            'knoppen' => [[['Open BotFather', 'https://t.me/BotFather?startapp']], [['Splits op', 'splits', 'primary']]],
        ];
    }
}
