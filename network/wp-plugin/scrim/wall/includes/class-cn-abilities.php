<?php
/**
 * FILE: class-cn-abilities.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-cn-abilities.php
 *
 * Channel Network operations as WordPress abilities, beside Scrim's
 * (scrim/class-scrim-abilities.php). Keith, 2026-12-10: "Let's mcp and cli enable the
 * platform wherever possible." Reached through REST (wp-abilities/v1), WP-CLI
 * (wp scrim ability run channel-network/...) and MCP (network/mcp/scrim-mcp.mjs).
 *
 * Privacy: suggestion results leave out email addresses, and settings never return the
 * YouTube API key (only whether one is set).
 */

defined( 'ABSPATH' ) || exit;

class CN_Abilities {

	/** Settings an ability may change. Keys only; credentials stay in wp-admin. */
	const SETTABLE = [ 'intro', 'support_url', 'hero', 'hero_source', 'showcase_kicker', 'credit', 'hero_captions', 'hero_cc_guard', 'per_channel', 'max_age_days', 'habit_strength', 'exclude_shorts', 'refresh_minutes', 'field_guide', 'source' ];

	public static function init() {
		add_action( 'wp_abilities_api_categories_init', static function () {
			wp_register_ability_category( 'channel-network', [
				'label'       => 'Channel Network',
				'description' => 'The video wall page: channel lineup, feeds, highlights, suggestions and settings.',
			] );
		} );
		add_action( 'wp_abilities_api_init', [ __CLASS__, 'register' ] );
	}

