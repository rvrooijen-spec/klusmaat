<?php
declare(strict_types=1);

namespace Klusmaat\Fotos;

use Klusmaat\Core\Wp\Beeld;
use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;

/** Het fotoveld op de werkbon, het tonen van foto's en de controle wie ze mag zien. */
final class Fotos
{
    public const MAX = 5;
    /** Zoveel dagen na het sluiten van de klus worden de foto's gewist. */
    private const BEWAAR_DAGEN = 30;

    /** @var list<string> Foto's die klaarstaan voor deze werkbon. */
    private static array $klaar = [];

    public static function haken(): void
    {
        add_action('init', [Opslag::class, 'bijwerken']);
        add_filter('klusmaat_werkbon_na_omschrijving', [self::class, 'veld'], 10, 2);
        add_filter('klusmaat_werkbon_fouten', [self::class, 'ontvang'], 10, 2);
        add_action('klusmaat_klus_geplaatst', static function (int $id): void {
            Opslag::koppel(self::$klaar, $id);
        }, 5);
        add_filter('klusmaat_klus_details', [self::class, 'details'], 10, 4);
        add_filter('klusmaat_open_klus_details', [self::class, 'aantal'], 10, 2);
        add_action('template_redirect', [self::class, 'toon'], 0);
        add_action('klusmaat_gegevens_gewist', static function (array $ids): void {
            array_map([Opslag::class, 'wisVan'], array_map('intval', $ids));
        });
        add_action('klusmaat_fotos_opruimen', static function (): void {
            Opslag::opruimen(max(1, (int) apply_filters('klusmaat_fotos_bewaar_dagen', self::BEWAAR_DAGEN)));
        });
        add_action('init', static function (): void {
            if (!wp_next_scheduled('klusmaat_fotos_opruimen')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'klusmaat_fotos_opruimen');
            }
        });
        add_action('admin_init', static function (): void {
            wp_add_privacy_policy_content('Klusmaat Foto\'s', wp_kses_post('<h2>Foto\'s bij je klus</h2><p>Foto\'s bij je werkbon zijn alleen te zien voor klussers die je klus oppakken. We halen de locatiegegevens uit de foto en wissen de foto\'s ' . self::BEWAAR_DAGEN . ' dagen nadat je klus is gesloten.</p>'));
        });
    }

    // Werkbon

    /**
     * Neemt foto's aan nadat het formulier door de spamcontrole is. Ze staan daarna klaar, ook als een ander veld fout is:
     * de klant hoeft ze dan niet opnieuw te kiezen.
     *
     * @param array<string,string> $fouten @param array<string,mixed> $post @return array<string,string>
     */
    public static function ontvang(array $fouten, array $post): array
    {
        $eerder = array_filter((array) ($post['km_foto_klaar'] ?? []), 'is_string');
        $weg = array_filter((array) ($post['km_foto_weg'] ?? []), 'is_string');
        self::$klaar = Opslag::concepten($eerder);
        $wissen = array_values(array_intersect(self::$klaar, $weg));
        Opslag::wisNamen($wissen);
        self::$klaar = array_slice(array_values(array_diff(self::$klaar, $wissen)), 0, self::MAX);

        $nieuw = Beeld::lijst('km_fotos');
        if ($nieuw === []) {
            return $fouten;
        }
        if (!Beveiliging::mag('werkbon_foto', 40)) {
            $fouten['fotos'] = 'Je hebt het afgelopen uur al veel foto\'s gestuurd. Verstuur je werkbon zonder nieuwe foto\'s of probeer het later.';
            return $fouten;
        }
        if (count($nieuw) + count(self::$klaar) > self::MAX) {
            $fouten['fotos'] = 'Je kunt maximaal ' . self::MAX . ' foto\'s toevoegen.';
            return $fouten;
        }
        foreach ($nieuw as $b) {
            [$naam, $fout] = Beeld::bewaar($b, Opslag::map(), false);
            if ($naam === '') {
                $fouten['fotos'] = $fout;
                continue;
            }
            Opslag::concept($naam);
            self::$klaar[] = $naam;
        }
        return $fouten;
    }

    /** @param array<string,string> $fouten */
    public static function veld(string $html, array $fouten): string
    {
        if (!Beeld::kan()) {
            return $html;
        }
        $fout = (string) ($fouten['fotos'] ?? '');
        $over = self::MAX - count(self::$klaar);
        $h = '<div class="km-veldgroep km-fotoveld"><label class="km-label" for="km-fotos">Foto\'s, als je die hebt (maximaal ' . self::MAX . ')</label>'
            . '<p class="km-hulp-klein" id="km-fotos-hulp">Alleen klussers die je klus oppakken zien ze. Zet geen mensen, kentekens of papieren met gegevens op de foto.</p>';
        if (self::$klaar !== []) {
            $h .= '<div class="km-fotorij">';
            foreach (self::$klaar as $i => $n) {
                $h .= '<div><img src="' . self::mini($n) . '" alt="Foto ' . ($i + 1) . ' bij je klus"><input type="hidden" name="km_foto_klaar[]" value="' . esc_attr($n) . '"><label class="km-optie"><input type="checkbox" name="km_foto_weg[]" value="' . esc_attr($n) . '"><span>Weglaten</span></label></div>';
            }
            $h .= '</div>';
        }
        if ($over > 0) {
            $h .= '<input class="km-bestand" type="file" id="km-fotos" name="km_fotos[]" accept="' . Beeld::ACCEPT . '" multiple data-km-foto="' . $over . '" aria-describedby="km-fotos-hulp' . ($fout !== '' ? ' km-fotos-fout' : '') . '">';
        }
        if ($fout !== '') {
            $h .= '<p class="km-fout" id="km-fotos-fout">' . esc_html($fout) . '</p>';
        }
        // Het script zoekt de verzendknop op, dus het komt pas onderaan de pagina.
        add_action('wp_footer', static function (): void {
            echo str_replace('<script>', '<script data-km-bon>', Beeld::script()); // phpcs:ignore WordPress.Security.EscapeOutput -- vaste tekst
        }, 30);
        return $html . $h . '</div>';
    }

    /** Klein voorbeeld in de pagina zelf: een concept heeft nog geen eigen adres. */
    private static function mini(string $naam): string
    {
        $bron = @imagecreatefromjpeg(Opslag::map() . '/' . $naam);
        if (!$bron) {
            return '';
        }
        $klein = imagescale($bron, 160);
        ob_start();
        imagejpeg($klein ?: $bron, null, 70);
        return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
    }

    // Tonen

    public static function details(string $html, array $klus, string $kijker, string $token): string
    {
        $fotos = Opslag::van((int) $klus['id']);
        if ($fotos === []) {
            return $html;
        }
        $h = '<div class="km-fotorij"' . ($kijker === 'beheer' ? ' style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px"' : '') . '>';
        foreach ($fotos as $i => $f) {
            $url = add_query_arg(array_filter(['km_foto' => (int) $f['id'], 'k' => $kijker === 'klant' ? $token : '', 'kaart' => $kijker === 'kaart' ? $token : '']), home_url('/'));
            $h .= '<a href="' . esc_url($url) . '" target="_blank" rel="noopener"><img src="' . esc_url($url) . '" alt="Foto ' . ($i + 1) . ' van de klus" loading="lazy"' . ($kijker === 'beheer' ? ' style="width:64px;height:64px;object-fit:cover"' : '') . '></a>';
        }
        return $html . $h . '</div>';
    }

    /** Voor het oppakken alleen het aantal. Een foto kan een huis of straat verraden. */
    public static function aantal(string $html, array $klus): string
    {
        $n = count(Opslag::van((int) $klus['id']));
        return $n === 0 ? $html : $html . '<p class="km-hulp-klein">' . ($n === 1 ? '1 foto' : $n . ' foto\'s') . '. Die zie je zodra je de klus oppakt.</p>';
    }

    /** Geeft een foto alleen aan de klant met zijn link, een klusser die de klus oppakte, of de beheerder. */
    public static function toon(): void
    {
        if (!isset($_GET['km_foto'])) { // phpcs:ignore WordPress.Security.NonceVerification -- alleen lezen, toegang wordt hieronder gecontroleerd
            return;
        }
        Beveiliging::privekoppen();
        $f = Opslag::een(absint($_GET['km_foto'])); // phpcs:ignore WordPress.Security.NonceVerification
        $pad = $f ? Opslag::map() . '/' . $f['bestand'] : '';
        if (!$f || !self::mag((int) $f['aanvraag_id']) || !Beeld::geldigeNaam($f['bestand']) || !is_readable($pad)) {
            status_header(404);
            exit;
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($pad));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="klus.jpg"');
        readfile($pad);
        exit;
    }

    private static function mag(int $aanvraagId): bool
    {
        $token = isset($_GET['k']) && is_string($_GET['k']) ? wp_unslash($_GET['k']) : ''; // phpcs:ignore WordPress.Security
        if ($token !== '') {
            $k = Kern::kern()->aanvragen->voorKlant($token);
            return $k !== null && (int) $k['id'] === $aanvraagId;
        }
        if (apply_filters('klusmaat_foto_mag', false, $aanvraagId) === true) {
            return true;
        }
        return is_user_logged_in() && (current_user_can(Kern::BEHEER) || Kern::kern()->aanvragen->heeftOpgepakt($aanvraagId, get_current_user_id()));
    }
}
