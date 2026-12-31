<?php
/**
 * FILE: class-scrim-cli.php
 * PATH: network/wp-plugin/scrim/includes/class-scrim-cli.php
 *
 * WP-CLI for the Scrim overlay model:
 *   wp scrim demo --video=<id> [--next=<id>]   sample panes + a stage for a video
 *   wp scrim validate                          re-check every saved pane and stage
 *   wp scrim remove-demo                       delete what "demo" made
 *   wp scrim export [--video=<id>] [--file=<path>]   bundle of Scrim videos, panes + stages (Scrim_Sync)
 *   wp scrim import <file> [--dry-run]               apply a bundle (run with --user=<admin>)
 *   wp scrim ability list [--category=<c>] [--format=json]   every Scrim / Channel Network ability
 *   wp scrim ability run <name> [--input=<json>|-]           run one (JSON out); MCP uses this
 *   wp scrim pane|stage list|get <id>|save [<file>|-] [--id=<id>]|delete <id>
 *   wp scrim tour status|reset [--user=<id|login>]   guided tour progress
 * Run anything that changes data with --user=<an administrator>.
 */

defined( 'ABSPATH' ) || exit;

class Scrim_CLI {

	/**
	 * Create sample panes (neon, glass lower third, video, compound with a saved pane) and a stage.
	 *
	 * ## OPTIONS
	 * --video=<id>
	 * : YouTube id of the source video (the hero's).
	 * [--next=<id>]
	 * : YouTube id for the "Up next" video pane. Default: fttOhpURQGg.
	 */
	public function demo( $args, $assoc ) {
		$vid  = (string) $assoc['video'];
		$next = (string) ( $assoc['next'] ?? 'fttOhpURQGg' );

		$neon = $this->save( Scrim_Model::PANE, 'Demo: neon "Deprogramming"', [
			'type' => 'neon', 'aspect' => 4.2, 'props' => [ 'text' => 'DEPROGRAMMING', 'effect' => 'pulse', 'color' => '#4db748' ],
		] );
		$lower = $this->save( Scrim_Model::PANE, 'Demo: lower third', [
			'type' => 'group', 'aspect' => 3.4, 'glass' => true, 'length' => 8, 'loop' => true,
			'children' => [
				[ 'x' => 6, 'y' => 18, 'w' => 1.2, 'h' => 64, 'pane' => [ 'type' => 'shape', 'props' => [ 'shape' => 'rect', 'fill' => '#4db748', 'strokeWidth' => 0 ] ] ],
				[ 'x' => 11, 'y' => 14, 'w' => 84, 'h' => 22, 'pane' => [ 'type' => 'text', 'props' => [ 'text' => 'NOW PLAYING', 'size' => 70, 'weight' => '800', 'color' => '#4db748', 'font' => 'mono' ] ] ],
				[ 'x' => 11, 'y' => 38, 'w' => 84, 'h' => 46, 'pane' => [ 'type' => 'text', 'props' => [ 'text' => 'Overlays that follow the video', 'size' => 42, 'weight' => '800' ] ],
					'anim' => [] ],
			],
			'anim' => [
				[ 't' => 0, 'd' => 0.9, 'prop' => 'x', 'from' => -4, 'to' => 0, 'ease' => 'out' ],
				[ 't' => 6.8, 'd' => 1.2, 'prop' => 'opacity', 'from' => 1, 'to' => 0.55, 'ease' => 'inout' ],
			],
		] );
		$video = $this->save( Scrim_Model::PANE, 'Demo: video pane', [
			'type' => 'video', 'aspect' => 16 / 9, 'glass' => true, 'props' => [ 'provider' => 'youtube', 'id' => $next, 'play' => 'poster' ],
		] );
		$card = $this->save( Scrim_Model::PANE, 'Demo: up next (compound)', [
			'type' => 'group', 'aspect' => 1.45,
			'children' => [
				[ 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 16, 'pane' => [ 'type' => 'neon', 'props' => [ 'text' => 'UP NEXT', 'effect' => 'flicker', 'color' => '#7fd6ff', 'font' => 'mono' ] ] ],
				[ 'x' => 0, 'y' => 22, 'w' => 100, 'h' => 78, 'ref' => $video ],
			],
		] );
		$stage = $this->save( Scrim_Model::STAGE, 'Demo stage: ' . $vid, [
			'video' => [ 'provider' => 'youtube', 'id' => $vid ],
			'cues'  => [
				[ 'pane' => $neon, 'at' => 0, 'dur' => 0, 'x' => 100, 'y' => 0, 'w' => 24, 'anchor' => 'tr', 'enter' => 'fade' ],
				[ 'pane' => $lower, 'at' => 2, 'dur' => 0, 'x' => 0, 'y' => 0, 'w' => 34, 'anchor' => 'tl', 'enter' => 'flip' ],
				[ 'pane' => $card, 'at' => 4, 'dur' => 0, 'x' => 100, 'y' => 18, 'w' => 22, 'anchor' => 'tr', 'enter' => 'slide' ],
			],
		] );
		\WP_CLI::success( sprintf( 'Panes %d, %d, %d, %d and stage %d for %s.', $neon, $lower, $video, $card, $stage, $vid ) );
	}

