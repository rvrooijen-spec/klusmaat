<?php
/**
 * Title: Klussen van het seizoen
 * Slug: klusmaat/seizoen
 * Categories: klusmaat
 */
$km_seizoenen = [
    'winter' => [
        ['verwarming', 'Verwarming die niet warm wordt', 'Radiator koud of ketel die tikt'],
        ['lekkage', 'Lekkage', 'Druppels bij een leiding, kraan of dak'],
        ['storing-zoeken', 'Stroom valt uit', 'Aardlek die steeds omgaat'],
        ['binnen-schilderen', 'Binnen schilderen', 'Nu het buiten te koud is'],
    ],
    'lente' => [
        ['buiten-schilderen', 'Kozijnen en deuren', 'Buiten schilderen als het droog is'],
        ['gras-en-onderhoud', 'Tuin weer op gang', 'Gras, onkruid en borders'],
        ['bestraten', 'Terras en pad', 'Verzakte tegels opnieuw leggen'],
        ['schutting-en-tuinhuis', 'Schutting', 'Scheef gewaaid in de winter'],
    ],
    'zomer' => [
        ['snoeien-en-hagen', 'Hagen snoeien', 'Strak voor en na de vakantie'],
        ['buiten-schilderen', 'Buitenschilderwerk', 'Houtwerk bijwerken'],
        ['schutting-en-tuinhuis', 'Tuinhuis of schutting', 'Plaatsen of repareren'],
        ['planken-en-tv-ophangen', 'Ophangen en monteren', 'Planken, kasten en tv'],
    ],
    'herfst' => [
        ['afvoer-ontstoppen', 'Afvoer en goot', 'Blad en verstoppingen weghalen'],
        ['verwarming', 'Verwarming nakijken', 'Voor de eerste koude week'],
        ['lampen-en-stopcontacten', 'Licht binnen en buiten', 'De dagen worden korter'],
        ['snoeien-en-hagen', 'Laatste snoeibeurt', 'Tuin klaar voor de winter'],
    ],
];
$km_maand = (int) current_time('n');
$km_nu = [12 => 'winter', 1 => 'winter', 2 => 'winter', 3 => 'lente', 4 => 'lente', 5 => 'lente', 6 => 'zomer', 7 => 'zomer', 8 => 'zomer'][$km_maand] ?? 'herfst';
$km_beeld = function_exists('klusmaat_foto') ? klusmaat_foto('gereedschap', ['sizes' => '(min-width: 900px) 560px, 100vw']) : '';
?>
<!-- wp:html -->
<section class="km-sectie km-seizoen"><div class="km-breed km-duo">
  <div>
    <h2 class="km-sectiekop">Nu in de <?php echo esc_html($km_nu); ?></h2>
    <ul class="km-klusrijen">
<?php foreach ($km_seizoenen[$km_nu] as [$km_slug, $km_naam, $km_hulp]) : ?>
      <li><a href="<?php echo esc_url(home_url('/werkbon/?klus=' . $km_slug)); ?>"><span class="km-rij-naam"><?php echo esc_html($km_naam); ?></span><span class="km-rij-hulp"><?php echo esc_html($km_hulp); ?></span></a></li>
<?php endforeach; ?>
    </ul>
  </div>
<?php if ($km_beeld !== '') : ?>
  <figure class="km-duo-beeld"><?php echo $km_beeld; ?></figure>
<?php endif; ?>
</div></section>
<!-- /wp:html -->
