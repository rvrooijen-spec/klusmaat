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

add_action('init', static function (): void {
    register_block_pattern_category('klusmaat', ['label' => 'Klusmaat']);
});

/*
 * Updates via GitHub-releases. Op GitHub bouwt een workflow bij een tag "theme-v*" een zip van dit
 * thema. WordPress toont daarna bij Weergave > Thema's "Nu bijwerken". Is de repository privé, zet dan
 * in wp-config.php: define('KLUSMAAT_GITHUB_TOKEN', '...'); (alleen-lezen token).
 */
$klusmaat_puc = get_theme_file_path('inc/load-v5p7.php');
if (is_readable($klusmaat_puc)) {
    require_once $klusmaat_puc;
    $klusmaat_updates = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
        'https://github.com/rvrooijen-spec/klusmaat/',
        __FILE__,
        'klusmaat-theme'
    );
    $klusmaat_updates->getVcsApi()->enableReleaseAssets('/klusmaat-theme\.zip$/');
    if (defined('KLUSMAAT_GITHUB_TOKEN') && KLUSMAAT_GITHUB_TOKEN !== '') {
        $klusmaat_updates->setAuthentication(KLUSMAAT_GITHUB_TOKEN);
    }
}
