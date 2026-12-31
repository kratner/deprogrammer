<?php
/**
 * FILE: class-scrim-wall-cli.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-cli.php
 *
 * WP-CLI commands. On multisite, always pass --url=<the site's URL> so they run
 * against the right multisite site.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage the Channel Network (Deprogramming page).
 */
class Scrim_Wall_CLI {

	/**
	 * Fetch the latest videos for every channel now.
	 *
	 * @when after_wp_load
	 */
	public function refresh() {
		delete_transient( Scrim_Wall_Feeds::LOCK );
		$r = Scrim_Wall_Feeds::refresh_all();
		foreach ( $r['errors'] as $name => $err ) {
			WP_CLI::warning( "$name: $err" );
		}
		$msg = sprintf( '%d OK, %d failing (source: %s).', $r['ok'], $r['failed'], $r['source'] );
		$r['failed'] ? WP_CLI::warning( $msg ) : WP_CLI::success( $msg );
	}

	/**
	 * Show feed and suggestion status.
	 *
	 * @when after_wp_load
	 */
	public function status() {
		$cache  = Scrim_Wall_Feeds::cache();
		$failed = array_filter( $cache['channels'], static fn( $c ) => ! $c['ok'] );
		WP_CLI::log( sprintf( 'Channels in lineup: %d', count( Scrim_Wall_Lineup::channels() ) ) );
		WP_CLI::log( sprintf( 'Source: %s', Scrim_Wall_Settings::effective_source() ) );
		WP_CLI::log( sprintf( 'Last refresh: %s', $cache['refreshed_at'] ? human_time_diff( $cache['refreshed_at'] ) . ' ago' : 'never' ) );
		WP_CLI::log( sprintf( 'Failing feeds: %d', count( $failed ) ) );
		WP_CLI::log( sprintf( 'Videos in stream: %d', count( Scrim_Wall_Feeds::stream() ) ) );
		$next = wp_next_scheduled( Scrim_Wall_Plugin::CRON_HOOK );
		WP_CLI::log( sprintf( 'Next scheduled refresh: %s', $next ? 'in ' . human_time_diff( $next ) : 'not scheduled' ) );
		foreach ( Scrim_Wall_Suggestions::counts() as $s => $n ) {
			WP_CLI::log( sprintf( 'Suggestions %s: %d', $s, $n ) );
		}
	}

