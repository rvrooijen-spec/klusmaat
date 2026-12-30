<?php
/**
 * Plugin Name: Klusmaat Regels
 * Description: Voorwaarden, privacyverklaring en het meldformulier, zoals de ACM die van een online platform vraagt.
 * Version: 0.1.1
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-regels
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    foreach (['Teksten', 'Meldpunt', 'Beheer'] as $klusmaat_regels_deel) {
        require __DIR__ . '/src/' . $klusmaat_regels_deel . '.php';
    }
    unset($klusmaat_regels_deel);
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Besluit::class)) {
            \Klusmaat\Regels\Teksten::haken();
            \Klusmaat\Regels\Meldpunt::haken();
            \Klusmaat\Regels\Beheer::haken();
        }
    }, 24);
}
