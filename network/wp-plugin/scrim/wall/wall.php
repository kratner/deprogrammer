<?php
/**
 * FILE: wall.php
 * PATH: network/wp-plugin/scrim/wall/wall.php
 *
 * The video wall: the page of videos (hero, Highlighted, The Latest, Showcase, Recently
 * watched, Latest from the network, history), its feeds, settings, suggestion queues,
 * member accounts, wp-admin screens, abilities and `wp scrim wall`. A host plugin can
 * supply its own data and brand through these filters:
 *
 *   scrim_wall_data_dir  path to a folder with channels.json, watched.json, history/
 *   scrim_wall_data_url  that folder's URL (the history view fetches month files from it)
 *   scrim_wall_name      the page's name in text and emails (default: the site name)
 *   scrim_wall_logo      [ 'light' => url, 'dark' => url, 'mark' => url ] for the top bar
 *                        (default: none; the top bar shows the name)
 *
 * Before 1.32.0 its stored data used cn_* names; Scrim_Wall_Migrate copies it to
 * scrim_wall_* once per site and leaves the old rows in place.
 */

defined( 'ABSPATH' ) || exit;

define( 'SCRIM_WALL_VERSION', SCRIM_VERSION );
define( 'SCRIM_WALL_DIR', SCRIM_DIR . 'wall/' );
define( 'SCRIM_WALL_URL', SCRIM_URL . 'wall/' );

require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-lineup.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-lineup-admin.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-library.php'; // scrim-library.json import/export (1.25.0)
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-categories.php'; // category configurator (1.27.0)
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-settings.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-feeds.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-suggestions.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-highlights.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-page.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-history.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-showcase.php'; // Showcase row: overlay demos (1.18.0)
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-share.php'; // shareable ?v= links (1.33.0)
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-wall.php'; // the page as a wall: order + pins (Scrim Studio home)
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-members.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-admin.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-library-admin.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-categories-admin.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-abilities.php';
require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-migrate.php';

final class Scrim_Wall_Plugin {

	const CRON_HOOK = 'scrim_wall_refresh_feeds';

	/** Activation (from scrim.php): the suggestions table and the feed refresh job. */
	public static function activate() {
		Scrim_Wall_Suggestions::install();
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

	/** The page's name in text and emails (for example, "Daily Briefing"). */
	public static function name() {
		$own = trim( (string) Scrim_Wall_Settings::get( 'wall_name' ) ); // Scrim → Settings → Wall (1.28.0)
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
		$dark = $url( Scrim_Wall_Settings::get( 'logo_dark' ) );
		$mark = $url( Scrim_Wall_Settings::get( 'logo_mark' ) );
		$mine = $url( Scrim_Wall_Settings::get( 'logo' ) );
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
		Scrim_Wall_Abilities::init();
		add_filter( 'scrim_cli_categories', static fn( $c ) => array_merge( (array) $c, [ 'scrim-wall' ] ) );
		add_filter( 'scrim_tour_steps', [ 'Scrim_Wall_Admin', 'tour_steps' ] );
		add_filter( 'scrim_tour_site_url', static fn() => Scrim_Wall_Page::url() );
		add_action( 'scrim_studio_canvas', [ 'Scrim_Wall_Page', 'studio_canvas' ], 10, 2 );
		add_filter( 'scrim_studio_site', static fn() => [ 'captions' => Scrim_Wall_Settings::get( 'hero_captions' ), 'ccGuard' => Scrim_Wall_Settings::get( 'hero_cc_guard' ), 'name' => get_bloginfo( 'name' ) ] );
		add_filter( 'scrim_studio_videos', static function () {
			$cur = Scrim_Wall_Highlights::current();
			$out = array_map( static fn( $h ) => [ 'id' => $h['id'], 'title' => $h['title'], 'note' => 'Highlight on the page now' ], $cur );
			foreach ( array_slice( Scrim_Wall_Highlights::archive( $cur ), 0, 15 ) as $h ) {
				$out[] = [ 'id' => $h['id'], 'title' => $h['title'], 'note' => 'Earlier highlight' ];
			}
			return $out;
		} );
		add_filter( 'scrim_studio_wall', [ 'Scrim_Wall_Wall', 'sections' ] );
		add_filter( 'scrim_studio_wall_actions', static fn() => [ 'order' => 'scrim-wall/order-videos', 'pin' => 'scrim-wall/pin-video', 'list' => 'scrim-wall/page-videos', 'remove' => 'scrim-wall/showcase-remove', 'add' => 'scrim-wall/add-video' ] );
		add_filter( 'scrim_studio_ability_prefixes', static fn( $p ) => array_merge( (array) $p, [ 'scrim-wall/' ] ) );
		add_filter( 'scrim_youtube_api_key', static fn() => Scrim_Wall_Settings::api_key() );
		add_filter( 'scrim_admin_parent', static fn() => Scrim_Wall_Admin::SLUG );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 60, 'scrim_wall_interval', self::CRON_HOOK );
		}
	}

	public static function init() {
		add_filter( 'cron_schedules', static function ( $schedules ) {
			$schedules['scrim_wall_interval'] = [
				'interval' => Scrim_Wall_Settings::get( 'refresh_minutes' ) * MINUTE_IN_SECONDS,
				'display'  => 'Scrim wall feed refresh',
			];
			return $schedules;
		} );
		add_action( self::CRON_HOOK, [ 'Scrim_Wall_Feeds', 'refresh_all' ] );
		add_action( self::CRON_HOOK, [ 'Scrim_Wall_Suggestions', 'prune_personal_data' ] );
		add_action( 'init', [ __CLASS__, 'schedule' ] );

		Scrim_Wall_Lineup_Admin::init(); // before anything reads the lineup
		Scrim_Wall_Library::init();
		Scrim_Wall_Suggestions::init();
		Scrim_Wall_Highlights::init();
		Scrim_Wall_Members::init();
		Scrim_Wall_Page::init();
		Scrim_Wall_History::init();
		Scrim_Wall_Share::init();
		self::studio();
		if ( is_admin() ) {
			Scrim_Wall_Admin::init();
			Scrim_Wall_Library_Admin::init();
			Scrim_Wall_Categories_Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once SCRIM_WALL_DIR . 'includes/class-scrim-wall-cli.php';
			WP_CLI::add_command( 'scrim wall', 'Scrim_Wall_CLI' );
		}
	}
}

Scrim_Wall_Migrate::maybe_run(); // 1.32.0: cn_* data → scrim_wall_*, once per site
Scrim_Wall_Plugin::init();
