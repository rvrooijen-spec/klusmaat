<?php
/**
 * Klusmaat-thema. Alle uiterlijk komt uit theme.json en assets/css/klusmaat.css.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('KLUSMAAT_THEME_VERSION', wp_get_theme()->get('Version') ?: '0.1.0');

add_action('after_setup_theme', static function (): void {
    add_theme_support('wp-block-styles');
    add_theme_support('responsive-embeds');
    add_editor_style('assets/css/klusmaat.css');
});

/*
 * Snelheid (Core Web Vitals): het koplettertype en, op de home, de hoofdfoto laden meteen.
 * Zo staat de grootste kop eerder in de goede letter en verschijnt het grootste beeld (LCP) sneller.
 */
add_action('wp_head', static function (): void {
    echo '<link rel="preload" href="' . esc_url(get_theme_file_uri('assets/fonts/archivo-var.woff2')) . '" as="font" type="font/woff2" crossorigin>' . "\n";
    if (is_front_page() && is_readable(get_theme_file_path('assets/foto/hero-800.webp'))) {
        $set = [];
        foreach ([800, 1600, 1728, 2400] as $w) {
            if (is_readable(get_theme_file_path("assets/foto/hero-{$w}.webp"))) {
                $set[] = esc_url(get_theme_file_uri("assets/foto/hero-{$w}.webp")) . " {$w}w";
            }
        }
        echo '<link rel="preload" as="image" type="image/webp" imagesrcset="' . esc_attr(implode(', ', $set)) . '" imagesizes="100vw" fetchpriority="high">' . "\n";
    }
}, 1);

add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style(
        'klusmaat',
        get_theme_file_uri('assets/css/klusmaat.css'),
        [],
        KLUSMAAT_THEME_VERSION
    );
});


/*
 * Foto's. Bestanden staan in assets/foto als <naam>-800.webp, -1600.webp en -2400.webp (maak ze met tools/foto.py).
 * Ontbreekt een foto, dan geeft klusmaat_foto() niets terug en valt de pagina netjes terug op het ontwerp zonder beeld.
 * Alt-teksten beschrijven wat er te zien is; pas ze aan als de foto anders is dan in de shotlijst.
 */
function klusmaat_foto_alt(string $naam): string
{
    $alt = apply_filters('klusmaat_foto_alt', [
        'hero' => 'Een hand met een verfroller tegen een grijze muur',
        'schilderwerk' => 'Twee kwasten naast een verfroller met oranje verf',
        'loodgieterswerk' => 'Handen met handschoenen sluiten een radiator aan',
        'tuinwerk' => 'Handen knippen een haag met een heggenschaar',
        'elektra' => 'Een schroevendraaier bij een open stopcontact',
        'montage' => 'Handen zetten een houten kruk in elkaar',
        'gereedschap' => 'Hamer, rolmaat, winkelhaak en werkhandschoenen op een houten blad',
        'straat' => 'Bakstenen rijtjeshuizen met witte balkons en bloeiende hortensia\'s',
    ]);
    return (string) ($alt[$naam] ?? '');
}

