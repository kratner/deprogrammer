<?php
/**
 * FILE: class-scrim-starter.php
 * PATH: network/wp-plugin/channel-network/scrim/class-scrim-starter.php
 *
 * The starter pane set (kratner/planning #83): ready-made panes (scrim/starter.json, a Scrim
 * bundle with fixed uids) so Studio has something to drop on a stage out of the box.
 *
 * - Installed once, the first time an admin screen loads after activation or an upgrade that
 *   raises VERSION. Each uid is remembered, so a starter pane you delete is not put back by
 *   itself; "restore" (Studio, WP-CLI, the scrim/install-starter ability) re-adds the missing
 *   ones and never overwrites one you edited.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Starter {

	const VERSION = 1;
	const OPTION  = 'scrim_starter'; // [ 'version' => int, 'uids' => [ uid, ... ] ]

	public static function init() {
		add_action( 'admin_init', [ __CLASS__, 'maybe_install' ] );
	}

	public static function bundle() {
		$file = __DIR__ . '/starter.json';
		$b    = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		return is_array( $b ) ? $b : [ 'scrim_bundle' => 1, 'panes' => [], 'stages' => [] ];
	}

	public static function maybe_install() {
		$st = (array) get_option( self::OPTION, [] );
		if ( (int) ( $st['version'] ?? 0 ) >= self::VERSION || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::install( false );
	}

	/**
	 * $restore false: add the starter panes this site never had. $restore true: also re-add
	 * any that were deleted since. Existing ones are never touched.
	 */
	public static function install( $restore = false ) {
		$st    = (array) get_option( self::OPTION, [] );
		$known = (array) ( $st['uids'] ?? [] );
		$todo  = [];
		foreach ( (array) self::bundle()['panes'] as $p ) {
			$uid = (string) ( $p['uid'] ?? '' );
			if ( self::exists( $uid ) || ( ! $restore && in_array( $uid, $known, true ) ) ) {
				continue;
			}
			$todo[] = $p;
		}
		$r = $todo ? Scrim_Sync::import( [ 'scrim_bundle' => 1, 'panes' => $todo, 'stages' => [] ] ) : [ 'created' => [], 'updated' => [], 'unchanged' => [], 'skipped' => [] ];
		$all = array_values( array_unique( array_merge( $known, array_column( (array) self::bundle()['panes'], 'uid' ) ) ) );
		update_option( self::OPTION, [ 'version' => self::VERSION, 'uids' => $all ], false );
		return $r;
	}

	/** Starter panes not on the site now (deleted, or never installed). */
	public static function missing() {
		$out = [];
		foreach ( (array) self::bundle()['panes'] as $p ) {
			if ( ! self::exists( (string) ( $p['uid'] ?? '' ) ) ) {
				$out[] = (string) ( $p['title'] ?? '' );
			}
		}
		return $out;
	}

	private static function exists( $uid ) {
		if ( '' === $uid ) {
			return true;
		}
		return (bool) get_posts( [ 'post_type' => Scrim_Model::PANE, 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => Scrim_Sync::META, 'meta_value' => $uid ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
}
