<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/**
 * Foto's van bezoekers en klussers. Elke foto wordt opnieuw opgebouwd als JPEG: daarmee verdwijnen locatiegegevens
 * en alles wat iemand in het bestand verstopt. Een foto die op zijn kant is gemaakt, wordt eerst rechtgezet.
 */
final class Beeld
{
    public const MAX_BYTES = 12 * MB_IN_BYTES;
    private const MAX_PIXELS = 50_000_000;
    public const ACCEPT = 'image/jpeg,image/png,image/webp';

    public static function kan(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg');
    }

    /** Zet $_FILES van een veld met meerdere bestanden om naar een gewone lijst, zonder lege plekken. @return list<array<string,mixed>> */
    public static function lijst(string $veld): array
    {
        $f = $_FILES[$veld] ?? null; // phpcs:ignore WordPress.Security
        if (!is_array($f) || !isset($f['tmp_name'])) {
            return [];
        }
        $uit = [];
        foreach ((array) $f['tmp_name'] as $i => $tmp) {
            $fout = is_array($f['error']) ? ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) : $f['error'];
            if ((int) $fout !== UPLOAD_ERR_NO_FILE && is_string($tmp)) {
                $uit[] = ['tmp_name' => $tmp, 'error' => (int) $fout];
            }
        }
        return $uit;
    }

    /**
     * @param array<string,mixed> $bestand uit lijst()
     * @return array{0:string,1:string} [bestandsnaam, foutmelding]
     */
    public static function bewaar(array $bestand, string $map, bool $openbaar, int $maxZijde = 1600): array
    {
        $tmp = is_string($bestand['tmp_name'] ?? null) ? $bestand['tmp_name'] : '';
        if (in_array((int) ($bestand['error'] ?? 1), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return ['', 'Een foto is te groot. Kies een foto tot 12 MB.'];
        }
        $fout = ['', 'Een van de foto\'s kunnen we niet lezen. Kies een JPG, PNG of WebP tot 12 MB.'];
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
        $f = min(1, $maxZijde / max($maat[0], $maat[1]));
        $b = max(1, (int) round($maat[0] * $f));
        $h = max(1, (int) round($maat[1] * $f));
        $doel = imagecreatetruecolor($b, $h);
        imagefill($doel, 0, 0, (int) imagecolorallocate($doel, 255, 255, 255));
        imagecopyresampled($doel, $bron, 0, 0, 0, 0, $b, $h, $maat[0], $maat[1]);
        unset($bron);
        $doel = self::rechtop($doel, $tmp, $maat[2]);
        if (!wp_mkdir_p($map)) {
            return ['', 'De foto kon niet worden bewaard. Probeer het later nog eens.'];
        }
        if (!is_file($map . '/index.html')) {
            file_put_contents($map . '/index.html', '');
            // Openbaar: alleen plaatjes tonen, nooit iets uitvoeren. Niet openbaar: niemand komt er rechtstreeks bij.
            file_put_contents($map . '/.htaccess', $openbaar ? "Options -Indexes\n<FilesMatch \"\\.(?!jpg$)[^.]+$\">\nRequire all denied\n</FilesMatch>\n" : "Require all denied\n");
        }
        $naam = bin2hex(random_bytes(24)) . '.jpg';
        return imagejpeg($doel, $map . '/' . $naam, 84) ? [$naam, ''] : ['', 'De foto kon niet worden bewaard. Probeer het later nog eens.'];
    }

    private static function rechtop(\GdImage $img, string $pad, int $soort): \GdImage
    {
        if ($soort !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($pad);
        $hoek = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
        $gedraaid = $hoek !== 0 ? imagerotate($img, $hoek, 0) : false;
        return $gedraaid instanceof \GdImage ? $gedraaid : $img;
    }

    public static function geldigeNaam(string $naam): bool
    {
        return preg_match('/^[a-f0-9]{48}\.jpg$/', $naam) === 1;
    }

    public static function wis(string $map, string $naam): void
    {
        if (self::geldigeNaam($naam) && is_file($map . '/' . $naam)) {
            wp_delete_file($map . '/' . $naam);
        }
    }

    /**
     * Klein script bij een fotoveld: verkleint foto's op de telefoon zelf (scheelt uploaden) en toont wat er gekozen is.
     * Zonder script werkt het veld gewoon.
     */
    public static function script(): string
    {
        static $klaar = false;
        if ($klaar) {
            return '';
        }
        $klaar = true;
        return "<script>document.querySelectorAll('input[type=file][data-km-foto]').forEach(function(v){var u=document.createElement('div');u.className='km-fotorij';u.setAttribute('aria-live','polite');v.insertAdjacentElement('afterend',u);var k=v.form.querySelector('button[type=submit]');v.addEventListener('change',function(){var max=+v.dataset.kmFoto,fs=[].slice.call(v.files),over=fs.length>max;fs=fs.slice(0,max);u.textContent='Even geduld, de foto wordt klaargemaakt.';k.disabled=true;Promise.all(fs.map(function(f){return createImageBitmap(f,{imageOrientation:'from-image'}).then(function(b){var s=Math.min(1,1600/Math.max(b.width,b.height)),c=document.createElement('canvas');c.width=Math.round(b.width*s);c.height=Math.round(b.height*s);c.getContext('2d').drawImage(b,0,0,c.width,c.height);return new Promise(function(r){c.toBlob(function(x){r(x&&x.size<f.size?new File([x],'foto.jpg',{type:'image/jpeg'}):f);},'image/jpeg',.85);});}).catch(function(){return f;});})).then(function(n){try{var d=new DataTransfer();n.forEach(function(x){d.items.add(x);});v.files=d.files;}catch(e){}u.textContent='';n.forEach(function(x){var i=document.createElement('img');i.alt='Gekozen foto';i.src=URL.createObjectURL(x);u.appendChild(i);});if(over){var p=document.createElement('p');p.className='km-hulp-klein';p.textContent='Er kunnen nog '+max+' foto\\'s bij. De rest is niet meegenomen.';u.appendChild(p);}k.disabled=false;});});});</script>";
    }
}
