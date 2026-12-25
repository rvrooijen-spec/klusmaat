<?php
/**
 * Plugin Name: Klusmaat Winkel
 * Description: Maakt van gereedschap en materiaal in de blogartikelen een link naar een webwinkel. Winkel, affiliatelink en vaste productlinks stel je in onder Klusmaat > Winkel.
 * Version: 0.1.1
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Requires PHP: 8.1
 * Requires Plugins: klusmaat-core, klusmaat-blog
 * Text Domain: klusmaat-winkel
 */

defined('ABSPATH') || exit;

require __DIR__ . '/src/Link.php';
require __DIR__ . '/src/Winkel.php';

add_action('plugins_loaded', [\Klusmaat\Winkel\Winkel::class, 'haken']);
