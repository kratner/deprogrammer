<?php
/**
 * Title: Full-screen intro
 * Slug: scrim/intro-fullscreen
 * Categories: banner, featured
 * Keywords: hero, cover, intro, home, full screen, background
 * Viewport width: 1400
 * Description: A full-screen picture under the top bar with a headline, a line of text and two buttons. The picture is the page's featured image.
 *
 * FILE: intro-fullscreen.php
 * PATH: network/wp-theme/scrim/patterns/intro-fullscreen.php
 *
 * 0.4.2 (kratner/planning #110). Keith, 2026-12-14: "deprogrammer.org home page needs visuals,
 * maybe a full screen background image". WordPress's own Cover block, so everything is edited
 * in the page editor: the picture is the page's featured image (Page → Featured image), the
 * words and buttons are ordinary blocks. Use it on a page with the "Page No Title" template so
 * the intro meets the top bar. scrim.css sizes it to the screen below the bar.
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.4.2
 */

?>
<!-- wp:cover {"useFeaturedImage":true,"dimRatio":70,"customGradient":"linear-gradient(180deg,rgba(5,7,10,0.35) 0%,rgba(5,7,10,0.55) 55%,rgba(5,7,10,0.92) 100%)","minHeight":100,"minHeightUnit":"vh","contentPosition":"bottom left","isDark":true,"align":"full","className":"scrim-intro","layout":{"type":"constrained","contentSize":"1280px"}} -->
<div class="wp-block-cover alignfull is-dark has-custom-content-position is-position-bottom-left scrim-intro" style="min-height:100vh"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-70 has-background-dim has-background-gradient" style="background:linear-gradient(180deg,rgba(5,7,10,0.35) 0%,rgba(5,7,10,0.55) 55%,rgba(5,7,10,0.92) 100%)"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph {"className":"scrim-intro-kicker"} -->
<p class="scrim-intro-kicker"><?php esc_html_e( 'Your site', 'scrim' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"className":"scrim-intro-title"} -->
<h1 class="wp-block-heading scrim-intro-title"><?php esc_html_e( 'A headline that says what the site is for.', 'scrim' ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"scrim-intro-lede"} -->
<p class="scrim-intro-lede"><?php esc_html_e( 'One or two sentences that tell a visitor what they will find here and why it matters.', 'scrim' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"className":"scrim-intro-actions"} -->
<div class="wp-block-buttons scrim-intro-actions"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/network/"><?php esc_html_e( 'Watch the network', 'scrim' ); ?></a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="/data/"><?php esc_html_e( 'See the data', 'scrim' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div></div>
<!-- /wp:cover -->