	/**
	 * Delete every pane and stage whose title starts with "Demo".
	 *
	 * @subcommand remove-demo
	 */
	public function remove_demo() {
		$n = 0;
		foreach ( get_posts( [ 'post_type' => [ Scrim_Model::PANE, Scrim_Model::STAGE ], 'post_status' => 'any', 'posts_per_page' => -1 ] ) as $p ) {
			if ( 0 === strpos( $p->post_title, 'Demo' ) ) {
				wp_delete_post( $p->ID, true );
				++$n;
			}
		}
		\WP_CLI::success( "Deleted $n." );
	}

	/** Re-check every saved document against types.json; reports what would change. */
	public function validate() {
		$bad = 0;
		foreach ( get_posts( [ 'post_type' => [ Scrim_Model::PANE, Scrim_Model::STAGE ], 'post_status' => 'any', 'posts_per_page' => -1 ] ) as $p ) {
			$doc   = Scrim_Model::doc( $p );
			$clean = Scrim_Model::PANE === $p->post_type ? Scrim_Model::sanitize_pane( $doc ) : Scrim_Model::sanitize_stage( $doc );
			if ( wp_json_encode( $clean ) !== wp_json_encode( $doc ) ) {
				++$bad;
				\WP_CLI::warning( sprintf( '%s %d "%s" does not match the schema.', $p->post_type, $p->ID, $p->post_title ) );
			}
		}
		$bad ? \WP_CLI::error( "$bad document(s) need attention." ) : \WP_CLI::success( 'All Scrim documents are valid.' );
	}

	/**
	 * Install the starter panes, or bring back ones you deleted.
	 *
	 * ## OPTIONS
	 *
	 * [--restore]
	 * : Also re-add starter panes deleted earlier. Existing panes are never changed.
	 */
	public function starter( $args, $assoc ) {
		$r = Scrim_Starter::install( ! empty( $assoc['restore'] ) );
		foreach ( $r['created'] as $l ) {
			\WP_CLI::log( 'created ' . $l );
		}
		$miss = Scrim_Starter::missing();
		\WP_CLI::success( count( $r['created'] ) . ' created' . ( $miss ? '; not installed: ' . implode( ', ', $miss ) : '' ) );
	}

