<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\Config;
use Klusmaat\Core\Telefoon;

/** Instellingen van Klusmaat, bewaard in één WordPress-optie met veilige grenzen. */
final class Instellingen
{
    public const OPTIE = 'klusmaat_instellingen';

    public const STANDAARD = [
        'credits_aan' => 1,
        'gratis_credits' => 6,
        'kosten_per_klus' => 1,
        'max_klussers' => 3,
        'max_klussers_klant' => 8,
        'bewaar_dagen' => 365,
        'verloop_dagen' => 30,
        'verloop_wacht' => 14,
        'contact_email' => '',
        'eigen_naam' => '',
        'eigen_adres' => '',
        'eigen_kvk' => '',
        'eigen_btw' => '',
        'eigen_telefoon' => '',
        'eigen_tijden' => '',
        'eigen_klachten' => '',
    ];

    /** @return array<string,mixed> */
    public static function alle(): array
    {
        $opgeslagen = get_option(self::OPTIE, []);
        return self::schoon(is_array($opgeslagen) ? $opgeslagen : []);
    }

    /**
     * @param array<string,mixed> $invoer
     * @return array<string,mixed>
     */
    public static function schoon(array $invoer): array
    {
        $in = array_merge(self::STANDAARD, $invoer);
        $tekst = static fn (string $k, int $max): string => is_scalar($in[$k]) ? mb_substr(trim(sanitize_text_field((string) $in[$k])), 0, $max) : '';
        $kvk = (string) preg_replace('/\D/', '', $tekst('eigen_kvk', 20));
        $btw = strtoupper((string) preg_replace('/[\s.]/', '', $tekst('eigen_btw', 20)));
        $grens = static fn (mixed $v, int $min, int $max): int => max($min, min($max, (int) $v));
        return [
            'credits_aan' => empty($in['credits_aan']) ? 0 : 1,
            'gratis_credits' => $grens($in['gratis_credits'], 0, 100),
            'kosten_per_klus' => $grens($in['kosten_per_klus'], 0, 20),
            'max_klussers' => $grens($in['max_klussers'], 1, 10),
            'max_klussers_klant' => $grens($in['max_klussers_klant'], 1, 20),
            'bewaar_dagen' => $grens($in['bewaar_dagen'], 30, 3650),
            'verloop_dagen' => $grens($in['verloop_dagen'], 7, 365),
            'verloop_wacht' => $grens($in['verloop_wacht'], 3, 60),
            'contact_email' => is_email((string) $in['contact_email']) ? (string) $in['contact_email'] : '',
            'eigen_naam' => $tekst('eigen_naam', 120),
            'eigen_adres' => $tekst('eigen_adres', 200),
            'eigen_kvk' => strlen($kvk) === 8 ? $kvk : '',
            'eigen_btw' => preg_match('/^NL\d{9}B\d{2}$/', $btw) === 1 ? $btw : '',
            'eigen_telefoon' => Telefoon::normaal($tekst('eigen_telefoon', 25)),
            'eigen_tijden' => $tekst('eigen_tijden', 200),
            'eigen_klachten' => $tekst('eigen_klachten', 600),
        ];
    }

    public static function config(): Config
    {
        $i = self::alle();
        $geheim = defined('KLUSMAAT_LOG_SECRET') ? (string) KLUSMAAT_LOG_SECRET : wp_salt('auth');
        return new Config((bool) $i['credits_aan'], (int) $i['gratis_credits'], (int) $i['kosten_per_klus'], (int) $i['max_klussers'], $geheim, (int) $i['max_klussers_klant']);
    }
}
