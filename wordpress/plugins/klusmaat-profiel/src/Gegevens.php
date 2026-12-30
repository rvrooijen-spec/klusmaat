<?php
declare(strict_types=1);

namespace Klusmaat\Profiel;

use Klusmaat\Core\Aanvragen;
use Klusmaat\Core\Wp\Bedrijf;
use Klusmaat\Core\Wp\Beeld;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\WpCatalogus;

/** Het profiel van een klusser (gebruikersmeta) en zijn projecten (eigen berichttype). */
final class Gegevens
{
    public const PROJECT = 'klusmaat_project';
    public const META = 'klusmaat_profiel';
    public const SLUG = 'klusmaat_profiel_slug';
    public const VERBORGEN = 'klusmaat_profiel_verborgen';
    public const FOTOS = 'klusmaat_project_fotos';
    public const OPTIE = 'klusmaat_profiel';
    public const MAX_PROJECTEN = 30;
    public const MAX_FOTOS = 6;

    public static function registreer(): void
    {
        $b = Kern::BEHEER;
        register_post_type(self::PROJECT, [
            'labels' => ['name' => 'Projecten', 'singular_name' => 'Project', 'menu_name' => 'Projecten', 'edit_item' => 'Project bekijken', 'search_items' => 'Projecten zoeken', 'not_found' => 'Nog geen projecten.', 'not_found_in_trash' => 'Geen projecten in de prullenbak.'],
            'public' => false, 'show_ui' => true, 'show_in_menu' => 'klusmaat', 'show_in_rest' => false, 'supports' => ['title', 'editor', 'author'], 'map_meta_cap' => false,
            'capabilities' => ['edit_post' => $b, 'read_post' => $b, 'delete_post' => $b, 'edit_posts' => $b, 'edit_others_posts' => $b, 'publish_posts' => $b, 'read_private_posts' => $b, 'delete_posts' => $b, 'delete_others_posts' => $b, 'delete_published_posts' => $b, 'delete_private_posts' => $b, 'edit_published_posts' => $b, 'edit_private_posts' => $b, 'create_posts' => 'do_not_allow'],
        ]);
    }

    public static function map(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/klusmaat-profiel';
    }

    public static function fotoUrl(string $naam): string
    {
        return Beeld::geldigeNaam($naam) ? wp_upload_dir(null, false)['baseurl'] . '/klusmaat-profiel/' . $naam : '';
    }

    /** @return array{index:int} */
    public static function opties(): array
    {
        $o = get_option(self::OPTIE, []);
        return ['index' => empty($o['index']) ? 0 : 1];
    }

    /** @return array{naam:string,over:string,kvk:string,logo:string,zichtbaar:int} */
    public static function van(int $uid): array
    {
        $m = get_user_meta($uid, self::META, true);
        $m = is_array($m) ? $m : [];
        // Bedrijfsnaam en KVK-nummer komen uit de gegevens die het beheer heeft goedgekeurd. Het profiel zelf is de terugval voor oude profielen.
        $b = Bedrijf::van($uid);
        if (($m['naam'] ?? '') !== '' && $b['bedrijf'] !== '') {
            $m['naam'] = $b['bedrijf'];
            $m['kvk'] = $b['kvk'];
        }
        return ['naam' => (string) ($m['naam'] ?? ''), 'over' => (string) ($m['over'] ?? ''), 'kvk' => (string) ($m['kvk'] ?? ''), 'logo' => (string) ($m['logo'] ?? ''), 'zichtbaar' => empty($m['zichtbaar']) ? 0 : 1];
    }

    /** @param array<string,mixed> $w */
    public static function bewaar(int $uid, array $w): void
    {
        update_user_meta($uid, self::META, ['naam' => $w['naam'], 'over' => $w['over'], 'kvk' => $w['kvk'], 'logo' => $w['logo'], 'zichtbaar' => $w['zichtbaar'] ? 1 : 0]);
        if ($w['naam'] !== '' && (string) get_user_meta($uid, self::SLUG, true) === '') {
            update_user_meta($uid, self::SLUG, self::vrijeSlug($w['naam'], $uid));
        }
        do_action('klusmaat_klusser_gewijzigd', $uid);
    }

