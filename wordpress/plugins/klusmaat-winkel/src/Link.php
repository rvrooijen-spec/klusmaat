<?php

namespace Klusmaat\Winkel;

/** Bouwt de winkellink. Zonder WordPress, zodat het los te testen is. */
final class Link
{
    public const ZOEK_PRAXIS = 'https://www.praxis.nl/search?text={term}';

    /** Spullen die je niet koopt: geen link. */
    private const NIET = ['bakje', 'doek', 'oude doek', 'oude tandenborstel', 'restje muurverf'];

    /** Betere zoekwoorden voor namen uit de artikelen. */
    private const TERMEN = [
        'eventueel een nieuwe vlotterkraan of spoelmechanisme' => 'vlotterkraan',
        'eventueel een tochtborstel voor onder de deur' => 'tochtborstel deur',
        'eventueel een waterpomptang' => 'waterpomptang',
        'eventueel iets dikkere schroeven die niet door de kastwand steken' => 'spaanplaatschroeven',
        'isolatiehoes voor de buitenkraan (niet verplicht)' => 'isolatiehoes buitenkraan',
        'kitverwijderaar of afbreekmes' => 'kitverwijderaar',
        'nieuw kraanleertje, bovendeel of cartouche' => 'kraan cartouche',
        'nieuwe afdichtring' => 'afdichtring',
        'ontvetter of spiritus' => 'ontvetter',
        'sanitaire siliconenkit (schimmelwerend)' => 'sanitairkit',
        'spiritus of ontvetter' => 'ontvetter',
        'waterpomptang met doek om de bek' => 'waterpomptang',
        'behangsteker of plamuurmes' => 'behangsteker',
        'bijpassende schroeven' => 'schroeven',
        'boormachine (met klopstand voor beton)' => 'klopboormachine',
        'grondverf of voorstrijk' => 'voorstrijk',
        'houtlijm en houten pennetjes' => 'houtlijm',
        'kant-en-klaar vulmiddel of gipsvuller' => 'muurvuller',
        'kleine kwast of roller' => 'lakroller',
        'plank en dragers' => 'plankdrager',
        'plantenspuit of spons' => 'plantenspuit',
        'pluggen die bij de muur passen' => 'pluggen',
        'potlood en rolmaat' => 'rolmaat',
        'stoomapparaat (te huur)' => 'behangafstomer',
        'steen- of betonboor' => 'betonboor',
    ];

    private static function sleutel(string $item): string
    {
        return strtolower(trim($item));
    }

    public static function zoekterm(string $item): string
    {
        $k = self::sleutel($item);
        if (in_array($k, self::NIET, true)) {
            return '';
        }
        return self::TERMEN[$k] ?? $k;
    }

    /**
     * @param string $vast  Eigen productlink voor dit artikel; gaat voor de zoeklink.
     * @param string $zoek  Zoeklink met {term}.
     * @param string $om    Affiliatelink met {url}; leeg is geen omleiding.
     */
    public static function maak(string $item, string $term, string $vast, string $zoek, string $om): string
    {
        $url = $vast;
        if ($url === '') {
            $t = $term !== '' ? $term : self::zoekterm($item);
            if ($t === '' || strpos($zoek, '{term}') === false) {
                return '';
            }
            $url = str_replace('{term}', rawurlencode($t), $zoek);
        }
        return strpos($om, '{url}') === false ? $url : str_replace('{url}', rawurlencode($url), $om);
    }
}
