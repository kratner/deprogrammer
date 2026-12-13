<?php
/**
 * Title: Footer
 * Slug: scrim/footer
 * Categories: footer
 * Block Types: core/template-part/footer
 * Description: Footer with the logo and the "Made with Scrim" credit (Settings can turn the credit off).
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.1.0
 */

?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|50"}}},"backgroundColor":"base","layout":{"type":"constrained"}} -->
<div class="wp-block-group has-base-background-color has-background" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--50)">
	<!-- wp:group {"align":"wide","layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"bottom"}} -->
	<div class="wp-block-group alignwide">
		<!-- wp:site-logo {"width":280} /-->

		<!-- wp:paragraph {"className":"scrim-credit","fontSize":"small","textColor":"accent-4"} -->
		<p class="scrim-credit has-accent-4-color has-text-color has-small-font-size"><?php
		printf(
			/* translators: 1: "Scrim" linked, 2: "Four Ounces" linked. */
			esc_html__( 'Made with %1$s · A %2$s project', 'scrim' ),
			'<a href="https://fourounces.live/" rel="nofollow">Scrim</a>',
			'<a href="https://fourounces.live/" rel="nofollow">Four Ounces</a>'
		);
		?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
