<?php
/**
 * FILE: class-scrim-studio.php
 * PATH: network/wp-plugin/scrim/includes/class-scrim-studio.php
 *
 * Scrim Studio (kratner/planning #82): the overlay editor in wp-admin.
 * - Library of panes and stages (open, duplicate, delete; drag a pane onto a stage).
 * - Pane Designer: element types from scrim/types.json, compound panes with nested and
 *   saved panes, drag and resize children, its own keyframe timeline.
 * - Stage: the source video plays in a canvas that renders the real hero at a chosen
 *   screen size; drag and resize cues, a timeline track per cue, caption warnings.
 * All reads and writes go through the scrim/* abilities over REST (one permission check,
 * the same validation as WP-CLI and MCP). The page itself only boots the data.
 *
 * Host plugins supply the canvas (the page around the hero) with the
 * 'scrim_studio_canvas' action, and suggested videos with 'scrim_studio_videos'.
 * Home (1.14.0) is the host's page as a wall of videos ('scrim_studio_wall': sections of
 * { key, label, sub, order?, pin?, pinsOnly?, collapsed?, items: [{ id, title, channel,
 * pinned?, note?, flag? }] }), with scrim badges and live previews. Sections marked order
 * or pin call the abilities the host names in 'scrim_studio_wall_actions' ({ order, pin,
 * list }; each returns { sections }), added to the Studio's ability map with
 * 'scrim_studio_ability_prefixes'.
 */

defined( 'ABSPATH' ) || exit;

class Scrim_Studio {

