<?php
declare(strict_types=1);

namespace Klusmaat\Vindbaar;

/**
 * Samenwerking met Rank Math, de SEO-plugin uit het plan. Getest met de gratis Rank Math op WordPress 6.9.
 *
 * Zonder deze brug gaat het mis zodra Rank Math aan staat:
 * - Rank Math haalt alle robots-regels van WordPress weg. Werkbon, inloggen en plaatspagina's zonder klusser
 *   kregen daardoor "index". Hier gaan de regels van de Klusmaat-plugins weer mee.
 * - Op vak-, plaats- en hulppagina's wees de canonical van Rank Math naar /lokaal/ of /hulp/. Google zou al die
 *   pagina's dan als kopie zien. Op die pagina's doet Rank Math nu niets; de Klusmaat-plugins schrijven ze zelf.
 * - De sitemap van Rank Math miste die pagina's en had juist de privépagina's. Dat is hier rechtgezet.
 * - De home kreeg de slogan als titel. Zolang de standaard van Rank Math niet is aangepast, krijgt de home de
 *   titel en beschrijving van Klusmaat.
 */
final class RankMath
{
    public static function haken(): void
    {
        if (!defined('RANK_MATH_VERSION')) {
            return;
        }
        add_filter('rank_math/sitemap/providers', [self::class, 'aanbieders']);
        add_filter('rank_math/sitemap/entry', [self::class, 'sitemapRegel'], 10, 3);
        add_filter('rank_math/frontend/robots', [self::class, 'robots'], 99);
        add_filter('rank_math/frontend/title', [self::class, 'homeTitel'], 20);
        add_filter('rank_math/frontend/description', [self::class, 'homeBeschrijving'], 20);
        add_action('wp_head', [self::class, 'stapOpzij'], 0);
        // Klusmaat gebruikt geen gewone berichten, categorieën of tags: die horen niet in Google.
        add_filter('rank_math/sitemap/exclude_post_type', static fn ($uit, $type) => $type === 'post' ? true : $uit, 10, 2);
        add_filter('rank_math/sitemap/exclude_taxonomy', static fn ($uit, $tax) => in_array($tax, ['category', 'post_tag', 'post_format'], true) ? true : $uit, 10, 2);
        // Een goedgekeurde klusser kan plaatspagina's indexeerbaar maken: dan moet de bewaarde sitemap opnieuw.
        add_action('klusmaat_klusser_status_gewijzigd', [self::class, 'sitemapVernieuwen']);
        add_action('update_option_klusmaat_lokaal', [self::class, 'sitemapVernieuwen']);
    }

    public static function sitemapVernieuwen(): void
    {
        if (class_exists(\RankMath\Sitemap\Cache::class) && is_callable([\RankMath\Sitemap\Cache::class, 'invalidate_storage'])) {
            \RankMath\Sitemap\Cache::invalidate_storage();
        }
    }

    /** Is dit een pagina van klusmaat-lokaal of klusmaat-hulp (ook de sjabloonpagina's /lokaal/ en /hulp/)? */
    public static function eigenPagina(): bool
    {
        return (string) get_query_var('km_lp') !== '' || (string) get_query_var('km_hulp') !== '' || is_page(['lokaal', 'hulp']);
    }

    /** Wat de Klusmaat-plugins zelf over robots zeggen, ook al heeft Rank Math hun filters weggehaald. */
    public static function klusmaatRobots(): array
    {
        $r = [];
        foreach ([
            [\Klusmaat\Core\Wp\Plugin::class, 'robots'],
            [\Klusmaat\Blog\Artikelen::class, 'robots'],
            [\Klusmaat\Lokaal\Pagina::class, 'robots'],
            [\Klusmaat\Hulp\Pagina::class, 'robots'],
        ] as $cb) {
            if (class_exists($cb[0]) && is_callable($cb)) {
                $r = (array) $cb($r);
            }
        }
        return $r;
    }

    /** @param array<string,string> $robots Rank Math: ['index' => 'index', 'follow' => 'follow', ...] */
    public static function robots(array $robots): array
    {
        if (!empty(self::klusmaatRobots()['noindex']) || is_category() || is_tag() || is_author() || is_date()) {
            $robots['index'] = 'noindex';
            $robots['follow'] = 'follow';
            unset($robots['max-snippet'], $robots['max-image-preview'], $robots['max-video-preview']);
            return $robots;
        }
        // Google en AI-overzichten mogen indexeerbare pagina's volledig citeren.
        $robots += ['max-snippet' => 'max-snippet:-1', 'max-image-preview' => 'max-image-preview:large'];
        return $robots;
    }