	public static function register() {
		$a   = [ 'Scrim_Abilities', 'add' ];
		$req = [ 'Scrim_Abilities', 'req' ];
		$ro  = [ 'readonly' => true, 'idempotent' => true ];
		$cat = 'channel-network';
		$vid = [ 'type' => 'string', 'description' => 'YouTube video link or id.' ];

		$a( 'channel-network/status', 'Network status', 'Lineup size, feed source, last refresh, failing feeds, videos in the stream, next refresh, suggestion counts, plugin version.',
			static function () {
				$cache = CN_Feeds::cache();
				$next  = wp_next_scheduled( CN_Plugin::CRON_HOOK );
				return [
					'version'       => CN_VERSION,
					'channels'      => count( CN_Lineup::channels() ),
					'source'        => CN_Settings::effective_source(),
					'refreshed_at'  => $cache['refreshed_at'] ? gmdate( 'c', (int) $cache['refreshed_at'] ) : null,
					'failing'       => array_values( array_map( static fn( $c ) => $c['name'] ?? '', array_filter( $cache['channels'], static fn( $c ) => ! $c['ok'] ) ) ),
					'stream_videos' => count( CN_Feeds::stream() ),
					'next_refresh'  => $next ? gmdate( 'c', $next ) : null,
					'suggestions'   => CN_Suggestions::counts(),
					'page'          => get_permalink( (int) ( get_posts( [ 'post_type' => 'page', 'meta_key' => CN_Page::META, 'meta_value' => '1', 'numberposts' => 1, 'fields' => 'ids' ] )[0] ?? 0 ) ) ?: null, // phpcs:ignore WordPress.DB.SlowDBQuery
				];
			}, null, $ro, $cat );

		$a( 'channel-network/refresh-feeds', 'Refresh feeds', 'Fetches every channel in the lineup now (normally on a schedule). Returns OK/failing counts and errors.',
			static function () {
				delete_transient( CN_Feeds::LOCK );
				return CN_Feeds::refresh_all();
			}, null, [ 'idempotent' => true ], $cat );

		$a( 'channel-network/list-highlights', 'List highlights', 'Highlighted videos in the curator\'s order (the first current one is the hero): position, id, title, channel, note, added, current.',
			static fn() => array_map( static fn( $h, $i ) => [
				'pos'     => $i + 1,
				'id'      => $h['id'],
				'title'   => $h['title'],
				'channel' => CN_Highlights::card( $h, $i )['channel_name'],
				'note'    => $h['note'] ?? '',
				'added'   => gmdate( 'c', (int) ( $h['added'] ?? 0 ) ),
				'current' => CN_Highlights::is_current( $h ),
			], CN_Highlights::all(), array_keys( CN_Highlights::all() ) ), null, $ro, $cat );

		$a( 'channel-network/add-highlight', 'Highlight a video', 'Adds a YouTube video to Highlighted (top = it becomes the hero video). Title defaults to the video\'s own.',
			static function ( $in ) {
				$id = CN_Highlights::video_id( (string) $in['video'] );
				if ( '' === $id ) {
					return new WP_Error( 'cn_video', 'Give a YouTube video link or id.' );
				}
				return CN_Highlights::add( $id, [ 'title' => $in['title'] ?? '', 'note' => $in['note'] ?? '', 'position' => ( $in['position'] ?? 'top' ) ] );
			}, $req( [ 'video' => $vid, 'title' => [ 'type' => 'string' ], 'note' => [ 'type' => 'string' ], 'position' => [ 'type' => 'string', 'enum' => [ 'top', 'bottom' ], 'default' => 'top' ] ], [ 'video' ] ), [], $cat );

		$a( 'channel-network/remove-highlight', 'Remove a highlight', 'Takes a video out of Highlighted.',
			static function ( $in ) {
				$id = CN_Highlights::video_id( (string) $in['video'] );
				return [ 'removed' => '' !== $id && CN_Highlights::remove( $id ) ];
			}, $req( [ 'video' => $vid ], [ 'video' ] ), [ 'destructive' => true, 'idempotent' => true ], $cat );

		$a( 'channel-network/move-highlight', 'Move a highlight', 'Moves a highlighted video up or down one place.',
			static function ( $in ) {
				$id = CN_Highlights::video_id( (string) $in['video'] );
				return [ 'moved' => '' !== $id && CN_Highlights::move( $id, 'up' === $in['direction'] ? -1 : 1 ) ];
			}, $req( [ 'video' => $vid, 'direction' => [ 'type' => 'string', 'enum' => [ 'up', 'down' ] ] ], [ 'video', 'direction' ] ), [], $cat );

		$sec = [ 'type' => 'string', 'enum' => CN_Wall::EDITABLE, 'description' => 'highlights (its first video can be the hero), watched (Recently watched) or showcase (its first video can be the hero).' ];
		$a( 'channel-network/page-videos', 'Videos on the page', 'Every video on the network page, section by section in page order (Highlighted, The Latest, Recently watched, Latest from the network, earlier highlights), with pins and which sections can be ordered.',
			static fn() => [ 'sections' => CN_Wall::sections() ], null, $ro, $cat );

		$a( 'channel-network/order-videos', 'Order a section', 'Sets the order of a section. highlights: the given videos take their places in that order. watched: the given videos become the pinned ones at the top, in that order (an empty list unpins all). Returns the page\'s sections.',
			static function ( $in ) {
				$ids = array_map( static fn( $v ) => preg_match( '/^[0-9a-f-]{36}$/', (string) $v ) ? (string) $v : CN_Highlights::video_id( (string) $v ), (array) $in['videos'] );
				$n   = CN_Wall::order( $in['section'], $ids );
				return [ 'placed' => $n, 'sections' => CN_Wall::sections() ];
			}, $req( [ 'section' => $sec, 'videos' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'maxItems' => 500 ] ], [ 'section', 'videos' ] ), [ 'idempotent' => true ], $cat );

		$a( 'channel-network/showcase-add', 'Add to the Showcase', 'Adds a video to the Showcase, the row above Recently watched that demonstrates overlays (1.18.0). provider "file" + a Scrim video uid (scrim/list-videos): its panes play on top. provider "youtube" + a video id or link: its panes play around it (YouTube forbids overlays). first = put it at the front (the hero, when hero_source is showcase). Returns the page\'s sections.',
			static function ( $in ) {
				$p  = (string) ( $in['provider'] ?? 'file' );
				$id = 'youtube' === $p ? CN_Highlights::video_id( (string) $in['id'] ) : (string) $in['id'];
				$r  = CN_Showcase::add( $p, $id, ! empty( $in['first'] ) );
				return is_wp_error( $r ) ? $r : [ 'added' => $r, 'sections' => CN_Wall::sections() ];
			}, $req( [ 'provider' => [ 'type' => 'string', 'enum' => [ 'file', 'youtube' ], 'default' => 'file' ], 'id' => [ 'type' => 'string', 'description' => 'Scrim video uid, or YouTube video id or link.' ], 'first' => [ 'type' => 'boolean', 'default' => false ] ], [ 'id' ] ), [ 'idempotent' => true ], $cat );

