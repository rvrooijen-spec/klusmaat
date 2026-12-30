<?php
/**
 * Title: Veelgestelde vragen
 * Slug: klusmaat/vragen
 * Categories: klusmaat
 */
$km_woord = function_exists('klusmaat_max_klussers_woord') ? klusmaat_max_klussers_woord() : 'drie';
$km_klusser_worden = esc_url(home_url('/klusser-worden/'));
// De dorpen uit de catalogus, zodat de vraag klopt als er een plaats bij komt.
$km_dorpen = ['Halsteren', 'Heerle', 'Hoogerheide', 'Lepelstraat', 'Moerstraten', 'Nispen', 'Ossendrecht', 'Wouw'];
if (class_exists(\Klusmaat\Core\Wp\WpCatalogus::class)) {
    $km_namen = array_map(static fn ($t): string => (string) $t->name, \Klusmaat\Core\Wp\WpCatalogus::plaatsen());
    $km_namen = array_values(array_diff($km_namen, ['Roosendaal', 'Bergen op Zoom']));
    if ($km_namen !== []) {
        $km_dorpen = $km_namen;
    }
}
$km_kies = function_exists('klusmaat_klant_mag_kiezen') ? klusmaat_klant_mag_kiezen() : 0;
$km_laatste = array_pop($km_dorpen);
$km_dorpen_tekst = $km_dorpen ? implode(', ', $km_dorpen) . ' en ' . $km_laatste : (string) $km_laatste;
?>
<!-- wp:group {"className":"km-sectie"} -->
<div class="wp-block-group km-sectie"><!-- wp:group {"className":"km-smal"} -->
<div class="wp-block-group km-smal"><!-- wp:heading {"className":"km-sectiekop"} -->
<h2 class="wp-block-heading km-sectiekop">Veelgestelde vragen</h2>
<!-- /wp:heading -->

<!-- wp:html -->
<div class="km-vragen">
  <details><summary>Kost het iets om een klus te plaatsen?</summary><p>Nee. Voor jou als klant is het gratis.</p></details>
  <details><summary>Moet ik me registreren?</summary><p>Nee. Na het invullen krijg je een persoonlijke link. Bewaar die: daarmee bekijk je je klus en kun je hem sluiten.</p></details>
  <details><summary>In welke plaatsen werkt Klusmaat?</summary><p>In Roosendaal en Bergen op Zoom, en in de dorpen tot ongeveer 10 kilometer eromheen: <?php echo esc_html($km_dorpen_tekst); ?>. Alleen in Nederland.</p></details>
  <details><summary>Wie ziet mijn gegevens?</summary><p>Alleen de klussers die jouw klus oppakken, en dat zijn er maximaal <?php echo esc_html($km_woord . ($km_kies ? ', tenzij je op de werkbon zelf meer kiest' : '')); ?>. Voordat een klusser je klus oppakt, ziet hij alleen je plaats, wat er moet gebeuren en wanneer. Je foto's en gegevens nog niet.</p></details>
  <details><summary>Hoe controleren jullie een klusser?</summary><p id="km-controle">Een klusser vult zijn bedrijf, KVK-nummer en adres in. Wij zoeken het nummer op bij de KVK en kijken of de gegevens kloppen. Zegt hij een CO-certificaat te hebben, dan zoeken we hem op in het register. Pas daarna ziet hij klussen.</p><p>Wat we niet doen: zijn werk vooraf bekijken of zijn verzekering controleren. Dat geeft een klusser zelf aan. Vraag er dus naar. Klanten geven na een klus een beoordeling. Is die te vaak laag, dan krijgt de klusser geen nieuwe klussen.</p></details>
  <details><summary>Zit ik ergens aan vast?</summary><p>Nee. Je spreekt de prijs en de planning zelf af met de klusser. Klusmaat voert geen klussen uit.</p></details>
  <details><summary>Ik ben zelf klusser. Kan ik meedoen?</summary><p>Ja, als je in de regio werkt. <a href="<?php echo $km_klusser_worden; ?>">Meld je aan als klusser</a>. Wij bekijken je aanmelding voordat je klussen ziet.</p></details>
</div>
<!-- /wp:html --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
