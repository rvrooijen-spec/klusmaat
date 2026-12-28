<?php
declare(strict_types=1);

namespace Klusmaat\Profiel;

use Klusmaat\Core\Wp\Bedrijf;
use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;

/** De openbare pagina /bedrijf/naam/ en de verwijzingen ernaartoe. */
final class Pagina
{
    public static function regels(): void
    {
        add_rewrite_rule('^bedrijf/([a-z0-9-]+)/?$', 'index.php?pagename=bedrijf&km_bedrijf=$matches[1]', 'top');
    }

    public static function haken(): void
    {
        add_shortcode('klusmaat_bedrijf', [self::class, 'inhoud']);
        add_filter('query_vars', static fn (array $v): array => array_merge($v, ['km_bedrijf']));
        add_action('wp', [self::class, 'controle'], 1);
        add_filter('redirect_canonical', static fn (mixed $naar): mixed => get_query_var('km_bedrijf') !== '' ? false : $naar);
        add_filter('pre_get_document_title', static function (string $t): string {
            $uid = self::wie();
            return $uid ? Gegevens::van($uid)['naam'] . ' | Klusmaat' : $t;
        }, 20);
        add_filter('body_class', static fn (array $k): array => Start::is('bedrijf') ? array_merge($k, ['klusmaat-pagina']) : $k);
        add_filter('wp_robots', static function (array $r): array {
            if (Start::is('bewerken') || (Start::is('bedrijf') && (!self::wie() || !Gegevens::openbaar(self::wie()) || !Gegevens::opties()['index']))) {
                $r['noindex'] = true;
                unset($r['max-image-preview']);
            }
            return $r;
        }, 20);
        add_filter('klusmaat_canonical', static fn (string $u): string => self::wie() ? Gegevens::url(self::wie()) : $u);
        add_filter('klusmaat_deel_pagina', static function (mixed $p): mixed {
            if (Start::is('bewerken')) {
                return false;
            }
            $uid = self::wie();
            return $uid ? ['url' => Gegevens::url($uid), 'tekst' => self::kort(Gegevens::van($uid)['over'], 150), 'beeld' => 'gereedschap', 'soort' => 'website'] : $p;
        });
        add_filter('wp_sitemaps_posts_query_args', static function (array $a): array {
            $a['post__not_in'] = array_merge((array) ($a['post__not_in'] ?? []), array_filter([Start::paginaId('bedrijf'), Start::paginaId('bewerken')]));
            return $a;
        }, 20);
        add_filter('klusmaat_klant_ziet_klusser', static function (string $h, int $uid): string {
            return Gegevens::openbaar($uid) ? $h . '<br><a href="' . esc_url(Gegevens::url($uid)) . '">Bekijk ' . esc_html(Gegevens::van($uid)['naam']) . '</a>' : $h;
        }, 10, 2);
        add_filter('klusmaat_lokaal_blokken', [self::class, 'opLokaal'], 10, 3);
    }

    /** De klusser van deze pagina, of 0. */
    private static function wie(): int
    {
        static $id = null;
        if ($id === null && did_action('wp')) {
            $id = Start::is('bedrijf') ? Gegevens::zoek(sanitize_title((string) get_query_var('km_bedrijf'))) : 0;
        }
        return (int) $id;
    }

    private static function magZien(int $uid): bool
    {
        return $uid > 0 && (Gegevens::openbaar($uid) || get_current_user_id() === $uid || current_user_can(Kern::BEHEER));
    }

    public static function controle(): void
    {
        global $wp_query;
        if (!Start::is('bedrijf') || is_admin()) {
            return;
        }
        if (!self::magZien(self::wie())) {
            $wp_query->set_404();
            status_header(404);
            nocache_headers();
        } elseif (!Gegevens::openbaar(self::wie())) {
            Beveiliging::privekoppen();
        }
    }

