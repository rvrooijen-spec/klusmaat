<?php
/**
 * Plugin Name: Klusmaat Beoordelingen
 * Description: Klanten beoordelen de klusser na een gesloten klus. Met een drempel: zakt een klusser eronder, dan krijgen jij en de klusser bericht. Alles instelbaar onder Klusmaat > Beoordelingen.
 * Version: 0.1.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-beoordelingen
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    foreach (['Instellingen', 'Opslag', 'Formulier', 'Tonen', 'Beheer', 'Start'] as $deel) {
        require __DIR__ . '/src/' . $deel . '.php';
    }
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Beeld::class)) {
            \Klusmaat\Beoordelingen\Start::haken();
        } else {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>Klusmaat Beoordelingen heeft Klusmaat Core 0.4.0 of nieuwer nodig.</p></div>';
            });
        }
    }, 20);
    register_deactivation_hook(__FILE__, static function (): void {
        wp_unschedule_hook('klusmaat_beoordeling_vraag');
    });
}