	const PAGE = 'scrim-studio';

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 11 ); // after the host's top-level menu
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
		add_action( 'admin_post_scrim_canvas', [ __CLASS__, 'canvas' ] );
		add_action( 'load-edit.php', [ __CLASS__, 'to_studio' ] );
		add_action( 'load-post-new.php', [ __CLASS__, 'to_studio' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	/** The old pane and stage list and "Add" screens open Scrim Studio instead (their menu items are gone, 1.17.0). */
	public static function to_studio() {
		$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $type, [ Scrim_Model::PANE, Scrim_Model::STAGE ], true ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public static function menu() {
		$parent = apply_filters( 'scrim_admin_parent', 'tools.php' );
		add_submenu_page( is_string( $parent ) ? $parent : 'tools.php', 'Scrim Studio', 'Scrim Studio', 'manage_options', self::PAGE, [ __CLASS__, 'render' ], 1 );
	}

	public static function is_page( $hook ) {
		return is_string( $hook ) && false !== strpos( $hook, self::PAGE );
	}

	public static function assets( $hook ) {
		if ( ! self::is_page( $hook ) ) {
			return;
		}
		$url = SCRIM_URL . 'assets/';
		$ver = SCRIM_VERSION;
		wp_enqueue_style( 'scrim-studio-inter', 'https://fonts.googleapis.com/css2?family=Inter:wght@400..800&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'scrim-panes', $url . 'scrim-panes.css', [], $ver );
		wp_enqueue_style( 'scrim-studio', $url . 'studio.css', [ 'scrim-panes', 'scrim-studio-inter' ], $ver );
		wp_enqueue_script( 'scrim', $url . 'scrim.js', [], $ver, true );
		wp_enqueue_script( 'scrim-panes', $url . 'scrim-panes.js', [ 'scrim' ], $ver, true );
		wp_enqueue_script( 'scrim-studio-panels', $url . 'studio-panels.js', [], $ver, true );
		wp_enqueue_script( 'scrim-studio', $url . 'studio.js', [ 'scrim-panes', 'scrim-studio-panels' ], $ver, true );
		wp_add_inline_script( 'scrim-studio', 'window.SCRIM_STUDIO = ' . wp_json_encode( self::boot(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
		add_filter( 'admin_body_class', static fn( $c ) => $c . ' scrim-studio-page' );
	}

	private static function items( $type ) {
		return array_map( static function ( $p ) {
			return [
				'id'       => $p->ID,
				'uid'      => Scrim_Sync::ensure_uid( $p->ID ),
				'title'    => $p->post_title,
				'status'   => $p->post_status,
				'modified' => $p->post_modified,
				'doc'      => Scrim_Model::doc( $p ),
			];
		}, get_posts( [ 'post_type' => $type, 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ] ) );
	}

	private static function boot() {
		$abilities = [];
		$prefixes  = (array) apply_filters( 'scrim_studio_ability_prefixes', [ 'scrim/' ] );
		foreach ( wp_get_abilities() as $ab ) {
			$name = $ab->get_name();
			if ( ! array_filter( $prefixes, static fn( $p ) => is_string( $p ) && '' !== $p && 0 === strpos( $name, $p ) ) ) {
				continue;
			}
			$a = $ab->get_meta()['annotations'] ?? [];
			$abilities[ $ab->get_name() ] = ! empty( $a['readonly'] ) ? 'GET' : ( ! empty( $a['destructive'] ) ? 'DELETE' : 'POST' );
		}
		$site = (array) apply_filters( 'scrim_studio_site', [ 'captions' => 'on', 'ccGuard' => 'move', 'name' => get_bloginfo( 'name' ) ] );
		return [
			'types'     => Scrim_Model::types(),
			'panes'     => self::items( Scrim_Model::PANE ),
			'stages'    => self::items( Scrim_Model::STAGE ),
			'videos'    => array_values( (array) apply_filters( 'scrim_studio_videos', [] ) ),
			'wall'      => array_values( (array) apply_filters( 'scrim_studio_wall', [] ) ),
			'wallActions' => (array) apply_filters( 'scrim_studio_wall_actions', [] ), // { order, pin, list }: ability names
			'site'      => $site,
			'abilities' => $abilities,
			'rest'      => esc_url_raw( rest_url() ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'canvas'    => admin_url( 'admin-post.php?action=scrim_canvas' ),
			'canHtml'   => current_user_can( 'unfiltered_html' ),
			'starterMissing' => class_exists( 'Scrim_Starter' ) ? count( Scrim_Starter::missing() ) : 0,
			'version'   => SCRIM_VERSION,
			'workspaces' => (object) self::workspaces(),
		];
	}

	public static function render() {
		echo '<div id="scrim-studio" class="sst" aria-busy="true"><p class="sst-loading">Loading Scrim Studio…</p></div>';
		echo '<noscript><p>Scrim Studio needs JavaScript.</p></noscript>';
	}

	/** The canvas the Stage editor shows: the host's real page around the hero, for one video. */
	public static function canvas() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$video = isset( $_GET['video'] ) ? preg_replace( '/[^A-Za-z0-9_:-]/', '', wp_unslash( $_GET['video'] ) ) : ''; // "vimeo:ID" too (1.29.0) // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$cc    = isset( $_GET['captions'] ) ? sanitize_key( wp_unslash( $_GET['captions'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $video ) {
			wp_die( 'No video.', 400 );
		}
		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		if ( has_action( 'scrim_studio_canvas' ) ) {
			do_action( 'scrim_studio_canvas', $video, in_array( $cc, [ 'on', 'viewer', 'off' ], true ) ? $cc : 'on' );
		} else {
			echo '<!doctype html><p>No canvas for this site.</p>';
		}
		exit;
	}

	const WS_META = 'scrim_studio_workspaces';

	/** Named panel layouts, per user: { editor key: { name: layout } }. */
	private static function workspaces() {
		$w = get_user_meta( get_current_user_id(), self::WS_META, true );
		return is_array( $w ) ? $w : [];
	}

	public static function routes() {
		register_rest_route( 'scrim/v1', '/studio/workspaces', [
			'methods'             => 'POST',
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
			'args'                => [
				'key'   => [ 'type' => 'string', 'pattern' => '^[a-z0-9-]{1,40}$', 'required' => true ],
				'items' => [ 'type' => 'object', 'required' => true ],
			],
			'callback'            => static function ( $r ) {
				$clean = [];
				foreach ( (array) $r['items'] as $name => $layout ) {
					$name = trim( wp_strip_all_tags( (string) $name ) );
					if ( '' === $name || ! is_array( $layout ) || count( $clean ) >= 30 ) {
						continue;
					}
					$clean[ mb_substr( $name, 0, 60 ) ] = $layout; // the panel script normalizes a layout when it loads one
				}
				if ( strlen( (string) wp_json_encode( $clean ) ) > 65536 ) {
					return new WP_Error( 'scrim_ws_size', 'Too many saved workspaces.', [ 'status' => 400 ] );
				}
				$all = self::workspaces();
				if ( $clean ) {
					$all[ (string) $r['key'] ] = $clean;
				} else {
					unset( $all[ (string) $r['key'] ] );
				}
				update_user_meta( get_current_user_id(), self::WS_META, $all );
				return [ 'key' => (string) $r['key'], 'items' => (object) $clean ];
			},
		] );
		register_rest_route( 'scrim/v1', '/studio/video', [
			'methods'             => 'GET',
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
			'args'                => [ 'id' => [ 'type' => 'string', 'pattern' => '^([a-z]+:)?[A-Za-z0-9_-]{3,40}$', 'required' => true ] ],
			'callback'            => static function ( $r ) {
				// A video key (1.29.0): a YouTube id, a Scrim video uid, or "vimeo:ID".
				$k    = Scrim_Providers::split( (string) $r['id'] );
				[ $prov, $id ] = $k ?? [ 'youtube', (string) $r['id'] ];
				$st   = Scrim_Model::stage_for( $prov, $id );
				$q    = get_posts( [ 'post_type' => Scrim_Model::STAGE, 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_scrim_video', 'meta_value' => $prov . ':' . $id ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
				$base = [ 'id' => $id, 'provider' => $prov, 'stage' => $q ? (int) $q[0] : null, 'live' => (bool) $st, 'overlays' => Scrim_Model::overlays_ok( $prov ) ];
				if ( 'file' === $prov ) {
					$src = Scrim_Model::source( $id, true );
					return $base + [ 'title' => $src['title'] ?? '', 'description' => $src['description'] ?? '', 'poster' => $src['poster'] ?? '', 'src' => $src['src'] ?? '', 'credit' => $src['credit'] ?? '' ];
				}
				if ( 'youtube' !== $prov ) {
					$m = Scrim_Providers::lookup( $prov, $id ) ?? [];
					return $base + [ 'title' => $m['title'] ?? '', 'description' => '', 'summary' => '', 'channel' => $m['channel'] ?? '', 'channel_id' => '', 'duration' => (int) ( $m['duration'] ?? 0 ), 'poster' => Scrim_Providers::thumbs( $prov, $id, $m['thumb'] ?? '' )[1] ];
				}
				return $base + Scrim_Model::video_meta( $id );
			},
		] );
	}
}
