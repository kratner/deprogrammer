<?php
/**
 * FILE: class-scrim-wall-migrate.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-migrate.php
 *
 * One-time move of the video wall's stored data to its Scrim names (1.32.0). Before 1.32.0 the
 * wall stored its data under cn_ names. On the first load of 1.32.0 on each site:
 *
 * - options cn_* are copied to scrim_wall_* (same autoload), unless the new one already exists;
 * - post meta _cn_* rows are copied to _scrim_wall_*;
 * - user meta cn_* (shared by every site of a network) is copied to scrim_wall_*, once;
 * - the {prefix}cn_suggestions table's rows are copied into {prefix}scrim_wall_suggestions;
 * - the feed refresh job moves to its new hook.
 *
 * Nothing old is deleted, so going back to 1.31.x still finds its data (as it was at the move).
 * Short-lived cached data (transients) is not copied; it is rebuilt.
 *
 * @package Scrim
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Migrate {

	const DONE = 'scrim_wall_migrated';

	/** Option names (without the cn_ prefix) the wall stored before 1.32.0. */
	const OPTIONS = [ 'settings', 'videos', 'shorts', 'channel_meta', 'highlights', 'showcase', 'library', 'lineup_added', 'watched_pins', 'last_prune' ];

	/** Run once per site. */
	public static function maybe_run() {
		if ( get_option( self::DONE ) ) {
			return;
		}
		// add_option() fails when the row exists, so only one request runs the move.
		if ( ! add_option( 'scrim_wall_migrating', time(), '', false ) ) {
			if ( time() - (int) get_option( 'scrim_wall_migrating' ) < 300 ) {
				return;
			}
			update_option( 'scrim_wall_migrating', time(), false ); // a run that died long ago
		}
		self::run();
		update_option( self::DONE, SCRIM_VERSION, true );
		delete_option( 'scrim_wall_migrating' );
	}

	public static function run() {
		global $wpdb;

		// Options.
		foreach ( self::OPTIONS as $name ) {
			$old = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", 'cn_' . $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
			if ( ! $old || false !== get_option( 'scrim_wall_' . $name, false ) ) {
				continue;
			}
			$autoload = in_array( $old->autoload, [ 'yes', 'on', 'auto-on', 'auto' ], true ) ? true : false;
			$value = maybe_unserialize( $old->option_value );
			// The footer credit is never carried over: whatever the old settings held, it starts off
			// and shows only after an admin ticks Settings → Footer credit (the credit_optin key,
			// 1.33.5), as the WordPress.org guidelines require.
			if ( 'settings' === $name && is_array( $value ) ) {
				unset( $value['credit'], $value['credit_optin'] );
			}
			add_option( 'scrim_wall_' . $name, $value, '', $autoload );
		}

		// Post meta.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
			"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
			 SELECT o.post_id, CONCAT('_scrim_wall_', SUBSTRING(o.meta_key, 5)), o.meta_value
			 FROM {$wpdb->postmeta} o
			 WHERE o.meta_key LIKE '\\_cn\\_%'
			 AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} n WHERE n.post_id = o.post_id AND n.meta_key = CONCAT('_scrim_wall_', SUBSTRING(o.meta_key, 5)) )"
		);

		// User meta (one table for the whole network).
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
			"INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value)
			 SELECT o.user_id, CONCAT('scrim_wall_', SUBSTRING(o.meta_key, 4)), o.meta_value
			 FROM {$wpdb->usermeta} o
			 WHERE o.meta_key IN ('cn_google_sub', 'cn_follows', 'cn_saved', 'cn_layout')
			 AND NOT EXISTS ( SELECT 1 FROM {$wpdb->usermeta} n WHERE n.user_id = o.user_id AND n.meta_key = CONCAT('scrim_wall_', SUBSTRING(o.meta_key, 4)) )"
		);

		// Suggestions table.
		Scrim_Wall_Suggestions::install();
		$old_table = $wpdb->prefix . 'cn_suggestions';
		$new_table = Scrim_Wall_Suggestions::table();
		if ( $old_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old_table ) ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
			&& 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new_table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
			// Columns both tables have, each one checked to be a plain column name (1.33.3).
			$cols = array_values( array_filter(
				array_intersect( $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $old_table ) ), $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $new_table ) ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
				static fn( $c ) => (bool) preg_match( '/^[A-Za-z0-9_]+$/', (string) $c )
			) );
			if ( $cols ) {
				$list = implode( ', ', array_fill( 0, count( $cols ), '%i' ) );
				$wpdb->query( $wpdb->prepare( "INSERT INTO %i ({$list}) SELECT {$list} FROM %i", array_merge( [ $new_table ], $cols, $cols, [ $old_table ] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $list is only %i placeholders, one per column, twice.
			}
		}

		// The feed refresh job: the old hook goes; Scrim_Wall_Plugin::schedule() adds the new one on init.
		wp_clear_scheduled_hook( 'cn_refresh_feeds' );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}
