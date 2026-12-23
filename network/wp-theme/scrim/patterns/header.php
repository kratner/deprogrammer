<?php
/**
 * Title: Header
 * Slug: scrim/header
 * Categories: header
 * Block Types: core/template-part/header
 * Description: The top bar: logo, the page's section, the site menu and the light/dark toggle.
 *
 * Core blocks with slot classes, drawn by the theme as one bar (inc/chrome.php, "Header and
 * footer slots"). Pick the menu on the Navigation block. The section ("/ Data") is where the
 * page sits in that menu. The toggle shows once assets/js/scrim.js runs.
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.1.0
 */

?>
<!-- wp:group {"align":"full","className":"scrim-top","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull scrim-top">
	<!-- wp:group {"className":"scrim-top-row","layout":{"type":"default"}} -->
	<div class="wp-block-group scrim-top-row">
		<!-- wp:site-logo {"width":137,"className":"scrim-logo-slot"} /-->
		<!-- wp:paragraph {"className":"scrim-section-slot"} -->
		<p class="scrim-section-slot"><?php esc_html_e( 'Section', 'scrim' ); ?></p>
		<!-- /wp:paragraph -->
		<!-- wp:navigation {"className":"scrim-menu-slot","overlayMenu":"never"} /-->
		<!-- wp:html -->
		<button type="button" class="wp-block-scrim-theme-toggle scrim-theme" aria-label="<?php echo esc_attr__( 'Switch between light and dark mode', 'scrim' ); ?>" hidden><svg class="scrim-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg><svg class="scrim-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg></button>
		<!-- /wp:html -->
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
