<?php
/**
 * Plugin Name: Klusmaat Gesprekken
 * Description: Berichten tussen een klant en een klusser die zijn klus heeft opgepakt. De klant heeft geen account nodig: zijn link is genoeg.
 * Version: 0.1.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-gesprekken
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    define('KLUSMAAT_GESPREKKEN_BESTAND', __FILE__);
    foreach (['Instellingen', 'Opslag', 'Toegang', 'Api', 'Pagina', 'Seintje', 'Beheer', 'Start'] as $klusmaat_gesprekken_deel) {
        require __DIR__ . '/src/' . $klusmaat_gesprekken_deel . '.php';
    }
    unset($klusmaat_gesprekken_deel);
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
            \Klusmaat\Gesprekken\Start::haken();
        }
    }, 22);
    register_deactivation_hook(__FILE__, static function (): void {
        wp_unschedule_hook(\Klusmaat\Gesprekken\Seintje::HAAK);
    });
}
