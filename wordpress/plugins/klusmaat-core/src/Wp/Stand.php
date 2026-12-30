<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\KlusmaatFout;

/** De klusser houdt per klus bij hoe het ervoor staat: gebeld, afspraak, klaar of gaat niet door. De klant ziet een afspraak en klaar ook. */
final class Stand
{
    private const NAMEN = ['' => 'Nog niets gedaan', 'gebeld' => 'Contact gehad', 'afspraak' => 'Afspraak gemaakt', 'klaar' => 'Klaar', 'niet' => 'Gaat niet door'];

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'verwerk'], 2);
        add_action('klusmaat_klus_klaar', [self::class, 'vraagKlant'], 20, 2);
        add_filter('klusmaat_mail_typen', static fn (array $t): array => $t + [
            'klant_klaar' => ['doelgroep' => 'klant', 'naam' => 'Klusser zegt dat de klus klaar is', 'aan' => true, 'uitleg' => 'Als een klusser zijn klus op Klaar zet terwijl de klant hem nog niet had gesloten.', 'onderwerp' => 'Is je klus klaar?', 'intro' => '{klusser} laat weten dat je klus klaar is, {voornaam}: {klus_soort} in {plaats}. Klopt dat?', 'variabelen' => '{voornaam} {klusser} {klus_soort} {plaats}'],
        ]);
        add_filter('klusmaat_mail_voorbeeld', static fn (array $v, string $type): array => $type === 'klant_klaar' ? $v + ['klusser' => 'Piet Klus', '_knop' => ['Laat het ons weten', Plugin::url('mijn_klus')]] : $v, 10, 2);
    }

    public static function verwerk(): void
    {
        if (($_POST['km_actie'] ?? '') === 'klus_terug' && Plugin::isPagina('dashboard') && is_user_logged_in()) {
            self::teruggeven();
        }
        if (($_POST['km_actie'] ?? '') !== 'klus_stand' || !Plugin::isPagina('dashboard') || !is_user_logged_in()) {
            return;
        }
        $p = wp_unslash($_POST);
        $id = absint($p['klus_id'] ?? 0);
        $stand = is_string($p['stand'] ?? null) ? $p['stand'] : '';
        $m = 'fout';
        if (wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_stand_' . $id)) {
            try {
                Plugin::kern()->aanvragen->zetStand($id, get_current_user_id(), $stand, is_string($p['datum'] ?? null) ? $p['datum'] : '');
                $m = $stand === 'klaar' || $stand === 'niet' ? 'afgerond' : 'ok';
                if ($stand === 'klaar') {
                    do_action('klusmaat_klus_klaar', $id, get_current_user_id());
                }
            } catch (KlusmaatFout) {
                $m = 'fout';
            }
        }
        wp_safe_redirect(Plugin::url('dashboard', ['stand' => $m]) . ($m === 'ok' ? '#klus-' . $id : '#km-mijn'), 303);
        exit;
    }

    private static function teruggeven(): never
    {
        $p = wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification -- hieronder
        $id = absint($p['klus_id'] ?? 0);
        $m = 'fout';
        if (wp_verify_nonce((string) ($p['km_nonce'] ?? ''), 'km_terug_' . $id)) {
            try {
                Plugin::kern()->oppakken->teruggeven($id, get_current_user_id());
                do_action('klusmaat_klus_teruggegeven', $id, get_current_user_id());
                $m = 'terug';
            } catch (KlusmaatFout) {
                $m = 'fout';
            }
        }
        wp_safe_redirect(Plugin::url('dashboard', ['stand' => $m]) . '#km-mijn', 303);
        exit;
    }

    /** Alleen zolang de klus open staat en er geen credits voor zijn betaald. @param array<string,mixed> $k */
    private static function terugknop(array $k): string
    {
        $id = (int) $k['id'];
        return $k['status'] !== 'open' || (int) ($k['kosten'] ?? 0) !== 0 ? '' : '<details class="km-vast km-terugklus"><summary>Doe je deze klus toch niet?</summary><p>Geef hem terug. Je plek komt vrij voor een ander en je ziet de gegevens van de klant niet meer. Je kunt deze klus daarna niet nog een keer oppakken.</p><form method="post" action="' . esc_url(Plugin::url('dashboard')) . '">' . Weergave::verborgen('klus_terug', 'km_terug_' . $id) . '<input type="hidden" name="klus_id" value="' . $id . '"><button class="km-knop km-knop-rand" type="submit">Geef de klus terug</button></form></details>';
    }

    public static function melding(): string
    {
        $m = ['ok' => ['Bijgewerkt.', 'goed'], 'afgerond' => ['Bijgewerkt. De klus staat nu onderaan bij Afgerond.', 'goed'], 'terug' => ['Je hebt de klus teruggegeven. De klant ziet dat op zijn pagina.', 'goed'], 'fout' => ['Bijwerken lukte niet. Probeer het opnieuw.', 'fout']][(string) ($_GET['stand'] ?? '')] ?? null; // phpcs:ignore WordPress.Security.NonceVerification -- alleen een vaste tekst
        return $m === null ? '' : Weergave::melding(...$m);
    }

    /** @param array<string,mixed> $k */
    public static function afgerond(array $k): bool
    {
        return $k['afgevallen'] || in_array($k['stand'], ['klaar', 'niet'], true);
    }

    private static function dag(string $datum): string
    {
        return (string) strstr(Weergave::tijdstip((int) strtotime($datum . ' 12:00:00 UTC')), ',', true);
    }

    /** @param array<string,mixed> $k */
    public static function formulier(array $k, int $uid): string
    {
        $id = (int) $k['id'];
        $kop = (int) $k['gekozen_id'] === $uid ? '<p class="km-betaald">De klant koos jou</p>' : ($k['status'] !== 'open' ? '<p class="km-hulp-klein">De klant heeft deze klus gesloten.</p>' : '');
        $h = $kop . '<form class="km-stand" method="post" action="' . esc_url(Plugin::url('dashboard')) . '">' . Weergave::verborgen('klus_stand', 'km_stand_' . $id) . '<input type="hidden" name="klus_id" value="' . $id . '"><label class="km-label" for="km-stand-' . $id . '">Hoe staat het ervoor?</label><div class="km-acties"><select class="km-veld" id="km-stand-' . $id . '" name="stand" data-km-stand>';
        foreach (self::NAMEN as $w => $n) {
            $h .= '<option value="' . esc_attr($w) . '"' . selected($k['stand'], $w, false) . '>' . esc_html($n) . '</option>';
        }
        return $h . '</select><span class="km-stand-datum"><label class="km-label" for="km-datum-' . $id . '">Dag van de afspraak</label><input class="km-veld" id="km-datum-' . $id . '" name="datum" type="date" value="' . esc_attr((string) $k['afspraak_op']) . '"></span><button class="km-knop" type="submit">Bijwerken</button></div>'
            . '<p class="km-hulp-klein">De klant ziet het als je een afspraak hebt gemaakt of klaar bent.</p></form><script>(function(){var s=document.getElementById("km-stand-' . $id . '"),d=s.form.querySelector(".km-stand-datum");function z(){d.hidden=s.value!=="afspraak"}s.addEventListener("change",z);z()})();</script>' . self::terugknop($k);
    }

    /** @param list<array<string,mixed>> $lijst */
    public static function lijstAfgerond(array $lijst, int $uid): string
    {
        if ($lijst === []) {
            return '';
        }
        $h = '<details class="km-vast"><summary>Afgerond (' . count($lijst) . ')</summary><ul class="km-klussen">';
        foreach (array_slice($lijst, 0, 50) as $k) {
            $h .= '<li class="km-klus" id="klus-' . (int) $k['id'] . '"><div class="km-klus-kop"><strong>' . esc_html(WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE)) . '</strong> in ' . esc_html(WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS)) . '</div>'
                . '<p>' . esc_html($k['afgevallen'] ? 'De klant koos een andere klusser.' : self::NAMEN[$k['stand']] . ((string) $k['naam'] !== '' ? '. Klant: ' . $k['naam'] : '')) . '</p>' . ($k['afgevallen'] ? '' : self::formulier($k, $uid)) . '</li>';
        }
        return $h . '</ul></details>';
    }

    /** Wat de klant ziet achter de naam van de klusser. @param array<string,mixed> $r */
    public static function voorKlant(array $r): string
    {
        return match ((string) ($r['stand'] ?? '')) {
            'afspraak' => ' <strong>Afspraak' . (!empty($r['afspraak_op']) ? ' op ' . esc_html(self::dag((string) $r['afspraak_op'])) : ' gemaakt') . '.</strong>',
            'klaar' => ' <strong>Zegt dat de klus klaar is.</strong>',
            'niet' => ' <strong>Doet deze klus niet.</strong>',
            default => '',
        };
    }

    /** De klant had nog niet gekozen of gesloten. Vraag of het klopt, met dezelfde pagina als bij een klus die lang open staat. */
    public static function vraagKlant(int $klus, int $uid): void
    {
        $a = Plugin::kern()->aanvragen;
        $u = get_userdata($uid);
        if (!$u || !has_action('klusmaat_mail_stuur') || !apply_filters('klusmaat_mail_aan', true, 'klant_klaar') || !$a->markeerGevraagd($klus) || ($k = $a->volledig($klus)) === null) {
            return;
        }
        do_action('klusmaat_mail_stuur', 'klant_klaar', (string) $k['email'], [
            'naam' => (string) $k['naam'], 'klusser' => $u->display_name, 'klus_soort' => WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE), 'plaats' => WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS),
            '_knop' => ['Laat het ons weten', Verloop::link($k)], '_slot' => ['Is de klus klaar, sluit hem dan. Daarna kun je de klusser beoordelen. Horen we niets, dan sluiten we de klus na ' . (int) Instellingen::alle()['verloop_wacht'] . ' dagen.'],
        ]);
    }
}
