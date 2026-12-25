<?php
/**
 * Plugin Name: Klusmaat Updates
 * Description: Haalt nieuwe versies van het thema en de Klusmaat-plugins op uit GitHub, zet ze erop en controleert of de site het nog doet. Zo niet, dan komt de vorige versie terug. Zie Klusmaat > Updates.
 * Version: 0.3.1
 * Author: Klusmaat
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Text Domain: klusmaat-updates
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// Bewust zonder Requires Plugins: is een andere Klusmaat-plugin stuk, dan moet juist deze nog werken.
if (PHP_VERSION_ID >= 80100) {
    // Alles meteen laden: tijdens een update worden ook deze bestanden vervangen.
    foreach (['Bron', 'Wissel', 'Proef', 'Stand', 'Bijwerker', 'Toegang', 'Telegram', 'Beheer'] as $klusmaat_updates_deel) {
        require_once __DIR__ . '/src/' . $klusmaat_updates_deel . '.php';
    }
    unset($klusmaat_updates_deel);
    \Klusmaat\Updates\Proef::haken();
    \Klusmaat\Updates\Bijwerker::haken();
    \Klusmaat\Updates\Toegang::haken();
    \Klusmaat\Updates\Telegram::haken();
    if (is_admin()) {
        \Klusmaat\Updates\Beheer::haken();
    }
    register_deactivation_hook(__FILE__, static function (): void {
        wp_clear_scheduled_hook(\Klusmaat\Updates\Bijwerker::CRON);
        wp_clear_scheduled_hook(\Klusmaat\Updates\Bijwerker::NU);
        wp_unschedule_hook(\Klusmaat\Updates\Telegram::TAAK);
    });
}
