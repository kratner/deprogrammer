<?php
/**
 * FILE: class-scrim-wall-categories.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-categories.php
 *
 * The category configurator (Scrim 1.27.0): add, rename, reorder and
 * remove the wall's categories (the filter chips and the label on each card), and move
 * channels between them.
 *
 * - Everything is saved in the library option (cn_library, see Scrim_Wall_Library): renamed and new
 *   categories in its categories, the chip order in category_order, removed keys in
 *   removed_categories, and a moved channel as a channel row with its new category. The host's
 *   lineup file is never edited, so it can be updated without losing these choices.
 * - A category's key never changes once made: it's what channels, members' saved filters and
 *   links (#category) refer to. Renaming changes only the label.
 * - A category can only be removed when no channel is in it: its channels are moved to another
 *   category in the same save, or the save is refused.
 * - Reached through wp-admin (Channel Network → Categories), the abilities
 *   scrim-wall/list-categories, save-categories and set-channel-category (so the scrim
 *   MCP), and `wp scrim wall categories`.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Categories {

	const MAX = 30;

	/** @return array<int, array{key:string,label:string,channels:int}> in chip order. */
	public static function all() {
		$n = array_count_values( array_column( Scrim_Wall_Lineup::channels(), 'category' ) );
		return array_map( static fn( $c ) => [ 'key' => (string) $c['key'], 'label' => (string) $c['label'], 'channels' => (int) ( $n[ $c['key'] ] ?? 0 ) ], Scrim_Wall_Lineup::categories() );
	}

	/** A new, unused key for a label. */
	private static function new_key( $label, array $taken ) {
		$base = sanitize_key( str_replace( ' ', '-', remove_accents( strtolower( trim( (string) $label ) ) ) ) );
		$base = trim( preg_replace( '/[^a-z0-9-]+/', '-', $base ), '-' );
		$base = '' !== $base ? substr( $base, 0, 30 ) : 'category';
		$key  = $base;
		for ( $i = 2; isset( $taken[ $key ] ); $i++ ) {
			$key = $base . '-' . $i;
		}
		return $key;
	}

	/**
	 * Save the whole category list.
	 *
	 * @param array $rows  In the order wanted: each [ 'key' => existing key or '' for a new one,
	 *                     'label' => text ]. An existing key left out is removed.
	 * @param array $moves Removed key => key its channels move to (required for a category
	 *                     that still has channels). A move may name a new category by its label.
	 * @return array|WP_Error the categories after saving, plus what changed.
	 */
	public static function save( array $rows, array $moves = [] ) {
		$cur   = array_column( self::all(), null, 'key' );
		$taken = $cur;
		$keep  = [];
		$byl   = []; // label (lowercase) -> key, so a move can name a new category
		foreach ( array_values( $rows ) as $i => $r ) {
			$label = is_array( $r ) ? mb_substr( trim( sanitize_text_field( (string) ( $r['label'] ?? '' ) ) ), 0, 60 ) : '';
			$key   = is_array( $r ) ? sanitize_key( (string) ( $r['key'] ?? '' ) ) : '';
			if ( '' === $label ) {
				return new WP_Error( 'scrim_wall_category_label', sprintf( 'Category %d needs a name.', $i + 1 ) );
			}
			if ( '' !== $key && ! isset( $cur[ $key ] ) ) {
				return new WP_Error( 'scrim_wall_category_key', sprintf( 'There is no category "%s". Leave the key empty to add a new one.', $key ) );
			}
			if ( '' === $key ) {
				$key           = self::new_key( $label, $taken );
				$taken[ $key ] = true;
			}
			if ( isset( $keep[ $key ] ) ) {
				return new WP_Error( 'scrim_wall_category_twice', sprintf( '"%s" is listed twice.', $label ) );
			}
			if ( isset( $byl[ strtolower( $label ) ] ) ) {
				return new WP_Error( 'scrim_wall_category_same', sprintf( 'Two categories are called "%s".', $label ) );
			}
			$keep[ $key ]               = $label;
			$byl[ strtolower( $label ) ] = $key;
		}
		if ( ! $keep ) {
			return new WP_Error( 'scrim_wall_category_none', 'Keep at least one category.' );
		}
		if ( count( $keep ) > self::MAX ) {
			return new WP_Error( 'scrim_wall_category_max', sprintf( 'At most %d categories.', self::MAX ) );
		}

		// Removed categories: their channels must go somewhere that stays.
		$removed = array_diff_key( $cur, $keep );
		$target  = [];
		foreach ( $removed as $key => $c ) {
			if ( ! $c['channels'] ) {
				continue;
			}
			$to = sanitize_key( (string) ( $moves[ $key ] ?? '' ) );
			$to = isset( $keep[ $to ] ) ? $to : ( $byl[ strtolower( trim( (string) ( $moves[ $key ] ?? '' ) ) ) ] ?? '' );
			if ( '' === $to ) {
				return new WP_Error( 'scrim_wall_category_in_use', sprintf( '%s still has %d %s. Choose a category to move %s to.', $c['label'], $c['channels'], 1 === $c['channels'] ? 'channel' : 'channels', 1 === $c['channels'] ? 'it' : 'them' ) );
			}
			$target[ $key ] = $to;
		}

		$lib  = Scrim_Wall_Library::stored();
		$host = self::host_labels();
		// Labels: store a category when it's new or its label differs from the host's.
		$cats = array_column( $lib['categories'], null, 'key' );
		foreach ( $keep as $key => $label ) {
			if ( isset( $host[ $key ] ) && $host[ $key ] === $label ) {
				unset( $cats[ $key ] );
			} else {
				$cats[ $key ] = [ 'key' => $key, 'label' => $label ];
			}
		}
		foreach ( array_keys( $removed ) as $key ) {
			unset( $cats[ $key ] );
		}
		// Channels in removed categories move.
		$chs   = array_column( $lib['channels'], null, 'channelId' );
		$moved = 0;
		foreach ( Scrim_Wall_Lineup::channels() as $ch ) {
			if ( isset( $target[ $ch['category'] ] ) ) {
				$chs[ $ch['channelId'] ] = self::channel_row( $ch, $target[ $ch['category'] ] ) + ( $chs[ $ch['channelId'] ] ?? [] );
				++$moved;
			}
		}
		Scrim_Wall_Library::store( [
			'categories'         => array_values( $cats ),
			'channels'           => array_values( $chs ),
			'category_order'     => array_keys( $keep ),
			'removed_categories' => array_values( array_unique( array_merge( array_diff( $lib['removed_categories'], array_keys( $keep ) ), array_keys( $removed ) ) ) ),
		] );
		return [
			'categories' => self::all(),
			'added'      => array_values( array_diff_key( $keep, $cur ) ),
			'renamed'    => array_values( array_filter( array_map( static fn( $k ) => isset( $cur[ $k ] ) && $cur[ $k ]['label'] !== $keep[ $k ] ? $cur[ $k ]['label'] . ' → ' . $keep[ $k ] : null, array_keys( $keep ) ) ) ),
			'removed'    => array_values( array_column( $removed, 'label' ) ),
			'moved'      => $moved,
		];
	}

	/** Move one channel to a category. @return array|WP_Error the channel. */
	public static function set_channel( $channel_id, $category ) {
		$ch  = Scrim_Wall_Lineup::by_id()[ (string) $channel_id ] ?? null;
		$cat = sanitize_key( (string) $category );
		if ( ! $ch ) {
			return new WP_Error( 'scrim_wall_channel', 'That channel isn\'t in the lineup.' );
		}
		if ( ! isset( Scrim_Wall_Lineup::category_labels()[ $cat ] ) ) {
			return new WP_Error( 'scrim_wall_category', sprintf( 'There is no category "%s".', $cat ) );
		}
		if ( $ch['category'] === $cat ) {
			return $ch;
		}
		$lib = Scrim_Wall_Library::stored();
		$chs = array_column( $lib['channels'], null, 'channelId' );
		$chs[ $ch['channelId'] ] = self::channel_row( $ch, $cat ) + ( $chs[ $ch['channelId'] ] ?? [] );
		Scrim_Wall_Library::store( [ 'channels' => array_values( $chs ) ] );
		return Scrim_Wall_Lineup::by_id()[ $ch['channelId'] ];
	}

	/** Several channels at once: channelId => category. @return int how many moved. */
	public static function set_channels( array $map ) {
		$byid = Scrim_Wall_Lineup::by_id();
		$cats = Scrim_Wall_Lineup::category_labels();
		$lib  = Scrim_Wall_Library::stored();
		$chs  = array_column( $lib['channels'], null, 'channelId' );
		$n    = 0;
		foreach ( $map as $id => $cat ) {
			$cat = sanitize_key( (string) $cat );
			$ch  = $byid[ $id ] ?? null;
			if ( $ch && isset( $cats[ $cat ] ) && $ch['category'] !== $cat ) {
				$chs[ $id ] = self::channel_row( $ch, $cat ) + ( $chs[ $id ] ?? [] );
				++$n;
			}
		}
		if ( $n ) {
			Scrim_Wall_Library::store( [ 'channels' => array_values( $chs ) ] );
		}
		return $n;
	}

	/** The library row that puts a lineup channel in a category. */
	private static function channel_row( array $ch, $cat ) {
		$row = [
			'name'      => (string) $ch['name'],
			'url'       => (string) $ch['url'],
			'channelId' => (string) $ch['channelId'],
			'category'  => (string) $cat,
			'weight'    => Scrim_Wall_Lineup::weight( $ch ),
		];
		foreach ( [ 'network', 'mergedFanChannels' ] as $k ) {
			if ( ! empty( $ch[ $k ] ) ) {
				$row[ $k ] = $ch[ $k ];
			}
		}
		return $row;
	}

	/** The host lineup's own labels (before the library), key => label. */
	private static function host_labels() {
		remove_filter( 'scrim_wall_lineup', [ 'Scrim_Wall_Library', 'merge' ], 5 );
		Scrim_Wall_Lineup::reset();
		$labels = Scrim_Wall_Lineup::category_labels();
		add_filter( 'scrim_wall_lineup', [ 'Scrim_Wall_Library', 'merge' ], 5 );
		Scrim_Wall_Lineup::reset();
		return $labels;
	}
}
