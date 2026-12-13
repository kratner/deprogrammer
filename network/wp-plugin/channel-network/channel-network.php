<?php
/**
 * FILE: channel-network.php
 * PATH: network/wp-plugin/channel-network/channel-network.php
 *
 * Plugin Name:       Channel Network
 * Description:       The "Deprogramming" page: a curated network of YouTube news & politics channels with their latest videos, hand-picked highlights, plus visitor channel and member highlight suggestions.
 * Version:           1.22.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Keith Ratner
 * License:           GPL-2.0-or-later
 * Text Domain:       channel-network
 *
 * Activate per site (deprogrammer.org), not network-wide: the suggestions table and
 * settings belong to the site it's activated on. The lineup comes from data/channels.json,
 * a copy of the repo's channels.json made by scripts/build-plugin.sh. Edit the repo file,
 * never this copy.
 */

defined( 'ABSPATH' ) || exit;

define( 'CN_VERSION', '1.22.0' );
define( 'CN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CN_URL', plugin_dir_url( __FILE__ ) );

require_once CN_DIR . 'includes/class-cn-lineup.php';
require_once CN_DIR . 'includes/class-cn-lineup-admin.php';
require_once CN_DIR . 'includes/class-cn-settings.php';
require_once CN_DIR . 'includes/class-cn-feeds.php';
require_once CN_DIR . 'includes/class-cn-suggestions.php';
require_once CN_DIR . 'includes/class-cn-highlights.php';
require_once CN_DIR . 'includes/class-cn-page.php';
require_once CN_DIR . 'includes/class-cn-history.php';
require_once CN_DIR . 'includes/class-cn-showcase.php'; // Showcase row: overlay demos (1.18.0)
require_once CN_DIR . 'includes/class-cn-wall.php'; // the page as a wall: order + pins (Scrim Studio home)
require_once CN_DIR . 'includes/class-cn-members.php';
require_once CN_DIR . 'includes/class-cn-admin.php';
require_once CN_DIR . 'includes/class-cn-abilities.php';

// Scrim (overlays, Studio, the hero's panes) is its own plugin since 1.22.0 (#98). The page
// works without it (no overlays, no Studio); with it, this plugin is Scrim's host.
add_action( 'plugins_loaded', [ 'CN_Plugin', 'scrim' ], 5 );

register_activation_hook( __FILE__, [ 'CN_Plugin', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'CN_Plugin', 'deactivate' ] );

final class CN_Plugin {

	const CRON_HOOK = 'cn_refresh_feeds';

	public static function activate( $network_wide = false ) {
		if ( $network_wide ) {
			// Refuse network activation: every site would get the table and cron job.
			deactivate_plugins( plugin_basename( __FILE__ ), true, true );
			wp_die( esc_html__( 'Channel Network must be activated on a single site (deprogrammer.org), not network-wide.', 'channel-network' ) );
		}
		CN_Suggestions::install();
		self::schedule();
	}

	/** True once the Scrim plugin is loaded (checked after every plugin file has loaded). */
	public static function has_scrim() {
		return class_exists( 'Scrim_Model' );
	}

	/** Wire this site's page into Scrim: the canvas, the wall, the tour and the YouTube key. */
	public static function scrim() {
		if ( ! self::has_scrim() ) {
			add_action( 'admin_notices', static function () {
				if ( current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-warning"><p>' . esc_html__( 'Channel Network: activate the Scrim plugin for the hero overlays and Scrim Studio.', 'channel-network' ) . '</p></div>';
				}
			} );
			return;
		}
		CN_Abilities::init();
		add_filter( 'scrim_cli_categories', static fn( $c ) => array_merge( (array) $c, [ 'channel-network' ] ) );
		add_filter( 'scrim_tour_steps', [ 'CN_Admin', 'tour_steps' ] );
		add_filter( 'scrim_tour_site_url', static fn() => CN_Page::url() );
		add_action( 'scrim_studio_canvas', [ 'CN_Page', 'studio_canvas' ], 10, 2 );
		add_filter( 'scrim_studio_site', static fn() => [ 'captions' => CN_Settings::get( 'hero_captions' ), 'ccGuard' => CN_Settings::get( 'hero_cc_guard' ), 'name' => get_bloginfo( 'name' ) ] );
		add_filter( 'scrim_studio_videos', static function () {
			$cur = CN_Highlights::current();
			$out = array_map( static fn( $h ) => [ 'id' => $h['id'], 'title' => $h['title'], 'note' => 'Highlight on the page now' ], $cur );
			foreach ( array_slice( CN_Highlights::archive( $cur ), 0, 15 ) as $h ) {
				$out[] = [ 'id' => $h['id'], 'title' => $h['title'], 'note' => 'Earlier highlight' ];
			}
			return $out;
		} );
		add_filter( 'scrim_studio_wall', [ 'CN_Wall', 'sections' ] );
		add_filter( 'scrim_studio_wall_actions', static fn() => [ 'order' => 'channel-network/order-videos', 'pin' => 'channel-network/pin-video', 'list' => 'channel-network/page-videos', 'remove' => 'channel-network/showcase-remove' ] );
		add_filter( 'scrim_studio_ability_prefixes', static fn( $p ) => array_merge( (array) $p, [ 'channel-network/' ] ) );
		add_filter( 'scrim_youtube_api_key', static fn() => CN_Settings::api_key() );
		add_filter( 'scrim_admin_parent', static fn() => CN_Admin::SLUG );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 60, 'cn_interval', self::CRON_HOOK );
		}
	}

	public static function init() {
		add_filter( 'cron_schedules', static function ( $schedules ) {
			$schedules['cn_interval'] = [
				'interval' => CN_Settings::get( 'refresh_minutes' ) * MINUTE_IN_SECONDS,
				'display'  => 'Channel Network feed refresh',
			];
			return $schedules;
		} );
		add_action( self::CRON_HOOK, [ 'CN_Feeds', 'refresh_all' ] );
		add_action( self::CRON_HOOK, [ 'CN_Suggestions', 'prune_personal_data' ] );
		add_action( 'init', [ __CLASS__, 'schedule' ] );

		CN_Lineup_Admin::init(); // before anything reads the lineup
		CN_Suggestions::init();
		CN_Highlights::init();
		CN_Members::init();
		CN_Page::init();
		CN_History::init();
		if ( is_admin() ) {
			CN_Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once CN_DIR . 'includes/class-cn-cli.php';
			WP_CLI::add_command( 'channel-network', 'CN_CLI' );
		}
	}
}

CN_Plugin::init();
