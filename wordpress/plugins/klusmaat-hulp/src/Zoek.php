<?php
declare(strict_types=1);

namespace Klusmaat\Hulp;

/** Koppelt wat iemand typt aan een klusvraag, een variant daarvan en een plaats. Geen WordPress nodig. */
final class Zoek
{
    public static function normaal(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ï' => 'i', 'ó' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u']);
        $s = (string) preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim($s);
    }

    /** Past het woord uit de zoekzin bij een getypt woord? Korte woorden exact, lange ook als deel van een samenstelling. */
    private static function woordPast(string $zoek, array $getypt, bool $ruim = false): bool
    {
        foreach ($getypt as $g) {
            // Eén tikfout mag in een woord van minstens zes letters. Alleen als er zonder tikfout niets is gevonden.
            if ($ruim && strlen($zoek) >= 6 && strlen($g) >= 6 && levenshtein($zoek, $g) === 1) {
                return true;
            }
            if ($g === $zoek || (strlen($zoek) >= 4 && str_starts_with($g, $zoek)) || (strlen($zoek) >= 5 && str_contains($g, $zoek))) {
                return true;
            }
        }
        return false;
    }

    private static function score(string $zin, array $getypt, bool $ruim = false): int
    {
        $delen = array_values(array_diff(explode(' ', self::normaal($zin)), ['de', 'het', 'een', 'in', 'op', 'aan', 'uit']));
        foreach ($delen as $d) {
            if (!self::woordPast($d, $getypt, $ruim)) {
                return 0;
            }
        }
        // Meer woorden is preciezer, daarna telt de lengte.
        return $delen === [] ? 0 : count($delen) * 100 + strlen(implode('', $delen));
    }

    /**
     * @param array<string,list<string>> $extra Zelf toegevoegde zoekwoorden per vraag.
     * @return array{vraag:string,variant:string}|null
     */
    public static function vraag(string $tekst, array $extra = []): ?array
    {
        $getypt = array_slice(array_filter(explode(' ', self::normaal(mb_substr($tekst, 0, 120)))), 0, 20);
        if ($getypt === []) {
            return null;
        }
        return self::beste($getypt, $extra, false) ?? self::beste($getypt, $extra, true);
    }

    /** @param array<string,list<string>> $extra @return array{vraag:string,variant:string}|null */
    private static function beste(array $getypt, array $extra, bool $ruim): ?array
    {
        $beste = null;
        $punten = 0;
        foreach (Vragen::LIJST as $slug => $v) {
            $hier = 0;
            $variant = '';
            $variantPunten = 0;
            foreach (array_merge($v['woorden'], $extra[$slug] ?? []) as $zin) {
                $hier = max($hier, self::score($zin, $getypt, $ruim));
            }
            foreach ($v['varianten'] as $naam => [$zinnen]) {
                foreach ($zinnen as $zin) {
                    $s = self::score($zin, $getypt, $ruim);
                    if ($s > $variantPunten) {
                        [$variantPunten, $variant] = [$s, $naam];
                    }
                }
            }
            $totaal = max($hier, $variantPunten);
            if ($totaal > $punten) {
                $punten = $totaal;
                $beste = ['vraag' => $slug, 'variant' => $variant];
            }
        }
        return $beste;
    }

    /** @param array<string,string> $plaatsen slug => naam. */
    public static function plaats(string $tekst, array $plaatsen): string
    {
        $t = ' ' . self::normaal($tekst) . ' ';
        foreach ($plaatsen as $slug => $naam) {
            if (str_contains($t, ' ' . self::normaal($naam) . ' ')) {
                return (string) $slug;
            }
        }
        return str_contains($t, ' bergen ') ? (isset($plaatsen['bergen-op-zoom']) ? 'bergen-op-zoom' : '') : '';
    }

    /** Alleen onschuldige zoektermen bewaren: geen e-mail, telefoon, huisnummer of lange zinnen. */
    public static function teBewaren(string $tekst): string
    {
        if (str_contains($tekst, '@') || preg_match('/\d/', $tekst)) {
            return '';
        }
        $n = self::normaal($tekst);
        return strlen($n) >= 3 && strlen($n) <= 40 && substr_count($n, ' ') <= 4 ? $n : '';
    }
}
