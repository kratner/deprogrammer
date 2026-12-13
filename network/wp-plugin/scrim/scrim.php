<?php
/**
 * FILE: scrim.php
 * PATH: network/wp-plugin/scrim/scrim.php
 *
 * Plugin Name:       Scrim
 * Description:       Timeline-driven overlays for videos: panes, stages, Scrim videos and Scrim Studio, with abilities for REST, WP-CLI and MCP. The engine behind the Scrim theme.
 * Version:           1.22.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Keith Ratner
 * License:           GPL-2.0-or-later
 * Text Domain:       scrim
 *
 * The engine (kratner/planning #98, step 1: split out of channel-network in 1.22.0). Its data
 * (post types scrim_pane / scrim_stage / scrim_source, REST scrim/v1, abilities scrim/*,
 * `wp scrim`) kept the names it had inside channel-network, so a site that ran Scrim
 * through channel-network keeps its panes and stages. A host plugin (channel-network on
 * Deprogrammer) supplies the page around the hero, the wall and the YouTube key through the
 * scrim_* filters documented in includes/class-scrim-studio.php and MODEL.md.
 */

defined( 'ABSPATH' ) || exit;

define( 'SCRIM_VERSION', '1.22.0' );
define( 'SCRIM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCRIM_URL', plugin_dir_url( __FILE__ ) );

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
