<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/**
 * Wat een online platform volgens de ACM moet vertellen: wie de klusser is, wie wat doet, en wie Klusmaat zelf is.
 * Bron: acm.nl, "Bedrijfsgegevens vermelden". De gegevens van de klusser staan in Bedrijf::voorKlant().
 */
final class Platform
{
    /** Eigen bedrijfsgegevens, in te vullen bij Klusmaat > Instellingen: sleutel => [label, uitleg, verplicht]. */
    public const EIGEN = [
        'eigen_naam' => ['Naam van je bedrijf', 'Zoals ingeschreven bij de KVK.', true],
        'eigen_adres' => ['Vestigingsadres', 'Straat, huisnummer, postcode en plaats, zoals bij de KVK.', true],
        'eigen_kvk' => ['KVK-nummer', '', true],
        'eigen_btw' => ['Btw-nummer', 'Begint met NL.', true],
        'eigen_telefoon' => ['Telefoonnummer', 'Je moet hier echt bereikbaar zijn.', true],
        'eigen_tijden' => ['Bereikbaar', 'Bijvoorbeeld: maandag tot en met vrijdag van 9 tot 17 uur.', false],
        'eigen_klachten' => ['Klachten', 'Wat iemand met een klacht moet doen, en binnen hoeveel dagen je antwoordt.', false],
    ];

    public static function haken(): void
    {
        add_filter('the_content', [self::class, 'contactpagina'], 12);
    }

    /** @return list<string> Wat er nog ontbreekt op de contactpagina. */
    public static function mist(): array
    {
        $i = Instellingen::alle();
        $m = [];
        foreach (self::EIGEN as $k => [$label, , $verplicht]) {
            if ($verplicht && $i[$k] === '') {
                $m[] = $label;
            }
        }
        return $i['contact_email'] === '' ? array_merge($m, ['Contact-e-mailadres']) : $m;
    }

    /** Pas zichtbaar als alles is ingevuld. Tot die tijd staat er wat de beheerder zelf op de pagina zette. */
    public static function contactpagina(string $inhoud): string
    {
        if (!Plugin::isPagina('contact') || !in_the_loop() || !is_main_query() || self::mist() !== []) {
            return $inhoud;
        }
        $i = Instellingen::alle();
        $h = '<dl class="km-gegevens"><dt>Bedrijf</dt><dd>' . esc_html($i['eigen_naam']) . '</dd><dt>Adres</dt><dd>' . esc_html($i['eigen_adres']) . '</dd>'
            . '<dt>E-mail</dt><dd><a href="mailto:' . esc_attr($i['contact_email']) . '">' . esc_html($i['contact_email']) . '</a></dd>'
            . '<dt>Telefoon</dt><dd><a href="tel:' . esc_attr($i['eigen_telefoon']) . '">' . esc_html($i['eigen_telefoon']) . '</a>' . ($i['eigen_tijden'] !== '' ? '<br>' . esc_html($i['eigen_tijden']) : '') . '</dd>'
            . '<dt>KVK-nummer</dt><dd>' . esc_html($i['eigen_kvk']) . '</dd><dt>Btw-nummer</dt><dd>' . esc_html($i['eigen_btw']) . '</dd></dl>'
            . '<h2>Waarvoor kun je bij ons terecht?</h2><p>' . esc_html(self::rollen()) . '</p>'
            . '<p>Dit is ook ons contactpunt voor de ACM en andere autoriteiten. Je kunt ons in het Nederlands en het Engels schrijven.</p>'
            . ($i['eigen_klachten'] !== '' ? '<h2>Klacht?</h2><p>' . nl2br(esc_html($i['eigen_klachten'])) . '</p>' : '');
        // De tekst waarmee de pagina is aangemaakt ("volgt voordat Klusmaat open gaat") klopt dan niet meer.
        $h .= (string) apply_filters('klusmaat_contact_onderaan', '');
        return str_contains($inhoud, 'Deze pagina volgt voordat Klusmaat open gaat') ? $h : $inhoud . $h;
    }

    public static function rollen(): string
    {
        return 'De afspraak over je klus maak je met de klusser, niet met Klusmaat. Vragen over de prijs, het werk, garantie of schade stel je aan de klusser. Vragen over je werkbon, je persoonlijke link of deze site stel je aan Klusmaat.';
    }

    /** Onder de klussers op de klantpagina. */
    public static function wieDoetWat(): string
    {
        return '<div class="km-wiewat"><h3>Bij wie moet je zijn?</h3><p>' . esc_html(self::rollen()) . ' <a href="' . esc_url(Plugin::url('contact')) . '">Contact met Klusmaat</a></p>'
            . '<p>Elke klusser op Klusmaat is een bedrijf. Je hebt dus de rechten die je als consument bij een bedrijf hebt.</p></div>';
    }
}
