<?php
/**
 * Title: Klussen in jouw plaats
 * Slug: klusmaat/plaatsen
 * Categories: klusmaat
 */
// Links naar de plaatspagina's van de child-plugin Klusmaat Lokaal. Zonder die plugin is er niets om naar te linken.
if (!class_exists(\Klusmaat\Lokaal\Pagina::class)) {
    return;
}
$km_beeld = function_exists('klusmaat_foto') ? klusmaat_foto('straat', ['sizes' => '100vw']) : '';
// Roosendaal en Bergen op Zoom zijn de hoofdplaatsen: groot, met elk vak. De dorpen staan eronder.
$km_hoofd = (array) apply_filters('klusmaat_hoofdplaatsen', ['roosendaal', 'bergen-op-zoom']);
$km_groot = [];
$km_dorpen = [];
foreach (\Klusmaat\Lokaal\Gegevens::plaatsen() as $km_p) {
    $km_i = array_search($km_p['slug'], $km_hoofd, true);
    if ($km_i !== false) {
        $km_groot[$km_i] = $km_p;
    } else {
        $km_dorpen[] = $km_p;
    }
}
ksort($km_groot);
?>
<!-- wp:html -->
<section class="km-plaatsen">
<?php if ($km_beeld !== '') : ?>
  <figure class="km-straatband"><?php echo $km_beeld; ?></figure>
<?php endif; ?>
  <div class="km-breed km-plaatsstrook">
    <h2 class="km-sectiekop">Klussen in jouw plaats</h2>
<?php foreach ($km_groot as $km_p) : ?>
    <div class="km-hoofdplaats">
      <h3><a href="<?php echo esc_url(\Klusmaat\Lokaal\Pagina::url('klusser', $km_p['slug'])); ?>">Klusser in <?php echo esc_html($km_p['naam']); ?></a></h3>
      <p class="km-vaklinks">
<?php foreach (\Klusmaat\Lokaal\Gegevens::BEROEPEN as $km_b => $km_info) : if ($km_b === 'klusser') { continue; } ?>
        <a href="<?php echo esc_url(\Klusmaat\Lokaal\Pagina::url($km_b, $km_p['slug'])); ?>"><?php echo esc_html($km_info[0]); ?></a>
<?php endforeach; ?>
      </p>
    </div>
<?php endforeach; ?>
<?php if ($km_dorpen !== []) : ?>
    <p class="km-dorpen">Ook in de dorpen eromheen:
<?php foreach ($km_dorpen as $km_i => $km_p) : ?>
      <a href="<?php echo esc_url(\Klusmaat\Lokaal\Pagina::url('klusser', $km_p['slug'])); ?>"><?php echo esc_html($km_p['naam']); ?></a><?php echo $km_i < count($km_dorpen) - 1 ? ',' : '.'; ?>
<?php endforeach; ?>
    </p>
<?php endif; ?>
    <p class="km-vaklinks">Of zoek op vak:
<?php foreach (\Klusmaat\Lokaal\Gegevens::BEROEPEN as $km_b => $km_info) : ?>
      <a href="<?php echo esc_url(\Klusmaat\Lokaal\Pagina::url($km_b)); ?>"><?php echo esc_html($km_info[0]); ?></a>
<?php endforeach; ?>
    </p>
  </div>
</section>
<!-- /wp:html -->
