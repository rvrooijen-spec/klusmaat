<?php
declare(strict_types=1);

namespace Klusmaat\Profiel;

use Klusmaat\Core\Wp\Bedrijf;
use Klusmaat\Core\Wp\Beeld;
use Klusmaat\Core\Wp\Beveiliging;
use Klusmaat\Core\Wp\Plugin as Kern;
use Klusmaat\Core\Wp\Weergave;
use Klusmaat\Core\Wp\WpCatalogus;

/** /mijn-profiel/: de klusser vult zijn bedrijf, werkgebied, vakwerk en projecten in. */
final class Bewerken
{
    private const CONTACTFOUT = 'Zet hier geen telefoonnummer, e-mailadres of website in. Klanten bereiken je via de werkbon.';
    /** @var array<string,string> */
    private static array $fouten = [];
    /** @var array<string,mixed> */
    private static array $waarden = [];
    private static string $melding = '';

    public static function haken(): void
    {
        add_shortcode('klusmaat_mijn_profiel', [self::class, 'scherm']);
        add_action('template_redirect', [self::class, 'verwerk'], 2);
        add_filter('klusmaat_dashboard_boven', [self::class, 'opDashboard'], 10, 2);
        add_filter('body_class', static function (array $k): array {
            return Start::is('bewerken') ? array_merge($k, ['klusmaat-pagina']) : $k;
        });
    }

    private static function magBewerken(): bool
    {
        return is_user_logged_in() && Kern::kern()->klussers->status(get_current_user_id()) === 'goedgekeurd';
    }

    // Verwerken

    public static function verwerk(): void
    {
        if (!Start::is('bewerken')) {
            return;
        }
        Beveiliging::privekoppen();
        if (!is_user_logged_in()) {
            wp_safe_redirect(Kern::url('inloggen'));
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !self::magBewerken()) {
            return;
        }
        $post = wp_unslash($_POST);
        $actie = (string) ($post['km_actie'] ?? '');
        if ($actie === '' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && $_POST === []) {
            self::$melding = 'De foto\'s zijn samen te groot. Kies er minder tegelijk.';
            return;
        }
        if (!in_array($actie, ['profiel_gegevens', 'profiel_werk', 'profiel_project', 'profiel_project_weg'], true)) {
            return;
        }
        if (!wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_' . $actie)) {
            self::$melding = 'Het scherm was verlopen. Probeer het opnieuw.';
            return;
        }
        $uid = get_current_user_id();
        match ($actie) {
            'profiel_gegevens' => self::gegevensOpslaan($uid, $post),
            'profiel_werk' => self::werkOpslaan($uid, $post),
            'profiel_project' => self::projectOpslaan($uid, $post),
            'profiel_project_weg' => self::projectWeg($uid, $post),
        };
        if (self::$fouten !== [] && self::$melding === '') {
            self::$melding = 'Controleer de gemarkeerde velden.';
        }
    }

    private static function klaar(string $deel, string $ok): never
    {
        wp_safe_redirect(Start::bewerkUrl(['deel' => $deel, 'ok' => $ok]));
        exit;
    }

    private static function tekst(array $p, string $k, bool $regels = false): string
    {
        $v = is_string($p[$k] ?? null) ? $p[$k] : '';
        return trim($regels ? sanitize_textarea_field($v) : sanitize_text_field($v));
    }

