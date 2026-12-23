<?php
/**
 * FILE: class-scrim-wall-feeds.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-feeds.php
 *
 * Fetches each channel's latest uploads in the background (WP-Cron) and caches them in the
 * cn_videos option. Page views only read the cache, so visitors never wait on YouTube.
 *
 * Two sources:
 *   rss  https://www.youtube.com/feeds/videos.xml?channel_id=…  (no key; goes down a few
 *        times a year, e.g. every channel 404'd in Oct 2026)
 *   api  YouTube Data API v3 playlistItems.list on the channel's uploads playlist (UU…).
 *        Needs a key; 1 quota unit per channel per refresh (47 channels every 30 min ≈
 *        2,300 of the free 10,000 units a day).
 * A channel that fails keeps its last good videos, so an outage shows slightly stale videos
 * rather than an empty page.
 *
 * Shorts: RSS marks them with a /shorts/ link. The API doesn't, so each new API video gets
 * one HEAD request to youtube.com/shorts/<id> (200 = Short, redirect = not), cached forever.
 *
 * Vimeo channels (1.30.0): a lineup id "vimeo:<user>" or "vimeo:channels/<name>" is
 * read from Vimeo's public RSS feed whatever the source setting (there's no key to use).
 * Its videos are stored as "vimeo:<id>" with their picture and length, are never Shorts,
 * and the feed's picture is the channel's avatar.
 *
 * Test mode: when SCRIM_WALL_FIXTURE_DIR is defined, feeds are read from <dir>/<channelId>.xml
 * instead of the network (dev/docker-compose.yml sets it). A Vimeo id's file name has
 * ":" and "/" turned into "_" (vimeo_staff.xml).
 */

defined( 'ABSPATH' ) || exit;

use WpOrg\Requests\Requests;

final class Scrim_Wall_Feeds {

	const OPTION_VIDEOS = 'scrim_wall_videos';
	const OPTION_SHORTS = 'scrim_wall_shorts';
	const LOCK          = 'scrim_wall_refresh_lock';
	const UA            = 'Mozilla/5.0 (compatible; ScrimWall/1.0)';

	/** Vimeo channel avatars read from their feeds during this refresh. */
	private static $feed_avatars = [];

	/** @return array{refreshed_at:int, channels:array} */
	public static function cache() {
		$c = get_option( self::OPTION_VIDEOS, [] );
		return is_array( $c ) ? $c + [ 'refreshed_at' => 0, 'channels' => [] ] : [ 'refreshed_at' => 0, 'channels' => [] ];
	}

