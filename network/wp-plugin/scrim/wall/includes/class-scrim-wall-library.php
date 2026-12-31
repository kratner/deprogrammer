<?php
/**
 * FILE: class-scrim-wall-library.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-library.php
 *
 * The wall's library as one portable file, `scrim-library.json` (Scrim
 * 1.25.0): categories, channels and highlighted videos. Export writes it; import reads
 * it, shows what would change (dry run), then adds and updates. Import never deletes.
 *
 * Format (version 1):
 *
 *   {
 *     "format": "scrim-library", "version": 1,
 *     "exported": "2026-12-13T22:00:00Z", "source": "https://example.org/",
 *     "categories": [ { "key": "law", "label": "Law & courts" } ],
 *     "channels":   [ { "provider": "youtube", "id": "UC…" (or "url"), "name": "…",
 *                       "url": "https://www.youtube.com/@…", "category": "law", "weight": 40,
 *                       "network": "…", "also": [ "UC…" ] } ],
 *     "videos":     [ { "provider": "youtube", "id": "…11 chars…" (or "url"), "title": "…",
 *                       "channel": "…", "channel_id": "UC…", "note": "…",
 *                       "added": "ISO time", "fresh_from": "ISO time", "pinned": true,
 *                       "archived": true } ]
 *   }
 *
 *   Videos may also be Vimeo (1.29.0): "provider": "vimeo", "id": "76979871" (or a vimeo.com
 *   "url"), with "thumb" and "channel_url" (its picture and author page; looked up from
 *   Vimeo when missing). Channels may be Vimeo too (1.30.0): "provider": "vimeo",
 *   "id": "staff" (a person) or "channels/staffpicks" (a Vimeo channel), or a vimeo.com "url"
 *   (a link to one of its videos works too, looked up on import). "also" is YouTube only.
 *
 * - Matching: categories on key, channels and videos on provider + id. A row that matches
 *   and differs is updated; a new one is added; anything not in the file is left alone.
 * - Where it goes: categories and channels into the option cn_library, merged over the
 *   host's lineup (channels.json) through the `cn_lineup` filter, so a site with no host data
 *   (a fresh install, the test-bed sub-site) gets its whole lineup from an import. Videos
 *   become Highlights (cn_highlights), keeping their added time, pin and archive state so the
 *   wall ages them the same way. New videos go after the existing ones, in file order.
 * - Providers: YouTube and Vimeo. Other providers' rows are listed as skipped.
 * - A row given by URL is resolved on import (a channel @handle needs a YouTube lookup);
 *   a dry run reports it as "looked up on import".
 * - Not in the file: Scrim stages, panes and videos (scrim/export bundles carry those), the
 *   watch history (the host's data), settings and suggestions.
 *
 * Stored names stay cn_* until the rename step, so this is
 * `scrim-wall/library-*` and `wp scrim wall library` for now.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Library {

	const OPTION  = 'scrim_wall_library';
	const FORMAT  = 'scrim-library';
	const VERSION = 1;
	const MAX     = 2000; // rows per list in one file

	public static function init() {
		add_filter( 'scrim_wall_lineup', [ __CLASS__, 'merge' ], 5 ); // before wp-admin additions (10)
	}

	/**
	 * @return array{categories:array, channels:array, category_order:array, removed_categories:array}
	 *   category_order and removed_categories come from the category configurator (1.27.0).
	 */
	public static function stored() {
		$s = get_option( self::OPTION, [] );
		$s = is_array( $s ) ? $s : [];
		return [
			'categories'         => array_values( array_filter( (array) ( $s['categories'] ?? [] ), 'is_array' ) ),
			'channels'           => array_values( array_filter( (array) ( $s['channels'] ?? [] ), 'is_array' ) ),
			'category_order'     => array_values( array_filter( (array) ( $s['category_order'] ?? [] ), 'is_string' ) ),
			'removed_categories' => array_values( array_filter( (array) ( $s['removed_categories'] ?? [] ), 'is_string' ) ),
		];
	}

	/** Save the stored library (every key; Scrim_Wall_Categories and import both go through here). */
	public static function store( array $lib ) {
		update_option( self::OPTION, array_merge( self::stored(), $lib ), false );
		Scrim_Wall_Lineup::reset();
	}

	/** `cn_lineup` filter: imported categories and channels win over the host's copy. */
	public static function merge( array $data ) {
		$lib  = self::stored();
		$cats = array_values( (array) ( $data['categories'] ?? [] ) );
		$at   = array_flip( array_column( $cats, 'key' ) );
		foreach ( $lib['categories'] as $c ) {
			if ( isset( $at[ $c['key'] ] ) ) {
				$cats[ $at[ $c['key'] ] ] = $c + $cats[ $at[ $c['key'] ] ];
			} else {
				$at[ $c['key'] ] = count( $cats );
				$cats[]          = $c;
			}
		}
		$chs = array_values( (array) ( $data['channels'] ?? [] ) );
		$at  = array_flip( array_column( $chs, 'channelId' ) );
		foreach ( $lib['channels'] as $c ) {
			if ( isset( $at[ $c['channelId'] ] ) ) {
				$chs[ $at[ $c['channelId'] ] ] = $c + $chs[ $at[ $c['channelId'] ] ];
			} else {
				$at[ $c['channelId'] ] = count( $chs );
				$chs[]                 = $c;
			}
		}
		// The configurator's removals and order (1.27.0). A category that is removed but still
		// has channels stays, so no channel ever loses its category. Keys the order doesn't
		// list (a new host or imported category) keep their place after the ordered ones.
		$used = array_flip( array_column( $chs, 'category' ) );
		$gone = array_flip( $lib['removed_categories'] );
		$cats = array_values( array_filter( $cats, static fn( $c ) => ! isset( $gone[ $c['key'] ] ) || isset( $used[ $c['key'] ] ) ) );
		if ( $lib['category_order'] ) {
			$rank = array_flip( $lib['category_order'] );
			$pos  = array_flip( array_column( $cats, 'key' ) );
			usort( $cats, static fn( $a, $b ) => [ $rank[ $a['key'] ] ?? PHP_INT_MAX, $pos[ $a['key'] ] ] <=> [ $rank[ $b['key'] ] ?? PHP_INT_MAX, $pos[ $b['key'] ] ] );
		}
		$data['categories'] = $cats;
		$data['channels']   = $chs;
		return $data;
	}

	// ----------------------------------------------------------------------------- export

	public static function export() {
		$iso = static fn( $t ) => $t ? gmdate( 'c', (int) $t ) : null;
		return [
			'format'     => self::FORMAT,
			'version'    => self::VERSION,
			'exported'   => gmdate( 'c' ),
			'source'     => home_url( '/' ),
			'categories' => array_map( static fn( $c ) => [ 'key' => (string) $c['key'], 'label' => (string) $c['label'] ], Scrim_Wall_Lineup::categories() ),
			'channels'   => array_map( static function ( $c ) {
				$prov = Scrim_Providers::channel_provider( (string) $c['channelId'] );
				$row  = [
					'provider' => $prov,
					'id'       => 'youtube' === $prov ? (string) $c['channelId'] : preg_replace( '~^[a-z]+:~', '', (string) $c['channelId'] ),
					'name'     => (string) $c['name'],
					'url'      => (string) $c['url'],
					'category' => (string) $c['category'],
					'weight'   => Scrim_Wall_Lineup::weight( $c ),
				];
				if ( ! empty( $c['network'] ) ) {
					$row['network'] = (string) $c['network'];
				}
				if ( ! empty( $c['mergedFanChannels'] ) ) {
					$row['also'] = array_values( array_column( $c['mergedFanChannels'], 'channelId' ) );
				}
				return $row;
			}, Scrim_Wall_Lineup::channels() ),
			'videos'     => array_map( static fn( $h ) => array_filter( [
				'provider'   => Scrim_Wall_Highlights::provider_of( $h['id'] )[0],
				'id'         => Scrim_Wall_Highlights::provider_of( $h['id'] )[1],
				'thumb'      => (string) ( $h['thumb'] ?? '' ),
				'channel_url' => (string) ( $h['channel_url'] ?? '' ),
				'title'      => (string) ( $h['title'] ?? '' ),
				'channel'    => (string) ( $h['channel'] ?? '' ),
				'channel_id' => (string) ( $h['channel_id'] ?? '' ),
				'note'       => (string) ( $h['note'] ?? '' ),
				'added'      => $iso( $h['added'] ?? 0 ),
				'fresh_from' => $iso( $h['fresh_from'] ?? 0 ),
				'pinned'     => ! empty( $h['pinned'] ) ?: null,
				'archived'   => ! empty( $h['archived'] ) ?: null,
			], static fn( $v ) => null !== $v && '' !== $v ), Scrim_Wall_Highlights::all() ),
		];
	}

	// ----------------------------------------------------------------------------- import

	/**
	 * A decoded library file reduced to the fields import() reads, each sanitized (1.33.4).
	 * The admin screen keeps the uploaded file between its preview and its apply step, so it
	 * keeps this copy, never the raw upload. import() still checks every value itself.
	 *
	 * @param mixed $lib the decoded file.
	 * @return array|null null when it isn't a list-shaped file at all.
	 */
	public static function clean( $lib ) {
		if ( ! is_array( $lib ) ) {
			return null;
		}
		$text = static fn( $v, $max ) => mb_substr( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ), 0, $max );
		$rows = static function ( $list, $fields ) {
			if ( ! is_array( $list ) ) {
				return [];
			}
			$out = [];
			foreach ( array_slice( $list, 0, self::MAX + 1 ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$keep = [];
				foreach ( $fields as $k => $fn ) {
					if ( array_key_exists( $k, $row ) ) {
						$keep[ $k ] = $fn( $row[ $k ] );
					}
				}
				$out[] = $keep;
			}
			return $out;
		};
		$key  = static fn( $v ) => sanitize_key( is_scalar( $v ) ? (string) $v : '' );
		$url  = static fn( $v ) => esc_url_raw( is_scalar( $v ) ? (string) $v : '' );
		$int  = static fn( $v ) => (int) ( is_scalar( $v ) ? $v : 0 );
		$bool = static fn( $v ) => (bool) $v;
		$str  = static fn( $max ) => static fn( $v ) => $text( $v, $max );
		$out  = [
			'format'  => $text( $lib['format'] ?? '', 40 ),
			'version' => $int( $lib['version'] ?? 0 ),
		];
		if ( array_key_exists( 'categories', $lib ) ) {
			$out['categories'] = $rows( $lib['categories'], [ 'key' => $key, 'label' => $str( 60 ) ] );
		}
		if ( array_key_exists( 'channels', $lib ) ) {
			$out['channels'] = $rows( $lib['channels'], [
				'provider' => $key,
				'id'       => $str( 120 ),
				'name'     => $str( 120 ),
				'url'      => $url,
				'category' => $key,
				'weight'   => $int,
				'network'  => $str( 120 ),
				'also'     => static fn( $v ) => array_values( array_filter( array_map( static fn( $x ) => sanitize_text_field( is_scalar( $x ) ? (string) $x : '' ), is_array( $v ) ? array_slice( $v, 0, 50 ) : [] ) ) ),
			] );
		}
		if ( array_key_exists( 'videos', $lib ) ) {
			$out['videos'] = $rows( $lib['videos'], [
				'provider'    => $key,
				'id'          => $str( 120 ),
				'url'         => $url,
				'thumb'       => $url,
				'channel_url' => $url,
				'title'       => $str( 200 ),
				'channel'     => $str( 120 ),
				'channel_id'  => $str( 40 ),
				'note'        => $str( 280 ),
				'added'       => $str( 40 ),
				'fresh_from'  => $str( 40 ),
				'pinned'      => $bool,
				'archived'    => $bool,
			] );
		}
		return $out;
	}

	/**
	 * Check a library file and, unless $dry_run, apply it.
	 *
	 * @param mixed $lib  the decoded file (array) or its JSON text.
	 * @return array|WP_Error per list: added, updated, unchanged (count), skipped (with reasons).
	 */
	public static function import( $lib, $dry_run = true ) {
		if ( is_string( $lib ) ) {
			$lib = json_decode( $lib, true );
		}
		if ( ! is_array( $lib ) || self::FORMAT !== ( $lib['format'] ?? '' ) ) {
			return new WP_Error( 'scrim_wall_library_format', 'Not a scrim-library file (its "format" must be "scrim-library").' );
		}
		if ( (int) ( $lib['version'] ?? 0 ) < 1 || (int) $lib['version'] > self::VERSION ) {
			return new WP_Error( 'scrim_wall_library_version', sprintf( 'This site reads scrim-library version %d; the file is version %s.', self::VERSION, (string) ( $lib['version'] ?? '?' ) ) );
		}
		foreach ( [ 'categories', 'channels', 'videos' ] as $k ) {
			if ( isset( $lib[ $k ] ) && ( ! is_array( $lib[ $k ] ) || count( $lib[ $k ] ) > self::MAX ) ) {
				return new WP_Error( 'scrim_wall_library_list', sprintf( '"%s" must be a list of at most %d rows.', $k, self::MAX ) );
			}
		}
		$store = self::stored();
		$out   = [ 'dry_run' => (bool) $dry_run ];

		// Categories.
		$r        = self::report();
		$have     = array_column( Scrim_Wall_Lineup::categories(), null, 'key' );
		$cat_keys = array_flip( array_keys( $have ) );
		$lib_cats = array_column( $store['categories'], null, 'key' );
		$touched  = []; // category keys this file adds or changes
		foreach ( (array) ( $lib['categories'] ?? [] ) as $i => $c ) {
			$key   = is_array( $c ) ? sanitize_key( (string) ( $c['key'] ?? '' ) ) : '';
			$label = is_array( $c ) ? mb_substr( trim( sanitize_text_field( (string) ( $c['label'] ?? '' ) ) ), 0, 60 ) : '';
			if ( '' === $key || '' === $label ) {
				$r['skipped'][] = [ 'row' => $i + 1, 'reason' => 'needs a key and a label' ];
				continue;
			}
			$cat_keys[ $key ] = true;
			if ( ! isset( $have[ $key ] ) ) {
				$r['added'][]      = $label;
				$lib_cats[ $key ] = [ 'key' => $key, 'label' => $label ];
				$touched[ $key ]  = true;
			} elseif ( $have[ $key ]['label'] !== $label ) {
				$r['updated'][]    = sprintf( '%s (was %s)', $label, $have[ $key ]['label'] );
				$lib_cats[ $key ] = [ 'key' => $key, 'label' => $label ];
				$touched[ $key ]  = true;
			} else {
				++$r['unchanged'];
			}
		}
		$out['categories'] = $r;

		// Channels.
		$r        = self::report();
		$have     = Scrim_Wall_Lineup::by_id();
		$lib_chs  = array_column( $store['channels'], null, 'channelId' );
		$seen     = [];
		$handles  = []; // @handle -> channel id, so a row given by URL matches without a lookup
		foreach ( $have as $hid => $h ) {
			if ( preg_match( '~youtube\.com/(@[^/?#]+)~i', (string) ( $h['url'] ?? '' ), $m ) ) {
				$handles[ strtolower( rawurldecode( $m[1] ) ) ] = $hid;
			}
		}
		$weights  = array_map( [ 'Scrim_Wall_Lineup', 'weight' ], array_values( $have ) );
		sort( $weights );
		$median   = $weights ? $weights[ intdiv( count( $weights ), 2 ) ] : 50;
		foreach ( (array) ( $lib['channels'] ?? [] ) as $i => $c ) {
			$label = is_array( $c ) ? (string) ( $c['name'] ?? $c['id'] ?? $c['url'] ?? '' ) : '';
			$skip  = static function ( $why ) use ( &$r, $i, $label ) {
				$r['skipped'][] = [ 'row' => $i + 1, 'name' => $label, 'reason' => $why ];
			};
			if ( ! is_array( $c ) ) {
				$skip( 'not an object' );
				continue;
			}
			$prov = strtolower( (string) ( $c['provider'] ?? 'youtube' ) );
			if ( ! in_array( $prov, [ 'youtube', 'vimeo' ], true ) ) {
				$skip( sprintf( 'provider "%s" isn\'t supported yet', $prov ) );
				continue;
			}
			$cat = sanitize_key( (string) ( $c['category'] ?? '' ) );
			if ( ! isset( $cat_keys[ $cat ] ) ) {
				$skip( '' === $cat ? 'needs a category' : sprintf( 'category "%s" isn\'t on this site or in the file', $cat ) );
				continue;
			}
			$name = mb_substr( trim( sanitize_text_field( (string) ( $c['name'] ?? '' ) ) ), 0, 120 );
			$url  = esc_url_raw( (string) ( $c['url'] ?? '' ) );
			if ( 'vimeo' === $prov ) { // 1.30.0: id "staff" or "channels/staffpicks", or a vimeo.com link
				$cid = '' !== (string) ( $c['id'] ?? '' ) ? Scrim_Providers::channel_id( 'vimeo:' . preg_replace( '~^vimeo:~', '', (string) $c['id'] ) ) : '';
				$cid = '' !== $cid ? $cid : Scrim_Providers::channel_id( $url );
				if ( '' === $cid && ( '' === $url || ! Scrim_Providers::parse( $url ) ) ) {
					$skip( 'needs a Vimeo channel id or link' );
					continue;
				}
			} else {
				$cid = preg_match( '/^UC[\w-]{22}$/', (string) ( $c['id'] ?? '' ) ) ? (string) $c['id']
					: ( preg_match( '~youtube\.com/channel/(UC[\w-]{22})~', (string) ( $c['url'] ?? '' ), $m ) ? $m[1] : '' );
			}
			if ( '' === $cid && preg_match( '~youtube\.com/(@[^/?#]+)~i', $url, $m ) ) {
				$cid = $handles[ strtolower( rawurldecode( $m[1] ) ) ] ?? '';
			}
			if ( '' === $cid ) {
				if ( '' === $url ) {
					$skip( 'needs a channel id (UC…) or url' );
					continue;
				}
				if ( $dry_run ) { // resolving a handle or a video's channel is a request: leave it for the real import
					$r['added'][] = ( '' !== $name ? $name : $url ) . ' (looked up on import)';
					continue;
				}
				$found = Scrim_Wall_Lineup_Admin::resolve( $url );
				if ( is_wp_error( $found ) ) {
					$skip( $found->get_error_message() );
					continue;
				}
				$cid  = $found['channelId'];
				$name = '' !== $name ? $name : $found['name'];
				$url  = $found['url'];
			}
			if ( 'vimeo' === $prov && ! isset( $have[ $cid ] ) && ! isset( $seen[ $cid ] ) && ! $dry_run ) {
				$found = Scrim_Wall_Lineup_Admin::resolve_vimeo( $cid ); // a new Vimeo channel: check its feed is there, and take its name
				if ( is_wp_error( $found ) ) {
					$skip( $found->get_error_message() );
					continue;
				}
				$name = '' !== $name ? $name : $found['name'];
			}
			if ( isset( $seen[ $cid ] ) ) {
				$skip( 'listed twice in the file' );
				continue;
			}
			$seen[ $cid ] = true;
			$cur          = $have[ $cid ] ?? null;
			$row          = [
				'name'      => '' !== $name ? $name : (string) ( $cur['name'] ?? $cid ),
				'url'       => '' !== $url ? $url : (string) ( $cur['url'] ?? Scrim_Providers::channel_url( $cid ) ),
				'channelId' => $cid,
				'category'  => $cat,
				'weight'    => isset( $c['weight'] ) ? max( 1, min( 100, (int) $c['weight'] ) ) : ( $cur ? Scrim_Wall_Lineup::weight( $cur ) : max( 1, (int) $median ) ),
			];
			if ( ! empty( $c['network'] ) ) {
				$row['network'] = mb_substr( sanitize_text_field( (string) $c['network'] ), 0, 120 );
			}
			$also = 'vimeo' === $prov ? [] : array_values( array_filter( (array) ( $c['also'] ?? [] ), static fn( $x ) => is_string( $x ) && preg_match( '/^UC[\w-]{22}$/', $x ) ) );
			if ( $also ) {
				$row['mergedFanChannels'] = array_map( static fn( $x ) => [ 'channelId' => $x ], $also );
			}
			if ( ! $cur ) {
				$r['added'][]      = $row['name'];
				$lib_chs[ $cid ] = $row;
				continue;
			}
			$diff = [];
			foreach ( [ 'name', 'url', 'category', 'weight', 'network' ] as $f ) {
				if ( isset( $row[ $f ] ) && (string) $row[ $f ] !== (string) ( 'weight' === $f ? Scrim_Wall_Lineup::weight( $cur ) : ( $cur[ $f ] ?? '' ) ) ) {
					$diff[] = $f;
				}
			}
			if ( $also && array_column( $cur['mergedFanChannels'] ?? [], 'channelId' ) !== $also ) {
				$diff[] = 'also';
			}
			if ( $diff ) {
				$r['updated'][]    = sprintf( '%s (%s)', $row['name'], implode( ', ', $diff ) );
				$lib_chs[ $cid ] = $row + ( $lib_chs[ $cid ] ?? [] );
			} else {
				++$r['unchanged'];
			}
		}
		$out['channels'] = $r;

		// Videos -> Highlights.
		$r     = self::report();
		$list  = Scrim_Wall_Highlights::all();
		$at    = array_flip( array_column( $list, 'id' ) );
		$seen  = [];
		$time  = static function ( $v ) {
			$t = is_numeric( $v ) ? (int) $v : ( is_string( $v ) && '' !== $v ? strtotime( $v ) : 0 );
			return $t && $t <= time() + DAY_IN_SECONDS ? (int) $t : 0;
		};
		foreach ( (array) ( $lib['videos'] ?? [] ) as $i => $v ) {
			$label = is_array( $v ) ? (string) ( $v['title'] ?? $v['id'] ?? $v['url'] ?? '' ) : '';
			$skip  = static function ( $why ) use ( &$r, $i, $label ) {
				$r['skipped'][] = [ 'row' => $i + 1, 'name' => $label, 'reason' => $why ];
			};
			if ( ! is_array( $v ) ) {
				$skip( 'not an object' );
				continue;
			}
			$prov = strtolower( (string) ( $v['provider'] ?? 'youtube' ) );
			if ( ! in_array( $prov, [ 'youtube', 'vimeo' ], true ) ) {
				$skip( sprintf( 'provider "%s" isn\'t supported yet', $prov ) );
				continue;
			}
			$raw = (string) ( $v['id'] ?? $v['url'] ?? '' );
			if ( 'vimeo' === $prov && ctype_digit( $raw ) ) {
				$raw = 'vimeo:' . $raw;
			}
			$id = Scrim_Wall_Highlights::video_id( $raw );
			if ( '' === $id || Scrim_Wall_Highlights::provider_of( $id )[0] !== $prov ) {
				$skip( 'vimeo' === $prov ? 'needs a Vimeo video id or link' : 'needs a YouTube video id or link' );
				continue;
			}
			if ( isset( $seen[ $id ] ) ) {
				$skip( 'listed twice in the file' );
				continue;
			}
			$seen[ $id ] = true;
			$row         = [
				'title'      => mb_substr( trim( sanitize_text_field( (string) ( $v['title'] ?? '' ) ) ), 0, 200 ),
				'channel'    => mb_substr( trim( sanitize_text_field( (string) ( $v['channel'] ?? '' ) ) ), 0, 120 ),
				'channel_id' => preg_match( '/^UC[\w-]{22}$/', (string) ( $v['channel_id'] ?? '' ) ) ? (string) $v['channel_id'] : '',
				'note'       => mb_substr( trim( sanitize_text_field( (string) ( $v['note'] ?? '' ) ) ), 0, 280 ),
			];
			if ( 'youtube' !== $prov ) { // its picture and author page come along (1.29.0)
				$row['thumb']       = esc_url_raw( (string) ( $v['thumb'] ?? '' ) );
				$row['channel_url'] = esc_url_raw( (string) ( $v['channel_url'] ?? '' ) );
			}
			if ( isset( $at[ $id ] ) ) {
				$cur  = $list[ $at[ $id ] ];
				$diff = [];
				foreach ( array_keys( $row ) as $f ) {
					if ( '' !== $row[ $f ] && $row[ $f ] !== (string) ( $cur[ $f ] ?? '' ) ) {
						$cur[ $f ] = $row[ $f ];
						$diff[]    = $f;
					}
				}
				foreach ( [ 'pinned', 'archived' ] as $f ) {
					if ( array_key_exists( $f, $v ) && (bool) $v[ $f ] !== ! empty( $cur[ $f ] ) ) {
						if ( $v[ $f ] ) {
							$cur[ $f ] = true;
						} else {
							unset( $cur[ $f ] );
						}
						$diff[] = $f;
					}
				}
				if ( $diff ) {
					$r['updated'][]         = sprintf( '%s (%s)', $cur['title'], implode( ', ', $diff ) );
					$list[ $at[ $id ] ] = $cur;
				} else {
					++$r['unchanged'];
				}
				continue;
			}
			// A Vimeo video needs its picture from Vimeo, so it's looked up even with a title.
			if ( '' === $row['title'] || ( 'youtube' !== $prov && '' === $row['thumb'] ) ) {
				if ( $dry_run ) {
					$r['added'][] = ( '' !== $row['title'] ? $row['title'] : $id ) . ' (' . ( '' === $row['title'] ? 'title' : 'picture' ) . ' looked up on import)';
					continue;
				}
				$meta = Scrim_Wall_Highlights::lookup( $id );
				if ( ! $meta && '' === $row['title'] ) {
					$skip( sprintf( 'no title, and %s didn\'t return the video', Scrim_Providers::label( $prov ) ) );
					continue;
				}
				$meta = (array) $meta + [ 'title' => '', 'channel' => '', 'channel_id' => '', 'handle' => '', 'thumb' => '', 'channel_url' => '' ];
				foreach ( [ 'title', 'channel', 'channel_id', 'thumb', 'channel_url' ] as $f ) {
					if ( isset( $row[ $f ] ) && '' === $row[ $f ] ) {
						$row[ $f ] = 'title' === $f ? mb_substr( $meta['title'], 0, 200 ) : $meta[ $f ];
					}
				}
				$row['handle'] = $meta['handle'];
			}
			$row = array_filter( $row, static fn( $x, $k ) => '' !== $x || in_array( $k, [ 'title', 'channel', 'channel_id', 'note' ], true ), ARRAY_FILTER_USE_BOTH );
			$item = [ 'id' => $id ] + $row + [ 'handle' => '', 'added' => $time( $v['added'] ?? '' ) ?: time() ];
			if ( $time( $v['fresh_from'] ?? '' ) ) {
				$item['fresh_from'] = $time( $v['fresh_from'] );
			}
			if ( ! empty( $v['pinned'] ) ) {
				$item['pinned'] = true;
			}
			if ( ! empty( $v['archived'] ) ) {
				$item['archived'] = true;
			}
			$r['added'][] = $item['title'];
			$at[ $id ]    = count( $list );
			$list[]       = $item;
		}
		$out['videos'] = $r;

		if ( ! $dry_run ) {
			if ( $out['categories']['added'] || $out['categories']['updated'] || $out['channels']['added'] || $out['channels']['updated'] ) {
				// An imported category comes back even if the configurator removed it earlier.
				$store['removed_categories'] = array_values( array_diff( $store['removed_categories'], array_keys( $touched ) ) );
				self::store( [ 'categories' => array_values( $lib_cats ), 'channels' => array_values( $lib_chs ), 'removed_categories' => $store['removed_categories'] ] );
				if ( $out['channels']['added'] ) {
					$out['next'] = 'New channels\' videos arrive at the next feed refresh (or run scrim-wall/refresh-feeds now).';
				}
			}
			if ( $out['videos']['added'] || $out['videos']['updated'] ) {
				Scrim_Wall_Highlights::put( $list );
			}
		}
		return $out;
	}

	private static function report() {
		return [ 'added' => [], 'updated' => [], 'unchanged' => 0, 'skipped' => [] ];
	}

	/** One line per list, for notices and the CLI. */
	public static function summary( array $res ) {
		$lines = [];
		foreach ( [ 'categories' => 'Categories', 'channels' => 'Channels', 'videos' => 'Videos' ] as $k => $label ) {
			$r       = $res[ $k ];
			$lines[] = sprintf( '%s: %d %s, %d %s, %d unchanged, %d skipped', $label, count( $r['added'] ), $res['dry_run'] ? 'to add' : 'added', count( $r['updated'] ), $res['dry_run'] ? 'to update' : 'updated', $r['unchanged'], count( $r['skipped'] ) );
		}
		return $lines;
	}

	/** Forget everything imported into the lineup (highlights are left as they are). */
	public static function reset() {
		delete_option( self::OPTION );
		Scrim_Wall_Lineup::reset();
	}
}
