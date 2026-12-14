<?php
/**
 * FILE: brand.php
 * PATH: network/wp-theme/scrim/inc/brand.php
 *
 * The brand, set in one place each (kratner/planning #110, theme 0.4.0):
 * - Colors: Appearance → Editor → Styles → Colors. "Accent" is the light-mode accent and
 *   "Accent (dark mode)" the dark-mode one, also used for the panels over videos. The video
 *   wall takes both from here, so the wall and the rest of the site always match.
 * - Name and logos: Scrim → Settings → Wall (the plugin), with the Site Logo as the fallback.
 *
 * Appearance → Customize → Brand (0.3.x) is gone; inc/upgrade.php moves its old values once.
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.3.0
 */

defined( 'ABSPATH' ) || exit;

/* The wall's accents are the palette's (priority 20: wins over a host plugin's defaults). */
add_filter(
	'scrim_wall_brand',
	function ( $brand ) {
		return array_merge(
			(array) $brand,
			array_filter(
				[
					'accent'      => scrim_palette_color( 'accent' ),
					'accent_dark' => scrim_palette_color( 'accent-dark' ),
				]
			)
		);
	},
	20
);
