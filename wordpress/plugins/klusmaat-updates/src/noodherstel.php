<?php
/**
 * Zet de vorige versie terug aan de hand van plan.json. Gebruikt niets van WordPress, want dit draait ook als de site plat ligt.
 * Geeft een functie terug: true = alles staat weer op zijn plek.
 */
return static function (string $map): bool {
    $plan = json_decode((string) @file_get_contents($map . '/plan.json'), true);
    if (!is_array($plan) || !isset($plan['stappen']) || !is_array($plan['stappen'])) {
        return false;
    }
    $goed = true;
    foreach (array_reverse($plan['stappen']) as $i => $s) {
        $doel = (string) $s['doel'];
        $oud = (string) $s['oud'];
        $weg = $map . '/mislukt-' . $i . '-' . basename($doel);
        if (is_dir($oud)) {
            if (is_dir($doel) && !@rename($doel, $weg)) {
                $goed = false;
                continue;
            }
            $goed = @rename($oud, $doel) && $goed;
        } elseif (!empty($s['nieuw']) && is_dir($doel)) {
            // Stond er nog niet, dus hoort er ook niet te blijven staan.
            $goed = @rename($doel, $weg) && $goed;
        }
        if (function_exists('opcache_invalidate') && is_dir($doel)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($doel, FilesystemIterator::SKIP_DOTS)) as $f) {
                if (str_ends_with((string) $f, '.php')) {
                    @opcache_invalidate((string) $f, true);
                }
            }
        }
    }
    if ($goed) {
        @unlink($map . '/plan.json');
    }
    return $goed;
};
