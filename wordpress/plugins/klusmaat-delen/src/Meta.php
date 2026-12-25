<?php
declare(strict_types=1);

namespace Klusmaat\Delen;

/**
 * Titel, beschrijving en voorbeeldkaartje (Open Graph) voor gedeelde links en zoekresultaten.
 * Staat er een SEO-plugin aan, dan doet deze klasse niets: twee keer dezelfde tags is slechter dan één keer.
 */
final class Meta
{
    public const HOME_TITEL = 'Klus laten doen in Roosendaal en Bergen op Zoom | Klusmaat';
    public const HOME_TEKST = 'Zet je klus op de werkbon. Goedgekeurde klussers uit Roosendaal, Bergen op Zoom en omgeving nemen contact op. Gratis voor jou.';

    public static function haken(): void
    {
        if (self::seoPlugin()) {
            // De SEO-plugin doet de gewone pagina's. Op vak- en plaatspagina's stapt die opzij (klusmaat-vindbaar),
            // dus daar zet deze klasse het voorbeeldkaartje.
            add_action('wp_head', static function (): void {
                if ((string) get_query_var('km_lp') !== '') {
                    self::kop();
                } elseif (is_singular('klusmaat_artikel') && self::rankMathZonderArtikelSchema()) {
                    // Rank Math zet standaard geen artikel-schema bij dit berichttype: dan doet deze klasse dat.
                    self::schema(['url' => (string) get_permalink(), 'tekst' => '', 'beeld' => 'hero', 'soort' => 'article'], self::beeld('hero'));
                }
            }, 2);
            return;
        }
        add_filter('pre_get_document_title', [self::class, 'titel'], 9);
        add_action('wp_head', [self::class, 'kop'], 2);
    }

    private static function rankMathZonderArtikelSchema(): bool
    {
        return defined('RANK_MATH_VERSION') && class_exists(\RankMath\Helper::class)
            && in_array((string) \RankMath\Helper::get_settings('titles.pt_klusmaat_artikel_default_rich_snippet'), ['', 'off'], true);
    }

    private static function seoPlugin(): bool
    {
        return defined('RANK_MATH_VERSION') || defined('WPSEO_VERSION') || defined('SEOPRESS_VERSION') || defined('SLIM_SEO_DIR');
    }

    public static function titel(string $t): string
    {
        // Niet dezelfde titel als /klusser/: de home gaat over alle klussen, die pagina over de allround klusser.
        return is_front_page() ? self::HOME_TITEL : $t;
    }

    /** De beschrijving die deze klasse voor de huidige pagina zou geven, of ''. Ook bruikbaar naast een SEO-plugin. */
    public static function tekst(): string
    {
        $p = self::pagina();
        return $p['tekst'] ?? '';
    }

    /** @return array{url:string,tekst:string,beeld:string,soort:string}|null Null voor pagina's die niet gedeeld horen te worden. */
    private static function pagina(): ?array
    {
        // Een andere plugin kan zijn eigen pagina beschrijven: ['url','tekst','beeld','soort'], of false voor een privépagina.
        $eigen = apply_filters('klusmaat_deel_pagina', null);
        if ($eigen !== null) {
            return is_array($eigen) && !is_404() ? $eigen : null;
        }
        if (is_404() || is_search() || (string) get_query_var('km_hulp') !== '' || is_page(['werkbon', 'mijn-klus', 'mijn-klussen', 'inloggen'])) {
            return null;
        }
        $p = ['url' => '', 'tekst' => '', 'beeld' => 'hero', 'soort' => 'website'];
        $beroep = (string) get_query_var('km_lp');
        if (is_front_page()) {
            $p['url'] = home_url('/');
            $p['tekst'] = self::HOME_TEKST;
        } elseif ($beroep !== '' && class_exists(\Klusmaat\Lokaal\Pagina::class)) {
            $plaats = (string) get_query_var('km_pl');
            $p['url'] = \Klusmaat\Lokaal\Pagina::url($beroep, $plaats !== '' ? $plaats : null);
            $soort = \Klusmaat\Lokaal\Gegevens::soort($beroep);
            $p['beeld'] = $soort ? sanitize_title($soort['naam']) : 'hero';
        } elseif (is_singular('klusmaat_artikel')) {
            $p['url'] = (string) get_permalink();
            $p['tekst'] = wp_strip_all_tags(get_the_excerpt());
            $p['soort'] = 'article';
        } elseif (is_singular()) {
            $p['url'] = (string) get_permalink();
            if (is_page('klusser-worden')) {
                $p['tekst'] = 'Klusser in de buurt van Roosendaal of Bergen op Zoom? Meld je aan en pak klussen op die bij je passen.';
                $p['beeld'] = 'gereedschap';
            } elseif ((int) get_option('klusmaat_blog_pagina', 0) === get_queried_object_id()) {
                $p['tekst'] = 'Stappenplannen en tips om zelf te klussen. Doe het zelf als het kan, en vraag hulp als het moet.';
            } else {
                $p['tekst'] = self::samenvatting((int) get_queried_object_id());
            }
        } else {
            return null;
        }
        return $p;
    }

