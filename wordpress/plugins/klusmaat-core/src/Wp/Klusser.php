<?php
declare(strict_types=1);

namespace Klusmaat\Core\Wp;

use Klusmaat\Core\Email;
use Klusmaat\Core\KlusmaatFout;
use Klusmaat\Core\Telefoon;

/** De kant van de klusser: aanmelden, inloggen en het dashboard met klussen en credits. */
final class Klusser
{
    private const META_PLAATSEN = 'klusmaat_plaatsen';
    private const META_SOORTEN = 'klusmaat_soorten';
    private const META_TELEFOON = 'klusmaat_telefoon';

    /** @var array<string,string> */
    private static array $fouten = [];
    /** @var array<string,mixed> */
    private static array $waarden = [];
    private static string $melding = '';
    private static string $meldingSoort = 'fout';
    /** Klus waarvoor de klusser eerst de kosten moet bevestigen, of 0. */
    private static int $bevestig = 0;

    public static function haken(): void
    {
        add_action('template_redirect', [self::class, 'verwerk'], 2);
    }

    public static function verwerk(): void
    {
        if (Plugin::isPagina('dashboard') && !is_user_logged_in()) {
            wp_safe_redirect(Plugin::url('inloggen'));
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $actie = (string) ($_POST['km_actie'] ?? '');
        match (true) {
            $actie === 'klusser_aanmelden' && Plugin::isPagina('klusser_worden') => self::aanmeldenVerwerken(),
            $actie === 'inloggen' && Plugin::isPagina('inloggen') => self::inloggenVerwerken(),
            $actie === 'oppakken' && Plugin::isPagina('dashboard') => self::oppakkenVerwerken(),
            default => null,
        };
    }

    // Aanmelden

    private static function aanmeldenVerwerken(): void
    {
        $post = wp_unslash($_POST);
        $w = [
            'naam' => trim((string) ($post['naam'] ?? '')),
            'email' => trim((string) ($post['email'] ?? '')),
            'telefoon' => Telefoon::normaal((string) ($post['telefoon'] ?? '')),
            'plaatsen' => array_values(array_unique(array_map('absint', (array) ($post['plaatsen'] ?? [])))),
            'soorten' => array_values(array_unique(array_map('absint', (array) ($post['soorten'] ?? [])))),
            'akkoord' => !empty($post['akkoord']),
        ] + Bedrijf::lees($post);
        [$antwoorden, $antwoordFouten] = Bedrijf::leesAntwoorden($post);
        $w += $antwoorden;
        $wachtwoord = (string) ($post['wachtwoord'] ?? '');
        self::$waarden = $w;
        if (!wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_aanmelden')) {
            self::$melding = 'Het formulier is verlopen. Je gegevens staan er nog; verstuur opnieuw.';
            return;
        }
        if (($spam = Beveiliging::controleer($post)) !== null) {
            self::$melding = $spam;
            return;
        }
        $f = [];
        $typefout = Email::fout($w['email']);
        if (mb_strlen($w['naam']) < 2 || mb_strlen($w['naam']) > 80) {
            $f['naam'] = 'Vul je naam in.';
        }
        if (!is_email($w['email'])) {
            $f['email'] = 'Vul een geldig e-mailadres in.';
        } elseif ($typefout !== '') {
            $f['email'] = $typefout;
        } elseif (email_exists($w['email'])) {
            $f['email'] = 'Met dit e-mailadres is al een account. Log in of gebruik een ander adres.';
        }
        if (!Telefoon::mobiel($w['telefoon'])) {
            $f['telefoon'] = 'Vul je 06-nummer in. Het begint met 06 en heeft 10 cijfers.';
        }
        if (mb_strlen($wachtwoord) < 12) {
            $f['wachtwoord'] = 'Kies een wachtwoord van minstens 12 tekens.';
        }
        $geldigePlaatsen = array_filter($w['plaatsen'], static fn (int $id): bool => (new WpCatalogus())->plaatsBestaat($id));
        $geldigeSoorten = array_filter($w['soorten'], static fn (int $id): bool => (new WpCatalogus())->klustypeBestaat($id));
        if ($geldigePlaatsen === []) {
            $f['plaatsen'] = 'Kies minstens één plaats waar je werkt.';
        }
        if ($geldigeSoorten === []) {
            $f['soorten'] = 'Kies minstens één soort klus die je doet.';
        }
        $f += Bedrijf::controleer($w) + $antwoordFouten;
        if (!$w['akkoord']) {
            $f['akkoord'] = 'Ga akkoord met de voorwaarden om je aan te melden.';
        }
        if ($f !== []) {
            self::$fouten = $f;
            self::$melding = 'Controleer de gemarkeerde velden.';
            return;
        }
        if (!Beveiliging::mag('klusser', 3)) {
            self::$melding = 'Er zijn al meerdere aanmeldingen vanaf dit apparaat gedaan. Probeer het over een uur opnieuw.';
            return;
        }
        $id = wp_insert_user([
            'user_login' => $w['email'], 'user_email' => $w['email'], 'user_pass' => $wachtwoord, 'display_name' => $w['naam'],
            'first_name' => $w['naam'], 'nickname' => $w['naam'], 'role' => Plugin::ROL_KLUSSER, 'show_admin_bar_front' => 'false',
        ]);
        if (is_wp_error($id)) {
            self::$melding = 'Aanmelden is niet gelukt. Probeer het later opnieuw.';
            return;
        }
        update_user_meta($id, self::META_PLAATSEN, array_values($geldigePlaatsen));
        update_user_meta($id, self::META_SOORTEN, array_values($geldigeSoorten));
        update_user_meta($id, self::META_TELEFOON, $w['telefoon']);
        Bedrijf::bewaar((int) $id, $w);
        Bedrijf::bewaarAntwoorden((int) $id, $w);
        try {
            Plugin::kern()->klussers->aanmelden((int) $id);
            do_action('klusmaat_klusser_aangemeld', (int) $id);
        } catch (\Throwable $e) {
            error_log('Klusmaat aanmelden: ' . $e->getMessage());
        }
        wp_set_current_user((int) $id);
        wp_set_auth_cookie((int) $id, true);
        wp_safe_redirect(Plugin::url('dashboard', ['welkom' => 1]));
        exit;
    }

    public static function aanmelden(): string
    {
        Beveiliging::privekoppen();
        if (is_user_logged_in()) {
            return Weergave::pagina('<h1 class="km-paginatitel">Je bent al ingelogd</h1><p><a class="km-knop" href="' . esc_url(Plugin::url('dashboard')) . '">Naar mijn klussen</a></p>');
        }
        $w = self::$waarden + ['naam' => '', 'email' => '', 'telefoon' => '', 'plaatsen' => [], 'soorten' => [], 'akkoord' => false];
        $f = self::$fouten;
        $plaatsen = [];
        foreach (WpCatalogus::plaatsen() as $p) {
            $plaatsen[$p->term_id] = $p->name;
        }
        $soorten = [];
        foreach (WpCatalogus::soorten() as $s) {
            $soorten[$s->term_id] = $s->name;
        }
        $h = '<h1 class="km-paginatitel">Aanmelden als klusser</h1><p class="km-inleiding">Meld je aan. Wij bekijken je aanmelding. Na goedkeuring zie je de klussen in jouw regio. Houd je KVK-nummer bij de hand.</p>';
        $h .= self::melding();
        $h .= '<form class="km-bon km-formulier-smal km-stapform" method="post" action="' . esc_url(Plugin::url('klusser_worden')) . '" novalidate>' . Weergave::verborgen('klusser_aanmelden', 'km_aanmelden') . Beveiliging::honeypotVeld() . Beveiliging::tijdVeld();
        $kop = static fn (int $n, string $t): string => '<div class="km-stapdeel" data-km-stap="' . $n . '"><div class="km-bon-kop"><h2>' . $t . '</h2><span>Stap ' . $n . ' van 3</span></div>';
        $knoppen = static fn (int $n): string => '<div class="km-acties km-stapknoppen">' . ($n < 3 ? '<button class="km-knop" type="button" data-km-verder>Volgende</button>' : Weergave::knop('Aanmelden')) . ($n > 1 ? '<button class="km-knop km-knop-rand" type="button" data-km-vorige>Vorige</button>' : '') . '</div></div>';
        $h .= $kop(1, 'Jij en je bedrijf');
        $h .= Weergave::veld('naam', 'Je voornaam en achternaam', (string) $w['naam'], $f, 'text', ['autocomplete' => 'name']);
        $h .= Bedrijf::velden($w, $f);
        $h .= Weergave::veld('email', 'E-mailadres (hiermee log je in)', (string) $w['email'], $f, 'email', ['autocomplete' => 'email', 'inputmode' => 'email']);
        $h .= Weergave::veld('telefoon', '06-nummer', (string) $w['telefoon'], $f, 'tel', ['autocomplete' => 'tel', 'inputmode' => 'tel', 'data-km-tel' => '1', 'required' => 'required'], 'Hierop kunnen klanten je bellen en appen als je hun klus oppakt.');
        $h .= Weergave::veld('wachtwoord', 'Wachtwoord', '', $f, 'password', ['autocomplete' => 'new-password'], 'Minstens 12 tekens.');
        $h .= $knoppen(1) . $kop(2, 'Je werk');
        $h .= Weergave::aanvinken('plaatsen', 'In welke plaatsen werk je?', $plaatsen, $w['plaatsen'], $f);
        $h .= Weergave::aanvinken('soorten', 'Welke klussen doe je?', $soorten, $w['soorten'], $f);
        $h .= $knoppen(2) . $kop(3, 'Voor klanten') . '<p class="km-hulp-klein">Klanten zien deze antwoorden als je hun klus oppakt, en op je profiel.</p>' . Bedrijf::vragen($w, $f);
        $fout = $f['akkoord'] ?? '';
        $h .= '<div class="km-veldgroep"><label class="km-optie"><input type="checkbox" name="akkoord" value="1"' . checked(!empty($w['akkoord']), true, false) . ($fout !== '' ? ' aria-invalid="true" aria-describedby="km-akkoord-fout"' : '') . '><span>Ik ga akkoord met de <a href="' . esc_url(Plugin::url('voorwaarden')) . '">voorwaarden</a> en de <a href="' . esc_url(Plugin::url('privacy')) . '">privacyverklaring</a>.</span></label>';
        $h .= $fout !== '' ? '<p class="km-fout" id="km-akkoord-fout">' . esc_html($fout) . '</p>' : '';
        $h .= '</div>' . $knoppen(3) . '</form>' . Weergave::nummerScript() . self::stappenScript();
        return Weergave::pagina($h);
    }

    /**
     * Drie stappen in plaats van één lang formulier.
     * Een foutregel verdwijnt tijdens het typen (input), niet pas bij het verlaten van het veld: dan verspringt de pagina onder je vinger en mist je tik.
     * Zonder JavaScript staat alles gewoon onder elkaar. De server controleert altijd alles nog eens.
     */
    private static function stappenScript(): string
    {
        $js = <<<'JS'
(function(){var f=document.querySelector('form.km-stapform');if(!f||!history.pushState)return;var d=[].slice.call(f.querySelectorAll('[data-km-stap]')),nu=0;
function fout(g,t){var p=g.querySelector('.km-fout');if(!t){if(p)p.remove();[].forEach.call(g.querySelectorAll('[aria-invalid]'),function(v){v.removeAttribute('aria-invalid');v.classList.remove('km-veld-fout')});return}if(!p){p=document.createElement('p');p.className='km-fout';var v=g.querySelector('input');p.id=(v.id||'km-'+v.name.replace(/\W/g,''))+'-fout';g.appendChild(p)}p.textContent=t;var w=g.querySelector('input');w.setAttribute('aria-invalid','true');w.setAttribute('aria-describedby',((w.getAttribute('aria-describedby')||'').replace(p.id,'')+' '+p.id).trim());if(w.type!=='checkbox'&&w.type!=='radio')w.classList.add('km-veld-fout')}
function groep(g){var v=g.querySelector('input');if(!v)return'';if(v.type==='checkbox'||v.type==='radio')return g.querySelector('input:checked')?'':v.name==='akkoord'?'Ga akkoord met de voorwaarden om je aan te melden.':v.type==='radio'?'Kies een antwoord.':'Kies er minstens één.';var w=v.value.trim();if(!w)return'Vul dit in.';if(v.name==='email'&&!/^\S+@\S+\.\S+$/.test(w))return'Vul een geldig e-mailadres in.';if(v.name==='telefoon'&&!/^06\d{8}$/.test(w))return'Vul je 06-nummer in. Het begint met 06 en heeft 10 cijfers.';if(v.name==='wachtwoord'&&w.length<12)return'Kies een wachtwoord van minstens 12 tekens.';if(v.name==='kvk'&&w.replace(/\D/g,'').length!==8)return'Vul je KVK-nummer in. Dat heeft 8 cijfers.';return''}
function kijk(n){var e=null;[].forEach.call(d[n].querySelectorAll('.km-veldgroep,fieldset.km-keuze'),function(g){var t=groep(g);fout(g,t);if(t&&!e)e=g.querySelector('input')});return e}
function naar(n,stil){nu=n;d.forEach(function(x,i){x.hidden=i!==n});if(!stil){var h=d[n].querySelector('h2');h.tabIndex=-1;h.focus({preventScroll:true});f.scrollIntoView({block:'start'})}}
var eerst=0;d.some(function(x,i){if(x.querySelector('.km-fout')){eerst=i;return true}});naar(eerst,true);
f.addEventListener('click',function(e){var b=e.target.closest('button');if(!b)return;if(b.hasAttribute('data-km-verder')){var v=kijk(nu);if(v){v.focus();return}history.pushState({kmstap:nu+1},'');naar(nu+1)}else if(b.hasAttribute('data-km-vorige')){if(history.state&&history.state.kmstap===nu)history.back();else naar(nu-1)}});
f.addEventListener('submit',function(e){for(var i=0;i<d.length;i++){var v=kijk(i);if(v){e.preventDefault();if(i!==nu)naar(i);v.focus();return}}});
f.addEventListener('keydown',function(e){if(e.key==='Enter'&&nu<2&&e.target.tagName==='INPUT'){e.preventDefault();d[nu].querySelector('[data-km-verder]').click()}});
f.addEventListener('input',function(e){var g=e.target.closest('.km-veldgroep,fieldset.km-keuze');if(g&&g.querySelector('.km-fout'))fout(g,groep(g))});
addEventListener('popstate',function(e){naar(e.state&&e.state.kmstap?e.state.kmstap:0)});
[].forEach.call(f.querySelectorAll('.km-opties-rij'),function(r){var v=[].slice.call(r.querySelectorAll('input[type=checkbox]'));if(v.length<5)return;var k=document.createElement('button');k.type='button';k.className='km-alles';var z=function(){k.textContent=v.every(function(x){return x.checked})?'Alles uit':'Alles aan'};z();r.parentNode.insertBefore(k,r);k.addEventListener('click',function(){var a=!v.every(function(x){return x.checked});v.forEach(function(x){x.checked=a});v[0].dispatchEvent(new Event('input',{bubbles:true}));z()});r.addEventListener('change',z)})})();
JS;
        add_action('wp_footer', static function () use ($js): void {
            echo '<script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- vaste tekst
        }, 30);
        return '';
    }

    // Inloggen

    private static function inloggenVerwerken(): void
    {
        $post = wp_unslash($_POST);
        self::$waarden = ['email' => trim((string) ($post['email'] ?? ''))];
        if (!wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_inloggen')) {
            self::$melding = 'Het formulier is verlopen. Probeer het opnieuw.';
            return;
        }
        if (!Beveiliging::mag('login', 10)) {
            self::$melding = 'Te veel pogingen. Probeer het over een uur opnieuw.';
            return;
        }
        $u = wp_signon(['user_login' => self::$waarden['email'], 'user_password' => (string) ($post['wachtwoord'] ?? ''), 'remember' => true], is_ssl());
        if (is_wp_error($u)) {
            self::$melding = 'Het e-mailadres of wachtwoord klopt niet.';
            return;
        }
        wp_safe_redirect(user_can($u, Plugin::BEHEER) ? admin_url('admin.php?page=klusmaat') : Plugin::url('dashboard'));
        exit;
    }

    public static function inloggen(): string
    {
        Beveiliging::privekoppen();
        if (is_user_logged_in()) {
            return Weergave::pagina('<h1 class="km-paginatitel">Je bent ingelogd</h1><p><a class="km-knop" href="' . esc_url(Plugin::url('dashboard')) . '">Naar mijn klussen</a></p>');
        }
        if (Wachtwoord::gevraagd()) {
            return Wachtwoord::pagina();
        }
        $h = '<h1 class="km-paginatitel">Inloggen</h1><p class="km-inleiding">Alleen voor klussers. Als klant hoef je je niet te registreren: je klus volg je met je persoonlijke link.</p>' . self::melding();
        $h .= '<form class="km-bon km-formulier-smal" method="post" action="' . esc_url(Plugin::url('inloggen')) . '" novalidate>' . Weergave::verborgen('inloggen', 'km_inloggen');
        $h .= '<div class="km-bon-kop"><h2>Inloggen</h2></div>';
        $h .= Weergave::veld('email', 'E-mailadres', (string) (self::$waarden['email'] ?? ''), [], 'email', ['autocomplete' => 'username', 'inputmode' => 'email']);
        $h .= Weergave::veld('wachtwoord', 'Wachtwoord', '', [], 'password', ['autocomplete' => 'current-password']);
        $h .= Weergave::knop('Inloggen') . '<p class="km-hulp-klein"><a href="' . esc_url(Plugin::url('inloggen', ['wachtwoord' => 'vergeten'])) . '">Wachtwoord vergeten?</a></p><p class="km-hulp-klein">Nog geen account? <a href="' . esc_url(Plugin::url('klusser_worden')) . '">Meld je aan als klusser</a>.</p></form>';
        return Weergave::pagina($h);
    }

    // Dashboard

    private static function oppakkenVerwerken(): void
    {
        $post = wp_unslash($_POST);
        $klusId = absint($post['klus_id'] ?? 0);
        if (!is_user_logged_in() || !wp_verify_nonce((string) ($post['km_nonce'] ?? ''), 'km_oppakken_' . $klusId)) {
            self::$melding = 'Het scherm was verlopen. Probeer het opnieuw.';
            return;
        }
        if (($belet = Bedrijf::belet(get_current_user_id())) !== '') {
            self::$melding = str_replace('kvk', 'KVK', $belet);
            return;
        }
        // Altijd eerst bevestigen, met erbij wat het kost. Pas daarna worden de gegevens van de klant zichtbaar.
        if (($post['akkoord'] ?? '') !== '1') {
            self::$bevestig = $klusId;
            return;
        }
        if (($pauze = Plugin::pauze(get_current_user_id())) !== '') {
            self::$melding = $pauze;
            return;
        }
        try {
            $r = Plugin::kern()->oppakken->uitvoeren($klusId, get_current_user_id());
            do_action('klusmaat_klus_opgepakt', $klusId, get_current_user_id(), $r);
            self::$meldingSoort = 'goed';
            self::$melding = 'Je hebt de klus opgepakt. De gegevens van de klant staan bij Mijn opgepakte klussen.' . ($r['kosten'] > 0 ? ' Je saldo is nu ' . $r['saldo'] . '.' : '');
        } catch (KlusmaatFout $f) {
            self::$meldingSoort = 'fout';
            self::$melding = $f->getMessage();
        }
    }

    public static function dashboard(): string
    {
        Beveiliging::privekoppen();
        if (!is_user_logged_in()) {
            return '';
        }
        $uid = get_current_user_id();
        $kern = Plugin::kern();
        $status = $kern->klussers->status($uid);
        if ($status === null) {
            return Weergave::pagina('<h1 class="km-paginatitel">Mijn klussen</h1><p>Dit account is geen klusseraccount. <a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Uitloggen</a></p>');
        }
        $h = '<h1 class="km-paginatitel">Mijn klussen</h1>' . self::melding();
        if (!empty($_GET['welkom'])) {
            $h .= Weergave::melding('Je aanmelding is ontvangen. We bekijken hem zo snel mogelijk.', 'goed');
        }
        if (($_GET['wachtwoord'] ?? '') === 'ok') {
            $h .= Weergave::melding('Je nieuwe wachtwoord is opgeslagen.', 'goed');
        }
        $uitloggen = '<p class="km-hulp-klein"><a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Uitloggen</a></p>';

        if ($status !== 'goedgekeurd') {
            $tekst = match ($status) {
                'nieuw' => ['Je aanmelding wordt bekeken', 'Zodra je bent goedgekeurd, zie je hier de klussen in jouw regio. Dat is nog niet gebeurd.'],
                'afgekeurd' => ['Je aanmelding is niet goedgekeurd', 'Je kunt geen klussen oppakken.' . (Besluit::van($uid) === null ? ' Vragen? Neem contact met ons op.' : '')],
                default => ['Je account is geblokkeerd', 'Je kunt geen klussen oppakken en je profiel staat niet op de site.' . (Besluit::van($uid) === null ? ' Neem contact met ons op voor meer informatie.' : '')],
            };
            return Weergave::pagina($h . '<div class="km-bon"><div class="km-bon-kop"><h2>' . esc_html($tekst[0]) . '</h2></div><p>' . esc_html($tekst[1]) . '</p></div>' . ($status === 'nieuw' ? Wijziging::blok($uid) . Bedrijf::blok($uid) : (($_GET['bezwaar'] ?? '') === 'ok' ? Weergave::melding('Je bezwaar is verstuurd.', 'goed') : '') . Besluit::voorKlusser($uid)) . $uitloggen);
        }

        $i = Instellingen::alle();
        $saldo = $kern->credits->saldo($uid);
        // Is oppakken gratis, dan is een saldo alleen maar verwarrend.
        $betaald = $i['credits_aan'] && (int) $i['kosten_per_klus'] > 0;
        $h .= $betaald
            ? '<div class="km-saldo"><span class="km-saldo-getal">' . (int) $saldo . '</span> <span>credits &middot; een klus oppakken kost ' . (int) $i['kosten_per_klus'] . '</span></div>'
            : '<p>Een klus oppakken is nu gratis.</p>';

        // Aanvullingen bovenaan, bijvoorbeeld een link naar het bedrijfsprofiel.
        $h .= (string) apply_filters('klusmaat_dashboard_boven', '', $uid);
        // Open klussen in de regio van deze klusser. Ze komen onder de klussen waar hij al mee bezig is.
        $plaatsIds = array_map('intval', (array) get_user_meta($uid, self::META_PLAATSEN, true));
        $pauze = Plugin::pauze($uid);
        $open = $pauze !== '' ? [] : $kern->aanvragen->lijstVoorKlusser($uid, $plaatsIds, WpCatalogus::typenVan($uid));
        $mijn = $kern->aanvragen->mijnKlussen($uid);
        $bezig = count(array_filter($mijn, static fn (array $k): bool => !Stand::afgerond($k)));
        $h .= '<nav class="km-springlijst" aria-label="Op deze pagina"><a href="#km-mijn">Opgepakt (' . $bezig . ')</a><a href="#km-open">Open klussen (' . count($open) . ')</a><a href="#km-gegevens">Gegevens</a><a href="#km-push-kop">Meldingen</a></nav>';
        $h .= '<h2 class="km-sectiekop km-klein" id="km-mijn">Mijn opgepakte klussen</h2>' . Stand::melding();
        $klaar = [];
        if ($mijn === []) {
            $h .= '<p>Je hebt nog geen klussen opgepakt.</p>';
        } else {
            $h .= '<ul class="km-klussen">';
            foreach ($mijn as $k) {
                if (Stand::afgerond($k)) {
                    $klaar[] = $k;
                    continue;
                }
                $h .= '<li class="km-klus" id="klus-' . (int) $k['id'] . '"><div class="km-klus-kop"><strong>' . esc_html(WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE)) . '</strong> in ' . esc_html(WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS)) . '</div>';
                $h .= '<p>' . nl2br(esc_html((string) $k['omschrijving'])) . '</p>';
                $h .= '<dl class="km-gegevens"><dt>Klant</dt><dd>' . esc_html((string) $k['naam']) . '</dd><dt>Telefoon</dt><dd>' . implode(' of ', array_map(static fn (string $n): string => '<a href="tel:+' . esc_attr(Telefoon::internationaal($n)) . '">' . esc_html($n) . '</a>', array_filter(Telefoon::van($k)))) . '</dd><dt>Bellen</dt><dd>' . esc_html(Weergave::belmomenten((string) $k['bel_momenten'])) . '</dd><dt>E-mail</dt><dd><a href="mailto:' . esc_attr((string) $k['email']) . '">' . esc_html((string) $k['email']) . '</a></dd><dt>Adres</dt><dd>' . esc_html((string) $k['adres']) . ', ' . esc_html((string) $k['postcode']) . '</dd><dt>Wanneer</dt><dd>' . esc_html(Weergave::moment((string) $k['gewenst_moment'])) . '</dd><dt>Opgepakt</dt><dd>' . esc_html(Weergave::kort((string) $k['opgepakt_op'])) . '</dd></dl>' . Contact::naarKlant($k) . (string) apply_filters('klusmaat_klus_details', '', $k, 'klusser', '') . Stand::formulier($k, $uid) . '</li>';
            }
            $h .= '</ul>' . (count($klaar) === count($mijn) ? '<p>Je bent nu nergens mee bezig.</p>' : '') . Stand::lijstAfgerond($klaar, $uid);
        }

