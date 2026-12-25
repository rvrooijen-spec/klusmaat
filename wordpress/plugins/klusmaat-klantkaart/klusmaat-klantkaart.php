<?php
/**
 * Plugin Name: Klusmaat Klantkaart
 * Description: Eén pagina per klus met alle gegevens van de klant, voor de beheerder. Te openen met een eigen link, bijvoorbeeld vanuit Telegram. De knoppen werken pas na inloggen.
 * Version: 0.1.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-klantkaart
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (PHP_VERSION_ID >= 80100) {
    foreach (['Link', 'Opslag', 'Pagina'] as $klusmaat_klantkaart_deel) {
        require __DIR__ . '/src/' . $klusmaat_klantkaart_deel . '.php';
    }
    unset($klusmaat_klantkaart_deel);
    add_action('plugins_loaded', static function (): void {
        if (class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
            \Klusmaat\Klantkaart\Pagina::haken();
        }
    }, 22);
}
