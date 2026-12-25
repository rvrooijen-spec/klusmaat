<?php
/**
 * Plugin Name: Klusmaat Chat
 * Description: Chat rechtsonder op de site. Vragen van bezoekers komen in Telegram op je telefoon; je antwoord daar verschijnt op de site. Regelt ook de knoppen en onderwerpen in Telegram. Instellen onder Klusmaat > Chat.
 * Version: 0.3.0
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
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
    // Andere plugins sturen de beheerder zo een bericht. Geeft true terug als Telegram het aannam.
    // Derde argument, mag weg: ['vak' => 'opdrachten'|'updates'|'chats', 'knoppen' => rijen van [tekst, code of adres, kleur?]].
    add_filter('klusmaat_beheer_bericht', static fn (bool $klaar, string $tekst, array $o = []): bool => $klaar
        || (\Klusmaat\Chat\Koppeling::klaar() && \Klusmaat\Chat\Onderwerpen::stuur((string) ($o['vak'] ?? 'updates'), mb_substr($tekst, 0, 3500), (array) ($o['knoppen'] ?? [])) > 0), 10, 3);
    // Namens wie handelt een knop in Telegram? Voor het logboek.
    add_filter('klusmaat_telegram_gebruiker', static fn (int $id): int => $id ?: \Klusmaat\Chat\Koppeling::gebruiker());
    if (is_admin()) {
        \Klusmaat\Chat\Beheer::haken();
    }
}, 21);
