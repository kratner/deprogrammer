<?php
/**
 * Guided tour (kratner/planning #105, plugin 1.19.0).
 *
 * Keith, 2026-12-12: "The theme should offer new users a step-by-step walkthrough to help
 * them get the them up and running while pointing out the various features. The walkthrough
 * should be available to users if they want to launch it (could be a question mark or icon
 * of a character walking, something representing guided walkthrough; a question mark might
 * make users expect a help screen. We'll need help screens as well.)"
 *
 * - Steps come from the 'scrim_tour_steps' filter, so the host (Channel Network today, the
 *   Scrim theme later) adds its own. A step: id, order, title, text, screen (where it runs:
 *   [ 'page' => admin page slug, 'tab' => optional ] or 'any'), url (where Next goes to show
 *   it), target (CSS selector of the real control; none = centered), and optional link
 *   [ label, url ].
 * - Launcher: a walking figure in the toolbar (admin bar, front and back) and in Studio's
 *   header. Not a question mark: that is for help (#106).
 * - Progress is per user (user meta): status new | running | paused | done | dismissed, and
 *   the current step. A first-run notice offers the tour until it is started or dismissed.
 * - All text is translatable here; the script gets it from the boot data (#104).
 * - Reachable from MCP / WP-CLI: abilities scrim/tour-status and scrim/tour-reset,
 *   `wp scrim tour status|reset`.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Tour {

	const META = 'scrim_tour';

	const ICON = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="14" cy="4.2" r="1.9"/><path d="M13.2 8.2 11 14.2"/><path d="M11 14.2 8 21"/><path d="M11 14.2l3.2 3 .9 3.8"/><path d="M12.8 9.4 9 11.6"/><path d="M12.8 9.4l3.4 2.4"/></g></svg>';

	public static function init() {
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
		add_action( 'admin_bar_menu', [ __CLASS__, 'admin_bar' ], 80 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'front_css' ] );
		add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	public static function can() {
		return current_user_can( 'manage_options' );
	}

	/** The steps, in order. */
	public static function steps() {
		$core = [
			[
				'id'     => 'welcome',
				'order'  => 0,
				'title'  => __( 'Welcome! Let’s set up your video wall', 'scrim' ),
				'text'   => __( 'This short tour points at the controls you’ll use most: where the videos come from, what visitors can send you, the hero at the top of the page, and overlays in Scrim Studio. It takes about three minutes. Leave whenever you like: the walking figure in the toolbar picks up where you stopped.', 'scrim' ),
				'screen' => 'any',
			],
			[
				'id'     => 'studio-home',
				'order'  => 70,
				'title'  => __( 'Scrim Studio: your page as a wall', 'scrim' ),
				'text'   => __( 'Every video on the page, in page order. Drag to reorder where a section allows it, pin with the pin button, and double-click a video (or use its pencil) to give it overlays.', 'scrim' ),
				'screen' => [ 'page' => Scrim_Studio::PAGE ],
				'url'    => admin_url( 'admin.php?page=' . Scrim_Studio::PAGE ),
				'target' => '.sst-main',
			],
			[
				'id'     => 'studio-overlays',
				'order'  => 80,
				'title'  => __( 'Where overlays can go', 'scrim' ),
				'text'   => __( 'YouTube doesn’t allow anything over its player, so on a YouTube video your panes show beside it, in the band under the video. Panes can sit over the picture only on a Scrim video: a file this site plays itself, like the ones in the Showcase.', 'scrim' ),
				'screen' => [ 'page' => Scrim_Studio::PAGE ],
				'url'    => admin_url( 'admin.php?page=' . Scrim_Studio::PAGE ),
				'target' => '.sst-wgrid[data-sec="showcase"]',
			],
			[
				'id'     => 'finish',
				'order'  => 1000,
				// The heading is hidden on this step; the title still names it in the step list and for screen readers.
				'title'      => __( 'Finish', 'scrim' ),
				'hide_title' => true,
				'text'       => __( 'View your page to see it live. Take the tour again any time by clicking “Guided tour” in the top menu bar.', 'scrim' ),
				'screen' => 'any',
				'link'   => [ __( 'Open the page', 'scrim' ), (string) apply_filters( 'scrim_tour_site_url', home_url( '/' ) ) ],
			],
		];
		$steps = (array) apply_filters( 'scrim_tour_steps', $core );
		$out   = [];
		foreach ( $steps as $s ) {
			if ( ! is_array( $s ) || empty( $s['id'] ) || empty( $s['title'] ) ) {
				continue;
			}
			$out[] = [
				'id'     => sanitize_key( $s['id'] ),
				'order'  => (int) ( $s['order'] ?? 500 ),
				'title'  => (string) $s['title'],
				'text'   => (string) ( $s['text'] ?? '' ),
				'screen' => $s['screen'] ?? 'any',
				'url'    => isset( $s['url'] ) ? esc_url_raw( $s['url'] ) : '',
				'target' => (string) ( $s['target'] ?? '' ),
				'link'   => isset( $s['link'][0], $s['link'][1] ) ? [ (string) $s['link'][0], esc_url_raw( $s['link'][1] ) ] : null,
				'hide_title' => ! empty( $s['hide_title'] ),
			];
		}
		usort( $out, static fn( $a, $b ) => $a['order'] <=> $b['order'] );
		return $out;
	}

	/** One user's progress. */
	public static function state( $user = 0 ) {
		$user = $user ?: get_current_user_id();
		$s    = get_user_meta( $user, self::META, true );
		$s    = is_array( $s ) ? $s : [];
		$ok   = [ 'new', 'running', 'paused', 'done', 'dismissed' ];
		return [
			'status' => in_array( $s['status'] ?? '', $ok, true ) ? $s['status'] : 'new',
			'step'   => sanitize_key( $s['step'] ?? '' ),
		];
	}

	public static function save_state( $status, $step = '', $user = 0 ) {
		$user = $user ?: get_current_user_id();
		$ids  = array_column( self::steps(), 'id' );
		$st   = [ 'status' => $status, 'step' => in_array( $step, $ids, true ) ? $step : ( $ids[0] ?? '' ) ];
		update_user_meta( $user, self::META, $st );
		return self::state( $user );
	}

	public static function reset( $user = 0 ) {
		delete_user_meta( $user ?: get_current_user_id(), self::META );
		return self::state( $user );
	}

	private static function strings() {
		return [
			'tour'      => __( 'Guided tour', 'scrim' ),
			'next'      => __( 'Next', 'scrim' ),
			'back'      => __( 'Back', 'scrim' ),
			'done'      => __( 'Done', 'scrim' ),
			'close'     => __( 'Close the tour (it waits where you stopped)', 'scrim' ),
			'end'       => __( 'End the tour', 'scrim' ),
			/* translators: 1: step number, 2: number of steps */
			'of'        => __( 'Step %1$d of %2$d', 'scrim' ),
			'steps'     => __( 'All steps', 'scrim' ),
			'resume'    => __( 'Resume the tour', 'scrim' ),
			'restart'   => __( 'Start over', 'scrim' ),
			'missing'   => __( 'This control isn’t on the screen right now; it may appear once there is something to show.', 'scrim' ),
			'loading'   => __( 'Opening the next screen…', 'scrim' ),
		];
	}

	private static function boot() {
		return [
			'steps'   => self::steps(),
			'state'   => self::state(),
			'rest'    => esc_url_raw( rest_url( 'scrim/v1/tour' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'icon'    => self::ICON,
			'text'    => self::strings(),
		];
	}

	public static function enqueue() {
		if ( ! self::can() ) {
			return;
		}
		$v = SCRIM_VERSION;
		$u = SCRIM_URL . 'assets/';
		wp_enqueue_style( 'scrim-tour', $u . 'tour.css', [], $v );
		wp_enqueue_script( 'scrim-tour', $u . 'tour.js', [], $v, false ); // in the head, so Studio sees ScrimTourBoot when it draws its header
		wp_add_inline_script( 'scrim-tour', 'window.ScrimTourBoot = ' . wp_json_encode( self::boot() ) . ';', 'before' );
	}

	/** The toolbar icon needs its style on the front end too. */
	public static function front_css() {
		if ( self::can() && is_admin_bar_showing() ) {
			wp_enqueue_style( 'scrim-tour', SCRIM_URL . 'assets/tour.css', [], SCRIM_VERSION );
		}
	}

	/** The launcher. On the front end it opens the tour in wp-admin. */
	public static function admin_bar( $bar ) {
		if ( ! self::can() ) {
			return;
		}
		$st    = self::state();
		$label = in_array( $st['status'], [ 'running', 'paused' ], true ) ? __( 'Resume the tour', 'scrim' ) : __( 'Guided tour', 'scrim' );
		$bar->add_node( [
			'id'    => 'scrim-tour',
			'title' => '<span class="ab-icon scrim-tour-ab-icon">' . self::ICON . '</span><span class="ab-label">' . esc_html( $label ) . '</span>',
			'href'  => admin_url( 'index.php?scrim_tour=start' ),
			'meta'  => [ 'title' => __( 'Guided tour: a step-by-step walk through setting up your site', 'scrim' ), 'class' => 'scrim-tour-ab' ],
		] );
	}

	/** First run: offer the tour on the dashboard and the plugin's own screens. */
	public static function notice() {
		if ( ! self::can() || 'new' !== self::state()['status'] ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( 'dashboard' !== $id && false === strpos( $id, 'scrim' ) && false === strpos( $id, 'scrim' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info scrim-tour-notice"><p><span class="scrim-tour-notice-icon">%1$s</span> <strong>%2$s</strong> %3$s</p><p><button type="button" class="button button-primary" data-scrim-tour="start">%4$s</button> <button type="button" class="button-link" data-scrim-tour="dismiss">%5$s</button></p></div>',
			self::ICON, // phpcs:ignore WordPress.Security.EscapeOutput -- a constant.
			esc_html__( 'New here?', 'scrim' ),
			esc_html__( 'A short guided tour shows you how to set up your video wall, step by step, pointing at each control. About three minutes.', 'scrim' ),
			esc_html__( 'Take the tour', 'scrim' ),
			esc_html__( 'Not now (the walking figure in the toolbar starts it any time)', 'scrim' )
		);
	}

	public static function routes() {
		register_rest_route( 'scrim/v1', '/tour', [
			[
				'methods'             => 'GET',
				'permission_callback' => [ __CLASS__, 'can' ],
				'callback'            => static fn() => self::state(),
			],
			[
				'methods'             => 'POST',
				'permission_callback' => [ __CLASS__, 'can' ],
				'args'                => [
					'status' => [ 'type' => 'string', 'enum' => [ 'new', 'running', 'paused', 'done', 'dismissed' ], 'required' => true ],
					'step'   => [ 'type' => 'string', 'pattern' => '^[a-z0-9_-]{0,40}$', 'default' => '' ],
				],
				'callback'            => static fn( $r ) => 'new' === $r['status'] ? self::reset() : self::save_state( $r['status'], (string) $r['step'] ),
			],
		] );
	}
}
