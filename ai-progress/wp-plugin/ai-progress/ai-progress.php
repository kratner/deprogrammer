<?php
/**
 * FILE: ai-progress.php
 * PATH: ai-progress/wp-plugin/ai-progress/ai-progress.php
 *
 * Plugin Name: AI Progress to 2031
 * Description: Anthropic's capability index (AECI) over time, from its published chart, with the fitted trend projected month by month to 2031 under four scenarios. Renders any page with post meta _aip_page = 1. Same look as the Aid Cuts Tracker.
 * Version:     1.4.3
 * Author:      Deprogrammer Project
 * License:     GPL-2.0-or-later
 * Text Domain: ai-progress
 *
 * Data: data/progress.json, built by ai-progress/scripts/build-data.py from the hand-read
 * ai-progress/data/eci.json. The page reads fully without JavaScript (figures, scenarios,
 * milestones, the month-by-month table and sources are server-rendered); page.js draws the chart.
 */

defined( 'ABSPATH' ) || exit;

define( 'AIP_VERSION', '1.4.3' );
define( 'AIP_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIP_URL', plugin_dir_url( __FILE__ ) );

final class AIP_Page {
	const META = '_aip_page';

	const KOFI = 'https://ko-fi.com/deprogrammer'; // fallback when the network plugin isn't active

