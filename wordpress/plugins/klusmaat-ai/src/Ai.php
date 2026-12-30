<?php
declare(strict_types=1);

namespace Klusmaat\Ai;

/**
 * Route voor /llms.txt, robots-regels en het beheerscherm.
 *
 * Er bestaat geen aparte "AI-tag": AI-zoekmachines lezen dezelfde signalen als Google. Wat wel helpt:
 * pagina's volledig laten citeren (max-snippet:-1), een overzicht in platte tekst (llms.txt) en zoek-bots
 * van AI niet blokkeren. Bots die alleen trainen kun je wel weren; dat heeft geen invloed op Google.
 */
final class Ai
{
    public const OPTIE = 'klusmaat_ai';

    /** Bots die AI-modellen trainen. Zoek-bots (OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot) staan er bewust niet in. */
    public const TRAINING = ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent', 'Bytespider'];

    public static function haken(): void
    {
        add_action('init', [self::class, 'regels']);
        add_filter('query_vars', static fn (array $v): array => array_merge($v, ['km_llms']));
        add_filter('redirect_canonical', static fn (mixed $naar): mixed => get_query_var('km_llms') ? false : $naar);
        add_action('template_redirect', [self::class, 'llms'], 0);
        add_filter('wp_robots', [self::class, 'robots'], 99);
        add_filter('robots_txt', [self::class, 'robotsTxt'], 20, 2);
        add_action('admin_menu', [self::class, 'menu'], 30);
        add_action('admin_post_klusmaat_ai', [self::class, 'opslaan']);
    }

    public static function activeer(): void
    {
        self::regels();
        flush_rewrite_rules(false);
    }

    public static function regels(): void
    {
        add_rewrite_rule('^llms\.txt$', 'index.php?km_llms=1', 'top');
    }

    /** @return array{training_blokkeren:int} */
    public static function opties(): array
    {
        $o = get_option(self::OPTIE, []);
        return ['training_blokkeren' => empty($o['training_blokkeren']) ? 0 : 1];
    }

    public static function llms(): void
    {
        if (!get_query_var('km_llms')) {
            return;
        }
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: public, max-age=3600');
        echo Llms::tekst(); // phpcs:ignore WordPress.Security.EscapeOutput -- platte tekst, Llms ontdoet alles van HTML.
        exit;
    }

    /** Indexeerbare pagina's mogen volledig geciteerd worden. Pagina's met noindex blijven ongemoeid. */
    public static function robots(array $r): array
    {
        if (!empty($r['noindex']) || is_admin()) {
            return $r;
        }
        $r['max-snippet'] = '-1';
        $r['max-image-preview'] = 'large';
        $r['max-video-preview'] = '-1';
        return $r;
    }

    public static function robotsTxt(string $uit, mixed $publiek): string
    {
        if (!$publiek) {
            return $uit;
        }
        if (self::opties()['training_blokkeren']) {
            $uit .= "\n# Klusmaat: AI-training uit. Zoek-bots van AI blijven welkom.\n";
            foreach (self::TRAINING as $bot) {
                $uit .= "User-agent: {$bot}\nDisallow: /\n\n";
            }
        }
        return $uit;
    }

    public static function menu(): void
    {
        add_submenu_page('klusmaat', 'AI', 'AI', 'manage_options', 'klusmaat-ai', [self::class, 'scherm']);
    }

    public static function opslaan(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_ai');
        update_option(self::OPTIE, ['training_blokkeren' => empty($_POST['training_blokkeren']) ? 0 : 1]);
        wp_safe_redirect(add_query_arg(['page' => 'klusmaat-ai', 'opgeslagen' => 1], admin_url('admin.php')));
        exit;
    }

    public static function scherm(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $o = self::opties();
        $los = is_readable(ABSPATH . 'robots.txt');
        echo '<div class="wrap"><h1>AI</h1>';
        if (!empty($_GET['opgeslagen'])) { // phpcs:ignore WordPress.Security.NonceVerification -- alleen een melding.
            echo '<div class="notice notice-success"><p>Opgeslagen.</p></div>';
        }
        echo '<p>Klusmaat is bruikbaar als bron voor AI-zoekmachines zoals ChatGPT, Claude, Perplexity en de AI-overzichten van Google:</p><ul style="list-style:disc;padding-left:20px">'
            . '<li><a href="' . esc_url(home_url('/llms.txt')) . '" target="_blank" rel="noopener">llms.txt</a>: een overzicht in platte tekst van alle openbare pagina\'s, de vaste feiten en de veelgestelde vragen. Pagina\'s met noindex staan er niet in.</li>'
            . '<li>Indexeerbare pagina\'s mogen volledig geciteerd worden (<code>max-snippet:-1</code>).</li>'
            . '<li>Zoek-bots van AI worden nooit geblokkeerd. Anders verdwijn je uit AI-antwoorden.</li></ul>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_ai">';
        wp_nonce_field('klusmaat_ai');
        echo '<table class="form-table" role="presentation"><tr><th scope="row">AI-training blokkeren</th><td><label><input type="checkbox" name="training_blokkeren" value="1"' . checked($o['training_blokkeren'], 1, false) . '> Aan</label>'
            . '<p class="description">Weert bots die alleen AI-modellen trainen: ' . esc_html(implode(', ', self::TRAINING)) . '. Heeft geen invloed op Google en ook niet op AI-zoekresultaten.</p>';
        if ($los) {
            echo '<p class="description"><strong>Let op:</strong> er staat een los robots.txt-bestand op de server. Dan werkt deze instelling niet; zet de regels dan in dat bestand.</p>';
        }
        echo '</td></tr></table>';
        submit_button('Opslaan');
        echo '</form><p>Controleer: <a href="' . esc_url(home_url('/robots.txt')) . '" target="_blank" rel="noopener">robots.txt</a></p></div>';
    }
}