    /** Op eigen pagina's laat Rank Math de kop over aan de Klusmaat-plugins, op de titeltag na. */
    public static function stapOpzij(): void
    {
        if (!self::eigenPagina()) {
            return;
        }
        remove_all_actions('rank_math/head');
        add_action('rank_math/head', '_wp_render_title_tag', 1);
        add_action('rank_math/head', static function (): void {
            $r = self::klusmaatRobots();
            if (empty($r['noindex'])) {
                $r += ['max-snippet' => '-1', 'max-image-preview' => 'large'];
            }
            $delen = [];
            foreach ($r as $k => $v) {
                $delen[] = $v === true ? $k : $k . ':' . $v;
            }
            if ($delen !== []) {
                echo '<meta name="robots" content="' . esc_attr(implode(', ', $delen)) . '">' . "\n";
            }
        }, 10);
    }

    private static function standaardHome(): bool
    {
        if (!is_front_page() || !class_exists(\RankMath\Helper::class)) {
            return false;
        }
        $voorpagina = (int) get_option('page_on_front');
        if (get_option('show_on_front') === 'page' && $voorpagina) {
            return (string) get_post_meta($voorpagina, 'rank_math_title', true) === '';
        }
        $t = (string) \RankMath\Helper::get_settings('titles.homepage_title');
        return $t === '' || $t === '%sitename% %page% %sep% %sitedesc%';
    }

    public static function homeTitel(mixed $t): mixed
    {
        return self::standaardHome() && class_exists(\Klusmaat\Delen\Meta::class) ? \Klusmaat\Delen\Meta::HOME_TITEL : $t;
    }

    public static function homeBeschrijving(mixed $d): mixed
    {
        // Een pagina zonder eigen beschrijving in Rank Math krijgt die van Klusmaat (blog, klusser worden, contact).
        if (!self::standaardHome()) {
            return trim((string) $d) === '' && class_exists(\Klusmaat\Delen\Meta::class) ? \Klusmaat\Delen\Meta::tekst() : $d;
        }
        if (!class_exists(\Klusmaat\Delen\Meta::class)) {
            return $d;
        }
        $voorpagina = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
        $eigen = $voorpagina ? (string) get_post_meta($voorpagina, 'rank_math_description', true) : (string) \RankMath\Helper::get_settings('titles.homepage_description');
        return $eigen !== '' ? $d : \Klusmaat\Delen\Meta::HOME_TEKST;
    }

    /** Privépagina's en de sjabloonpagina's /lokaal/ en /hulp/ horen niet in de sitemap. */
    public static function sitemapRegel(mixed $regel, string $soort = '', mixed $object = null): mixed
    {
        // Rank Math geeft hier een eigen object met de velden van de database, geen WP_Post.
        if ($soort !== 'post' || !is_object($object) || ($object->post_type ?? '') !== 'page') {
            return $regel;
        }
        if (in_array($object->post_name, ['lokaal', 'hulp'], true)) {
            return false;
        }
        $paginas = get_option('klusmaat_paginas', []);
        foreach (['werkbon', 'mijn_klus', 'inloggen', 'dashboard'] as $k) {
            if (is_array($paginas) && (int) ($paginas[$k] ?? 0) === (int) $object->ID) {
                return false;
            }
        }
        return $regel;
    }

    /** @param array<int,object> $lijst */
    public static function aanbieders(array $lijst): array
    {
        if (!interface_exists(\RankMath\Sitemap\Providers\Provider::class)) {
            return $lijst;
        }
        $bronnen = [];
        if (class_exists(\Klusmaat\Lokaal\Sitemap::class)) {
            $bronnen['klusmaat-lokaal'] = static fn (): array => (new \Klusmaat\Lokaal\Sitemap())->get_url_list(1);
        }
        if (class_exists(\Klusmaat\Hulp\Sitemap::class)) {
            $bronnen['klusmaat-hulp'] = static fn (): array => (new \Klusmaat\Hulp\Sitemap())->get_url_list(1);
        }
        foreach ($bronnen as $soort => $bron) {
            $lijst[] = new class ($soort, $bron) implements \RankMath\Sitemap\Providers\Provider {
                /** @var callable */
                private $bron;

                public function __construct(private string $soort, callable $bron)
                {
                    $this->bron = $bron;
                }

                public function handles_type($type)
                {
                    return $type === $this->soort;
                }

                public function get_index_links($max_entries)
                {
                    if (($this->bron)() === []) {
                        return [];
                    }
                    return [['loc' => \RankMath\Sitemap\Router::get_base_url($this->soort . '-sitemap.xml'), 'lastmod' => '@' . time()]];
                }

                public function get_sitemap_links($type, $max_entries, $current_page)
                {
                    $uit = [];
                    foreach (($this->bron)() as $regel) {
                        if (!empty($regel['loc'])) {
                            $uit[] = ['loc' => (string) $regel['loc'], 'mod' => $regel['lastmod'] ?? ''];
                        }
                    }
                    return $uit;
                }
            };
        }
        return $lijst;
    }
}
