<?php
/**
 * FILE: aid-cuts-tracker.php
 * PATH: aid-tracker/wp-plugin/aid-cuts-tracker/aid-cuts-tracker.php
 *
 * Plugin Name: Aid Cuts Tracker
 * Description: Projected vs estimated deaths from the 2025 US foreign-aid cuts (Lancet 2025 projection, independent estimates, counted deaths), with a timeline to 2030 and a world heat map. Renders any page with post meta _act_page = 1.
 * Version:     1.0.0
 * Author:      Deprogrammer Project
 * License:     GPL-2.0-or-later
 * Text Domain: aid-cuts-tracker
 *
 * Data: data/tracker.json, built by aid-tracker/scripts/build-data.py (USAspending.gov,
 * World Bank, and the hand-checked aid-tracker/data/estimates.json). The page works
 * without JavaScript: the headline figures, estimates and sources are server-rendered,
 * and tracker.js adds the timeline, live projection counter and map.
 */

defined( 'ABSPATH' ) || exit;

define( 'ACT_VERSION', '1.0.0' );
define( 'ACT_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACT_URL', plugin_dir_url( __FILE__ ) );

final class ACT_Page {
	const META = '_act_page';

	public static function init() {
		add_filter( 'template_include', [ __CLASS__, 'template' ], 99 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'assets' ], 100 );
	}

	public static function is_page() {
		return is_page() && (bool) get_post_meta( get_queried_object_id(), self::META, true );
	}

	/** The built data file, decoded once per request. */
	public static function data() {
		static $data = null;
		if ( null === $data ) {
			$raw  = file_exists( ACT_DIR . 'data/tracker.json' ) ? file_get_contents( ACT_DIR . 'data/tracker.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$data = $raw ? json_decode( $raw, true ) : [];
		}
		return is_array( $data ) ? $data : [];
	}

	public static function data_version() {
		$f = ACT_DIR . 'data/tracker.json';
		return ACT_VERSION . '.' . ( file_exists( $f ) ? filemtime( $f ) : 0 );
	}

	public static function template( $template ) {
		if ( self::is_page() ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			return ACT_DIR . 'templates/tracker.php';
		}
		return $template;
	}

	public static function assets() {
		if ( ! self::is_page() ) {
			return;
		}
		// Drop theme and block styles; this page brings its own.
		foreach ( wp_styles()->queue as $handle ) {
			if ( ! in_array( $handle, [ 'admin-bar', 'dashicons' ], true ) ) {
				wp_dequeue_style( $handle );
			}
		}
		wp_enqueue_style( 'act-inter', 'https://fonts.googleapis.com/css2?family=Inter:wght@400..800&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'aid-cuts-tracker', ACT_URL . 'assets/tracker.css', [ 'act-inter' ], ACT_VERSION );
		wp_enqueue_script( 'act-d3', ACT_URL . 'assets/vendor/d3.min.js', [], '7.9.0', [ 'strategy' => 'defer', 'in_footer' => true ] );
		wp_enqueue_script( 'act-topojson', ACT_URL . 'assets/vendor/topojson-client.min.js', [ 'act-d3' ], '3.1.0', [ 'strategy' => 'defer', 'in_footer' => true ] );
		wp_enqueue_script( 'aid-cuts-tracker', ACT_URL . 'assets/tracker.js', [ 'act-d3', 'act-topojson' ], ACT_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
		wp_localize_script(
			'aid-cuts-tracker',
			'ACT',
			[
				'data'  => ACT_URL . 'data/tracker.json?v=' . rawurlencode( self::data_version() ),
				'world' => ACT_URL . 'assets/vendor/countries-110m.json',
			]
		);
	}
}
ACT_Page::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * Aid Cuts Tracker.
	 */
	final class ACT_CLI {
		/**
		 * Create the tracker page (draft unless --publish), or report the existing one.
		 *
		 * ## OPTIONS
		 * [--slug=<slug>]
		 * : Page slug. Default: aid-cuts
		 * [--title=<title>]
		 * : Page title. Default: The Cost of the Aid Cuts
		 * [--publish]
		 * : Publish it straight away.
		 */
		public function page( $args, $assoc ) {
			$found = get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => ACT_Page::META, 'meta_value' => '1', 'numberposts' => 1 ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( $found ) {
				WP_CLI::success( sprintf( 'Page exists: #%d %s (%s)', $found[0]->ID, get_permalink( $found[0] ), $found[0]->post_status ) );
				return;
			}
			$id = wp_insert_post(
				[
					'post_type'    => 'page',
					'post_status'  => isset( $assoc['publish'] ) ? 'publish' : 'draft',
					'post_name'    => $assoc['slug'] ?? 'aid-cuts',
					'post_title'   => $assoc['title'] ?? 'The Cost of the Aid Cuts',
					'post_content' => '',
					'meta_input'   => [ ACT_Page::META => '1' ],
				],
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::error( $id );
			}
			WP_CLI::success( sprintf( 'Created page #%d %s', $id, get_permalink( $id ) ) );
		}
	}
	WP_CLI::add_command( 'aid-tracker', 'ACT_CLI' );
}