    private static function gegevensOpslaan(int $uid, array $p): void
    {
        $oud = Gegevens::van($uid);
        $w = ['naam' => self::tekst($p, 'naam'), 'over' => self::tekst($p, 'over', true), 'kvk' => (string) preg_replace('/\D/', '', self::tekst($p, 'kvk')), 'logo' => $oud['logo'], 'zichtbaar' => !empty($p['zichtbaar'])];
        $b = Bedrijf::van($uid);
        if ($b['bedrijf'] !== '') {
            [$w['naam'], $w['kvk']] = [$b['bedrijf'], $b['kvk']];
        }
        self::$waarden = $w;
        if (mb_strlen($w['naam']) < 2 || mb_strlen($w['naam']) > 80) {
            self::$fouten['naam'] = 'Vul de naam van je bedrijf in, van 2 tot 80 tekens.';
        } elseif (Gegevens::heeftContact($w['naam'])) {
            self::$fouten['naam'] = self::CONTACTFOUT;
        }
        if (mb_strlen($w['over']) < 40 || mb_strlen($w['over']) > 1500) {
            self::$fouten['over'] = 'Vertel in 40 tot 1500 tekens wie je bent en wat je doet.';
        } elseif (Gegevens::heeftContact($w['over'])) {
            self::$fouten['over'] = self::CONTACTFOUT;
        }
        if ($w['kvk'] !== '' && strlen($w['kvk']) !== 8) {
            self::$fouten['kvk'] = 'Een KVK-nummer heeft 8 cijfers.';
        }
        if (self::$fouten !== []) {
            return;
        }
        $bestand = Beeld::lijst('logo')[0] ?? null;
        if ($bestand !== null) {
            [$naam, $fout] = Beeld::bewaar($bestand, Gegevens::map(), true, 600);
            if ($naam === '') {
                self::$fouten['logo'] = $fout;
                return;
            }
            $w['logo'] = $naam;
        } elseif (!empty($p['logo_weg'])) {
            $w['logo'] = '';
        }
        if ($w['logo'] !== $oud['logo'] && $oud['logo'] !== '') {
            Beeld::wis(Gegevens::map(), $oud['logo']);
        }
        Gegevens::bewaar($uid, $w);
        self::klaar('gegevens', 'gegevens');
    }

    private static function werkOpslaan(int $uid, array $p): void
    {
        $ids = static fn (string $k): array => array_values(array_unique(array_map('absint', array_filter((array) ($p[$k] ?? []), 'is_scalar'))));
        $cat = new WpCatalogus();
        $plaatsen = array_values(array_filter($ids('plaatsen'), static fn (int $i): bool => $cat->plaatsBestaat($i)));
        $vakken = array_values(array_filter($ids('vakken'), static fn (int $i): bool => $cat->klustypeBestaat($i)));
        self::$waarden = ['plaatsen' => $plaatsen, 'vakken' => $vakken];
        if ($plaatsen === []) {
            self::$fouten['plaatsen'] = 'Kies minstens één plaats waar je werkt.';
        }
        if ($vakken === []) {
            self::$fouten['vakken'] = 'Kies minstens één soort werk.';
        }
        if (self::$fouten !== []) {
            return;
        }
        update_user_meta($uid, 'klusmaat_plaatsen', $plaatsen);
        update_user_meta($uid, 'klusmaat_vakken', $vakken);
        update_user_meta($uid, 'klusmaat_soorten', array_values(array_unique(array_map([WpCatalogus::class, 'soortVan'], $vakken))));
        do_action('klusmaat_klusser_gewijzigd', $uid);
        self::klaar('werk', 'werk');
    }

