<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/** De schermen Plaatsen en Soorten klussen: in het menu, zonder loze velden, met volgorde en bescherming tegen verwijderen. */
final class BeheerTermen
{
    private const TAX = [WpCatalogus::PLAATS, WpCatalogus::KLUSTYPE];

    public static function haken(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 11);
        add_filter('parent_file', [self::class, 'menuActief']);
        add_action('admin_head-edit-tags.php', [self::class, 'opmaak']);
        add_action('admin_head-term.php', [self::class, 'opmaak']);
        foreach (self::TAX as $tax) {
            add_filter('manage_edit-' . $tax . '_columns', [self::class, 'kolommen'], 5);
            add_filter('manage_' . $tax . '_custom_column', [self::class, 'kolom'], 10, 3);
            add_filter($tax . '_row_actions', [self::class, 'acties'], 10, 2);
        }
        add_action('pre_delete_term', [self::class, 'nietVerwijderen'], 10, 2);
        add_action(WpCatalogus::KLUSTYPE . '_add_form_fields', static function (): void {
            echo '<div class="form-field"><label for="km-volgorde">Volgorde</label><input id="km-volgorde" name="km_volgorde" type="number" min="1" max="99" value=""><p>' . esc_html(self::volgordeHulp()) . '</p></div>';
        });
        add_action(WpCatalogus::KLUSTYPE . '_edit_form_fields', static function (\WP_Term $t): void {
            if ($t->parent > 0) {
                return;
            }
            echo '<tr class="form-field"><th scope="row"><label for="km-volgorde">Volgorde</label></th><td><input id="km-volgorde" name="km_volgorde" type="number" min="1" max="99" value="' . esc_attr((string) get_term_meta($t->term_id, 'volgorde', true)) . '"><p class="description">' . esc_html(self::volgordeHulp()) . '</p></td></tr>';
        });
        foreach (['created_', 'edited_'] as $haak) {
            add_action($haak . WpCatalogus::KLUSTYPE, [self::class, 'bewaarVolgorde']);
        }
    }

    private static function volgordeHulp(): string
    {
        return 'Laag getal staat vooraan op de site. Alleen voor hoofdsoorten, niet voor categorieën eronder.';
    }

    private static function url(string $tax): string
    {
        return 'edit-tags.php?taxonomy=' . $tax . '&post_type=klusmaat_klus';
    }

    public static function menu(): void
    {
        add_submenu_page('klusmaat', 'Plaatsen', 'Plaatsen', Plugin::BEHEER, self::url(WpCatalogus::PLAATS));
        add_submenu_page('klusmaat', 'Soorten klussen', 'Soorten klussen', Plugin::BEHEER, self::url(WpCatalogus::KLUSTYPE));
    }

    /** Houdt het menu Klusmaat open en markeert het goede onderdeel. */
    public static function menuActief(mixed $ouder): mixed
    {
        global $submenu_file, $taxnow;
        if (in_array($taxnow, self::TAX, true)) {
            $submenu_file = self::url($taxnow);
            return 'klusmaat';
        }
        return $ouder;
    }

    /** Beschrijving doet niets op de site, dus die verbergen we. De slug heet hier gewoon "Naam in de link". */
    public static function opmaak(): void
    {
        global $taxnow;
        if (!in_array($taxnow, self::TAX, true)) {
            return;
        }
        echo '<style>.term-description-wrap,.term-name-wrap p{display:none!important}</style>';
        $slug = $taxnow === WpCatalogus::PLAATS
            ? 'Zo staat de plaats in de link, bijvoorbeeld /schilder/roosendaal/. Laat leeg, dan maken we hem zelf.'
            : 'Zo staat de soort in de link. Laat leeg, dan maken we hem zelf.';
        echo '<script>document.addEventListener("DOMContentLoaded",function(){var w=document.querySelector(".term-slug-wrap");if(w){var l=w.querySelector("label"),p=w.querySelector("p");if(l)l.textContent="Naam in de link";if(p)p.textContent=' . wp_json_encode($slug, JSON_HEX_TAG) . ';}});</script>';
    }

    /** @param array<string,string> $k */
    public static function kolommen(array $k): array
    {
        unset($k['description'], $k['posts']);
        if (isset($k['slug'])) {
            $k['slug'] = 'Naam in de link';
        }
        $k['km_klussen'] = 'Klussen';
        $k['km_klussers'] = 'Klussers';
        if (($GLOBALS['taxnow'] ?? '') === WpCatalogus::PLAATS) {
            $k['km_postcodes'] = 'Postcodes';
        }
        if (($GLOBALS['taxnow'] ?? '') === WpCatalogus::KLUSTYPE) {
            $k['km_volgorde'] = 'Volgorde';
        }
        return $k;
    }

    public static function kolom(mixed $inhoud, string $kolom, int $id): mixed
    {
        return match ($kolom) {
            'km_klussen' => (string) self::klussen($id),
            'km_klussers' => (string) self::klussers($id),
            'km_postcodes' => esc_html(implode(', ', Postcode::van($id)) ?: 'niet ingevuld'),
            'km_volgorde' => esc_html((string) get_term_meta($id, 'volgorde', true) ?: '-'),
            default => $inhoud,
        };
    }

    private static function klussen(int $id): int
    {
        global $wpdb;
        $t = get_term($id);
        $kolom = $t instanceof \WP_Term && $t->taxonomy === WpCatalogus::PLAATS ? 'plaats_id' : 'klustype_id';
        $ids = $kolom === 'plaats_id' ? [$id] : WpCatalogus::metKinderen($id);
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $wpdb->prefix . "klusmaat_aanvragen WHERE {$kolom} IN (" . implode(',', array_map('intval', $ids)) . ')');
    }

    private static function klussers(int $id): int
    {
        $t = get_term($id);
        $meta = $t instanceof \WP_Term && $t->taxonomy === WpCatalogus::PLAATS ? 'klusmaat_plaatsen' : 'klusmaat_soorten';
        $n = 0;
        foreach (get_users(['role' => Plugin::ROL_KLUSSER, 'fields' => 'ID', 'number' => 1000]) as $uid) {
            $n += in_array($id, array_map('intval', (array) get_user_meta((int) $uid, $meta, true)), true) ? 1 : 0;
        }
        return $n;
    }

    /** @param array<string,string> $acties */
    public static function acties(array $acties, \WP_Term $t): array
    {
        if (self::klussen($t->term_id) + self::klussers($t->term_id) > 0) {
            unset($acties['delete']);
        }
        return $acties;
    }

    /** Ook via bulkacties of het bewerkscherm: een term in gebruik verdwijnt niet, anders raken klussen hun plaats of soort kwijt. */
    public static function nietVerwijderen(int $id, string $tax): void
    {
        if (!in_array($tax, self::TAX, true)) {
            return;
        }
        $klussen = self::klussen($id);
        $klussers = self::klussers($id);
        if ($klussen + $klussers > 0) {
            wp_die(esc_html(sprintf('%s kan niet weg: er hangen nog %d klus(sen) en %d klusser(s) aan. Hernoem hem, of haal hem eerst bij de klussers weg.', WpCatalogus::naam($id, $tax), $klussen, $klussers)), 'Nog in gebruik', ['response' => 409, 'back_link' => true]);
        }
    }

    public static function bewaarVolgorde(int $id): void
    {
        if (!isset($_POST['km_volgorde']) || !current_user_can(Plugin::BEHEER)) { // phpcs:ignore WordPress.Security.NonceVerification -- WordPress controleert de nonce van het termformulier.
            return;
        }
        $v = absint($_POST['km_volgorde']); // phpcs:ignore WordPress.Security.NonceVerification
        $v > 0 ? update_term_meta($id, 'volgorde', min(99, $v)) : delete_term_meta($id, 'volgorde');
    }
}
