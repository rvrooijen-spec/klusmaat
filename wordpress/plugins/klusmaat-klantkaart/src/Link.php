<?php
declare(strict_types=1);

namespace Klusmaat\Klantkaart;

/**
 * De link is zelf het bewijs: klus, einddatum en versie, met een handtekening die alleen deze site kan maken.
 * Raden kan niet en er staat geen geheim in de database. Een hogere versie maakt alle oude links van die klus ongeldig.
 */
final class Link
{
    public const DAGEN = 30;

    private static function teken(string $deel): string
    {
        return substr(hash_hmac('sha256', 'km-klantkaart|' . $deel, wp_salt('auth')), 0, 48);
    }

    public static function maak(int $klus): string
    {
        // Afgerond op een dag: dezelfde klus geeft op een dag steeds dezelfde link.
        $tot = (int) (floor(time() / DAY_IN_SECONDS) + self::DAGEN + 1) * DAY_IN_SECONDS;
        $deel = $klus . '-' . $tot . '-' . Opslag::versie($klus);
        return home_url('/klantkaart/' . $deel . '-' . self::teken($deel) . '/');
    }

    /** @return array{klus:int,verlopen:bool,token:string}|null null = klopt niet of is ingetrokken */
    public static function lees(string $token): ?array
    {
        if (!preg_match('/^((\d{1,12})-(\d{9,11})-(\d{1,6}))-([a-f0-9]{48})$/', $token, $d) || !hash_equals(self::teken($d[1]), $d[5]) || (int) $d[4] !== Opslag::versie((int) $d[2])) {
            return null;
        }
        return ['klus' => (int) $d[2], 'verlopen' => (int) $d[3] < time(), 'token' => $token];
    }

    /** Het deel na /klantkaart/ in het gevraagde adres, of null als het om een andere pagina gaat. */
    public static function uitAdres(): ?string
    {
        $pad = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $basis = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/') . '/klantkaart/';
        return str_starts_with($pad, $basis) ? trim(substr($pad, strlen($basis)), '/') : null;
    }
}