	/**
	 * Export panes and stages as a bundle (JSON with permanent uids).
	 *
	 * ## OPTIONS
	 * [--video=<id>]
	 * : Only this YouTube video's stage and the panes it uses.
	 * [--file=<path>]
	 * : Write to wp-content/uploads/scrim/<name>-<key>.json instead of to stdout (the key is random, per site).
	 */
	public function export( $args, $assoc ) {
		$v      = (string) ( $assoc['video'] ?? '' );
		$bundle = Scrim_Sync::export( '' !== $v ? Scrim_Abilities::video_meta_key( $v ) : '' );
		$json   = wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! empty( $assoc['file'] ) ) {
			$out = Scrim_Files::write( $assoc['file'], $json . "\n" ); // only inside uploads/scrim/ (1.33.3)
			if ( '' === $out ) {
				\WP_CLI::error( 'Couldn\'t write the file in the uploads folder.' );
			}
			\WP_CLI::success( sprintf( '%d panes and %d stages written to %s.', count( $bundle['panes'] ), count( $bundle['stages'] ), $out ) );
		} else {
			\WP_CLI::line( $json );
		}
	}

	/**
	 * Import a bundle: creates new documents, updates changed ones (matched by uid), deletes nothing.
	 * Run with --user=<an administrator> so HTML5 panes are allowed.
	 *
	 * ## OPTIONS
	 * <file>
	 * : Bundle file ("-" for stdin).
	 * [--dry-run]
	 * : Report what would change, change nothing.
	 */
	public function import( $args, $assoc ) {
		$raw = '-' === $args[0] ? stream_get_contents( STDIN ) : file_get_contents( $args[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$r   = Scrim_Sync::import( json_decode( (string) $raw, true ), ! empty( $assoc['dry-run'] ) );
		foreach ( [ 'created' => 'new', 'updated' => 'updated', 'unchanged' => 'unchanged', 'skipped' => 'skipped' ] as $k => $h ) {
			foreach ( $r[ $k ] as $line ) {
				\WP_CLI::line( str_pad( $h, 10 ) . $line );
			}
		}
		$sum = sprintf( '%d new, %d updated, %d unchanged, %d skipped%s.', count( $r['created'] ), count( $r['updated'] ), count( $r['unchanged'] ), count( $r['skipped'] ), empty( $assoc['dry-run'] ) ? '' : ' (dry run: nothing changed)' );
		$r['skipped'] ? \WP_CLI::warning( $sum ) : \WP_CLI::success( $sum );
	}

	/**
	 * List or run abilities (the same operations REST and MCP use).
	 *
	 * ## OPTIONS
	 * <action>
	 * : list or run
	 * [<name>]
	 * : Ability name for run, e.g. scrim/list-panes.
	 * [--input=<json>]
	 * : Input as JSON; "-" reads it from stdin.
	 * [--category=<slug>]
	 * : For list: an ability category (default: scrim plus any a host plugin adds).
	 * [--format=<format>]
	 * : For list: table (default) or json (with descriptions and input schemas).
	 */
	public function ability( $args, $assoc ) {
		$action = $args[0] ?? 'list';
		if ( 'list' === $action ) {
			$cats = isset( $assoc['category'] ) ? [ $assoc['category'] ] : (array) apply_filters( 'scrim_cli_categories', [ 'scrim' ] );
			$rows = [];
			foreach ( wp_get_abilities() as $ab ) {
				if ( ! in_array( $ab->get_category(), $cats, true ) ) {
					continue;
				}
				$ann    = $ab->get_meta()['annotations'] ?? [];
				$rows[] = [
					'name'         => $ab->get_name(),
					'label'        => $ab->get_label(),
					'category'     => $ab->get_category(),
					'readonly'     => ! empty( $ann['readonly'] ),
					'destructive'  => ! empty( $ann['destructive'] ),
					'idempotent'   => ! empty( $ann['idempotent'] ),
					'description'  => $ab->get_description(),
					'input_schema' => $ab->get_input_schema() ?: null,
				];
			}
			if ( 'json' === ( $assoc['format'] ?? 'table' ) ) {
				\WP_CLI::line( wp_json_encode( $rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
				return;
			}
			\WP_CLI\Utils\format_items( 'table', array_map( static fn( $r ) => [ 'name' => $r['name'], 'label' => $r['label'], 'access' => $r['readonly'] ? 'read' : ( $r['destructive'] ? 'delete' : 'write' ) ], $rows ), [ 'name', 'label', 'access' ] );
			return;
		}
		if ( 'run' !== $action || empty( $args[1] ) ) {
			\WP_CLI::error( 'Use: wp scrim ability list | run <name> [--input=<json>|-]' );
		}
		$ab = wp_get_ability( $args[1] );
		if ( ! $ab ) {
			\WP_CLI::error( 'No ability named ' . $args[1] . '. See: wp scrim ability list' );
		}
		$raw   = $assoc['input'] ?? null;
		$raw   = '-' === $raw ? stream_get_contents( STDIN ) : $raw;
		$input = null;
		if ( null !== $raw && '' !== trim( $raw ) ) {
			$input = json_decode( $raw, true );
			if ( null === $input && 'null' !== trim( $raw ) ) {
				\WP_CLI::error( 'Input is not valid JSON.' );
			}
		}
		if ( null === $input && $ab->get_input_schema() ) {
			$input = []; // abilities with optional fields take an empty object
		}
		$out = $ab->execute( $input );
		if ( is_wp_error( $out ) ) {
			\WP_CLI::error( $out->get_error_code() . ': ' . $out->get_error_message() );
		}
		\WP_CLI::line( wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Panes: list | get <id> | save [<file>|-] [--id=<id>] [--title=<t>] | delete <id>
	 *
	 * ## OPTIONS
	 * <action>
	 * : list, get, save or delete
	 * [<arg>]
	 * : Id (get, delete) or document file (save; "-" = stdin).
	 * [--id=<id>]
	 * : For save: update this pane instead of creating one.
	 * [--title=<title>]
	 * : For save.
	 */
	public function pane( $args, $assoc ) {
		$this->crud( 'pane', $args, $assoc );
	}

	/**
	 * Stages: list | get <id> | save [<file>|-] [--id=<id>] [--title=<t>] | delete <id>
	 *
	 * ## OPTIONS
	 * <action>
	 * : list, get, save or delete
	 * [<arg>]
	 * : Id (get, delete) or document file (save; "-" = stdin).
	 * [--id=<id>]
	 * : For save: update this stage instead of creating one.
	 * [--title=<title>]
	 * : For save.
	 */
	public function stage( $args, $assoc ) {
		$this->crud( 'stage', $args, $assoc );
	}

	/**
	 * Scrim videos (1.18.0): files the site plays in its own player, so panes may sit on top.
	 * list | get <id> | save [<file>|-] [--id=<id>] [--title=<t>] | delete <id> | add
	 *
	 * ## OPTIONS
	 * <action>
	 * : list, get, save, delete or add
	 * [<arg>]
	 * : Id (get, delete) or document file (save; "-" = stdin).
	 * [--id=<id>]
	 * : For save: update this video instead of creating one.
	 * [--title=<title>]
	 * : For save and add.
	 * [--media=<id>]
	 * : For add: a video in the Media Library (attachment id).
	 * [--poster-media=<id>]
	 * : For add: a poster image in the Media Library.
	 * [--src=<url>]
	 * : For add: or an https video file elsewhere (.mp4, .webm or .m3u8).
	 * [--poster=<url>]
	 * : For add.
	 * [--license=<license>]
	 * : For add: own, public-domain, cc0, cc-by, cc-by-sa, pexels or other.
	 * [--credit=<text>]
	 * : For add: the credit line shown with the video.
	 * [--credit-url=<url>]
	 * : For add.
	 * [--source-url=<url>]
	 * : For add: where the file came from.
	 * [--silent]
	 * : For add: the file has no sound track (its Watch button says Watch).
	 *
	 * ## EXAMPLES
	 *     wp scrim video add --src=https://example.org/clip.mp4 --title="Launch" --license=public-domain --credit="NASA" --user=admin
	 */
	public function video( $args, $assoc ) {
		if ( 'add' === ( $args[0] ?? '' ) ) {
			$doc = [];
			foreach ( [ 'media' => 'media', 'poster-media' => 'posterMedia', 'src' => 'src', 'poster' => 'poster', 'title' => 'title', 'license' => 'license', 'credit' => 'credit', 'credit-url' => 'creditUrl', 'source-url' => 'sourceUrl' ] as $flag => $key ) {
				if ( isset( $assoc[ $flag ] ) ) {
					$doc[ $key ] = $assoc[ $flag ];
				}
			}
			if ( ! empty( $assoc['silent'] ) ) {
				$doc['silent'] = true;
			}
			$r = wp_get_ability( 'scrim/save-video' )->execute( [ 'doc' => $doc ] + ( isset( $assoc['title'] ) ? [ 'title' => $assoc['title'] ] : [] ) );
			if ( is_wp_error( $r ) ) {
				\WP_CLI::error( $r->get_error_message() );
			}
			\WP_CLI::success( sprintf( 'Added Scrim video %d "%s" (uid %s).', $r['id'], $r['title'], $r['uid'] ) );
			return;
		}
		$this->crud( 'video', $args, $assoc );
	}

	private function crud( $kind, $args, $assoc ) {
		$action = $args[0] ?? 'list';
		$run    = function ( $name, $input = null ) {
			$out = wp_get_ability( $name )->execute( $input );
			if ( is_wp_error( $out ) ) {
				\WP_CLI::error( $out->get_error_message() );
			}
			return $out;
		};
		switch ( $action ) {
			case 'list':
				$rows = $run( "scrim/list-{$kind}s" );
				\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, [ 'pane' => [ 'id', 'title', 'status', 'type', 'aspect', 'uid' ], 'stage' => [ 'id', 'title', 'status', 'cues', 'uid' ], 'video' => [ 'id', 'title', 'status', 'license', 'uid' ] ][ $kind ] );
				return;
			case 'get':
				\WP_CLI::line( wp_json_encode( $run( "scrim/get-$kind", [ 'id' => (int) ( $args[1] ?? 0 ) ] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
				return;
			case 'save':
				$src = $args[1] ?? '-';
				$doc = json_decode( '-' === $src ? stream_get_contents( STDIN ) : (string) file_get_contents( $src ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( ! is_array( $doc ) ) {
					\WP_CLI::error( 'The document is not valid JSON.' );
				}
				$in = [ 'doc' => $doc ] + ( isset( $assoc['id'] ) ? [ 'id' => (int) $assoc['id'] ] : [] ) + ( isset( $assoc['title'] ) ? [ 'title' => $assoc['title'] ] : [] );
				$r  = $run( "scrim/save-$kind", $in );
				\WP_CLI::success( sprintf( 'Saved %s %d "%s".', $kind, $r['id'], $r['title'] ) );
				return;
			case 'delete':
				$run( "scrim/delete-$kind", [ 'id' => (int) ( $args[1] ?? 0 ) ] );
				\WP_CLI::success( "Trashed $kind " . (int) $args[1] . '.' );
				return;
		}
		\WP_CLI::error( "Unknown action $action." );
	}

	private function save( $type, $title, array $doc ) {
		$clean = Scrim_Model::PANE === $type ? Scrim_Model::sanitize_pane( $doc ) : Scrim_Model::sanitize_stage( $doc );
		if ( ! $clean ) {
			\WP_CLI::error( "Invalid document: $title" );
		}
		$id = wp_insert_post( [
			'post_type'    => $type,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => wp_slash( wp_json_encode( $clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ),
		], true );
		if ( is_wp_error( $id ) ) {
			\WP_CLI::error( $id->get_error_message() );
		}
		if ( Scrim_Model::STAGE === $type ) {
			Scrim_Model::index_stage( $id, get_post( $id ) );
		}
		return (int) $id;
	}

	/**
	 * Guided tour progress: status | reset.
	 *
	 * ## OPTIONS
	 * <action>
	 * : status or reset
	 * [--user=<user>]
	 * : Whose tour (id or login). Defaults to the --user WP-CLI runs as.
	 */
	public function tour( $args, $assoc ) {
		$who = $assoc['user'] ?? '';
		$u   = '' === $who ? get_current_user_id() : ( is_numeric( $who ) ? (int) $who : (int) ( get_user_by( 'login', $who ) ? get_user_by( 'login', $who )->ID : 0 ) );
		if ( ! $u ) {
			\WP_CLI::error( 'Which user? Pass --user=<id|login>.' );
		}
		if ( 'reset' === ( $args[0] ?? '' ) ) {
			Scrim_Tour::reset( $u );
			\WP_CLI::success( sprintf( 'Guided tour reset for user %d: the first-run offer shows again.', $u ) );
			return;
		}
		$st = Scrim_Tour::state( $u );
		\WP_CLI::line( wp_json_encode( $st + [ 'user' => $u, 'steps' => array_column( Scrim_Tour::steps(), 'id' ) ], JSON_PRETTY_PRINT ) );
	}

}

\WP_CLI::add_command( 'scrim', 'Scrim_CLI' );
