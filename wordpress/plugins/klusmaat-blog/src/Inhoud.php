<?php
declare(strict_types=1);

namespace Klusmaat\Blog;

use Klusmaat\Core\Wp\WpCatalogus;

/**
 * Zet de meegeleverde artikelen (map artikelen/) eenmalig op de site. Een bestaand artikel wordt nooit overschreven,
 * en wat de beheerder weggooit komt niet terug.
 */
final class Inhoud
{
    private const OPTIE = 'klusmaat_blog_geplaatst';

    public static function haken(): void
    {
        add_action('init', [self::class, 'plaats'], 30);
    }

    public static function plaats(): void
    {
        $bestanden = glob(dirname(__DIR__) . '/artikelen/*.json') ?: [];
        $gedaan = get_option(self::OPTIE, []);
        $gedaan = is_array($gedaan) ? $gedaan : [];
        $nieuw = array_diff(array_map(static fn (string $f) => basename($f, '.json'), $bestanden), $gedaan);
        // Zonder soorten klussen (core nog niet klaar) proberen we het later opnieuw.
        if ($nieuw === [] || !term_exists('lekkage', WpCatalogus::KLUSTYPE) || get_transient(self::OPTIE . '_bezig')) {
            return;
        }
        set_transient(self::OPTIE . '_bezig', 1, 60);
        foreach ($nieuw as $slug) {
            $a = json_decode((string) file_get_contents(dirname(__DIR__) . '/artikelen/' . $slug . '.json'), true);
            if (!is_array($a) || empty($a['titel'])) {
                continue;
            }
            if (get_page_by_path($slug, OBJECT, Artikelen::TYPE) === null) {
                $tekst = implode('', array_map(static fn ($p) => '<p>' . esc_html((string) $p) . '</p>', (array) ($a['intro'] ?? [])));
                $id = wp_insert_post(['post_type' => Artikelen::TYPE, 'post_status' => 'publish', 'post_name' => $slug,
                    'post_title' => sanitize_text_field((string) $a['titel']), 'post_excerpt' => sanitize_text_field((string) ($a['uitleg'] ?? '')), 'post_content' => $tekst]);
                if (!$id || is_wp_error($id)) {
                    continue;
                }
                $g = Artikelen::schoon($a);
                update_post_meta($id, '_km_artikel', wp_slash($g));
                update_post_meta($id, '_km_soort', $g['soort']);
                $term = get_term_by('slug', sanitize_title((string) ($a['categorie'] ?? '')), WpCatalogus::KLUSTYPE);
                if ($term instanceof \WP_Term) {
                    wp_set_object_terms($id, [$term->term_id], WpCatalogus::KLUSTYPE);
                }
            }
            $gedaan[] = $slug;
        }
        update_option(self::OPTIE, $gedaan, false);
        delete_transient(self::OPTIE . '_bezig');
    }
}
