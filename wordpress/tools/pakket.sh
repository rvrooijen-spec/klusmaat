#!/usr/bin/env bash
# Maakt één zip die je in WordPress uploadt bij Plugins > Plugin toevoegen > Plugin uploaden.
# Bij activeren zet hij het thema en alle Klusmaat-plugins op hun plek en schakelt zichzelf uit.
# Gebruik: bash wordpress/tools/pakket.sh <uitvoer.zip>
set -euo pipefail
UIT="$(realpath -m "${1:?Geef een zipnaam op}")"
W="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
D="$T/klusmaat-installatie"; mkdir -p "$D/pakket"
cp -r "$W/plugins" "$D/pakket/plugins"
mkdir "$D/pakket/themes"; cp -r "$W/themes/klusmaat-theme" "$D/pakket/themes/"
rm -rf "$D"/pakket/plugins/*/tools "$D"/pakket/themes/*/tools
cat > "$D/klusmaat-installatie.php" <<'PHP'
<?php
/**
 * Plugin Name: Klusmaat Installatie
 * Description: Zet bij het activeren het thema en alle Klusmaat-plugins op hun plek en schakelt zichzelf daarna uit. Verwijder deze plugin als hij klaar is.
 * Version: 1.3.0
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 */

defined('ABSPATH') || exit;

register_activation_hook(__FILE__, static function (): void {
    global $wp_filesystem;
    // Onthoud welke plugins er nog niet stonden. Bij een update zet hij die straks zelf aan.
    $nieuw = [];
    if (is_plugin_active('klusmaat-core/klusmaat-core.php')) {
        foreach (['updates', 'fotos', 'profiel', 'beoordelingen'] as $n) {
            if (!is_file(WP_PLUGIN_DIR . "/klusmaat-$n/klusmaat-$n.php")) {
                $nieuw[] = "klusmaat-$n/klusmaat-$n.php";
            }
        }
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    if (!WP_Filesystem()) {
        wp_die('WordPress mag hier zelf geen bestanden schrijven. Pak de zip dan uit via Bestandsbeheer bij je hosting.');
    }
    $bron = __DIR__ . '/pakket/';
    foreach (['plugins' => WP_PLUGIN_DIR, 'themes' => get_theme_root()] as $soort => $doel) {
        foreach ((array) glob($bron . $soort . '/klusmaat-*', GLOB_ONLYDIR) as $map) {
            $r = copy_dir($map, $doel . '/' . basename($map));
            if ($r === false || is_wp_error($r)) {
                wp_die('Kopiëren lukte niet: ' . esc_html(basename($map)) . '. ' . (is_wp_error($r) ? esc_html($r->get_error_message()) : ''));
            }
        }
    }
    // Anders kan de server nog even de oude code uit zijn geheugen draaien.
    if (function_exists('wp_opcache_invalidate_directory')) {
        wp_opcache_invalidate_directory(WP_PLUGIN_DIR);
        wp_opcache_invalidate_directory(get_theme_root());
    }
    wp_clean_plugins_cache();
    wp_clean_themes_cache();
    set_transient('klusmaat_installatie', ['nieuw' => $nieuw], 300);
});

add_action('admin_init', static function (): void {
    if ($t = get_transient('klusmaat_installatie')) {
        deactivate_plugins(plugin_basename(__FILE__));
        delete_transient('klusmaat_installatie');
        $aan = [];
        foreach (is_array($t) ? $t['nieuw'] : [] as $p) {
            if (!is_wp_error(activate_plugin($p))) {
                $aan[] = get_file_data(WP_PLUGIN_DIR . '/' . $p, ['n' => 'Plugin Name'])['n'];
            }
        }
        add_action('admin_notices', static function () use ($aan): void {
            echo '<div class="notice notice-success"><p>Klusmaat is bijgewerkt. Wat al aan stond, blijft aan.' . ($aan ? ' Nieuw en meteen aangezet: ' . esc_html(implode(', ', $aan)) . '.' : ' Eerste installatie? Activeer dan nu de Klusmaat-plugins en het thema.') . '</p></div>';
        });
    }
});
PHP
php -l "$D/klusmaat-installatie.php" >/dev/null
rm -f "$UIT"; (cd "$T" && zip -qr "$UIT" klusmaat-installatie)
echo "Klaar: $UIT ($(du -h "$UIT" | cut -f1))"
