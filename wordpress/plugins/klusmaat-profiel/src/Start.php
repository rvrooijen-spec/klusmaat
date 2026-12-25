<?php
declare(strict_types=1);

namespace Klusmaat\Profiel;

final class Start
{
    public const VERSIE = '0.1.0';

    public static function haken(): void
    {
        add_action('init', [Gegevens::class, 'registreer'], 6);
        add_action('init', [Pagina::class, 'regels'], 6);
        add_action('init', [self::class, 'bijwerken'], 20);
        Bewerken::haken();
        Pagina::haken();
        Beheer::haken();
        add_action('delete_user', [Gegevens::class, 'wisGebruiker']);
    }

    public static function bijwerken(): void
    {
        if (get_option('klusmaat_profiel_versie') === self::VERSIE) {
            return;
        }
        $paginas = (array) get_option('klusmaat_profiel_paginas', []);
        foreach (['bewerken' => ['Mijn bedrijfsprofiel', 'mijn-profiel', '[klusmaat_mijn_profiel]'], 'bedrijf' => ['Bedrijf', 'bedrijf', '[klusmaat_bedrijf]']] as $k => [$titel, $slug, $inhoud]) {
            if (!empty($paginas[$k]) && get_post_status((int) $paginas[$k]) === 'publish') {
                continue;
            }
            $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $titel, 'post_name' => $slug, 'post_content' => $inhoud]);
            if ($id && !is_wp_error($id)) {
                $paginas[$k] = (int) $id;
            }
        }
        update_option('klusmaat_profiel_paginas', $paginas, true);
        Pagina::regels();
        flush_rewrite_rules(false);
        update_option('klusmaat_profiel_versie', self::VERSIE, true);
    }

    public static function paginaId(string $k): int
    {
        return (int) (((array) get_option('klusmaat_profiel_paginas', []))[$k] ?? 0);
    }

    public static function is(string $k): bool
    {
        $id = self::paginaId($k);
        return $id > 0 && is_page($id);
    }

    public static function bewerkUrl(array $args = []): string
    {
        return add_query_arg($args, (string) get_permalink(self::paginaId('bewerken')));
    }
}