		// Scrim Studio's "+ Add video" (1.30.4, Keith 2026-12-15: "We should be able to add videos from within Scrim Studio").
		$a( 'channel-network/add-video', 'Add a video to the page', 'Adds a video to a hand-picked section of the network page. highlights: a YouTube or Vimeo link or id. showcase: a YouTube link or id, or a Scrim video uid. first = put it at the front (the hero, when that section supplies it); otherwise it goes last. Returns the page\'s sections.',
			static function ( $in ) {
				$raw   = trim( (string) $in['video'] );
				$first = ! empty( $in['first'] );
				if ( 'showcase' === $in['section'] ) {
					if ( preg_match( '/^[0-9a-f-]{36}$/', $raw ) ) {
						$r = CN_Showcase::add( 'file', $raw, $first );
					} else {
						$id = CN_Highlights::video_id( $raw );
						if ( '' === $id ) {
							return new WP_Error( 'cn_video', 'Give a YouTube link or id, or a Scrim video id.' );
						}
						[ $prov, $yt ] = CN_Highlights::provider_of( $id );
						if ( 'youtube' !== $prov ) {
							return new WP_Error( 'cn_showcase_provider', 'The Showcase takes YouTube videos and Scrim videos. Add this one to Highlighted instead.' );
						}
						$r = CN_Showcase::add( 'youtube', $yt, $first );
					}
				} else {
					$r = CN_Highlights::add( $raw, [ 'position' => $first ? 'top' : 'bottom' ] );
				}
				return is_wp_error( $r ) ? $r : [ 'added' => $r, 'sections' => CN_Wall::sections() ];
			}, $req( [ 'section' => [ 'type' => 'string', 'enum' => [ 'highlights', 'showcase' ] ], 'video' => [ 'type' => 'string', 'description' => 'YouTube or Vimeo link or id, or a Scrim video uid (Showcase).' ], 'first' => [ 'type' => 'boolean', 'default' => true ] ], [ 'section', 'video' ] ), [], $cat );

		$a( 'channel-network/showcase-remove', 'Remove from the Showcase', 'Takes a video out of the Showcase (the Scrim video itself is kept). Returns the page\'s sections.',
			static function ( $in ) {
				$id = (string) $in['id'];
				$id = preg_match( '/^[0-9a-f-]{36}$/', $id ) ? $id : CN_Highlights::video_id( $id );
				if ( ! CN_Showcase::remove( $id ) ) {
					return new WP_Error( 'cn_not_in_section', 'That video is not in the Showcase.' );
				}
				return [ 'removed' => $id, 'sections' => CN_Wall::sections() ];
			}, $req( [ 'id' => [ 'type' => 'string' ] ], [ 'id' ] ), [ 'destructive' => true, 'idempotent' => true ], $cat );

		$a( 'channel-network/pin-video', 'Pin a video', 'Pins (or unpins) a video in a section. A pinned Recently watched video stays at the top after the viewing history updates; a pinned highlight stays up front. Returns the page\'s sections.',
			static function ( $in ) {
				$on = ! isset( $in['pinned'] ) || ! empty( $in['pinned'] );
				$id = CN_Highlights::video_id( (string) $in['video'] );
				if ( '' === $id || ! CN_Wall::pin( $in['section'], $id, $on ) ) {
					return new WP_Error( 'cn_not_in_section', 'That video is not in this section.' );
				}
				return [ 'pinned' => $on, 'sections' => CN_Wall::sections() ];
			}, $req( [ 'section' => $sec, 'video' => $vid, 'pinned' => [ 'type' => 'boolean', 'default' => true ] ], [ 'section', 'video' ] ), [ 'idempotent' => true ], $cat );

		// Category configurator (#98, 1.27.0).
		$a( 'channel-network/list-categories', 'List categories', 'The wall\'s categories in chip order: key, label and how many channels are in each.',
			static fn() => CN_Categories::all(), null, $ro, $cat );

		$a( 'channel-network/save-categories', 'Save categories', 'Saves the whole category list, in the order given: an existing key renames that category, an empty key adds one, an existing key left out removes it. A removed category with channels needs moves {removed key: key (or new label) to move its channels to}. Keys never change. Returns the categories and what changed.',
			static fn( $in ) => CN_Categories::save( (array) $in['categories'], (array) ( $in['moves'] ?? [] ) ),
			$req( [
				'categories' => [ 'type' => 'array', 'maxItems' => CN_Categories::MAX, 'items' => [ 'type' => 'object', 'properties' => [ 'key' => [ 'type' => 'string', 'default' => '' ], 'label' => [ 'type' => 'string', 'maxLength' => 60 ] ], 'required' => [ 'label' ] ] ],
				'moves'      => [ 'type' => 'object', 'additionalProperties' => [ 'type' => 'string' ] ],
			], [ 'categories' ] ), [ 'destructive' => true, 'idempotent' => true ], $cat );

