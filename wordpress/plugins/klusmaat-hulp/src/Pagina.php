<?php
declare(strict_types=1);

namespace Klusmaat\Hulp;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;

/**
 * /hulp/ en /hulp/<klusvraag>/. Met ?v= (eigen zoekbalk) of ?utm_term= (advertentie) past de kop zich aan.
 * De canonieke URL blijft de pagina zonder parameters, en wat de bezoeker typte komt nooit op de pagina.
 */
final class Pagina
{
    public const SJABLOON = 'hulp';
    public const VERSIE = '0.1.0';
    public const GEMIST = 'klusmaat_hulp_gemist';
    public const WOORDEN = 'klusmaat_hulp_woorden';
    private static bool $nietGevonden = false;

    public static function haken(): void
    {
        add_action('init', [self::class, 'regels'], 6);
        add_action('init', static function (): void {
            if (get_option('klusmaat_hulp_versie') !== self::VERSIE) {
                self::activeer();
            }
        }, 20);
        add_filter('query_vars', static fn (array $v): array => array_merge($v, ['km_hulp']));
        add_action('template_redirect', [self::class, 'route'], 1);
        add_filter('redirect_canonical', static fn (mixed $n): mixed => get_query_var('km_hulp') !== '' ? false : $n);
        add_filter('the_content', [self::class, 'inhoud'], 9);
        add_filter('pre_get_document_title', [self::class, 'titel'], 20);
        add_filter('wp_robots', [self::class, 'robots'], 20);
        add_filter('body_class', static fn (array $k): array => self::actief() !== '' ? array_merge($k, ['klusmaat-pagina']) : $k);
        add_action('wp_head', [self::class, 'kop'], 1);
        add_action('wp_head', [self::class, 'stijl'], 30);
        add_shortcode('klusmaat_zoek', [self::class, 'formulier']);
        add_filter('klusmaat_categorie_url', static fn (string $u, string $slug): string => isset(Vragen::LIJST[$slug]) ? self::url($slug) : $u, 10, 2);
        add_action('wp_sitemaps_init', static function (): void {
            wp_register_sitemap_provider('hulp', new Sitemap());
        });
        add_filter('wp_sitemaps_posts_query_args', static function (array $q): array {
            $p = get_page_by_path(self::SJABLOON);
            if ($p) {
                $q['post__not_in'] = array_merge((array) ($q['post__not_in'] ?? []), [(int) $p->ID]);
            }
            return $q;
        }, 11);
    }

    public static function regels(): void
    {
        add_rewrite_rule('^hulp/?$', 'index.php?pagename=' . self::SJABLOON . '&km_hulp=overzicht', 'top');
        add_rewrite_rule('^hulp/([a-z0-9-]+)/?$', 'index.php?pagename=' . self::SJABLOON . '&km_hulp=$matches[1]', 'top');
    }

    public static function activeer(): void
    {
        self::regels();
        if (!get_page_by_path(self::SJABLOON)) {
            wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Hulp', 'post_name' => self::SJABLOON, 'post_content' => '']);
        }
        flush_rewrite_rules(false);
        update_option('klusmaat_hulp_versie', self::VERSIE, false);
    }

    public static function url(string $vraag = ''): string
    {
        return home_url('/hulp/' . ($vraag !== '' ? $vraag . '/' : ''));
    }

    private static function actief(): string
    {
        return is_page(self::SJABLOON) && !is_404() ? ((string) get_query_var('km_hulp') ?: 'overzicht') : '';
    }

    private static function invoer(string $naam): string
    {
        return isset($_GET[$naam]) && is_string($_GET[$naam]) ? trim(mb_substr(sanitize_text_field(wp_unslash($_GET[$naam])), 0, 120)) : '';
    }

    /** @return array<string,list<string>> */
    public static function extra(): array
    {
        $o = get_option(self::WOORDEN, []);
        return is_array($o) ? $o : [];
    }

    /** @return array<string,string> */
    private static function plaatsen(): array
    {
        $uit = [];
        foreach (WpCatalogus::plaatsen() as $p) {
            $uit[$p->slug] = $p->name;
        }
        return $uit;
    }

    /** Onbekende vraag geeft een 404. Een zoekopdracht gaat door naar de beste pagina. */
    public static function route(): void
    {
        global $wp_query;
        $a = self::actief();
        if ($a === '') {
            return;
        }
        if ($a !== 'overzicht') {
            if (!isset(Vragen::LIJST[$a])) {
                $wp_query->set_404();
                status_header(404);
                nocache_headers();
            }
            return;
        }
        $q = self::invoer('zoek');
        if ($q === '') {
            return;
        }
        $r = Zoek::vraag($q, self::extra());
        if ($r === null) {
            self::$nietGevonden = true;
            self::onthoud($q);
            return;
        }
        $args = array_filter(['v' => $r['variant'], 'plaats' => Zoek::plaats($q, self::plaatsen())]);
        wp_safe_redirect(add_query_arg($args, self::url($r['vraag'])), 302);
        exit;
    }

