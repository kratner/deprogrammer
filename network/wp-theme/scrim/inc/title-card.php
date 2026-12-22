<?php
/**
 * FILE: title-card.php
 * PATH: network/wp-theme/scrim/inc/title-card.php
 *
 * Title card (theme 0.4.5, kratner/planning #125). Keith, 2026-12-21: an article showed its title
 * twice (the theme's title and a title-card picture), and the picture couldn't be selected or read
 * by a screen reader; he asked for the card in real type, as a theme option.
 *
 * Turn it on per post or page in the editor: Post settings → Title card. On that post's own page the
 * title is drawn as a card in place of the plain title and the featured image:
 *
 *   KICKER            the part of the title before the first ": " (none if there is no colon)
 *   MAIN TITLE        the rest, in the display font, with an optional phrase in the accent color
 *   Line under it     the card's own line, else the post's hand-written excerpt (else none)
 *   SITE.ADDRESS      decoration, hidden from screen readers
 *
 * The card holds the page's one <h1>, and it reads as the whole title ("Kicker: Main title"; the colon
 * is there for screen readers, hidden on screen). The featured image is still the post's thumbnail
 * in lists and its share picture; only the post's own page skips it.
 * Styles: assets/css/scrim.css, "Title card". Editor panel: assets/js/title-card-editor.js.
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.4.5
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Settings (post meta, editable in the block editor) ---------- */

add_action(
	'init',
	function () {
		$auth = static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id );
		foreach ( [ 'post', 'page' ] as $type ) {
			register_post_meta(
				$type,
				'scrim_title_card',
				[
					'type'          => 'boolean',
					'single'        => true,
					'default'       => false,
					'show_in_rest'  => true,
					'auth_callback' => $auth,
				]
			);
			register_post_meta(
				$type,
				'scrim_title_card_accent',
				[
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => $auth,
				]
			);
			register_post_meta(
				$type,
				'scrim_title_card_dek',
				[
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_textarea_field',
					'auth_callback'     => $auth,
				]
			);
		}
	}
);

add_action(
	'enqueue_block_editor_assets',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, [ 'post', 'page' ], true ) ) {
			return;
		}
		$v = wp_get_theme( get_template() )->get( 'Version' );
		wp_enqueue_script(
			'scrim-title-card-editor',
			get_template_directory_uri() . '/assets/js/title-card-editor.js',
			[ 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-editor' ],
			$v,
			true
		);
		wp_set_script_translations( 'scrim-title-card-editor', 'scrim', get_template_directory() . '/languages' );
		// The editor's preview of the card (0.4.6) shows the same site line as the page.
		wp_add_inline_script(
			'scrim-title-card-editor',
			'window.scrimTitleCard = ' . wp_json_encode( [ 'site' => scrim_title_card_site() ] ) . ';',
			'before'
		);
	}
);

/* ---------- Front ---------- */

/* How many Query Loops are being drawn right now (render_block_data runs before a block draws,
   render_block after it). */
$GLOBALS['scrim_title_card_query_depth'] = 0;
add_filter(
	'render_block_data',
	function ( $parsed ) {
		if ( 'core/query' === ( $parsed['blockName'] ?? '' ) ) {
			++$GLOBALS['scrim_title_card_query_depth'];
		}
		return $parsed;
	}
);
add_filter(
	'render_block_core/query',
	function ( $html ) {
		$GLOBALS['scrim_title_card_query_depth'] = max( 0, $GLOBALS['scrim_title_card_query_depth'] - 1 );
		return $html;
	}
);

/**
 * The post whose own page is showing, when that post has its title card on, else 0.
 * A title or picture inside a list of posts (a Query Loop) is left alone, even when the list
 * includes this post.
 *
 * @param WP_Block|null $instance The block being drawn.
 * @return int
 */
