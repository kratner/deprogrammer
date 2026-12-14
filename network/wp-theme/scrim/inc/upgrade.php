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
