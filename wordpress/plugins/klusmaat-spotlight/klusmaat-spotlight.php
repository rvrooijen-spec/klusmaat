<?php
/**
 * Plugin Name: Klusmaat Spotlight
 * Description: Een klusser huurt de bovenste plek in de lijst met klussers op een vak- en plaatspagina. Altijd herkenbaar als betaalde positie. Betalen gaat voorlopig buiten de site om.
 * Version: 0.1.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core, klusmaat-profiel
 * Text Domain: klusmaat-spotlight
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    foreach (['Instellingen', 'Opslag', 'Plekken', 'Tonen', 'Klusser', 'Beheer', 'Start'] as $klusmaat_spotlight_deel) {
        require __DIR__ . '/src/' . $klusmaat_spotlight_deel . '.php';
    }
    unset($klusmaat_spotlight_deel);
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Plugin::class) && class_exists(\Klusmaat\Profiel\Pagina::class) && method_exists(\Klusmaat\Profiel\Pagina::class, 'klussersVoor')) {
            \Klusmaat\Spotlight\Start::haken();
        }
    }, 24);
}
