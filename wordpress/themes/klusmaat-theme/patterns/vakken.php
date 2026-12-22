<?php
/**
 * Title: Vakken met foto
 * Slug: klusmaat/vakken
 * Categories: klusmaat
 */
$km_vakken = [
    'schilderwerk' => ['Schilderwerk', 'Binnen, buiten, behang en plamuren'],
    'loodgieterswerk' => ['Loodgieterswerk', 'Lekkage, kraan, afvoer en sanitair'],
    'tuinwerk' => ['Tuinwerk', 'Snoeien, bestraten, gras en hagen'],
    'elektra' => ['Elektra', 'Stopcontacten, lampen en groepenkast'],
    'montage' => ['Montage', 'Meubels, kasten en keukens in elkaar'],
];
$km_tegels = '';
if (function_exists('klusmaat_foto')) {
    foreach ($km_vakken as $slug => [$naam, $hulp]) {
        $img = klusmaat_foto($slug, ['sizes' => '(min-width: 900px) 220px, 46vw']);
        if ($img === '') {
            continue;
        }
        $km_tegels .= '<a class="km-tegel" href="' . esc_url(add_query_arg('klus', $slug, home_url('/werkbon/'))) . '"><figure>' . $img
            . '</figure><span class="km-tegel-strook"><span class="km-tegel-naam">' . esc_html($naam) . '</span><span class="km-tegel-hulp">' . esc_html($hulp) . '</span></span></a>';
    }
}
if ($km_tegels !== '') : ?>
<!-- wp:group {"className":"km-sectie"} -->
<div class="wp-block-group km-sectie"><!-- wp:group {"className":"km-breed"} -->
<div class="wp-block-group km-breed"><!-- wp:heading {"className":"km-sectiekop"} -->
<h2 class="wp-block-heading km-sectiekop">Of kies een vak</h2>
<!-- /wp:heading -->

<!-- wp:html -->
<div class="km-tegels"><?php echo $km_tegels; ?></div>
<!-- /wp:html --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<?php endif; ?>
