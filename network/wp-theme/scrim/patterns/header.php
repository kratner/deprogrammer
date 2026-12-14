<?php
/**
 * Title: Header
 * Slug: scrim/header
 * Categories: header
 * Block Types: core/template-part/header
 * Description: The video wall's top bar: logo, the page's section, the site menu and the light/dark toggle.
 *
 * 0.4.0 (kratner/planning #110): the same bar as the wall page, so every page looks like it.
 * The menu is edited in Appearance → Editor → Navigation and picked on the Site menu block
 * (block settings); with none picked, the previous theme's header menu, adopted at the switch.
 * The section ("/ Data") is where the page sits in that menu.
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
		<!-- wp:scrim/logo /-->
		<!-- wp:scrim/section /-->
		<!-- wp:scrim/site-menu /-->
		<!-- wp:scrim/theme-toggle /-->
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
