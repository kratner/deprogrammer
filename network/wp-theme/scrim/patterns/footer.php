<?php
/**
 * Title: Footer
 * Slug: scrim/footer
 * Categories: footer
 * Block Types: core/template-part/footer
 * Description: The footer: the site's logo and name, its links, and the "Made with Scrim" credit.
 *
 * The Navigation block picks the footer's links; the theme draws the whole footer in its place
 * (inc/chrome.php, "Header and footer slots"). With no menu: Privacy (and Support, when the Scrim
 * plugin has a support address).
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.1.0
 */

?>
<!-- wp:group {"align":"full","className":"scrim-footer","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull scrim-footer">
	<!-- wp:navigation {"className":"scrim-footer-slot","overlayMenu":"never"} /-->
</div>
<!-- /wp:group -->
