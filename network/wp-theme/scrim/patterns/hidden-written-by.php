<?php
/**
 * Title: Written by
 * Slug: scrim/hidden-written-by
 * Inserter: no
 *
 * @package    WordPress
 * @subpackage Scrim
 * @since      Scrim 1.0
 */

?>
<!-- wp:group {"className":"scrim-byline","style":{"spacing":{"blockGap":"0.3em","margin":{"bottom":"var:preset|spacing|50"}}},"textColor":"contrast-2","fontSize":"small","layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group scrim-byline has-contrast-2-color has-text-color has-small-font-size" style="margin-bottom:var(--wp--preset--spacing--50)">
	<!-- wp:paragraph -->
	<p><?php esc_html_e( 'Written by ', 'scrim' ); ?></p>
	<!-- /wp:paragraph -->
	<!-- wp:post-author-name {"isLink":true} /-->
	<!-- wp:paragraph -->
	<p><?php esc_html_e( 'in', 'scrim' ); ?></p>
	<!-- /wp:paragraph -->
	<!-- wp:post-terms {"term":"category"} /-->
</div>
<!-- /wp:group -->