		$a( 'channel-network/set-channel-category', 'Move a channel to a category', 'Puts one channel of the lineup in another category. Returns the channel.',
			static fn( $in ) => CN_Categories::set_channel( (string) $in['channel'], (string) $in['category'] ),
			$req( [ 'channel' => [ 'type' => 'string', 'description' => 'Channel id (UC…, or vimeo:<user> / vimeo:channels/<name>).' ], 'category' => [ 'type' => 'string', 'description' => 'Category key.' ] ], [ 'channel', 'category' ] ), [ 'idempotent' => true ], $cat );

		// scrim-library.json (#98, 1.25.0): the lineup and highlights as one portable file.
		$a( 'channel-network/library-export', 'Export the library', 'The wall\'s categories, channels and highlighted videos as a scrim-library file (format "scrim-library", version 1). Import it on another site with channel-network/library-import.',
			static fn() => CN_Library::export(), null, $ro, $cat );

		$a( 'channel-network/library-import', 'Import a library', 'Applies a scrim-library file: adds new categories, channels and highlighted videos and updates changed ones (matched on key, or provider + id). Deletes nothing. dry_run (the default) only reports what would change; run it, check the result, then run again with dry_run false. Only YouTube rows are imported for now; others are listed as skipped.',
			static function ( $in ) {
				$res = CN_Library::import( $in['library'] ?? null, ! isset( $in['dry_run'] ) || ! empty( $in['dry_run'] ) );
				return is_wp_error( $res ) ? $res : [ 'summary' => CN_Library::summary( $res ) ] + $res;
			}, $req( [ 'library' => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'A scrim-library file, from channel-network/library-export or written by hand.' ], 'dry_run' => [ 'type' => 'boolean', 'default' => true ] ], [ 'library' ] ), [ 'idempotent' => true ], $cat );

		$a( 'channel-network/list-suggestions', 'List suggestions', 'Channel (kind "channel") or highlight (kind "highlight") suggestions from visitors, by status. Email addresses are left out.',
			static function ( $in = null ) {
				$kind = ( $in['kind'] ?? 'channel' ) === 'highlight' ? CN_Highlights::KIND : null;
				$rows = null === $kind ? CN_Suggestions::query( sanitize_key( $in['status'] ?? 'new' ), 500 ) : CN_Suggestions::query( sanitize_key( $in['status'] ?? 'new' ), 500, $kind );
				return array_map( static fn( $r ) => [
					'id'       => (int) $r->id,
					'created'  => $r->created_at,
					'input'    => $r->channel_input,
					'title'    => $r->title ?? '',
					'times'    => (int) $r->times,
					'category' => $r->category ?? '',
					'reason'   => $r->reason,
					'status'   => $r->status,
					'akismet'  => $r->akismet,
				], $rows );
			}, $req( [ 'status' => [ 'type' => 'string', 'enum' => CN_Suggestions::STATUSES, 'default' => 'new' ], 'kind' => [ 'type' => 'string', 'enum' => [ 'channel', 'highlight' ], 'default' => 'channel' ] ], [] ), $ro, $cat );

		$a( 'channel-network/set-suggestion-status', 'Set suggestion status', 'Marks suggestions (by id) with a status, optionally with a note.',
			static fn( $in ) => [ 'updated' => CN_Suggestions::set_status( array_map( 'intval', $in['ids'] ), $in['status'], $in['note'] ?? '' ) ],
			$req( [ 'ids' => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'minItems' => 1 ], 'status' => [ 'type' => 'string', 'enum' => CN_Suggestions::STATUSES ], 'note' => [ 'type' => 'string' ] ], [ 'ids', 'status' ] ), [ 'idempotent' => true ], $cat );

		$a( 'channel-network/list-lineup', 'List the lineup', 'Every channel on the page (name, channelId, url, category); "added" marks ones added in wp-admin rather than in the repo\'s lineup file.',
			static function () {
				$added = array_column( CN_Lineup_Admin::all(), 'channelId' );
				return array_map( static fn( $c ) => [ 'name' => $c['name'] ?? '', 'channelId' => $c['channelId'] ?? '', 'url' => $c['url'] ?? '', 'category' => $c['category'] ?? '', 'added' => in_array( $c['channelId'] ?? '', $added, true ) ], CN_Lineup::channels() );
			}, null, $ro, $cat );

		$a( 'channel-network/add-channel', 'Add a channel', 'Adds a YouTube channel (URL, @handle or channel id) or a Vimeo person or channel (vimeo.com link, or a link to one of its videos) to the lineup in a category.',
			static fn( $in ) => CN_Lineup_Admin::add( (string) $in['channel'], (string) ( $in['category'] ?? '' ) ),
			$req( [ 'channel' => [ 'type' => 'string' ], 'category' => [ 'type' => 'string' ] ], [ 'channel' ] ), [], $cat );

		$a( 'channel-network/remove-channel', 'Remove an added channel', 'Removes a channel that was added in wp-admin (channels in the repo\'s lineup file are changed there).',
			static fn( $in ) => [ 'removed' => (bool) CN_Lineup_Admin::remove( (string) $in['channel'] ) ],
			$req( [ 'channel' => [ 'type' => 'string', 'description' => 'Channel id (UC…, or vimeo:<user> / vimeo:channels/<name>).' ] ], [ 'channel' ] ), [ 'destructive' => true, 'idempotent' => true ], $cat );

		$a( 'channel-network/get-settings', 'Get settings', 'The network settings. The YouTube API key is never returned: api_key_set says whether one is configured.',
			static function () {
				$s = CN_Settings::all();
				$s['api_key_set'] = '' !== CN_Settings::api_key();
				unset( $s['api_key'] );
				$s['intro'] = CN_Page::intro();
				return $s;
			}, null, $ro, $cat );

		$a( 'channel-network/update-settings', 'Update settings', 'Changes some settings: ' . implode( ', ', self::SETTABLE ) . '. Values are validated as in wp-admin; returns the settings after the change.',
			static function ( $in ) {
				$cur = CN_Settings::all();
				$cur['api_key'] = ''; // '' = keep the saved key
				foreach ( self::SETTABLE as $k ) {
					if ( array_key_exists( $k, $in ) ) {
						$cur[ $k ] = $in[ $k ];
					}
				}
				update_option( CN_Settings::OPTION, CN_Settings::sanitize( $cur ) );
				$s = CN_Settings::all();
				$s['api_key_set'] = '' !== CN_Settings::api_key();
				unset( $s['api_key'] );
				$s['intro'] = CN_Page::intro();
				return $s;
			},
			[ 'type' => 'object', 'properties' => [
				'intro'           => [ 'type' => 'string', 'maxLength' => 600, 'description' => 'The paragraph under the hero, above Highlighted (plain text; empty = none). Saved as the wall page\'s own content.' ],
				'support_url'     => [ 'type' => 'string', 'description' => 'Where the "Support" links go (an https address; empty = no support links).' ],
				'hero'            => [ 'type' => 'integer', 'enum' => [ 0, 1 ] ],
				'showcase_kicker' => [ 'type' => 'string', 'maxLength' => 60, 'description' => 'The small label over a Showcase video\'s title in the hero (default "Showcase · Scrim overlays"; empty = no label). A stage\'s own info kicker wins over it.' ],
				'hero_source'     => [ 'type' => 'string', 'enum' => [ 'highlight', 'showcase' ], 'description' => 'highlight = the first highlight (YouTube: panes go below it); showcase = the first Showcase video (a Scrim video: panes on top).' ],
				'credit'          => [ 'type' => 'integer', 'enum' => [ 0, 1 ], 'description' => 'Footer credit "Made with Scrim · A Four Ounces project".' ],
				'hero_captions'   => [ 'type' => 'string', 'enum' => [ 'on', 'viewer', 'off' ] ],
				'hero_cc_guard'   => [ 'type' => 'string', 'enum' => [ 'move', 'allow' ] ],
				'per_channel'     => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 15 ],
				'max_age_days'    => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 60 ],
				'habit_strength'  => [ 'type' => 'integer', 'minimum' => 0, 'maximum' => 30 ],
				'exclude_shorts'  => [ 'type' => 'integer', 'enum' => [ 0, 1 ] ],
				'refresh_minutes' => [ 'type' => 'integer', 'minimum' => 15, 'maximum' => 1440 ],
				'field_guide'     => [ 'type' => 'integer', 'enum' => [ 0, 1 ] ],
				'source'          => [ 'type' => 'string', 'enum' => [ 'auto', 'rss', 'api' ] ],
			], 'additionalProperties' => false, 'minProperties' => 1 ],
			[ 'idempotent' => true ], $cat );
	}
}
