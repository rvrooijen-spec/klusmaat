<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

/** Klusmaat > Cijfers: hoeveel klussen er zijn, hoe vaak ze worden opgepakt en waar klussers ontbreken. Geen gegevens van personen. */
final class Cijfers
{
    public static function haken(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('klusmaat', 'Cijfers', 'Cijfers', Plugin::BEHEER, 'klusmaat-cijfers', [self::class, 'scherm']);
        }, 6);
        add_action('admin_post_klusmaat_cijfers_vanaf', [self::class, 'telOpnieuw']);
    }

    /** Testklussen van voor de start tellen niet mee: de beheerder begint op de dag zelf opnieuw met tellen. */
    public static function telOpnieuw(): void
    {
        if (!current_user_can(Plugin::BEHEER)) {
            wp_die('Je hebt hier geen toegang toe.', '', ['response' => 403]);
        }
        check_admin_referer('klusmaat_cijfers_vanaf');
        if (empty($_POST['alles'])) {
            update_option('klusmaat_cijfers_vanaf', gmdate('Y-m-d H:i:s'), false);
        } else {
            delete_option('klusmaat_cijfers_vanaf');
        }
        wp_safe_redirect(admin_url('admin.php?page=klusmaat-cijfers'));
        exit;
    }

    /** @return array{klussen:list<array<string,mixed>>,klussers:array<int,array<int,int>>} per plaats en soort */
    public static function haal(int $dagen): array
    {
        global $wpdb;
        $a = $wpdb->prefix . 'klusmaat_aanvragen';
        $o = $wpdb->prefix . 'klusmaat_ontgrendelingen';
        $rijen = (array) $wpdb->get_results($wpdb->prepare("SELECT a.id, a.plaats_id, a.klustype_id, a.opgepakt_aantal, a.gekozen_id, a.status, TIMESTAMPDIFF(MINUTE, a.aangemaakt_op, (SELECT MIN(o.aangemaakt_op) FROM {$o} o WHERE o.aanvraag_id = a.id)) AS wacht, (SELECT COUNT(*) FROM {$o} o WHERE o.aanvraag_id = a.id AND o.stand = 'klaar') AS klaar FROM {$a} a WHERE a.proef = 0 AND a.aangemaakt_op >= %s", max((string) get_option('klusmaat_cijfers_vanaf', ''), gmdate('Y-m-d H:i:s', time() - $dagen * DAY_IN_SECONDS))), ARRAY_A);
        $soort = [];
        foreach ($rijen as &$r) {
            $t = (int) $r['klustype_id'];
            $r['soort'] = $soort[$t] ??= WpCatalogus::soortVan($t);
        }
        unset($r);
        $klussers = [];
        foreach (Plugin::kern()->klussers->overzicht('goedgekeurd') as $k) {
            $uid = (int) $k['user_id'];
            if (Plugin::pauze($uid) !== '' || !get_userdata($uid)) {
                continue;
            }
            foreach (array_map('intval', (array) (get_user_meta($uid, 'klusmaat_plaatsen', true) ?: [])) as $p) {
                foreach (array_map('intval', (array) (get_user_meta($uid, 'klusmaat_soorten', true) ?: [])) as $s) {
                    $klussers[$p][$s] = ($klussers[$p][$s] ?? 0) + 1;
                }
            }
        }
        return ['klussen' => array_values($rijen), 'klussers' => $klussers];
    }

    private static function deel(int $n, int $van): string
    {
        return $van === 0 ? '-' : round(100 * $n / $van) . '%';
    }

    /** @param list<int> $minuten */
    private static function wacht(array $minuten): string
    {
        if ($minuten === []) {
            return '-';
        }
        sort($minuten);
        $m = $minuten[intdiv(count($minuten), 2)];
        return $m < 90 ? $m . ' minuten' : ($m < 2880 ? round($m / 60) . ' uur' : round($m / 1440) . ' dagen');
    }

    /** @param list<array<string,mixed>> $r */
    private static function regel(string $naam, array $r, ?int $klussers): string
    {
        $op = array_filter($r, static fn (array $x): bool => (int) $x['opgepakt_aantal'] > 0);
        return '<tr><td><strong>' . esc_html($naam) . '</strong></td><td>' . count($r) . '</td><td>' . count($op) . ' (' . self::deel(count($op), count($r)) . ')</td><td>' . (count($op) > 0 ? number_format(array_sum(array_column($op, 'opgepakt_aantal')) / count($op), 1, ',', '') : '-') . '</td><td>' . esc_html(self::wacht(array_values(array_map(static fn (array $x): int => (int) $x['wacht'], $op)))) . '</td><td>' . ($klussers ?? '-') . '</td></tr>';
    }

    public static function scherm(): void
    {
        $dagen = in_array((int) ($_GET['dagen'] ?? 30), [30, 90, 365], true) ? (int) ($_GET['dagen'] ?? 30) : 30; // phpcs:ignore WordPress.Security.NonceVerification
        $c = self::haal($dagen);
        $k = $c['klussen'];
        $n = count($k);
        $op = count(array_filter($k, static fn (array $x): bool => (int) $x['opgepakt_aantal'] > 0));
        $gekozen = count(array_filter($k, static fn (array $x): bool => (int) $x['gekozen_id'] > 0));
        $klaar = count(array_filter($k, static fn (array $x): bool => (int) $x['klaar'] > 0));
        echo '<div class="wrap km-adm"><h1>Cijfers</h1><p>';
        foreach ([30 => 'Laatste 30 dagen', 90 => 'Laatste 90 dagen', 365 => 'Laatste jaar'] as $d => $t) {
            echo '<a class="button' . ($d === $dagen ? ' button-primary' : '') . '" href="' . esc_url(admin_url('admin.php?page=klusmaat-cijfers&dagen=' . $d)) . '">' . esc_html($t) . '</a> ';
        }
        echo '</p><div class="km-tellers">';
        foreach ([['Klussen geplaatst', $n, ''], ['Opgepakt', $op, self::deel($op, $n)], ['Klant koos een klusser', $gekozen, self::deel($gekozen, $n)], ['Klaar volgens de klusser', $klaar, self::deel($klaar, $n)]] as [$naam, $w, $p]) {
            echo '<div class="km-teller"><b>' . (int) $w . '</b>' . esc_html($naam) . ($p !== '' && $n > 0 ? ' (' . esc_html($p) . ')' : '') . '</div>';
        }
        echo '</div>' . ($n > 0 && $n < 20 ? '<p>Dit zijn nog weinig klussen. Trek er geen grote conclusies uit.</p>' : '');

        $plaatsen = WpCatalogus::plaatsen();
        $soorten = WpCatalogus::soorten();
        $kop = static fn (string $eerste): string => '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . $eerste . '</th><th>Klussen</th><th>Opgepakt</th><th>Klussers per opgepakte klus</th><th>Tijd tot eerste klusser</th><th>Klussers</th></tr></thead><tbody>';
        // Een klusser met meer vakken telt in een plaats één keer.
        $tel = static function (string $meta, int $id): int {
            return count(array_filter(Plugin::kern()->klussers->overzicht('goedgekeurd'), static fn (array $x): bool => Plugin::pauze((int) $x['user_id']) === '' && in_array($id, array_map('intval', (array) (get_user_meta((int) $x['user_id'], $meta, true) ?: [])), true)));
        };
        echo '<h2>Per plaats</h2>' . $kop('Plaats'); // phpcs:ignore WordPress.Security.EscapeOutput
        foreach ($plaatsen as $p) {
            echo self::regel($p->name, array_values(array_filter($k, static fn (array $x): bool => (int) $x['plaats_id'] === $p->term_id)), $tel('klusmaat_plaatsen', $p->term_id)); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</tbody></table><h2>Per vak</h2>' . $kop('Vak'); // phpcs:ignore WordPress.Security.EscapeOutput
        foreach ($soorten as $s) {
            echo self::regel($s->name, array_values(array_filter($k, static fn (array $x): bool => (int) $x['soort'] === $s->term_id)), $tel('klusmaat_soorten', $s->term_id)); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</tbody></table><h2>Waar klussers ontbreken</h2><p>Aantal goedgekeurde klussers per vak en plaats. Een vetgedrukte 0 betekent dat er in deze periode klussen waren die niemand kon zien. Begin daar met zoeken.</p><table class="widefat striped" style="max-width:900px"><thead><tr><th>Plaats</th>';
        foreach ($soorten as $s) {
            echo '<th>' . esc_html($s->name) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($plaatsen as $p) {
            echo '<tr><td><strong>' . esc_html($p->name) . '</strong></td>';
            foreach ($soorten as $s) {
                $aantal = $c['klussers'][$p->term_id][$s->term_id] ?? 0;
                $vraag = count(array_filter($k, static fn (array $x): bool => (int) $x['plaats_id'] === $p->term_id && (int) $x['soort'] === $s->term_id));
                echo '<td>' . ($aantal === 0 && $vraag > 0 ? '<strong style="color:#8a2424">0, wel ' . $vraag . ($vraag === 1 ? ' klus' : ' klussen') . '</strong>' : (int) $aantal) . '</td>';
            }
            echo '</tr>';
        }
        $vanaf = (string) get_option('klusmaat_cijfers_vanaf', '');
        echo '</tbody></table><h2>Opnieuw beginnen met tellen</h2><p>' . ($vanaf !== '' ? 'Klussen van voor ' . esc_html(Weergave::datum($vanaf)) . ' tellen niet mee.' : 'Doe dit op de dag dat de site open gaat. Testklussen van daarvoor tellen dan niet mee. Er wordt niets gewist.') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="klusmaat_cijfers_vanaf">' . wp_nonce_field('klusmaat_cijfers_vanaf', '_wpnonce', true, false)
            . '<button class="button">Tel vanaf nu</button>' . ($vanaf !== '' ? ' <button class="button" name="alles" value="1">Tel alles weer mee</button>' : '') . '</form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
