<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/** Hoort de postcode bij de gekozen plaats? De cijfers per plaats staan bij Klusmaat > Plaatsen. Niets ingevuld betekent: niet controleren. */
final class Postcode
{
    public const META = 'postcodes';

    /** Beginstand. Aan de rand van een dorp lopen gebieden in elkaar over, dus daar staan er meer dan één. */
    private const START = [
        'roosendaal' => '4700,4701,4702,4703,4704,4705,4706,4707,4708',
        'bergen-op-zoom' => '4600,4611,4612,4613,4614,4615,4616,4617,4621,4622,4623,4624,4625',
        'halsteren' => '4661', 'wouw' => '4724,4702', 'nispen' => '4709', 'heerle' => '4726,4724', 'hoogerheide' => '4631',
        'ossendrecht' => '4641', 'lepelstraat' => '4664', 'moerstraten' => '4727,4726',
    ];

    public static function haken(): void
    {
        add_action(WpCatalogus::PLAATS . '_add_form_fields', static function (): void {
            echo '<div class="form-field"><label for="km-postcodes">Postcodes</label><input id="km-postcodes" name="km_postcodes" type="text" value=""><p>' . esc_html(self::hulp()) . '</p></div>';
        });
        add_action(WpCatalogus::PLAATS . '_edit_form_fields', static function (\WP_Term $t): void {
            echo '<tr class="form-field"><th scope="row"><label for="km-postcodes">Postcodes</label></th><td><input id="km-postcodes" name="km_postcodes" type="text" value="' . esc_attr(implode(', ', self::van($t->term_id))) . '"><p class="description">' . esc_html(self::hulp()) . '</p></td></tr>';
        });
        foreach (['created_', 'edited_'] as $haak) {
            add_action($haak . WpCatalogus::PLAATS, static function (int $id): void {
                if (isset($_POST['km_postcodes']) && is_string($_POST['km_postcodes']) && current_user_can(Plugin::BEHEER)) { // phpcs:ignore WordPress.Security.NonceVerification -- WordPress controleert de nonce van het termformulier.
                    update_term_meta($id, self::META, implode(',', self::schoon(wp_unslash($_POST['km_postcodes'])))); // phpcs:ignore WordPress.Security.NonceVerification
                }
            });
        }
    }

    private static function hulp(): string
    {
        return 'De vier cijfers, met een komma ertussen. Een klant die deze plaats kiest, moet een van deze postcodes hebben. Leeg = niet controleren.';
    }

    /** @return list<string> */
    private static function schoon(string $t): array
    {
        preg_match_all('/(?<!\d)[1-9]\d{3}(?!\d)/', $t, $m);
        return array_values(array_unique($m[0]));
    }

    /** @return list<string> */
    public static function van(int $plaatsId): array
    {
        $v = get_term_meta($plaatsId, self::META, true);
        if (!metadata_exists('term', $plaatsId, self::META)) {
            $t = get_term($plaatsId, WpCatalogus::PLAATS);
            $v = $t instanceof \WP_Term ? (self::START[sanitize_title($t->name)] ?? '') : '';
        }
        return self::schoon((string) $v);
    }

    /** Leeg als de postcode bij de plaats past. Anders een uitleg waar de klant iets mee kan. */
    public static function fout(int $plaatsId, string $postcode): string
    {
        $cijfers = substr((string) preg_replace('/\s+/', '', $postcode), 0, 4);
        $mag = self::van($plaatsId);
        if ($mag === [] || in_array($cijfers, $mag, true)) {
            return '';
        }
        $hier = WpCatalogus::naam($plaatsId, WpCatalogus::PLAATS);
        // Staat de postcode bij meer plaatsen, dan wint de plaats waar hij vooraan staat.
        $bij = [];
        foreach (WpCatalogus::plaatsen() as $p) {
            $plek = array_search($cijfers, self::van($p->term_id), true);
            if ($plek !== false) {
                $bij[$p->name] = $plek;
            }
        }
        if ($bij !== []) {
            asort($bij);
            return 'Deze postcode hoort bij ' . array_key_first($bij) . ', maar je koos ' . $hier . '. Pas je postcode aan, of ga terug naar blad 1 en kies een andere plaats.';
        }
        return 'Deze postcode hoort niet bij ' . $hier . '. Klopt hij wel, dan werken we nog niet in jouw plaats.';
    }
}
