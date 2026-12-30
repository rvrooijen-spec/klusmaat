<?php
/**
 * Title: Zo gaat je bon rond
 * Slug: klusmaat/stappen
 * Categories: klusmaat
 */
$km_woord = function_exists('klusmaat_max_klussers_woord') ? klusmaat_max_klussers_woord() : 'drie';
$km_kies = function_exists('klusmaat_klant_mag_kiezen') ? klusmaat_klant_mag_kiezen() : 0;
?>
<!-- wp:group {"className":"km-sectie km-sectie-papier","anchor":"hoe-het-werkt"} -->
<div class="wp-block-group km-sectie km-sectie-papier" id="hoe-het-werkt"><!-- wp:group {"className":"km-breed"} -->
<div class="wp-block-group km-breed"><!-- wp:heading {"className":"km-sectiekop"} -->
<h2 class="wp-block-heading km-sectiekop">Zo gaat je bon rond</h2>
<!-- /wp:heading -->

<!-- wp:html -->
<div class="km-stappen">
  <div class="km-stap"><p class="km-cijfer">1</p><h3>Jij schrijft de klus op</h3><p>Twee korte stappen: eerst de klus, dan je gegevens. Je krijgt een persoonlijke link om je klus terug te vinden.</p></div>
  <div class="km-stap"><p class="km-cijfer">2</p><h3>Klussers uit de buurt pakken hem op</h3><p>Goedgekeurde klussers zien je klus, maar nog niet wie je bent. Maximaal <?php echo esc_html($km_woord); ?> pakken hem op<?php echo $km_kies ? ', of meer als jij dat kiest' : ''; ?>.</p></div>
  <div class="km-stap"><p class="km-cijfer">3</p><h3>Zij nemen contact met je op</h3><p>Wie de klus oppakt, ziet je naam, telefoon en adres en belt of appt je. Jij kiest met wie je verder gaat. De anderen krijgen vanzelf bericht.</p></div>
</div>
<!-- /wp:html --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
