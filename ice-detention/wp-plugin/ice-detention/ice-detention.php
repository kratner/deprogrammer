<?php
/**
 * FILE: ice-detention.php
 * PATH: ice-detention/wp-plugin/ice-detention/ice-detention.php
 *
 * Plugin Name: The Human Cost of Mass Detention
 * Description: Habeas corpus petitions from people in immigration detention, deaths in ICE custody and the number of people held, 2024 to 2026, month by month. Renders any page with post meta _icd_page = 1. Same look as the Aid Cuts Tracker and AI Progress pages.
 * Version:     1.2.0
 * Author:      Deprogrammer Project
 * License:     GPL-2.0-or-later
 * Text Domain: ice-detention
 *
 * Data: data/ice-data.json, built by ice-detention/scripts/build-data.py from the hand-entered
 * ice-detention/data/ice.json. The page reads fully without JavaScript (figures, the yearly
 * deaths bars, the month-by-month table and sources are server-rendered); page.js draws the charts.
 */

defined( 'ABSPATH' ) || exit;

define( 'ICD_VERSION', '1.2.0' );
define( 'ICD_DIR', plugin_dir_path( __FILE__ ) );
define( 'ICD_URL', plugin_dir_url( __FILE__ ) );

final class ICD_Page {
	const META = '_icd_page';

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

	public static function h( $k ) {
		return self::data()['headline'][ $k ] ?? 0;
	}

	public static function n( $k ) {
		return number_format( (float) self::h( $k ) );
	}

	public static function share_title() {
		return sprintf( 'People in ICE detention filed %s habeas petitions last year, up from %s. Deaths in custody tripled.', self::n( 'habeas_fy26' ), self::n( 'habeas_fy24' ) );
	}

	public static function description() {
		return sprintf(
			'People held by ICE filed %1$s habeas corpus petitions in fiscal 2026, asking federal judges to review their detention, up from %2$s two years earlier. %3$s people died in ICE custody in 2025 and %4$s in 2026, against %5$s in 2024. Month by month, with sources.',
			self::n( 'habeas_fy26' ),
			self::n( 'habeas_fy24' ),
			self::n( 'deaths_2025' ),
			self::n( 'deaths_2026' ),
			self::n( 'deaths_2024' )
		);
	}

	public static function share_text() {
		return sprintf( 'Habeas petitions from people in ICE detention: %1$s in fiscal 2024, %2$s in fiscal 2026. Deaths in custody: %3$s in 2024, %4$s in 2026:', self::n( 'habeas_fy24' ), self::n( 'habeas_fy26' ), self::n( 'deaths_2024' ), self::n( 'deaths_2026' ) );
	}

	public static function image( $name ) {
		$f = ICD_DIR . "assets/share/{$name}.png";
		return ICD_URL . "assets/share/{$name}.png?v=" . ( file_exists( $f ) ? filemtime( $f ) : 0 );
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
		$alt   = 'Deprogrammer Project: ' . $title . ' Chart of four lines, each compared with its 2024 level: habeas petitions up 233 times, deaths in custody 2.2 times, people booked into detention 1.8 times, people held 1.7 times.';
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
		echo "\n<!-- ICE Detention share tags -->\n";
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
			$raw  = file_exists( ICD_DIR . 'data/ice-data.json' ) ? file_get_contents( ICD_DIR . 'data/ice-data.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$data = $raw ? json_decode( $raw, true ) : [];
		}
		return is_array( $data ) ? $data : [];
	}

	public static function data_version() {
		$f = ICD_DIR . 'data/ice-data.json';
		return ICD_VERSION . '.' . ( file_exists( $f ) ? filemtime( $f ) : 0 );
	}

	public static function template( $template ) {
		if ( self::is_page() ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			return ICD_DIR . 'templates/page.php';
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
		wp_enqueue_style( 'icd-inter', 'https://fonts.googleapis.com/css2?family=Inter:wght@400..800&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'ice-detention', ICD_URL . 'assets/page.css', [ 'icd-inter' ], ICD_VERSION );
		// The site's accent colors, when the Scrim theme provides them (Site Editor palette, #110).
		$brand = (array) apply_filters( 'scrim_site_brand', [] );
		$hex   = static fn( $c ) => is_string( $c ) && preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c ) ? $c : '';
		$lite  = $hex( $brand['accent'] ?? '' );
		$dark  = $hex( $brand['accent_dark'] ?? '' ) ?: $lite;
		if ( '' !== $lite ) {
			wp_add_inline_style( 'ice-detention', ':root{--act-accent:' . $lite . ';}@media (prefers-color-scheme: dark){:root:not([data-theme="light"]){--act-accent:' . $dark . ';}}:root[data-theme="dark"]{--act-accent:' . $dark . ';}' );
		}
		wp_enqueue_script( 'ice-detention', ICD_URL . 'assets/page.js', [], ICD_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
		wp_localize_script(
			'ice-detention',
			'ICD',
			[
				'data'  => ICD_URL . 'data/ice-data.json?v=' . rawurlencode( self::data_version() ),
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
ICD_Page::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * ICE Detention page.
	 */
	final class ICD_CLI {
		/**
		 * Create the page (draft unless --publish), or report the existing one.
		 *
		 * ## OPTIONS
		 * [--slug=<slug>]
		 * : Page slug. Default: mass-detention
		 * [--title=<title>]
		 * : Page title. Default: The Human Cost of Mass Detention
		 * [--publish]
		 * : Publish it straight away.
		 */
		public function page( $args, $assoc ) {
			$found = get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => ICD_Page::META, 'meta_value' => '1', 'numberposts' => 1 ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( $found ) {
				WP_CLI::success( sprintf( 'Page exists: #%d %s (%s)', $found[0]->ID, get_permalink( $found[0] ), $found[0]->post_status ) );
				return;
			}
			$id = wp_insert_post(
				[
					'post_type'    => 'page',
					'post_status'  => isset( $assoc['publish'] ) ? 'publish' : 'draft',
					'post_name'    => $assoc['slug'] ?? 'mass-detention',
					'post_title'   => $assoc['title'] ?? 'The Human Cost of Mass Detention',
					'post_content' => '',
					'meta_input'   => [ ICD_Page::META => '1' ],
				],
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::error( $id );
			}
			WP_CLI::success( sprintf( 'Created page #%d %s', $id, get_permalink( $id ) ) );
		}
	}
	WP_CLI::add_command( 'ice-detention', 'ICD_CLI' );
}