    /** De link blijft gelijk als de naam later verandert, zodat gedeelde links blijven werken. */
    private static function vrijeSlug(string $naam, int $uid): string
    {
        $basis = mb_substr(sanitize_title($naam) ?: 'klusser', 0, 60);
        $slug = $basis;
        for ($i = 2; ($ander = self::zoek($slug)) !== 0 && $ander !== $uid; $i++) {
            $slug = $basis . '-' . $i;
        }
        return $slug;
    }

    public static function zoek(string $slug): int
    {
        $r = $slug === '' ? [] : get_users(['meta_key' => self::SLUG, 'meta_value' => $slug, 'fields' => 'ID', 'number' => 1]);
        return (int) ($r[0] ?? 0);
    }

    public static function url(int $uid): string
    {
        $slug = (string) get_user_meta($uid, self::SLUG, true);
        return $slug === '' ? '' : home_url('/bedrijf/' . $slug . '/');
    }

    /** Mag iedereen dit profiel zien? Alleen van goedgekeurde klussers die het zelf hebben aangezet. */
    public static function openbaar(int $uid): bool
    {
        // De proefklusser ziet zijn eigen profiel, verder niemand.
        if (\Klusmaat\Core\Wp\Proef::is($uid) && !\Klusmaat\Core\Wp\Proef::actief()) {
            return false;
        }
        $p = self::van($uid);
        return $p['zichtbaar'] === 1 && $p['naam'] !== '' && $p['over'] !== '' && !get_user_meta($uid, self::VERBORGEN, true) && Kern::kern()->klussers->status($uid) === 'goedgekeurd' && Kern::pauze($uid) === '';
    }

    /** @return list<\WP_Term> */
    public static function plaatsen(int $uid): array
    {
        $ids = array_map('intval', (array) (get_user_meta($uid, 'klusmaat_plaatsen', true) ?: []));
        return array_values(array_filter(WpCatalogus::plaatsen(), static fn (\WP_Term $t): bool => in_array($t->term_id, $ids, true)));
    }

    /** @return array<string,list<\WP_Term>> Per soort de categorieën die deze klusser doet, op alfabet. */
    public static function vakwerk(int $uid): array
    {
        $typen = WpCatalogus::typenVan($uid);
        $uit = [];
        foreach (WpCatalogus::soorten() as $s) {
            if (in_array($s->term_id, $typen, true)) {
                $uit[$s->name] = array_values(array_filter(WpCatalogus::categorieen($s->term_id), static fn (\WP_Term $t): bool => in_array($t->term_id, $typen, true)));
            }
        }
        return $uit;
    }

    // Projecten

    /** @return list<\WP_Post> */
    public static function projecten(int $uid, bool $ookConcepten = false): array
    {
        return get_posts(['post_type' => self::PROJECT, 'author' => $uid, 'post_status' => $ookConcepten ? ['publish', 'draft'] : 'publish', 'numberposts' => self::MAX_PROJECTEN, 'orderby' => 'date', 'order' => 'DESC']);
    }

    /** Alleen het project van deze klusser zelf. */
    public static function project(int $id, int $uid): ?\WP_Post
    {
        $p = get_post($id);
        return $p instanceof \WP_Post && $p->post_type === self::PROJECT && (int) $p->post_author === $uid && in_array($p->post_status, ['publish', 'draft'], true) ? $p : null;
    }

    /** @return list<string> */
    public static function fotos(int $projectId): array
    {
        $f = get_post_meta($projectId, self::FOTOS, true);
        return is_array($f) ? array_values(array_filter($f, [Beeld::class, 'geldigeNaam'])) : [];
    }

    public static function wisProject(int $id): void
    {
        foreach (self::fotos($id) as $f) {
            Beeld::wis(self::map(), $f);
        }
        wp_delete_post($id, true);
    }

    public static function wisGebruiker(int $uid): void
    {
        $logo = self::van($uid)['logo'];
        if ($logo !== '') {
            Beeld::wis(self::map(), $logo);
        }
        foreach (get_posts(['post_type' => self::PROJECT, 'author' => $uid, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']) as $id) {
            self::wisProject((int) $id);
        }
    }

    /** Klanten bereiken een klusser via de werkbon. Contactgegevens en links horen daarom niet in openbare teksten. */
    public static function heeftContact(string $tekst): bool
    {
        return Aanvragen::bevatContactgegevens($tekst) || preg_match('#https?://|www\.|\b[a-z0-9-]+\.(nl|com|net|eu|be)\b#iu', $tekst) === 1;
    }
}
