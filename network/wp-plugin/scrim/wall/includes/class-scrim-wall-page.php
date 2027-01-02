<?php
/**
 * FILE: class-scrim-wall-page.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-page.php
 *
 * Renders the network page with its own look: any page with post meta _cn_network_page = 1
 * uses templates/network.php instead of the theme's template, and the theme's styles are
 * dropped on it. wp_head()/wp_footer() still run, so SEO tags, analytics and the cookie
 * banner keep working. The page's own editor content is shown as the intro text.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Page {

	const META = '_scrim_wall_network_page';

	public static function init() {
		add_filter( 'template_include', [ __CLASS__, 'template' ], 99 );
		add_action( 'init', [ __CLASS__, 'canvas_request' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'assets' ], 100 );
		// Site Kit's own "Sign in with Google" registers on template_redirect and would
		// initialise Google Identity Services a second time with its own callback; only the
		// last initialiser wins, so a member's sign-in could go to Site Kit instead of us.
		add_filter(
			'googlesitekit_sign-in-with-google_tag_blocked',
			static function ( $blocked ) {
				return ( Scrim_Wall_Members::enabled() && self::is_network_page() ) ? true : $blocked;
			}
		);
	}

	/** The support page (Ko-fi), or '' when none is set. */
	/** The network page's address (the site's home when there is none yet). */
	public static function url() {
		$page = get_posts( [ 'post_type' => 'page', 'post_status' => [ 'publish', 'private' ], 'meta_key' => self::META, 'meta_value' => '1', 'numberposts' => 1, 'fields' => 'ids' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		return $page ? (string) get_permalink( $page[0] ) : home_url( '/' );
	}

	/**
	 * Make $id the video wall page (Scrim → Settings → Wall, 1.28.0): it gets the
	 * _cn_network_page marker and every other page loses it. 0 = no wall page.
	 */
	public static function set_page_id( $id ) {
		$id = (int) $id;
		if ( $id && 'page' !== get_post_type( $id ) ) {
			return;
		}
		$now = get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => self::META, 'meta_value' => '1', 'numberposts' => -1, 'fields' => 'ids' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $now as $p ) {
			if ( (int) $p !== $id ) {
				delete_post_meta( $p, self::META );
			}
		}
		if ( $id && ! in_array( $id, array_map( 'intval', $now ), true ) ) {
			update_post_meta( $id, self::META, '1' );
		}
	}

	/** The wall page's id, or 0 when there is none yet. */
	public static function page_id() {
		$page = get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => self::META, 'meta_value' => '1', 'numberposts' => 1, 'fields' => 'ids' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		return $page ? (int) $page[0] : 0;
	}

	/**
	 * The intro paragraph under the hero (1.26.0): the wall page's own content, as plain text.
	 * Edited in Settings, through the settings abilities, or in the page editor.
	 */
	public static function intro() {
		$id = self::page_id();
		return $id ? trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) ) ) : '';
	}

	/** Replace the intro with plain text (one paragraph; empty = no intro). False when there's no page. */
	public static function set_intro( $text ) {
		$id   = self::page_id();
		$text = trim( preg_replace( '/\s+/', ' ', sanitize_textarea_field( (string) $text ) ) );
		if ( ! $id ) {
			return false;
		}
		if ( $text === self::intro() ) {
			return true;
		}
		$r = wp_update_post( [ 'ID' => $id, 'post_content' => '' === $text ? '' : '<!-- wp:paragraph --><p>' . esc_html( mb_substr( $text, 0, 600 ) ) . '</p><!-- /wp:paragraph -->' ], true );
		return ! is_wp_error( $r );
	}

	/**
	 * The site's menu for the top bar, from the theme (the Scrim theme hooks it; 1.28.0).
	 * Empty when the active theme adds none. The theme builds it; the wall prints it escaped
	 * (wp_kses, Scrim_Kses::allowed()). Only the markup is kept: the menu's layout and script are
	 * the wall's own (network.css, site-menu.js; 1.33.5), so a <style> or <script> the theme
	 * sends with it is dropped whole, contents included.
	 */
	public static function site_menu() {
		$html = apply_filters( 'scrim_wall_site_menu', '' );
		if ( ! is_string( $html ) || '' === $html ) {
			return '';
		}
		return (string) preg_replace( '#<(style|script)\b[^>]*>.*?</\1\s*>#is', '', $html );
	}

	public static function support_url() {
		return (string) Scrim_Wall_Settings::get( 'support_url' );
	}

	public static function is_network_page() {
		return is_page() && (bool) get_post_meta( get_queried_object_id(), self::META, true );
	}

	public static function template( $template ) {
		if ( self::is_network_page() ) {
			// Native emoji render fine everywhere we care about; WordPress's emoji-to-image
			// script only adds weight here.
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			if ( Scrim_Wall_History::is_view() ) {
				return SCRIM_WALL_DIR . 'templates/history.php';
			}
			Scrim_Wall_Feeds::maybe_queue_refresh();
			return SCRIM_WALL_DIR . 'templates/network.php';
		}
		return $template;
	}

	public static function assets() {
		if ( ! self::is_network_page() ) {
			return;
		}
		// Drop theme and block styles; this page brings its own.
		foreach ( wp_styles()->queue as $handle ) {
			if ( ! in_array( $handle, [ 'admin-bar', 'dashicons' ], true ) && ! self::is_plugin_ui_style( $handle ) ) {
				wp_dequeue_style( $handle );
			}
		}
		wp_enqueue_style( 'scrim-wall', SCRIM_WALL_URL . 'assets/network.css', [ 'scrim-inter' ], SCRIM_WALL_VERSION );
		wp_add_inline_style( 'scrim-wall', self::brand_css() ); // the site's brand colors (scrim_wall_brand)
		if ( has_filter( 'scrim_wall_site_menu' ) ) { // a theme hands the wall its menu
			wp_enqueue_script( 'scrim-wall-site-menu', SCRIM_WALL_URL . 'assets/site-menu.js', [], SCRIM_WALL_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
		}
		if ( Scrim_Wall_History::is_view() ) {
			// The history view is its own small app: no members, forms or feeds code.
			wp_enqueue_style( 'scrim-wall-history', SCRIM_WALL_URL . 'assets/history.css', [ 'scrim-wall' ], SCRIM_WALL_VERSION );
			wp_enqueue_script( 'scrim-wall-history', SCRIM_WALL_URL . 'assets/history.js', [], SCRIM_WALL_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
			return;
		}
		if ( Scrim_Wall_Members::enabled() && Scrim_Wall_Members::google_client_id() && ! is_user_logged_in() ) {
			wp_enqueue_script( 'google-gsi', 'https://accounts.google.com/gsi/client', [], null, [ 'strategy' => 'async', 'in_footer' => true ] ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
		wp_enqueue_script( 'scrim-wall', SCRIM_WALL_URL . 'assets/network.js', [], SCRIM_WALL_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
		// Scrims play on the hero and in the video player, so the pane
		// runtime loads whenever any video has a live stage (1.14.0).
		$scrim_on = Scrim_Wall_Plugin::has_scrim(); // the Scrim plugin (1.22.0): without it, no hero or overlays
		$scrimmed = $scrim_on ? Scrim_Model::live_videos( 'youtube' ) : [];
		if ( $scrim_on ) { // other hosts' scrims, by their card key ("vimeo:ID"), 1.29.0
			foreach ( array_diff( Scrim_Providers::hosted(), [ 'youtube' ] ) as $p ) {
				foreach ( Scrim_Model::live_videos( $p ) as $v ) {
					$scrimmed[] = Scrim_Providers::key( $p, $v );
				}
			}
		}
		$sa       = $scrim_on ? SCRIM_URL . 'assets/' : '';
		$sv       = $scrim_on ? SCRIM_VERSION : '';
		$canvas   = '' !== self::$canvas_video;
		// Showcase (1.18.0): Scrim videos play in our own player, so the runtime loads for them.
		$files    = array_values( array_filter( Scrim_Wall_Showcase::cards(), static fn( $c ) => 'file' === $c['provider'] ) );
		$has_hero = (bool) self::hero_ref();
		if ( $canvas && $scrim_on ) {
			// Studio's canvas: the whole Scrim runtime plus its editing layer.
			wp_enqueue_style( 'scrim', $sa . 'scrim.css', [ 'scrim-wall' ], $sv );
			wp_enqueue_style( 'scrim-panes', $sa . 'scrim-panes.css', [ 'scrim-wall' ], $sv );
			wp_enqueue_style( 'scrim-canvas', $sa . 'canvas.css', [ 'scrim' ], $sv );
		}
		if ( $has_hero ) {
			wp_enqueue_style( 'scrim', $sa . 'scrim.css', [ 'scrim-wall' ], $sv );
		}
		if ( $scrim_on && ( $has_hero || $scrimmed || $canvas || $files ) ) {
			wp_enqueue_script( 'scrim', $sa . 'scrim.js', [], $sv, [ 'strategy' => 'defer', 'in_footer' => true ] );
		}
		if ( $scrim_on && ( self::hero_stage() || $scrimmed || $canvas || $files ) ) {
			wp_enqueue_style( 'scrim-panes', $sa . 'scrim-panes.css', [ 'scrim-wall' ], $sv );
			wp_enqueue_script( 'scrim-panes', $sa . 'scrim-panes.js', [ 'scrim' ], $sv, [ 'strategy' => 'defer', 'in_footer' => true ] );
		}
		wp_localize_script(
			'scrim-wall',
			'ScrimWall',
			[
				'suggestUrl' => esc_url_raw( rest_url( 'scrim-wall/v1/suggest' ) ),
				'feedbackUrl' => esc_url_raw( rest_url( 'scrim-wall/v1/feedback' ) ),
				'rest'       => esc_url_raw( rest_url( 'scrim-wall/v1/' ) ),
				'members'    => Scrim_Wall_Members::enabled(),
				'clientId'   => Scrim_Wall_Members::google_client_id(),
				'me'         => Scrim_Wall_Members::enabled() ? Scrim_Wall_Members::me() : [ 'loggedIn' => false ],
				'nonce'      => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'name'       => Scrim_Wall_Plugin::name(),
				'pageUrl'    => self::url(),
				'shared'     => Scrim_Wall_Share::client_data(), // ?v= (1.33.0)
				'scrim'      => ( $scrimmed || $files ) ? [
					'videos' => $scrimmed,
					'files'  => array_values( Scrim_Model::live_videos( 'file' ) ), // Scrim videos with a live stage
					'stage'  => esc_url_raw( rest_url( 'scrim/v1/stage' ) ),
					'source' => esc_url_raw( rest_url( 'scrim/v1/source' ) ),
				] : null,
			]
		);
	}

	/** Keep styles of site-wide UI that must still look right here (cookie banner etc.). */
	private static function is_plugin_ui_style( $handle ) {
		return (bool) preg_match( '/^(wpconsent|jetpack-|akismet)/', $handle );
	}

	/** "3h ago" style text; the page's JS refreshes it client-side. */
	public static function ago( $ts ) {
		$diff = time() - (int) $ts;
		if ( $diff < 60 ) {
			return __( 'just now', 'scrim' );
		}
		if ( $diff < HOUR_IN_SECONDS ) {
			return sprintf( '%dm ago', floor( $diff / 60 ) );
		}
		if ( $diff < DAY_IN_SECONDS ) {
			return sprintf( '%dh ago', floor( $diff / HOUR_IN_SECONDS ) );
		}
		if ( $diff < 7 * DAY_IN_SECONDS ) {
			return sprintf( '%dd ago', floor( $diff / DAY_IN_SECONDS ) );
		}
		return wp_date( 'M j', (int) $ts );
	}

	/** The site's privacy policy URL, falling back to a page with the slug privacy-policy. */
	public static function privacy_url() {
		$url = get_privacy_policy_url();
		if ( ! $url ) {
			$p   = get_page_by_path( 'privacy-policy' );
			$url = ( $p && 'publish' === $p->post_status ) ? get_permalink( $p ) : '';
		}
		return $url;
	}

	/** Channel avatar: the real YouTube avatar when known, else a coloured monogram. */
	/** The Scrim stage (cues, refs inlined) for the hero video, or null. Memoized per request. */
	/** True while rendering Scrim Studio's canvas: Studio mounts its own (unsaved) stage. */
	public static $canvas = false;

	/**
	 * The live stage's settings for the built-in info card (Scrim Studio): show, text
	 * overrides and placement. Empty when there is no stage, and in the Studio canvas, which
	 * applies the stage being edited itself.
	 */
	public static function hero_info() {
		if ( self::$canvas ) {
			return [];
		}
		$ref = self::hero_ref();
		$doc = $ref ? Scrim_Model::stage_for( $ref['provider'], $ref['id'] ) : null;
		return is_array( $doc['info'] ?? null ) ? $doc['info'] : [];
	}

	/** Where the hero comes from: 'showcase' (when chosen and the Showcase has a video) or 'highlight'. */
	public static function hero_source() {
		return ( 'showcase' === Scrim_Wall_Settings::get( 'hero_source' ) && Scrim_Wall_Showcase::first() ) ? 'showcase' : 'highlight';
	}

	/**
	 * The hero's video as { provider, id }, or null when the hero is off (1.18.0). In Studio's
	 * canvas, the video being edited.
	 */
	public static function hero_ref() {
		if ( '' !== self::$canvas_video ) {
			return [ 'provider' => self::$canvas_provider, 'id' => self::canvas_player_id() ];
		}
		if ( ! Scrim_Wall_Settings::get( 'hero' ) || ! Scrim_Wall_Plugin::has_scrim() ) { // the hero is Scrim's (1.22.0)
			return null;
		}
		if ( 'showcase' === self::hero_source() ) {
			$c = Scrim_Wall_Showcase::first();
			return [ 'provider' => $c['provider'], 'id' => $c['id'] ];
		}
		$cur = Scrim_Wall_Highlights::current();
		if ( ! $cur ) {
			return null;
		}
		[ $prov, $vid ] = Scrim_Wall_Highlights::provider_of( $cur[0]['id'] ); // "vimeo:ID" since 1.29.0
		return [ 'provider' => $prov, 'id' => $vid ];
	}

	/**
	 * The hero card for templates/hero.php, or null. A YouTube video gets its highlight card
	 * (or one built from its meta); a Scrim video gets its file, poster and credit.
	 */
	public static function hero() {
		$ref = self::hero_ref();
		if ( ! $ref ) {
			return null;
		}
		if ( 'file' === $ref['provider'] ) {
			$c = Scrim_Wall_Showcase::card( 'file', $ref['id'] );
			if ( ! $c ) {
				return null;
			}
			$c += [ 'note' => '', 'cat' => '', 'cat_label' => '' ];
		} else {
			$c             = self::hero_card( Scrim_Providers::key( $ref['provider'], $ref['id'] ) );
			$c['provider'] = $ref['provider'];
			$c['video']    = $ref['id'];
		}
		if ( '' !== self::$canvas_video ) {
			$c['captions'] = self::$canvas_cc;
		}
		return $c;
	}

	/** Whether an info card setting shows the card for part of the video only (1.31.0; Scrim.infoTimed in the runtime). */
	public static function info_timed( $info ) {
		return is_array( $info ) && ( (float) ( $info['at'] ?? 0 ) > 0 || (float) ( $info['dur'] ?? 0 ) > 0 );
	}

	public static function hero_stage() {
		static $memo = false;
		if ( self::$canvas ) {
			return null;
		}
		if ( false === $memo ) {
			$ref  = self::hero_ref();
			$doc  = $ref ? Scrim_Model::stage_for( $ref['provider'], $ref['id'] ) : null;
			$memo = $doc ? Scrim_Model::prepare_stage( $doc ) : null;
			// A stage with no cues still runs when its info card is timed (1.31.0).
			if ( $memo && ! $memo['cues'] && ! self::info_timed( $memo['info'] ?? null ) ) {
				$memo = null;
			}
		}
		return $memo;
	}

	/** Canvas mode's video and captions (1.16.0), set by canvas_request(). */
	private static $canvas_video    = '';
	private static $canvas_provider = 'youtube';
	private static $canvas_cc       = 'on';

	/**
	 * Scrim Studio's canvas on the real page (1.16.0), so the page preview
	 * mirrors the appearance of the actual page: /network/?scrim_canvas=VIDEO renders this
	 * page as it is (header, chips, sections), with VIDEO in the hero and no admin bar, for
	 * an admin only. Studio mounts the stage being edited on that hero.
	 */
	public static function canvas_request() {
		if ( ! isset( $_GET['scrim_canvas'] ) || ! current_user_can( 'manage_options' ) || ! Scrim_Wall_Plugin::has_scrim() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$video = preg_replace( '/[^A-Za-z0-9_:-]/', '', sanitize_text_field( wp_unslash( $_GET['scrim_canvas'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview of a public video id.
		if ( '' === $video ) {
			return;
		}
		$cc                 = isset( $_GET['scrim_cc'] ) ? sanitize_key( wp_unslash( $_GET['scrim_cc'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		self::$canvas          = true;
		self::$canvas_video    = $video;
		self::$canvas_provider = self::canvas_provider_of( $video ); // a Scrim video's uid, "vimeo:ID", or a YouTube id
		self::$canvas_cc    = in_array( $cc, [ 'on', 'viewer', 'off' ], true ) ? $cc : 'on';
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'body_class', static fn( $c ) => array_merge( $c, [ 'scrim-canvas' ] ) );
		add_action(
			'template_redirect',
			static function () {
				nocache_headers();
				header( 'X-Frame-Options: SAMEORIGIN' );
			}
		);
	}

	/** The canvas video's host: 'file' for a Scrim video uid, else by its key (1.29.0). */
	private static function canvas_provider_of( $video ) {
		if ( preg_match( '/^[0-9a-f-]{36}$/', $video ) ) {
			return 'file';
		}
		$k = Scrim_Providers::split( $video );
		return $k ? $k[0] : 'youtube';
	}

	/** The canvas video's id as its player wants it ("vimeo:ID" → ID). */
	private static function canvas_player_id() {
		$k = Scrim_Providers::split( self::$canvas_video );
		return $k && 'file' !== $k[0] ? $k[1] : self::$canvas_video;
	}

	/** In canvas mode, the hero card for the video being edited; else null. */
	public static function canvas_hero() {
		return '' === self::$canvas_video ? null : self::hero();
	}

	/** A hero card for any video: its highlight card when it is one, else built from its meta. */
	private static function hero_card( $video ) {
		foreach ( Scrim_Wall_Highlights::all() as $i => $x ) {
			if ( $x['id'] === $video ) {
				return Scrim_Wall_Highlights::card( $x, $i );
			}
		}
		[ $prov, $vid ] = Scrim_Wall_Highlights::provider_of( $video );
		if ( 'youtube' !== $prov ) {
			$m = Scrim_Providers::lookup( $prov, $vid ) ?? [];
			return Scrim_Wall_Highlights::card( [ 'id' => $video, 'title' => $m['title'] ?? $vid, 'channel' => $m['channel'] ?? '', 'channel_url' => $m['channel_url'] ?? '', 'thumb' => $m['thumb'] ?? '' ], 0 );
		}
		$m = Scrim_Model::video_meta( $video );
		return Scrim_Wall_Highlights::card( [ 'id' => $video, 'title' => '' !== $m['title'] ? $m['title'] : $video, 'channel' => $m['channel'] ?? '', 'channel_id' => $m['channel_id'] ?? '' ], 0 );
	}

	/**
	 * Scrim Studio's canvas. Since 1.16.0 it sends Studio's iframe to the real page in
	 * canvas mode (canvas_request). The placeholder page below is the fallback for a site
	 * with no network page. Admins only (Scrim_Studio::canvas checks).
	 */
	public static function studio_canvas( $video, $captions ) {
		$page = get_posts( [ 'post_type' => 'page', 'post_status' => [ 'publish', 'draft', 'private' ], 'meta_key' => self::META, 'meta_value' => '1', 'numberposts' => 1, 'fields' => 'ids' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $page ) {
			wp_safe_redirect( add_query_arg( [ 'scrim_canvas' => rawurlencode( $video ), 'scrim_cc' => rawurlencode( $captions ) ], get_permalink( $page[0] ) ) );
			exit;
		}
		self::$canvas          = true;
		self::$canvas_video    = preg_replace( '/[^A-Za-z0-9_:-]/', '', (string) $video );
		self::$canvas_provider = self::canvas_provider_of( self::$canvas_video );
		self::$canvas_cc       = (string) $captions;
		$scrim_wall_hero               = self::hero();
		$v                     = SCRIM_VERSION; // Studio only calls this when Scrim is active
		$scrim                 = SCRIM_URL . 'assets/';
		wp_register_style( 'scrim-wall', SCRIM_WALL_URL . 'assets/network.css', [ 'scrim-inter' ], SCRIM_WALL_VERSION );
		wp_register_style( 'scrim', $scrim . 'scrim.css', [ 'scrim-wall' ], $v );
		wp_register_style( 'scrim-panes', $scrim . 'scrim-panes.css', [ 'scrim-wall' ], $v );
		wp_register_style( 'scrim-canvas', $scrim . 'canvas.css', [ 'scrim', 'scrim-panes' ], $v );
		wp_register_script( 'scrim', $scrim . 'scrim.js', [], $v, false );
		wp_register_script( 'scrim-panes', $scrim . 'scrim-panes.js', [ 'scrim' ], $v, false );
		$brand = self::brand_css();
		if ( '' !== $brand ) {
			wp_add_inline_style( 'scrim-canvas', $brand );
		}
		?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php esc_html_e( 'Scrim canvas', 'scrim' ); ?></title>
<?php wp_print_styles( [ 'scrim-canvas' ] ); ?>
</head><body class="cn scrim-canvas">
<header class="cn-top">
	<div class="cn-wrap cn-top-row">
		<div class="cn-brand">
			<span class="cn-logo"><?php echo wp_kses( self::logo_html(), Scrim_Kses::allowed() ); ?></span>
			<span class="cn-brand-sep" aria-hidden="true">/</span>
			<span class="cn-title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
		</div>
	</div>
	<div class="cn-wrap scrim-canvas-chips"><span></span><span></span><span></span><span></span><span></span></div>
</header>
<div class="cn-layout cn-layout--hero">
	<?php include SCRIM_WALL_DIR . 'templates/hero.php'; ?>
	<div class="cn-flow"><div class="cn-wrap scrim-canvas-ghost" aria-hidden="true"><i></i><i></i><b></b><b></b><b></b><b></b></div></div>
</div>
<?php wp_print_scripts( [ 'scrim-panes' ] ); ?>
</body></html>
		<?php
	}

	/**
	 * Brand colors (1.24.0): the 'scrim_wall_brand' filter gives [ 'accent' => light-mode
	 * accent, 'accent_dark' => dark-mode and overlay accent ] as #rgb/#rrggbb; the Scrim theme
	 * fills it from the Site Editor's palette (Accent, Accent (dark mode); theme 0.4.0). Missing or invalid values keep network.css
	 * and scrim.css's own greens. Returns CSS for after network.css ('' when nothing is set).
	 */
	public static function brand_css() {
		$b    = (array) apply_filters( 'scrim_wall_brand', [] );
		$hex  = static fn( $c ) => is_string( $c ) && preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c ) ? strtolower( $c ) : '';
		$lite = $hex( $b['accent'] ?? '' );
		$dark = $hex( $b['accent_dark'] ?? '' );
		if ( '' === $lite && '' === $dark ) {
			return '';
		}
		$lite = '' !== $lite ? $lite : $dark;
		$dark = '' !== $dark ? $dark : $lite;
		// Text on the accent: white or near-black, whichever has more contrast (WCAG ratio).
		$ink = static function ( $c ) {
			$c = ltrim( $c, '#' );
			if ( 3 === strlen( $c ) ) {
				$c = $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
			}
			$l = 0;
			foreach ( [ 0.2126, 0.7152, 0.0722 ] as $i => $w ) {
				$v  = hexdec( substr( $c, $i * 2, 2 ) ) / 255;
				$l += $w * ( $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4 );
			}
			// Higher contrast ratio wins: white (L 1) or #12151a (L ~0.0075).
			return ( 1.05 / ( $l + 0.05 ) ) >= ( ( $l + 0.05 ) / 0.0575 ) ? '#ffffff' : '#12151a';
		};
		$soft = static fn( $c, $pct ) => 'color-mix(in srgb, ' . $c . ' ' . $pct . '%, transparent)';
		$dk   = '--cn-accent:' . $dark . ';--cn-accent-soft:' . $soft( $dark, 18 ) . ';--cn-accent-ink:' . $ink( $dark ) . ';';
		return ':root{--cn-accent:' . $lite . ';--cn-accent-soft:' . $soft( $dark, 18 ) . ';--cn-accent-ink:' . $ink( $lite ) . ';}'
			. '@media (prefers-color-scheme: dark){:root:not([data-theme="light"]){' . $dk . '}}'
			. ':root[data-theme="dark"]{' . $dk . '}'
			// Overlays sit on video (always dark), so they take the dark-mode accent.
			. 'html .scrim-hero,html .cn-player-scrim,html .cn-player-band{--scrim-accent:' . $dark . ';--scrim-accent-deep:' . $lite . ';--scrim-glow:' . $soft( $dark, 35 ) . ';}';
	}

	/**
	 * The top bar's logo (inside a .cn-logo element): the host's images (scrim_wall_logo,
	 * light and dark wordmarks plus a round mark for phones), or the page's name as text.
	 */
	public static function logo_html( $alt = '' ) {
		$l = Scrim_Wall_Plugin::logo();
		if ( ! $l ) {
			return '<span class="cn-logo-text">' . esc_html( Scrim_Wall_Plugin::name() ) . '</span>';
		}
		$mark = '' !== (string) $l['mark'] ? $l['mark'] : $l['light'];
		return '<img class="cn-logo-light" src="' . esc_url( $l['light'] ) . '" alt="' . esc_attr( $alt ) . '" width="137" height="34">'
			. '<img class="cn-logo-dark" src="' . esc_url( $l['dark'] ) . '" alt="" aria-hidden="true" width="137" height="34">'
			. '<img class="cn-logo-mark" src="' . esc_url( $mark ) . '" alt="" aria-hidden="true" width="34" height="34">';
	}

	/** The hero video's captions mode: its stage's own choice, else the site setting. */
	public static function hero_captions() {
		$ref = self::hero_ref();
		$doc = $ref ? Scrim_Model::stage_for( $ref['provider'], $ref['id'] ) : null;
		$c   = $doc['captions'] ?? 'inherit';
		return in_array( $c, [ 'on', 'viewer', 'off' ], true ) ? $c : Scrim_Wall_Settings::get( 'hero_captions' );
	}

	public static function avatar_html( array $channel, $size = 32, $class = 'cn-avatar', $eager = false ) {
		$url = Scrim_Wall_Feeds::avatar( $channel['channelId'] );
		if ( $url ) {
			return sprintf(
				'<img class="%s" src="%s" alt="" width="%d" height="%d" loading="%s" decoding="async" referrerpolicy="no-referrer">',
				esc_attr( $class ),
				esc_url( $url ),
				(int) $size,
				(int) $size,
				$eager ? 'eager' : 'lazy'
			);
		}
		[ $mono, $hue ] = self::monogram( $channel['name'] );
		return sprintf( '<span class="%s cn-mono" style="--h:%d" aria-hidden="true">%s</span>', esc_attr( $class ), (int) $hue, esc_html( $mono ) );
	}

	/** Two-letter monogram + a stable hue for a channel's badge. */
	public static function monogram( $name ) {
		$words = preg_split( '/[\s\-–—:&|]+/u', preg_replace( '/^(the|late night with)\s+/i', '', $name ), -1, PREG_SPLIT_NO_EMPTY );
		$a     = mb_substr( $words[0] ?? $name, 0, 1 );
		$b     = isset( $words[1] ) ? mb_substr( $words[1], 0, 1 ) : mb_substr( $words[0] ?? '', 1, 1 );
		return [ mb_strtoupper( $a . $b ), crc32( $name ) % 360 ];
	}

	/**
	 * Field guide: a few evergreen Deprogrammer.org articles (biases, disinformation),
	 * rotating daily so the section doesn't feel frozen.
	 *
	 * @return WP_Post[]
	 */
	public static function field_guide( $count = 4 ) {
		$cat = get_category_by_slug( 'articles' );
		$ids = get_posts(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'cat'            => $cat ? $cat->term_id : 0,
				'no_found_rows'  => true,
			]
		);
		if ( ! $ids ) {
			return [];
		}
		// The same order all day, a new one tomorrow, without reseeding PHP's global random generator.
		$day = gmdate( 'Ymd' );
		usort( $ids, static fn( $a, $b ) => strcmp( md5( $day . ':' . $a ), md5( $day . ':' . $b ) ) );
		return array_map( 'get_post', array_slice( $ids, 0, $count ) );
	}
}
