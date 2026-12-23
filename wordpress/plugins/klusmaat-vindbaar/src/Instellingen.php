<?php
declare(strict_types=1);

namespace Klusmaat\Vindbaar;

/** Opgeslagen instellingen. Alles wat naar de pagina gaat, wordt hier gecontroleerd. */
final class Instellingen
{
    public const OPTIE = 'klusmaat_vindbaar';

    public const STANDAARD = [
        'google_verificatie' => '',
        'bing_verificatie' => '',
        'tag_id' => '',          // GTM-XXXXXXX, G-XXXXXXXXXX of AW-XXXXXXXXX
        'ads_werkbon' => '',     // AW-XXXXXXXXX/label voor de conversie "werkbon verstuurd"
        'ads_klusser' => '',     // AW-XXXXXXXXX/label voor "klusser aangemeld"
        'toestemming_wachten' => 1, // Consent Mode: alles staat uit tot de bezoeker toestemming geeft
        'indexnow' => 1,
        'indexnow_sleutel' => '',
    ];

    /** @return array<string,mixed> */
    public static function alle(): array
    {
        $o = get_option(self::OPTIE, []);
        return array_merge(self::STANDAARD, is_array($o) ? $o : []);
    }

    /** @param array<string,mixed> $in */
    public static function schoon(array $in): array
    {
        $oud = self::alle();
        $code = static fn ($v): string => preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $v);
        $tag = strtoupper(trim((string) ($in['tag_id'] ?? '')));
        $ads = static fn ($v): string => preg_match('#^AW-\d{6,12}/[A-Za-z0-9_\-]{4,40}$#', trim((string) $v)) ? trim((string) $v) : '';
        return [
            'google_verificatie' => $code($in['google_verificatie'] ?? ''),
            'bing_verificatie' => $code($in['bing_verificatie'] ?? ''),
            'tag_id' => preg_match('/^(GTM-[A-Z0-9]{4,10}|G-[A-Z0-9]{6,12}|AW-\d{6,12})$/', $tag) ? $tag : '',
            'ads_werkbon' => $ads($in['ads_werkbon'] ?? ''),
            'ads_klusser' => $ads($in['ads_klusser'] ?? ''),
            'toestemming_wachten' => empty($in['toestemming_wachten']) ? 0 : 1,
            'indexnow' => empty($in['indexnow']) ? 0 : 1,
            'indexnow_sleutel' => (string) $oud['indexnow_sleutel'],
        ];
    }

    public static function verificatie(): void
    {
        $i = self::alle();
        if ($i['google_verificatie'] !== '') {
            echo '<meta name="google-site-verification" content="' . esc_attr($i['google_verificatie']) . '">' . "\n";
        }
        if ($i['bing_verificatie'] !== '') {
            echo '<meta name="msvalidate.01" content="' . esc_attr($i['bing_verificatie']) . '">' . "\n";
        }
    }
}