/** @param array{eerst?:bool,sizes?:string,klasse?:string} $o */
function klusmaat_foto(string $naam, array $o = []): string
{
    if (!preg_match('/^[a-z0-9-]+$/', $naam)) {
        return '';
    }
    $srcset = [];
    $basis = null;
    foreach ([800, 1600, 1728, 2400] as $w) {
        $pad = get_theme_file_path("assets/foto/{$naam}-{$w}.webp");
        if (is_readable($pad)) {
            $srcset[] = esc_url(get_theme_file_uri("assets/foto/{$naam}-{$w}.webp")) . " {$w}w";
            $basis = [$w, $pad];
        }
    }
    if ($srcset === [] || $basis === null) {
        return '';
    }
    $maat = @getimagesize($basis[1]);
    $br = $maat ? (int) $maat[0] : $basis[0];
    $ho = $maat ? (int) $maat[1] : (int) round($basis[0] * 0.66);
    $eerst = !empty($o['eerst']);
    return '<img src="' . esc_url(get_theme_file_uri("assets/foto/{$naam}-{$basis[0]}.webp")) . '" srcset="' . implode(', ', $srcset)
        . '" sizes="' . esc_attr($o['sizes'] ?? '100vw') . '" width="' . $br . '" height="' . $ho . '" alt="' . esc_attr(klusmaat_foto_alt($naam)) . '"'
        . ($eerst ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"') . (isset($o['klasse']) ? ' class="' . esc_attr($o['klasse']) . '"' : '') . '>';
}

/** Foto die bij een blogartikel past: de eerste vakfoto van de soort klus, anders gereedschap. */
function klusmaat_artikelfoto(int $id, string $sizes): string
{
    $termen = get_the_terms($id, 'klusmaat_klustype');
    if (is_array($termen)) {
        foreach ($termen as $t) {
            $hoofd = $t->parent ? get_term($t->parent, 'klusmaat_klustype') : $t;
            // Op deze foto staat een radiator. Bij een kraan of kitrand klopt hij niet; dan liever geen foto.
            if ($hoofd instanceof WP_Term && $hoofd->slug === 'loodgieterswerk' && !str_contains((string) get_post_field('post_name', $id), 'radiator')) {
                return '';
            }
            if ($hoofd instanceof WP_Term && ($img = klusmaat_foto($hoofd->slug, ['sizes' => $sizes])) !== '') {
                return $img;
            }
        }
    }
    return klusmaat_foto('gereedschap', ['sizes' => $sizes]);
}

// Kopfoto boven elk blogartikel. Een eigen uitgelichte afbeelding gaat voor.
add_filter('the_content', static function (string $inhoud): string {
    if (!is_singular('klusmaat_artikel') || !in_the_loop() || !is_main_query()) {
        return $inhoud;
    }
    $img = has_post_thumbnail()
        ? get_the_post_thumbnail(null, 'large')
        : klusmaat_artikelfoto((int) get_the_ID(), '(min-width: 900px) 860px, 100vw');
    return $img !== '' ? '<figure class="km-artikelfoto">' . $img . '</figure>' . $inhoud : $inhoud;
}, 25);

// Miniatuur in het blogoverzicht als een artikel zelf geen uitgelichte afbeelding heeft.
add_filter('klusmaat_artikel_beeld', static function (string $beeld, int $id): string {
    if (has_post_thumbnail($id)) {
        return $beeld;
    }
    // Elk artikel heeft een eigen plaatje, gemaakt van zijn tekening. Zo staat er nooit een radiator bij een kitrand.
    $naam = 'klusmaat-blog/beelden/' . get_post_field('post_name', $id) . '.webp';
    if (is_file(WP_PLUGIN_DIR . '/' . $naam)) {
        return '<span class="km-rij-beeld"><img src="' . esc_url(plugins_url($naam)) . '" width="480" height="320" alt="" loading="lazy" decoding="async"></span>';
    }
    $img = klusmaat_artikelfoto($id, '(max-width: 640px) 100vw, 120px');
    return $img !== '' ? '<span class="km-rij-beeld">' . preg_replace('/ alt="[^"]*"/', ' alt=""', $img) . '</span>' : $beeld;
}, 10, 2);

add_action('init', static function (): void {
    register_block_pattern_category('klusmaat', ['label' => 'Klusmaat']);
});

/*
 * Pagina's van de Klusmaat-plugins (werkbon, vak- en plaatspagina's, hulp, blogoverzicht) hebben hun eigen kop.
 * De paginatitel uit het sjabloon ("Lokaal", "Hulp") zou dan een tweede, verborgen H1 zijn. Die laten we weg.
 */
add_filter('render_block_core/post-title', static function (string $html, array $blok): string {
    if (($blok['attrs']['level'] ?? 2) === 1 && is_page() && in_array('klusmaat-pagina', get_body_class(), true)) {
        return '';
    }
    return $html;
}, 10, 2);

/*
 * Ingelogd: "Inloggen" in het menu wordt "Mijn klussen", met "Uitloggen" ernaast.
 * Paginacaches slaan ingelogde bezoekers standaard over, dus dit klopt per bezoeker.
 */
add_filter('render_block_core/navigation-link', static function (string $html, array $blok): string {
    // Wie al is ingelogd, hoeft geen klusser meer te worden. Zo past het menu ook op een telefoon op één regel.
    if (($blok['attrs']['label'] ?? '') === 'Klusser worden' && is_user_logged_in()) {
        return '';
    }
    if (($blok['attrs']['label'] ?? '') !== 'Inloggen' || !is_user_logged_in()) {
        return $html;
    }
    $mijn = '<li class="wp-block-navigation-item wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="' . esc_url(home_url('/mijn-klussen/')) . '"><span class="wp-block-navigation-item__label">Mijn klussen</span></a></li>';
    $uit = '<li class="wp-block-navigation-item km-knop-rand wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="' . esc_url(wp_logout_url(home_url('/'))) . '"><span class="wp-block-navigation-item__label">Uitloggen</span></a></li>';
    return $mijn . $uit;
}, 10, 2);

/*
 * De links in kop en voet beginnen met een slash (/hulp/). Staat WordPress in een submap, zoals jouwdomein.nl/klus/,
 * dan wijzen die naar de hoofdmap. Hier komt de map ervoor. In de hoofdmap verandert er niets.
 */
function klusmaat_submaplinks(string $html): string
{
    $map = untrailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
    if ($map === '') {
        return $html;
    }
    return (string) preg_replace('~(\shref=["\'])(?=/(?!/))(?!' . preg_quote($map, '~') . '(?:[/?#"\']|$))~', '$1' . $map, $html);
}
add_filter('render_block_core/navigation-link', 'klusmaat_submaplinks', 20);
add_filter('render_block_core/html', 'klusmaat_submaplinks', 20);

/** Hoeveel klussers één klus mogen oppakken. De kernplugin geeft de waarde uit de instellingen door. */
function klusmaat_max_klussers(): int
{
    return max(1, (int) apply_filters('klusmaat_max_klussers', 3));
}

/** Hoogste aantal klussers dat de klant zelf mag kiezen, of 0 als er niets te kiezen valt. */
function klusmaat_klant_mag_kiezen(): int
{
    $hoogste = (int) apply_filters('klusmaat_max_klussers_klant', 0);
    return $hoogste > klusmaat_max_klussers() ? $hoogste : 0;
}

/** Het maximum als woord voor in een zin: "drie", "vijf". Boven de tien als cijfer. */
function klusmaat_max_klussers_woord(): string
{
    $n = klusmaat_max_klussers();
    $woorden = [1 => 'één', 'twee', 'drie', 'vier', 'vijf', 'zes', 'zeven', 'acht', 'negen', 'tien'];
    return $woorden[$n] ?? (string) $n;
}
