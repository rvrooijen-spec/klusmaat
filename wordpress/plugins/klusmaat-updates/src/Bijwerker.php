<?php
declare(strict_types=1);

namespace Klusmaat\Updates;

/** De volgorde van een update: kijken, klaarzetten, meten, wisselen, weer meten, en zo nodig terug. */
final class Bijwerker
{
    public const CRON = 'klusmaat_updates_elk_uur';
    public const NU = 'klusmaat_updates_nu';
    private const SLOT = 'klusmaat_updates';
    private static bool $midden = false;

    public static function haken(): void
    {
        add_action('init', static function (): void {
            if (!wp_next_scheduled(self::CRON)) {
                wp_schedule_event(time() + 120, 'hourly', self::CRON);
            }
        });
        foreach ([self::CRON, self::NU] as $h) {
            add_action($h, static function (): void {
                self::draai();
            });
        }
        // Seintje van buiten: "er is iets nieuws". Doet niets anders dan eerder kijken, dus zonder wachtwoord.
        add_action('rest_api_init', static function (): void {
            register_rest_route('klusmaat/v1', '/updates/seintje', ['methods' => 'GET, POST', 'permission_callback' => '__return_true', 'callback' => static function (): \WP_REST_Response {
                $s = Stand::alles();
                $mag = !get_transient('klusmaat_updates_seintje');
                if ($mag) {
                    set_transient('klusmaat_updates_seintje', 1, 60);
                    wp_schedule_single_event(time() - 1, self::NU);
                    spawn_cron();
                }
                $r = new \WP_REST_Response(['uitgave' => (int) $s['nummer'], 'gekeken' => (int) $s['gekeken'], 'kijkt_nu' => $mag]);
                $r->header('Cache-Control', 'no-store');
                return $r;
            }]);
        });
    }

    /** @return array{0:bool,1:string} gelukt, uitleg */
    public static function draai(bool $hand = false): array
    {
        if (!wp_is_file_mod_allowed('klusmaat_updates')) {
            return [false, 'Op deze site mag WordPress geen bestanden vervangen.'];
        }
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        if (get_option('core_updater.lock') || !\WP_Upgrader::create_lock(self::SLOT, 900)) {
            return [false, 'Er loopt al een update. Kijk over een paar minuten nog eens.'];
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }
        ignore_user_abort(true);
        try {
            if (Wissel::loopt()) {
                // Een eerder proces viel weg en het vangnet heeft nog niet ingegrepen.
                $goed = Wissel::terug();
                self::afgebroken($goed);
            } elseif (Wissel::vangnetGebruikt()) {
                self::afgebroken(true);
            }
            return self::ronde($hand);
        } finally {
            Proef::eind();
            \WP_Upgrader::release_lock(self::SLOT);
            self::bezorg(true);
        }
    }

    private static function afgebroken(bool $goed): void
    {
        $s = Stand::alles();
        $n = (int) ($s['nieuw']['nummer'] ?? 0);
        $t = $goed ? 'De update werd afgebroken door de server. De vorige versie staat weer aan.' : 'De update werd afgebroken en terugzetten lukte niet helemaal. Laat dit nakijken.';
        Stand::zet(['overslaan' => $n, 'fout' => $t]);
        Stand::schrijf($n, 'mislukt', $t);
        self::bericht($t);
    }

