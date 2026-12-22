<?php
/**
 * Scrim functions and definitions.
 *
 * @link https://developer.wordpress.org/themes/basics/theme-functions/
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.1.0
 */

if ( ! function_exists( 'scrim_post_format_setup' ) ) :
	/**
	 * Adds theme support for post formats.
	 *
	 * @since Scrim 0.1.0
	 *
	 * @return void
	 */
	function scrim_post_format_setup() {
		add_theme_support( 'post-formats', array( 'aside', 'audio', 'chat', 'gallery', 'image', 'link', 'quote', 'status', 'video' ) );
	}
endif;
add_action( 'after_setup_theme', 'scrim_post_format_setup' );

if ( ! function_exists( 'scrim_editor_style' ) ) :
	/**
	 * Enqueues editor-style.css in the editors.
	 *
	 * @since Scrim 0.1.0
	 *
	 * @return void
	 */
	function scrim_editor_style() {
		add_editor_style( 'assets/css/editor-style.css' );
	}
endif;
add_action( 'after_setup_theme', 'scrim_editor_style' );

if ( ! function_exists( 'scrim_enqueue_styles' ) ) :
	/**
	 * Enqueues the theme stylesheet on the front.
	 *
	 * @since Scrim 0.1.0
	 *
	 * @return void
	 */
	function scrim_enqueue_styles() {
		$suffix = SCRIPT_DEBUG ? '' : '.min';
		$src    = 'style' . $suffix . '.css';

		wp_enqueue_style(
			'scrim-style',
			get_parent_theme_file_uri( $src ),
			array(),
			wp_get_theme()->get( 'Version' )
		);
		wp_style_add_data(
			'scrim-style',
			'path',
			get_parent_theme_file_path( $src )
		);
	}
endif;
add_action( 'wp_enqueue_scripts', 'scrim_enqueue_styles' );

if ( ! function_exists( 'scrim_block_styles' ) ) :
	/**
	 * Registers custom block styles.
	 *
	 * @since Scrim 0.1.0
	 *
	 * @return void
	 */
	function scrim_block_styles() {
		register_block_style(
			'core/list',
			array(
				'name'         => 'checkmark-list',
				'label'        => __( 'Checkmark', 'scrim' ),
				'inline_style' => '
				ul.is-style-checkmark-list {
					list-style-type: "\2713";
				}

				ul.is-style-checkmark-list li {
					padding-inline-start: 1ch;
				}',
			)
		);

		/* A Cover whose picture stays put behind the whole page while the text scrolls
		   (0.4.3, Keith 2026-12-15). CSS: assets/css/scrim.css, "Fixed backdrop". */
		register_block_style(
			'core/cover',
			array(
				'name'  => 'scrim-backdrop',
				'label' => __( 'Fixed backdrop', 'scrim' ),
			)
		);
	}
endif;
add_action( 'init', 'scrim_block_styles' );

if ( ! function_exists( 'scrim_pattern_categories' ) ) :
	/**
	 * Registers pattern categories.
	 *
	 * @since Scrim 0.1.0
	 *
	 * @return void
	 */
	function scrim_pattern_categories() {

		register_block_pattern_category(
			'scrim_page',
			array(
				'label'       => __( 'Pages', 'scrim' ),
				'description' => __( 'A collection of full page layouts.', 'scrim' ),
			)
		);

		register_block_pattern_category(
			'scrim_post-format',
			array(
				'label'       => __( 'Post formats', 'scrim' ),
				'description' => __( 'A collection of post format patterns.', 'scrim' ),
			)
		);
	}
endif;
add_action( 'init', 'scrim_pattern_categories' );

if ( ! function_exists( 'scrim_register_block_bindings' ) ) :
	/**
	 * Registers the post format block binding source.
	 *
	 * @since Scrim 0.1.0
	 *
	 * @return void
	 */
	function scrim_register_block_bindings() {
		register_block_bindings_source(
			'scrim/format',
			array(
				'label'              => _x( 'Post format name', 'Label for the block binding placeholder in the editor', 'scrim' ),
				'get_value_callback' => 'scrim_format_binding',
			)
		);
	}
endif;
add_action( 'init', 'scrim_register_block_bindings' );

