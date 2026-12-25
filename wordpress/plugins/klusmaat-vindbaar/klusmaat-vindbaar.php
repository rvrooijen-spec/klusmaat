<?php
/**
 * Plugin Name: Klusmaat Vindbaar
 * Description: Koppelt Klusmaat aan zoekmachines en advertenties: verificatie voor Google Search Console en Bing, IndexNow (nieuwe pagina's meteen bij Bing en de zoekmachines achter ChatGPT en Copilot), Google-tag met toestemmingsmodus, metingen van werkbonnen en aanmeldingen zonder persoonsgegevens, en samenwerking met Rank Math. Instellen onder Klusmaat > Vindbaar.
 * Version: 0.1.1
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Requires PHP: 8.1
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-vindbaar
 */

defined('ABSPATH') || exit;

require __DIR__ . '/src/Instellingen.php';
require __DIR__ . '/src/IndexNow.php';
require __DIR__ . '/src/Tag.php';
require __DIR__ . '/src/RankMath.php';
require __DIR__ . '/src/Beheer.php';

register_activation_hook(__FILE__, [\Klusmaat\Vindbaar\IndexNow::class, 'activeer']);
register_deactivation_hook(__FILE__, 'flush_rewrite_rules');

add_action('plugins_loaded', static function (): void {
    \Klusmaat\Vindbaar\IndexNow::haken();
    \Klusmaat\Vindbaar\Tag::haken();
    \Klusmaat\Vindbaar\RankMath::haken();
    \Klusmaat\Vindbaar\Beheer::haken();
    // Verificatie voor Search Console en Bing Webmaster Tools.
    add_action('wp_head', [\Klusmaat\Vindbaar\Instellingen::class, 'verificatie'], 1);
    // Klusmaat gebruikt geen gewone berichten: die horen niet in de sitemap (alleen "Hello world!" van WordPress).
    add_filter('wp_sitemaps_post_types', static function (array $types): array {
        unset($types['post']);
        return $types;
    });
    // De datum van de laatste wijziging in de WordPress-sitemap, zodat zoekmachines weten wat opnieuw moet.
    add_filter('wp_sitemaps_posts_entry', static function (array $regel, \WP_Post $post): array {
        $regel['lastmod'] = (string) get_post_modified_time(DATE_W3C, true, $post);
        return $regel;
    }, 10, 2);
});
