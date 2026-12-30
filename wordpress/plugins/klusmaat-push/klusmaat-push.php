<?php
/**
 * Plugin Name: Klusmaat Push
 * Description: Klussers krijgen een melding op hun telefoon of computer bij een nieuwe klus en als een klant hen kiest. Zonder app en zonder dienst van een ander.
 * Version: 0.1.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-push
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('KLUSMAAT_PUSH_BESTAND', __FILE__);

if (PHP_VERSION_ID >= 80100) {
    foreach (['Opslag', 'Verzender', 'Dashboard', 'Start'] as $klusmaat_push_deel) {
        require __DIR__ . '/src/' . $klusmaat_push_deel . '.php';
    }
    unset($klusmaat_push_deel);
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Plugin::class) && method_exists(\Klusmaat\Core\Wp\Plugin::class, 'passend')) {
            \Klusmaat\Push\Start::haken();
        }
    }, 24);
}
