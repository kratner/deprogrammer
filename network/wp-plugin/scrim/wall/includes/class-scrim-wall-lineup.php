<?php
/**
 * FILE: class-scrim-wall-lineup.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-lineup.php
 *
 * Reads the lineup (categories + channels) from data/channels.json.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Lineup {

	private static $data = null;

	private static function load() {
		if ( null === self::$data ) {
			$dir  = Scrim_Wall_Plugin::data_dir(); // the host's lineup (scrim_wall_data_dir)
			$file = '' !== $dir ? $dir . 'channels.json' : '';
			$json = '' !== $file && is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
			self::$data = is_array( $json ) ? $json : [ 'categories' => [], 'channels' => [] ];
			self::$data = apply_filters( 'scrim_wall_lineup', self::$data );
		}
		return self::$data;
	}

	/** Forget the loaded lineup (after wp-admin adds or removes a channel). */
	public static function reset() {
		self::$data    = null;
		self::$watched = null;
	}

	/** @return array<int, array{key:string,label:string}> in display order. */
	public static function categories() {
		return self::load()['categories'] ?? [];
	}

	/** @return array<string,string> key => label */
	public static function category_labels() {
		return wp_list_pluck( self::categories(), 'label', 'key' );
	}

	/** @return array<int, array> each with name, url, channelId, category, optional network. */
	public static function channels() {
		return self::load()['channels'] ?? [];
	}

	private static $watched = null;

	/**
	 * The site owner's recently watched news videos (data/watched.json, built by
	 * `channels.mjs watched` + build-plugin.mjs), most recent watch first. Items whose
	 * channel has since left the lineup are dropped.
	 *
	 * Pinned videos (Scrim_Wall_Wall, 1.14.0) come first, in the curator's order, and stay when a
	 * history refresh no longer lists them; they carry 'pinned' => true.
	 *
	 * @return array{updated:string, items:array<int, array>}
	 */
	public static function watched() {
		if ( null === self::$watched ) {
			$dir  = Scrim_Wall_Plugin::data_dir();
			$file = '' !== $dir ? $dir . 'watched.json' : '';
			$json = '' !== $file && is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
			$byid = self::by_id();
			$ok   = static fn( $it ) => is_array( $it ) && isset( $byid[ $it['channelId'] ?? '' ] ) && preg_match( '/^[\w-]{11}$/', $it['id'] ?? '' );
			$rows = array_values( array_filter( is_array( $json ) ? ( $json['items'] ?? [] ) : [], $ok ) );
			$pins = class_exists( 'Scrim_Wall_Wall' ) ? Scrim_Wall_Wall::watched_pins() : [];
			$byv  = array_column( $rows, null, 'id' );
			$top  = [];
			foreach ( $pins as $p ) {
				$it = $byv[ $p['id'] ] ?? $p; // fresh data when the history still has it
				if ( $ok( $it ) ) {
					$top[ $it['id'] ] = [ 'pinned' => true ] + $it;
				}
			}
			$items = [];
			foreach ( array_merge( array_values( $top ), array_filter( $rows, static fn( $it ) => ! isset( $top[ $it['id'] ] ) ) ) as $it ) {
				$items[] = $it + [ 'channel' => $byid[ $it['channelId'] ] ];
			}
			self::$watched = [ 'updated' => (string) ( $json['updated'] ?? '' ), 'items' => $items ];
		}
		return self::$watched;
	}

	/** Habit weight 1-100 (from the site owner's viewing history; see scripts/channels.mjs weights). */
	public static function weight( array $channel ) {
		return max( 1, min( 100, (int) ( $channel['weight'] ?? 50 ) ) );
	}

	/** Channels, heaviest habit weight first (name breaks ties). */
	public static function by_weight( array $channels ) {
		usort( $channels, static fn( $a, $b ) => self::weight( $b ) <=> self::weight( $a ) ?: strcasecmp( $a['name'], $b['name'] ) );
		return $channels;
	}

	/** A lineup channel id: YouTube's UC…, or another host's ("vimeo:staff", 1.30.0). */
	public static function valid_id( $id ) {
		return (bool) preg_match( '/^UC[\w-]{22}$/', (string) $id ) || Scrim_Providers::is_channel_id( $id );
	}

	/** @return array<string, array> channelId => channel */
	public static function by_id() {
		return array_column( self::channels(), null, 'channelId' );
	}

	/**
	 * Normalized keys that identify a listed channel: its UC id, its @handle and any folded-in
	 * fan channel ids. Used to tell suggesters a channel is already in the network.
	 *
	 * @return array<string,string> key => channel name
	 */
	public static function known_keys() {
		$keys = [];
		foreach ( self::channels() as $c ) {
			$keys[ strtolower( $c['channelId'] ) ] = $c['name'];
			if ( preg_match( '~/(@[^/?#]+)~', $c['url'], $m ) ) {
				$keys[ strtolower( rawurldecode( $m[1] ) ) ] = $c['name'];
			}
			foreach ( $c['mergedFanChannels'] ?? [] as $f ) {
				$keys[ strtolower( $f['channelId'] ) ] = $c['name'];
			}
		}
		return $keys;
	}
}
