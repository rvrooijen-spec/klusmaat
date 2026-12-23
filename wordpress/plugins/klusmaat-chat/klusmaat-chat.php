<?php
/**
 * Plugin Name: Klusmaat Chat
 * Description: Chat rechtsonder op de site. Vragen van bezoekers komen in Telegram op je telefoon; je antwoord daar verschijnt op de site. Instellen onder Klusmaat > Chat.
 * Version: 0.2.0
 * Author: Klusmaat
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-chat
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

const KLUSMAAT_CHAT_BESTAND = __FILE__;

spl_autoload_register(static function (string $klasse): void {
    $voor = 'Klusmaat\\Chat\\';
    if (str_starts_with($klasse, $voor)) {
        $pad = __DIR__ . '/src/' . str_replace('\\', '/', substr($klasse, strlen($voor))) . '.php';
        if (is_file($pad)) {
            require $pad;
        }
    }
});

register_activation_hook(__FILE__, [\Klusmaat\Chat\Koppeling::class, 'activeer']);
register_deactivation_hook(__FILE__, [\Klusmaat\Chat\Koppeling::class, 'deactiveer']);
add_action('plugins_loaded', static function (): void {
    if (!class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>Klusmaat Chat heeft de plugin Klusmaat Core nodig en doet niets zonder.</p></div>';
        });
        return;
    }
    \Klusmaat\Chat\Api::haken();
    \Klusmaat\Chat\Venster::haken();
    \Klusmaat\Chat\Koppeling::haken();
    if (is_admin()) {
        \Klusmaat\Chat\Beheer::haken();
    }
}, 21);