	/**
	 * Refresh every listed channel. Returns a summary for the CLI and admin screen.
	 *
	 * @return array{ok:int, failed:int, source:string, errors:array<string,string>, skipped?:bool}
	 */
	public static function refresh_all() {
		if ( get_transient( self::LOCK ) ) {
			return [ 'ok' => 0, 'failed' => 0, 'source' => '', 'errors' => [], 'skipped' => true ];
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		$source   = Scrim_Wall_Settings::effective_source();
		$channels = Scrim_Wall_Lineup::channels();
		$cache    = self::cache();
		$now      = time();
		$errors   = [];
		$ok       = 0;

		$results = self::fetch_many( wp_list_pluck( $channels, 'channelId' ), $source );

		$fresh = [];
		foreach ( $channels as $ch ) {
			$id   = $ch['channelId'];
			$prev = $cache['channels'][ $id ] ?? [ 'videos' => [], 'success_at' => 0 ];
			$res  = $results[ $id ] ?? new WP_Error( 'scrim_wall_missing', 'No response' );
			if ( is_wp_error( $res ) ) {
				$errors[ $ch['name'] ] = $res->get_error_message();
				$fresh[ $id ]          = [
					'ok'         => false,
					'source'     => self::source_for( $id, $source ),
					'checked_at' => $now,
					'success_at' => (int) ( $prev['success_at'] ?? 0 ),
					'error'      => $res->get_error_message(),
					'videos'     => $prev['videos'] ?? [], // keep the last good copy
				];
			} else {
				++$ok;
				$fresh[ $id ] = [
					'ok'         => true,
					'source'     => self::source_for( $id, $source ),
					'checked_at' => $now,
					'success_at' => $now,
					'error'      => '',
					'videos'     => $res,
				];
			}
		}

		if ( 'api' === $source && Scrim_Wall_Settings::get( 'exclude_shorts' ) && ! defined( 'SCRIM_WALL_FIXTURE_DIR' ) ) {
			self::classify_shorts( $fresh );
		}

		update_option( self::OPTION_VIDEOS, [ 'refreshed_at' => $now, 'channels' => $fresh ], false );
		self::maybe_refresh_meta();
		self::store_feed_avatars();
		delete_transient( self::LOCK );

		return [ 'ok' => $ok, 'failed' => count( $errors ), 'source' => $source, 'errors' => $errors ];
	}

	/**
	 * Fetch many channels in parallel.
	 *
	 * @return array<string, array|WP_Error> channelId => videos or error
	 */
	private static function fetch_many( array $ids, $source ) {
		$out                = [];
		self::$feed_avatars = [];
		if ( defined( 'SCRIM_WALL_FIXTURE_DIR' ) ) {
			foreach ( $ids as $id ) {
				$file       = trailingslashit( SCRIM_WALL_FIXTURE_DIR ) . str_replace( [ ':', '/' ], '_', $id ) . '.xml';
				$out[ $id ] = is_readable( $file )
					? self::parse_for( $id, (string) file_get_contents( $file ), 'rss' )
					: new WP_Error( 'scrim_wall_http', 'HTTP 404 (no fixture)' );
			}
			return $out;
		}

		$requests = [];
		foreach ( $ids as $id ) {
			$requests[ $id ] = [
				'url'     => self::url_for( $id, $source ),
				'type'    => Requests::GET,
				'headers' => [ 'User-Agent' => self::UA, 'Accept-Language' => 'en-US,en;q=0.8' ],
			];
		}
		foreach ( array_chunk( $requests, 12, true ) as $batch ) {
			$responses = self::request_multiple( $batch );
			foreach ( $responses as $id => $r ) {
				if ( $r instanceof Exception ) {
					$out[ $id ] = new WP_Error( 'scrim_wall_http', $r->getMessage() );
				} elseif ( 200 !== (int) $r->status_code ) {
					$out[ $id ] = new WP_Error( 'scrim_wall_http', 'HTTP ' . $r->status_code . self::api_error_reason( $r->body ) );
				} else {
					$out[ $id ] = self::parse_for( $id, $r->body, $source );
				}
			}
		}
		return $out;
	}

	private static function request_multiple( array $batch, array $extra = [] ) {
		_wp_http_get_object(); // makes sure the Requests library is loaded
		return Requests::request_multiple(
			$batch,
			$extra + [
				'timeout'          => 15,
				'connect_timeout'  => 10,
				'follow_redirects' => true,
				'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
			]
		);
	}

	/** Where a channel's videos come from: other hosts always use their feed. */
	private static function source_for( $channel_id, $source ) {
		return Scrim_Providers::is_channel_id( $channel_id ) ? 'rss' : $source;
	}

	/** Parse one fetched feed into its video list. */
	private static function parse_for( $channel_id, $body, $source ) {
		if ( Scrim_Providers::is_channel_id( $channel_id ) ) {
			$feed = self::parse_vimeo( $body );
			if ( is_wp_error( $feed ) ) {
				return $feed;
			}
			if ( '' !== $feed['avatar'] ) {
				self::$feed_avatars[ $channel_id ] = $feed['avatar'];
			}
			return $feed['videos'];
		}
		return 'api' === $source ? self::parse_api( $body ) : self::parse_rss( $body );
	}

	/** Keep the avatars Vimeo feeds carried, beside the YouTube ones. */
	private static function store_feed_avatars() {
		if ( ! self::$feed_avatars ) {
			return;
		}
		$meta = get_option( self::OPTION_META, [] );
		$meta = is_array( $meta ) ? $meta : [];
		foreach ( self::$feed_avatars as $id => $url ) {
			$meta['channels'][ $id ] = [ 'avatar' => $url ];
		}
		update_option( self::OPTION_META, $meta, false );
	}

	private static function url_for( $channel_id, $source ) {
		if ( Scrim_Providers::is_channel_id( $channel_id ) ) {
			return Scrim_Providers::channel_feed( $channel_id );
		}
		if ( 'api' === $source ) {
			return add_query_arg(
				[
					'part'       => 'snippet,contentDetails',
					'maxResults' => 15,
					'playlistId' => 'UU' . substr( $channel_id, 2 ),
					'key'        => Scrim_Wall_Settings::api_key(),
				],
				'https://www.googleapis.com/youtube/v3/playlistItems'
			);
		}
		return 'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( $channel_id );
	}

	/** Pull a human-readable reason out of a Data API error body, if there is one. */
	private static function api_error_reason( $body ) {
		$j = json_decode( (string) $body, true );
		$reason = $j['error']['errors'][0]['reason'] ?? ( $j['error']['message'] ?? '' );
		return $reason ? ' (' . sanitize_text_field( $reason ) . ')' : '';
	}

	/** @return array|WP_Error list of {id, title, published, short} */
	public static function parse_rss( $xml ) {
		$prev = libxml_use_internal_errors( true );
		$doc  = simplexml_load_string( (string) $xml );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $doc ) {
			return new WP_Error( 'scrim_wall_parse', 'Feed is not valid XML' );
		}
		$doc->registerXPathNamespace( 'a', 'http://www.w3.org/2005/Atom' );
		$videos = [];
		foreach ( $doc->xpath( '//a:entry' ) as $entry ) {
			$yt   = $entry->children( 'http://www.youtube.com/xml/schemas/2015' );
			$id   = (string) $yt->videoId;
			$href = '';
			foreach ( $entry->link as $link ) {
				if ( 'alternate' === (string) $link['rel'] ) {
					$href = (string) $link['href'];
				}
			}
			$published = strtotime( (string) $entry->published );
			if ( ! preg_match( '/^[\w-]{11}$/', $id ) || ! $published ) {
				continue;
			}
			$videos[] = [
				'id'        => $id,
				'title'     => wp_strip_all_tags( (string) $entry->title ),
				'published' => $published,
				'short'     => false !== strpos( $href, '/shorts/' ),
			];
		}
		return $videos;
	}