if ( ! function_exists( 'scrim_format_binding' ) ) :
	/**
	 * Callback function for the post format name block binding source.
	 *
	 * @since Scrim 0.1.0
	 *
	 * @return string|void Post format name, or nothing if the format is 'standard'.
	 */
	function scrim_format_binding() {
		$post_format_slug = get_post_format();

		if ( $post_format_slug && 'standard' !== $post_format_slug ) {
			return get_post_format_string( $post_format_slug );
		}
	}
endif;

/* ---------------------------------------------------------------------------------------
 * Scrim additions (0.1.0). Keith, 2026-12-13: "start the Scrim theme" (#98): Deprogrammer
 * is the first brand, set from the Site Editor (logo, colors, fonts, the Deprogrammer
 * style preset), and the theme works with the Scrim engine plugin (Channel Network).
 * ------------------------------------------------------------------------------------- */

/* Translations: languages/scrim.pot is the template; scrim-<locale>.mo files go beside it. */
add_action(
	'after_setup_theme',
	function () {
		load_theme_textdomain( 'scrim', get_template_directory() . '/languages' );
	}
);

/* The header and footer show the site logo; a site with no logo shows its name instead. */
add_filter(
	'render_block_core/site-logo',
	function ( $html ) {
		if ( '' !== trim( (string) $html ) ) {
			return $html;
		}
		return '<p class="wp-block-site-title scrim-site-name"><a href="' . esc_url( home_url( '/' ) ) . '" rel="home">' . esc_html( get_bloginfo( 'name' ) ) . '</a></p>';
	}
);

/* The footer credit ("Made with Scrim · A Four Ounces project") follows the engine's
   Footer credit setting, so one switch turns it off everywhere. Keith, 2026-12-12: visible
   by default, and the site owner can turn it off. */
add_filter(
	'render_block_core/paragraph',
	function ( $html, $block ) {
		if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'scrim-credit' ) ) {
			return $html;
		}
		if ( class_exists( 'CN_Settings' ) && ! CN_Settings::get( 'credit' ) ) {
			return '';
		}
		return $html;
	},
	10,
	2
);

/* A logo with no stored size (an SVG uploaded without an SVG plugin) would fill the
   header. Give it a sensible width; a logo with a size keeps the block's own width. */
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_add_inline_style( 'scrim-style', '.wp-block-site-logo img:not([width]){width:min(100%,300px);height:auto}' );
	},
	20
);

/**
 * The Scrim engine plugin (#98, 0.2.0): overlays, Scrim Studio, the abilities, CLI and MCP live
 * in the plugin, so they survive a theme switch. Until it's active, admins get a notice with a
 * one-click Activate link (or where to get it, if it isn't installed).
 */
function scrim_theme_engine_notice() {
	if ( class_exists( 'Scrim_Model' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$file = 'scrim/scrim.php';
	if ( file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
		$url  = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Activate Scrim', 'scrim' ) . '</a>';
	} else {
		$link = esc_html__( 'Install it from the Scrim download (it comes with the theme).', 'scrim' );
	}
	printf(
		'<div class="notice notice-info"><p>%s %s</p></div>',
		esc_html__( 'The Scrim theme works with the Scrim plugin, which runs the video overlays, Scrim Studio, WP-CLI and MCP.', 'scrim' ),
		$link // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	);
}
add_action( 'admin_notices', 'scrim_theme_engine_notice' );

/* The video wall takes its accent colors from the Site Editor palette (0.4.0, #110). */
require_once get_template_directory() . '/inc/brand.php';

/* The video wall's look for the whole site: tokens, light/dark, header and footer (0.4.0, #110). */
require_once get_template_directory() . '/inc/chrome.php';

/* The site's menus, submenus and sections; adopting the previous theme's menus (0.4.0, #110). */
require_once get_template_directory() . '/inc/menus.php';

/* Title card: a post's title drawn as a card in real type (0.4.5, kratner/planning #125). */
require_once get_template_directory() . '/inc/title-card.php';

/* One-time steps when the theme updates (0.4.0: the old Deprogrammer preset → the new one). */
require_once get_template_directory() . '/inc/upgrade.php';
