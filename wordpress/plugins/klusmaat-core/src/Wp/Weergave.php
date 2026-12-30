<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/** Kleine bouwstenen voor de HTML van de formulieren. Alles wat naar de pagina gaat, wordt hier ontsnapt. */
final class Weergave
{
    public const MOMENTEN = [
        'zo_snel_mogelijk' => 'Zo snel mogelijk',
        'binnen_een_week' => 'Binnen een week',
        'binnen_een_maand' => 'Binnen een maand',
        'flexibel' => 'Ik ben flexibel',
    ];

    public const BELMOMENTEN = [
        'ochtend' => 'Ochtend (9 tot 12 uur)',
        'middag' => 'Middag (12 tot 17 uur)',
        'avond' => 'Avond (17 tot 20 uur)',
        'zaterdag' => 'Zaterdag overdag',
    ];

    /**
     * Eén invulveld met label, foutmelding en de juiste koppelingen voor schermlezers.
     *
     * @param array<string,string> $fouten
     * @param array<string,string> $extra Extra attributen, bijvoorbeeld autocomplete.
     */
    public static function veld(string $naam, string $label, string $waarde, array $fouten, string $type = 'text', array $extra = [], string $hulp = ''): string
    {
        $id = 'km-' . $naam;
        $fout = $fouten[$naam] ?? '';
        $beschrijving = trim(($hulp !== '' ? $id . '-hulp ' : '') . ($fout !== '' ? $id . '-fout' : ''));
        $attr = '';
        foreach ($extra as $k => $v) {
            $attr .= ' ' . esc_attr($k) . '="' . esc_attr($v) . '"';
        }
        $html = '<div class="km-veldgroep"><label class="km-label" for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
        if ($hulp !== '') {
            $html .= '<p class="km-hulp-klein" id="' . esc_attr($id) . '-hulp">' . esc_html($hulp) . '</p>';
        }
        $html .= '<input class="km-veld' . ($fout !== '' ? ' km-veld-fout' : '') . '" id="' . esc_attr($id) . '" name="' . esc_attr($naam) . '" type="' . esc_attr($type) . '" value="' . esc_attr($waarde) . '"' . $attr
            . ($fout !== '' ? ' aria-invalid="true"' : '') . ($beschrijving !== '' ? ' aria-describedby="' . esc_attr($beschrijving) . '"' : '') . '>';
        $html .= self::foutregel($id, $fout);
        return $html . '</div>';
    }

    public static function tekstvak(string $naam, string $label, string $waarde, array $fouten, string $placeholder = '', string $hulp = ''): string
    {
        $id = 'km-' . $naam;
        $fout = $fouten[$naam] ?? '';
        $beschrijving = trim(($hulp !== '' ? $id . '-hulp ' : '') . ($fout !== '' ? $id . '-fout' : ''));
        $html = '<div class="km-veldgroep"><label class="km-label" for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
        if ($hulp !== '') {
            $html .= '<p class="km-hulp-klein" id="' . esc_attr($id) . '-hulp">' . esc_html($hulp) . '</p>';
        }
        $html .= '<textarea class="km-veld km-tekstvak' . ($fout !== '' ? ' km-veld-fout' : '') . '" id="' . esc_attr($id) . '" name="' . esc_attr($naam) . '" rows="5" placeholder="' . esc_attr($placeholder) . '"'
            . ($fout !== '' ? ' aria-invalid="true"' : '') . ($beschrijving !== '' ? ' aria-describedby="' . esc_attr($beschrijving) . '"' : '') . '>' . esc_textarea($waarde) . '</textarea>';
        $html .= self::foutregel($id, $fout);
        return $html . '</div>';
    }

    /**
     * @param array<string,string> $opties waarde => tekst
     * @param array<string,string> $fouten
     */
    public static function keuzerondjes(string $naam, string $label, array $opties, string $gekozen, array $fouten): string
    {
        $id = 'km-' . $naam;
        $fout = $fouten[$naam] ?? '';
        $html = '<fieldset class="km-keuze"' . ($fout !== '' ? ' aria-describedby="' . esc_attr($id) . '-fout"' : '') . '><legend class="km-label">' . esc_html($label) . '</legend>';
        foreach ($opties as $waarde => $tekst) {
            $html .= '<label class="km-optie"><input type="radio" name="' . esc_attr($naam) . '" value="' . esc_attr((string) $waarde) . '"' . checked($gekozen, (string) $waarde, false) . '><span>' . esc_html($tekst) . '</span></label>';
        }
        return $html . self::foutregel($id, $fout) . '</fieldset>';
    }

    /**
     * @param array<int|string,string> $opties id => tekst
     * @param list<int|string> $gekozen
     */
    public static function aanvinken(string $naam, string $label, array $opties, array $gekozen, array $fouten): string
    {
        $id = 'km-' . $naam;
        $fout = $fouten[$naam] ?? '';
        $html = '<fieldset class="km-keuze"' . ($fout !== '' ? ' aria-describedby="' . esc_attr($id) . '-fout"' : '') . '><legend class="km-label">' . esc_html($label) . '</legend><div class="km-opties-rij">';
        foreach ($opties as $waarde => $tekst) {
            $html .= '<label class="km-optie"><input type="checkbox" name="' . esc_attr($naam) . '[]" value="' . esc_attr((string) $waarde) . '"' . checked(in_array((string) $waarde, array_map('strval', $gekozen), true), true, false) . '><span>' . esc_html($tekst) . '</span></label>';
        }
        return $html . '</div>' . self::foutregel($id, $fout) . '</fieldset>';
    }