	/**
	 * A Vimeo feed (RSS 2.0 + Media RSS): the channel's name and picture and its videos.
	 * Each video: {id: "vimeo:<id>", title, published, short: false, thumb, duration}.
	 *
	 * @return array{name:string, avatar:string, videos:array}|WP_Error
	 */
	public static function parse_vimeo( $xml ) {
		$prev = libxml_use_internal_errors( true );
		$doc  = simplexml_load_string( (string) $xml );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $doc || ! isset( $doc->channel ) ) {
			return new WP_Error( 'scrim_wall_parse', 'Feed is not valid RSS' );
		}
		$m      = 'http://search.yahoo.com/mrss/';
		$videos = [];
		$author = '';
		foreach ( $doc->channel->item as $item ) {
			$id        = preg_match( '~vimeo\.com/(?:[\w-]+/)*(\d{3,12})/?$~', trim( (string) $item->link ), $mm ) ? $mm[1] : ''; // /ID or /channels/<name>/ID
			$published = strtotime( (string) $item->pubDate );
			if ( '' === $id || ! $published ) {
				continue;
			}
			$media = $item->children( $m )->content;
			$tn    = $media ? $media->children( $m )->thumbnail : null;
			$thumb = $tn && $tn->attributes() ? (string) $tn->attributes()['url'] : '';
			if ( '' === $author && $media ) {
				$author = trim( (string) $media->children( $m )->credit );
			}
			$videos[] = [
				'id'        => 'vimeo:' . $id,
				'title'     => wp_strip_all_tags( (string) $item->title ),
				'published' => $published,
				'short'     => false,
				'thumb'     => esc_url_raw( $thumb ),
				'duration'  => $media ? (int) $media->attributes()['duration'] : 0,
			];
		}
		// "Vimeo / Vimeo Staff Picks" (a channel) or "Vimeo / Name’s videos" (a person).
		$title = trim( preg_replace( '~^Vimeo\s*/\s*~u', '', (string) $doc->channel->title ) );
		$name  = preg_match( '~(?:’|\')s videos$~u', $title ) && '' !== $author ? $author : preg_replace( '~(?:’|\')s videos$~u', '', $title );
		return [
			'name'   => sanitize_text_field( $name ),
			'avatar' => esc_url_raw( (string) $doc->channel->image->url ),
			'videos' => $videos,
		];
	}

	/** @return array|WP_Error list of {id, title, published, short} */
	public static function parse_api( $json ) {
		$j = json_decode( (string) $json, true );
		if ( ! is_array( $j ) || ! isset( $j['items'] ) ) {
			return new WP_Error( 'scrim_wall_parse', 'Unexpected API response' );
		}
		$videos = [];
		foreach ( $j['items'] as $item ) {
			$id        = $item['contentDetails']['videoId'] ?? '';
			$published = strtotime( $item['contentDetails']['videoPublishedAt'] ?? '' );
			$title     = (string) ( $item['snippet']['title'] ?? '' );
			// Skip private/deleted entries and scheduled premieres that haven't aired.
			if ( ! preg_match( '/^[\w-]{11}$/', $id ) || ! $published || $published > time() + 300
				|| in_array( $title, [ 'Private video', 'Deleted video' ], true ) ) {
				continue;
			}
			$videos[] = [ 'id' => $id, 'title' => wp_strip_all_tags( $title ), 'published' => $published, 'short' => null ];
		}
		return $videos;
	}

	/** Fill in 'short' for API videos, using a permanent cache of earlier answers. */
	private static function classify_shorts( array &$fresh ) {
		$known   = get_option( self::OPTION_SHORTS, [] );
		$known   = is_array( $known ) ? $known : [];
		$cutoff  = time() - Scrim_Wall_Settings::get( 'max_age_days' ) * DAY_IN_SECONDS;
		$unknown = [];
		foreach ( $fresh as $ch ) {
			foreach ( $ch['videos'] as $v ) {
				if ( null === $v['short'] && ! isset( $known[ $v['id'] ] ) && $v['published'] >= $cutoff ) {
					$unknown[ $v['id'] ] = [
						'url'     => 'https://www.youtube.com/shorts/' . $v['id'],
						'type'    => Requests::HEAD,
						'headers' => [ 'User-Agent' => self::UA ],
					];
				}
			}
		}
		foreach ( array_chunk( array_slice( $unknown, 0, 200, true ), 20, true ) as $batch ) {
			foreach ( self::request_multiple( $batch, [ 'follow_redirects' => false ] ) as $vid => $r ) {
				if ( ! ( $r instanceof Exception ) && in_array( (int) $r->status_code, [ 200, 301, 302, 303, 307 ], true ) ) {
					$known[ $vid ] = 200 === (int) $r->status_code ? 1 : 0;
				}
			}
		}
		// Keep only ids still in the cache so the option doesn't grow forever.
		$live = [];
		foreach ( $fresh as &$ch ) {
			foreach ( $ch['videos'] as &$v ) {
				if ( null === $v['short'] && isset( $known[ $v['id'] ] ) ) {
					$v['short'] = (bool) $known[ $v['id'] ];
				}
				if ( isset( $known[ $v['id'] ] ) ) {
					$live[ $v['id'] ] = $known[ $v['id'] ];
				}
			}
			unset( $v );
		}
		unset( $ch );
		update_option( self::OPTION_SHORTS, $live, false );
	}

	/**
	 * The stream shown on the page, ranked by the curator's viewing habits blended with recency.
	 *
	 *   score = (weight/100 + 0.05)^S / (age_hours + 2)^1.3     S = habit_strength / 10
	 *
	 * With the default S = 1, a video from the most-watched channel stays level with a
	 * brand-new video from a light-rotation channel (weight ~5) for about 10 hours; from a
	 * mid channel (weight ~25), about 3 hours. S = 0 is plain newest-first.
	 * Each channel also gets slots in proportion to its weight: 1 + 4·weight/100, up to the
	 * per_channel setting (default 5).
	 *
	 * @return array<int, array> each video + 'channel' + 'score'
	 */
	public static function stream() {
		$cache    = self::cache();
		$now      = time();
		$cutoff   = $now - Scrim_Wall_Settings::get( 'max_age_days' ) * DAY_IN_SECONDS;
		$max_slot = Scrim_Wall_Settings::get( 'per_channel' );
		$shorts   = (bool) Scrim_Wall_Settings::get( 'exclude_shorts' );
		$strength = Scrim_Wall_Settings::get( 'habit_strength' ) / 10;
		$out      = [];
		foreach ( Scrim_Wall_Lineup::channels() as $ch ) {
			$w      = Scrim_Wall_Lineup::weight( $ch );
			$slots  = max( 1, min( $max_slot, (int) round( 1 + 4 * $w / 100 ) ) );
			$videos = $cache['channels'][ $ch['channelId'] ]['videos'] ?? [];
			$videos = array_filter( $videos, static fn( $v ) => $v['published'] >= $cutoff && ! ( $shorts && true === $v['short'] ) );
			usort( $videos, static fn( $a, $b ) => $b['published'] <=> $a['published'] );
			foreach ( array_slice( $videos, 0, $slots ) as $v ) {
				$age_h = max( 0, $now - $v['published'] ) / HOUR_IN_SECONDS;
				$out[] = $v + [
					'channel' => $ch,
					'score'   => ( ( $w / 100 + 0.05 ) ** $strength ) / ( ( $age_h + 2 ) ** 1.3 ),
				];
			}
		}
		usort( $out, static fn( $a, $b ) => $b['score'] <=> $a['score'] ?: $b['published'] <=> $a['published'] );
		return $out;
	}

	/**
	 * "The Latest": uploads from the last $hours in strict newest-first order (no habit
	 * weighting), at most $per_channel per channel so one prolific channel can't fill it.
	 *
	 * The page filters this list in the browser (category chips, "My network"), so a plain
	 * global top-N would leave quiet categories nearly empty. It returns the union of the
	 * newest $limit overall, the newest $per_category in each category and each channel's
	 * newest upload, still sorted newest first; the page shows up to $limit of whatever
	 * matches the current filter.
	 */
	public static function latest( $limit = 40, $hours = 48, $per_channel = 3, $per_category = 12 ) {
		$cache  = self::cache();
		$cutoff = time() - $hours * HOUR_IN_SECONDS;
		$shorts = (bool) Scrim_Wall_Settings::get( 'exclude_shorts' );
		$all    = [];
		$keep   = [];
		foreach ( Scrim_Wall_Lineup::channels() as $ch ) {
			$videos = $cache['channels'][ $ch['channelId'] ]['videos'] ?? [];
			$videos = array_filter( $videos, static fn( $v ) => $v['published'] >= $cutoff && ! ( $shorts && true === $v['short'] ) );
			usort( $videos, static fn( $a, $b ) => $b['published'] <=> $a['published'] );
			foreach ( array_values( array_slice( $videos, 0, $per_channel ) ) as $i => $v ) {
				$all[] = $v + [ 'channel' => $ch ];
				if ( 0 === $i ) {
					$keep[ $v['id'] ] = true; // every channel's newest, for "My network"
				}
			}
		}
		usort( $all, static fn( $a, $b ) => $b['published'] <=> $a['published'] );
		$per_cat = [];
		foreach ( $all as $n => $v ) {
			$cat = $v['channel']['category'];
			$per_cat[ $cat ] = ( $per_cat[ $cat ] ?? 0 ) + 1;
			if ( $n < $limit || $per_cat[ $cat ] <= $per_category ) {
				$keep[ $v['id'] ] = true;
			}
		}
		return array_values( array_filter( $all, static fn( $v ) => isset( $keep[ $v['id'] ] ) ) );
	}

	const OPTION_META = 'scrim_wall_channel_meta';

	/**
	 * Channel avatars, refreshed once a day through the Data API (channels.list, 1 unit per
	 * 50 channels). Without a key, avatars stay empty and the page shows monograms.
	 * In fixture mode they come from <SCRIM_WALL_FIXTURE_DIR>/_channels.json.
	 */
	public static function maybe_refresh_meta( $force = false ) {
		$meta = get_option( self::OPTION_META, [] );
		$ids  = array_values( array_filter( wp_list_pluck( Scrim_Wall_Lineup::channels(), 'channelId' ), static fn( $id ) => ! Scrim_Providers::is_channel_id( $id ) ) ); // Vimeo's come from its feeds
		$have = is_array( $meta['channels'] ?? null ) ? $meta['channels'] : [];
		$missing = array_diff( $ids, array_keys( $have ) );
		if ( ! $force && ! $missing && ( time() - (int) ( $meta['fetched_at'] ?? 0 ) ) < DAY_IN_SECONDS ) {
			return;
		}
		if ( defined( 'SCRIM_WALL_FIXTURE_DIR' ) ) {
			$file = trailingslashit( SCRIM_WALL_FIXTURE_DIR ) . '_channels.json';
			$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : [];
			update_option( self::OPTION_META, [ 'fetched_at' => time(), 'channels' => is_array( $data ) ? $data : [] ], false );
			return;
		}
		$key = Scrim_Wall_Settings::api_key();
		if ( '' === $key ) {
			return;
		}
		foreach ( array_chunk( $ids, 50 ) as $chunk ) {
			$r = wp_remote_get(
				add_query_arg( [ 'part' => 'snippet', 'id' => implode( ',', $chunk ), 'key' => $key ], 'https://www.googleapis.com/youtube/v3/channels' ),
				[ 'timeout' => 15, 'headers' => [ 'User-Agent' => self::UA ] ]
			);
			$j = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
			foreach ( $j['items'] ?? [] as $it ) {
				$t = $it['snippet']['thumbnails'] ?? [];
				$have[ $it['id'] ] = [ 'avatar' => esc_url_raw( $t['medium']['url'] ?? ( $t['default']['url'] ?? '' ) ) ];
			}
		}
		update_option( self::OPTION_META, [ 'fetched_at' => time(), 'channels' => $have ], false );
	}

	/** Avatar URL for a channel, or '' (the page falls back to a monogram). */
	public static function avatar( $channel_id ) {
		$meta = get_option( self::OPTION_META, [] );
		return (string) ( $meta['channels'][ $channel_id ]['avatar'] ?? '' );
	}

	/** Newest upload time per channel (unix ts), for the lineup directory. */
	public static function last_upload( $channel_id ) {
		$videos = self::cache()['channels'][ $channel_id ]['videos'] ?? [];
		return $videos ? max( array_column( $videos, 'published' ) ) : 0;
	}

	/**
	 * Called on page view. If the cache is older than the refresh interval, start a refresh
	 * in the background with a non-blocking loopback request (the viewer isn't kept waiting).
	 * This works even when WP-Cron is disabled, as it is on some hosts
	 * (DISABLE_WP_CRON, with a server cron that may only run the main site every few hours). WP-Cron
	 * stays scheduled too, for hosts where it runs.
	 */
	public static function maybe_queue_refresh() {
		$age = time() - (int) self::cache()['refreshed_at'];
		if ( $age < Scrim_Wall_Settings::get( 'refresh_minutes' ) * MINUTE_IN_SECONDS || get_transient( self::LOCK ) || get_transient( 'scrim_wall_kick' ) ) {
			return;
		}
		set_transient( 'scrim_wall_kick', 1, 2 * MINUTE_IN_SECONDS ); // one kick at a time
		$t = (string) time();
		wp_remote_post(
			rest_url( 'scrim-wall/v1/refresh' ),
			[
				'blocking'  => false,
				'timeout'   => 0.01,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'body'      => [ 't' => $t, 'sig' => hash_hmac( 'sha256', $t, wp_salt( 'auth' ) . 'scrim_wall_refresh' ) ],
			]
		);
	}

	/** REST target for the loopback above. Signed, so outsiders can't trigger refreshes. */
	public static function register_routes() {
		register_rest_route(
			'scrim-wall/v1',
			'/refresh',
			[
				'methods'             => 'POST',
				'permission_callback' => static function ( WP_REST_Request $r ) {
					$t = (string) $r['t'];
					return preg_match( '/^\d{10}$/', $t ) && abs( time() - (int) $t ) < 300
						&& hash_equals( hash_hmac( 'sha256', $t, wp_salt( 'auth' ) . 'scrim_wall_refresh' ), (string) $r['sig'] );
				},
				'callback'            => static function () {
					ignore_user_abort( true );
					if ( function_exists( 'set_time_limit' ) ) {
						@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
					}
					$r = self::refresh_all();
					if ( time() - (int) get_option( 'scrim_wall_last_prune', 0 ) > DAY_IN_SECONDS ) {
						Scrim_Wall_Suggestions::prune_personal_data();
						update_option( 'scrim_wall_last_prune', time(), false );
					}
					return new WP_REST_Response( [ 'ok' => $r['ok'], 'failed' => $r['failed'] ], 200 );
				},
			]
		);
	}
}

add_action( 'rest_api_init', [ 'Scrim_Wall_Feeds', 'register_routes' ] );
