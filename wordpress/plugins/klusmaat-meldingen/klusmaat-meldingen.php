<?php
/**
 * Plugin Name: Klusmaat Meldingen
 * Description: Stuurt nieuwe klussen en nieuwe klussers naar Telegram, in het onderwerp Opdrachten, met knoppen om ze af te handelen. Gebruikt de koppeling van Klusmaat Chat.
 * Version: 0.1.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-meldingen
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    require __DIR__ . '/src/Wachtrij.php';
    require __DIR__ . '/src/Kaart.php';
    require __DIR__ . '/src/Start.php';
    register_deactivation_hook(__FILE__, static function (): void {
        wp_unschedule_hook(\Klusmaat\Meldingen\Wachtrij::HAAK);
    });
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
            \Klusmaat\Meldingen\Start::haken();
        }
    }, 22);
}