    /** Telt zoekvragen zonder antwoord, zodat de beheerder ziet wat bezoekers missen. Geen IP, geen naam, geen cijfers. */
    private static function onthoud(string $q): void
    {
        $t = Zoek::teBewaren($q);
        if ($t === '') {
            return;
        }
        $lijst = get_option(self::GEMIST, []);
        $lijst = is_array($lijst) ? $lijst : [];
        if (!isset($lijst[$t]) && count($lijst) >= 200) {
            return;
        }
        $lijst[$t] = (int) ($lijst[$t] ?? 0) + 1;
        update_option(self::GEMIST, $lijst, false);
    }

    /** @return array{h1:string,lead:string} Kop die past bij de vraag van de bezoeker, anders de gewone. */
    private static function kopVoor(string $slug): array
    {
        $v = Vragen::LIJST[$slug];
        $variant = sanitize_key(self::invoer('v'));
        if (!isset($v['varianten'][$variant])) {
            $term = self::invoer('utm_term');
            $r = $term !== '' ? Zoek::vraag($term, self::extra()) : null;
            $variant = $r !== null && $r['vraag'] === $slug ? $r['variant'] : '';
        }
        if (isset($v['varianten'][$variant])) {
            return ['h1' => $v['varianten'][$variant][1], 'lead' => $v['varianten'][$variant][2]];
        }
        return ['h1' => $v['titel'], 'lead' => $v['lead']];
    }

    public static function titel(string $t): string
    {
        $a = self::actief();
        if ($a === '') {
            return $t;
        }
        return ($a === 'overzicht' ? 'Waar heb je hulp bij?' : Vragen::LIJST[$a]['titel']) . ' | Klusmaat';
    }

    public static function robots(array $r): array
    {
        if (self::actief() === 'overzicht' && self::invoer('zoek') !== '') {
            $r['noindex'] = true;
            $r['follow'] = true;
        }
        return $r;
    }

