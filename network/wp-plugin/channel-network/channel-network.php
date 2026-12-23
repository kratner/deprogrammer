<?php
/**
 * FILE: channel-network.php
 * PATH: network/wp-plugin/channel-network/channel-network.php
 *
 * Plugin Name:       Channel Network
 * Description:       Deprogrammer's content for the Scrim video wall: the "Deprogramming" channel lineup, the curator's recently watched list and watch history, and the Deprogrammer logo.
 * Version:           1.24.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  scrim
 * Author:            Keith Ratner
 * License:           GPL-2.0-or-later
 * Text Domain:       channel-network
 *
 * Since 1.23.0 (kratner/planning #98 step 2) the wall itself (the page, feeds, highlights,
 * Showcase, suggestions, members, settings, admin, abilities and `wp channel-network`) lives
 * in the Scrim plugin (wp-plugin/scrim/wall/). This plugin only hands Scrim Deprogrammer's
 * data and brand through the scrim_wall_* filters:
 *   data/channels.json   the lineup, built by scripts/build-plugin.mjs from the private list
 *                        (edit the repo file, never this copy)
 *   data/watched.json    Recently watched; data/history/ the full watch history
 *   assets/logo/         the Deprogrammer Project logo
 * Activate per site (deprogrammer.org), after Scrim.
 */

defined( 'ABSPATH' ) || exit;

define( 'CNH_VERSION', '1.24.0' );
define( 'CNH_DIR', plugin_dir_path( __FILE__ ) );
define( 'CNH_URL', plugin_dir_url( __FILE__ ) );

add_filter( 'scrim_wall_data_dir', static fn() => CNH_DIR . 'data/' );
add_filter( 'scrim_wall_data_url', static fn() => CNH_URL . 'data/' );
add_filter( 'scrim_wall_name', static fn() => 'Deprogramming' );
add_filter(
	'scrim_wall_logo',
	static fn() => [
		'light' => CNH_URL . 'assets/logo/logo-light.svg',
		'dark'  => CNH_URL . 'assets/logo/logo-dark.svg',
		'mark'  => CNH_URL . 'assets/logo/mark.svg',
	]
);

/*
 * 1.24.0: Scrim 1.32.0 renamed the wall's code from CN_* to Scrim_Wall_* (and its data from
 * cn_* to scrim_wall_*, moved once by Scrim). These keep the old names working for code that
 * still uses them on this site (ai-progress, aid-cuts-tracker, scripts, `wp channel-network`,
 * old admin links). Plugins load in name order, so this waits until Scrim has loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'Scrim_Wall_Page' ) ) {
			return;
		}
		foreach ( [ 'Abilities', 'Admin', 'Categories', 'Categories_Admin', 'Feeds', 'Highlights', 'History', 'Library', 'Library_Admin', 'Lineup', 'Lineup_Admin', 'Members', 'Page', 'Plugin', 'Settings', 'Showcase', 'Suggestions', 'Wall' ] as $c ) {
			if ( class_exists( 'Scrim_Wall_' . $c ) && ! class_exists( 'CN_' . $c, false ) ) {
				class_alias( 'Scrim_Wall_' . $c, 'CN_' . $c );
			}
		}
		foreach ( [ 'DIR', 'URL', 'VERSION' ] as $k ) {
			if ( defined( 'SCRIM_WALL_' . $k ) && ! defined( 'CN_' . $k ) ) {
				define( 'CN_' . $k, constant( 'SCRIM_WALL_' . $k ) );
			}
		}
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'Scrim_Wall_CLI' ) ) {
			WP_CLI::add_command( 'channel-network', 'Scrim_Wall_CLI' );
		}
	},
	20
);

/* Old admin links (admin.php?page=channel-network...) go to the wall's new screens. */
add_action(
	'admin_init',
	static function () {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- redirect only.
		if ( 0 === strpos( $page, 'channel-network' ) && class_exists( 'Scrim_Wall_Page' ) ) {
			wp_safe_redirect( add_query_arg( 'page', 'scrim-wall' . substr( $page, strlen( 'channel-network' ) ) ) );
			exit;
		}
	}
);

// WordPress 6.5+ enforces "Requires Plugins"; this covers a Scrim that was removed by hand.
add_action(
	'admin_notices',
	static function () {
		if ( ! class_exists( 'Scrim_Wall_Page' ) && ! class_exists( 'CN_Page' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Channel Network supplies Deprogrammer\'s videos to the Scrim plugin. Activate Scrim to show the page.', 'channel-network' ) . '</p></div>';
		}
	}
);