    private static function projectOpslaan(int $uid, array $p): void
    {
        $id = absint($p['project_id'] ?? 0);
        $bestaand = $id > 0 ? Gegevens::project($id, $uid) : null;
        if ($id > 0 && $bestaand === null) {
            self::$melding = 'Dit project bestaat niet meer.';
            return;
        }
        $concept = ($p['km_status'] ?? '') === 'concept';
        $titel = self::tekst($p, 'titel');
        $info = self::tekst($p, 'info', true);
        $houden = $bestaand ? array_values(array_diff(Gegevens::fotos($id), array_filter((array) ($p['foto_weg'] ?? []), 'is_string'))) : [];
        self::$waarden = ['titel' => $titel, 'info' => $info];
        if (mb_strlen($titel) < 3 || mb_strlen($titel) > 100) {
            self::$fouten['titel'] = 'Geef je project een titel van 3 tot 100 tekens.';
        } elseif (Gegevens::heeftContact($titel)) {
            self::$fouten['titel'] = self::CONTACTFOUT;
        }
        if (mb_strlen($info) > 1500 || (!$concept && mb_strlen($info) < 20)) {
            self::$fouten['info'] = 'Vertel in 20 tot 1500 tekens wat je hebt gedaan.';
        } elseif (Gegevens::heeftContact($info)) {
            self::$fouten['info'] = self::CONTACTFOUT;
        }
        $nieuw = Beeld::lijst('fotos');
        if (count($nieuw) + count($houden) > Gegevens::MAX_FOTOS) {
            self::$fouten['fotos'] = 'Je kunt maximaal ' . Gegevens::MAX_FOTOS . ' foto\'s bij een project zetten.';
        } elseif (!$concept && $nieuw === [] && $houden === []) {
            self::$fouten['fotos'] = 'Zet er minstens één foto bij, of bewaar het project als concept.';
        }
        if (!$bestaand && count(Gegevens::projecten($uid, true)) >= Gegevens::MAX_PROJECTEN) {
            self::$melding = 'Je hebt het maximum van ' . Gegevens::MAX_PROJECTEN . ' projecten bereikt. Verwijder er eerst een.';
            return;
        }
        if ($nieuw !== [] && self::$fouten === [] && !Beveiliging::mag('profiel_foto', 60)) {
            self::$fouten['fotos'] = 'Je hebt het afgelopen uur al veel geüpload. Probeer het later opnieuw.';
        }
        if (self::$fouten !== []) {
            return;
        }
        $klaar = [];
        foreach ($nieuw as $b) {
            [$naam, $fout] = Beeld::bewaar($b, Gegevens::map(), true);
            if ($naam === '') {
                foreach ($klaar as $n) {
                    Beeld::wis(Gegevens::map(), $n);
                }
                self::$fouten['fotos'] = $fout;
                return;
            }
            $klaar[] = $naam;
        }
        $r = wp_insert_post(wp_slash(['ID' => $id, 'post_type' => Gegevens::PROJECT, 'post_author' => $uid, 'post_title' => $titel, 'post_content' => $info, 'post_status' => $concept ? 'draft' : 'publish'] + ($bestaand ? ['post_date' => $bestaand->post_date] : [])), true);
        if (is_wp_error($r)) {
            self::$melding = 'Opslaan lukte niet. Probeer het zo opnieuw.';
            return;
        }
        if ($bestaand) {
            foreach (array_diff(Gegevens::fotos($id), $houden) as $weg) {
                Beeld::wis(Gegevens::map(), $weg);
            }
        }
        update_post_meta((int) $r, Gegevens::FOTOS, array_merge($houden, $klaar));
        self::klaar('projecten', $concept ? 'concept' : 'project');
    }

    private static function projectWeg(int $uid, array $p): void
    {
        $project = Gegevens::project(absint($p['project_id'] ?? 0), $uid);
        if ($project !== null) {
            Gegevens::wisProject($project->ID);
        }
        self::klaar('projecten', 'weg');
    }

    // Schermen

    public static function opDashboard(string $html, int $uid): string
    {
        $p = Gegevens::van($uid);
        [$tekst, $knop] = match (true) {
            $p['naam'] === '' => ['Laat klanten zien wie je bent. Vul je bedrijfsprofiel in.', 'Profiel invullen'],
            Gegevens::openbaar($uid) => ['Je bedrijfsprofiel staat op de site.', 'Profiel aanpassen'],
            default => ['Je bedrijfsprofiel staat nog niet op de site.', 'Profiel afmaken'],
        };
        return $html . '<div class="km-klus"><p>' . esc_html($tekst) . '</p><p class="km-acties"><a class="km-knop km-knop-rand" href="' . esc_url(Start::bewerkUrl()) . '">' . esc_html($knop) . '</a></p></div>';
    }

    public static function scherm(): string
    {
        $terug = '<p class="km-hulp-klein"><a href="' . esc_url(Kern::url('dashboard')) . '">Terug naar mijn klussen</a></p>';
        $kop = '<h1 class="km-paginatitel">Mijn bedrijfsprofiel</h1>' . $terug;
        if (!self::magBewerken()) {
            return Weergave::pagina($kop . '<p>Je kunt je profiel invullen zodra je bent goedgekeurd.</p>');
        }
        $uid = get_current_user_id();
        $deel = in_array($_GET['deel'] ?? '', ['werk', 'projecten'], true) ? (string) $_GET['deel'] : 'gegevens'; // phpcs:ignore WordPress.Security.NonceVerification
        $h = $kop . '<nav class="km-tabs" aria-label="Onderdelen van je profiel">';
        foreach (['gegevens' => 'Je bedrijf', 'werk' => 'Waar en wat', 'projecten' => 'Projecten'] as $k => $naam) {
            $h .= '<a href="' . esc_url(Start::bewerkUrl(['deel' => $k])) . '"' . ($k === $deel ? ' aria-current="page"' : '') . '>' . $naam . '</a>';
        }
        $h .= '</nav>';
        if (self::$melding !== '') {
            $h .= Weergave::melding(self::$melding);
        }
        $ok = ['gegevens' => 'Je bedrijfsgegevens zijn opgeslagen.', 'werk' => 'Je werkgebied en vakwerk zijn opgeslagen. Je klussenlijst is meteen bijgewerkt.', 'project' => 'Je project staat op je profiel.', 'concept' => 'Je project is bewaard als concept. Alleen jij ziet het.', 'weg' => 'Het project is verwijderd.'][$_GET['ok'] ?? ''] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification
        if ($ok !== '' && self::$melding === '') {
            $h .= Weergave::melding($ok, 'goed');
        }
        $h .= match ($deel) {
            'werk' => self::werkForm($uid),
            'projecten' => self::projectScherm($uid),
            default => self::gegevensForm($uid),
        };
        return Weergave::pagina($h);
    }

