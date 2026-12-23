<?php
/**
 * FILE: class-scrim-wall-wall.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-wall.php
 *
 * The page as a wall of videos, for Scrim Studio's home screen (1.14.0).
 * The main Scrim Studio admin screen is a preview of the page itself, each video clickable
 * and editable, with drag-and-drop order and pins.
 *
 * - Sections in page order: Highlighted (its first video is the hero), The Latest, Recently
 *   watched, Latest from the network, then earlier highlights. Each item: id, title,
 *   channel, and pinned / note / flags where they apply.
 * - Two sections can be ordered and pinned (Highlighted and Recently watched):
 *   - Highlighted: the curator's order (Scrim_Wall_Highlights::reorder) and its existing pins
 *     (a pinned highlight stays up front past FRESH_DAYS).
 *   - Recently watched: pins live in the cn_watched_pins option, an ordered list that keeps
 *     each video's card data, so a pinned video stays at the top, in the curator's order,
 *     after watched.json is rebuilt, even once the history no longer
 *     lists it. Everything not pinned keeps the history's order.
 * - The other sections are automatic (feeds) and shown read-only.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Wall {

	const PINS     = 'scrim_wall_watched_pins';
	const MAX_PINS = 30;
	const EDITABLE = [ 'highlights', 'watched', 'showcase' ];

	/** @return array<int, array{id:string,title:string,channelId:string,uploaderId?:string,uploaderName?:string,day?:string}> */
	public static function watched_pins() {
		$pins = get_option( self::PINS, [] );
		return array_values( array_filter( is_array( $pins ) ? $pins : [], static fn( $p ) => is_array( $p ) && Scrim_Wall_Highlights::is_video_id( $p['id'] ?? '' ) ) );
	}

	private static function save_pins( array $pins ) {
		update_option( self::PINS, array_slice( array_values( $pins ), 0, self::MAX_PINS ), false );
		Scrim_Wall_Lineup::reset();
	}

	/** Only the fields a watched card needs, cleaned. */
	private static function pin_row( array $it ) {
		$row = [
			'id'        => (string) $it['id'],
			'title'     => mb_substr( sanitize_text_field( (string) ( $it['title'] ?? '' ) ), 0, 300 ),
			'channelId' => preg_replace( '/[^\w-]/', '', (string) ( $it['channelId'] ?? '' ) ),
		];
		foreach ( [ 'uploaderId', 'uploaderName', 'day' ] as $k ) {
			if ( isset( $it[ $k ] ) ) {
				$row[ $k ] = mb_substr( sanitize_text_field( (string) $it[ $k ] ), 0, 200 );
			}
		}
		return $row;
	}

	/**
	 * Pin or unpin one video in a section. A newly pinned watched video goes to the end of
	 * the pins. Returns false when the video isn't in that section.
	 */
	public static function pin( $section, $id, $on ) {
		if ( 'showcase' === $section ) {
			// Everything in the Showcase is hand-placed: "unpin" takes a video out.
			return $on ? in_array( $id, array_column( Scrim_Wall_Showcase::items(), 'id' ), true ) : Scrim_Wall_Showcase::remove( $id );
		}
		if ( 'highlights' === $section ) {
			if ( ! Scrim_Wall_Highlights::is_highlighted( $id ) ) {
				return false;
			}
			Scrim_Wall_Highlights::set_state( $id, $on ? 'pin' : 'unpin' );
			return true;
		}
		if ( 'watched' !== $section ) {
			return false;
		}
		$pins = self::watched_pins();
		$ids  = array_column( $pins, 'id' );
		if ( ! $on ) {
			if ( ! in_array( $id, $ids, true ) ) {
				return false;
			}
			self::save_pins( array_filter( $pins, static fn( $p ) => $p['id'] !== $id ) );
			return true;
		}
		if ( in_array( $id, $ids, true ) ) {
			return true;
		}
		$it = self::watched_item( $id );
		if ( ! $it ) {
			return false;
		}
		$pins[] = self::pin_row( $it );
		self::save_pins( $pins );
		return true;
	}

	/**
	 * Set a section's order. Highlighted: the given highlights fill their own places in that
	 * order. Recently watched: the given videos become the pins, in that order (an empty list
	 * unpins all). Returns how many videos were placed.
	 *
	 * @param string[] $ids
	 */
	public static function order( $section, array $ids ) {
		if ( 'showcase' === $section ) {
			return Scrim_Wall_Showcase::order( $ids );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'strval', $ids ), [ 'Scrim_Wall_Highlights', 'is_video_id' ] ) ) );
		if ( 'highlights' === $section ) {
			return Scrim_Wall_Highlights::reorder( $ids );
		}
		if ( 'watched' !== $section ) {
			return 0;
		}
		$old  = array_column( self::watched_pins(), null, 'id' );
		$pins = [];
		foreach ( $ids as $id ) {
			$it = $old[ $id ] ?? self::watched_item( $id );
			if ( $it ) {
				$pins[] = self::pin_row( $it );
			}
		}
		self::save_pins( $pins );
		return count( $pins );
	}

	private static function watched_item( $id ) {
		foreach ( Scrim_Wall_Lineup::watched()['items'] as $it ) {
			if ( $it['id'] === $id ) {
				return $it;
			}
		}
		return null;
	}

	// ------------------------------------------------------------------------- the wall

	/** What Scrim Studio shows (the scrim_studio_wall filter): sections in page order. */
	public static function sections() {
		Scrim_Wall_Lineup::reset();
		$hero    = (bool) Scrim_Wall_Settings::get( 'hero' ) && 'showcase' !== Scrim_Wall_Page::hero_source();
		$sc_hero = (bool) Scrim_Wall_Settings::get( 'hero' ) && 'showcase' === Scrim_Wall_Page::hero_source();
		$current = Scrim_Wall_Highlights::current();
		$hl      = [];
		foreach ( $current as $i => $h ) {
			$card = Scrim_Wall_Highlights::card( $h, $i );
			$flag = '';
			if ( 0 === $i && $hero ) {
				$flag = 'Hero';
			} elseif ( $i >= Scrim_Wall_Highlights::SHOW ) {
				$flag = 'Not shown (over ' . Scrim_Wall_Highlights::SHOW . ')';
			}
			$hl[] = [
				'id'      => $h['id'],
				'title'   => $h['title'],
				'channel' => $card['channel_name'],
				'note'    => (string) ( $h['note'] ?? '' ),
				'pinned'  => ! empty( $h['pinned'] ),
				'flag'    => $flag,
				'poster'  => 'youtube' === $card['provider'] ? '' : Scrim_Providers::thumbs( $card['provider'], $card['video'], $card['thumb'] )[0], // Vimeo (1.29.0)
			];
		}
		$watched = Scrim_Wall_Lineup::watched();
		$seen    = array_flip( array_column( $watched['items'], 'id' ) );
		$feed    = static fn( $v ) => [ 'id' => $v['id'], 'title' => $v['title'], 'channel' => $v['channel']['name'] ?? '', 'poster' => (string) ( $v['thumb'] ?? '' ) ]; // Vimeo channels carry their picture (1.30.0)
		$uploads = array_values( array_filter( Scrim_Wall_Feeds::stream(), static fn( $v ) => ! isset( $seen[ $v['id'] ] ) ) );
		$archive = Scrim_Wall_Highlights::archive( array_slice( $current, 0, Scrim_Wall_Highlights::SHOW ) );

		return [
			[
				'key'   => 'highlights',
				'label' => 'Highlighted',
				'sub'   => $hero ? 'Hand-picked. The first one is the hero. Drag to reorder; a pin keeps one up front past ' . Scrim_Wall_Highlights::FRESH_DAYS . ' days.' : 'Hand-picked. Drag to reorder; a pin keeps one up front past ' . Scrim_Wall_Highlights::FRESH_DAYS . ' days.',
				'order' => true,
				'pin'   => true,
				'add'   => 'A YouTube or Vimeo link.', // Studio: "+ Add" (1.30.4)
				'items' => $hl,
			],
			[
				'key'   => 'latest',
				'label' => 'The Latest',
				'sub'   => 'Newest uploads across the network. Automatic.',
				'items' => array_map( $feed, array_slice( Scrim_Wall_Feeds::latest(), 0, 40 ) ),
			],
			[
				'key'      => 'showcase',
				'label'    => 'Showcase',
				'sub'      => ( $sc_hero ? 'The first one is the hero. ' : '' ) . 'Hand-picked videos that show off overlays: Scrim videos play with panes on top, YouTube videos with panes beside them. Drag to reorder.',
				'order'    => true,
				'pin'      => false,
				'remove'   => true, // Studio: a card's × takes it out of the Showcase
				'add'      => 'A YouTube link or a Scrim video id.', // Studio: "+ Add" (1.30.4)
				'items'    => array_map( static fn( $c ) => [
					'id'       => $c['id'],
					'provider' => $c['provider'],
					'title'    => $c['title'],
					'channel'  => $c['channel'],
					'poster'   => $c['poster'],
					'overlays' => $c['overlays'],
					'flag'     => 0 === array_search( $c['id'], array_column( Scrim_Wall_Showcase::cards(), 'id' ), true ) && $sc_hero ? 'Hero' : '',
				], Scrim_Wall_Showcase::cards() ),
			],
			[
				'key'   => 'watched',
				'label' => 'Recently watched',
				'sub'   => 'From the curator\'s YouTube history. Pinned videos stay at the top, in your order, when the history updates.',
				'order' => true,
				'pin'   => true,
				'pinsOnly' => true, // only pinned videos take a manual order
				'items' => array_map( static fn( $w ) => [
					'id'      => $w['id'],
					'title'   => $w['title'],
					'channel' => $w['uploaderName'] ?? $w['channel']['name'],
					'pinned'  => ! empty( $w['pinned'] ),
				], $watched['items'] ),
			],
			[
				'key'   => 'uploads',
				'label' => 'Latest from the network',
				'sub'   => 'Every channel\'s recent uploads. Automatic.',
				'items' => array_map( $feed, array_slice( $uploads, 0, 60 ) ),
			],
			[
				'key'       => 'archive',
				'label'     => 'Earlier highlights',
				'sub'       => 'Behind "See all highlights" on the page, newest first.',
				'collapsed' => true,
				'items'     => array_map( static function ( $h ) {
					$c = Scrim_Wall_Highlights::card( $h, 0 );
					return [ 'id' => $h['id'], 'title' => $h['title'], 'channel' => $c['channel_name'], 'poster' => 'youtube' === $c['provider'] ? '' : Scrim_Providers::thumbs( $c['provider'], $c['video'], $c['thumb'] )[0] ];
				}, array_slice( $archive, 0, 60 ) ),
			],
		];
	}
}
