<?php
/**
 * FILE: chrome.php
 * PATH: network/wp-theme/scrim/inc/chrome.php
 *
 * The video wall's look for the whole site (theme 0.4.0, kratner/planning #110).
 * Keith, 2026-12-14: "the rest of the site adopts the wall's look".
 *
 * - Loads assets/css/scrim.css (the wall's tokens and chrome) on the site and in the editor.
 * - Light/dark: an inline <head> script applies the visitor's saved choice before first paint;
 *   assets/js/scrim.js runs the toggle. The choice is localStorage "cn-theme", the wall's key,
 *   so one choice covers every page.
 * - Text on the accent color: white or near-black, whichever reads better, worked out from the
 *   palette's Accent and Accent (dark mode) colors.
 * - Four server-rendered blocks for the header and footer, so they look like the wall's bar:
 *   scrim/logo, scrim/site-menu, scrim/theme-toggle and scrim/footer.
 * - The site menu is handed to the wall (scrim_wall_site_menu), which prints it in its own bar:
 *   one menu, edited in Appearance → Editor → Navigation, on every page.
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.4.0
 */

defined( 'ABSPATH' ) || exit;

/** True on the video wall page, which brings its own look (the Scrim plugin's CN_Page). */
function scrim_is_wall_page() {
	return class_exists( 'CN_Page' ) && CN_Page::is_network_page();
}

/* ---------- Styles and scripts ---------- */

add_action(
	'after_setup_theme',
	function () {
		add_editor_style( 'assets/css/scrim.css' );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		// Version + file time, so an edited file is never served from an old cache.
		$v   = wp_get_theme( get_template() )->get( 'Version' );
		$css = get_template_directory() . '/assets/css/scrim.css';
		wp_enqueue_style( 'scrim-chrome', get_template_directory_uri() . '/assets/css/scrim.css', [ 'scrim-style' ], $v . '.' . (int) @filemtime( $css ) );
		wp_add_inline_style( 'scrim-chrome', scrim_accent_ink_css() );
		wp_enqueue_script( 'scrim-chrome', get_template_directory_uri() . '/assets/js/scrim.js', [], $v, [ 'strategy' => 'defer', 'in_footer' => true ] );
	}
);

/* Apply the saved light/dark choice before first paint (no flash). The wall prints its own. */
add_action(
	'wp_head',
	function () {
		if ( scrim_is_wall_page() ) {
			return;
		}
		echo "<script>/* Scrim: apply a saved light/dark choice before first paint. */try{var t=localStorage.getItem('cn-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);}catch(e){}</script>\n";
	},
	1
);

/** A palette color by slug (the theme palette, with the site's own edits), or ''. */
function scrim_palette_color( $slug ) {
	$palette = wp_get_global_settings( [ 'color', 'palette' ] );
	foreach ( [ 'custom', 'theme' ] as $origin ) {
		foreach ( (array) ( $palette[ $origin ] ?? [] ) as $c ) {
			if ( ( $c['slug'] ?? '' ) === $slug && is_string( $c['color'] ?? null ) && preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c['color'] ) ) {
				return strtolower( $c['color'] );
			}
		}
	}
	return '';
}

/** White or near-black text on a color, whichever has the higher contrast ratio (WCAG). */
function scrim_ink_for( $hex ) {
	$c = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $c ) ) {
		$c = $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
	}
	if ( 6 !== strlen( $c ) ) {
		return '#ffffff';
	}
	$l = 0;
	foreach ( [ 0.2126, 0.7152, 0.0722 ] as $i => $w ) {
		$v  = hexdec( substr( $c, $i * 2, 2 ) ) / 255;
		$l += $w * ( $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4 );
	}
	return ( 1.05 / ( $l + 0.05 ) ) >= ( ( $l + 0.05 ) / 0.0575 ) ? '#ffffff' : '#12151a';
}

/** --scrim-accent-ink-light / -dark for the two accents (scrim.css picks one per mode). */
function scrim_accent_ink_css() {
	$lite = scrim_palette_color( 'accent' );
	$dark = scrim_palette_color( 'accent-dark' );
	return ':root{--scrim-accent-ink-light:' . scrim_ink_for( $lite ?: '#046937' ) . ';--scrim-accent-ink-dark:' . scrim_ink_for( $dark ?: '#4db748' ) . ';}';
}

/* ---------- Logo ---------- */

/**
 * The logo set: light, dark and mark image URLs, or null for the site name as text.
 * The same set the wall's top bar shows (scrim_wall_logo), so the two bars match; without the
 * Scrim plugin's wall, the Site Logo.
 */
