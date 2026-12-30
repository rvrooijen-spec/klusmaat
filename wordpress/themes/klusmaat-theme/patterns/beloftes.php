<?php
/**
 * Title: De kleine letters, groot gedrukt
 * Slug: klusmaat/beloftes
 * Categories: klusmaat
 */
$km_max = function_exists('klusmaat_max_klussers') ? klusmaat_max_klussers() : 3;
$km_woord = function_exists('klusmaat_max_klussers_woord') ? klusmaat_max_klussers_woord() : 'drie';
$km_kies = function_exists('klusmaat_klant_mag_kiezen') ? klusmaat_klant_mag_kiezen() : 0;
?>
<!-- wp:group {"className":"km-sectie"} -->
<div class="wp-block-group km-sectie"><!-- wp:group {"className":"km-breed"} -->
<div class="wp-block-group km-breed"><!-- wp:html -->
<div class="km-beloftes-wrap">
  <h2 class="km-sectiekop">De kleine letters, groot gedrukt</h2>
  <div class="km-beloftes">
    <div class="km-belofte km-belofte-eerst"><h3>Alleen goedgekeurde klussers</h3><p>Elke klusser is een bedrijf. Voordat hij klussen ziet, zoeken we zijn KVK-nummer op en kijken we of zijn naam en adres kloppen. Zegt hij dat hij aan gasketels mag werken, dan zoeken we zijn certificaat op. <a href="#km-controle">Wat controleren we niet?</a></p></div>
    <div class="km-belofte"><h3>Alleen West-Brabant</h3><p>Roosendaal, Bergen op Zoom en plaatsen binnen ongeveer 10 kilometer.</p></div>
    <div class="km-belofte"><h3>Gratis voor jou</h3><p>Een klus plaatsen kost niets en je hoeft je niet te registreren.</p></div>
    <div class="km-belofte"><h3>Maximaal <?php echo esc_html($km_woord . ($km_max === 1 ? ' klusser' : ' klussers')); ?> per klus</h3><p>Zo word je niet door een hele straat gebeld.<?php echo $km_kies ? ' Wil je er meer, dan kies je dat zelf op de werkbon, tot ' . (int) $km_kies . '.' : ''; ?></p></div>
    <div class="km-belofte"><h3>Je gegevens blijven van jou</h3><p>Alleen een klusser die de klus oppakt, ziet je naam, telefoonnummer en adres.</p></div>
  </div>
</div>
<!-- /wp:html --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
