<?php
/**
 * FILE: class-cn-showcase.php
 * PATH: network/wp-plugin/channel-network/includes/class-cn-showcase.php
 *
 * Showcase (1.18.0): a hand-picked, ordered row of videos just above Recently watched, made
 * to demonstrate Scrim's overlays. Keith, 2026-12-12: "We can add a few more videos in
 * 'Recently watched' (or we add another category just above Recently watched with set of
 * videos we can pin, preferably from sources that allow overlays. We need to be able to
 * demonstrate the overlays functionality." Named "Showcase" (not "Scrim showcase").
 *
 * - Items are { provider, id }: a Scrim video (provider "file", id = its uid), whose panes
 *   play on top, or a YouTube video, whose panes play around it (framed).
 * - Order is the curator's (Studio's wall, or the abilities). The first item can be the
 *   hero (setting hero_source = showcase).
 * - Stored in the cn_showcase option; cards are built on read, so a Scrim video's title,
 *   poster and credit always follow its document.
 */

defined( 'ABSPATH' ) || exit;

final class CN_Showcase {

	const OPTION = 'cn_showcase';
	const MAX    = 24;

	/** @return array<int, array{provider:string,id:string}> */
	public static function items() {
		$raw = get_option( self::OPTION, [] );
		$out = [];
		foreach ( is_array( $raw ) ? $raw : [] as $it ) {
			$it = self::clean( $it['provider'] ?? '', $it['id'] ?? '' );
			if ( $it ) {
				$out[] = $it;
			}
		}
		return $out;
	}

	/** A valid item, or null. */
	public static function clean( $provider, $id ) {
		$provider = (string) $provider;
		$id       = (string) $id;
		if ( 'file' === $provider && preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			return [ 'provider' => 'file', 'id' => $id ];
		}
		if ( 'youtube' === $provider && CN_Highlights::is_video_id( $id ) ) {
			return [ 'provider' => 'youtube', 'id' => $id ];
		}
		return null;
	}

	private static function save( array $items ) {
		$seen = [];
		$keep = [];
		foreach ( $items as $it ) {
			if ( $it && ! isset( $seen[ $it['id'] ] ) ) {
				$seen[ $it['id'] ] = true;
				$keep[]            = $it;
			}
		}
		update_option( self::OPTION, array_slice( $keep, 0, self::MAX ), false );
		CN_Lineup::reset();
		return count( $keep );
	}

	/** Add a video (to the end, or the front with $first). Returns the item or a WP_Error. */
	public static function add( $provider, $id, $first = false ) {
		if ( ! CN_Plugin::has_scrim() ) {
			return new WP_Error( 'cn_showcase_no_scrim', 'The Showcase needs the Scrim plugin.' );
		}
		$it = self::clean( $provider, $id );
		if ( ! $it ) {
			return new WP_Error( 'cn_showcase_bad', 'Give a YouTube video id (provider youtube) or a Scrim video uid (provider file).' );
		}
		if ( 'file' === $it['provider'] && ! Scrim_Model::source( $it['id'] ) ) {
			return new WP_Error( 'cn_showcase_none', 'No published Scrim video with that uid (see scrim/list-videos).' );
		}
		$items = array_values( array_filter( self::items(), static fn( $x ) => $x['id'] !== $it['id'] ) );
		$first ? array_unshift( $items, $it ) : $items[] = $it;
		self::save( $items );
		return $it;
	}

	public static function remove( $id ) {
		$items = self::items();
		$left  = array_values( array_filter( $items, static fn( $x ) => $x['id'] !== (string) $id ) );
		if ( count( $left ) === count( $items ) ) {
			return false;
		}
		self::save( $left );
		return true;
	}

	/** Reorder: the given ids first, in that order; the rest keep their order after them. */
	public static function order( array $ids ) {
		$by   = array_column( self::items(), null, 'id' );
		$out  = [];
		foreach ( array_map( 'strval', $ids ) as $id ) {
			if ( isset( $by[ $id ] ) ) {
				$out[] = $by[ $id ];
				unset( $by[ $id ] );
			}
		}
		return self::save( array_merge( $out, array_values( $by ) ) );
	}

	/**
	 * Items ready for a card: title, poster, credit, link, whether panes may go on top, and
	 * whether it has a live stage. Scrim videos that were unpublished are skipped.
	 *
	 * @return array[]
	 */
	public static function cards() {
		$out = [];
		if ( ! CN_Plugin::has_scrim() ) {
			return $out; // Showcase cards are Scrim stages and videos (1.22.0)
		}
		foreach ( self::items() as $it ) {
			$c = self::card( $it['provider'], $it['id'] );
			if ( $c ) {
				$out[] = $c;
			}
		}
		return $out;
	}

	public static function card( $provider, $id ) {
		$stage = (bool) Scrim_Model::stage_for( $provider, $id );
		if ( 'file' === $provider ) {
			$s = Scrim_Model::source( $id );
			if ( ! $s ) {
				return null;
			}
			return [
				'provider'  => 'file',
				'id'        => $id,
				'title'     => (string) ( $s['title'] ?? '' ),
				'poster'    => (string) ( $s['poster'] ?? '' ),
				'src'       => (string) $s['src'],
				'credit'    => (string) ( $s['credit'] ?? '' ),
				'creditUrl' => (string) ( $s['creditUrl'] ?? '' ),
				'license'   => (string) ( $s['license'] ?? '' ),
				'silent'    => ! empty( $s['silent'] ),
				'channel'   => (string) ( $s['credit'] ?? '' ),
				'overlays'  => Scrim_Model::overlays_ok( 'file' ),
				'stage'     => $stage,
			];
		}
		$m = Scrim_Model::video_meta( $id );
		return [
			'provider'  => 'youtube',
			'id'        => $id,
			'title'     => '' !== ( $m['title'] ?? '' ) ? $m['title'] : $id,
			'poster'    => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
			'src'       => '',
			'credit'    => '',
			'creditUrl' => 'https://www.youtube.com/watch?v=' . $id,
			'license'   => '',
			'channel'   => (string) ( $m['channel'] ?? '' ),
			'channelId' => (string) ( $m['channel_id'] ?? '' ),
			'overlays'  => false,
			'stage'     => $stage,
		];
	}

	/** The first Showcase card, for the hero (hero_source = showcase). */
	public static function first() {
		$c = self::cards();
		return $c ? $c[0] : null;
	}
}
