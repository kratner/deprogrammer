<?php
/**
 * FILE: class-scrim-wall-share.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-share.php
 *
 * Shareable video links (1.33.0). The wall page with ?v=<video> scrolls to that video's
 * card and rings it (network.js). This class does the server side:
 *
 *   - resolves the id against what this site has shown: highlights (current and archived),
 *     Showcase, Recently watched, the feed cache and the watch-history archive. An id the
 *     site never showed resolves to nothing, so a link can't put someone else's video on
 *     the page under the site's name;
 *   - gives the page ScrimWall.shared, so a video that has left the page still opens in
 *     the player;
 *   - sets the link preview (og:title, og:image, og:url, Twitter card) to that video, through
 *     Yoast's filters when Yoast runs, as plain tags when it doesn't.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Share {

	const PARAM = 'v';

	/** The resolved shared video for this request; false = not looked up yet. */
	private static $shared = false;

	public static function init() {
		add_action( 'template_redirect', [ __CLASS__, 'prepare' ] );
	}

	/** The share link for a card key (a YouTube id, "vimeo:ID", or a Scrim video uid). */
	public static function url( $key ) {
		$page = Scrim_Wall_Page::url();
		return '' === $page ? '' : add_query_arg( self::PARAM, rawurlencode( (string) $key ), $page );
	}

	/** The ?v= of this request when it is a well-formed card key, else ''. */
	public static function requested() {
		$v = isset( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- a read-only view parameter.
		return '' !== $v && strlen( $v ) <= 64 && Scrim_Providers::is_key( $v ) ? $v : '';
	}

	/** The shared video of this request: id, provider, title, image, watch (or null). */
	public static function shared() {
		if ( false === self::$shared ) {
			$key          = Scrim_Wall_Page::is_network_page() && ! Scrim_Wall_History::is_view() ? self::requested() : '';
			self::$shared = '' !== $key ? self::resolve( $key ) : null;
		}
		return self::$shared;
	}

	/**
	 * Look a card key up in everything the site shows or has shown.
	 *
	 * @return array{id:string, provider:string, title:string, image:string, watch:string}|null
	 */
	public static function resolve( $key ) {
		$split = Scrim_Providers::split( $key );
		if ( ! $split ) {
			return null;
		}
		[ $prov, $vid ] = $split;
		$hit            = null;
		// Showcase first: Scrim videos (uids) only ever come from there.
		foreach ( Scrim_Wall_Showcase::cards() as $c ) {
			if ( $c['id'] === $key ) {
				$hit = [ 'title' => $c['title'], 'image' => $c['poster'] ];
				break;
			}
		}
		if ( ! $hit && 'file' !== $prov ) {
			foreach ( Scrim_Wall_Highlights::all() as $h ) {
				if ( $h['id'] === $key ) {
					$hit = [ 'title' => (string) $h['title'], 'image' => Scrim_Providers::thumbs( $prov, $vid, (string) ( $h['thumb'] ?? '' ) )[1] ];
					break;
				}
			}
		}
		if ( ! $hit && 'file' !== $prov ) {
			foreach ( Scrim_Wall_Lineup::watched()['items'] as $it ) {
				if ( $it['id'] === $key ) {
					$hit = [ 'title' => (string) ( $it['title'] ?? '' ) ];
					break;
				}
			}
		}
		if ( ! $hit && 'file' !== $prov ) {
			foreach ( Scrim_Wall_Feeds::cache()['channels'] as $ch ) {
				foreach ( (array) ( $ch['videos'] ?? [] ) as $v ) {
					if ( ( $v['id'] ?? '' ) === $key ) {
						$hit = [ 'title' => (string) $v['title'], 'image' => Scrim_Providers::thumbs( $prov, $vid, (string) ( $v['thumb'] ?? '' ) )[1] ];
						break 2;
					}
				}
			}
		}
		if ( ! $hit && 'youtube' === $prov ) {
			$hit = self::from_history( $key );
		}
		if ( ! $hit ) {
			return null;
		}
		if ( empty( $hit['image'] ) ) {
			$hit['image'] = Scrim_Providers::thumbs( $prov, $vid )[1];
		}
		if ( 'youtube' === $prov ) {
			$hit['image'] = self::youtube_card_image( $vid );
		}
		return [
			'id'       => (string) $key,
			'provider' => $prov,
			'title'    => '' !== trim( (string) $hit['title'] ) ? (string) $hit['title'] : (string) $key,
			'image'    => (string) $hit['image'],
			'watch'    => Scrim_Providers::watch_url( $prov, $vid ),
		];
	}

	/** A YouTube id in the watch-history archive (newest month first). */
	private static function from_history( $id ) {
		$dir = Scrim_Wall_Plugin::data_dir();
		$idx = Scrim_Wall_History::index();
		if ( '' === $dir || ! $idx || empty( $idx['months'] ) ) {
			return null;
		}
		$months = array_keys( (array) $idx['months'] );
		rsort( $months );
		foreach ( $months as $m ) {
			if ( ! preg_match( '/^\d{4}-\d{2}$/', (string) $m ) ) {
				continue;
			}
			$file = $dir . 'history/' . $m . '.json';
			$raw  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
			if ( '' === $raw || false === strpos( $raw, '"' . $id . '"' ) ) {
				continue; // cheap test before decoding
			}
			$json = json_decode( $raw, true );
			foreach ( (array) ( $json['d'] ?? [] ) as $rows ) {
				foreach ( (array) $rows as $r ) {
					if ( is_array( $r ) && ( $r[0] ?? '' ) === $id ) {
						return [ 'title' => (string) ( $r[1] ?? '' ) ];
					}
				}
			}
		}
		return null;
	}

	/** YouTube's 1280px picture when the video has one (checked once a week), else the 480px one. */
	private static function youtube_card_image( $vid ) {
		$hq   = 'https://i.ytimg.com/vi/' . $vid . '/hqdefault.jpg';
		$max  = 'https://i.ytimg.com/vi/' . $vid . '/maxresdefault.jpg';
		$tkey = 'scrim_wall_maxres_' . md5( $vid );
		$has  = get_transient( $tkey );
		if ( false === $has ) {
			$r   = wp_remote_head( $max, [ 'timeout' => 3, 'redirection' => 0 ] );
			$has = ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) ? 'y' : 'n';
			set_transient( $tkey, $has, WEEK_IN_SECONDS );
		}
		return 'y' === $has ? $max : $hq;
	}

	// ---------------------------------------------------------------- link preview

	/** On the wall page with a known ?v=: swap the link preview to that video. */
	public static function prepare() {
		$s = self::shared();
		if ( ! $s ) {
			return;
		}
		$title = $s['title'];
		$desc  = sprintf( /* translators: %s: the video wall's name */ __( 'Watch it on %s.', 'scrim' ), Scrim_Wall_Plugin::name() );
		$url   = self::url( $s['id'] );
		if ( defined( 'WPSEO_VERSION' ) ) {
			add_filter( 'wpseo_opengraph_title', static fn() => $title );
			add_filter( 'wpseo_opengraph_desc', static fn() => $desc );
			add_filter( 'wpseo_opengraph_url', static fn() => $url );
			add_filter( 'wpseo_opengraph_type', static fn() => 'video.other' );
			add_filter( 'wpseo_twitter_title', static fn() => $title );
			add_filter( 'wpseo_twitter_description', static fn() => $desc );
			add_filter( 'wpseo_twitter_image', static fn() => $s['image'] );
			// The page's own og:image (and its size) would win over ours: drop Yoast's
			// image tags and print the video's picture instead.
			add_filter(
				'wpseo_frontend_presenter_classes',
				static fn( $classes ) => array_values( array_filter( (array) $classes, static fn( $c ) => false === strpos( (string) $c, 'Open_Graph\Image_Presenter' ) ) )
			);
			add_action( 'wpseo_head', [ __CLASS__, 'print_image' ], 40 );
			return;
		}
		add_action(
			'wp_head',
			static function () use ( $title, $desc, $url ) {
				printf( '<meta property="og:type" content="video.other">' . "\n" );
				printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
				printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $desc ) );
				printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $url ) );
				printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
				self::print_image();
				printf( '<meta name="twitter:card" content="summary_large_image">' . "\n" );
				printf( '<meta name="twitter:title" content="%s">' . "\n", esc_attr( $title ) );
				printf( '<meta name="twitter:image" content="%s">' . "\n", esc_url( self::shared()['image'] ) );
			},
			5
		);
	}

	public static function print_image() {
		$s = self::shared();
		if ( $s && '' !== $s['image'] ) {
			printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $s['image'] ) );
		}
	}

	/** What network.js gets as ScrimWall.shared (null without a known ?v=). */
	public static function client_data() {
		$s = self::shared();
		return $s ? [
			'id'    => $s['id'],
			'title' => $s['title'],
			'watch' => $s['watch'],
		] : null;
	}
}