	public static function init() {
		add_filter( 'template_include', [ __CLASS__, 'template' ], 99 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'assets' ], 100 );
		add_action( 'wp_head', [ __CLASS__, 'share_meta' ], 2 );
		add_filter( 'wpseo_frontend_presenters', [ __CLASS__, 'drop_yoast_social' ] );
		add_filter( 'wpseo_metadesc', static fn( $d ) => self::is_page() ? self::description() : $d );
	}

	public static function support_url() {
		if ( class_exists( 'CN_Settings' ) && CN_Settings::get( 'support_url' ) ) {
			return (string) CN_Settings::get( 'support_url' );
		}
		return self::KOFI;
	}

	public static function end( $k ) {
		return (int) round( self::data()['scenarios'][ $k ]['end'] ?? 0 );
	}

	/** The hockey-stick figures: [ speed-up ratio as "2.2", points the newest model sits above the old pace ]. */
	public static function headline() {
		$d    = self::data();
		$tr   = $d['trend'] ?? [];
		$m    = $d['models'] ?? [];
		$last = $m ? end( $m ) : [];
		$old  = (float) ( $tr['value_at_break'] ?? 0 ) + (float) ( $tr['slope_before'] ?? 0 ) * ( (float) ( $last['t'] ?? 0 ) - (float) ( $tr['break_t'] ?? 0 ) );
		return [ number_format( (float) ( $tr['ratio'] ?? 0 ), 1 ), (int) round( (float) ( $last['score'] ?? 0 ) - $old ) ];
	}

	public static function share_title() {
		[ $x ] = self::headline();
		return "Anthropic's AI test scores are climbing {$x} times as fast as they were. Here's the chart.";
	}

	public static function description() {
		[ $x, $gap ] = self::headline();
		return "Anthropic's own test scores for its AI models rose in a straight line for almost two years. Since late 2025 they have climbed {$x} times as fast, and the newest model is {$gap} points above where the old pace would have put it. The chart, four paths to 2031, and the caveats.";
	}

	public static function share_text() {
		[ $x ] = self::headline();
		return "Anthropic's own AI test scores rose in a straight line for almost two years. Since late 2025 they have climbed {$x} times as fast:";
	}

	public static function image( $name ) {
		$f = AIP_DIR . "assets/share/{$name}.png";
		return AIP_URL . "assets/share/{$name}.png?v=" . ( file_exists( $f ) ? filemtime( $f ) : 0 );
	}

	public static function drop_yoast_social( $presenters ) {
		if ( ! self::is_page() ) {
			return $presenters;
		}
		return array_values( array_filter( $presenters, static fn( $p ) => ! preg_match( '/Open_Graph|Twitter/', get_class( $p ) ) ) );
	}

	public static function share_meta() {
		if ( ! self::is_page() ) {
			return;
		}
		$url   = get_permalink( get_queried_object() );
		$title = self::share_title();
		$desc  = self::description();
		$img   = self::image( 'og' );
		$alt   = 'Deprogrammer Project: ' . $title . ' Chart of Anthropic\'s AI test scores, 2024 to 2026: a straight line, then a steeper climb since late 2025.';
		$tags  = [
			[ 'property', 'og:type', 'article' ],
			[ 'property', 'og:site_name', get_bloginfo( 'name' ) ],
			[ 'property', 'og:url', $url ],
			[ 'property', 'og:title', $title ],
			[ 'property', 'og:description', $desc ],
			[ 'property', 'og:image', $img ],
			[ 'property', 'og:image:secure_url', $img ],
			[ 'property', 'og:image:type', 'image/png' ],
			[ 'property', 'og:image:width', '1200' ],
			[ 'property', 'og:image:height', '630' ],
			[ 'property', 'og:image:alt', $alt ],
			[ 'property', 'og:locale', 'en_US' ],
			[ 'property', 'article:modified_time', gmdate( 'c', strtotime( (string) ( self::data()['built'] ?? 'now' ) ) ) ],
			[ 'name', 'twitter:card', 'summary_large_image' ],
			[ 'name', 'twitter:title', $title ],
			[ 'name', 'twitter:description', $desc ],
			[ 'name', 'twitter:image', $img ],
			[ 'name', 'twitter:image:alt', $alt ],
		];
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			$tags[] = [ 'name', 'description', $desc ];
		}
		echo "\n<!-- AI Progress share tags -->\n";
		foreach ( $tags as $t ) {
			printf( '<meta %s="%s" content="%s">' . "\n", esc_attr( $t[0] ), esc_attr( $t[1] ), esc_attr( $t[2] ) );
		}
	}

	public static function is_page() {
		return is_page() && (bool) get_post_meta( get_queried_object_id(), self::META, true );
	}

	public static function data() {
		static $data = null;
		if ( null === $data ) {
			$raw  = file_exists( AIP_DIR . 'data/progress.json' ) ? file_get_contents( AIP_DIR . 'data/progress.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$data = $raw ? json_decode( $raw, true ) : [];
		}
		return is_array( $data ) ? $data : [];
	}

	public static function data_version() {
		$f = AIP_DIR . 'data/progress.json';
		return AIP_VERSION . '.' . ( file_exists( $f ) ? filemtime( $f ) : 0 );
	}

	public static function template( $template ) {
		if ( self::is_page() ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			return AIP_DIR . 'templates/page.php';
		}
		return $template;
	}

	public static function assets() {
		if ( ! self::is_page() ) {
			return;
		}
		foreach ( wp_styles()->queue as $handle ) {
			if ( ! in_array( $handle, [ 'admin-bar', 'dashicons' ], true ) ) {
				wp_dequeue_style( $handle );
			}
		}
		wp_enqueue_style( 'aip-inter', 'https://fonts.googleapis.com/css2?family=Inter:wght@400..800&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'ai-progress', AIP_URL . 'assets/page.css', [ 'aip-inter' ], AIP_VERSION );
		// The site's accent colors, when the Scrim theme provides them (Site Editor palette, #110).
		$brand = (array) apply_filters( 'scrim_site_brand', [] );
		$hex   = static fn( $c ) => is_string( $c ) && preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c ) ? $c : '';
		$lite  = $hex( $brand['accent'] ?? '' );
		$dark  = $hex( $brand['accent_dark'] ?? '' ) ?: $lite;
		if ( '' !== $lite ) {
			wp_add_inline_style( 'ai-progress', ':root{--act-accent:' . $lite . ';}@media (prefers-color-scheme: dark){:root:not([data-theme="light"]){--act-accent:' . $dark . ';}}:root[data-theme="dark"]{--act-accent:' . $dark . ';}' );
		}
		wp_enqueue_script( 'ai-progress', AIP_URL . 'assets/page.js', [], AIP_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
		wp_localize_script(
			'ai-progress',
			'AIP',
			[
				'data'  => AIP_URL . 'data/progress.json?v=' . rawurlencode( self::data_version() ),
				'share' => [
					'url'   => get_permalink( get_queried_object() ),
					'title' => self::share_title(),
					'text'  => self::share_text(),
					'ig'    => self::image( 'ig' ),
				],
			]
		);
	}
}
AIP_Page::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * AI Progress page.
	 */
	final class AIP_CLI {
		/**
		 * Create the page (draft unless --publish), or report the existing one.
		 *
		 * ## OPTIONS
		 * [--slug=<slug>]
		 * : Page slug. Default: ai-progress
		 * [--title=<title>]
		 * : Page title. Default: AI Progress to 2031
		 * [--publish]
		 * : Publish it straight away.
		 */
		public function page( $args, $assoc ) {
			$found = get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => AIP_Page::META, 'meta_value' => '1', 'numberposts' => 1 ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( $found ) {
				WP_CLI::success( sprintf( 'Page exists: #%d %s (%s)', $found[0]->ID, get_permalink( $found[0] ), $found[0]->post_status ) );
				return;
			}
			$id = wp_insert_post(
				[
					'post_type'    => 'page',
					'post_status'  => isset( $assoc['publish'] ) ? 'publish' : 'draft',
					'post_name'    => $assoc['slug'] ?? 'ai-progress',
					'post_title'   => $assoc['title'] ?? 'AI Progress to 2031',
					'post_content' => '',
					'meta_input'   => [ AIP_Page::META => '1' ],
				],
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::error( $id );
			}
			WP_CLI::success( sprintf( 'Created page #%d %s', $id, get_permalink( $id ) ) );
		}
	}
	WP_CLI::add_command( 'ai-progress', 'AIP_CLI' );
}