    /** @return array{0:bool,1:string} */
    private static function ronde(bool $hand): array
    {
        $s = Stand::alles();
        Stand::zet(['gekeken' => time()]);
        try {
            $u = Bron::lijst();
            Stand::zet(['contact' => time(), 'fout' => '']);
            if ($u['nummer'] < (int) $s['nummer']) {
                return [true, 'De site is bij.'];
            }
            if (!$hand && ($u['nummer'] === (int) $s['nummer'] || $u['nummer'] === (int) $s['overslaan'])) {
                return [true, 'De site is bij.'];
            }
            $doen = [];
            foreach ($u['pakketten'] as $p) {
                $staat = is_dir(Wissel::doel($p));
                if (!$staat && in_array($p['naam'], $s['bekend'], true)) {
                    continue; // door de beheerder verwijderd
                }
                if (Wissel::anders($p) !== []) {
                    $doen[] = $p;
                }
            }
            if ($doen === []) {
                self::bij($u);
                return [true, 'De site is bij. Dit is uitgave ' . $u['nummer'] . '.'];
            }
            Stand::zet(['nieuw' => ['nummer' => $u['nummer'], 'titel' => $u['titel'], 'nieuws' => $u['nieuws']]]);
            if (!$hand && !$s['auto']) {
                return [true, 'Er staat een update klaar.'];
            }
            if (version_compare(PHP_VERSION, $u['eisen']['php'], '<') || version_compare(get_bloginfo('version'), $u['eisen']['wp'], '<')) {
                throw new Fout('Deze update vraagt PHP ' . $u['eisen']['php'] . ' en WordPress ' . $u['eisen']['wp'] . ' of nieuwer.');
            }
            Wissel::kan($doen);
            Proef::begin();
            try {
                $actiefVoor = Proef::vraag('meten')['actief'];
            } catch (Fout $e) {
                throw new Storing('De site kan zichzelf niet bezoeken, dus kan ik een update niet controleren. Er is niets veranderd. ' . $e->getMessage());
            }
            $voor = Proef::meetPaginas();
            if (!in_array(true, array_column($voor, 'goed'), true)) {
                throw new Storing('De site kan haar eigen pagina\'s niet bekijken, dus kan ik een update niet controleren. Er is niets veranderd. Mogelijk houdt de beveiliging van de hosting dit tegen.');
            }
            Wissel::klaarzetten($u, $doen);
        } catch (Fout $e) {
            return self::nietBegonnen($e->getMessage());
        } catch (\Throwable $e) {
            return self::nietBegonnen('Onverwachte fout: ' . $e->getMessage());
        }

        $nieuwe = array_values(array_filter($doen, static fn (array $p): bool => $p['soort'] === 'plugin' && !empty($p['aan']) && !is_dir(Wissel::doel($p))));
        self::$midden = true;
        register_shutdown_function(static function (): void {
            if (self::$midden) {
                self::afgebroken(Wissel::terug());
            }
        });
        try {
            Wissel::wissel($doen);
            $problemen = self::proefMetGeduld($voor, $actiefVoor);
            if ($problemen === [] && $nieuwe !== []) {
                $problemen = Proef::vraag('activeren', ['namen' => implode(',', array_column($nieuwe, 'naam'))])['problemen'] ?: self::proefMetGeduld($voor, $actiefVoor);
            }
        } catch (\Throwable $e) {
            $problemen = [$e->getMessage()];
        }
        if ($problemen === [] && !Wissel::loopt()) {
            $problemen = ['Het duurde te lang, dus het vangnet heeft de vorige versie al teruggezet.'];
        }
        $delen = array_map(static fn (array $p): string => $p['naam'] . ' ' . $p['versie'], $doen);
        if ($problemen !== []) {
            $terug = !Wissel::loopt() || Wissel::terug();
            self::$midden = false;
            Wissel::vangnetGebruikt();
            $reden = implode(' ', array_slice($problemen, 0, 3));
            $t = 'De update van Klusmaat (uitgave ' . $u['nummer'] . ') is niet gelukt. ' . ($terug ? 'De vorige versie staat weer aan.' : 'Terugzetten lukte niet helemaal. Laat dit nakijken.') . "\n\nReden: " . $reden;
            Stand::zet(['overslaan' => $u['nummer'], 'fout' => $reden]);
            Stand::schrijf($u['nummer'], 'mislukt', $reden, $delen);
            self::bericht($t);
            return [false, $t];
        }
        Wissel::vastzetten();
        self::$midden = false;
        Stand::zet(['vorig_nummer' => (int) $s['nummer']]);
        self::bij($u);
        Stand::schrijf($u['nummer'], 'gelukt', $u['titel'], $delen);
        // Cacheplugins mogen de oude pagina's niet blijven tonen.
        do_action('litespeed_purge_all');
        do_action('klusmaat_updates_klaar', $u['nummer'], array_column($doen, 'naam'));
        self::bericht('Klusmaat is bijgewerkt (uitgave ' . $u['nummer'] . ")." . ($u['titel'] !== '' ? "\n" . $u['titel'] : '') . ($u['nieuws'] !== [] ? "\n\n- " . implode("\n- ", $u['nieuws']) : '') . "\n\nDe site is daarna nagelopen en doet het.");
        return [true, 'Klusmaat is bijgewerkt naar uitgave ' . $u['nummer'] . '.'];
    }

    /** De server kan nog even de oude code draaien. Pas na drie keer fout is het echt fout. @return list<string> */
    private static function proefMetGeduld(array $voor, array $actiefVoor): array
    {
        $problemen = [];
        for ($i = 0; $i < 3; $i++) {
            sleep($i === 0 ? 2 : 4);
            try {
                $r = Proef::vraag('meten');
                $problemen = $r['problemen'];
                $weg = array_diff($actiefVoor, $r['actief']);
                if ($weg !== []) {
                    $problemen[] = 'Uitgevallen: ' . implode(', ', array_map('dirname', $weg)) . '.';
                }
                $problemen = array_merge($problemen, Proef::achteruit($voor, Proef::meetPaginas()));
            } catch (Fout $e) {
                $problemen = [$e->getMessage()];
            }
            if ($problemen === []) {
                break;
            }
        }
        return $problemen;
    }

