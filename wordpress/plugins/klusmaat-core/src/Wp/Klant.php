<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\DatabaseFout;
use Klusmaat\Core\KlusmaatFout;
use Klusmaat\Core\Telefoon;

/** De kant van de klant: de werkbon invullen en de klus volgen met een persoonlijke link. Geen account nodig. */
final class Klant
{
    /** @var array{id:int, token:string}|null */
    private static ?array $geplaatst = null;
    /** @var array<string,string> */
    private static array $fouten = [];
    /** @var array<string,mixed> */
    private static array $waarden = [];
    private static string $melding = '';
    private static string $sluitMelding = '';
    private static string $sluitSoort = 'goed';
    /** De klant moet nog zeggen of hij zijn klus echt wil sluiten. */
    private static bool $sluitZeker = false;
    /** Deze klus stond er al. De klant vernieuwde de pagina of ging terug en verstuurde nog eens. */
    private static bool $dubbel = false;
    private const KOEKJE = 'km_bon';

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'verwerk'], 2);
    }

    public static function verwerk(): void
    {
        self::koekje();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        // Is alles samen groter dan de server aanneemt, dan komt het formulier leeg binnen. Zeg dat, in plaats van een lege werkbon te tonen.
        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && Plugin::isPagina('werkbon')) {
            self::$melding = 'Je foto\'s zijn samen te groot, dus je werkbon is niet verstuurd. Ga terug in je browser: je tekst staat er dan nog. Kies minder of kleinere foto\'s.';
            return;
        }
        $actie = (string) ($_POST['km_actie'] ?? '');
        if ($actie === 'werkbon_versturen' && Plugin::isPagina('werkbon')) {
            self::versturen();
        } elseif ($actie === 'klus_sluiten' && Plugin::isPagina('mijn_klus')) {
            self::sluiten();
        } elseif ($actie === 'nummer_toevoegen' && Plugin::isPagina('mijn_klus')) {
            self::nummer();
        }
    }

    /** Een geheim dat alleen deze browser kent, tot hij wordt gesloten. Nodig om te zien dat dezelfde klus nog eens wordt verstuurd. */
    private static function koekje(): void
    {
        if (!Plugin::isPagina('werkbon') || preg_match('/^[0-9a-f]{64}$/', (string) ($_COOKIE[self::KOEKJE] ?? '')) === 1 || headers_sent()) {
            return;
        }
        setcookie(self::KOEKJE, bin2hex(random_bytes(32)), ['expires' => 0, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    /**
     * Dezelfde klus uit dezelfde browser geeft altijd dezelfde persoonlijke link, zonder dat we die link ergens bewaren.
     * Het koekje zit erin, dus wie alleen de gegevens van de klus kent (een klusser bijvoorbeeld) kan de link niet namaken.
     *
     * @return array{0:?string,1:?array<string,mixed>} de link-sleutel en, als hij er al is, de open klus
     */
    private static function eerder(): array
    {
        $geheim = (string) ($_COOKIE[self::KOEKJE] ?? '');
        if (preg_match('/^[0-9a-f]{64}$/', $geheim) !== 1) {
            return [null, null];
        }
        // Is de vorige gesloten, dan mag dezelfde klus opnieuw. Vandaar het volgnummer.
        for ($n = 0; $n < 20; $n++) {
            $token = rtrim(strtr(base64_encode(hash_hmac('sha256', $n . '|' . wp_json_encode(self::$waarden), $geheim . wp_salt('auth'), true)), '+/', '-_'), '=');
            $klus = Plugin::kern()->aanvragen->voorKlant($token);
            if ($klus === null || $klus['status'] === 'open') {
                return [$token, $klus];
            }
        }
        return [null, null];
    }

    private static function alGeplaatst(int $id, string $token): void
    {
        self::$geplaatst = ['id' => $id, 'token' => $token];
        self::$dubbel = true;
        Beveiliging::privekoppen();
    }

    /** De klant vult zijn 06-nummer aan. */
    private static function nummer(): void
    {
        $post = wp_unslash($_POST);
        $nummer = is_scalar($post['telefoon'] ?? null) ? (string) $post['telefoon'] : '';
        self::$waarden = ['telefoon' => $nummer];
        self::$sluitSoort = 'fout';
        if (!wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_nummer')) {
            self::$sluitMelding = 'Het scherm was verlopen. Probeer het opnieuw.';
            return;
        }
        if (!Beveiliging::mag('nummer', 20)) {
            self::$sluitMelding = 'Dit is te vaak geprobeerd. Probeer het over een uur opnieuw.';
            return;
        }
        try {
            if (Plugin::kern()->aanvragen->voegMobielToe(is_scalar($post['k'] ?? null) ? (string) $post['k'] : '', $nummer)) {
                self::$sluitMelding = 'Je 06-nummer staat erbij. Klussers kunnen je nu ook appen.';
                self::$sluitSoort = 'goed';
            } else {
                self::$sluitMelding = 'Er staat al een 06-nummer bij deze klus, of de klus is gesloten.';
            }
        } catch (KlusmaatFout $f) {
            self::$fouten = array_map('strval', $f->velden);
            self::$sluitMelding = $f->velden === [] ? $f->getMessage() : 'Controleer je 06-nummer.';
        }
    }

    /** Alleen een vast nummer? Dan is appen niet mogelijk. Leg uit wat een 06-nummer oplevert en laat het meteen invullen. */
    private static function nummerVraag(array $klus, string $token): string
    {
        $n = Telefoon::van($klus);
        if ($n['mobiel'] !== '' || $klus['status'] !== 'open' || ($klus['geanonimiseerd_op'] ?? null)) {
            return '';
        }
        return '<form class="km-bon km-bon-geel km-nummervraag" method="post" action="' . esc_url(Plugin::url('mijn_klus')) . '" novalidate>' . Weergave::verborgen('nummer_toevoegen', 'km_nummer')
            . '<input type="hidden" name="k" value="' . esc_attr($token) . '"><div class="km-bon-kop"><h2>Liever een appje?</h2></div>'
            . '<p>Klussers kunnen je nu alleen bellen. Vul je 06-nummer in, dan kunnen ze je ook appen. Zo spreek je makkelijker iets af.</p>'
            . Weergave::veld('telefoon', '06-nummer', self::$fouten !== [] ? (string) (self::$waarden['telefoon'] ?? '') : '', self::$fouten, 'tel', ['autocomplete' => 'tel', 'inputmode' => 'tel', 'data-km-tel' => '1'])
            . Weergave::knop('Voeg 06-nummer toe') . '</form>' . Weergave::nummerScript();
    }

    private static function versturen(): void
    {
        $post = wp_unslash($_POST);
        foreach (['klustype_id', 'plaats_id', 'omschrijving', 'gewenst_moment', 'naam', 'email', 'telefoon', 'telefoon_vast', 'adres', 'postcode', 'max_klussers'] as $veld) {
            self::$waarden[$veld] = is_scalar($post[$veld] ?? null) ? (string) $post[$veld] : '';
        }
        self::$waarden['bel_momenten'] = array_values(array_filter((array) ($post['bel_momenten'] ?? []), 'is_string'));
        if (!wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_werkbon')) {
            self::$melding = 'Het formulier is verlopen. Je gegevens staan er nog; verstuur opnieuw.';
            return;
        }
        $spam = Beveiliging::controleer($post);
        if ($spam !== null) {
            self::$melding = $spam;
            return;
        }
        // Eerst controleren, dan pas tellen: wie een foutje maakt, loopt niet tegen de limiet aan.
        if (!Beveiliging::mag('werkbon_poging', 40)) {
            self::$melding = 'Dit formulier is te vaak verstuurd. Probeer het over een uur opnieuw.';
            return;
        }
        $tel = Telefoon::controleer(self::$waarden['telefoon'], self::$waarden['telefoon_vast']);
        if ($tel['fouten'] === []) {
            self::$waarden['telefoon'] = $tel['telefoon'];
            self::$waarden['telefoon_vast'] = $tel['telefoon_vast'];
        }
        $fouten = Plugin::kern()->aanvragen->fouten(self::$waarden);
        if (!isset($fouten['postcode']) && !isset($fouten['plaats_id']) && ($pc = Postcode::fout((int) self::$waarden['plaats_id'], self::$waarden['postcode'])) !== '') {
            $fouten['postcode'] = $pc;
        }
        // Aanvullingen, zoals foto's, controleren hier hun eigen velden.
        $fouten = (array) apply_filters('klusmaat_werkbon_fouten', $fouten, $post);
        if ($fouten !== []) {
            self::$fouten = array_map('strval', $fouten);
            self::$melding = 'Controleer de gemarkeerde velden.';
            return;
        }
        [$token, $al] = self::eerder();
        if ($token !== null && $al !== null) {
            self::alGeplaatst((int) $al['id'], $token);
            return;
        }
        if (!Beveiliging::mag('werkbon', 5)) {
            self::$melding = 'Je hebt het afgelopen uur al meerdere werkbonnen verstuurd. Probeer het over een uur opnieuw.';
            return;
        }
        try {
            self::$geplaatst = Plugin::kern()->aanvragen->plaats(self::$waarden, $token);
        } catch (KlusmaatFout $f) {
            self::$fouten = array_map('strval', $f->velden);
            self::$melding = $f->velden === [] ? $f->getMessage() : 'Controleer de gemarkeerde velden.';
            return;
        } catch (\Throwable $e) {
            // Twee keer tegelijk verstuurd: de database nam de tweede niet aan. Toon dan de eerste.
            $al = $token !== null && $e instanceof DatabaseFout && $e->duplicaat ? Plugin::kern()->aanvragen->voorKlant($token) : null;
            if ($al !== null) {
                self::alGeplaatst((int) $al['id'], (string) $token);
                return;
            }
            error_log('Klusmaat werkbon: ' . $e->getMessage());
            self::$melding = 'Er ging iets mis aan onze kant. Je werkbon is niet verstuurd. Probeer het zo opnieuw.';
            return;
        }
        // Geen redirect: de persoonlijke link bestaat alleen in dit antwoord en wordt nergens bewaard.
        Beveiliging::privekoppen();
        // Bedoeld voor later: hier kan een mail met de link worden verstuurd zodra mail aan staat.
        do_action('klusmaat_klus_geplaatst', self::$geplaatst['id'], self::$geplaatst['token'], self::$waarden['email']);
    }

    private static function sluiten(): void
    {
        $post = wp_unslash($_POST);
        $token = (string) ($post['k'] ?? '');
        if (!wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_sluiten')) {
            self::$sluitMelding = 'Het scherm was verlopen. Probeer het opnieuw.';
            self::$sluitSoort = 'fout';
            return;
        }
        if (($post['zeker'] ?? '') !== '1') {
            self::$sluitZeker = true;
            return;
        }
        try {
            $gesloten = Plugin::kern()->aanvragen->sluitenMetLink($token);
            if ($gesloten) {
                $rij = Plugin::kern()->aanvragen->voorKlant($token);
                do_action('klusmaat_klus_gesloten', (int) ($rij['id'] ?? 0), 'klant');
            }
            self::$sluitMelding = $gesloten ? 'Je klus is gesloten. Klussers kunnen hem niet meer oppakken.' : 'Deze klus was al gesloten.';
        } catch (KlusmaatFout $f) {
            self::$sluitMelding = $f->getMessage();
            self::$sluitSoort = 'fout';
        }
    }

    public static function werkbon(): string
    {
        Beveiliging::privekoppen();
        if (self::$geplaatst !== null) {
            return self::bevestiging(self::$geplaatst['token'], self::$dubbel);
        }
        $w = self::$waarden;
        $vak = 0;
        if ($w === []) {
            $w = ['klustype_id' => '', 'plaats_id' => '', 'omschrijving' => '', 'gewenst_moment' => 'zo_snel_mogelijk', 'naam' => '', 'email' => '', 'telefoon' => '', 'telefoon_vast' => '', 'adres' => '', 'postcode' => '', 'bel_momenten' => [], 'max_klussers' => ''];
            $voorkeurSoort = sanitize_title((string) ($_GET['klus'] ?? ''));
            if ($voorkeurSoort !== '') {
                $t = get_term_by('slug', $voorkeurSoort, WpCatalogus::KLUSTYPE);
                $w['klustype_id'] = $t instanceof \WP_Term ? (string) $t->term_id : '';
                // Een vak zoals Schilderwerk is nog geen klus. Kies niets, maar zet de klussen van dat vak bovenaan.
                if ($t instanceof \WP_Term && WpCatalogus::categorieen($t->term_id) !== []) {
                    $vak = $t->term_id;
                    $w['klustype_id'] = '';
                }
            }
            $w['plaats_id'] = (string) absint($_GET['plaats'] ?? 0);
            // Wat de bezoeker in de zoekbalk typte, als begin van de omschrijving. Hij kan het nog aanpassen.
            $w['omschrijving'] = isset($_GET['wat']) && is_string($_GET['wat']) ? mb_substr(sanitize_textarea_field(wp_unslash($_GET['wat'])), 0, 120) : '';
        }
        $f = self::$fouten;
        $h = '';
        if (self::$melding !== '') {
            $h .= Weergave::melding(self::$melding);
        }

        $plaatsen = ['' => 'Kies een plaats'];
        foreach (WpCatalogus::plaatsen() as $p) {
            $plaatsen[(string) $p->term_id] = $p->name;
        }

        $h .= '<form class="km-bladen" method="post" action="' . esc_url(Plugin::url('werkbon')) . '" enctype="multipart/form-data" novalidate data-klussen="' . esc_attr((string) wp_json_encode(self::klussenlijst())) . '">';
        $h .= Weergave::verborgen('werkbon_versturen', 'km_werkbon') . Beveiliging::honeypotVeld() . Beveiliging::tijdVeld();

        $h .= '<div class="km-stapel km-stapel-formulier"><div class="km-bon">';
        $h .= '<div class="km-bon-kop"><h2>Blad 1: de klus</h2><span>Blad 1 van 2</span></div>';
        $h .= self::selectVeld('klustype_id', 'Wat moet er gebeuren?', self::klustypeOpties($vak), $w['klustype_id'], $f);
        $h .= self::selectVeld('plaats_id', 'Plaats van de klus', $plaatsen, $w['plaats_id'], $f);
        $h .= Weergave::tekstvak('omschrijving', 'Beschrijf de klus (minimaal 10 tekens)', $w['omschrijving'], $f, 'Bijvoorbeeld: woonkamer en gang schilderen, ongeveer 40 m2, muren zijn al geplamuurd.', 'Zet hier geen telefoonnummer of e-mailadres in. Die vul je op blad 2 in.');
        $h .= (string) apply_filters('klusmaat_werkbon_na_omschrijving', '', $f);
        $h .= Weergave::keuzerondjes('gewenst_moment', 'Wanneer moet het gebeuren?', Weergave::MOMENTEN, $w['gewenst_moment'], $f);
        $h .= self::aantalVeld((string) $w['max_klussers'], $f);
        $h .= '<button class="km-knop" type="button" data-km-volgende>Volgende</button></div></div>';

        $h .= '<div class="km-bon km-bon-geel km-bon-blad2">';
        $h .= '<div class="km-bon-kop"><h2>Blad 2: jij</h2><span>Blad 2 van 2</span></div>';
        $h .= '<p class="km-bon-samen" data-km-samen></p>';
        $h .= Weergave::veld('naam', 'Naam', $w['naam'], $f, 'text', ['autocomplete' => 'name']);
        $h .= Weergave::veld('email', 'E-mailadres', $w['email'], $f, 'email', ['autocomplete' => 'email', 'inputmode' => 'email'], 'Hier sturen we de link naar je klus heen. Geen reclame.');
        $h .= Weergave::veld('telefoon', '06-nummer', $w['telefoon'], $f, 'tel', ['autocomplete' => 'tel', 'inputmode' => 'tel', 'data-km-tel' => '1']);
        $h .= '<details class="km-vast"' . ($w['telefoon_vast'] !== '' || isset($f['telefoon']) || isset($f['telefoon_vast']) ? ' open' : '') . '><summary>Liever een vast nummer?</summary>'
            . Weergave::veld('telefoon_vast', 'Vast nummer', $w['telefoon_vast'], $f, 'tel', ['autocomplete' => 'off', 'inputmode' => 'tel', 'data-km-tel' => '1'], 'Op een vast nummer kunnen klussers je alleen bellen. Vul je ook je 06-nummer in, dan kunnen ze je appen.') . '</details>';
        $h .= Weergave::aanvinken('bel_momenten', 'Wanneer kunnen klussers je bellen? Niets aanvinken mag ook.', Weergave::BELMOMENTEN, (array) $w['bel_momenten'], $f);
        $h .= Weergave::veld('adres', 'Straat en huisnummer', $w['adres'], $f, 'text', ['autocomplete' => 'street-address']);
        $h .= Weergave::veld('postcode', 'Postcode', $w['postcode'], $f, 'text', ['autocomplete' => 'postal-code']);
        $h .= '<p class="km-hulp-klein">Alleen klussers die jouw klus oppakken zien deze gegevens. Dat zijn er nooit meer dan het aantal dat op blad 1 staat.</p>';
        $h .= '<p class="km-hulp-klein">Klussers op Klusmaat zijn bedrijven. De afspraak over je klus maak je met de klusser, niet met Klusmaat.</p>';
        $h .= '<p class="km-hulp-klein">Lees hoe we met je gegevens omgaan in de <a href="' . esc_url(Plugin::url('privacy')) . '" target="_blank" rel="noopener">privacyverklaring</a>. Als je verstuurt, gelden de <a href="' . esc_url(Plugin::url('voorwaarden')) . '" target="_blank" rel="noopener">voorwaarden</a>.</p>';
        $h .= '<div class="km-acties">' . Weergave::knop('Werkbon versturen') . '<button class="km-knop km-knop-rand" type="button" data-km-terug>Terug naar blad 1</button></div>';
        $h .= '</div></form>' . self::stappenScript(array_intersect_key($f, array_flip(['klustype_id', 'plaats_id', 'omschrijving', 'fotos', 'gewenst_moment', 'max_klussers'])) === [] && $f !== []) . Weergave::nummerScript();
        return Weergave::pagina('<h1 class="km-paginatitel">Vul je werkbon in</h1><p class="km-inleiding">Twee bladen: eerst de klus, dan jij. Het is gratis en je zit nergens aan vast.</p>' . $h);
    }

    /**
     * Toont de bladen een voor een. Blad 1 wordt meteen nagekeken, zodat je niet pas op blad 2 hoort dat er iets mist.
     * De terugknop van de browser of telefoon gaat van blad 2 naar blad 1, zonder iets kwijt te raken.
     */
    private static function stappenScript(bool $begin2): string
    {
        $js = <<<'JS'
(function(){var f=document.querySelector('form.km-bladen');if(!f||!window.history)return;var b1=f.querySelector('.km-stapel-formulier'),b2=f.querySelector('.km-bon-blad2'),q=function(n){return document.getElementById('km-'+n)};
function fout(v,t){var id=v.id+'-fout',p=document.getElementById(id);if(!t){if(p)p.remove();v.classList.remove('km-veld-fout');v.removeAttribute('aria-invalid');return}if(!p){p=document.createElement('p');p.className='km-fout';p.id=id;v.closest('.km-veldgroep').appendChild(p)}p.textContent=t;v.classList.add('km-veld-fout');v.setAttribute('aria-invalid','true');var d=(v.getAttribute('aria-describedby')||'').split(' ').filter(function(x){return x&&x!==id});d.push(id);v.setAttribute('aria-describedby',d.join(' '))}
function kijk(){var s=q('klustype_id'),p=q('plaats_id'),o=q('omschrijving'),t=o.value.trim();fout(s,s.value?'':'Kies welke soort klus het is.');fout(p,p.value?'':'Kies de plaats waar de klus gedaan moet worden.');fout(o,t.length<10?'Vertel wat er moet gebeuren, in minstens 10 tekens.':(/\S+@\S+/.test(t)||/(?:\d[\s\-.]?){9,}/.test(t)?'Zet hier geen telefoonnummer of e-mailadres in. Die vul je op het volgende blad in.':''));return b1.querySelector('[aria-invalid=true]')}
function naar(n,stil){f.dataset.blad=n;var s=q('klustype_id'),p=q('plaats_id'),x=f.querySelector('[data-km-samen]');if(n===2){x.textContent='Je klus: ';var g=document.createElement('strong');g.textContent=s.options[s.selectedIndex].text+' in '+p.options[p.selectedIndex].text;x.appendChild(g)}if(!stil){var h=(n===2?b2:b1).querySelector('h2');h.tabIndex=-1;h.focus({preventScroll:true});f.scrollIntoView({block:'start'})}}
f.classList.add('km-stapsgewijs');naar(BEGIN,true);if(BEGIN===2)history.replaceState({kmblad:2},'');
f.querySelector('[data-km-volgende]').addEventListener('click',function(){var e=kijk();if(e){e.focus();return}history.pushState({kmblad:2},'');naar(2)});
f.querySelector('[data-km-terug]').addEventListener('click',function(){if(history.state&&history.state.kmblad===2&&BEGIN===1){history.back()}else{naar(1)}});
addEventListener('popstate',function(e){naar(e.state&&e.state.kmblad===2&&!kijk()?2:1)});
f.addEventListener('keydown',function(e){if(e.key==='Enter'&&f.dataset.blad==='1'&&e.target.tagName==='INPUT'){e.preventDefault();f.querySelector('[data-km-volgende]').click()}});
f.addEventListener('input',function(e){if(e.target.getAttribute('aria-invalid')&&b1.contains(e.target))kijk()})})();
JS;
        // In de voet: in de inhoud verandert WordPress de tekens && en gaat het script stuk.
        add_action('wp_footer', static function () use ($js, $begin2): void {
            echo '<script data-km-bon>' . str_replace('BEGIN', $begin2 ? '2' : '1', $js) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- vaste tekst
        }, 5);
        return '<script>document.querySelector("form.km-bladen").classList.add("km-stapsgewijs");document.querySelector("form.km-bladen").dataset.blad="' . ($begin2 ? 2 : 1) . '"</script>';
    }

    /** Hoeveel klussers mogen reageren. Mag de klant niet kiezen, dan staat er alleen hoeveel het er zijn. */
    private static function aantalVeld(string $gekozen, array $f): string
    {
        $i = Instellingen::alle();
        $van = (int) $i['max_klussers'];
        $tot = (int) $i['max_klussers_klant'];
        if ($tot <= $van) {
            return '<p class="km-hulp-klein">Er kunnen maximaal ' . $van . ' klussers op je klus reageren.</p>';
        }
        $opties = [];
        for ($n = $van; $n <= $tot; $n++) {
            $opties[(string) $n] = 'Maximaal ' . $n . ' klussers';
        }
        return self::selectVeld('max_klussers', 'Hoeveel klussers mogen je bellen?', $opties, $gekozen !== '' ? $gekozen : (string) $van, $f)
            . '<p class="km-hulp-klein">Meer klussers geeft meer keus, maar ook meer telefoontjes.</p>';
    }

    /** Per adresnaam: het nummer van de klus, of de naam van het vak. Voor de homepage, die het formulier zelf invult. @return array<string,array<string,string>> */
    private static function klussenlijst(): array
    {
        $uit = [];
        foreach (WpCatalogus::soorten() as $soort) {
            $kinderen = WpCatalogus::categorieen($soort->term_id);
            $uit[$soort->slug] = $kinderen === [] ? ['id' => (string) $soort->term_id] : ['vak' => $soort->name];
            foreach ($kinderen as $k) {
                $uit[$k->slug] = ['id' => (string) $k->term_id];
            }
        }
        return $uit;
    }

    /** @return array<string,string|array<string,string>> */
    private static function klustypeOpties(int $vak = 0): array
    {
        $opties = ['' => 'Kies een klus'];
        $soorten = WpCatalogus::soorten();
        foreach ($soorten as $n => $soort) {
            if ($soort->term_id === $vak) {
                $opties[''] = 'Kies ' . mb_strtolower($soort->name);
                unset($soorten[$n]);
                array_unshift($soorten, $soort);
                break;
            }
        }
        foreach ($soorten as $soort) {
            $kinderen = WpCatalogus::categorieen($soort->term_id);
            if ($kinderen === []) {
                $opties[(string) $soort->term_id] = $soort->name;
                continue;
            }
            $groep = [];
            foreach ($kinderen as $k) {
                $groep[(string) $k->term_id] = $k->name;
            }
            $groep[(string) $soort->term_id] = 'Iets anders bij ' . mb_strtolower($soort->name);
            $opties[$soort->name] = $groep;
        }
        return $opties;
    }

    /**
     * @param array<string,string|array<string,string>> $opties
     * @param array<string,string> $fouten
     */
    private static function selectVeld(string $naam, string $label, array $opties, string $gekozen, array $fouten): string
    {
        $id = 'km-' . $naam;
        $fout = $fouten[$naam] ?? '';
        $html = '<div class="km-veldgroep"><label class="km-label" for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
        $html .= '<select class="km-veld' . ($fout !== '' ? ' km-veld-fout' : '') . '" id="' . esc_attr($id) . '" name="' . esc_attr($naam) . '"' . ($fout !== '' ? ' aria-invalid="true" aria-describedby="' . esc_attr($id) . '-fout"' : '') . '>';
        foreach ($opties as $waarde => $tekst) {
            if (is_array($tekst)) {
                $html .= '<optgroup label="' . esc_attr((string) $waarde) . '">';
                foreach ($tekst as $w2 => $t2) {
                    $html .= '<option value="' . esc_attr((string) $w2) . '"' . selected($gekozen, (string) $w2, false) . '>' . esc_html($t2) . '</option>';
                }
                $html .= '</optgroup>';
            } else {
                $html .= '<option value="' . esc_attr((string) $waarde) . '"' . selected($gekozen, (string) $waarde, false) . '>' . esc_html($tekst) . '</option>';
            }
        }
        $html .= '</select>';
        if ($fout !== '') {
            $html .= '<p class="km-fout" id="' . esc_attr($id) . '-fout">' . esc_html($fout) . '</p>';
        }
        return $html . '</div>';
    }

    private static function bevestiging(string $token, bool $dubbel): string
    {
        $url = Plugin::url('mijn_klus', ['k' => $token]);
        $h = '<h1 class="km-paginatitel">Je werkbon is verstuurd</h1>';
        $h .= $dubbel ? Weergave::melding('Deze klus had je al verstuurd. Hij staat er één keer op.', 'goed') : '';
        $h .= '<p class="km-inleiding">Goedgekeurde klussers uit jouw buurt kunnen je klus nu oppakken. Wie dat doet, belt of appt je.</p>';
        $h .= '<div class="km-bon km-sleutel"><div class="km-bon-kop"><h2>Je persoonlijke link</h2></div>';
        $h .= '<p>Bewaar deze link. Je hebt hem nodig om je klus terug te vinden en te sluiten. We kunnen hem niet voor je opzoeken.</p>';
        $h .= '<label class="km-label" for="km-link">Persoonlijke link</label><input class="km-veld km-link" id="km-link" type="text" readonly value="' . esc_attr($url) . '">';
        $h .= '<p class="km-acties"><button class="km-knop" type="button" data-kopieer="km-link">Kopieer link</button> <a class="km-knop km-knop-rand" href="' . esc_url($url) . '">Naar mijn klus</a></p></div>';
        $klus = Plugin::kern()->aanvragen->voorKlant($token);
        $h .= $klus !== null ? self::nummerVraag($klus, $token) : '';
        return Weergave::pagina($h);
    }

    /** Eerst vragen, dan pas sluiten. @param array<string,mixed> $klus */
    private static function zekerSluiten(array $klus, string $token): string
    {
        return '<div class="km-bon km-bon-geel" id="km-zeker" tabindex="-1"><div class="km-bon-kop"><h2>Klus sluiten?</h2></div><ul><li>Klussers kunnen je klus niet meer oppakken.</li>'
            . ($klus['klussers'] === [] ? '' : '<li>Klussers die hem al hebben, kunnen je nog bellen.</li>') . '<li>Je kunt hem later weer openen.</li></ul>'
            . '<form method="post" action="' . esc_url(Plugin::url('mijn_klus')) . '">' . Weergave::verborgen('klus_sluiten', 'km_sluiten') . '<input type="hidden" name="k" value="' . esc_attr($token) . '"><input type="hidden" name="zeker" value="1"><div class="km-acties">' . Weergave::knop('Ja, sluit mijn klus')
            . '<a class="km-knop km-knop-rand" href="' . esc_url(Plugin::url('mijn_klus', ['k' => $token])) . '">Nee, terug</a></div></form></div><script>document.getElementById("km-zeker").focus();</script>';
    }

    public static function mijnKlus(): string
    {
        Beveiliging::privekoppen();
        $token = (string) wp_unslash($_REQUEST['k'] ?? '');
        $klus = $token !== '' ? Plugin::kern()->aanvragen->voorKlant($token) : null;
        if ($klus === null && Verloop::gevraagd()) {
            return Verloop::pagina();
        }
        if ($klus === null) {
            return Weergave::pagina('<h1 class="km-paginatitel">Klus niet gevonden</h1><p class="km-inleiding">Deze link klopt niet of is niet compleet. Kopieer de hele link uit je werkbon-bevestiging en probeer het opnieuw.</p>');
        }
        $h = '<h1 class="km-paginatitel">Jouw klus</h1>';
        if (self::$sluitMelding !== '') {
            $h .= Weergave::melding(self::$sluitMelding, self::$sluitSoort);
            $klus = Plugin::kern()->aanvragen->voorKlant($token) ?? $klus;
        }
        $open = $klus['status'] === 'open';
        $soort = WpCatalogus::naam((int) $klus['klustype_id'], WpCatalogus::KLUSTYPE);
        $h .= '<div class="km-bon"><div class="km-bon-kop"><h2>' . esc_html($soort) . '</h2><span>' . ($open ? 'Open' : 'Gesloten') . '</span></div>';
        if ($klus['geanonimiseerd_op'] ?? null) {
            $h .= '<p>De gegevens van deze klus zijn gewist.</p></div>';
            return Weergave::pagina($h);
        }
        $h .= '<dl class="km-gegevens">';
        $h .= '<dt>Plaats</dt><dd>' . esc_html(WpCatalogus::naam((int) $klus['plaats_id'], WpCatalogus::PLAATS)) . '</dd>';
        $h .= '<dt>Wanneer</dt><dd>' . esc_html(Weergave::moment((string) $klus['gewenst_moment'])) . '</dd>';
        $h .= '<dt>Omschrijving</dt><dd>' . nl2br(esc_html((string) $klus['omschrijving'])) . '</dd>';
        $h .= '<dt>Bellen</dt><dd>' . esc_html(Weergave::belmomenten((string) $klus['bel_momenten'])) . '</dd>';
        $h .= '<dt>Klussers</dt><dd>' . (int) $klus['opgepakt_aantal'] . ' van maximaal ' . (int) $klus['max_klussers'] . '</dd>';
        $h .= '<dt>Geplaatst op</dt><dd>' . esc_html(Weergave::datum((string) $klus['aangemaakt_op'])) . '</dd>';
        $h .= '<dt>Jouw gegevens</dt><dd>' . esc_html((string) $klus['naam']) . ', ' . esc_html(Telefoon::tekst($klus)) . ', ' . esc_html((string) $klus['adres']) . ', ' . esc_html((string) $klus['postcode']) . '</dd>';
        $h .= '</dl>' . (string) apply_filters('klusmaat_klus_details', '', $klus, 'klant', $token) . '</div>';
        $h .= Keuze::melding();
        if (!$open) {
            $b = (string) apply_filters('klusmaat_mijnklus_gesloten', '', $klus, $token);
            $h .= $b !== '' && Keuze::nogBezig($klus)
                ? '<details class="km-vast"' . (($_POST['km_actie'] ?? '') === 'beoordelen' ? ' open' : '') . '><summary>Is de klus klaar? Geef dan je beoordeling</summary>' . $b . '</details>' // phpcs:ignore WordPress.Security.NonceVerification
                : $b;
        }

        $h .= Keuze::blok($klus, $token) . Verloop::blok($klus, $token);
        $h .= self::nummerVraag($klus, $token);
        $h .= $open && self::$sluitZeker ? self::zekerSluiten($klus, $token) : '';
        $h .= '<h2 class="km-sectiekop km-klein">Wie heeft je klus opgepakt?</h2>';
        $klussers = $klus['klussers'];
        if ((int) $klus['gekozen_id'] > 0) {
            // Wie de klus doet, staat vooraan.
            usort($klussers, static fn (array $a, array $b): int => ((int) $b['user_id'] === (int) $klus['gekozen_id']) <=> ((int) $a['user_id'] === (int) $klus['gekozen_id']));
        }
        if ($klussers === []) {
            $h .= '<p>Nog niemand. Zodra een klusser je klus oppakt, staat hier zijn naam en belt of appt hij je.</p>';
        } else {
            $h .= '<ul class="km-lijst km-klusserkaarten">';
            foreach ($klussers as $r) {
                $u = get_userdata((int) $r['user_id']);
                // Volgorde: wie het is en hoe hij wordt beoordeeld, dan contact en kiezen, en daaronder de gegevens van het bedrijf.
                $h .= '<li><h3>' . esc_html($u ? $u->display_name : 'Klusser') . '</h3><p class="km-hulp-klein">Heeft je klus opgepakt, ' . esc_html(Weergave::kort((string) $r['aangemaakt_op'])) . '.' . Stand::voorKlant($r) . '</p>' . (string) apply_filters('klusmaat_klant_ziet_klusser', '', (int) $r['user_id'], $klus, $token) . '</li>';
            }
            $h .= '</ul>';
        }
        foreach ($klus['teruggegeven'] as $r) {
            $u = get_userdata((int) $r['user_id']);
            $h .= '<p>' . esc_html($u ? $u->display_name : 'Een klusser') . ' doet je klus toch niet en ziet je gegevens niet meer.' . ($open ? ' Er is weer een plek vrij.' : '') . '</p>';
        }
        $h .= $klussers === [] ? '' : Platform::wieDoetWat();
        if ($open && !self::$sluitZeker) {
            $h .= '<form method="post" action="' . esc_url(Plugin::url('mijn_klus')) . '" class="km-acties">' . Weergave::verborgen('klus_sluiten', 'km_sluiten')
                . '<input type="hidden" name="k" value="' . esc_attr($token) . '">' . '<button class="km-knop' . ($klussers === [] ? '' : ' km-knop-rand') . '" type="submit">Klus sluiten</button><p class="km-hulp-klein">' . ($klussers === [] ? 'Sluit je klus als je geen klusser meer nodig hebt.' : 'Doet geen van deze klussers je klus, en heb je niemand meer nodig? Sluit hem dan.') . '</p></form>';
        }
        return Weergave::pagina($h);
    }
}
