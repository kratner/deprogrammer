<?php
/**
 * FILE: scrim.php
 * PATH: network/wp-plugin/scrim/scrim.php
 *
 * Plugin Name:       Scrim
 * Description:       Timeline-driven overlays for videos: panes, stages, Scrim videos and Scrim Studio, with abilities for REST, WP-CLI and MCP. The engine behind the Scrim theme.
 * Version:           1.29.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Keith Ratner
 * License:           GPL-2.0-or-later
 * Text Domain:       scrim
 *
 * The engine (kratner/planning #98). Step 1 (1.22.0) split the overlays out of channel-network;
 * step 2 (1.23.0) moved the video wall in too (wall/wall.php). Its data
 * (post types scrim_pane / scrim_stage / scrim_source, REST scrim/v1, abilities scrim/*,
 * `wp scrim`, and the wall's cn_* options, cn_suggestions table, channel-network/* abilities)
 * kept the names it had inside channel-network, so existing sites keep everything. A host
 * plugin (channel-network on Deprogrammer) supplies the lineup, watch history and brand
 * through the scrim_wall_* filters (wall/wall.php).
 */

defined( 'ABSPATH' ) || exit;

define( 'SCRIM_VERSION', '1.29.1' );
define( 'SCRIM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCRIM_URL', plugin_dir_url( __FILE__ ) );

require_once SCRIM_DIR . 'includes/class-scrim-providers.php'; // video hosts (#98, 1.29.0)
require_once SCRIM_DIR . 'includes/class-scrim-model.php';     // overlay model (#81)
require_once SCRIM_DIR . 'includes/class-scrim-sync.php';      // import/export bundles
require_once SCRIM_DIR . 'includes/class-scrim-starter.php';   // starter pane set (#83)
require_once SCRIM_DIR . 'includes/class-scrim-abilities.php'; // abilities: REST, WP-CLI, MCP
require_once SCRIM_DIR . 'includes/class-scrim-studio.php';    // Scrim Studio (#82)
require_once SCRIM_DIR . 'includes/class-scrim-tour.php';      // guided tour (#105)

Scrim_Model::init();
Scrim_Sync::init();
Scrim_Starter::init();
Scrim_Abilities::init();
Scrim_Studio::init();
Scrim_Tour::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SCRIM_DIR . 'includes/class-scrim-cli.php';
}

// The video wall (#98 step 2, 1.23.0): the page, feeds, queues, members, admin. See wall/wall.php.
require_once SCRIM_DIR . 'wall/wall.php';

register_activation_hook( __FILE__, 'scrim_activate' );
register_deactivation_hook( __FILE__, [ 'CN_Plugin', 'deactivate' ] );

/** Per site only: network activation would give every site the suggestions table and feed job. */
function scrim_activate( $network_wide = false ) {
	if ( $network_wide ) {
		deactivate_plugins( plugin_basename( __FILE__ ), true, true );
		wp_die( esc_html__( 'Activate Scrim on each site that has a video wall, not network-wide.', 'scrim' ) );
	}
	CN_Plugin::activate();
}
