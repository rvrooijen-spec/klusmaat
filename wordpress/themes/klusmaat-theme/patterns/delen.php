<?php
/**
 * Title: Doorsturen
 * Slug: klusmaat/delen
 * Categories: klusmaat
 */
// Alleen tonen als de child-plugin Klusmaat Delen actief is.
if (!shortcode_exists('klusmaat_delen')) {
    return;
}
?>
<!-- wp:html -->
<section class="km-sectie"><div class="km-smal"><?php echo do_shortcode('[klusmaat_delen]'); ?></div></section>
<!-- /wp:html -->