	/**
	 * List visitor suggestions.
	 *
	 * [--status=<status>]
	 * : new, added, rejected, duplicate, spam, or all (all excludes spam).
	 * ---
	 * default: new
	 * ---
	 *
	 * [--format=<format>]
	 * ---
	 * default: table
	 * options: [table, json, csv]
	 * ---
	 *
	 * @when after_wp_load
	 */
	public function suggestions( $args, $assoc ) {
		$rows = Scrim_Wall_Suggestions::query( sanitize_key( $assoc['status'] ?? 'new' ), 1000 );
		$rows = array_map(
			static fn( $r ) => [
				'id'       => (int) $r->id,
				'created'  => $r->created_at,
				'channel'  => $r->channel_input,
				'key'      => $r->channel_key,
				'times'    => (int) $r->times,
				'category' => $r->category,
				'reason'   => $r->reason,
				'email'    => $r->email,
				'status'   => $r->status,
				'akismet'  => $r->akismet,
			],
			$rows
		);
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, [ 'id', 'created', 'channel', 'key', 'times', 'category', 'reason', 'email', 'status', 'akismet' ] );
	}

	/**
	 * Set the status of one or more suggestions.
	 *
	 * <id>...
	 * : Suggestion ids.
	 *
	 * --status=<status>
	 * : new, added, rejected, duplicate or spam.
	 *
	 * [--note=<note>]
	 * : Optional note, e.g. what the channel was added as.
	 *
	 * @subcommand set-status
	 * @when after_wp_load
	 */
	public function set_status( $args, $assoc ) {
		if ( ! in_array( $assoc['status'], Scrim_Wall_Suggestions::STATUSES, true ) ) {
			WP_CLI::error( 'Status must be one of: ' . implode( ', ', Scrim_Wall_Suggestions::STATUSES ) );
		}
		$n = Scrim_Wall_Suggestions::set_status( $args, $assoc['status'], $assoc['note'] ?? '' );
		WP_CLI::success( "$n suggestion(s) updated." );
	}

	/**
	 * List, add, remove or reorder highlighted videos.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : list, add, remove, up, down, or suggestions (members' highlight suggestions).
	 * ---
	 * default: list
	 * ---
	 *
	 * [<video>]
	 * : A YouTube video link or id (for add, remove, up, down).
	 *
	 * [--title=<title>]
	 * : Title to use instead of YouTube's (add).
	 *
	 * [--note=<note>]
	 * : Short note shown with the video (add).
	 *
	 * [--bottom]
	 * : Add it last instead of first.
	 *
	 * [--status=<status>]
	 * : For suggestions: new, added, rejected, duplicate, spam, or all.
	 * ---
	 * default: new
	 * ---
	 *
	 * [--format=<format>]
	 * ---
	 * default: table
	 * options: [table, json, csv]
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp scrim wall highlights add "https://www.youtube.com/live/fttOhpURQGg?si=x" --note="Worth the whole stream"
	 *     wp scrim wall highlights up fttOhpURQGg
	 *
	 * @when after_wp_load
	 */
	public function highlights( $args, $assoc ) {
		$action = $args[0] ?? 'list';
		$video  = $args[1] ?? '';
		$format = $assoc['format'] ?? 'table';
		if ( 'list' === $action ) {
			$rows = array_map(
				static fn( $h, $i ) => [ 'pos' => $i + 1, 'id' => $h['id'], 'title' => $h['title'], 'channel' => Scrim_Wall_Highlights::card( $h, $i )['channel_name'], 'note' => $h['note'] ?? '', 'added' => wp_date( 'Y-m-d', (int) ( $h['added'] ?? 0 ) ) ],
				Scrim_Wall_Highlights::all(),
				array_keys( Scrim_Wall_Highlights::all() )
			);
			WP_CLI\Utils\format_items( $format, $rows, [ 'pos', 'id', 'title', 'channel', 'note', 'added' ] );
			return;
		}
		if ( 'suggestions' === $action ) {
			$rows = array_map(
				static fn( $r ) => [ 'id' => (int) $r->id, 'created' => $r->created_at, 'video' => $r->channel_input, 'title' => $r->title, 'times' => (int) $r->times, 'reason' => $r->reason, 'user_id' => (int) $r->user_id, 'anonymous' => empty( $r->anonymous ) ? 'no' : 'yes', 'status' => $r->status, 'akismet' => $r->akismet ],
				Scrim_Wall_Suggestions::query( sanitize_key( $assoc['status'] ?? 'new' ), 1000, Scrim_Wall_Highlights::KIND )
			);
			WP_CLI\Utils\format_items( $format, $rows, [ 'id', 'created', 'video', 'title', 'times', 'reason', 'user_id', 'anonymous', 'status', 'akismet' ] );
			return;
		}
		$id = Scrim_Wall_Highlights::video_id( $video );
		if ( '' === $id ) {
			WP_CLI::error( 'Give a YouTube video link or id.' );
		}
		switch ( $action ) {
			case 'add':
				$r = Scrim_Wall_Highlights::add( $id, [ 'title' => $assoc['title'] ?? '', 'note' => $assoc['note'] ?? '', 'position' => isset( $assoc['bottom'] ) ? 'bottom' : 'top' ] );
				if ( is_wp_error( $r ) ) {
					WP_CLI::error( $r->get_error_message() );
				}
				WP_CLI::success( sprintf( 'Highlighted %s: "%s" (%s).', $r['id'], $r['title'], $r['channel'] ) );
				break;
			case 'remove':
				Scrim_Wall_Highlights::remove( $id ) ? WP_CLI::success( "Removed $id." ) : WP_CLI::warning( "$id isn't highlighted." );
				break;
			case 'up':
			case 'down':
				Scrim_Wall_Highlights::move( $id, 'up' === $action ? -1 : 1 ) ? WP_CLI::success( "Moved $id $action." ) : WP_CLI::warning( "Couldn't move $id $action." );
				break;
			default:
				WP_CLI::error( "Unknown action '$action'. Use list, add, remove, up, down or suggestions." );
		}
	}

	/**
	 * Create the network page (as a draft) if it doesn't exist yet.
	 *
	 * [--title=<title>]
	 * ---
	 * default: Deprogramming
	 * ---
	 *
	 * [--slug=<slug>]
	 * ---
	 * default: network
	 * ---
	 *
	 * @subcommand create-page
	 * @when after_wp_load
	 */
	public function create_page( $args, $assoc ) {
		$existing = get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => Scrim_Wall_Page::META, 'meta_value' => '1', 'numberposts' => 1 ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $existing ) {
			WP_CLI::success( sprintf( 'Network page already exists: #%d (%s) %s', $existing[0]->ID, $existing[0]->post_status, get_permalink( $existing[0] ) ) );
			return;
		}
		$slug  = sanitize_title( $assoc['slug'] ?? 'network' );
		$title = $assoc['title'] ?? Scrim_Wall_Plugin::name();
		if ( get_page_by_path( $slug ) ) {
			WP_CLI::error( "A page with the slug '$slug' already exists. Pick another --slug or set meta " . Scrim_Wall_Page::META . '=1 on that page.' );
		}
		$intro = '<!-- wp:paragraph --><p>New videos from every channel in the lineup, in one place, updated throughout the day.</p><!-- /wp:paragraph -->';
		$id    = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $intro,
				'meta_input'   => [ Scrim_Wall_Page::META => '1' ],
			],
			true
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		WP_CLI::success( sprintf( 'Created draft page #%d. Preview: %s', $id, get_preview_post_link( $id ) ) );
	}

	/**
	 * Channels added to the lineup from wp-admin (not yet in the shipped list), or add one.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : list (default), add or remove.
	 *
	 * [<input>]
	 * : For add: a YouTube or Vimeo channel link, @handle or video link. For remove: the channel id (UC…, or vimeo:<user> / vimeo:channels/<name>).
	 *
	 * [--category=<key>]
	 * : For add: the category key.
	 *
	 * [--format=<format>]
	 * : table or json (json is what gets folded into the private channels.json).
	 *
	 * @subcommand lineup-added
	 */
	public function lineup_added( $args, $assoc ) {
		$action = $args[0] ?? 'list';
		if ( 'add' === $action ) {
			$c = Scrim_Wall_Lineup_Admin::add( $args[1] ?? '', $assoc['category'] ?? '' );
			is_wp_error( $c ) ? WP_CLI::error( $c->get_error_message() ) : WP_CLI::success( sprintf( 'Added %s (%s) to %s.', $c['name'], $c['channelId'], $c['category'] ) );
			return;
		}
		if ( 'remove' === $action ) {
			Scrim_Wall_Lineup_Admin::remove( $args[1] ?? '' ) ? WP_CLI::success( 'Removed.' ) : WP_CLI::warning( 'Nothing removed.' );
			return;
		}
		$rows = array_map( static fn( $c ) => [ 'name' => $c['name'], 'channelId' => $c['channelId'], 'url' => $c['url'], 'category' => $c['category'], 'added' => gmdate( 'Y-m-d', (int) $c['added'] ) ], Scrim_Wall_Lineup_Admin::all() );
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, [ 'name', 'channelId', 'url', 'category', 'added' ] );
	}

	/**
	 * Export or import the library: categories, channels and highlighted videos as one
	 * scrim-library.json file. Import adds and updates, never deletes.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : export or import.
	 *
	 * [<file>]
	 * : For import: the file to read. For export: where to write it (default: print it).
	 *
	 * [--dry-run]
	 * : For import: show what would change, change nothing.
	 *
	 * [--format=<format>]
	 * : For import: summary (default) or json (every added, updated and skipped row).
	 *
	 * ## EXAMPLES
	 *
	 *     wp scrim wall library export scrim-library.json   (written to wp-content/uploads/scrim/, as scrim-library-<key>.json)
	 *     wp scrim wall library import scrim-library.json --dry-run
	 *     wp scrim wall library import scrim-library.json
	 */
	public function library( $args, $assoc ) {
		$action = $args[0] ?? '';
		$file   = $args[1] ?? '';
		if ( 'export' === $action ) {
			$json = wp_json_encode( Scrim_Wall_Library::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
			if ( '' === $file ) {
				WP_CLI::line( $json );
				return;
			}
			// Written only inside uploads/scrim/, as <name>-<site key>.json (1.33.3; key 1.33.4).
			$out = Scrim_Files::write( $file, $json );
			'' === $out ? WP_CLI::error( "Couldn't write the file in the uploads folder." ) : WP_CLI::success( "Wrote $out." );
			return;
		}
		if ( 'import' !== $action ) {
			WP_CLI::error( 'Use: wp scrim wall library export [<file>] | import <file> [--dry-run]' );
		}
		if ( '' === $file || ! is_readable( $file ) ) {
			WP_CLI::error( 'Give a readable scrim-library.json file.' );
		}
		$res = Scrim_Wall_Library::import( (string) file_get_contents( $file ), ! empty( $assoc['dry-run'] ) ); // phpcs:ignore
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_message() );
		}
		if ( 'json' === ( $assoc['format'] ?? 'summary' ) ) {
			WP_CLI::line( wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		foreach ( Scrim_Wall_Library::summary( $res ) as $line ) {
			WP_CLI::line( $line );
		}
		foreach ( [ 'categories', 'channels', 'videos' ] as $k ) {
			foreach ( $res[ $k ]['skipped'] as $sk ) {
				WP_CLI::warning( sprintf( '%s row %d%s skipped: %s', $k, $sk['row'], isset( $sk['name'] ) && '' !== $sk['name'] ? ' (' . $sk['name'] . ')' : '', $sk['reason'] ) );
			}
		}
		if ( ! empty( $res['next'] ) ) {
			WP_CLI::line( $res['next'] );
		}
		$res['dry_run'] ? WP_CLI::success( 'Dry run: nothing changed.' ) : WP_CLI::success( 'Imported.' );
	}

	/**
	 * List or change the wall's categories.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : list (default), add <label>, rename <key> <label>, order <key,key,…>, remove <key> [--move=<key>], or move <channel-id> <key>.
	 *
	 * [<args>...]
	 * : The action's arguments.
	 *
	 * [--move=<key>]
	 * : For remove: the category to move its channels to.
	 *
	 * [--format=<format>]
	 * : For list: table (default) or json.
	 *
	 * ## EXAMPLES
	 *
	 *     wp scrim wall categories
	 *     wp scrim wall categories add "Science"
	 *     wp scrim wall categories rename law "Law and courts"
	 *     wp scrim wall categories order law,commentary,analysis,late-night,mainstream
	 *     wp scrim wall categories remove late-night --move=commentary
	 *     wp scrim wall categories move UC8DA4o0SyaGfyVaBLbF5EXg law
	 */
	public function categories( $args, $assoc ) {
		$action = array_shift( $args ) ?? 'list';
		$cats   = Scrim_Wall_Categories::all();
		$rows   = array_map( static fn( $c ) => [ 'key' => $c['key'], 'label' => $c['label'] ], $cats );
		$moves  = [];
		switch ( $action ) {
			case 'list':
				WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $cats, [ 'key', 'label', 'channels' ] );
				return;
			case 'move':
				$r = Scrim_Wall_Categories::set_channel( $args[0] ?? '', $args[1] ?? '' );
				is_wp_error( $r ) ? WP_CLI::error( $r->get_error_message() ) : WP_CLI::success( sprintf( '%s is in %s.', $r['name'], $r['category'] ) );
				return;
			case 'add':
				$rows[] = [ 'key' => '', 'label' => (string) ( $args[0] ?? '' ) ];
				break;
			case 'rename':
				$i = array_search( $args[0] ?? '', array_column( $rows, 'key' ), true );
				if ( false === $i ) {
					WP_CLI::error( 'No such category key.' );
				}
				$rows[ $i ]['label'] = (string) ( $args[1] ?? '' );
				break;
			case 'order':
				$want = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $args[0] ?? '' ) ) ) ) );
				$by   = array_column( $rows, null, 'key' );
				$rows = [];
				foreach ( $want as $k ) { // the keys named first, in that order
					if ( isset( $by[ $k ] ) ) {
						$rows[] = $by[ $k ];
						unset( $by[ $k ] );
					}
				}
				$rows = array_merge( $rows, array_values( $by ) ); // then the rest, as they were
				break;
			case 'remove':
				$rows = array_values( array_filter( $rows, static fn( $r ) => $r['key'] !== ( $args[0] ?? '' ) ) );
				if ( ! empty( $assoc['move'] ) ) {
					$moves[ (string) $args[0] ] = (string) $assoc['move'];
				}
				break;
			default:
				WP_CLI::error( 'Unknown action. See: wp help scrim wall categories' );
		}
		$r = Scrim_Wall_Categories::save( $rows, $moves );
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( $r->get_error_message() );
		}
		WP_CLI\Utils\format_items( 'table', $r['categories'], [ 'key', 'label', 'channels' ] );
		WP_CLI::success( sprintf( 'Saved.%s', $r['moved'] ? sprintf( ' %d channels moved.', $r['moved'] ) : '' ) );
	}
}
