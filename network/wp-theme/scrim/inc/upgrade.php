<?php
/**
 * FILE: upgrade.php
 * PATH: network/wp-theme/scrim/inc/upgrade.php
 *
 * One-time steps when the theme updates.
 *
 * 0.4.0 (kratner/planning #110): the site's saved styles (Appearance → Editor → Styles) hold a
 * full copy of the style preset picked before, and that copy wins over the theme. A site that
 * picked the old Deprogrammer preset (Platypi and Ysabeau fonts, olive accent) would keep the old
 * look. When the saved styles are recognisably that old preset, they're kept in the option
 * scrim_styles_before_040 and replaced by the new Deprogrammer preset. Saved styles that don't
 * look like it are left alone.
 *
 * Undo: put the option's value back as the content of the site's wp_global_styles post.
 *
 * Brand (also 0.4.0, #110): Appearance → Customize → Brand is gone; the brand now lives in one
 * place each. Accent colors → the Site Editor palette (Accent, Accent (dark mode)); name and the
 * three logos → Scrim → Settings → Wall. Old values are copied there once (only ones that differ
 * from the defaults), then the old theme mods are kept in the option scrim_brand_before_040
 * and removed. Name and logos wait until the Scrim plugin is active.
 * Undo: set_theme_mod() each key of that option back; clear the copied fields.
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.4.0
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		if ( version_compare( (string) get_option( 'scrim_theme_upgraded', '0' ), '0.4.0', '>=' ) ) {
			return;
		}
		scrim_upgrade_040();
		update_option( 'scrim_theme_upgraded', '0.4.0' );
	},
	20
);

add_action(
	'init',
	function () {
		if ( get_option( 'scrim_brand_moved' ) ) {
			return;
		}
		if ( scrim_move_brand() ) {
			update_option( 'scrim_brand_moved', '0.4.0' );
		}
	},
	21
);

/** Copy the old Customize → Brand values to their new homes. True when finished. */
function scrim_move_brand() {
	$keys = [ 'name', 'accent', 'accent_dark', 'logo', 'logo_dark', 'logo_mark' ];
	$old  = [];
	foreach ( $keys as $k ) {
		$v = get_theme_mod( 'scrim_brand_' . $k, null );
		if ( null !== $v && '' !== $v && 0 !== $v && '0' !== $v ) {
			$old[ $k ] = $v;
		}
	}
	if ( ! $old ) {
		return true;
	}
	$needs_plugin = array_intersect( array_keys( $old ), [ 'name', 'logo', 'logo_dark', 'logo_mark' ] );
	if ( $needs_plugin && ! class_exists( 'CN_Settings' ) ) {
		return false; // try again once the plugin is active
	}

	// Accents → the palette, only when they differ from the defaults the palette already has.
	$accents = [];
	foreach ( [ 'accent' => [ 'accent', '#046937' ], 'accent_dark' => [ 'accent-dark', '#4db748' ] ] as $k => [ $slug, $default ] ) {
		$hex = isset( $old[ $k ] ) ? sanitize_hex_color( (string) $old[ $k ] ) : '';
		if ( $hex && strtolower( $hex ) !== $default ) {
			$accents[ $slug ] = strtolower( $hex );
		}
	}
	if ( $accents ) {
		scrim_set_palette_colors( $accents );
	}

	if ( $needs_plugin ) {
		$s = get_option( CN_Settings::OPTION, [] );
		$s = is_array( $s ) ? $s : [];
		if ( isset( $old['name'] ) && '' === trim( (string) ( $s['wall_name'] ?? '' ) ) ) {
			$s['wall_name'] = sanitize_text_field( (string) $old['name'] );
		}
		foreach ( [ 'logo', 'logo_dark', 'logo_mark' ] as $k ) {
			if ( isset( $old[ $k ] ) && empty( $s[ $k ] ) ) {
				$s[ $k ] = absint( $old[ $k ] );
			}
		}
		// Straight to the option: CN_Settings::sanitize would treat missing fields as unticked.
		update_option( CN_Settings::OPTION, $s );
	}

	update_option( 'scrim_brand_before_040', $old, false );
	foreach ( $keys as $k ) {
		remove_theme_mod( 'scrim_brand_' . $k );
	}
	return true;
}

/** Set palette colors by slug in the site's saved styles (what Styles → Colors edits). */
function scrim_set_palette_colors( array $colors ) {
	if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
		return;
	}
	$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
	$id   = (int) ( $post['ID'] ?? 0 );
	if ( ! $id ) {
		return;
	}
	$json = json_decode( (string) ( $post['post_content'] ?? '' ), true );
	$json = is_array( $json ) ? $json : [ 'version' => 3, 'isGlobalStylesUserThemeJSON' => true ];
	$pal  = $json['settings']['color']['palette'] ?? null;

	$apply = static function ( array $list ) use ( &$colors ) {
		foreach ( $list as &$c ) {
			if ( isset( $colors[ $c['slug'] ?? '' ] ) ) {
				$c['color'] = $colors[ $c['slug'] ];
				unset( $colors[ $c['slug'] ] );
			}
		}
		return $list;
	};
	if ( is_array( $pal ) && scrim_is_list( $pal ) ) {
		$pal = $apply( $pal ); // a preset's palette saved as one list
	} else {
		$pal = is_array( $pal ) ? $pal : [];
		foreach ( [ 'custom', 'theme' ] as $origin ) {
			if ( isset( $pal[ $origin ] ) && is_array( $pal[ $origin ] ) ) {
				$pal[ $origin ] = $apply( $pal[ $origin ] );
			}
		}
	}
	if ( $colors ) {
		// Not in the saved styles yet: start from the theme's palette.
		$theme = wp_get_global_settings( [ 'color', 'palette' ], [ 'origin' => 'theme' ] );
		$base  = $apply( array_values( (array) ( $theme['theme'] ?? [] ) ) );
		if ( scrim_is_list( $pal ) && $pal ) {
			$pal = array_merge( $pal, array_values( array_filter( $base, static fn( $c ) => ! in_array( $c['slug'], array_column( $pal, 'slug' ), true ) ) ) );
		} else {
			$pal['theme'] = $base;
		}
	}
	$json['settings']['color']['palette'] = $pal;
	wp_update_post( [ 'ID' => $id, 'post_content' => wp_slash( wp_json_encode( $json ) ) ] );
	if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
		wp_clean_theme_json_cache();
	}
}

function scrim_upgrade_040() {
	if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
		return;
	}
	$id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
	$p  = $id ? get_post( $id ) : null;
	if ( ! $p || '' === trim( (string) $p->post_content ) ) {
		return;
	}
	$old = (string) $p->post_content;
	$is_old_preset = false !== stripos( $old, 'platypi' ) || false !== stripos( $old, '#786D0A' ) || false !== stripos( $old, 'ysabeau' );
	if ( ! $is_old_preset ) {
		return;
	}
	$file = get_template_directory() . '/styles/deprogrammer.json';
	$new  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( ! is_array( $new ) ) {
		return;
	}
	unset( $new['$schema'] );
	$new['isGlobalStylesUserThemeJSON'] = true;
	update_option( 'scrim_styles_before_040', $old, false );
	wp_update_post( [ 'ID' => $id, 'post_content' => wp_slash( wp_json_encode( $new ) ) ] );
	if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
		wp_clean_theme_json_cache();
	}
}

/** array_is_list() for PHP 7.4 (the theme supports 7.4; array_is_list is 8.1+). */
function scrim_is_list( $a ) {
	return is_array( $a ) && ( [] === $a || array_keys( $a ) === range( 0, count( $a ) - 1 ) );
}
