<?php
/**
 * FILE: class-scrim-abilities.php
 * PATH: network/wp-plugin/channel-network/scrim/class-scrim-abilities.php
 *
 * Scrim operations as WordPress abilities (core Abilities API, WP 6.9+). Keith,
 * 2026-12-10: "Let's mcp and cli enable the platform wherever possible."
 *
 * One registry, three ways in: the REST API (wp-abilities/v1), WP-CLI
 * (wp scrim ability list|run, and the friendlier wp scrim pane|stage commands), and MCP
 * (network/mcp/scrim-mcp.mjs runs abilities through WP-CLI on the local or live site).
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
	public static function add( $name, $label, $desc, $exec, array $input = null, array $ann = [], $category = 'scrim' ) {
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

	public static function req( array $schema, array $required ) {
		return [ 'type' => 'object', 'properties' => $schema, 'required' => $required, 'additionalProperties' => false ];
	}

	public static function register() {
		$ro  = [ 'readonly' => true, 'idempotent' => true ];
		$id  = [ 'type' => 'integer', 'minimum' => 1, 'description' => 'Post id.' ];
		$doc = [ 'type' => 'object', 'description' => 'The document (see scrim/MODEL.md and scrim-pane-types).', 'additionalProperties' => true ];
		$st  = [ 'type' => 'string', 'enum' => [ 'publish', 'draft' ], 'description' => 'publish = used on the site; draft = saved but not used.' ];
		$vid = [ 'type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{6,20}$', 'description' => 'YouTube video id.' ];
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

		self::add( 'scrim/get-stage', 'Get a stage', 'One stage by id, or the published stage for a YouTube video id.',
			static function ( $in ) {
				if ( ! empty( $in['id'] ) ) {
					return self::get( Scrim_Model::STAGE, (int) $in['id'] );
				}
				$q = get_posts( [ 'post_type' => Scrim_Model::STAGE, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_scrim_video', 'meta_value' => 'youtube:' . ( $in['video'] ?? '' ) ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
				return $q ? self::get( Scrim_Model::STAGE, (int) $q[0] ) : new WP_Error( 'scrim_none', 'No published stage for that video.' );
			}, self::req( [ 'id' => $id, 'video' => $vid ], [] ), $ro );

		self::add( 'scrim/save-stage', 'Create or update a stage', 'Saves a stage: {"video": {"provider": "youtube", "id": ...}, "cues": [...]}. A cue\'s "pane" is a saved pane id or an inline pane. One published stage per video is used on the page (the most recently changed).',
			static fn( $in ) => self::save( Scrim_Model::STAGE, $in ), $save );

		self::add( 'scrim/delete-stage', 'Delete a stage', 'Moves a stage to the trash; its video shows no cues.',
			static fn( $in ) => self::delete( Scrim_Model::STAGE, (int) $in['id'] ), $by_id, [ 'destructive' => true, 'idempotent' => true ] );

		self::add( 'scrim/export', 'Export a bundle', 'Panes and stages as a bundle with permanent uids, for importing on another site. With "video", only that video\'s stage and the panes it uses.',
			static fn( $in = null ) => Scrim_Sync::export( ! empty( $in['video'] ) ? 'youtube:' . $in['video'] : '' ), self::req( [ 'video' => $vid ], [] ), $ro );

		self::add( 'scrim/import', 'Import a bundle', 'Applies a bundle from scrim/export: creates new documents, updates changed ones (matched by uid), deletes nothing. Use dry_run first to see what would change.',
			static fn( $in ) => Scrim_Sync::import( $in['bundle'] ?? null, ! empty( $in['dry_run'] ) ), self::req( [ 'bundle' => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'A bundle from scrim/export.' ], 'dry_run' => [ 'type' => 'boolean', 'default' => false ] ], [ 'bundle' ] ), [ 'idempotent' => true ] );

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
		$doc = Scrim_Model::PANE === $type ? Scrim_Model::sanitize_pane( $in['doc'] ?? null ) : Scrim_Model::sanitize_stage( $in['doc'] ?? null );
		if ( ! $doc ) {
			return new WP_Error( 'scrim_invalid', 'Not a valid ' . ( Scrim_Model::PANE === $type ? 'pane (check "type" against scrim/pane-types)' : 'stage (needs "video" and "cues")' ) . '.' );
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
			$post += [ 'post_status' => 'publish', 'post_title' => Scrim_Model::PANE === $type ? ( $doc['name'] ?? ucfirst( $doc['type'] ) . ' pane' ) : 'Stage: ' . ( $doc['video']['id'] ?? '' ) ];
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
