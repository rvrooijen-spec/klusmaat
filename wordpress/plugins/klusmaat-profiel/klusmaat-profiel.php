<?php
/**
 * Plugin Name: Klusmaat Profiel
 * Description: Bedrijfsprofiel voor klussers: logo, verhaal, werkgebied, vakwerk en projecten met foto's. Met een eigen pagina op /bedrijf/naam/.
 * Version: 0.1.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-profiel
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    foreach (['Gegevens', 'Bewerken', 'Pagina', 'Beheer', 'Start'] as $deel) {
        require __DIR__ . '/src/' . $deel . '.php';
    }
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Beeld::class)) {
            \Klusmaat\Profiel\Start::haken();
        } else {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>Klusmaat Profiel heeft Klusmaat Core 0.4.0 of nieuwer nodig.</p></div>';
            });
        }
    }, 20);
    register_deactivation_hook(__FILE__, static function (): void {
        delete_option('klusmaat_profiel_versie');
        flush_rewrite_rules(false);
    });
}
