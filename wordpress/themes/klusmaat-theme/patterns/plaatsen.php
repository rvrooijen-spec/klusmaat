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
?>
<!-- wp:html -->
<section class="km-plaatsen">
<?php if ($km_beeld !== '') : ?>
  <figure class="km-straatband"><?php echo $km_beeld; ?></figure>
<?php endif; ?>
  <div class="km-breed km-plaatsstrook">
    <h2 class="km-sectiekop">Klussen in jouw plaats</h2>
    <ul class="km-plaatslijst">
<?php foreach (\Klusmaat\Lokaal\Gegevens::plaatsen() as $km_p) : ?>
      <li><a href="<?php echo esc_url(\Klusmaat\Lokaal\Pagina::url('klusser', $km_p['slug'])); ?>">Klusser in <?php echo esc_html($km_p['naam']); ?></a></li>
<?php endforeach; ?>
    </ul>
    <p class="km-vaklinks">Of zoek op vak:
<?php foreach (\Klusmaat\Lokaal\Gegevens::BEROEPEN as $km_b => $km_info) : ?>
      <a href="<?php echo esc_url(\Klusmaat\Lokaal\Pagina::url($km_b)); ?>"><?php echo esc_html($km_info[0]); ?></a>
<?php endforeach; ?>
    </p>
  </div>
</section>
<!-- /wp:html -->
