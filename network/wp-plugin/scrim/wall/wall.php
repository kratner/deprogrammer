<?php
/**
 * FILE: wall.php
 * PATH: network/wp-plugin/scrim/wall/wall.php
 *
 * The video wall (kratner/planning #98 step 2, Scrim 1.23.0): the page of videos (hero,
 * Highlighted, The Latest, Showcase, Recently watched, Latest from the network, history),
 * its feeds, settings, suggestion queues, member accounts, wp-admin screens, abilities and
 * `wp channel-network`. Moved here from the channel-network plugin, which now only supplies
 * Deprogrammer's data and brand through these filters:
 *
 *   scrim_wall_data_dir  path to a folder with channels.json, watched.json, history/
 *   scrim_wall_data_url  that folder's URL (the history view fetches month files from it)
 *   scrim_wall_name      the page's name in text and emails (default: the site name)
 *   scrim_wall_logo      [ 'light' => url, 'dark' => url, 'mark' => url ] for the top bar
 *                        (default: none; the top bar shows the name)
 *
 * Keith, 2026-12-13: keep the stored names for now (cn_* options, the cn_suggestions table,
 * REST channel-network/v1, abilities channel-network/*, `wp channel-network`), so the live
 * site needs no migration. The code kept its CN_* class and constant names for the same
 * reason; both get Scrim names, with a one-time migration, before the theme ships publicly.
 */

defined( 'ABSPATH' ) || exit;

define( 'CN_VERSION', SCRIM_VERSION );
define( 'CN_DIR', SCRIM_DIR . 'wall/' );
define( 'CN_URL', SCRIM_URL . 'wall/' );

require_once CN_DIR . 'includes/class-cn-lineup.php';
require_once CN_DIR . 'includes/class-cn-lineup-admin.php';
require_once CN_DIR . 'includes/class-cn-library.php'; // scrim-library.json import/export (1.25.0)
require_once CN_DIR . 'includes/class-cn-categories.php'; // category configurator (1.27.0)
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
require_once CN_DIR . 'includes/class-cn-library-admin.php';
require_once CN_DIR . 'includes/class-cn-categories-admin.php';
require_once CN_DIR . 'includes/class-cn-abilities.php';

final class CN_Plugin {

	const CRON_HOOK = 'cn_refresh_feeds';

	/** Activation (from scrim.php): the suggestions table and the feed refresh job. */
	public static function activate() {
		CN_Suggestions::install();
		self::schedule();
	}

	/** The overlays are part of this plugin now; kept for the callers that checked. */
	public static function has_scrim() {
		return true;
	}

	/** The host's data folder (path, with a trailing slash), or '' when there is none. */
	public static function data_dir() {
		$d = (string) apply_filters( 'scrim_wall_data_dir', '' );
		return '' === $d ? '' : trailingslashit( $d );
	}

	/** The host's data folder URL (trailing slash), or ''. */
	public static function data_url() {
		$u = (string) apply_filters( 'scrim_wall_data_url', '' );
		return '' === $u ? '' : trailingslashit( $u );
	}

	/** The page's name in text and emails ("Deprogramming" on deprogrammer.org). */
	public static function name() {
		$own = trim( (string) CN_Settings::get( 'wall_name' ) ); // Scrim → Settings → Wall (1.28.0)
		if ( '' !== $own ) {
			return $own;
		}
		$n = trim( (string) apply_filters( 'scrim_wall_name', '' ) );
		return '' !== $n ? $n : get_bloginfo( 'name' );
	}

	/**
	 * The top bar's logo images, or null for a text name. Each slot comes from Scrim →
	 * Settings → Wall when set there (1.28.0), else from the host plugin (scrim_wall_logo),
	 * else from the Site Logo. A logo set in Settings replaces the host's whole set, so a new
	 * wordmark never pairs with the host's old dark version. 'mark' may be '' (= the logo).
	 */
	public static function logo() {
		$url  = static function ( $id ) {
			$id = (int) $id;
			if ( ! $id ) {
				return '';
			}
			// SVGs get no image sizes, so fall back to the file's own address.
			return (string) ( wp_get_attachment_image_url( $id, 'full' ) ?: ( 'image/svg+xml' === get_post_mime_type( $id ) ? wp_get_attachment_url( $id ) : '' ) );
		};
		$dark = $url( CN_Settings::get( 'logo_dark' ) );
		$mark = $url( CN_Settings::get( 'logo_mark' ) );
		$mine = $url( CN_Settings::get( 'logo' ) );
		if ( '' !== $mine ) {
			return [ 'light' => $mine, 'dark' => $dark ?: $mine, 'mark' => $mark ];
		}
		$host = apply_filters( 'scrim_wall_logo', null );
		if ( is_array( $host ) && ! empty( $host['light'] ) ) {
			return [
				'light' => (string) $host['light'],
				'dark'  => $dark ?: ( (string) ( $host['dark'] ?? '' ) ?: (string) $host['light'] ),
				'mark'  => $mark ?: (string) ( $host['mark'] ?? '' ),
			];
		}
		$site = $url( get_theme_mod( 'custom_logo' ) ?: get_option( 'site_logo' ) );
		return '' !== $site ? [ 'light' => $site, 'dark' => $dark ?: $site, 'mark' => $mark ] : null;
	}

	/** Studio, the tour and the overlays on this site's page. */
	public static function studio() {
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
		add_filter( 'scrim_studio_wall_actions', static fn() => [ 'order' => 'channel-network/order-videos', 'pin' => 'channel-network/pin-video', 'list' => 'channel-network/page-videos', 'remove' => 'channel-network/showcase-remove', 'add' => 'channel-network/add-video' ] );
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
				'display'  => 'Scrim wall feed refresh',
			];
			return $schedules;
		} );
		add_action( self::CRON_HOOK, [ 'CN_Feeds', 'refresh_all' ] );
		add_action( self::CRON_HOOK, [ 'CN_Suggestions', 'prune_personal_data' ] );
		add_action( 'init', [ __CLASS__, 'schedule' ] );

		CN_Lineup_Admin::init(); // before anything reads the lineup
		CN_Library::init();
		CN_Suggestions::init();
		CN_Highlights::init();
		CN_Members::init();
		CN_Page::init();
		CN_History::init();
		self::studio();
		if ( is_admin() ) {
			CN_Admin::init();
			CN_Library_Admin::init();
			CN_Categories_Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once CN_DIR . 'includes/class-cn-cli.php';
			WP_CLI::add_command( 'channel-network', 'CN_CLI' );
		}
	}
}

CN_Plugin::init();
