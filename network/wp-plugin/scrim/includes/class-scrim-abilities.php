<?php
/**
 * FILE: class-scrim-abilities.php
 * PATH: network/wp-plugin/scrim/includes/class-scrim-abilities.php
 *
 * Scrim operations as WordPress abilities (core Abilities API, WP 6.9+), so the platform
 * can be driven from MCP and WP-CLI wherever possible.
 *
 * One registry, three ways in: the REST API (wp-abilities/v1), WP-CLI
 * (wp scrim ability list|run, and the friendlier wp scrim pane|stage commands), and MCP
 * (network/agent, the scrim CLI and MCP server, runs abilities through WP-CLI on the local or live site).
 * Every ability needs manage_options; documents are validated by Scrim_Model on save.
 */

defined( 'ABSPATH' ) || exit;

class Scrim_Abilities {

	public static function init() {
		add_action( 'wp_abilities_api_categories_init', [ __CLASS__, 'categories' ] );
		add_action( 'wp_abilities_api_init', [ __CLASS__, 'register' ] );
	}

	public static function categories() {
		wp_register_ability_category( 'scrim', [
			'label'       => 'Scrim overlays',
			'description' => 'Panes (overlays), stages (cue lists for a video), and moving them between sites.',
		] );
	}

	public static function can() {
		return current_user_can( 'manage_options' );
	}

	/** Shorthand for registering one ability. */
	public static function add( $name, $label, $desc, $exec, ?array $input = null, array $ann = [], $category = 'scrim' ) {
		$args = [
			'label'               => $label,
			'description'         => $desc,
			'category'            => $category,
			'execute_callback'    => $exec,
			'permission_callback' => [ __CLASS__, 'can' ],
			'meta'                => [
				'public'      => true,
				'annotations' => $ann + [ 'readonly' => false, 'destructive' => false, 'idempotent' => false ],
			],
		];
		if ( null !== $input ) {
			$args['input_schema'] = $input;
		}
		return wp_register_ability( $name, $args );
	}

	/** A video key ("abc…" YouTube, a Scrim uid, or "vimeo:ID", 1.29.0) as the stage index stores it: "provider:id". */
	public static function video_meta_key( $key ) {
		$k = Scrim_Providers::split( $key );
		return $k ? $k[0] . ':' . $k[1] : 'youtube:' . $key;
	}

	public static function req( array $schema, array $required ) {
		return [ 'type' => 'object', 'properties' => $schema, 'required' => $required, 'additionalProperties' => false ];
	}

