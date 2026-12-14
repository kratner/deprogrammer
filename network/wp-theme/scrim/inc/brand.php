<?php
/**
 * FILE: brand.php
 * PATH: network/wp-theme/scrim/inc/brand.php
 *
 * Brand settings (kratner/planning #98, theme 0.3.0): Appearance → Customize → Brand.
 * Keith, 2026-12-12: "the theme would need customization options … brand with deprogrammer
 * logo and color scheme. We would match its current appearance."
 *
 * - Name: what the video wall calls itself in text and emails ("Deprogramming").
 * - Accent colors: one for light mode, one for dark mode and the overlays on video. The
 *   defaults are the Deprogrammer greens the wall already uses, so nothing changes until
 *   they are edited.
 * - Logo: light wordmark, dark wordmark and a small round mark for phones. These are the
 *   video wall's top-bar logo; the theme's own header keeps the Site Logo block.
 *
 * Handed to the Scrim plugin through its scrim_wall_* filters at priority 20, so a value set
 * here wins over a host plugin's defaults (channel-network supplies Deprogrammer's); an
 * empty value leaves them alone.
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.3.0
 */

defined( 'ABSPATH' ) || exit;

const SCRIM_BRAND_ACCENT      = '#046937';
const SCRIM_BRAND_ACCENT_DARK = '#4db748';

/** A brand theme mod, with the defaults above. */
function scrim_brand( $key ) {
	$defaults = [
		'name'        => '',
		'accent'      => SCRIM_BRAND_ACCENT,
		'accent_dark' => SCRIM_BRAND_ACCENT_DARK,
		'logo'        => 0,
		'logo_dark'   => 0,
		'logo_mark'   => 0,
	];
	return get_theme_mod( 'scrim_brand_' . $key, $defaults[ $key ] ?? '' );
}

add_action(
	'customize_register',
	function ( $wp_customize ) {
		$wp_customize->add_section(
			'scrim_brand',
			[
				'title'       => __( 'Brand', 'scrim' ),
				'description' => __( 'The name, colors and logo of your video wall page. Leave a field empty to keep the default.', 'scrim' ),
				'priority'    => 25,
			]
		);

		$wp_customize->add_setting( 'scrim_brand_name', [ 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ] );
		$wp_customize->add_control(
			'scrim_brand_name',
			[
				'section'     => 'scrim_brand',
				'label'       => __( 'Name', 'scrim' ),
				'description' => __( 'What the video wall calls itself, as in "Sign in to …". Empty: the site title.', 'scrim' ),
				'type'        => 'text',
			]
		);

		foreach (
			[
				'accent'      => [ SCRIM_BRAND_ACCENT, __( 'Accent color (light mode)', 'scrim' ), __( 'Buttons, links and highlights on a light page.', 'scrim' ) ],
				'accent_dark' => [ SCRIM_BRAND_ACCENT_DARK, __( 'Accent color (dark mode and overlays)', 'scrim' ), __( 'Used on a dark page and on the panes over videos. Pick a brighter shade of the same color.', 'scrim' ) ],
			] as $key => [ $default, $label, $desc ]
		) {
			$wp_customize->add_setting( 'scrim_brand_' . $key, [ 'default' => $default, 'sanitize_callback' => 'sanitize_hex_color' ] );
			$wp_customize->add_control(
				new WP_Customize_Color_Control(
					$wp_customize,
					'scrim_brand_' . $key,
					[ 'section' => 'scrim_brand', 'label' => $label, 'description' => $desc ]
				)
			);
		}

		foreach (
			[
				'logo'      => [ __( 'Logo', 'scrim' ), __( 'The wordmark in the video wall\'s top bar, about 137 × 34. Empty: the name, as text.', 'scrim' ) ],
				'logo_dark' => [ __( 'Logo for dark mode', 'scrim' ), __( 'A light-colored version for dark pages. Empty: the logo above.', 'scrim' ) ],
				'logo_mark' => [ __( 'Small logo for phones', 'scrim' ), __( 'A square or round mark, about 34 × 34. Empty: the logo above.', 'scrim' ) ],
			] as $key => [ $label, $desc ]
		) {
			$wp_customize->add_setting( 'scrim_brand_' . $key, [ 'default' => 0, 'sanitize_callback' => 'absint' ] );
			$wp_customize->add_control(
				new WP_Customize_Media_Control(
					$wp_customize,
					'scrim_brand_' . $key,
					[ 'section' => 'scrim_brand', 'label' => $label, 'description' => $desc, 'mime_type' => 'image' ]
				)
			);
		}
	}
);

add_filter(
	'scrim_wall_name',
	function ( $name ) {
		$mine = trim( (string) scrim_brand( 'name' ) );
		return '' !== $mine ? $mine : $name;
	},
	20
);

add_filter(
	'scrim_wall_brand',
	function ( $brand ) {
		return array_merge(
			(array) $brand,
			array_filter(
				[
					'accent'      => sanitize_hex_color( (string) scrim_brand( 'accent' ) ),
					'accent_dark' => sanitize_hex_color( (string) scrim_brand( 'accent_dark' ) ),
				]
			)
		);
	},
	20
);

add_filter(
	'scrim_wall_logo',
	function ( $logo ) {
		// SVG logos (0.3.1): WordPress keeps no image sizes for them, so use the file's own URL.
		$url = static fn( $id ) => $id ? (string) ( wp_get_attachment_image_url( (int) $id, 'full' ) ?: ( 'image/svg+xml' === get_post_mime_type( (int) $id ) ? wp_get_attachment_url( (int) $id ) : '' ) ) : '';
		$lite = $url( scrim_brand( 'logo' ) );
		if ( '' === $lite ) {
			return $logo; // keep the host's logo, or none
		}
		return [
			'light' => $lite,
			'dark'  => $url( scrim_brand( 'logo_dark' ) ) ?: $lite,
			'mark'  => $url( scrim_brand( 'logo_mark' ) ) ?: $lite,
		];
	},
	20
);
