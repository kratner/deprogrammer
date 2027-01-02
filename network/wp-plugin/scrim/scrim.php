<?php
/**
 * FILE: scrim.php
 * PATH: network/wp-plugin/scrim/scrim.php
 *
 * Plugin Name:       Scrim
 * Description:       Timeline-driven overlays for videos: panes, stages, Scrim videos and Scrim Studio, with abilities for REST, WP-CLI and MCP. The engine behind the Scrim theme.
 * Version:           1.33.5
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Keith Ratner
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       scrim
 *
 * Overlays for videos: panes, stages, Scrim videos and Scrim Studio (post types scrim_pane,
 * scrim_stage and scrim_source, REST scrim/v1, abilities scrim/*, `wp scrim`), plus the
 * video wall in wall/wall.php. A host plugin can supply the wall's lineup, watch history
 * and brand through the scrim_wall_* filters.
 */

defined( 'ABSPATH' ) || exit;

define( 'SCRIM_VERSION', '1.33.5' );
define( 'SCRIM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCRIM_URL', plugin_dir_url( __FILE__ ) );

require_once SCRIM_DIR . 'includes/class-scrim-files.php';     // where files are written (1.33.3)
require_once SCRIM_DIR . 'includes/class-scrim-kses.php';      // allowed HTML for late escaping (1.33.5)
require_once SCRIM_DIR . 'includes/class-scrim-providers.php'; // video hosts (1.29.0)
require_once SCRIM_DIR . 'includes/class-scrim-model.php';     // overlay model
require_once SCRIM_DIR . 'includes/class-scrim-sync.php';      // import/export bundles
require_once SCRIM_DIR . 'includes/class-scrim-starter.php';   // starter pane set
require_once SCRIM_DIR . 'includes/class-scrim-abilities.php'; // abilities: REST, WP-CLI, MCP
require_once SCRIM_DIR . 'includes/class-scrim-studio.php';    // Scrim Studio
require_once SCRIM_DIR . 'includes/class-scrim-tour.php';      // guided tour

/* Inter, served from the plugin (assets/inter.css), for the wall, Studio and the canvas. */
add_action( 'init', static fn() => wp_register_style( 'scrim-inter', SCRIM_URL . 'assets/inter.css', [], SCRIM_VERSION ) );

Scrim_Model::init();
Scrim_Sync::init();
Scrim_Starter::init();
Scrim_Abilities::init();
Scrim_Studio::init();
Scrim_Tour::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SCRIM_DIR . 'includes/class-scrim-cli.php';
}

// The video wall (1.23.0): the page, feeds, queues, members, admin. See wall/wall.php.
require_once SCRIM_DIR . 'wall/wall.php';

register_activation_hook( __FILE__, 'scrim_activate' );
register_deactivation_hook( __FILE__, [ 'Scrim_Wall_Plugin', 'deactivate' ] );

/** Per site only: network activation would give every site the suggestions table and feed job. */
function scrim_activate( $network_wide = false ) {
	if ( $network_wide ) {
		deactivate_plugins( plugin_basename( __FILE__ ), true, true );
		wp_die( esc_html__( 'Activate Scrim on each site that has a video wall, not network-wide.', 'scrim' ) );
	}
	Scrim_Wall_Plugin::activate();
}
