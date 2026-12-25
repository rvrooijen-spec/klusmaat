<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/** Leest de lijst met de nieuwste versie en haalt bestanden op. Vertrouwt niets wat niet klopt met de lijst. */
final class Bron
{
    public const FORMAAT = 1;
    private const LIJST = 'https://raw.githubusercontent.com/rvrooijen-spec/klusmaat/uitgave/uitgave.json';
    private const BESTANDEN = 'https://raw.githubusercontent.com/rvrooijen-spec/klusmaat/{commit}/wordpress/';
    private const MAX_LIJST = 3 * 1024 * 1024;
    private const MAX_BESTAND = 25 * 1024 * 1024;

    /** Verhuist de code ooit, dan volstaat één regel in wp-config.php: define('KLUSMAAT_UPDATES_BRON', 'https://nieuw-adres/'); */
    private static function adres(string $soort, string $commit = ''): string
    {
        if (defined('KLUSMAAT_UPDATES_BRON') && is_string(KLUSMAAT_UPDATES_BRON) && KLUSMAAT_UPDATES_BRON !== '') {
            $b = rtrim(KLUSMAAT_UPDATES_BRON, '/') . '/';
            return $soort === 'bestand' ? $b . $commit . '/' : $b . ($soort === 'toegang' ? 'toegang.json' : 'uitgave.json');
        }
        return match ($soort) {
            'bestand' => str_replace('{commit}', $commit, self::BESTANDEN),
            'toegang' => str_replace('uitgave.json', 'toegang.json', self::LIJST),
            default => self::LIJST,
        };
    }

    /** @throws Storing als het ophalen niet lukt; dan is later opnieuw proberen zinvol */
    private static function haal(string $url, int $max): string
    {
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        if (!str_starts_with($url, 'https://') && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            throw new Fout('Het adres voor updates moet met https beginnen.');
        }
        $r = wp_remote_get($url, apply_filters('klusmaat_updates_verzoek', [
            'timeout' => 30, 'redirection' => 3, 'limit_response_size' => $max + 1, 'headers' => ['Accept' => '*/*'],
        ], $url));
        if (is_wp_error($r)) {
            throw new Storing('GitHub is niet bereikbaar: ' . $r->get_error_message());
        }
        $code = (int) wp_remote_retrieve_response_code($r);
        if ($code !== 200) {
            throw new Storing('GitHub gaf code ' . $code . ' bij het ophalen van ' . basename((string) wp_parse_url($url, PHP_URL_PATH)) . '.');
        }
        $t = (string) wp_remote_retrieve_body($r);
        if (strlen($t) > $max) {
            throw new Fout('Een bestand is groter dan verwacht.');
        }
        return $t;
    }

    /** @return array<string,mixed> */
    public static function lijst(): array
    {
        $l = json_decode(self::haal(self::adres('lijst'), self::MAX_LIJST), true);
        return self::controleer($l);
    }

    /** @return array<string,mixed>|null */
    public static function toegang(): ?array
    {
        try {
            $t = json_decode(self::haal(self::adres('toegang'), 4096), true);
        } catch (Fout) {
            return null;
        }
        return is_array($t) ? $t : null;
    }

    /**
     * Controleert de lijst zo streng dat de rest van de code de inhoud mag vertrouwen.
     *
     * @return array<string,mixed>
     */
    public static function controleer(mixed $l): array
    {
        if (!is_array($l) || !is_int($l['formaat'] ?? null)) {
            throw new Storing('De lijst met updates is niet te lezen.');
        }
        if ($l['formaat'] > self::FORMAAT) {
            throw new Fout('Deze update vraagt een nieuwere versie van Klusmaat Updates. Zet die er één keer met de hand op.');
        }
        if (!is_int($l['nummer'] ?? null) || $l['nummer'] < 1 || !preg_match('/^[0-9a-f]{40}$/', (string) ($l['commit'] ?? '')) || !is_array($l['pakketten'] ?? null) || $l['pakketten'] === []) {
            throw new Fout('De lijst met updates klopt niet.');
        }
        $gezien = [];
        foreach ($l['pakketten'] as $p) {
            $naam = is_array($p) ? (string) ($p['naam'] ?? '') : '';
            if (!preg_match('/^klusmaat-[a-z0-9-]{2,40}$/', $naam) || isset($gezien[$naam]) || !in_array($p['soort'] ?? '', ['plugin', 'thema'], true)
                || !preg_match('/^\d+(\.\d+){1,3}$/', (string) ($p['versie'] ?? '')) || !is_array($p['bestanden'] ?? null)) {
                throw new Fout('De lijst met updates klopt niet bij ' . ($naam ?: 'een onderdeel') . '.');
            }
            $gezien[$naam] = true;
            foreach ($p['bestanden'] as $pad => $hash) {
                if (!self::padMag((string) $pad) || !preg_match('/^[0-9a-f]{64}$/', (string) $hash)) {
                    throw new Fout('Er staat een vreemd bestand in de lijst bij ' . $naam . '.');
                }
            }
            if (!isset($p['bestanden'][$p['soort'] === 'thema' ? 'style.css' : $naam . '.php'])) {
                throw new Fout('Het hoofdbestand van ' . $naam . ' ontbreekt in de lijst.');
            }
        }
        return [
            'nummer' => $l['nummer'], 'commit' => $l['commit'], 'datum' => (string) ($l['datum'] ?? ''), 'titel' => (string) ($l['titel'] ?? ''),
            'nieuws' => array_values(array_filter(array_map('strval', (array) ($l['nieuws'] ?? [])))),
            'eisen' => ['php' => (string) ($l['eisen']['php'] ?? '8.1'), 'wp' => (string) ($l['eisen']['wp'] ?? '6.5')],
            'pakketten' => array_values($l['pakketten']),
        ];
    }

    public static function padMag(string $pad): bool
    {
        return strlen($pad) <= 200 && preg_match('#^[A-Za-z0-9_-][A-Za-z0-9._-]*(/[A-Za-z0-9_-][A-Za-z0-9._-]*)*$#', $pad) === 1 && !str_contains($pad, '..');
    }

    /** @param array<string,mixed> $p */
    public static function bestand(string $commit, array $p, string $pad): string
    {
        $url = self::adres('bestand', $commit) . ($p['soort'] === 'thema' ? 'themes/' : 'plugins/') . $p['naam'] . '/' . implode('/', array_map('rawurlencode', explode('/', $pad)));
        $inhoud = self::haal($url, self::MAX_BESTAND);
        if (!hash_equals((string) $p['bestanden'][$pad], hash('sha256', $inhoud))) {
            throw new Storing('Een bestand kwam beschadigd binnen: ' . $pad . '.');
        }
        return $inhoud;
    }
}

/** Heeft geen zin om vanzelf opnieuw te proberen. */
class Fout extends \RuntimeException
{
}

/** Tijdelijk: later opnieuw proberen. */
final class Storing extends Fout
{
}