function scrim_logo_set() {
	// The Scrim plugin picks the logo (Settings → Wall, its host, the Site Logo), so the
	// header and the wall always show the same one.
	$l = class_exists( 'CN_Plugin' ) ? CN_Plugin::logo() : null;
	if ( is_array( $l ) && ! empty( $l['light'] ) ) {
		return [
			'light' => (string) $l['light'],
			'dark'  => (string) ( $l['dark'] ?? '' ) ?: (string) $l['light'],
			'mark'  => (string) ( $l['mark'] ?? '' ) ?: (string) $l['light'],
		];
	}
	$id  = (int) get_theme_mod( 'custom_logo' ) ?: (int) get_option( 'site_logo' );
	$url = $id ? (string) ( wp_get_attachment_image_url( $id, 'full' ) ?: wp_get_attachment_url( $id ) ) : '';
	return '' === $url ? null : [ 'light' => $url, 'dark' => $url, 'mark' => $url ];
}

function scrim_render_logo() {
	$name = get_bloginfo( 'name' );
	$l    = scrim_logo_set();
	$in   = $l
		? '<img class="scrim-logo-light" src="' . esc_url( $l['light'] ) . '" alt="' . esc_attr( $name ) . '" width="137" height="34">'
			. '<img class="scrim-logo-dark" src="' . esc_url( $l['dark'] ) . '" alt="" aria-hidden="true" width="137" height="34">'
			. '<img class="scrim-logo-mark" src="' . esc_url( $l['mark'] ) . '" alt="" aria-hidden="true" width="34" height="34">'
		: '<span class="scrim-logo-text">' . esc_html( $name ) . '</span>';
	return '<a class="wp-block-scrim-logo scrim-logo" href="' . esc_url( home_url( '/' ) ) . '" rel="home">' . $in . '</a>';
}

/* ---------- Site menu ---------- */

/**
 * The site menu's top-level links: [ [ 'label' => …, 'url' => … ], … ].
 * From the site's newest published Navigation menu (what the header's Navigation block shows
 * when it has no menu chosen): links, submenus (their own link) and the page list. With no
 * menu, the published top-level pages.
 */
function scrim_menu_items() {
	static $items = null;
	if ( null !== $items ) {
		return $items;
	}
	$items = [];
	$pages = static function () {
		$out = [];
		foreach ( get_pages( [ 'parent' => 0, 'sort_column' => 'menu_order,post_title', 'post_status' => 'publish' ] ) as $p ) {
			$out[] = [ 'label' => get_the_title( $p ), 'url' => get_permalink( $p ) ];
		}
		return $out;
	};
	$nav = get_posts( [ 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'date', 'order' => 'DESC' ] );
	if ( ! $nav ) {
		return $items = $pages();
	}
	foreach ( parse_blocks( $nav[0]->post_content ) as $b ) {
		$name = $b['blockName'] ?? '';
		if ( in_array( $name, [ 'core/navigation-link', 'core/navigation-submenu' ], true ) && ! empty( $b['attrs']['url'] ) ) {
			$items[] = [ 'label' => wp_strip_all_tags( (string) ( $b['attrs']['label'] ?? '' ) ), 'url' => (string) $b['attrs']['url'] ];
		} elseif ( 'core/home-link' === $name ) {
			$items[] = [ 'label' => wp_strip_all_tags( (string) ( $b['attrs']['label'] ?? __( 'Home', 'scrim' ) ) ), 'url' => home_url( '/' ) ];
		} elseif ( 'core/page-list' === $name ) {
			$items = array_merge( $items, $pages() );
		}
	}
	return $items = array_values( array_filter( $items, static fn( $i ) => '' !== trim( $i['label'] ) ) );
}

/** The site menu: links in a row, and a menu button on narrow screens. Shared with the wall. */
function scrim_render_site_menu() {
	$items = scrim_menu_items();
	if ( ! $items ) {
		return '';
	}
	$here = untrailingslashit( strtok( (string) ( is_singular() || is_front_page() || is_home() ? get_permalink( get_queried_object_id() ) ?: home_url( '/' ) : '' ), '?' ) );
	$lis  = '';
	foreach ( $items as $i ) {
		$cur  = '' !== $here && untrailingslashit( strtok( $i['url'], '?' ) ) === $here ? ' aria-current="page"' : '';
		$lis .= '<li><a href="' . esc_url( $i['url'] ) . '"' . $cur . '>' . esc_html( $i['label'] ) . '</a></li>';
	}
	$icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>';
	return '<nav class="wp-block-scrim-site-menu scrim-menu" aria-label="' . esc_attr__( 'Site', 'scrim' ) . '">'
		. '<ul class="scrim-menu-list">' . $lis . '</ul>'
		. '<details class="scrim-menu-more"><summary aria-label="' . esc_attr__( 'Menu', 'scrim' ) . '" title="' . esc_attr__( 'Menu', 'scrim' ) . '">' . $icon . '</summary><ul>' . $lis . '</ul></details>'
		. '</nav>';
}

