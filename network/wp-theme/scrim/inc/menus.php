<?php
/**
 * FILE: menus.php
 * PATH: network/wp-theme/scrim/inc/menus.php
 *
 * The site's menus and sections.
 *
 * Everything comes from places WordPress already has; nothing is set page by page:
 * - Header menu and footer links: a Navigation menu (Appearance → Editor → Navigation), picked
 *   on the header's and footer's Navigation blocks in the Site Editor. Not picked: the menus the previous
 *   theme's header and footer used, adopted when the site switches to Scrim (scrim_adopt_menus).
 *   Still nothing: the newest Navigation menu (what a Navigation block without a menu shows).
 * - Submenus: dropdowns in the bar, groups in the narrow-screen panel.
 * - The bar's section ("/ Data", "/ Articles"): the top-level menu item the page sits under.
 *   Posts belong to the item that lists them (the posts page, or a page with a post list).
 *   Pages that print their own bar (such as the Scrim plugin's video wall) get the
 *   same through the scrim_site_section filter.
 *
 * The menu is one component: scrim_render_site_menu() prints its markup and, once per page, its
 * CSS and its small script. A page styles it only through --sm-* color variables (scrim.css,
 * the wall's network.css, the apps' CSS map them to their own colors).
 *
 * @package WordPress
 * @subpackage Scrim
 * @since Scrim 0.4.0
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Which menu ---------- */

/** Blocks of a template part of this theme, with patterns expanded. */
function scrim_part_blocks( $slug ) {
	$tpl = function_exists( 'get_block_template' ) ? get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' ) : null;
	return $tpl ? scrim_expand_patterns( parse_blocks( (string) $tpl->content ) ) : [];
}

/** parse_blocks() output with core/pattern blocks replaced by their (registered) content. */
function scrim_expand_patterns( array $blocks, $depth = 0 ) {
	$out = [];
	foreach ( $blocks as $b ) {
		if ( 'core/pattern' === ( $b['blockName'] ?? '' ) && $depth < 4 && class_exists( 'WP_Block_Patterns_Registry' ) ) {
			$p = WP_Block_Patterns_Registry::get_instance()->get_registered( (string) ( $b['attrs']['slug'] ?? '' ) );
			if ( $p ) {
				$out = array_merge( $out, scrim_expand_patterns( parse_blocks( (string) $p['content'] ), $depth + 1 ) );
			}
			continue;
		}
		if ( ! empty( $b['innerBlocks'] ) ) {
			$b['innerBlocks'] = scrim_expand_patterns( $b['innerBlocks'], $depth );
		}
		$out[] = $b;
	}
	return $out;
}

/** The first core/navigation block with slot class $slot (or an old block named $legacy), or null. */
function scrim_find_slot( array $blocks, $slot, $legacy = '' ) {
	foreach ( $blocks as $b ) {
		$name = (string) ( $b['blockName'] ?? '' );
		if ( ( 'core/navigation' === $name && scrim_has_slot( $b, $slot ) ) || ( '' !== $legacy && $legacy === $name ) ) {
			return $b;
		}
		$in = scrim_find_slot( $b['innerBlocks'] ?? [], $slot, $legacy );
		if ( $in ) {
			return $in;
		}
	}
	return null;
}

/**
 * Where a menu's items come from: [ 'ref' => wp_navigation id ] or [ 'items' => tree ], or null.
 * $which: 'header' or 'footer'. $ref: the block's own pick, when rendering that block.
 */
