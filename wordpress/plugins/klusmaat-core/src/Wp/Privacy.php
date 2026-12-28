<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\Telefoon;

/** Koppelt Klusmaat aan de privacytools van WordPress: inzage en verwijdering op verzoek. */
final class Privacy
{
    public static function haken(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
        add_action('admin_init', [self::class, 'beleidstekst']);
    }

    /** @param array<string,mixed> $lijst */
    public static function exporters(array $lijst): array
    {
        $lijst['klusmaat'] = ['exporter_friendly_name' => 'Klusmaat werkbonnen', 'callback' => [self::class, 'exporteer']];
        return $lijst;
    }

    /** @param array<string,mixed> $lijst */
    public static function erasers(array $lijst): array
    {
        $lijst['klusmaat'] = ['eraser_friendly_name' => 'Klusmaat werkbonnen', 'callback' => [self::class, 'wis']];
        return $lijst;
    }

    /** @return array{data:list<array<string,mixed>>, done:bool} */
    public static function exporteer(string $email): array
    {
        $data = [];
        foreach (Plugin::kern()->aanvragen->gegevensVanEmail($email) as $r) {
            $data[] = [
                'group_id' => 'klusmaat-werkbon', 'group_label' => 'Werkbonnen', 'item_id' => 'werkbon-' . $r['id'],
                'data' => [
                    ['name' => 'Soort klus', 'value' => WpCatalogus::naam((int) $r['klustype_id'], WpCatalogus::KLUSTYPE)],
                    ['name' => 'Plaats', 'value' => WpCatalogus::naam((int) $r['plaats_id'], WpCatalogus::PLAATS)],
                    ['name' => 'Omschrijving', 'value' => (string) $r['omschrijving']],
                    ['name' => 'Naam', 'value' => (string) $r['naam']],
                    ['name' => 'Telefoon', 'value' => Telefoon::tekst($r)],
                    ['name' => 'Adres', 'value' => $r['adres'] . ', ' . $r['postcode']],
                    ['name' => 'Bellen', 'value' => Weergave::belmomenten((string) $r['bel_momenten'])],
                    ['name' => 'Geplaatst op', 'value' => Weergave::datum((string) $r['aangemaakt_op'])],
                ],
            ];
        }
        $u = get_user_by('email', $email);
        if ($u && Plugin::isKlusser($u)) {
            $rij = [];
            foreach (array_filter(Wijziging::huidig($u->ID)) as $k => $v) {
                $rij[] = ['name' => Wijziging::VELDEN[$k], 'value' => $v];
            }
            foreach (Bedrijf::regels($u->ID) as $r) {
                $rij[] = ['name' => 'Antwoord voor klanten', 'value' => $r];
            }
            $data[] = ['group_id' => 'klusmaat-klusser', 'group_label' => 'Klusser', 'item_id' => 'klusser-' . $u->ID, 'data' => $rij];
        }
        return ['data' => $data, 'done' => true];
    }

    /** @return array{items_removed:bool, items_retained:bool, messages:list<string>, done:bool} */
    public static function wis(string $email): array
    {
        $ids = array_map('intval', array_column(Plugin::kern()->aanvragen->gegevensVanEmail($email), 'id'));
        $n = Plugin::kern()->aanvragen->wisGegevensVanEmail($email, get_current_user_id());
        // Aanvullingen wissen hier wat zij bij deze klussen bewaren, zoals foto's.
        do_action('klusmaat_gegevens_gewist', $ids);
        return ['items_removed' => $n > 0, 'items_retained' => false, 'messages' => $n > 0 ? [$n . ' werkbon(nen) gewist en gesloten.'] : [], 'done' => true];
    }

    public static function beleidstekst(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        wp_add_privacy_policy_content('Klusmaat', wp_kses_post(
            '<h2>Werkbonnen</h2><p>Als je een klus plaatst, bewaren we je naam, e-mailadres, telefoonnummer, adres, wanneer je gebeld wilt worden en de omschrijving van de klus. Klussers zien je naam, telefoon, e-mail en adres pas als ze je klus oppakken. Gesloten klussen worden na de ingestelde bewaartermijn gewist.</p><h2>Klussers</h2><p>Als klusser bewaren we je naam, bedrijfsnaam, KVK-nummer, adres, e-mailadres, telefoonnummer, werkgebied, soorten klussen, je antwoorden voor klanten en je credits. Je bedrijfsnaam, KVK-nummer en antwoorden staan op je profiel als je dat aanzet. Klanten van klussen die je oppakt, zien ook je adres, e-mailadres en telefoonnummer. Dat hoort bij de regels voor online platforms.</p>'
        ));
    }
}