/* The wall prints the same menu in its top bar (Scrim plugin 1.28.0); other pages use scrim_site_menu. */
add_filter( 'scrim_wall_site_menu', static fn() => scrim_render_site_menu() );

/* ---------- Toggle ---------- */

function scrim_render_theme_toggle() {
	// Hidden until scrim.js runs it; shown in the editor's preview (a REST request).
	$hidden = ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ? '' : ' hidden';
	return '<button type="button" class="wp-block-scrim-theme-toggle scrim-theme" aria-label="' . esc_attr__( 'Switch between light and dark mode', 'scrim' ) . '"' . $hidden . '>'
		. '<svg class="scrim-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>'
		. '<svg class="scrim-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>'
		. '</button>';
}

/* ---------- Footer ---------- */

/**
 * The footer: the site's name, Privacy and Support links, and the "Made with Scrim · A Four
 * Ounces project" credit, which follows the plugin's Footer credit setting (Keith, 2026-12-12:
 * on by default, the site owner can turn it off). The wall's footer has the same lines.
 */
function scrim_render_footer() {
	$links = [ '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>' ];
	$pp    = scrim_privacy_url();
	if ( $pp ) {
		$links[] = '<a href="' . esc_url( $pp ) . '">' . esc_html__( 'Privacy', 'scrim' ) . '</a>';
	}
	if ( class_exists( 'CN_Page' ) && CN_Page::support_url() ) {
		$links[] = '<a href="' . esc_url( CN_Page::support_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Support', 'scrim' ) . '</a>';
	}
	$out = '<div class="scrim-footer-wrap"><p>' . implode( ' · ', $links ) . '</p>' . scrim_credit_html();
	return '<div class="wp-block-scrim-footer">' . $out . '</div></div>';
}

/** The privacy page's address: the Scrim plugin's choice, else WordPress's. */
function scrim_privacy_url() {
	return class_exists( 'CN_Page' ) ? (string) CN_Page::privacy_url() : (string) get_privacy_policy_url();
}

/** "Made with Scrim · A Four Ounces project", or '' when the plugin's Footer credit is off. */
function scrim_credit_html() {
	if ( class_exists( 'CN_Settings' ) && ! CN_Settings::get( 'credit' ) ) {
		return '';
	}
	return '<p class="scrim-endorse"><span>' . esc_html__( 'Made with Scrim', 'scrim' ) . '</span><span aria-hidden="true">·</span>'
		. '<a href="https://fourounces.live/" target="_blank" rel="noopener">' . scrim_four_ounces_mark() . esc_html__( 'A Four Ounces project', 'scrim' ) . '</a></p>';
}

/*
 * The site's shared parts, for pages that print their own document and top bar: the video
 * wall, the aid-cuts tracker, AI Progress (#110). Each keeps its own crumb and actions; these
 * give every bar the same logo, menu, accents and footer credit. Without this theme the
 * filters return their defaults and those pages look as they always have.
 */
add_filter( 'scrim_site_menu', static fn() => scrim_render_site_menu() );
add_filter( 'scrim_site_logo', static fn() => scrim_logo_set() );
add_filter( 'scrim_site_credit', static fn() => scrim_credit_html() );
add_filter( 'scrim_site_privacy_url', static fn() => scrim_privacy_url() );
add_filter(
	'scrim_site_brand',
	static fn() => array_filter(
		[
			'accent'      => scrim_palette_color( 'accent' ),
			'accent_dark' => scrim_palette_color( 'accent-dark' ),
		]
	)
);

/** The Four Ounces endorsement mark in one quiet color (kratner/four-ounces-brand). */
function scrim_four_ounces_mark() {
	return '<svg viewBox="0 0 104 72" width="19" height="13" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 12 L4 44 H32 M26 26 V62"/><path d="M76 32 H98 L76 62 H98"/></g><g transform="translate(52 47) scale(0.43) translate(-50 -50)" fill="currentColor"><path d="M41.80 11.60 L37.50 12.55 L34.05 13.70 L30.00 15.55 L27.80 16.85 L24.75 19.10 L21.60 22.10 L19.35 24.85 L17.30 27.90 L15.75 30.90 L14.10 34.95 L12.80 39.25 L11.80 43.90 L11.25 48.10 L11.00 52.40 L11.20 57.10 L11.70 60.40 L12.60 64.00 L14.20 68.15 L15.55 70.80 L17.45 73.75 L19.95 77.00 L22.75 79.90 L26.55 83.15 L30.00 85.60 L33.15 87.50 L37.25 89.50 L40.05 90.65 L44.00 91.80 L47.00 92.35 L50.30 92.65 L54.75 92.55 L58.45 92.00 L61.40 91.25 L66.40 89.35 L69.45 87.75 L72.40 85.85 L75.10 83.85 L78.60 80.80 L81.15 78.20 L83.85 75.00 L86.25 71.70 L88.25 68.25 L89.65 65.20 L90.50 62.95 L91.50 59.35 L92.05 56.35 L92.35 52.95 L92.30 48.60 L91.45 45.45 L90.10 41.85 L88.30 38.10 L87.85 36.70 L87.25 35.55 L86.50 34.50 L84.95 33.05 L83.90 32.40 L82.65 31.90 L81.40 31.65 L79.95 31.65 L78.35 32.05 L76.95 32.80 L75.50 34.20 L74.60 35.70 L74.00 37.65 L73.90 38.40 L73.95 40.40 L74.25 41.80 L74.75 43.05 L74.85 43.85 L74.85 46.65 L74.60 48.85 L74.85 53.10 L74.55 55.95 L74.15 57.75 L73.60 59.45 L72.35 62.25 L71.40 64.00 L70.35 65.60 L67.65 68.95 L64.70 71.90 L63.10 73.25 L61.10 74.65 L59.30 75.75 L57.70 76.50 L55.05 77.40 L53.35 77.75 L51.15 78.00 L49.55 78.00 L47.20 77.75 L45.40 77.40 L43.30 76.85 L41.10 76.00 L37.15 74.00 L33.35 71.50 L31.60 70.10 L29.00 67.70 L26.95 65.20 L25.70 63.25 L24.65 61.15 L23.80 58.85 L23.25 56.70 L22.80 53.60 L22.65 51.60 L22.80 47.25 L23.40 42.80 L24.10 39.55 L24.95 36.70 L26.00 34.10 L27.55 31.15 L29.45 28.60 L31.70 26.35 L33.30 25.10 L35.25 23.85 L37.20 22.85 L39.00 22.10 L41.70 21.20 L44.20 20.55 L46.90 20.10 L50.35 19.80 L53.85 19.85 L57.10 20.25 L60.60 21.15 L63.00 22.10 L66.00 23.70 L68.20 25.35 L70.40 27.45 L70.75 27.35 L71.75 26.30 L71.75 26.05 L72.35 25.65 L72.50 25.30 L72.95 24.95 L73.00 24.70 L73.35 24.50 L73.40 24.30 L73.80 24.00 L75.50 22.05 L75.45 21.75 L73.15 19.40 L71.65 18.10 L68.90 16.05 L65.40 14.15 L60.90 12.45 L57.00 11.55 L53.95 11.15 L51.65 11.00 L47.00 11.05Z"/></g></svg>';
}

/* ---------- Blocks ---------- */

add_action(
	'init',
	function () {
		$v = wp_get_theme( get_template() )->get( 'Version' );
		wp_register_script( 'scrim-blocks-editor', get_template_directory_uri() . '/assets/js/blocks-editor.js', [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ], $v, true );
		$blocks = [
			'logo'         => [ __( 'Scrim logo', 'scrim' ), 'scrim_render_logo' ],
			'site-menu'    => [ __( 'Scrim site menu', 'scrim' ), 'scrim_render_site_menu' ],
			'theme-toggle' => [ __( 'Light/dark toggle', 'scrim' ), 'scrim_render_theme_toggle' ],
			'footer'       => [ __( 'Scrim footer', 'scrim' ), 'scrim_render_footer' ],
		];
		foreach ( $blocks as $slug => [ $title, $cb ] ) {
			register_block_type(
				'scrim/' . $slug,
				[
					'api_version'     => 3,
					'title'           => $title,
					'category'        => 'theme',
					'editor_script'   => 'scrim-blocks-editor',
					'render_callback' => static fn() => $cb(),
					'supports'        => [ 'html' => false ],
				]
			);
		}
	}
);
