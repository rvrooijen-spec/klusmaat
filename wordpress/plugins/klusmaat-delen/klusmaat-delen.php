<?php
/**
 * Plugin Name: Klusmaat Delen
 * Description: Deelknoppen (WhatsApp, Facebook, LinkedIn, X, e-mail, kopiëren) en voorbeeldkaartjes voor gedeelde links. Geen volgscripts.
 * Version: 0.2.2
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-delen
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    require __DIR__ . '/src/Knoppen.php';
    require __DIR__ . '/src/Meta.php';
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
            \Klusmaat\Delen\Knoppen::haken();
            \Klusmaat\Delen\Meta::haken();
        }
    }, 25);
}
