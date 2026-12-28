<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;

final class Start
{
    public static function haken(): void
    {
        add_action('init', [self::class, 'bijwerken'], 20);
        Api::haken();
        Pagina::haken();
        Seintje::haken();
        Beheer::haken();
        add_action('klusmaat_gegevens_gewist', static function (array $ids): void {
            Opslag::wisKlussen(array_map('intval', $ids));
        });
        add_action('klusmaat_dagelijks', [Opslag::class, 'opruimen'], 20);
        add_action('delete_user', [Opslag::class, 'wisKlusser']);
        add_filter('wp_privacy_personal_data_exporters', static function (array $l): array {
            $l['klusmaat-gesprekken'] = ['exporter_friendly_name' => 'Klusmaat gesprekken', 'callback' => [self::class, 'export']];
            return $l;
        });
        add_action('admin_init', static function (): void {
            if (function_exists('wp_add_privacy_policy_content')) {
                wp_add_privacy_policy_content('Klusmaat Gesprekken', '<h2>Berichten tussen klant en klusser</h2><p>Pakt een klusser je klus op, dan kunnen jullie elkaar berichten sturen op de site. We bewaren die berichten tot de gegevens van de klus worden gewist. Wij lezen een gesprek alleen als een van jullie het meldt.</p>');
            }
        });
    }

    public static function bijwerken(): void
    {
        if (get_option('klusmaat_gesprekken_versie') === '1') {
            return;
        }
        Opslag::bijwerken();
        if (get_post_status((int) get_option(Pagina::OPTIE, 0)) !== 'publish') {
            $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Gesprek', 'post_name' => 'gesprek', 'post_content' => '[klusmaat_gesprek]']);
            if (!$id || is_wp_error($id)) {
                return;
            }
            update_option(Pagina::OPTIE, (int) $id, true);
        }
        update_option('klusmaat_gesprekken_versie', '1', true);
    }

    /** @return array{data:list<array<string,mixed>>,done:bool} */
    public static function export(string $email): array
    {
        $data = [];
        $voeg = static function (array $g) use (&$data): void {
            foreach (Opslag::berichten((int) $g['id']) as $b) {
                $data[] = ['group_id' => 'klusmaat-gesprek', 'group_label' => 'Berichten', 'item_id' => 'bericht-' . $b['id'], 'data' => [['name' => 'Klus', 'value' => (string) $g['aanvraag_id']], ['name' => 'Van', 'value' => (string) $b['van']], ['name' => 'Tijd', 'value' => Weergave::datum((string) $b['aangemaakt_op'])], ['name' => 'Bericht', 'value' => (string) $b['tekst']]]];
            }
        };
        foreach (Kern::kern()->aanvragen->gegevensVanEmail($email) as $k) {
            foreach (Kern::kern()->aanvragen->klussersVan((int) $k['id']) as $uid) {
                if ($g = Opslag::van((int) $k['id'], $uid)) {
                    $voeg($g);
                }
            }
        }
        if ($u = get_user_by('email', $email)) {
            foreach (Kern::kern()->aanvragen->mijnKlussen($u->ID) as $k) {
                if ($g = Opslag::van((int) $k['id'], $u->ID)) {
                    $voeg($g);
                }
            }
        }
        return ['data' => $data, 'done' => true];
    }
}
