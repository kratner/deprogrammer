<?php
/**
 * FILE: channel-network.php
 * PATH: network/wp-plugin/channel-network/channel-network.php
 *
 * Plugin Name:       Channel Network
 * Description:       Deprogrammer's content for the Scrim video wall: the "Deprogramming" channel lineup, the curator's recently watched list and watch history, and the Deprogrammer logo.
 * Version:           1.23.0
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

define( 'CNH_VERSION', '1.23.0' );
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

// WordPress 6.5+ enforces "Requires Plugins"; this covers a Scrim that was removed by hand.
add_action(
	'admin_notices',
	static function () {
		if ( ! class_exists( 'CN_Page' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Channel Network supplies Deprogrammer\'s videos to the Scrim plugin. Activate Scrim to show the page.', 'channel-network' ) . '</p></div>';
		}
	}
);
