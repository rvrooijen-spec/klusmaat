<?php
declare(strict_types=1);

namespace Klusmaat\Lokaal;

use Klusmaat\Core\Wp\WpCatalogus;

final class Start
{
    public const VERSIE = '0.3.0';
    private const OPTIE_VERSIE = 'klusmaat_lokaal_versie';

    /** @var array<int,string> */
    private static array $oudeSlug = [];

    public static function start(): void
    {
        add_action('plugins_loaded', [self::class, 'opstarten'], 20);
    }

    public static function opstarten(): void
    {
        if (!class_exists(\Klusmaat\Core\Wp\Plugin::class)) {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>Klusmaat Lokaal heeft de plugin Klusmaat Core nodig en doet niets zonder.</p></div>';
            });
            return;
        }
        add_action('init', [Pagina::class, 'regels'], 6);
        // Slug van een plaats gewijzigd: onthoud de oude en verhuis daarna de teksten.
        add_action('edit_terms', static function (int $id, string $tax): void {
            $t = $tax === WpCatalogus::PLAATS ? get_term($id, $tax) : null;
            self::$oudeSlug[$id] = $t instanceof \WP_Term ? $t->slug : '';
        }, 10, 2);
        add_action('edited_' . WpCatalogus::PLAATS, static function (int $id): void {
            $t = get_term($id, WpCatalogus::PLAATS);
            if ($t instanceof \WP_Term) {
                Gegevens::hernoem(self::$oudeSlug[$id] ?? '', $t->slug);
            }
        });
        // Status van een klusser gewijzigd: tel meteen opnieuw hoeveel klussers er per plaats en vak zijn.
        add_action('klusmaat_klusser_status_gewijzigd', [Gegevens::class, 'vergeetTelling']);
        add_action('klusmaat_klusser_pauze_gewijzigd', [Gegevens::class, 'vergeetTelling']);
        add_action('klusmaat_klusser_gewijzigd', [Gegevens::class, 'vergeetTelling']);
        Pagina::haken();
        Sitemap::haken();
        if (is_admin()) {
            Beheer::haken();
        }
        if (get_option(self::OPTIE_VERSIE) !== self::VERSIE) {
            add_action('init', [self::class, 'activeer'], 20);
        }
    }

    public static function activeer(): void
    {
        Pagina::regels();
        if (!Pagina::sjabloonId()) {
            wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Lokaal', 'post_name' => Pagina::SJABLOON, 'post_content' => '']);
        }
        Teksten::vulAan();
        flush_rewrite_rules(false);
        update_option(self::OPTIE_VERSIE, self::VERSIE, false);
    }

    public static function deactiveer(): void
    {
        flush_rewrite_rules(false);
    }
}