function scrim_title_card_post( $instance ) {
	if ( ! is_singular() || ! $instance instanceof WP_Block ) {
		return 0;
	}
	// Inside a Query Loop (e.g. "More posts" under the article, which can list this same post):
	// always the plain title there. Not every loop sets a queryId, so count open loops instead.
	if ( $GLOBALS['scrim_title_card_query_depth'] > 0 || isset( $instance->context['queryId'] ) ) {
		return 0;
	}
	$id = (int) ( $instance->context['postId'] ?? 0 );
	if ( ! $id || get_queried_object_id() !== $id ) {
		return 0;
	}
	return get_post_meta( $id, 'scrim_title_card', true ) ? $id : 0;
}

/**
 * Splits a title into kicker and main title at the first ": ".
 *
 * @param string $title Plain-text title.
 * @return array{0:string,1:string} [ kicker, main ].
 */
function scrim_title_card_split( $title ) {
	$at = strpos( $title, ': ' );
	if ( false === $at || 0 === $at ) {
		return [ '', $title ];
	}
	return [ trim( substr( $title, 0, $at ) ), trim( substr( $title, $at + 2 ) ) ];
}

/**
 * The main title as HTML, with the accent phrase (its last match, any case) wrapped.
 *
 * @param string $main   Plain-text main title.
 * @param string $accent Phrase to color, or ''.
 * @return string Escaped HTML.
 */
function scrim_title_card_main_html( $main, $accent ) {
	$accent = trim( (string) $accent );
	$at     = '' === $accent ? false : strripos( $main, $accent );
	if ( false === $at ) {
		return esc_html( $main );
	}
	return esc_html( substr( $main, 0, $at ) )
		. '<span class="scrim-title-card__accent">' . esc_html( substr( $main, $at, strlen( $accent ) ) ) . '</span>'
		. esc_html( substr( $main, $at + strlen( $accent ) ) );
}

/**
 * The site line at the foot of the card: the home address without "www.", else the site name.
 *
 * @return string
 */
function scrim_title_card_site() {
	$site = wp_parse_url( home_url(), PHP_URL_HOST );
	return $site ? preg_replace( '/^www\./', '', $site ) : get_bloginfo( 'name' );
}

/**
 * The card's HTML for a post.
 *
 * @param int $id Post id.
 * @return string
 */
function scrim_title_card_html( $id ) {
	$title = html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
	[ $kicker, $main ] = scrim_title_card_split( $title );

	$dek = trim( (string) get_post_meta( $id, 'scrim_title_card_dek', true ) );
	if ( '' === $dek && has_excerpt( $id ) ) {
		$dek = trim( wp_strip_all_tags( get_the_excerpt( $id ) ) );
	}
	$site = scrim_title_card_site();

	$h1 = '';
	if ( '' !== $kicker ) {
		$h1 .= '<span class="scrim-title-card__kicker">' . esc_html( $kicker ) . '<span class="screen-reader-text">:</span></span> ';
	}
	$h1 .= '<span class="scrim-title-card__main">' . scrim_title_card_main_html( $main, get_post_meta( $id, 'scrim_title_card_accent', true ) ) . '</span>';

	$html  = '<header class="scrim-title-card">';
	$html .= '<h1 class="scrim-title-card__title">' . $h1 . '</h1>';
	if ( '' !== $dek ) {
		$html .= '<p class="scrim-title-card__dek">' . esc_html( $dek ) . '</p>';
	}
	$html .= '<p class="scrim-title-card__site" aria-hidden="true">' . esc_html( $site ) . '</p>';
	$html .= '</header>';

	/**
	 * Filters the title card's HTML.
	 *
	 * @since Scrim 0.4.5
	 * @param string $html The card.
	 * @param int    $id   Post id.
	 */
	return (string) apply_filters( 'scrim_title_card_html', $html, $id );
}

/* The title becomes the card. */
add_filter(
	'render_block_core/post-title',
	function ( $html, $block, $instance = null ) {
		$id = scrim_title_card_post( $instance );
		return $id ? scrim_title_card_html( $id ) : $html;
	},
	10,
	3
);

/* The card stands in for the featured image on the post's own page. */
add_filter(
	'render_block_core/post-featured-image',
	function ( $html, $block, $instance = null ) {
		return scrim_title_card_post( $instance ) ? '' : $html;
	},
	10,
	3
);