    public static function kop(): void
    {
        $a = self::actief();
        if ($a === '') {
            return;
        }
        $v = Vragen::LIJST[$a] ?? null;
        $url = self::url($v ? $a : '');
        $titel = $v ? $v['titel'] : 'Waar heb je hulp bij?';
        $tekst = $v ? $v['lead'] . ' Lees wat je zelf kunt doen en wat je op de werkbon zet.' : 'Kies je klus: lekkage, schilderen, tuin, stroom of montage. Lees wat je zelf kunt doen en vraag een klusser uit de buurt.';
        // De gewone canonical van WordPress wijst naar de sjabloonpagina; die vervangt klusmaat-lokaal of wij hier.
        remove_action('wp_head', 'rel_canonical');
        echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
        echo '<meta name="description" content="' . esc_attr($tekst) . '">' . "\n";
        foreach (['og:type' => 'website', 'og:locale' => 'nl_NL', 'og:site_name' => 'Klusmaat', 'og:title' => $titel, 'og:description' => $tekst, 'og:url' => $url] as $k => $w) {
            echo '<meta property="' . esc_attr($k) . '" content="' . esc_attr($w) . '">' . "\n";
        }
        $beeld = self::deelbeeld($v);
        if ($beeld !== '') {
            echo '<meta property="og:image" content="' . esc_url($beeld) . '">' . "\n" . '<meta property="og:image:width" content="1200">' . "\n" . '<meta property="og:image:height" content="630">' . "\n" . '<meta name="twitter:card" content="summary_large_image">' . "\n";
        }
        if (!$v) {
            return;
        }
        $lijst = [];
        foreach ([['Home', home_url('/')], ['Hulp', self::url()], [$v['naam'], $url]] as $i => [$n, $u]) {
            $lijst[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $n, 'item' => $u];
        }
        $graaf = ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'BreadcrumbList', 'itemListElement' => $lijst],
            ['@type' => 'WebPage', 'url' => $url, 'name' => $titel, 'description' => $tekst, 'inLanguage' => 'nl-NL'],
        ]];
        echo '<script type="application/ld+json">' . wp_json_encode($graaf, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
    }

    private static function deelbeeld(?array $v): string
    {
        if ($v && class_exists(\Klusmaat\Delen\Meta::class)) {
            $b = \Klusmaat\Delen\Meta::deelbeeld(self::url((string) get_query_var('km_hulp')));
            if ($b !== null) {
                return $b[0];
            }
        }
        $vak = ['schilder' => 'schilderwerk', 'loodgieter' => 'loodgieterswerk', 'tuinman' => 'tuinwerk', 'elektricien' => 'elektra', 'monteur' => 'montage'];
        $naam = $v ? $vak[$v['vak']] : 'hero';
        return is_readable(get_theme_file_path("assets/deel/$naam.jpg")) ? get_theme_file_uri("assets/deel/$naam.jpg") : '';
    }

    public static function formulier(): string
    {
        static $nr = 0;
        $nr++;
        return '<form class="km-zoek" method="get" action="' . esc_url(self::url()) . '" role="search"><label for="km-zoek-' . $nr . '">Waar heb je hulp bij?</label>'
            . '<div><input id="km-zoek-' . $nr . '" name="zoek" type="search" maxlength="120" required placeholder="Bijv. kraan lekt" enterkeyhint="search"><button type="submit">Zoek</button></div></form>';
    }

    private static function lijst(array $items): string
    {
        return '<ul class="kh-lijst">' . implode('', array_map(static fn (array $i) => '<li><a href="' . esc_url($i[1]) . '">' . esc_html($i[0]) . '</a></li>', $items)) . '</ul>';
    }

    public static function inhoud(string $inh): string
    {
        $a = self::actief();
        if ($a === '' || !in_the_loop() || !is_main_query()) {
            return $inh;
        }
        return '<div class="km-hulp">' . ($a === 'overzicht' ? self::overzicht() : self::vraagPagina($a)) . '</div>';
    }

    private static function overzicht(): string
    {
        $h = '<h1>Waar heb je hulp bij?</h1>';
        if (self::$nietGevonden) {
            $h .= '<div class="kh-blok"><p><strong>Daar hebben we nog geen uitleg over.</strong> Je kunt de klus wel op de werkbon zetten. Een klusser leest hem en belt of appt je als hij kan helpen.</p>'
                . '<p><a class="km-knop" href="' . esc_url(Kern::url('werkbon', ['wat' => rawurlencode(self::invoer('zoek'))])) . '">Zet dit op de werkbon</a></p></div>';
        }
        $h .= self::formulier();
        $groepen = ['loodgieter' => 'Water en verwarming', 'elektricien' => 'Stroom en licht', 'schilder' => 'Schilderen en wanden', 'tuinman' => 'Tuin', 'monteur' => 'Monteren en ophangen'];
        foreach ($groepen as $vak => $kop) {
            $items = [];
            foreach (Vragen::LIJST as $slug => $v) {
                if ($v['vak'] === $vak) {
                    $items[] = [$v['naam'], self::url($slug)];
                }
            }
            $h .= '<h2>' . $kop . '</h2>' . self::lijst($items);
        }
        return $h;
    }

    private static function vraagPagina(string $slug): string
    {
        $v = Vragen::LIJST[$slug];
        $k = self::kopVoor($slug);
        $plaats = sanitize_key(self::invoer('plaats'));
        $term = $plaats !== '' ? get_term_by('slug', $plaats, WpCatalogus::PLAATS) : false;
        $bon = Kern::url('werkbon', array_filter(['klus' => $slug, 'plaats' => $term instanceof \WP_Term ? $term->term_id : 0]));

        $h = '<nav class="kh-kruimel" aria-label="Kruimelpad"><a href="' . esc_url(home_url('/')) . '">Home</a> &rsaquo; <a href="' . esc_url(self::url()) . '">Hulp</a> &rsaquo; ' . esc_html($v['naam']) . '</nav>';
        $h .= '<h1>' . esc_html($k['h1']) . '</h1><p class="kh-lead">' . esc_html($k['lead']) . '</p>';
        if (isset($v['nu'])) {
            $h .= '<div class="kh-nu"><h2>Eerst dit</h2><p>' . esc_html($v['nu']) . '</p></div>';
        }
        $knop = '<p class="kh-cta"><a class="km-knop" href="' . esc_url($bon) . '">Zet deze klus op de werkbon</a>' . ($term instanceof \WP_Term ? ' <span>in ' . esc_html($term->name) . '</span>' : '') . '</p>';
        $h .= $knop;
        foreach (preg_split('/\n\n/', $v['uitleg']) ?: [] as $alinea) {
            $h .= '<p>' . esc_html($alinea) . '</p>';
        }
        $h .= '<h2>Zet dit op je werkbon</h2><ul class="kh-punten">';
        foreach ($v['bon'] as $punt) {
            $h .= '<li>' . esc_html($punt) . '</li>';
        }
        $h .= '</ul><h2>Zelf doen of laten doen?</h2><p>' . esc_html($v['zelf']) . '</p>' . $knop;

        if (post_type_exists('klusmaat_artikel')) {
            $items = [];
            foreach (get_posts(['post_type' => 'klusmaat_artikel', 'post_status' => 'publish', 'posts_per_page' => 6, 'tax_query' => [['taxonomy' => WpCatalogus::KLUSTYPE, 'field' => 'slug', 'terms' => $slug]]]) as $post) {
                $items[] = [get_the_title($post), (string) get_permalink($post)];
            }
            if ($items !== []) {
                $h .= '<h2>Stap voor stap zelf doen</h2>' . self::lijst($items);
            }
        }
        if (class_exists(\Klusmaat\Lokaal\Pagina::class)) {
            $items = [];
            foreach (['roosendaal' => 'Roosendaal', 'bergen-op-zoom' => 'Bergen op Zoom'] as $pl => $naam) {
                $items[] = [\Klusmaat\Lokaal\Gegevens::BEROEPEN[$v['vak']][0] . ' in ' . $naam, \Klusmaat\Lokaal\Pagina::url($v['vak'], $pl)];
            }
            $h .= '<h2>In de buurt</h2>' . self::lijst($items);
        }
        $items = [];
        foreach (Vragen::LIJST as $ander => $w) {
            if ($ander !== $slug && $w['vak'] === $v['vak']) {
                $items[] = [$w['naam'], self::url($ander)];
            }
        }
        $h .= '<h2>Zocht je iets anders?</h2>' . ($items !== [] ? self::lijst($items) : '') . self::formulier();
        if (class_exists(\Klusmaat\Delen\Knoppen::class)) {
            $h .= '<div class="km-delen-vak">' . \Klusmaat\Delen\Knoppen::blok(self::url($slug), $v['titel'] . (preg_match('/[?.!]$/', $v['titel']) ? '' : '.') . ' Kijk hier:', 'Ken je iemand met dit probleem?') . '</div>';
        }
        return $h;
    }

    public static function stijl(): void
    {
        // De zoekbalk staat ook op andere pagina's, dus deze stijl is er altijd.
        echo '<style id="km-hulp">.km-zoek{margin:1em 0}.km-zoek label{display:block;font-weight:700;margin-bottom:6px}.km-zoek div{display:flex;max-width:560px}'
            . '.km-zoek input{flex:1;min-width:0;min-height:48px;box-sizing:border-box;padding:8px 12px;border:2px solid var(--km-inkt,#161B26);border-radius:0;background:var(--km-papier,#FCFCF9);color:var(--km-balpen,#2547B5);font:700 18px var(--km-font-pen,Kalam,cursive)}'
            . '.km-zoek button{min-height:48px;padding:0 20px;border:2px solid var(--km-inkt,#161B26);border-radius:0;background:var(--km-inkt,#161B26);color:#fff;font:inherit;font-weight:700;cursor:pointer}'
            . '.km-hulp{max-width:var(--km-breedte-smal,860px);margin:0 auto;padding:24px 0 24px;color:var(--km-inkt,#161B26)}.km-hulp h1{font-size:clamp(2rem,5vw,3rem);line-height:1.1;margin:.4em 0 .4em;text-wrap:balance}'
            . '.km-hulp h2{font-size:1.4rem;margin:1.6em 0 .5em}.km-hulp p,.km-hulp li{max-width:42em}.km-hulp .kh-lead{font-size:1.2rem}.km-hulp .kh-kruimel{font-size:.9rem;color:var(--km-potlood,#4B5260)}.km-hulp .kh-kruimel a{color:inherit;display:inline-block;padding:6px 0}'
            . '.km-hulp .kh-nu{border:2px solid var(--km-inkt,#161B26);background:var(--km-doorslag-geel,#F4E8A0);padding:4px 20px;margin:1.2em 0}.km-hulp .kh-nu h2{margin:.8em 0 .3em}'
            . '.km-hulp .kh-blok{background:var(--km-doorslag-geel,#F4E8A0);padding:4px 20px;margin:1.2em 0}'
            . '.km-hulp .kh-lijst{display:flex;flex-wrap:wrap;gap:8px;padding:0;margin:0;list-style:none}.km-hulp .kh-lijst a{display:flex;align-items:center;min-height:44px;padding:0 14px;border:2px solid var(--km-inkt,#161B26);background:var(--km-papier,#FCFCF9);text-decoration:none;color:inherit}'
            . '.km-hulp .kh-lijst a:hover,.km-hulp .kh-lijst a:focus-visible{background:var(--km-markeer,#F5DC00)}</style>' . "\n";
    }
}
