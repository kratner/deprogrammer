<?php
/**
 * FILE: class-scrim-providers.php
 * PATH: network/wp-plugin/scrim/includes/class-scrim-providers.php
 *
 * Video providers (1.29.0, kratner/planning #98: "provider interface, Vimeo first").
 *
 * One place that knows each video host: how to read a link to one of its videos, how to
 * name a video in storage, where to watch it, its picture and its title. The page, the
 * highlights, the library import and the stage model ask here instead of hard-coding
 * YouTube. The browser side is Scrim.providers in assets/scrim.js (one adapter per host,
 * same controller), and Scrim.overlays there matches overlays_ok() here.
 *
 * Video keys: a YouTube video is its bare 11-character id, as it always has been, so no
 * stored data changes. Any other host's video is "provider:id" ("vimeo:76979871"). A stage
 * stores provider and id apart, as before.
 *
 * Built in: youtube, vimeo, file (a Scrim video: a file this site plays itself). Vimeo is
 * framed like YouTube: its API terms (§3.4 Player Integrity) forbid anything over its
 * player, so its panes go around the video (Scrim_Model::overlays_ok).
 *
 * Vimeo: public videos by numeric id. Unlisted videos (a link with a privacy hash) are a
 * later step of #98. Vimeo channels can be in the lineup (1.30.0): channel_id() and
 * channel_feed() below, read by CN_Feeds.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Providers {

	/** Hosts a stage or a highlight may name. Filter 'scrim_providers' to add labels only. */
	public static function all() {
		return (array) apply_filters(
			'scrim_providers',
			[
				'youtube' => 'YouTube',
				'vimeo'   => 'Vimeo',
				'file'    => __( 'Scrim video', 'scrim' ),
			]
		);
	}

	/** Hosts that play someone else's player (not 'file'). */
	public static function hosted() {
		return array_values( array_diff( array_keys( self::all() ), [ 'file' ] ) );
	}

	public static function label( $provider ) {
		return self::all()[ $provider ] ?? ucfirst( (string) $provider );
	}

	/** Whether $id is a well-formed id for $provider. */
	public static function is_id( $provider, $id ) {
		$id = (string) $id;
		switch ( $provider ) {
			case 'youtube':
				return (bool) preg_match( '/^[\w-]{11}$/', $id );
			case 'vimeo':
				return (bool) preg_match( '/^\d{3,12}$/', $id );
			case 'file':
				return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f-]{27}$/', $id );
		}
		return false;
	}

	/** Storage key: a YouTube id stays bare, every other host gets "provider:id". */
	public static function key( $provider, $id ) {
		return 'youtube' === $provider ? (string) $id : $provider . ':' . $id;
	}

	/**
	 * A key back to [provider, id], or null. A bare 11-character id is YouTube; a bare
	 * Scrim video uid is 'file'.
	 *
	 * @return array{0:string,1:string}|null
	 */
	public static function split( $key ) {
		$key = (string) $key;
		if ( preg_match( '/^([a-z]+):(.+)$/', $key, $m ) ) {
			return isset( self::all()[ $m[1] ] ) && self::is_id( $m[1], $m[2] ) ? [ $m[1], $m[2] ] : null;
		}
		if ( self::is_id( 'youtube', $key ) ) {
			return [ 'youtube', $key ];
		}
		return self::is_id( 'file', $key ) ? [ 'file', $key ] : null;
	}

	public static function is_key( $key ) {
		return null !== self::split( $key );
	}

	/**
	 * Read a link (or a key) to one video on a hosted provider: [provider, id], or null.
	 * YouTube: every link form CN_Highlights accepted before. Vimeo: vimeo.com/ID,
	 * vimeo.com/channels/NAME/ID, vimeo.com/groups/NAME/videos/ID, player.vimeo.com/video/ID.
	 *
	 * @return array{0:string,1:string}|null
	 */
	public static function parse( $input ) {
		$s = trim( (string) $input );
		if ( '' === $s ) {
			return null;
		}
		$k = self::split( $s );
		if ( $k && 'file' !== $k[0] ) {
			return $k;
		}
		$url   = preg_match( '~^https?://~i', $s ) ? $s : 'https://' . $s;
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path  = (string) ( $parts['path'] ?? '' );
		if ( preg_match( '~(^|\.)vimeo\.com$~', $host ) ) {
			if ( 'player.vimeo.com' === $host ) {
				return preg_match( '~^/video/(\d{3,12})(?:[/?#]|$)~', $path, $m ) ? [ 'vimeo', $m[1] ] : null;
			}
			// The id is the last all-digit path part: /ID, /channels/x/ID, /groups/x/videos/ID, /album/1/video/ID.
			if ( preg_match( '~/(\d{3,12})/?$~', $path, $m ) ) {
				return [ 'vimeo', $m[1] ];
			}
			return null;
		}
		$yt = self::youtube_id( $s );
		return '' !== $yt ? [ 'youtube', $yt ] : null;
	}

	/** Any YouTube link form to its 11-character id, or ''. */
	public static function youtube_id( $input ) {
		$s = trim( (string) $input );
		if ( self::is_id( 'youtube', $s ) ) {
			return $s;
		}
		if ( ! preg_match( '~^(https?://)?([a-z0-9-]+\.)?(youtube\.com|youtube-nocookie\.com|youtu\.be)(/|$)~i', $s ) ) {
			return '';
		}
		$url   = preg_match( '~^https?://~i', $s ) ? $s : 'https://' . $s;
		$parts = wp_parse_url( $url );
		$host  = strtolower( $parts['host'] ?? '' );
		$path  = $parts['path'] ?? '';
		if ( 'youtu.be' === $host && preg_match( '~^/([\w-]{11})(?:[/?#]|$)~', $path, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~^/(?:live|shorts|embed|v|e)/([\w-]{11})(?:[/?#]|$)~', $path, $m ) ) {
			return $m[1];
		}
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $q );
			if ( isset( $q['v'] ) && self::is_id( 'youtube', (string) $q['v'] ) ) {
				return (string) $q['v'];
			}
		}
		return '';
	}

	/** Where a visitor watches the video on its host. */
	public static function watch_url( $provider, $id ) {
		switch ( $provider ) {
			case 'vimeo':
				return 'https://vimeo.com/' . $id;
			case 'youtube':
				return 'https://www.youtube.com/watch?v=' . $id;
		}
		return '';
	}

	/** The page player's embed (network.js builds the same). */
	public static function embed_url( $provider, $id ) {
		switch ( $provider ) {
			case 'vimeo':
				return 'https://player.vimeo.com/video/' . $id . '?autoplay=1&dnt=1';
			case 'youtube':
				return 'https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=1&rel=0&modestbranding=1';
		}
		return '';
	}

	/**
	 * Picture URLs: [small (~320 wide), large (~640+)]. YouTube's are derived from the id;
	 * Vimeo's come from its oEmbed (lookup), so pass the stored one as $thumb.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function thumbs( $provider, $id, $thumb = '' ) {
		if ( 'youtube' === $provider ) {
			return [ 'https://i.ytimg.com/vi/' . $id . '/mqdefault.jpg', 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg' ];
		}
		$thumb = (string) $thumb;
		if ( 'vimeo' === $provider && '' !== $thumb ) {
			// vumbnail-style size suffix on Vimeo's CDN: _640 (or _295x166) before any query.
			$big   = preg_replace( '~_\d+(x\d+)?(?=(\?|$))~', '_1280', $thumb, 1 );
			$small = preg_replace( '~_\d+(x\d+)?(?=(\?|$))~', '_640', $thumb, 1 );
			return [ (string) $small, (string) $big ];
		}
		return [ $thumb, $thumb ];
	}

	/**
	 * What the host says about a video: title, channel (its author), channel_url, thumb,
	 * duration (seconds), or null when it doesn't know it. Cached a day. YouTube keeps its
	 * own richer lookups (CN_Highlights::lookup, Scrim_Model::video_meta); this covers the rest.
	 *
	 * @return array{title:string,channel:string,channel_url:string,thumb:string,duration:int}|null
	 */
	/** First path parts on vimeo.com that are site pages, not people. */
	const VIMEO_NOT_USERS = [ 'about', 'album', 'api', 'apps', 'blog', 'business', 'categories', 'channels', 'cookie_policy', 'create', 'embed', 'enterprise', 'event', 'events', 'explore', 'features', 'groups', 'help', 'home', 'integrations', 'jobs', 'join', 'live', 'log_in', 'manage', 'ondemand', 'partners', 'people', 'plans', 'pricing', 'privacy', 'search', 'settings', 'showcase', 'site_map', 'solutions', 'stock', 'terms', 'upgrade', 'upload', 'video', 'watch', 'webinars' ];

	/**
	 * A channel on another host (1.30.0, #98): its lineup id from a link, or ''. YouTube
	 * channels keep their UC… ids and are resolved by CN_Lineup_Admin.
	 *   vimeo.com/<user>            → vimeo:<user>
	 *   vimeo.com/channels/<name>   → vimeo:channels/<name>
	 * A Vimeo video link isn't a channel: look the video up first (lookup() gives channel_url).
	 */
	public static function channel_id( $input ) {
		$s = trim( (string) $input );
		if ( self::is_channel_id( $s ) ) {
			return strtolower( $s );
		}
		$url   = preg_match( '~^https?://~i', $s ) ? $s : 'https://' . $s;
		$parts = wp_parse_url( $url );
		if ( ! preg_match( '~^(www\.)?vimeo\.com$~', strtolower( (string) ( $parts['host'] ?? '' ) ) ) ) {
			return '';
		}
		$seg = array_values( array_filter( explode( '/', (string) ( $parts['path'] ?? '' ) ), 'strlen' ) );
		if ( 'channels' === strtolower( $seg[0] ?? '' ) && preg_match( '~^[A-Za-z0-9_-]{2,64}$~', $seg[1] ?? '' ) ) {
			return 'vimeo:channels/' . strtolower( $seg[1] );
		}
		$u = strtolower( $seg[0] ?? '' );
		if ( preg_match( '~^[a-z0-9_-]{2,64}$~', $u ) && ! ctype_digit( $u ) && ! in_array( $u, self::VIMEO_NOT_USERS, true ) ) {
			return 'vimeo:' . $u;
		}
		return '';
	}

	/** Is this a lineup id for a channel on another host? */
	public static function is_channel_id( $id ) {
		return (bool) preg_match( '~^vimeo:(channels/)?[A-Za-z0-9_-]{2,64}$~', (string) $id );
	}

	/** The host of a lineup channel id: YouTube's UC… ids have no prefix. */
	public static function channel_provider( $channel_id ) {
		return self::is_channel_id( $channel_id ) ? 'vimeo' : 'youtube';
	}

	/** The channel's page on its host. */
	public static function channel_url( $channel_id ) {
		return self::is_channel_id( $channel_id ) ? 'https://vimeo.com/' . substr( $channel_id, 6 ) : 'https://www.youtube.com/channel/' . $channel_id;
	}

	/** The channel's public feed (Vimeo: RSS 2.0 with Media RSS, about the last 10-20 uploads). */
	public static function channel_feed( $channel_id ) {
		return self::is_channel_id( $channel_id ) ? self::channel_url( $channel_id ) . '/videos/rss' : '';
	}

	public static function lookup( $provider, $id ) {
		if ( 'vimeo' !== $provider || ! self::is_id( 'vimeo', $id ) ) {
			return null;
		}
		$ck  = 'scrim_pv_' . $provider . '_' . $id;
		$hit = get_transient( $ck );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$r = wp_remote_get( add_query_arg( [ 'url' => rawurlencode( self::watch_url( 'vimeo', $id ) ), 'width' => 1280 ], 'https://vimeo.com/api/oembed.json' ), [ 'timeout' => 8 ] );
		$j = 200 === wp_remote_retrieve_response_code( $r ) ? json_decode( (string) wp_remote_retrieve_body( $r ), true ) : null;
		if ( ! is_array( $j ) || empty( $j['title'] ) ) {
			return null;
		}
		$out = [
			'title'       => sanitize_text_field( (string) $j['title'] ),
			'channel'     => sanitize_text_field( (string) ( $j['author_name'] ?? '' ) ),
			'channel_url' => esc_url_raw( (string) ( $j['author_url'] ?? '' ) ),
			'thumb'       => esc_url_raw( (string) ( $j['thumbnail_url'] ?? '' ) ),
			'duration'    => (int) ( $j['duration'] ?? 0 ),
		];
		set_transient( $ck, $out, DAY_IN_SECONDS );
		return $out;
	}
}