    private static function foutregel(string $id, string $fout): string
    {
        return $fout === '' ? '' : '<p class="km-fout" id="' . esc_attr($id) . '-fout">' . esc_html($fout) . '</p>';
    }

    /** Een melding bovenaan een formulier. $soort is 'fout' of 'goed'. */
    public static function melding(string $tekst, string $soort = 'fout'): string
    {
        $rol = $soort === 'fout' ? 'alert' : 'status';
        return '<div class="km-melding km-melding-' . esc_attr($soort) . '" role="' . $rol . '"><p>' . esc_html($tekst) . '</p></div>';
    }

    public static function knop(string $tekst, string $naam = '', string $waarde = ''): string
    {
        return '<button class="km-knop" type="submit"' . ($naam !== '' ? ' name="' . esc_attr($naam) . '" value="' . esc_attr($waarde) . '"' : '') . '>' . esc_html($tekst) . '</button>';
    }

    /** Verborgen velden die elke POST nodig heeft. */
    public static function verborgen(string $actie, string $nonceActie): string
    {
        return '<input type="hidden" name="km_actie" value="' . esc_attr($actie) . '">' . wp_nonce_field($nonceActie, 'km_nonce', false, false);
    }

    /** Datum en tijd zoals in Nederland, uit een UTC-waarde in de database. */
    public static function datum(string $utc): string
    {
        $ts = strtotime($utc . ' UTC');
        return $ts ? self::tijdstip($ts) . ' uur' : '-';
    }

    /** "15 oktober 2026, 14:05", altijd Nederlands en in Nederlandse tijd, ook als de site op Engels staat. */
    public static function tijdstip(int $ts): string
    {
        static $maanden = ['', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
        $d = new \DateTimeImmutable('@' . $ts);
        $d = $d->setTimezone(new \DateTimeZone('Europe/Amsterdam'));
        return $d->format('j') . ' ' . $maanden[(int) $d->format('n')] . ' ' . $d->format('Y, H:i');
    }

    /** Kort, om snel te kunnen lezen: "vandaag 14:05", "gisteren 09:30" of "28 december". */
    public static function kort(string $utc): string
    {
        $ts = strtotime($utc . ' UTC');
        if (!$ts) {
            return '-';
        }
        $zone = new \DateTimeZone('Europe/Amsterdam');
        $dag = static fn (int $t): string => (new \DateTimeImmutable('@' . $t))->setTimezone($zone)->format('Y-m-d');
        [$datum, $tijd] = explode(', ', self::tijdstip($ts));
        return match ($dag($ts)) {
            $dag(time()) => 'vandaag ' . $tijd,
            (new \DateTimeImmutable('yesterday', $zone))->format('Y-m-d') => 'gisteren ' . $tijd,
            default => str_replace(' ' . (new \DateTimeImmutable('now', $zone))->format('Y'), '', $datum),
        };
    }

    public static function moment(string $sleutel): string
    {
        return self::MOMENTEN[$sleutel] ?? '-';
    }

    /** "Ochtend (9 tot 12 uur), zaterdag overdag", of "Maakt niet uit" als de klant niets koos. */
    public static function belmomenten(string $csv): string
    {
        $uit = array_values(array_intersect_key(self::BELMOMENTEN, array_flip(array_filter(explode(',', $csv)))));
        return $uit === [] ? 'Maakt niet uit' : ucfirst(mb_strtolower(implode(', ', $uit)));
    }

    /** Zet nummers meteen in de vaste vorm, terwijl je typt of plakt. Zonder script doet de server het. Zie Telefoon::normaal(). */
    public static function nummerScript(): string
    {
        return <<<'JS'
<script>(function(){function n(t){t=t.replace(/\(0\)/g,'').replace(/^[\s(]+/,'');var d=(t[0]==='+'?'00':'')+t.replace(/\D+/g,'');return d.replace(/^00310?(?=[1-9])/,'0').replace(/^00(32|33|44|49)0/,'00$1').replace(/^31(?=[1-9]\d{8}$)/,'0').replace(/^(?=6\d{8}$)/,'0');}document.querySelectorAll('input[data-km-tel]').forEach(function(v){function z(){var a=v.value,b=n(a);if(a===b)return;var p=v.selectionStart,e=p===null||p>=a.length,q=e?b.length:n(a.slice(0,p)).length;v.value=b;if(document.activeElement===v){try{v.setSelectionRange(q,q);}catch(x){}}}v.addEventListener('input',z);v.addEventListener('change',z);z();});var m=document.getElementById('km-telefoon'),w=document.getElementById('km-telefoon_vast'),d=document.querySelector('.km-vast');if(!m||!w||!d)return;var l=document.querySelector('label[for=km-telefoon]'),o=l.textContent,g=document.getElementById('km-telefoon-fout');function s(){var h=w.value!=='';m.required=!h;l.textContent=h?o+' (mag leeg blijven)':o;if(g)g.hidden=h&&m.value==='';}w.form.addEventListener('input',s);w.addEventListener('input',s);w.addEventListener('change',s);d.addEventListener('toggle',function(){if(!d.open){w.value='';s();}else if(document.activeElement===d.querySelector('summary')){w.focus();}});s();})();</script>
JS;
    }

    public static function pagina(string $html): string
    {
        return '<div class="km-pagina">' . $html . '</div>';
    }
}
