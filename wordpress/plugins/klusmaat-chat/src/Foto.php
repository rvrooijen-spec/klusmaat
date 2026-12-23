<?php
declare(strict_types=1);

namespace Klusmaat\Chat;

/**
 * Foto's van bezoekers. De site is alleen doorgeefluik: zodra de foto in Telegram staat, wissen we het bestand.
 * Elke foto wordt opnieuw opgebouwd als JPEG. Daarmee verdwijnen locatiegegevens en alles wat iemand in het bestand verstopt.
 */
final class Foto
{
    private const MAX_BYTES = 8 * MB_IN_BYTES;
    private const MAX_PIXELS = 30_000_000;
    private const MAX_ZIJDE = 1600;

    public static function kan(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg');
    }

    private static function map(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/klusmaat-chat';
    }

    /** @param array<string,mixed> $bestand uit $_FILES @return array{0:string,1:string} [bestandsnaam, foutmelding] */
    public static function bewaar(array $bestand): array
    {
        $fout = ['', 'Deze foto kunnen we niet lezen. Kies een JPG of PNG tot 8 MB.'];
        $tmp = is_string($bestand['tmp_name'] ?? null) ? $bestand['tmp_name'] : '';
        if (!self::kan() || (int) ($bestand['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || filesize($tmp) > self::MAX_BYTES) {
            return $fout;
        }
        $maat = @getimagesize($tmp);
        if (!$maat || !in_array($maat[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $maat[0] < 1 || $maat[1] < 1 || $maat[0] * $maat[1] > self::MAX_PIXELS) {
            return $fout;
        }
        wp_raise_memory_limit('image');
        $bron = @imagecreatefromstring((string) file_get_contents($tmp));
        if (!$bron) {
            return $fout;
        }
        $f = min(1, self::MAX_ZIJDE / max($maat[0], $maat[1]));
        $b = max(1, (int) round($maat[0] * $f));
        $h = max(1, (int) round($maat[1] * $f));
        $doel = imagecreatetruecolor($b, $h);
        imagefill($doel, 0, 0, (int) imagecolorallocate($doel, 255, 255, 255));
        imagecopyresampled($doel, $bron, 0, 0, 0, 0, $b, $h, $maat[0], $maat[1]);
        if (!wp_mkdir_p(self::map())) {
            return ['', 'Je foto kon niet worden bewaard. Probeer het later nog eens.'];
        }
        if (!is_file(self::map() . '/index.html')) {
            file_put_contents(self::map() . '/index.html', '');
            file_put_contents(self::map() . '/.htaccess', "Require all denied\n");
        }
        $naam = bin2hex(random_bytes(24)) . '.jpg';
        return imagejpeg($doel, self::map() . '/' . $naam, 85) ? [$naam, ''] : ['', 'Je foto kon niet worden bewaard. Probeer het later nog eens.'];
    }

    public static function lees(string $naam): string
    {
        $pad = self::pad($naam);
        return $pad !== '' && is_readable($pad) ? (string) file_get_contents($pad) : '';
    }

    public static function wis(string $naam): void
    {
        $pad = self::pad($naam);
        if ($pad !== '' && is_file($pad)) {
            wp_delete_file($pad);
        }
    }

    private static function pad(string $naam): string
    {
        return preg_match('/^[a-f0-9]{48}\.jpg$/', $naam) ? self::map() . '/' . $naam : '';
    }
}
