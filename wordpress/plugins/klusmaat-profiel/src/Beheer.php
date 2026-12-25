<?php
declare(strict_types=1);

namespace Klusmaat\Profiel;

use Klusmaat\Core\Wp\Plugin as Kern;

/** Wat de beheerder ziet: profiel bij de klusser, foto's bij een project en de keuze voor Google. */
final class Beheer
{
    public static function haken(): void
    {
        add_filter('klusmaat_beheer_klusser_blokken', [self::class, 'blok'], 10, 2);
        add_filter('klusmaat_beheer_klusser_regel', static function (string $h, int $uid): string {
            return Gegevens::openbaar($uid) ? $h . '<br><a href="' . esc_url(Gegevens::url($uid)) . '">Profiel bekijken</a>' : $h;
        }, 10, 2);
        add_action('admin_post_km_profiel_zicht', [self::class, 'zicht']);
        add_action('admin_post_km_profiel_index', [self::class, 'index']);
        add_action('add_meta_boxes_' . Gegevens::PROJECT, static function (): void {
            add_meta_box('km_project_fotos', 'Foto\'s', static function (\WP_Post $p): void {
                echo '<div style="display:flex;gap:8px;flex-wrap:wrap">';
                foreach (Gegevens::fotos($p->ID) as $n) {
                    echo '<a href="' . esc_url(Gegevens::fotoUrl($n)) . '" target="_blank"><img src="' . esc_url(Gegevens::fotoUrl($n)) . '" alt="" style="width:160px;height:160px;object-fit:cover"></a>';
                }
                echo '</div>';
            }, Gegevens::PROJECT);
        });
        // Definitief verwijderd in het beheer: dan ook de bestanden weg.
        add_action('before_delete_post', static function (int $id): void {
            if (get_post_type($id) === Gegevens::PROJECT) {
                foreach (Gegevens::fotos($id) as $n) {
                    \Klusmaat\Core\Wp\Beeld::wis(Gegevens::map(), $n);
                }
            }
        });
    }

    private static function eis(string $nonce): void
    {
        if (!current_user_can(Kern::BEHEER)) {
            wp_die('Geen toegang.', '', ['response' => 403]);
        }
        check_admin_referer($nonce);
    }

    public static function blok(string $h, int $uid): string
    {
        $p = Gegevens::van($uid);
        $weg = (bool) get_user_meta($uid, Gegevens::VERBORGEN, true);
        $start = static fn (string $actie): string => '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . $actie . '"><input type="hidden" name="user_id" value="' . $uid . '">' . wp_nonce_field($actie, '_wpnonce', true, false);
        $h .= '<div class="km-kaart"><h2>Bedrijfsprofiel</h2>';
        if ($p['naam'] === '') {
            return $h . '<p>Nog niet ingevuld. De klusser doet dat zelf via Mijn klussen.</p></div>';
        }
        $h .= '<p><strong>' . esc_html($p['naam']) . '</strong>, ' . count(Gegevens::projecten($uid)) . ' project(en). ' . ($weg ? 'Door jou van de site gehaald.' : (Gegevens::openbaar($uid) ? 'Staat op de site.' : 'Staat niet op de site.')) . '</p><p><a class="button" href="' . esc_url(Gegevens::url($uid)) . '">Bekijken</a> <a class="button" href="' . esc_url(admin_url('edit.php?post_type=' . Gegevens::PROJECT . '&author=' . $uid)) . '">Projecten</a></p>';
        $h .= $start('km_profiel_zicht') . '<input type="hidden" name="weg" value="' . ($weg ? 0 : 1) . '"><button class="button">' . ($weg ? 'Weer toestaan' : 'Van de site halen') . '</button></form>';
        $h .= $start('km_profiel_index') . '<p><label><input type="checkbox" name="index" value="1"' . checked(Gegevens::opties()['index'], 1, false) . '> Profielen mogen in Google (geldt voor alle klussers)</label> <button class="button">Opslaan</button></p></form></div>';
        return $h;
    }

    private static function terug(): never
    {
        wp_safe_redirect(admin_url('admin.php?page=klusmaat-klussers&klusser=' . absint($_POST['user_id'] ?? 0) . '&bewaard=1')); // phpcs:ignore WordPress.Security.NonceVerification
        exit;
    }

    public static function zicht(): void
    {
        self::eis('km_profiel_zicht');
        $uid = absint($_POST['user_id'] ?? 0);
        !empty($_POST['weg']) ? update_user_meta($uid, Gegevens::VERBORGEN, 1) : delete_user_meta($uid, Gegevens::VERBORGEN);
        self::terug();
    }

    public static function index(): void
    {
        self::eis('km_profiel_index');
        update_option(Gegevens::OPTIE, ['index' => empty($_POST['index']) ? 0 : 1], true);
        self::terug();
    }
}
