<?php
declare(strict_types=1);

namespace Klusmaat\Ai;

/**
 * De inhoud van /llms.txt: korte vaste feiten en een lijst van openbare pagina's met een regel uitleg.
 * Alleen pagina's die ook in Google mogen staan. Elke andere Klusmaat-plugin is optioneel: ontbreekt hij, dan valt zijn deel weg.
 */
final class Llms
{
    public static function tekst(): string
    {
        $max = max(1, (int) apply_filters('klusmaat_max_klussers', 3));
        $plaatsen = self::plaatsen();
        $r = [];
        $r[] = '# Klusmaat';
        $r[] = '';
        $r[] = '> Klusmaat is een Nederlands platform dat klanten in Roosendaal, Bergen op Zoom en de dorpen tot ongeveer 10 kilometer eromheen koppelt aan goedgekeurde klussers. Een klant zet zijn klus gratis op een werkbon, zonder te registreren. Maximaal ' . self::woord($max) . ' ' . ($max === 1 ? 'klusser pakt' : 'klussers pakken') . ' de klus op en ' . ($max === 1 ? 'neemt' : 'nemen') . ' contact op.' . ((int) apply_filters('klusmaat_max_klussers_klant', 0) > $max ? ' De klant kan op de werkbon zelf een hoger aantal kiezen.' : '');
        $r[] = '';
        $r[] = '## Vaste feiten';
        $r[] = '';
        $r[] = '- Werkgebied: ' . self::opsomming($plaatsen) . '. Alleen Nederland.';
        $r[] = '- Voor klanten is een klus plaatsen gratis. Registreren is niet nodig: de klant krijgt een persoonlijke link om de klus te volgen en te sluiten.';
        $r[] = '- Klussers worden eerst door Klusmaat bekeken en goedgekeurd voordat ze klussen zien.';
        $r[] = '- Een klusser ziet eerst alleen de plaats en de omschrijving van de klus. Naam, telefoonnummer en adres ziet hij pas als hij de klus oppakt.';
        $r[] = '- Prijs en planning spreekt de klant direct af met de klusser. Klusmaat voert zelf geen klussen uit.';
        $r[] = '- Taal: Nederlands.';
        $r[] = '';

        self::blok($r, 'Belangrijkste pagina\'s', self::hoofdpaginas());
        self::blok($r, 'Vakken', self::vakken());
        self::blok($r, 'Per plaats', self::combinaties());
        self::blok($r, 'Klusvragen: wat doe je nu?', self::hulp());
        self::blok($r, 'Stappenplannen en tips om zelf te klussen', self::artikelen());

        $r[] = '## Veelgestelde vragen';
        $r[] = '';
        foreach (self::vragen($max, $plaatsen) as [$v, $a]) {
            $r[] = '- ' . $v . ' ' . $a;
        }
        $r[] = '';
        $r[] = 'Bijgewerkt: ' . wp_date('Y-m-d');
        return implode("\n", (array) apply_filters('klusmaat_llms_regels', $r)) . "\n";
    }

    /** @param list<string> $r @param list<array{0:string,1:string,2:string}> $items titel, url, uitleg */
    private static function blok(array &$r, string $kop, array $items): void
    {
        if ($items === []) {
            return;
        }
        $r[] = '## ' . $kop;
        $r[] = '';
        foreach ($items as [$titel, $url, $uitleg]) {
            $r[] = '- [' . self::schoon($titel) . '](' . esc_url_raw($url) . ')' . ($uitleg !== '' ? ': ' . self::schoon($uitleg) : '');
        }
        $r[] = '';
    }

