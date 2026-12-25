<?php
/**
 * Plugin Name: Klusmaat AI
 * Description: Maakt Klusmaat bruikbaar als bron voor AI-zoekmachines: /llms.txt met alle openbare pagina's en vaste feiten, volledige citeerbaarheid in zoekresultaten, en een keuze om AI-training te blokkeren zonder uit AI-antwoorden te verdwijnen. Instellen onder Klusmaat > AI.
 * Version: 0.1.1
 * Update URI: https://github.com/rvrooijen-spec/klusmaat
 * Requires PHP: 8.1
 * Requires Plugins: klusmaat-core
 * Text Domain: klusmaat-ai
 */

defined('ABSPATH') || exit;

require __DIR__ . '/src/Llms.php';
require __DIR__ . '/src/Ai.php';

register_activation_hook(__FILE__, [\Klusmaat\Ai\Ai::class, 'activeer']);
register_deactivation_hook(__FILE__, 'flush_rewrite_rules');
add_action('plugins_loaded', [\Klusmaat\Ai\Ai::class, 'haken']);