    private static function form(string $actie, string $deel, array $extra = []): string
    {
        return '<form class="km-bon" method="post" enctype="multipart/form-data" action="' . esc_url(Start::bewerkUrl(['deel' => $deel] + $extra)) . '" novalidate>' . Weergave::verborgen($actie, 'km_' . $actie);
    }

    private static function bestandsveld(string $naam, string $label, int $max, string $hulp, bool $meer): string
    {
        $fout = self::$fouten[$naam] ?? '';
        add_action('wp_footer', static function (): void {
            echo Beeld::script(); // phpcs:ignore WordPress.Security.EscapeOutput -- vaste tekst
        }, 30);
        return '<div class="km-veldgroep"><label class="km-label" for="km-' . $naam . '">' . esc_html($label) . '</label><p class="km-hulp-klein" id="km-' . $naam . '-hulp">' . esc_html($hulp) . '</p><input class="km-bestand" type="file" id="km-' . $naam . '" name="' . $naam . ($meer ? '[]" multiple' : '"') . ' accept="' . Beeld::ACCEPT . '" data-km-foto="' . $max . '" aria-describedby="km-' . $naam . '-hulp' . ($fout !== '' ? ' km-' . $naam . '-fout' : '') . '">' . ($fout !== '' ? '<p class="km-fout" id="km-' . $naam . '-fout">' . esc_html($fout) . '</p>' : '') . '</div>';
    }

    private static function gegevensForm(int $uid): string
    {
        $p = Gegevens::van($uid);
        $w = self::$waarden + $p;
        $h = '';
        if (get_user_meta($uid, Gegevens::VERBORGEN, true)) {
            $h .= Weergave::melding('Je profiel is door Klusmaat van de site gehaald. Neem contact met ons op.');
        } elseif (Gegevens::openbaar($uid)) {
            $h .= '<p>Je profiel staat op <a href="' . esc_url(Gegevens::url($uid)) . '">je eigen pagina</a>. Die link mag je delen.</p>';
        } elseif ($p['naam'] !== '') {
            $h .= '<p><a href="' . esc_url(Gegevens::url($uid)) . '">Bekijk hoe je profiel eruitziet</a>. Nu zie alleen jij het.</p>';
        }
        $h .= self::form('profiel_gegevens', 'gegevens') . '<div class="km-bon-kop"><h2>Je bedrijf</h2></div>';
        $vast = Bedrijf::van($uid);
        $h .= $vast['bedrijf'] !== '' ? '<p><strong>' . esc_html($vast['bedrijf']) . '</strong>, KVK ' . esc_html($vast['kvk']) . '<br><a href="' . esc_url(Kern::url('dashboard')) . '#km-gegevens">Bedrijfsnaam of KVK-nummer wijzigen</a></p>' : Weergave::veld('naam', 'Bedrijfsnaam', (string) $w['naam'], self::$fouten, 'text', ['autocomplete' => 'organization']);
        $h .= Weergave::tekstvak('over', 'Wie ben je en wat doe je?', (string) $w['over'], self::$fouten, 'Bijvoorbeeld: ik schilder al twaalf jaar, vooral oudere huizen. Ik werk alleen en maak af waar ik aan begin.', 'Schrijf zoals je praat. Geen telefoonnummer, mailadres of website: klanten bereiken je via de werkbon.');
        $h .= $vast['bedrijf'] !== '' ? '' : Weergave::veld('kvk', 'KVK-nummer (mag leeg blijven)', (string) $w['kvk'], self::$fouten, 'text', ['inputmode' => 'numeric', 'maxlength' => '10']);
        if ($p['logo'] !== '') {
            $h .= '<div class="km-fotorij"><div><img src="' . esc_url(Gegevens::fotoUrl($p['logo'])) . '" alt="Je logo nu" style="object-fit:contain"><label class="km-optie"><input type="checkbox" name="logo_weg" value="1"><span>Weghalen</span></label></div></div>';
        }
        $h .= self::bestandsveld('logo', $p['logo'] !== '' ? 'Nieuw logo' : 'Logo', 1, 'JPG, PNG of WebP. Een foto van je bus of gereedschap mag ook.', false);
        $h .= '<label class="km-optie"><input type="checkbox" name="zichtbaar" value="1"' . checked(!empty($w['zichtbaar']), true, false) . '><span>Zet mijn profiel op de site</span></label>';
        return $h . Weergave::knop('Opslaan') . '</form>';
    }