    private static function kort(string $t, int $n): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $t));
        return mb_strlen($t) <= $n ? $t : rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, $n - 3)), ' ,.;:') . '...';
    }

    private static function alineas(string $t): string
    {
        $h = '';
        foreach (preg_split('/\R{2,}/', trim($t)) ?: [] as $a) {
            $h .= '<p>' . nl2br(esc_html(trim($a))) . '</p>';
        }
        return $h;
    }

    public static function inhoud(): string
    {
        $uid = self::wie();
        if (!self::magZien($uid)) {
            return '';
        }
        $p = Gegevens::van($uid);
        $h = Gegevens::openbaar($uid) ? '' : Weergave::melding('Dit profiel staat niet op de site. Alleen jij en de beheerder zien het.', 'goed');
        $h .= '<header class="km-bedrijf-kop">' . ($p['logo'] !== '' ? '<img src="' . esc_url(Gegevens::fotoUrl($p['logo'])) . '" alt="Logo van ' . esc_attr($p['naam']) . '">' : '') . '<div><h1 class="km-paginatitel">' . esc_html($p['naam']) . '</h1><p class="km-hulp-klein">Dit is een bedrijf, goedgekeurd door Klusmaat.' . ($p['kvk'] !== '' ? ' KVK ' . esc_html($p['kvk']) . '.' : '') . '</p>' . (string) apply_filters('klusmaat_profiel_onder_naam', '', $uid) . '</div></header>';
        $h .= '<div class="km-bedrijf-over">' . self::alineas($p['over']) . '</div>';
        $weetjes = Bedrijf::lijst($uid);
        $h .= $weetjes === '' ? '' : '<h2 class="km-sectiekop km-klein">Goed om te weten</h2>' . $weetjes . '<p class="km-hulp-klein">Dit geeft ' . esc_html($p['naam']) . ' zelf aan.</p>';
        $h .= '<dl class="km-gegevens">';
        foreach (Gegevens::vakwerk($uid) as $soort => $termen) {
            $h .= '<dt>' . esc_html($soort) . '</dt><dd>' . esc_html($termen === [] ? 'Ja' : implode(', ', array_map(static fn (\WP_Term $t): string => $t->name, $termen))) . '</dd>';
        }
        $h .= '<dt>Werkt in</dt><dd>' . esc_html(implode(', ', array_map(static fn (\WP_Term $t): string => $t->name, Gegevens::plaatsen($uid)))) . '</dd></dl>';

        $projecten = Gegevens::projecten($uid);
        if ($projecten !== []) {
            $h .= '<h2 class="km-sectiekop km-klein">Eerder gemaakt</h2>';
            foreach ($projecten as $pr) {
                $h .= '<article class="km-project"><h3>' . esc_html($pr->post_title) . '</h3>' . self::alineas($pr->post_content);
                $f = Gegevens::fotos($pr->ID);
                if ($f !== []) {
                    $h .= '<div class="km-projectfotos">';
                    foreach ($f as $i => $n) {
                        $h .= '<a href="' . esc_url(Gegevens::fotoUrl($n)) . '" target="_blank" rel="noopener"><img src="' . esc_url(Gegevens::fotoUrl($n)) . '" alt="' . esc_attr($pr->post_title . ', foto ' . ($i + 1)) . '" loading="lazy"></a>';
                    }
                    $h .= '</div>';
                }
                $h .= '</article>';
            }
        }
        $h .= (string) apply_filters('klusmaat_profiel_onderaan', '', $uid);
        $h .= '<p class="km-acties"><a class="km-knop" href="' . esc_url(Kern::url('werkbon')) . '">Zet je klus op de werkbon</a></p><p class="km-hulp-klein">Je klus is zichtbaar voor alle goedgekeurde klussers in jouw plaats. Wie hem oppakt, belt of appt je. Je ziet dan ook zijn adres, e-mailadres en telefoonnummer.</p><p class="km-hulp-klein">De afspraak over je klus maak je met de klusser, niet met Klusmaat.</p>';
        return Weergave::pagina($h);
    }

    /** Zichtbare klussers voor dit vak in deze plaats. Elke dag een andere volgorde, zodat iedereen een keer bovenaan staat. @return list<int> */
    public static function klussersVoor(int $soortId, int $plaatsId): array
    {
        $rijen = [];
        foreach (get_users(['role' => Kern::ROL_KLUSSER, 'fields' => 'ID', 'number' => 500, 'meta_key' => Gegevens::SLUG]) as $uid) {
            $uid = (int) $uid;
            $soorten = array_map('intval', (array) (get_user_meta($uid, 'klusmaat_soorten', true) ?: []));
            $plaatsen = array_map('intval', (array) (get_user_meta($uid, 'klusmaat_plaatsen', true) ?: []));
            if (in_array($plaatsId, $plaatsen, true) && ($soortId === 0 || in_array($soortId, $soorten, true)) && Gegevens::openbaar($uid)) {
                $rijen[md5(gmdate('Y-m-d') . $uid)] = $uid;
            }
        }
        ksort($rijen);
        return array_values($rijen);
    }

    /** Op /schilder/wouw/: welke klussers hier werken. Een betaalde plek staat bovenaan en is altijd als betaald te herkennen. */
    public static function opLokaal(string $html, int $soortId, ?array $plaats): string
    {
        $rijen = $plaats === null ? [] : self::klussersVoor($soortId, (int) $plaats['id']);
        if ($rijen === []) {
            return $html;
        }
        /** @var array<int,array{url:string,label:string}> $betaald */
        $betaald = array_intersect_key((array) apply_filters('klusmaat_profiel_betaald', [], $soortId, (int) $plaats['id'], $rijen), array_flip($rijen));
        $h = '<h2>Klussers in ' . esc_html($plaats['naam']) . '</h2>';
        if ($betaald !== []) {
            $h .= '<p class="km-hulp-klein">' . (count($betaald) === 1 ? 'De bovenste plek is betaald' : 'De bovenste ' . count($betaald) . ' plekken zijn betaald') . '. De rest staat elke dag in een andere volgorde.</p>';
        }
        if ($betaald === []) {
            $h .= '<p class="km-hulp-klein">De volgorde is elke dag anders. Klussers kunnen hier geen betere plek kopen.</p>';
        }
        $h .= '<ul class="km-klusrijen">';
        foreach (array_slice(array_merge(array_keys($betaald), array_values(array_diff($rijen, array_keys($betaald)))), 0, 12) as $uid) {
            $p = Gegevens::van($uid);
            $b = $betaald[$uid] ?? null;
            $h .= '<li><a href="' . esc_url($b['url'] ?? Gegevens::url($uid)) . '"' . ($b ? ' rel="sponsored nofollow"' : '') . '>' . ($b ? '<span class="km-betaald">' . esc_html($b['label']) . '</span>' : '') . '<span class="km-rij-naam">' . esc_html($p['naam']) . '</span><span class="km-rij-hulp">' . esc_html(self::kort($p['over'], 110)) . '</span></a></li>';
        }
        return $html . $h . '</ul>';
    }
}
