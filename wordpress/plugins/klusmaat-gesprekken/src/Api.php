<?php
declare(strict_types=1);

namespace Klusmaat\Gesprekken;

/** /wp-json/klusmaat-gesprekken/v1/berichten. De link van de klant gaat mee in een kop, nooit in dit adres. */
final class Api
{
    public const MAX_TEKENS = 1500;

    public static function haken(): void
    {
        add_action('rest_api_init', static function (): void {
            $a = static fn (string $m, callable $c): array => ['methods' => $m, 'callback' => $c, 'permission_callback' => '__return_true'];
            register_rest_route('klusmaat-gesprekken/v1', '/berichten', [$a('GET', [self::class, 'lees']), $a('POST', [self::class, 'schrijf'])]);
        });
    }

    /** @param array<string,mixed> $data */
    private static function antwoord(array $data, int $code = 200): \WP_REST_Response
    {
        $r = new \WP_REST_Response($data, $code);
        $r->header('Cache-Control', 'no-store, private');
        $r->header('X-Robots-Tag', 'noindex');
        return $r;
    }

    private static function wie(\WP_REST_Request $r): ?Toegang
    {
        $t = (string) $r->get_header('X-Klusmaat-Gesprek');
        return $t !== '' ? Toegang::alsKlant($t) : Toegang::alsKlusser(absint($r->get_param('klus')));
    }

    public static function lees(\WP_REST_Request $r): \WP_REST_Response
    {
        $w = self::wie($r);
        return $w === null ? self::antwoord(['fout' => 'Je bent uitgelogd of deze link werkt niet meer. Laad de pagina opnieuw.'], 403) : self::antwoord(self::stand($w, absint($r->get_param('na'))));
    }

    public static function schrijf(\WP_REST_Request $r): \WP_REST_Response
    {
        $w = self::wie($r);
        if ($w === null) {
            return self::antwoord(['fout' => 'Je bent uitgelogd of deze link werkt niet meer. Kopieer je tekst en laad de pagina opnieuw.'], 403);
        }
        [$nr, $fout] = $w->stuur((string) ($r->get_json_params()['tekst'] ?? ''));
        return $nr === 0 ? self::antwoord(['fout' => $fout], 400) : self::antwoord(self::stand($w, absint($r->get_param('na'))), 201);
    }

    /** @return array<string,mixed> */
    public static function stand(Toegang $w, int $na = 0): array
    {
        $b = $w->gesprek === null ? [] : Opslag::berichten((int) $w->gesprek['id'], $na);
        if ($b !== []) {
            Opslag::gelezen((int) $w->gesprek['id'], $w->kant, (int) end($b)['id']);
        }
        return ['berichten' => array_map(static fn (array $x): array => self::vorm($x, $w), $b), 'gelezen' => (int) ($w->gesprek[$w->ander() . '_las'] ?? 0), 'dicht' => $w->dicht()];
    }

    /** @param array<string,mixed> $b @return array{id:int,mij:bool,wie:string,tekst:string,tijd:string} */
    private static function vorm(array $b, Toegang $w): array
    {
        $ts = (int) strtotime($b['aangemaakt_op'] . ' UTC');
        $mij = $b['van'] === $w->kant;
        return ['id' => (int) $b['id'], 'mij' => $mij, 'wie' => $mij ? 'Jij' : $w->naam(), 'tekst' => (string) $b['tekst'], 'tijd' => \Klusmaat\Core\Wp\Weergave::tijdstip($ts)];
    }
}
