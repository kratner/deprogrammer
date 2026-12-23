<?php
/**
 * FILE: upgrade.php
 * PATH: network/wp-theme/scrim/inc/upgrade.php
 *
 * One-time steps when the theme updates.
 *
 * 0.4.7: earlier versions drew the header and footer with blocks of their own (scrim/logo,
 * scrim/section, scrim/site-menu, scrim/theme-toggle, scrim/footer). They are core blocks now
 * (patterns/header.php, patterns/footer.php). A header or footer saved in the Site Editor still
 * holds the old blocks, so each saved template and template part of this theme is converted
 * once, keeping the menu picked on it. inc/chrome.php still draws the old blocks, so a site
 * looks the same before and after this step.
 *
 * Undo: each converted post keeps a revision (Site Editor → the part → Revisions).
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.4.0
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		if ( version_compare( (string) get_option( 'scrim_theme_upgraded', '0' ), '0.4.7', '>=' ) ) {
			return;
		}
		scrim_upgrade_047();
		update_option( 'scrim_theme_upgraded', '0.4.7' );
	},
	20
);

/**
 * The core-block markup that replaces one old scrim/* block.
 *
 * @param string $name  The old block's name without "scrim/".
 * @param array  $attrs The old block's attributes.
 * @return string
 */
function scrim_upgrade_047_block( $name, array $attrs ) {
	$ref = (int) ( $attrs['ref'] ?? 0 );
	$nav = static function ( $slot ) use ( $ref ) {
		$a = $ref ? [ 'ref' => $ref ] : [];
		$a['className']   = $slot;
		$a['overlayMenu'] = 'never';
		return '<!-- wp:navigation ' . wp_json_encode( $a ) . ' /-->';
	};
	switch ( $name ) {
		case 'logo':
			return '<!-- wp:site-logo {"width":137,"className":"scrim-logo-slot"} /-->';
		case 'section':
			return '<!-- wp:paragraph {"className":"scrim-section-slot"} -->' . "\n"
				. '<p class="scrim-section-slot">' . esc_html__( 'Section', 'scrim' ) . '</p>' . "\n"
				. '<!-- /wp:paragraph -->';
		case 'site-menu':
			return $nav( 'scrim-menu-slot' );
		case 'footer':
			return $nav( 'scrim-footer-slot' );
		case 'theme-toggle':
			return "<!-- wp:html -->\n" . scrim_render_theme_toggle() . "\n<!-- /wp:html -->";
	}
	return '';
}

/** Convert the old blocks in this theme's saved templates and template parts. */
function scrim_upgrade_047() {
	$posts = get_posts(
		[
			'post_type'        => [ 'wp_template_part', 'wp_template' ],
			'post_status'      => 'any',
			'numberposts'      => -1,
			'suppress_filters' => false,
			'tax_query'        => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- runs once, on update.
				[
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => get_stylesheet(),
				],
			],
		]
	);
	$re   = '#<!--\s+wp:scrim/(logo|section|site-menu|theme-toggle|footer)(?:\s+(\{.*?\}))?\s+/-->#s';
	$kses = false;
	foreach ( $posts as $p ) {
		if ( false === strpos( $p->post_content, 'wp:scrim/' ) ) {
			continue;
		}
		$new = preg_replace_callback(
			$re,
			static function ( $m ) {
				$attrs = isset( $m[2] ) ? json_decode( $m[2], true ) : [];
				return scrim_upgrade_047_block( $m[1], is_array( $attrs ) ? $attrs : [] );
			},
			$p->post_content
		);
		if ( null === $new || $new === $p->post_content ) {
			continue;
		}
		if ( ! $kses && has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			// The toggle is an HTML block; a visitor's request without unfiltered_html would strip its SVGs.
			kses_remove_filters();
			$kses = true;
		}
		wp_update_post(
			[
				'ID'           => $p->ID,
				'post_content' => wp_slash( $new ),
			]
		);
	}
	if ( $kses ) {
		kses_init_filters();
	}
}