    /** Een schakelknop: aan of uit, ook te bedienen met toetsenbord en schermlezer. */
    private static function schakel(string $naam, \WP_Term $t, bool $aan): string
    {
        return '<label class="km-schakel"><input type="checkbox" name="' . $naam . '[]" value="' . $t->term_id . '"' . checked($aan, true, false) . '><span>' . esc_html($t->name) . '</span></label>';
    }

    private static function werkForm(int $uid): string
    {
        $plaatsen = self::$waarden['plaatsen'] ?? array_map('intval', (array) (get_user_meta($uid, 'klusmaat_plaatsen', true) ?: []));
        $vakken = self::$waarden['vakken'] ?? WpCatalogus::typenVan($uid);
        $h = '<p>Je ziet alleen klussen die passen bij wat hier aan staat.</p>' . self::form('profiel_werk', 'werk') . '<div class="km-bon-kop"><h2>Waar en wat</h2></div>';
        $fout = static fn (string $k): string => isset(self::$fouten[$k]) ? '<p class="km-fout">' . esc_html(self::$fouten[$k]) . '</p>' : '';
        $alles = '<button type="button" class="km-alles" data-km-alles hidden>Alles aan</button>';
        $h .= '<fieldset class="km-keuze"><legend class="km-label">In welke plaatsen werk je?</legend>' . $alles . '<div class="km-schakels">';
        foreach (WpCatalogus::plaatsen() as $t) {
            $h .= self::schakel('plaatsen', $t, in_array($t->term_id, $plaatsen, true));
        }
        $h .= '</div>' . $fout('plaatsen') . '</fieldset>';
        foreach (WpCatalogus::soorten() as $s) {
            $kinderen = WpCatalogus::categorieen($s->term_id) ?: [$s];
            $h .= '<fieldset class="km-keuze"><legend class="km-label">' . esc_html($s->name) . '</legend>' . $alles . '<div class="km-schakels">';
            foreach ($kinderen as $t) {
                $h .= self::schakel('vakken', $t, in_array($t->term_id, $vakken, true));
            }
            $h .= '</div></fieldset>';
        }
        $h .= $fout('vakken') . Weergave::knop('Opslaan') . '</form>';
        add_action('wp_footer', static function (): void {
            echo "<script>document.querySelectorAll('[data-km-alles]').forEach(function(k){var v=[].slice.call(k.parentNode.querySelectorAll('input[type=checkbox]'));var z=function(){k.textContent=v.every(function(x){return x.checked;})?'Alles uit':'Alles aan';};k.hidden=false;z();k.addEventListener('click',function(){var a=!v.every(function(x){return x.checked;});v.forEach(function(x){x.checked=a;});z();});v.forEach(function(x){x.addEventListener('change',z);});});</script>";
        }, 30);
        return $h;
    }