    /** @param array<string,mixed> $u */
    private static function bij(array $u): void
    {
        $s = Stand::alles();
        Stand::zet(['nummer' => $u['nummer'], 'overslaan' => 0, 'nieuw' => null, 'fout' => '', 'fout_gemeld' => '', 'bekend' => array_values(array_unique(array_merge($s['bekend'], array_column($u['pakketten'], 'naam'))))]);
    }

    /** Er is nog niets veranderd aan de site. @return array{0:bool,1:string} */
    private static function nietBegonnen(string $t): array
    {
        $s = Stand::alles();
        Stand::zet(['fout' => $t]);
        // Een storing van een uurtje is geen bericht waard. Drie dagen zonder contact of een update die niet kan wel, en dan één keer.
        $lang = (int) $s['contact'] > 0 && (int) $s['contact'] < time() - 3 * DAY_IN_SECONDS;
        $kenmerk = ($s['nieuw']['nummer'] ?? 0) . ':' . ($lang ? 'lang' : md5($t));
        if (($lang || $s['nieuw'] !== null) && $s['fout_gemeld'] !== $kenmerk && !str_starts_with($t, 'GitHub')) {
            Stand::zet(['fout_gemeld' => $kenmerk]);
            self::bericht("Klusmaat kan niet worden bijgewerkt. Je site werkt gewoon door.\n\nReden: " . $t);
        } elseif ($lang && $s['fout_gemeld'] !== $kenmerk) {
            Stand::zet(['fout_gemeld' => $kenmerk]);
            self::bericht("Je site krijgt al drie dagen geen contact met GitHub, dus er komen geen updates binnen. Je site werkt gewoon door.\n\nReden: " . $t);
        }
        return [false, $t];
    }

    /** @return array{0:bool,1:string} */
    public static function vorigeTerug(): array
    {
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if (!Wissel::kanTerug() || !\WP_Upgrader::create_lock(self::SLOT, 900)) {
            return [false, 'Er is geen vorige versie om terug te zetten, of er loopt een update.'];
        }
        try {
            $s = Stand::alles();
            $er = static fn (): array => array_filter($s['bekend'], static fn (string $n): bool => is_dir(WP_PLUGIN_DIR . '/' . $n));
            $voor = $er();
            $goed = Wissel::terug();
            clearstatcache();
            // Wat pas met deze uitgave kwam, is nu weg. Vergeet het, anders lijkt het door de beheerder verwijderd en komt het nooit terug.
            Stand::zet(['bekend' => array_values(array_diff($s['bekend'], array_diff($voor, $er())))]);
            $t = $goed ? 'De vorige versie staat weer aan. Uitgave ' . $s['nummer'] . ' wordt overgeslagen; de volgende komt weer vanzelf.' : 'Terugzetten lukte niet helemaal.';
            Stand::zet(['nummer' => (int) $s['vorig_nummer'], 'overslaan' => (int) $s['nummer'], 'fout' => $goed ? '' : $t]);
            Stand::schrijf((int) $s['nummer'], $goed ? 'teruggezet' : 'mislukt', $t);
            do_action('litespeed_purge_all');
            return [$goed, $t];
        } finally {
            \WP_Upgrader::release_lock(self::SLOT);
        }
    }

    /** Zet een bericht klaar en stuurt het meteen, in een vers proces. */
    public static function meld(string $t): void
    {
        self::bericht($t);
        self::bezorg(true);
    }

    private static function bericht(string $t): void
    {
        Stand::zet(['bericht' => ['tekst' => $t, 'pogingen' => 0]]);
    }

    /** Stuurt het bericht via wie zich daarvoor aanmeldt (nu Klusmaat Chat, via Telegram). Na een update liefst in een vers proces. */
    public static function bezorg(bool $vers = false): void
    {
        $b = Stand::alles()['bericht'];
        if (!is_array($b)) {
            return;
        }
        if ($vers) {
            try {
                Proef::begin();
                Proef::vraag('melden');
            } catch (\Throwable) {
                // Volgende ronde weer.
            } finally {
                Proef::eind();
            }
            return;
        }
        $klaar = (bool) apply_filters('klusmaat_beheer_bericht', false, (string) $b['tekst'], ['vak' => 'updates', 'knoppen' => Telegram::knoppen()]);
        $b['pogingen']++;
        Stand::zet(['bericht' => $klaar || $b['pogingen'] >= 5 ? null : $b]);
    }
}
