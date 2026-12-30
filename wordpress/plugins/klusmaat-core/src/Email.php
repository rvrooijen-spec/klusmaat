<?php
declare(strict_types=1);

namespace Klusmaat\Core;

/** Herkent veelgemaakte typefouten in een e-mailadres. Zonder goed adres komt de persoonlijke link nooit aan. */
final class Email
{
    /** Alleen vormen die geen echte aanbieder zijn. Mail.com en email.com bestaan bijvoorbeeld wel. */
    private const FOUT = [
        '/^(gmial|gmal|gmai|gamil|gnail|gmaill|gmil|gmaul|gmqil|ggmail|gmsil|gimail|gmaol|gmaik)\.(com|nl|con|co)$/' => 'gmail.com',
        '/^gmail\.(con|cm|co|cim|om|comm|vom|coml|nl|n)$/' => 'gmail.com',
        '/^(hotmial|hotmal|hotmai|hotmil|hotmaill|hormail|homail|hotamil|hotnail|hitmail)\.(com|con|co)$/' => 'hotmail.com',
        '/^(hotmial|hotmal|hotmai|hotmil|hotmaill|hormail|homail|hotamil|hotnail|hitmail)\.nl$/' => 'hotmail.nl',
        '/^hotmail\.(con|cm|co|cim|om|comm|vom)$/' => 'hotmail.com',
        '/^(outlok|outloook|outlool|oulook|outllook|otlook|outlouk)\.(com|con|co)$/' => 'outlook.com',
        '/^outlook\.(con|cm|co|cim|om|comm|vom)$/' => 'outlook.com',
        '/^(iclould|icoud|iclod|icloud|iclud)\.(con|cm|co|cim|om|comm|vom)$/' => 'icloud.com',
        '/^(iclould|icoud|iclod|iclud)\.com$/' => 'icloud.com',
        '/^(zigo|ziggoo|zigggo)\.nl$/' => 'ziggo.nl',
    ];

    /** Het adres dat iemand waarschijnlijk bedoelt, of leeg als er niets opvalt. */
    public static function voorstel(string $email): string
    {
        $p = strrpos($email, '@');
        if ($p === false) {
            return '';
        }
        $voor = substr($email, 0, $p);
        $domein = strtolower(substr($email, $p + 1));
        foreach (self::FOUT as $patroon => $goed) {
            if (preg_match($patroon, $domein) === 1) {
                return $voor . '@' . $goed;
            }
        }
        // Deze uitgangen bestaan niet.
        $anders = (string) preg_replace(['/\.(con|cmo|ocm)$/', '/\.(n|nll|nlk|ln)$/'], ['.com', '.nl'], $domein);
        return $anders !== $domein ? $voor . '@' . $anders : '';
    }

    public static function fout(string $email): string
    {
        $v = self::voorstel($email);
        return $v === '' ? '' : 'Bedoel je ' . $v . '? Verbeter je e-mailadres.';
    }
}