    private static function projectScherm(int $uid): string
    {
        $wie = (string) ($_GET['project'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification
        if ($wie === 'nieuw') {
            return self::projectForm(null);
        }
        if ($wie !== '' && ($p = Gegevens::project(absint($wie), $uid)) !== null) {
            return self::projectForm($p);
        }
        $lijst = Gegevens::projecten($uid, true);
        $h = '<p>Laat zien wat je hebt gemaakt. Vraag de klant eerst of je de foto\'s mag gebruiken.</p><p class="km-acties"><a class="km-knop" href="' . esc_url(Start::bewerkUrl(['deel' => 'projecten', 'project' => 'nieuw'])) . '">Voeg project toe</a></p>';
        if ($lijst === []) {
            return $h . '<p>Je hebt nog geen projecten.</p>';
        }
        $h .= '<ul class="km-klussen">';
        foreach ($lijst as $p) {
            $f = Gegevens::fotos($p->ID);
            $h .= '<li class="km-klus km-projectrij">' . ($f ? '<img src="' . esc_url(Gegevens::fotoUrl($f[0])) . '" alt="" loading="lazy">' : '') . '<div><div class="km-klus-kop"><strong>' . esc_html($p->post_title) . '</strong></div><p class="km-hulp-klein">' . ($p->post_status === 'draft' ? 'Concept, alleen jij ziet dit' : 'Staat op je profiel') . '. ' . count($f) . (count($f) === 1 ? ' foto' : ' foto\'s') . '.</p>';
            $h .= '<p class="km-acties"><a class="km-knop km-knop-rand" href="' . esc_url(Start::bewerkUrl(['deel' => 'projecten', 'project' => $p->ID])) . '">Aanpassen</a></p></div></li>';
        }
        return $h . '</ul>';
    }

    private static function projectForm(?\WP_Post $p): string
    {
        $w = self::$waarden + ['titel' => $p ? $p->post_title : '', 'info' => $p ? $p->post_content : ''];
        $f = $p ? Gegevens::fotos($p->ID) : [];
        $h = '<p class="km-hulp-klein"><a href="' . esc_url(Start::bewerkUrl(['deel' => 'projecten'])) . '">Terug naar je projecten</a></p>';
        $h .= self::form('profiel_project', 'projecten', ['project' => $p ? $p->ID : 'nieuw']) . '<div class="km-bon-kop"><h2>' . ($p ? 'Project aanpassen' : 'Nieuw project') . '</h2></div><input type="hidden" name="project_id" value="' . ($p ? $p->ID : 0) . '">';
        $h .= Weergave::veld('titel', 'Titel', (string) $w['titel'], self::$fouten, 'text', ['placeholder' => 'Bijvoorbeeld: trapgat in twee kleuren']);
        $h .= Weergave::tekstvak('info', 'Wat heb je gedaan?', (string) $w['info'], self::$fouten, 'Bijvoorbeeld: oude verf eraf, gaten gevuld, gegrond en twee keer gelakt. Klaar in drie dagen.', 'Noem geen naam of adres van de klant.');
        if ($f !== []) {
            $h .= '<div class="km-fotorij">';
            foreach ($f as $i => $n) {
                $h .= '<div><img src="' . esc_url(Gegevens::fotoUrl($n)) . '" alt="Foto ' . ($i + 1) . '"><label class="km-optie"><input type="checkbox" name="foto_weg[]" value="' . esc_attr($n) . '"><span>Weghalen</span></label></div>';
            }
            $h .= '</div>';
        }
        if (count($f) < Gegevens::MAX_FOTOS) {
            $h .= self::bestandsveld('fotos', $f === [] ? 'Foto\'s' : 'Meer foto\'s', Gegevens::MAX_FOTOS - count($f), 'Maximaal ' . Gegevens::MAX_FOTOS . '. De eerste foto staat vooraan. Geen mensen herkenbaar in beeld.', true);
        }
        $live = $p && $p->post_status === 'publish';
        $h .= '<div class="km-acties"><button class="km-knop" type="submit" name="km_status" value="publiek">' . ($live ? 'Opslaan' : 'Toevoegen') . '</button><button class="km-knop km-knop-rand" type="submit" name="km_status" value="concept">' . ($live ? 'Terug naar concept' : 'Bewaar als concept') . '</button></div></form>';
        if ($p) {
            $h .= '<details class="km-weg"><summary>Project verwijderen</summary><p>Het project en de foto\'s zijn daarna echt weg.</p><form method="post" action="' . esc_url(Start::bewerkUrl(['deel' => 'projecten'])) . '">' . Weergave::verborgen('profiel_project_weg', 'km_profiel_project_weg') . '<input type="hidden" name="project_id" value="' . $p->ID . '"><button class="km-knop km-knop-rand" type="submit">Ja, verwijderen</button></form></details>';
        }
        return $h;
    }
}