    /** Beschrijving voor een gewone pagina: het eigen uittreksel, anders het begin van de tekst (onder 155 tekens). */
    private static function samenvatting(int $id): string
    {
        $post = get_post($id);
        if (!$post) {
            return '';
        }
        $tekst = has_excerpt($id) ? (string) $post->post_excerpt : (string) $post->post_content;
        $tekst = trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags(strip_shortcodes(excerpt_remove_blocks($tekst)))));
        if (mb_strlen($tekst) <= 155) {
            return $tekst;
        }
        $kort = mb_substr($tekst, 0, 152);
        $kort = (string) preg_replace('/\s+\S*$/u', '', $kort);
        return rtrim($kort, ' ,.;:') . '...';
    }

    public static function kop(): void
    {
        $p = self::pagina();
        if ($p === null) {
            return;
        }
        $titel = wp_strip_all_tags(wp_get_document_title());
        $lokaal = (string) get_query_var('km_lp') !== ''; // die plugin schrijft zelf beschrijving, canonical en schema
        if (!$lokaal && $p['tekst'] !== '') {
            echo '<meta name="description" content="' . esc_attr($p['tekst']) . '">' . "\n";
        }
        if (!$lokaal && is_front_page() && !is_singular()) {
            echo '<link rel="canonical" href="' . esc_url($p['url']) . '">' . "\n";
        }
        $og = ['og:type' => $p['soort'], 'og:locale' => 'nl_NL', 'og:site_name' => 'Klusmaat', 'og:title' => $titel, 'og:description' => $p['tekst'], 'og:url' => $p['url']];
        $beeld = self::deelbeeld($p['url']) ?? self::beeld($p['beeld']);
        if ($beeld !== null) {
            [$og['og:image'], $og['og:image:width'], $og['og:image:height']] = $beeld;
        }
        foreach ($og as $k => $v) {
            if ((string) $v !== '') {
                echo '<meta property="' . esc_attr($k) . '" content="' . esc_attr((string) $v) . '">' . "\n";
            }
        }
        if ($beeld !== null) {
            echo '<meta property="og:image:alt" content="' . esc_attr($titel) . '">' . "\n";
        }
        echo '<meta name="twitter:card" content="' . ($beeld !== null ? 'summary_large_image' : 'summary') . '">' . "\n";
        self::schema($p, $beeld);
    }

    /**
     * Plaatje met titel voor deze pagina (assets/deel/pagina/...). Pagina's zonder eigen plaatje krijgen de vakfoto.
     * @return array{0:string,1:int,2:int}|null
     */
    public static function deelbeeld(string $url): ?array
    {
        $pad = trim(substr($url, strlen(home_url('/'))), '/');
        $sleutel = $pad === '' ? 'home' : str_replace('/', '-', $pad);
        if (str_starts_with($sleutel, 'blog-') && is_singular('klusmaat_artikel') && get_post_thumbnail_id()) {
            return self::beeld('hero'); // uitgelichte afbeelding gaat voor
        }
        $vak = ['schilder' => 'schilderwerk', 'loodgieter' => 'loodgieterswerk', 'tuinman' => 'tuinwerk', 'elektricien' => 'elektra', 'monteur' => 'montage'];
        $eerste = explode('-', $sleutel)[0];
        if (str_starts_with($sleutel, 'hulp-') && class_exists(\Klusmaat\Hulp\Vragen::class)) {
            $eerste = \Klusmaat\Hulp\Vragen::LIJST[substr($sleutel, 5)]['vak'] ?? '';
        }
        foreach (["pagina/$sleutel", $vak[$eerste] ?? 'hero'] as $n) {
            if (preg_match('#^[a-z0-9/-]+$#', $n) && is_readable(get_theme_file_path("assets/deel/$n.jpg"))) {
                return [get_theme_file_uri("assets/deel/$n.jpg"), 1200, 630];
            }
        }
        return null;
    }

    /** @return array{0:string,1:int,2:int}|null Eigen uitgelichte afbeelding, anders het deelbeeld (JPEG) uit het thema. */
    private static function beeld(string $naam): ?array
    {
        if (is_singular('klusmaat_artikel') && ($id = get_post_thumbnail_id())) {
            $b = wp_get_attachment_image_src((int) $id, 'large');
            if ($b) {
                return [(string) $b[0], (int) $b[1], (int) $b[2]];
            }
        }
        foreach ([$naam, 'hero'] as $n) {
            if (preg_match('/^[a-z0-9-]+$/', $n) && is_readable(get_theme_file_path("assets/deel/$n.jpg"))) {
                return [get_theme_file_uri("assets/deel/$n.jpg"), 1200, 630];
            }
        }
        return null;
    }

    private static function schema(array $p, ?array $beeld): void
    {
        $org = ['@type' => 'Organization', '@id' => home_url('/#organisatie'), 'name' => 'Klusmaat', 'url' => home_url('/')];
        if (is_front_page()) {
            $org['areaServed'] = array_map(static fn (string $n) => ['@type' => 'City', 'name' => $n], ['Roosendaal', 'Bergen op Zoom']);
            $graaf = [$org, ['@type' => 'WebSite', 'name' => 'Klusmaat', 'url' => home_url('/'), 'inLanguage' => 'nl-NL', 'publisher' => ['@id' => $org['@id']]]];
        } elseif ($p['soort'] === 'article') {
            $a = ['@type' => 'BlogPosting', 'headline' => wp_strip_all_tags(get_the_title()), 'url' => $p['url'], 'datePublished' => get_the_date('c'), 'dateModified' => get_the_modified_date('c'), 'inLanguage' => 'nl-NL', 'author' => $org, 'publisher' => $org];
            if ($beeld !== null) {
                $a['image'] = $beeld[0];
            }
            $graaf = [$a];
        } else {
            return;
        }
        echo '<script type="application/ld+json">' . wp_json_encode(['@context' => 'https://schema.org', '@graph' => $graaf], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
    }
}
