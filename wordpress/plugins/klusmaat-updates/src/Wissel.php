<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/** Alles met bestanden: klaarzetten, wisselen en terugzetten. */
final class Wissel
{
    public static function map(): string
    {
        return WP_CONTENT_DIR . '/klusmaat-updates';
    }

    private static function vangnet(): string
    {
        return (defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/klusmaat-vangnet.php';
    }

    /** @param array<string,mixed> $p */
    public static function doel(array $p): string
    {
        return ($p['soort'] === 'thema' ? get_theme_root($p['naam']) : WP_PLUGIN_DIR) . '/' . $p['naam'];
    }

    /** Welke bestanden ontbreken of zijn anders dan in de nieuwe versie? @param array<string,mixed> $p @return list<string> */
    public static function anders(array $p): array
    {
        $doel = self::doel($p);
        $uit = [];
        foreach ($p['bestanden'] as $pad => $hash) {
            if (!is_file($doel . '/' . $pad) || hash_file('sha256', $doel . '/' . $pad) !== $hash) {
                $uit[] = (string) $pad;
            }
        }
        return $uit;
    }

    /** @param list<array<string,mixed>> $pakketten */
    public static function kan(array $pakketten): void
    {
        foreach ($pakketten as $p) {
            $doel = self::doel($p);
            if (is_link($doel) || is_dir($doel . '/.git')) {
                throw new Fout($p['naam'] . ' is een ontwikkelmap. Die vervang ik niet.');
            }
            if (!wp_is_writable(dirname($doel)) || (is_dir($doel) && !wp_is_writable($doel))) {
                throw new Fout('WordPress mag niet schrijven in de map van ' . $p['naam'] . '.');
            }
        }
        $vrij = function_exists('disk_free_space') ? @disk_free_space(WP_CONTENT_DIR) : false;
        if ($vrij !== false && $vrij < 60 * MB_IN_BYTES) {
            throw new Fout('Er is te weinig schijfruimte voor een update.');
        }
    }

    /**
     * Bouwt de nieuwe mappen compleet op naast de oude. De site merkt hier niets van.
     *
     * @param array<string,mixed> $uitgave
     * @param list<array<string,mixed>> $pakketten
     */
    public static function klaarzetten(array $uitgave, array $pakketten): void
    {
        $map = self::map();
        self::maak($map);
        // Een webserver mag hier niets van laten zien.
        file_put_contents($map . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        file_put_contents($map . '/index.php', "<?php\n");
        self::weg($map . '/klaar');
        foreach ($pakketten as $p) {
            $naar = $map . '/klaar/' . $p['naam'];
            $van = self::doel($p);
            foreach ($p['bestanden'] as $pad => $hash) {
                self::maak(dirname($naar . '/' . $pad));
                $inhoud = is_file($van . '/' . $pad) ? (string) file_get_contents($van . '/' . $pad) : '';
                if (hash('sha256', $inhoud) !== $hash) {
                    $inhoud = Bron::bestand((string) $uitgave['commit'], $p, (string) $pad);
                }
                // Elk bestand krijgt de tijd van nu. Anders kan PHP de oude versie uit zijn geheugen blijven draaien.
                if (file_put_contents($naar . '/' . $pad, $inhoud) !== strlen($inhoud)) {
                    throw new Storing('Schrijven lukte niet: ' . $pad . '. Is de schijf vol?');
                }
            }
            $kop = get_file_data($naar . '/' . ($p['soort'] === 'thema' ? 'style.css' : $p['naam'] . '.php'), ['v' => 'Version']);
            if ($kop['v'] !== $p['versie']) {
                throw new Fout('Het versienummer van ' . $p['naam'] . ' klopt niet met de lijst.');
            }
        }
    }

    /** Verwisselt oud en nieuw. Per map duurt dat een fractie van een seconde. @param list<array<string,mixed>> $pakketten */
    public static function wissel(array $pakketten): void
    {
        $map = self::map();
        @unlink($map . '/vorige.json');
        self::weg($map . '/oud');
        self::maak($map . '/oud');
        $stappen = [];
        foreach ($pakketten as $p) {
            $doel = self::doel($p);
            $stappen[] = ['naam' => $p['naam'], 'soort' => $p['soort'], 'doel' => $doel, 'oud' => $map . '/oud/' . $p['naam'], 'nieuw' => !is_dir($doel)];
        }
        if (!copy(__DIR__ . '/noodherstel.php', $map . '/noodherstel.php') || file_put_contents($map . '/plan.json', (string) wp_json_encode(['stappen' => $stappen])) === false) {
            throw new Storing('Het vangnet kon niet worden klaargezet.');
        }
        self::spanVangnet();
        $slot = ABSPATH . '.maintenance';
        @file_put_contents($slot, '<?php $upgrading = ' . time() . ';');
        try {
            foreach ($stappen as $s) {
                if (!$s['nieuw'] && !@rename($s['doel'], $s['oud'])) {
                    throw new Fout('De oude map van ' . $s['naam'] . ' kon niet opzij.');
                }
                if (!@rename($map . '/klaar/' . $s['naam'], $s['doel'])) {
                    throw new Fout('De nieuwe map van ' . $s['naam'] . ' kon niet op zijn plek.');
                }
            }
            self::geheugenLeeg($stappen);
        } finally {
            @unlink($slot);
        }
    }

    /** @param list<array<string,mixed>> $stappen */
    private static function geheugenLeeg(array $stappen): void
    {
        clearstatcache(true);
        if (function_exists('opcache_invalidate')) {
            foreach ($stappen as $s) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($s['doel'], \FilesystemIterator::SKIP_DOTS)) as $f) {
                    if (str_ends_with((string) $f, '.php')) {
                        @opcache_invalidate((string) $f, true);
                    }
                }
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        wp_clean_plugins_cache();
        wp_clean_themes_cache();
    }

    /** Zolang de update loopt staat er een klein bestand in mu-plugins. Valt het proces weg, dan zet dat bestand na 4 minuten de vorige versie terug. */
    private static function spanVangnet(): void
    {
        $f = self::vangnet();
        self::maak(dirname($f));
        $code = <<<'PHP'
<?php
// Tijdelijk bestand van Klusmaat Updates. Verdwijnt vanzelf zodra de update klaar is.
(static function (): void {
    $map = WP_CONTENT_DIR . '/klusmaat-updates';
    if (is_file($map . '/plan.json')) {
        if (filemtime($map . '/plan.json') > time() - 240) {
            return;
        }
        @touch($map . '/plan.json');
        if (is_file($map . '/noodherstel.php') && (require $map . '/noodherstel.php')($map)) {
            @file_put_contents($map . '/vangnet.txt', (string) time());
        }
    }
    @unlink(__FILE__);
})();
PHP;
        if (file_put_contents($f, $code) === false) {
            throw new Fout('Het vangnet kon niet worden klaargezet in de map mu-plugins.');
        }
    }

    /** Laat het vangnet weten dat de update nog loopt. */
    public static function levensteken(): void
    {
        if (is_file(self::map() . '/plan.json')) {
            @touch(self::map() . '/plan.json');
        }
    }

    public static function loopt(): bool
    {
        return is_file(self::map() . '/plan.json');
    }

    /** Heeft het vangnet ingegrepen? */
    public static function vangnetGebruikt(): bool
    {
        $f = self::map() . '/vangnet.txt';
        return is_file($f) && @unlink($f);
    }

    /** Update gelukt: het plan blijft bewaard zodat terugzetten later nog kan. */
    public static function vastzetten(): void
    {
        $map = self::map();
        @unlink(self::vangnet());
        @rename($map . '/plan.json', $map . '/vorige.json');
        self::weg($map . '/klaar');
        foreach (glob($map . '/mislukt-*') ?: [] as $m) {
            self::weg($m);
        }
    }

    /** Zet de vorige versie terug, tijdens een mislukte update of later op verzoek. */
    public static function terug(): bool
    {
        $map = self::map();
        if (!is_file($map . '/plan.json') && is_file($map . '/vorige.json')) {
            rename($map . '/vorige.json', $map . '/plan.json');
        }
        $plan = json_decode((string) @file_get_contents($map . '/plan.json'), true);
        // Wat er nieuw bij kwam, eerst uitzetten. Anders meldt WordPress een plugin die er niet meer is.
        $actief = (array) get_option('active_plugins', []);
        foreach (is_array($plan) ? $plan['stappen'] : [] as $s) {
            if (!empty($s['nieuw'])) {
                $actief = array_values(array_filter($actief, static fn ($a): bool => !str_starts_with((string) $a, $s['naam'] . '/')));
            }
        }
        update_option('active_plugins', $actief);
        $goed = is_array($plan) && (require (is_file($map . '/noodherstel.php') ? $map . '/noodherstel.php' : __DIR__ . '/noodherstel.php'))($map);
        @unlink(ABSPATH . '.maintenance');
        if ($goed) {
            @unlink(self::vangnet());
            self::geheugenLeeg([]);
            foreach (glob($map . '/mislukt-*') ?: [] as $m) {
                self::weg($m);
            }
            self::weg($map . '/klaar');
        }
        return $goed;
    }

    public static function kanTerug(): bool
    {
        return is_file(self::map() . '/vorige.json') && is_dir(self::map() . '/oud');
    }

    public static function opruimen(): void
    {
        @unlink(self::vangnet());
        self::weg(self::map());
    }

    private static function maak(string $map): void
    {
        if (!is_dir($map) && !wp_mkdir_p($map)) {
            throw new Fout('De map ' . basename($map) . ' kon niet worden gemaakt.');
        }
    }

    private static function weg(string $map): void
    {
        if (!is_dir($map) || is_link($map)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($map, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($map);
    }
}
