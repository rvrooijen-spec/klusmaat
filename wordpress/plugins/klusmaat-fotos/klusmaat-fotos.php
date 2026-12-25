<?php
/**
 * Plugin Name: Klusmaat Foto's
 * Description: Klanten voegen foto's toe aan hun werkbon. Alleen klussers die de klus oppakken zien ze. Locatiegegevens worden gewist en de foto's verdwijnen na het sluiten van de klus.
 * Version: 0.1.1
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-fotos
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    require __DIR__ . '/src/Opslag.php';
    require __DIR__ . '/src/Fotos.php';
    register_deactivation_hook(__FILE__, static function (): void {
        wp_clear_scheduled_hook('klusmaat_fotos_opruimen');
    });
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Beeld::class)) {
            \Klusmaat\Fotos\Fotos::haken();
        } else {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>Klusmaat Foto\'s heeft Klusmaat Core 0.4.0 of nieuwer nodig.</p></div>';
            });
        }
    }, 20);
}
