<?php
/**
 * Title: Zoeken op klusvraag
 * Slug: klusmaat/zoek
 * Categories: klusmaat
 * Inserter: true
 */

if (!shortcode_exists('klusmaat_zoek') || !class_exists(\Klusmaat\Hulp\Pagina::class)) {
    return;
}
$vaak = ['lekkage' => 'Lekkage', 'afvoer-ontstoppen' => 'Verstopte afvoer', 'storing-zoeken' => 'Geen stroom', 'binnen-schilderen' => 'Schilderen', 'snoeien-en-hagen' => 'Heg snoeien', 'planken-en-tv-ophangen' => 'Tv ophangen'];
?>
<!-- wp:html -->
<section class="km-zoekblok">
  <?php echo do_shortcode('[klusmaat_zoek]'); ?>
  <ul>
    <?php foreach ($vaak as $slug => $naam) : ?>
      <li><a href="<?php echo esc_url(\Klusmaat\Hulp\Pagina::url($slug)); ?>"><?php echo esc_html($naam); ?></a></li>
    <?php endforeach; ?>
    <li><a href="<?php echo esc_url(\Klusmaat\Hulp\Pagina::url()); ?>">Alle klusvragen</a></li>
  </ul>
</section>
<!-- /wp:html -->
