<?php
/**
 * Title: Hero met werkbon
 * Slug: klusmaat/hero
 * Categories: klusmaat
 */

// Plaatsen uit de catalogus van de kernplugin: Roosendaal en Bergen op Zoom eerst, daarna de dorpen op naam.
$km_plaatsen = [];
if (class_exists(\Klusmaat\Core\Wp\WpCatalogus::class)) {
    foreach (\Klusmaat\Core\Wp\WpCatalogus::plaatsen() as $km_t) {
        $km_plaatsen[(int) $km_t->term_id] = ['slug' => (string) $km_t->slug, 'naam' => (string) $km_t->name];
    }
    $km_eerst = ['roosendaal' => 0, 'bergen-op-zoom' => 1];
    uasort($km_plaatsen, static fn (array $a, array $b): int => [$km_eerst[$a['slug']] ?? 9, $a['naam']] <=> [$km_eerst[$b['slug']] ?? 9, $b['naam']]);
}
$km_opties = '';
foreach ($km_plaatsen as $km_id => $km_p) {
    $km_opties .= '<option value="' . (int) $km_id . '">' . esc_html($km_p['naam']) . '</option>';
}
// Geen plaats vooraf kiezen: wie doorklikt zonder te kijken, plaatst zijn klus anders in de verkeerde plaats.
$km_opties = '<option value="">Kies je plaats</option>' . $km_opties;

$km_werkbon = home_url('/werkbon/');
$km_rijen = '';
foreach ([
    'schilderwerk' => ['Schilderwerk', 'Binnen, buiten, behang en plamuren'],
    'loodgieterswerk' => ['Loodgieterswerk', 'Lekkage, kraan, afvoer en sanitair'],
    'tuinwerk' => ['Tuinwerk', 'Snoeien, bestraten, gras en hagen'],
    'elektra' => ['Elektra', 'Stopcontacten, lampen en groepenkast'],
    'montage' => ['Montage', 'Meubels, kasten en keukens in elkaar'],
] as $km_slug => [$km_naam, $km_hulp]) {
    $km_rijen .= '<a class="km-rij" href="' . esc_url(add_query_arg('klus', $km_slug, $km_werkbon)) . '"><span class="km-rij-tekst"><span class="km-rij-naam">'
        . esc_html($km_naam) . '</span><span class="km-rij-hulp">' . esc_html($km_hulp) . '</span></span><span class="km-pijl" aria-hidden="true">&rsaquo;</span></a>';
}

// De gekozen plaats gaat mee naar de werkbon. Zonder JavaScript vraagt de werkbon zelf om de plaats.
$km_bon = '<div class="km-stapel"><div class="km-bon">'
    . '<div class="km-bon-kop"><h2>Werkbon</h2><span>Doorslag voor jou en de klusser</span></div>'
    . '<div><label class="km-label" for="km-plaats">Plaats van de klus</label><select id="km-plaats" data-km-plaats>' . $km_opties . '</select></div>'
    . '<div class="km-rijen"><h3 class="km-rijen-kop">Wat moet er gebeuren?</h3>' . $km_rijen
    . '<a class="km-rij-balk" href="' . esc_url($km_werkbon) . '"><span>Een andere klus</span><span aria-hidden="true">&rsaquo;</span></a></div>'
    . '</div></div>'
    . '<script>(function(){var s=document.querySelector("[data-km-plaats]");if(!s){return}var b=s.closest(".km-bon");'
    . 'function zet(){b.querySelectorAll("a.km-rij,a.km-rij-balk").forEach(function(a){var u=new URL(a.href);if(s.value){u.searchParams.set("plaats",s.value)}else{u.searchParams.delete("plaats")}a.href=u.toString()})}'
    . 's.addEventListener("change",zet);zet()})();</script>';

$km_max = function_exists('klusmaat_max_klussers_woord') ? klusmaat_max_klussers_woord() : 'drie';
$km_inleiding = 'Zet je klus op de werkbon. Maximaal ' . $km_max . ' goedgekeurde klussers uit Roosendaal, Bergen op Zoom en omgeving bellen of appen je.';
$km_foto = function_exists('klusmaat_foto') ? klusmaat_foto('hero', ['eerst' => true, 'sizes' => '100vw', 'klasse' => 'km-hero-img']) : '';
if ($km_foto !== '') : ?>
<!-- wp:html -->
<section class="km-hero-foto">
  <div class="km-hero-kop">
    <h1>Vind een klusser in de buurt.</h1>
    <p class="km-inleiding"><?php echo esc_html($km_inleiding); ?></p>
  </div>
  <figure class="km-hero-beeld"><?php echo $km_foto; ?></figure>
  <div class="km-hero-onder">
    <?php echo $km_bon; ?>
    <div class="km-hero-hulp"><p class="km-hulp">Gratis voor jou. Je hoeft je niet te registreren.</p><p class="km-hulp">Je krijgt een persoonlijke link om je klus terug te vinden.</p><p class="km-hulp"><a href="#hoe-het-werkt">Zo gaat je bon rond</a></p></div>
  </div>
</section>
<!-- /wp:html -->
<?php else : ?>
<!-- wp:group {"className":"km-hero"} -->
<div class="wp-block-group km-hero"><!-- wp:group {"className":"km-hero-tekst"} -->
<div class="wp-block-group km-hero-tekst"><!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">Vind een klusser in de buurt.</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"km-inleiding"} -->
<p class="km-inleiding"><?php echo esc_html($km_inleiding); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"className":"km-hulp"} -->
<p class="km-hulp">Gratis voor jou. Je hoeft je niet te registreren.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:html -->
<?php echo $km_bon; ?>
<!-- /wp:html --></div>
<!-- /wp:group -->
<?php endif; ?>