	public static function register() {
		$ro  = [ 'readonly' => true, 'idempotent' => true ];
		$id  = [ 'type' => 'integer', 'minimum' => 1, 'description' => 'Post id.' ];
		$doc = [ 'type' => 'object', 'description' => 'The document (see scrim/MODEL.md and scrim-pane-types).', 'additionalProperties' => true ];
		$st  = [ 'type' => 'string', 'enum' => [ 'publish', 'draft' ], 'description' => 'publish = used on the site; draft = saved but not used.' ];
		$vid = [ 'type' => 'string', 'pattern' => '^([a-z]+:)?[A-Za-z0-9_-]{3,40}$', 'description' => 'YouTube video id, a Scrim video uid, or vimeo:ID.' ];
		$by_id   = self::req( [ 'id' => $id ], [ 'id' ] );
		$save    = self::req( [ 'id' => $id, 'title' => [ 'type' => 'string' ], 'status' => $st, 'doc' => $doc ], [ 'doc' ] );

		self::add( 'scrim/pane-types', 'Pane types and fields', 'The schema every pane and cue is checked against: types (text, image, shape, neon, video, html, group), their fields with kinds, ranges and defaults, cue fields and animatable properties. Read this before writing a pane or stage.',
			static fn() => Scrim_Model::types(), null, $ro );

		self::add( 'scrim/list-panes', 'List panes', 'Every saved pane: id, uid, title, status, type, aspect.',
			static fn() => array_map( static function ( $p ) {
				$d = Scrim_Model::doc( $p ) ?: [];
				return [ 'id' => $p->ID, 'uid' => Scrim_Sync::ensure_uid( $p->ID ), 'title' => $p->post_title, 'status' => $p->post_status, 'type' => $d['type'] ?? '', 'aspect' => $d['aspect'] ?? null ];
			}, get_posts( [ 'post_type' => Scrim_Model::PANE, 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] ) ), null, $ro );

		self::add( 'scrim/get-pane', 'Get a pane', 'One pane with its full document.',
			static fn( $in ) => self::get( Scrim_Model::PANE, (int) $in['id'] ), $by_id, $ro );

		self::add( 'scrim/save-pane', 'Create or update a pane', 'Saves a pane document. Without id it creates one. The document is validated: unknown fields are dropped and values clamped; the saved (cleaned) document is returned. Reference other saved panes inside a group with {"ref": <pane id>}.',
			static fn( $in ) => self::save( Scrim_Model::PANE, $in ), $save );

		self::add( 'scrim/delete-pane', 'Delete a pane', 'Moves a pane to the trash. Stages and groups that use it stop showing it.',
			static fn( $in ) => self::delete( Scrim_Model::PANE, (int) $in['id'] ), $by_id, [ 'destructive' => true, 'idempotent' => true ] );

		self::add( 'scrim/list-stages', 'List stages', 'Every saved stage (the cue list for one source video): id, uid, title, status, video, number of cues.',
			static fn() => array_map( static function ( $p ) {
				$d = Scrim_Model::doc( $p ) ?: [];
				return [ 'id' => $p->ID, 'uid' => Scrim_Sync::ensure_uid( $p->ID ), 'title' => $p->post_title, 'status' => $p->post_status, 'video' => $d['video'] ?? null, 'cues' => count( $d['cues'] ?? [] ) ];
			}, get_posts( [ 'post_type' => Scrim_Model::STAGE, 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] ) ), null, $ro );

		self::add( 'scrim/get-stage', 'Get a stage', 'One stage by id, or the published stage for a video (a YouTube id, or a Scrim video uid).',
			static function ( $in ) {
				if ( ! empty( $in['id'] ) ) {
					return self::get( Scrim_Model::STAGE, (int) $in['id'] );
				}
				$q = get_posts( [ 'post_type' => Scrim_Model::STAGE, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_scrim_video', 'meta_value' => self::video_meta_key( (string) ( $in['video'] ?? '' ) ) ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
				return $q ? self::get( Scrim_Model::STAGE, (int) $q[0] ) : new WP_Error( 'scrim_none', 'No published stage for that video.' );
			}, self::req( [ 'id' => $id, 'video' => $vid ], [] ), $ro );

		self::add( 'scrim/save-stage', 'Create or update a stage', 'Saves a stage: {"video": {"provider": "youtube"|"vimeo"|"file", "id": ...}, "cues": [...]}. provider "file" = a Scrim video (its uid): panes play on top. provider "youtube" or "vimeo" (its numeric id): panes always play around the video, never on it (both forbid overlays). A cue\'s "pane" is a saved pane id or an inline pane. One published stage per video is used on the page (the most recently changed).',
			static fn( $in ) => self::save( Scrim_Model::STAGE, $in ), $save );

		self::add( 'scrim/delete-stage', 'Delete a stage', 'Moves a stage to the trash; its video shows no cues.',
			static fn( $in ) => self::delete( Scrim_Model::STAGE, (int) $in['id'] ), $by_id, [ 'destructive' => true, 'idempotent' => true ] );

		self::add( 'scrim/list-videos', 'List Scrim videos', 'Every Scrim video: a video file the site plays in its own player, so panes may sit on top of it (YouTube, Vimeo and Rumble forbid anything on top of their players; their stages are framed). id, uid (a stage\'s video id for provider "file"), title, status, src, license, credit.',
			static fn() => array_map( static function ( $p ) {
				$d = Scrim_Model::doc( $p ) ?: [];
				return [ 'id' => $p->ID, 'uid' => Scrim_Sync::ensure_uid( $p->ID ), 'title' => $p->post_title, 'status' => $p->post_status, 'src' => $d['src'] ?? '', 'license' => $d['license'] ?? '', 'credit' => $d['credit'] ?? '' ];
			}, get_posts( [ 'post_type' => Scrim_Model::SOURCE, 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] ) ), null, $ro );

		self::add( 'scrim/get-video', 'Get a Scrim video', 'One Scrim video with its document.',
			static fn( $in ) => self::get( Scrim_Model::SOURCE, (int) $in['id'] ), $by_id, $ro );

		self::add( 'scrim/save-video', 'Create or update a Scrim video', 'Saves a Scrim video: {"media": <Media Library video attachment id> or "src": "https://…mp4|webm|m3u8", "posterMedia" (attachment id) or "poster" (https), "title", "description", "license": own|public-domain|cc0|cc-by|cc-by-sa|pexels|other, "credit", "creditUrl", "sourceUrl"}. Only add video the site may show with overlays: its own, public domain (e.g. NASA, credit the source), Pexels, or Creative Commons with the credit filled in. To put panes on it, save a stage with {"video": {"provider": "file", "id": <its uid>}}.',
			static fn( $in ) => self::save( Scrim_Model::SOURCE, $in ), $save );

		self::add( 'scrim/delete-video', 'Delete a Scrim video', 'Moves a Scrim video to the trash. Its stage and Showcase card stop showing.',
			static fn( $in ) => self::delete( Scrim_Model::SOURCE, (int) $in['id'] ), $by_id, [ 'destructive' => true, 'idempotent' => true ] );

		self::add( 'scrim/export', 'Export a bundle', 'Scrim videos, panes and stages as a bundle with permanent uids, for importing on another site. With "video" (a YouTube id, or a Scrim video\'s uid), only that video\'s stage, the panes it uses and, for a Scrim video, the video itself (as its file URL; on import, a Scrim video already on the site is kept as it is).',
			static fn( $in = null ) => Scrim_Sync::export( ! empty( $in['video'] ) ? self::video_meta_key( (string) $in['video'] ) : '' ), self::req( [ 'video' => $vid ], [] ), $ro );

		self::add( 'scrim/import', 'Import a bundle', 'Applies a bundle from scrim/export: creates new documents, updates changed ones (matched by uid), deletes nothing. Use dry_run first to see what would change.',
			static fn( $in ) => Scrim_Sync::import( $in['bundle'] ?? null, ! empty( $in['dry_run'] ) ), self::req( [ 'bundle' => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'A bundle from scrim/export.' ], 'dry_run' => [ 'type' => 'boolean', 'default' => false ] ], [ 'bundle' ] ), [ 'idempotent' => true ] );

		// Guided tour: one user's progress, and starting it over.
		$tuser = [ 'type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'User id (0 = you).' ];
		self::add( 'scrim/tour-status', 'Guided tour progress', 'Where a user is in the guided tour: status (new, running, paused, done or dismissed), the current step, and every step id and title.',
			static function ( $in = null ) {
				$u = (int) ( $in['user'] ?? 0 );
				return Scrim_Tour::state( $u ) + [ 'steps' => array_map( static fn( $s ) => [ 'id' => $s['id'], 'title' => $s['title'] ], Scrim_Tour::steps() ) ];
			}, self::req( [ 'user' => $tuser ], [] ), $ro );
		self::add( 'scrim/tour-reset', 'Start the guided tour over', 'Resets a user\'s guided tour to new: the first-run offer shows again in wp-admin.',
			static fn( $in = null ) => Scrim_Tour::reset( (int) ( $in['user'] ?? 0 ) ), self::req( [ 'user' => $tuser ], [] ), [ 'idempotent' => true ] );

		self::add( 'scrim/install-starter', 'Install the starter panes', 'Adds the starter pane set (lower third, source, fact check, quote, key number, chapter, context, live, neon headline, topic tag, call to action). Existing panes are never changed; with restore, starter panes deleted earlier come back. Returns what was created.',
			static fn( $in = null ) => Scrim_Starter::install( ! empty( $in['restore'] ) ), self::req( [ 'restore' => [ 'type' => 'boolean', 'default' => false ] ], [] ), [ 'idempotent' => true ] );

		self::add( 'scrim/validate', 'Validate documents', 'Re-checks every saved pane and stage against the schema; lists any that would change.',
			static function () {
				$out = [];
				foreach ( get_posts( [ 'post_type' => [ Scrim_Model::PANE, Scrim_Model::STAGE ], 'post_status' => 'any', 'posts_per_page' => -1 ] ) as $p ) {
					$d = Scrim_Model::doc( $p );
					$c = Scrim_Model::PANE === $p->post_type ? Scrim_Model::sanitize_pane( $d ) : Scrim_Model::sanitize_stage( $d );
					if ( wp_json_encode( $c ) !== wp_json_encode( $d ) ) {
						$out[] = [ 'id' => $p->ID, 'type' => $p->post_type, 'title' => $p->post_title ];
					}
				}
				return [ 'invalid' => $out ];
			}, null, $ro );

	}

	private static function get( $type, $id ) {
		$p = get_post( $id );
		if ( ! $p || $type !== $p->post_type || 'trash' === $p->post_status ) {
			return new WP_Error( 'scrim_not_found', 'Not found.' );
		}
		return [ 'id' => $p->ID, 'uid' => Scrim_Sync::ensure_uid( $p->ID ), 'title' => $p->post_title, 'status' => $p->post_status, 'modified' => $p->post_modified_gmt, 'doc' => Scrim_Model::doc( $p ) ];
	}

	private static function save( $type, $in ) {
		$doc = Scrim_Model::sanitize_any( $type, $in['doc'] ?? null );
		if ( ! $doc ) {
			return new WP_Error( 'scrim_invalid', 'Not a valid ' . [ Scrim_Model::PANE => 'pane (check "type" against scrim/pane-types)', Scrim_Model::STAGE => 'stage (needs "video" and "cues")', Scrim_Model::SOURCE => 'Scrim video (needs a Media Library video "media" or an https "src")' ][ $type ] . '.' );
		}
		$id = (int) ( $in['id'] ?? 0 );
		if ( $id ) {
			$p = get_post( $id );
			if ( ! $p || $type !== $p->post_type ) {
				return new WP_Error( 'scrim_not_found', 'Not found.' );
			}
		}
		$post = [
			'post_type'    => $type,
			'post_content' => wp_slash( wp_json_encode( $doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ),
		];
		if ( isset( $in['title'] ) ) {
			$post['post_title'] = sanitize_text_field( $in['title'] );
		}
		if ( isset( $in['status'] ) ) {
			$post['post_status'] = $in['status'];
		}
		if ( $id ) {
			$post['ID'] = $id;
			$r          = wp_update_post( $post, true );
		} else {
			$title = [ Scrim_Model::PANE => ( $doc['name'] ?? ucfirst( (string) ( $doc['type'] ?? '' ) ) . ' pane' ), Scrim_Model::STAGE => 'Stage: ' . ( $doc['video']['id'] ?? '' ), Scrim_Model::SOURCE => ( '' !== ( $doc['title'] ?? '' ) ? $doc['title'] : 'Scrim video' ) ][ $type ];
			$post += [ 'post_status' => 'publish', 'post_title' => $title ];
			$r     = wp_insert_post( $post, true );
		}
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( Scrim_Model::STAGE === $type ) {
			Scrim_Model::index_stage( $r, get_post( $r ) );
		}
		return self::get( $type, (int) $r );
	}

	private static function delete( $type, $id ) {
		$p = get_post( $id );
		if ( ! $p || $type !== $p->post_type ) {
			return new WP_Error( 'scrim_not_found', 'Not found.' );
		}
		wp_trash_post( $id );
		return [ 'id' => $id, 'trashed' => true ];
	}
}