function scrim_menu_source( $which, $ref = 0 ) {
	static $cache = [];
	if ( (int) $ref > 0 && 'publish' === get_post_status( (int) $ref ) ) {
		return [ 'ref' => (int) $ref ];
	}
	if ( isset( $cache[ $which ] ) ) {
		return $cache[ $which ];
	}
	// 1. The pick on the Navigation block in this theme's header or footer part.
	$block = scrim_find_slot( scrim_part_blocks( $which ), 'header' === $which ? 'scrim-menu-slot' : 'scrim-footer-slot', 'header' === $which ? 'scrim/site-menu' : 'scrim/footer' );
	$pick  = (int) ( $block['attrs']['ref'] ?? 0 );
	if ( $pick && 'publish' === get_post_status( $pick ) ) {
		return $cache[ $which ] = [ 'ref' => $pick ];
	}
	// 2. What the previous theme used, adopted at the switch.
	$adopted = (array) get_theme_mod( 'scrim_adopted_menus', [] );
	$src     = $adopted[ $which ] ?? null;
	if ( is_array( $src ) && ( ( ! empty( $src['ref'] ) && 'publish' === get_post_status( (int) $src['ref'] ) ) || ! empty( $src['items'] ) ) ) {
		return $cache[ $which ] = $src;
	}
	// 3. Header only: the newest Navigation menu that isn't the footer's.
	if ( 'header' === $which ) {
		$foot = scrim_menu_source( 'footer' );
		$nav  = get_posts( [ 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids', 'exclude' => ! empty( $foot['ref'] ) ? [ (int) $foot['ref'] ] : [] ] );
		if ( $nav ) {
			return $cache[ $which ] = [ 'ref' => (int) $nav[0] ];
		}
	}
	return $cache[ $which ] = null;
}

/* ---------- Reading a menu ---------- */

/** Top-level published pages, as menu items (what a Page List block shows). */
function scrim_page_items() {
	$out = [];
	foreach ( get_pages( [ 'parent' => 0, 'sort_column' => 'menu_order,post_title', 'post_status' => 'publish' ] ) as $p ) {
		$out[] = [ 'label' => get_the_title( $p ), 'url' => get_permalink( $p ), 'children' => [] ];
	}
	return $out;
}

/** Navigation blocks → [ [ label, url, children[] ], … ]. */
function scrim_nav_tree( array $blocks ) {
	$items = [];
	foreach ( $blocks as $b ) {
		$name  = $b['blockName'] ?? '';
		$label = wp_strip_all_tags( (string) ( $b['attrs']['label'] ?? '' ) );
		$url   = (string) ( $b['attrs']['url'] ?? '' );
		if ( 'core/navigation-link' === $name && '' !== $url ) {
			$items[] = [ 'label' => $label, 'url' => $url, 'children' => [] ];
		} elseif ( 'core/navigation-submenu' === $name ) {
			$items[] = [ 'label' => $label, 'url' => $url, 'children' => scrim_nav_tree( $b['innerBlocks'] ?? [] ) ];
		} elseif ( 'core/home-link' === $name ) {
			$items[] = [ 'label' => '' !== $label ? $label : __( 'Home', 'scrim' ), 'url' => home_url( '/' ), 'children' => [] ];
		} elseif ( 'core/page-list' === $name ) {
			$items = array_merge( $items, scrim_page_items() );
		} elseif ( ! empty( $b['innerBlocks'] ) ) {
			$items = array_merge( $items, scrim_nav_tree( $b['innerBlocks'] ) ); // groups, rows
		}
	}
	return array_values( array_filter( $items, static fn( $i ) => '' !== trim( $i['label'] ) ) );
}

/** A menu's items as a tree, from scrim_menu_source(). Header with no menu: the top-level pages. */
function scrim_menu_tree( $which = 'header', $ref = 0 ) {
	$src = scrim_menu_source( $which, $ref );
	if ( ! empty( $src['ref'] ) ) {
		return scrim_nav_tree( parse_blocks( (string) get_post_field( 'post_content', (int) $src['ref'] ) ) );
	}
	if ( ! empty( $src['items'] ) ) {
		return (array) $src['items'];
	}
	return 'header' === $which ? scrim_page_items() : [];
}

/* ---------- Sections ---------- */

/** A URL as a comparable path ("/data"), or '' for another site. */
function scrim_url_key( $url ) {
	$u = wp_parse_url( (string) $url );
	if ( ! $u || ( ! empty( $u['host'] ) && wp_parse_url( home_url(), PHP_URL_HOST ) !== $u['host'] ) ) {
		return '';
	}
	return '/' . trim( (string) ( $u['path'] ?? '' ), '/' );
}

/** The address of the page being shown, as a comparable path. */
function scrim_here_key() {
	$id = get_queried_object_id();
	if ( is_front_page() ) {
		return scrim_url_key( home_url( '/' ) );
	}
	if ( $id && ( is_singular() || is_home() ) ) {
		return scrim_url_key( get_permalink( $id ) );
	}
	return scrim_url_key( home_url( add_query_arg( [] ) ) );
}

/** Every URL key in an item and its children. */
function scrim_item_keys( array $item ) {
	$keys = array_filter( [ scrim_url_key( $item['url'] ?? '' ) ] );
	foreach ( (array) ( $item['children'] ?? [] ) as $c ) {
		$keys = array_merge( $keys, scrim_item_keys( $c ) );
	}
	return $keys;
}

/** Is this URL where the site lists its posts (the posts page, or a page with a post list)? */
function scrim_lists_posts( $url ) {
	$id = url_to_postid( (string) $url );
	if ( ! $id ) {
		return false;
	}
	if ( (int) get_option( 'page_for_posts' ) === $id ) {
		return true;
	}
	$content = (string) get_post_field( 'post_content', $id );
	return has_block( 'core/query', $content ) || has_block( 'core/latest-posts', $content );
}

/**
 * The menu section the current page belongs to: [ 'label', 'url' ], or null. The top-level item
 * whose link, or one of whose submenu links, is this page. Posts and post archives belong to the
 * item that lists posts. Not shown on the front page.
 */
function scrim_site_section() {
	static $done = false, $section = null;
	if ( $done ) {
		return $section;
	}
	$done = true;
	if ( is_front_page() || is_404() ) {
		return null;
	}
	$tree = scrim_menu_tree( 'header' );
	$here = scrim_here_key();
	$pick = static function ( $top ) {
		$url = (string) ( $top['url'] ?: ( $top['children'][0]['url'] ?? '' ) );
		return [ 'label' => (string) $top['label'], 'url' => $url ];
	};
	foreach ( $tree as $top ) {
		if ( in_array( $here, scrim_item_keys( $top ), true ) ) {
			return $section = $pick( $top );
		}
	}
	if ( is_singular( 'post' ) || is_category() || is_tag() || is_author() || is_date() || is_home() ) {
		foreach ( $tree as $top ) {
			foreach ( array_merge( [ $top ], (array) $top['children'] ) as $i ) {
				if ( ! empty( $i['url'] ) && scrim_lists_posts( $i['url'] ) ) {
					return $section = $pick( $top );
				}
			}
		}
	}
	return null;
}

/** The section block: "/ Data", linked, after the logo. Empty when the page has none. */
function scrim_render_section() {
	$s = scrim_site_section();
	if ( ! $s && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return '<span class="wp-block-scrim-section scrim-crumb"><span class="scrim-crumb-sep" aria-hidden="true">/</span><span>' . esc_html__( 'Section', 'scrim' ) . '</span></span>';
	}
	if ( ! $s ) {
		return '';
	}
	$inner = '' !== $s['url'] ? '<a href="' . esc_url( $s['url'] ) . '">' . esc_html( $s['label'] ) . '</a>' : '<span>' . esc_html( $s['label'] ) . '</span>';
	return '<span class="wp-block-scrim-section scrim-crumb"><span class="scrim-crumb-sep" aria-hidden="true">/</span>' . $inner . '</span>';
}

/* ---------- The menu component ---------- */

/**
 * The site menu. $args: ref (a Navigation menu id; 0 = the site's header menu), fold
 * ('narrow' folds into the menu button below 860px, 'wide' below 1400px, for busy bars).
 */
function scrim_render_site_menu( $args = [] ) {
	$args  = wp_parse_args( (array) $args, [ 'ref' => 0, 'fold' => 'narrow' ] );
	$tree  = scrim_menu_tree( 'header', (int) $args['ref'] );
	if ( ! $tree ) {
		return '';
	}
	$here  = scrim_here_key();
	$cur   = static fn( $url ) => '' !== $here && scrim_url_key( $url ) === $here ? ' aria-current="page"' : '';
	$link  = static fn( $i ) => '<li><a href="' . esc_url( $i['url'] ) . '"' . $cur( $i['url'] ) . '>' . esc_html( $i['label'] ) . '</a></li>';
	$caret = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
	// A submenu's own link comes first among its items, unless one of them already goes there.
	$kids = static function ( $i ) {
		$c = (array) $i['children'];
		if ( ! empty( $i['url'] ) && ! in_array( scrim_url_key( $i['url'] ), array_map( static fn( $k ) => scrim_url_key( $k['url'] ), $c ), true ) ) {
			array_unshift( $c, [ 'label' => $i['label'], 'url' => $i['url'], 'children' => [] ] );
		}
		return $c;
	};
	$row   = '';
	$panel = '';
	foreach ( $tree as $i ) {
		if ( $i['children'] ) {
			$sub   = implode( '', array_map( $link, $kids( $i ) ) );
			$in    = in_array( $here, scrim_item_keys( $i ), true ) ? ' is-current' : '';
			$row  .= '<li class="scrim-menu-has-sub"><details class="scrim-menu-sub' . $in . '"><summary>' . esc_html( $i['label'] ) . $caret . '</summary><ul class="scrim-menu-drop">' . $sub . '</ul></details></li>';
			$panel .= '<li class="scrim-menu-group"><span>' . esc_html( $i['label'] ) . '</span><ul>' . $sub . '</ul></li>';
		} else {
			$row   .= $link( $i );
			$panel .= $link( $i );
		}
	}
	$icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>';
	$fold = 'wide' === $args['fold'] ? 'wide' : 'narrow';
	return scrim_menu_assets()
		. '<nav class="wp-block-scrim-site-menu scrim-menu scrim-menu--fold-' . $fold . '" aria-label="' . esc_attr__( 'Site', 'scrim' ) . '">'
		. '<ul class="scrim-menu-list">' . $row . '</ul>'
		. '<details class="scrim-menu-more"><summary aria-label="' . esc_attr__( 'Menu', 'scrim' ) . '" title="' . esc_attr__( 'Menu', 'scrim' ) . '">' . $icon . '</summary><ul>' . $panel . '</ul></details>'
		. '</nav>';
}

/** The menu's CSS and script, once per page (printed with the first menu). */
function scrim_menu_assets() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	$css     = '.scrim-menu{position:relative;display:flex;align-items:center;min-width:0}'
		. '.scrim-menu ul{list-style:none;margin:0;padding:0}'
		. '.scrim-menu-list{display:flex;align-items:center;gap:2px}'
		. '.scrim-menu a,.scrim-menu-sub>summary{display:inline-flex;align-items:center;gap:4px;min-height:36px;padding:0 12px;border-radius:999px;font:600 13px/1.2 var(--sm-font,inherit);color:var(--sm-ink-2,inherit);text-decoration:none;white-space:nowrap;cursor:pointer;list-style:none;box-sizing:border-box}'
		. '.scrim-menu summary::-webkit-details-marker{display:none}'
		. '.scrim-menu a:hover,.scrim-menu a[aria-current="page"],.scrim-menu-sub>summary:hover,.scrim-menu-sub.is-current>summary,.scrim-menu-sub[open]>summary{background:var(--sm-chip,rgba(127,127,127,.15));color:var(--sm-ink,inherit)}'
		. '.scrim-menu-sub{position:relative}'
		. '.scrim-menu-sub>summary svg{width:12px;height:12px;transition:rotate .15s}'
		. '.scrim-menu-sub[open]>summary svg{rotate:180deg}'
		. '.scrim-menu-drop,.scrim-menu-more>ul{position:absolute;top:calc(100% + 8px);z-index:60;min-width:220px;max-width:calc(100vw - 32px);padding:6px;display:grid;gap:2px;background:var(--sm-raised,#fff);border:1px solid var(--sm-line,rgba(127,127,127,.3));border-radius:var(--sm-r,12px);box-shadow:var(--sm-shadow,0 12px 32px rgba(0,0,0,.18))}'
		. '.scrim-menu-drop{left:0}.scrim-menu-more>ul{right:0}'
		. '.scrim-menu-drop a,.scrim-menu-more>ul a{display:flex;width:100%;border-radius:8px;min-height:40px;white-space:normal}'
		. '.scrim-menu-group>span{display:block;padding:12px 12px 4px;font:700 11px/1 var(--sm-font,inherit);letter-spacing:.06em;text-transform:uppercase;color:var(--sm-muted,var(--sm-ink-2,inherit))}'
		. '.scrim-menu-group ul{display:grid;gap:2px}.scrim-menu-group ul a{padding-left:20px}'
		. '.scrim-menu-more{display:none;position:relative}'
		. '.scrim-menu-more>summary{list-style:none;cursor:pointer;width:36px;height:36px;border-radius:50%;border:1px solid var(--sm-line,rgba(127,127,127,.3));background:var(--sm-surface,transparent);color:var(--sm-ink,inherit);display:grid;place-items:center}'
		. '.scrim-menu-more>summary:hover{border-color:var(--sm-ink,currentColor)}'
		. '.scrim-menu-more>summary svg{width:18px;height:18px}'
		. '@media (max-width:860px){.scrim-menu--fold-narrow .scrim-menu-list{display:none}.scrim-menu--fold-narrow .scrim-menu-more{display:block}}'
		. '@media (max-width:1399px){.scrim-menu--fold-wide .scrim-menu-list{display:none}.scrim-menu--fold-wide .scrim-menu-more{display:block}}'
		. '@media (max-width:599px){.scrim-menu-more>summary{width:40px;height:40px}}';
	// Open menus close on a click outside them and on Escape; opening one closes the others.
	$js = "(function(){if(window.scrimMenuReady)return;window.scrimMenuReady=1;var open=function(){return document.querySelectorAll('.scrim-menu details[open]')};"
		. "document.addEventListener('click',function(e){open().forEach(function(d){if(!d.contains(e.target))d.open=false})});"
		. "document.addEventListener('keydown',function(e){if(e.key!=='Escape')return;open().forEach(function(d){var f=d.contains(document.activeElement);d.open=false;if(f){d.querySelector('summary').focus()}})})})();";
	return '<style id="scrim-menu-css">' . $css . '</style><script id="scrim-menu-js">' . $js . '</script>';
}

/* ---------- Footer links ---------- */

/** The footer's links: its Navigation menu flattened, or [] for the defaults. */
function scrim_footer_links( $ref = 0 ) {
	$flat = static function ( $items ) use ( &$flat ) {
		$out = [];
		foreach ( $items as $i ) {
			if ( ! empty( $i['url'] ) ) {
				$out[] = [ 'label' => $i['label'], 'url' => $i['url'] ];
			}
			$out = array_merge( $out, $flat( (array) ( $i['children'] ?? [] ) ) );
		}
		return $out;
	};
	return $flat( scrim_menu_tree( 'footer', $ref ) );
}

/* ---------- Adopting the previous theme's menus ---------- */

/**
 * When a site switches to Scrim, keep the menus its header and footer showed: read the old
 * theme's header and footer parts (the site's edited copies, else the theme's files) and note
 * the Navigation menu each used, or its links when they were typed into the block. Stored in
 * the theme mod scrim_adopted_menus; a menu picked later in the Site Editor wins. A Navigation
 * block with no menu shows the newest one, which is Scrim's own last resort, so it needs no note.
 */
function scrim_adopt_menus( $old_theme ) {
	$old = $old_theme instanceof WP_Theme ? $old_theme : wp_get_theme( (string) $old_theme );
	if ( ! $old->exists() || 'scrim' === $old->get_stylesheet() ) {
		return;
	}
	$found = [ 'from' => $old->get_stylesheet(), 'at' => gmdate( 'Y-m-d' ) ];
	foreach ( [ 'header', 'footer' ] as $part ) {
		$blocks = scrim_old_part_blocks( $old, $part );
		$navs   = [];
		$walk   = static function ( $list ) use ( &$walk, &$navs ) {
			foreach ( $list as $b ) {
				if ( 'core/navigation' === ( $b['blockName'] ?? '' ) ) {
					$navs[] = $b;
				} elseif ( ! empty( $b['innerBlocks'] ) ) {
					$walk( $b['innerBlocks'] );
				}
			}
		};
		$walk( $blocks );
		foreach ( $navs as $n ) {
			if ( ! empty( $n['attrs']['ref'] ) && 'publish' === get_post_status( (int) $n['attrs']['ref'] ) ) {
				$found[ $part ] = [ 'ref' => (int) $n['attrs']['ref'] ];
				break;
			}
		}
		if ( empty( $found[ $part ] ) ) {
			$items = [];
			foreach ( $navs as $n ) {
				$items = array_merge( $items, scrim_nav_tree( $n['innerBlocks'] ?? [] ) );
			}
			if ( $items ) {
				$found[ $part ] = [ 'items' => $items ];
			}
		}
	}
	set_theme_mod( 'scrim_adopted_menus', $found );
}
add_action( 'after_switch_theme', static fn( $old_name, $old_theme = null ) => scrim_adopt_menus( $old_theme ?: $old_name ), 10, 2 );

/** An inactive theme's header or footer part: the site's edited copy, else the theme's file. */
function scrim_old_part_blocks( WP_Theme $theme, $part ) {
	$edited = get_posts(
		[
			'post_type'   => 'wp_template_part',
			'post_status' => 'publish',
			'name'        => $part,
			'numberposts' => 1,
			'tax_query'   => [ [ 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme->get_stylesheet() ] ], // phpcs:ignore WordPress.DB.SlowDBQuery
		]
	);
	if ( $edited ) {
		$content = (string) $edited[0]->post_content;
	} else {
		$file    = $theme->get_stylesheet_directory() . '/parts/' . $part . '.html';
		$file    = is_readable( $file ) ? $file : $theme->get_template_directory() . '/parts/' . $part . '.html';
		$content = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
	return scrim_old_patterns( $theme, parse_blocks( $content ) );
}

/** Expand an inactive theme's own patterns (its patterns/*.php, matched by their Slug header). */
function scrim_old_patterns( WP_Theme $theme, array $blocks, $depth = 0 ) {
	$out = [];
	foreach ( $blocks as $b ) {
		$slug = 'core/pattern' === ( $b['blockName'] ?? '' ) ? (string) ( $b['attrs']['slug'] ?? '' ) : '';
		if ( '' !== $slug && $depth < 3 ) {
			foreach ( [ $theme->get_stylesheet_directory(), $theme->get_template_directory() ] as $dir ) {
				foreach ( (array) glob( $dir . '/patterns/*.php' ) as $f ) {
					$head = get_file_data( $f, [ 'slug' => 'Slug' ] );
					if ( $head['slug'] === $slug ) {
						ob_start();
						include $f; // a theme pattern file: block markup with translated strings
						$out = array_merge( $out, scrim_old_patterns( $theme, parse_blocks( (string) ob_get_clean() ), $depth + 1 ) );
						continue 3;
					}
				}
			}
			continue;
		}
		if ( ! empty( $b['innerBlocks'] ) ) {
			$b['innerBlocks'] = scrim_old_patterns( $theme, $b['innerBlocks'], $depth );
		}
		$out[] = $b;
	}
	return $out;
}

/* ---------- For pages that print their own bar ---------- */

add_filter( 'scrim_site_menu', static fn() => scrim_render_site_menu( [ 'fold' => 'wide' ] ) );
add_filter( 'scrim_wall_site_menu', static fn() => scrim_render_site_menu( [ 'fold' => 'wide' ] ) );
add_filter( 'scrim_site_section', static fn() => scrim_site_section() );