    private static function schoon(string $t): string
    {
        $t = html_entity_decode(wp_strip_all_tags($t), ENT_QUOTES, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']'], ['(', ')'], $t)));
    }

    /** Eerste zin van een tekst, voor een regel uitleg. */
    private static function eersteZin(string $t): string
    {
        $t = self::schoon($t);
        return preg_match('/^(.{20,200}?[.!?])(\s|$)/u', $t, $m) ? $m[1] : mb_substr($t, 0, 200);
    }

    /** Een hele samenvatting, ingekort tot ongeveer 220 tekens op een woordgrens. */
    private static function kort(string $t): string
    {
        $t = self::schoon($t);
        if (mb_strlen($t) <= 220) {
            return $t;
        }
        return rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, 217)), ' ,.;:') . '...';
    }

    /** @return list<string> Roosendaal en Bergen op Zoom eerst, daarna de dorpen. */
    private static function plaatsen(): array
    {
        $namen = [];
        if (class_exists(\Klusmaat\Core\Wp\WpCatalogus::class)) {
            $namen = array_map(static fn ($t): string => (string) $t->name, \Klusmaat\Core\Wp\WpCatalogus::plaatsen());
        }
        if ($namen === []) {
            return ['Roosendaal', 'Bergen op Zoom'];
        }
        $eerst = array_values(array_intersect(['Roosendaal', 'Bergen op Zoom'], $namen));
        return array_merge($eerst, array_values(array_diff($namen, $eerst)));
    }

    private static function woord(int $n): string
    {
        return [1 => 'één', 'twee', 'drie', 'vier', 'vijf', 'zes', 'zeven', 'acht', 'negen', 'tien'][$n] ?? (string) $n;
    }

    /** @param list<string> $l */
    private static function opsomming(array $l): string
    {
        if (count($l) < 2) {
            return implode('', $l);
        }
        $laatste = array_pop($l);
        return implode(', ', $l) . ' en ' . $laatste;
    }

    private static function gepubliceerd(string $pad): ?\WP_Post
    {
        $p = get_page_by_path($pad);
        return $p instanceof \WP_Post && $p->post_status === 'publish' ? $p : null;
    }

    /** @return list<array{0:string,1:string,2:string}> */
    private static function hoofdpaginas(): array
    {
        $uit = [['Home', home_url('/'), 'Zet je klus op de werkbon en kies een vak of plaats.']];
        if (self::gepubliceerd('klusser-worden')) {
            $uit[] = ['Klusser worden', home_url('/klusser-worden/'), 'Aanmelden als klusser in de regio. Na goedkeuring zie je klussen in je eigen plaatsen.'];
        }
        $blog = (int) get_option('klusmaat_blog_pagina', 0);
        if ($blog && get_post_status($blog) === 'publish') {
            $uit[] = ['Blog', (string) get_permalink($blog), 'Stappenplannen en tips om zelf te klussen.'];
        }
        if (class_exists(\Klusmaat\Hulp\Pagina::class)) {
            $uit[] = ['Hulp', \Klusmaat\Hulp\Pagina::url(), 'Overzicht van klusvragen met wat je nu kunt doen.'];
        }
        foreach (['contact' => 'Contact', 'privacy' => 'Privacy', 'voorwaarden' => 'Voorwaarden'] as $pad => $naam) {
            if ($p = self::gepubliceerd($pad)) {
                $uit[] = [$naam, (string) get_permalink($p), ''];
            }
        }
        return $uit;
    }

    /** @return list<array{0:string,1:string,2:string}> */
    private static function vakken(): array
    {
        if (!class_exists(\Klusmaat\Lokaal\Gegevens::class)) {
            return [];
        }
        $uit = [];
        foreach (\Klusmaat\Lokaal\Gegevens::BEROEPEN as $b => $info) {
            if (\Klusmaat\Lokaal\Gegevens::indexeerbaar($b, null)[0]) {
                $uit[] = [$info[0] . ' in Roosendaal en Bergen op Zoom', \Klusmaat\Lokaal\Pagina::url($b), self::eersteZin((string) $info[2])];
            }
        }
        return $uit;
    }

    /** @return list<array{0:string,1:string,2:string}> */
    private static function combinaties(): array
    {
        if (!class_exists(\Klusmaat\Lokaal\Gegevens::class)) {
            return [];
        }
        $uit = [];
        foreach (\Klusmaat\Lokaal\Gegevens::plaatsen() as $pl) {
            foreach (\Klusmaat\Lokaal\Gegevens::BEROEPEN as $b => $info) {
                if (\Klusmaat\Lokaal\Gegevens::indexeerbaar($b, $pl['slug'])[0]) {
                    $uit[] = [$info[0] . ' in ' . $pl['naam'], \Klusmaat\Lokaal\Pagina::url($b, $pl['slug']), ''];
                }
            }
        }
        return $uit;
    }

    /** @return list<array{0:string,1:string,2:string}> */
    private static function hulp(): array
    {
        if (!class_exists(\Klusmaat\Hulp\Vragen::class)) {
            return [];
        }
        $uit = [];
        foreach (\Klusmaat\Hulp\Vragen::LIJST as $slug => $v) {
            $uit[] = [(string) $v['titel'], \Klusmaat\Hulp\Pagina::url($slug), (string) ($v['lead'] ?? '')];
        }
        return $uit;
    }

    /** @return list<array{0:string,1:string,2:string}> */
    private static function artikelen(): array
    {
        if (!post_type_exists('klusmaat_artikel')) {
            return [];
        }
        $uit = [];
        $posts = get_posts(['post_type' => 'klusmaat_artikel', 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true]);
        foreach ($posts as $p) {
            $uit[] = [get_the_title($p), (string) get_permalink($p), self::kort(get_the_excerpt($p))];
        }
        return $uit;
    }

    /**
     * Dezelfde vragen als onderaan de homepage.
     * @param list<string> $plaatsen
     * @return list<array{0:string,1:string}>
     */
    private static function vragen(int $max, array $plaatsen): array
    {
        $woord = self::woord($max);
        return (array) apply_filters('klusmaat_llms_vragen', [
            ['Kost het iets om een klus te plaatsen?', 'Nee. Voor klanten is het gratis.'],
            ['Moet ik me registreren?', 'Nee. Na het invullen krijg je een persoonlijke link waarmee je je klus bekijkt en sluit.'],
            ['In welke plaatsen werkt Klusmaat?', self::opsomming($plaatsen) . '. Alleen in Nederland.'],
            ['Wie ziet mijn gegevens?', 'Alleen de klussers die je klus oppakken, maximaal ' . $woord . ((int) apply_filters('klusmaat_max_klussers_klant', 0) > $max ? ', tenzij je zelf meer kiest' : '') . '. Voordat een klusser je klus oppakt, ziet hij alleen je plaats en wat er moet gebeuren.'],
            ['Zit ik ergens aan vast?', 'Nee. Prijs en planning spreek je zelf af met de klusser.'],
            ['Hoe word ik klusser?', 'Meld je aan op de pagina Klusser worden. Klusmaat bekijkt je aanmelding voordat je klussen ziet.'],
        ]);
    }
}
