<?php
declare(strict_types=1);

namespace Klusmaat\Regels;

use Klusmaat\Core\Wp\Besluit;
use Klusmaat\Core\Wp\Instellingen;
use Klusmaat\Core\Wp\Platform;
use Klusmaat\Core\Wp\Plugin as Kern;

/**
 * Zet de teksten op de pagina's Voorwaarden en Privacy. De beheerder past ze daarna gewoon in WordPress aan.
 * Een nieuwe versie van deze plugin vervangt een pagina alleen als niemand hem heeft aangepast.
 */
final class Teksten
{
    private const VERSIE = '3';
    private const OPTIE = 'klusmaat_regels_teksten';

    public static function haken(): void
    {
        add_action('init', [self::class, 'bijwerken'], 30);
        add_shortcode('klusmaat_wie_wij_zijn', [self::class, 'bedrijf']);
        add_shortcode('klusmaat_getal', [self::class, 'getal']);
        add_shortcode('klusmaat_gronden', static fn (): string => '<ul><li>' . implode('</li><li>', array_map('esc_html', Besluit::GRONDEN)) . '</li></ul>');
        add_shortcode('klusmaat_kosten', [self::class, 'kosten']);
    }

    public static function bijwerken(): void
    {
        $stand = (array) get_option(self::OPTIE, []);
        if (($stand['versie'] ?? '') === self::VERSIE) {
            return;
        }
        $paginas = (array) get_option('klusmaat_paginas', []);
        foreach (['voorwaarden', 'privacy'] as $k) {
            $p = get_post((int) ($paginas[$k] ?? 0));
            if (!$p instanceof \WP_Post) {
                return; // de kern is nog niet klaar; volgende keer opnieuw
            }
            $eigen = !str_contains($p->post_content, 'Deze pagina volgt voordat Klusmaat open gaat') && trim($p->post_content) !== '';
            if ($eigen && !hash_equals((string) ($stand[$k] ?? ''), md5($p->post_content))) {
                continue; // door de beheerder aangepast: afblijven
            }
            $nieuw = self::blokken((string) file_get_contents(dirname(__DIR__) . '/teksten/' . $k . '.html'));
            wp_update_post(['ID' => $p->ID, 'post_content' => wp_slash($nieuw)]);
            $stand[$k] = md5((string) get_post($p->ID)->post_content);
        }
        update_option(self::OPTIE, ['versie' => self::VERSIE] + $stand, false);
    }

    /** Maakt van kale regels blokken voor de editor: elke regel is een kop, alinea, lijst of shortcode. */
    private static function blokken(string $t): string
    {
        $uit = [];
        foreach (preg_split('/\n{2,}/', trim($t)) ?: [] as $deel) {
            $deel = trim($deel);
            $uit[] = match (true) {
                str_starts_with($deel, '<h2') => "<!-- wp:heading -->\n" . str_replace('<h2>', '<h2 class="wp-block-heading">', $deel) . "\n<!-- /wp:heading -->",
                str_starts_with($deel, '<h3') => "<!-- wp:heading {\"level\":3} -->\n" . str_replace('<h3>', '<h3 class="wp-block-heading">', $deel) . "\n<!-- /wp:heading -->",
                str_starts_with($deel, '<ul') => "<!-- wp:list -->\n" . str_replace(['<ul>', '<li>', '</li>', "\n"], ['<ul class="wp-block-list">', "<!-- wp:list-item -->\n<li>", "</li>\n<!-- /wp:list-item -->", ''], $deel) . "\n<!-- /wp:list -->",
                str_starts_with($deel, '[') => "<!-- wp:shortcode -->\n" . $deel . "\n<!-- /wp:shortcode -->",
                default => "<!-- wp:paragraph -->\n" . $deel . "\n<!-- /wp:paragraph -->",
            };
        }
        return implode("\n\n", $uit);
    }

    /** Wie Klusmaat is, uit de instellingen. Eerlijk als het nog niet is ingevuld. */
    public static function bedrijf(): string
    {
        $i = Instellingen::alle();
        if (Platform::mist() !== []) {
            return '<p><strong>Onze bedrijfsgegevens komen hier te staan voordat Klusmaat open gaat.</strong></p>';
        }
        return '<dl class="km-gegevens"><dt>Bedrijf</dt><dd>' . esc_html($i['eigen_naam']) . '</dd><dt>Adres</dt><dd>' . esc_html($i['eigen_adres']) . '</dd><dt>KVK-nummer</dt><dd>' . esc_html($i['eigen_kvk']) . '</dd><dt>E-mail</dt><dd><a href="mailto:' . esc_attr($i['contact_email']) . '">' . esc_html($i['contact_email']) . '</a></dd></dl>';
    }

    /** Getallen uit de instellingen, zodat de tekst nooit iets anders zegt dan de site doet. @param array<string,string>|string $a */
    public static function getal(array|string $a): string
    {
        $n = is_array($a) ? (string) ($a['naam'] ?? '') : '';
        $i = Instellingen::alle();
        $b = static fn (string $klasse, string $k, int $anders): int => class_exists($klasse) ? (int) round((float) ($klasse::alle()[$k] ?? $anders)) : $anders;
        return esc_html((string) match ($n) {
            'bewaren' => $i['bewaar_dagen'] % 365 === 0 ? ($i['bewaar_dagen'] / 365) . ' jaar' : $i['bewaar_dagen'] . ' dagen',
            'verloop' => $i['verloop_dagen'],
            'wacht' => $i['verloop_wacht'],
            'klussers' => $i['max_klussers_klant'] > $i['max_klussers'] ? $i['max_klussers'] . ' tot ' . $i['max_klussers_klant'] : 'maximaal ' . $i['max_klussers'],
            'chat' => $b(\Klusmaat\Chat\Instellingen::class, 'bewaar_dagen', 30),
            'mail' => $b(\Klusmaat\Mail\Instellingen::class, 'log_bewaar_dagen', 30),
            'drempel' => number_format(class_exists(\Klusmaat\Beoordelingen\Instellingen::class) ? (float) \Klusmaat\Beoordelingen\Instellingen::alle()['drempel'] : 6.0, 1, ',', ''),
            'drempel_vanaf' => $b(\Klusmaat\Beoordelingen\Instellingen::class, 'min_drempel', 3),
            default => '',
        });
    }

    public static function kosten(): string
    {
        $i = Instellingen::alle();
        return $i['credits_aan'] && (int) $i['kosten_per_klus'] > 0
            ? '<p>Een klus oppakken kost ' . (int) $i['kosten_per_klus'] . ((int) $i['kosten_per_klus'] === 1 ? ' credit' : ' credits') . '. Je ziet vooraf wat het kost en bevestigt het zelf. Na goedkeuring krijg je ' . (int) $i['gratis_credits'] . ' gratis credits.</p>'
            : '<p>Een klus oppakken is nu gratis. Gaat het later geld kosten, dan hoor je dat minstens 15 dagen vooraf. Je betaalt nooit iets zonder dat je het eerst zelf bevestigt.</p>';
    }
}