        $h .= '<h2 class="km-sectiekop km-klein" id="km-open">Open klussen in jouw regio</h2>';
        if ($pauze !== '') {
            $h .= '<div class="km-bon"><p>' . esc_html($pauze) . '</p></div>';
        } elseif ($open === []) {
            $h .= '<p>Er staan nu geen open klussen voor jouw plaatsen en soorten. Kom later terug; nieuwe klussen verschijnen hier zodra ze binnenkomen.</p>';
        } else {
            $h .= '<ul class="km-klussen">';
            foreach ($open as $k) {
                $h .= self::klusRij($k, $uid, (int) $i['kosten_per_klus'], (bool) $i['credits_aan'], (int) $saldo);
            }
            $h .= '</ul>';
        }

        $boekingen = array_slice($kern->credits->overzicht($uid), 0, 15);
        if ($betaald && $boekingen !== []) {
            $h .= '<h2 class="km-sectiekop km-klein">Mijn credits</h2><div class="km-tabelrand"><table class="km-tabel"><thead><tr><th scope="col">Datum</th><th scope="col">Reden</th><th scope="col">Aantal</th><th scope="col">Saldo</th></tr></thead><tbody>';
            foreach ($boekingen as $b) {
                $h .= '<tr><td>' . esc_html(Weergave::datum((string) $b['aangemaakt_op'])) . '</td><td>' . esc_html(self::redenTekst((string) $b['reden'], (string) $b['toelichting'])) . '</td><td>' . esc_html(((int) $b['delta'] > 0 ? '+' : '') . (int) $b['delta']) . '</td><td>' . (int) $b['saldo_na'] . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        // Uitbreidingen (bijvoorbeeld mailvoorkeuren) mogen een blok toevoegen.
        $h .= (string) apply_filters('klusmaat_dashboard_blokken', '', $uid);
        return Weergave::pagina($h . $uitloggen);
    }

    /**
     * Controle voor het oppakken: wat het kost, wat het saldo wordt en wat je daarna ziet.
     * @param array<string,mixed> $k
     */
    private static function bevestigRij(array $k, int $kosten, int $saldo): string
    {
        $id = (int) $k['id'];
        $credits = $kosten . ($kosten === 1 ? ' credit' : ' credits');
        $kop = 'km-bevestig-' . $id;
        $h = '<li class="km-klus km-bevestig" id="' . esc_attr($kop) . '" tabindex="-1" aria-labelledby="' . esc_attr($kop) . '-kop"><div class="km-klus-kop"><strong id="' . esc_attr($kop) . '-kop">Klus oppakken?</strong></div>';
        $h .= '<p><strong>' . esc_html(WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE)) . '</strong> in ' . esc_html(WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS)) . '.</p>';
        $h .= $kosten < 1 ? '<ul>' : '<ul><li>Dit kost <strong>' . esc_html($credits) . '</strong>.</li>';
        $h .= $kosten < 1 ? '' : ($saldo >= $kosten
            ? '<li>Je saldo gaat van ' . $saldo . ' naar ' . ($saldo - $kosten) . '.</li>'
            : '<li>Je hebt ' . $saldo . ($saldo === 1 ? ' credit' : ' credits') . '. Dat is niet genoeg.</li>');
        $h .= '<li>Daarna zie je de naam, het telefoonnummer, het e-mailadres en het adres van de klant. Neem dan zelf contact op.</li><li>De klant ziet jouw naam, adres, e-mailadres en 06-nummer.</li>' . ($kosten < 1 ? '<li>Bedenk je je? Dan kun je de klus teruggeven zolang hij open staat.</li>' : '') . '</ul>';
        if ($saldo >= $kosten) {
            $h .= '<form method="post" action="' . esc_url(Plugin::url('dashboard')) . '">' . Weergave::verborgen('oppakken', 'km_oppakken_' . $id)
                . '<input type="hidden" name="klus_id" value="' . $id . '"><input type="hidden" name="akkoord" value="1">'
                . Weergave::knop($kosten < 1 ? 'Ja, ik pak hem op' : 'Ja, oppakken voor ' . $credits) . ' <a class="km-knop-rand" href="' . esc_url(Plugin::url('dashboard')) . '">Nee, terug</a></form>';
        } else {
            $h .= '<p><a class="km-knop-rand" href="' . esc_url(Plugin::url('dashboard')) . '">Terug</a></p>';
        }
        // Zet de focus op de controle, zodat ook een schermlezer hem meteen hoort.
        return $h . '<script>document.getElementById(' . wp_json_encode($kop) . ').focus();</script></li>';
    }

    /** @param array<string,mixed> $k */
    private static function klusRij(array $k, int $uid, int $kosten, bool $creditsAan, int $saldo = 0): string
    {
        $id = (int) $k['id'];
        if (self::$bevestig === $id) {
            return self::bevestigRij($k, $creditsAan ? $kosten : 0, $saldo);
        }
        $kostTekst = $creditsAan && $kosten > 0 ? 'Oppakken voor ' . $kosten . ($kosten === 1 ? ' credit' : ' credits') : 'Oppakken';
        $h = '<li class="km-klus"><div class="km-klus-kop"><strong>' . esc_html(WpCatalogus::naam((int) $k['klustype_id'], WpCatalogus::KLUSTYPE)) . '</strong> in ' . esc_html(WpCatalogus::naam((int) $k['plaats_id'], WpCatalogus::PLAATS)) . '</div>';
        $h .= '<p>' . nl2br(esc_html((string) $k['omschrijving'])) . '</p>';
        $h .= '<p class="km-hulp-klein">' . esc_html(Weergave::moment((string) $k['gewenst_moment'])) . '. Geplaatst: ' . esc_html(Weergave::kort((string) $k['aangemaakt_op'])) . '. Nog ' . (int) $k['plekken_vrij'] . ' van ' . (int) $k['max_klussers'] . ' plekken vrij.</p>' . (string) apply_filters('klusmaat_open_klus_details', '', $k);
        $h .= '<form method="post" action="' . esc_url(Plugin::url('dashboard')) . '">' . Weergave::verborgen('oppakken', 'km_oppakken_' . $id) . '<input type="hidden" name="klus_id" value="' . $id . '">' . Weergave::knop($kostTekst) . '</form></li>';
        return $h;
    }

    private static function redenTekst(string $reden, string $toelichting): string
    {
        $tekst = match ($reden) {
            'gratis_start' => 'Gratis credits bij goedkeuring',
            'oppakken' => 'Klus opgepakt',
            'terugbetaling' => 'Terugbetaling',
            'correctie' => 'Correctie',
            'aankoop' => 'Credits gekocht',
            default => $reden,
        };
        return $toelichting !== '' && $reden !== 'gratis_start' ? $tekst . ': ' . $toelichting : $tekst;
    }

    private static function melding(): string
    {
        return self::$melding !== '' ? Weergave::melding(self::$melding, self::$meldingSoort) : '';
    }
}
