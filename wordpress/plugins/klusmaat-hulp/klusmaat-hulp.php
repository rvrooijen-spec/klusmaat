<?php
/**
 * Plugin Name: Klusmaat Hulp
 * Description: Pagina's per klusvraag (/hulp/lekkage/), een zoekbalk die de juiste pagina en kop kiest, en een lijst van zoekvragen zonder antwoord.
 * Version: 0.1.1
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-hulp
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

spl_autoload_register(static function (string $klasse): void {
    $voor = 'Klusmaat\\Hulp\\';
    if (str_starts_with($klasse, $voor)) {
        $pad = __DIR__ . '/src/' . str_replace('\\', '/', substr($klasse, strlen($voor))) . '.php';
        if (is_file($pad)) {
            require $pad;
        }
    }
});

if (PHP_VERSION_ID >= 80100) {
    register_activation_hook(__FILE__, [\Klusmaat\Hulp\Pagina::class, 'activeer']);
    register_deactivation_hook(__FILE__, 'flush_rewrite_rules');
    add_action('plugins_loaded', static function (): void {
        if (!class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>Klusmaat Hulp heeft de plugin Klusmaat Core nodig en doet niets zonder.</p></div>';
            });
            return;
        }
        \Klusmaat\Hulp\Pagina::haken();
        if (is_admin()) {
            \Klusmaat\Hulp\Beheer::haken();
        }
    }, 21);
}
