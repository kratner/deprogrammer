<?php
/**
 * FILE: class-scrim-model.php
 * PATH: network/wp-plugin/scrim/includes/class-scrim-model.php
 *
 * Scrim overlay model: saved panes (scrim_pane) and per-video cue
 * lists (scrim_stage) as JSON documents, validated against types.json; reference
 * resolution for the page; a JSON editor in wp-admin until Scrim Studio. See MODEL.md.
 *
 * Self-contained so Scrim can become its own plugin: it knows nothing about the
 * Channel Network. Hosts pass the YouTube API key through the 'scrim_youtube_api_key'
 * filter and put the admin screens under their menu with 'scrim_admin_parent'.
 */

defined( 'ABSPATH' ) || exit;

class Scrim_Model {

	const PANE      = 'scrim_pane';
	const STAGE     = 'scrim_stage';
	const SOURCE    = 'scrim_source'; // a Scrim video: a file the site may put panes on top of (1.18.0)
	const MAX_DEPTH = 6;
	const MAX_NODES = 60;
	const LAYOUTS   = [ 'phone', 'tablet', 'wide' ]; // desktop is the cue's own x/y/w

	private static $types = null;

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register' ] );
		add_filter( 'wp_insert_post_data', [ __CLASS__, 'on_save' ], 10, 2 );
		add_action( 'save_post_' . self::STAGE, [ __CLASS__, 'index_stage' ], 10, 2 );
		add_action( 'edit_form_after_title', [ __CLASS__, 'editor' ] );
		add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	/**
	 * Public read of one live stage, ready to play (1.14.0): the video player opens any
	 * card's video with its scrim (scrims play on the hero and in the video player).
	 * Only published stages with published panes; 404 when the video has none.
	 */
	public static function routes() {
		register_rest_route( 'scrim/v1', '/stage', [
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => [
				'id'       => [ 'type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{6,40}$', 'required' => true ],
				'provider' => [ 'type' => 'string', 'enum' => array_keys( Scrim_Providers::all() ), 'default' => 'youtube' ],
			],
			'callback'            => static function ( $r ) {
				$doc = self::stage_for( (string) $r['provider'], (string) $r['id'] );
				$doc = $doc ? self::prepare_stage( $doc ) : null;
				if ( ! $doc || ! $doc['cues'] ) {
					return new WP_Error( 'scrim_no_stage', 'No scrim for this video.', [ 'status' => 404 ] );
				}
				unset( $doc['info'] ); // the hero's card; the player has its own title bar
				$res = rest_ensure_response( $doc );
				$res->header( 'Cache-Control', 'public, max-age=300' );
				return $res;
			},
		] );
		// One published Scrim video (1.18.0): the file, poster and credit the player needs.
		register_rest_route( 'scrim/v1', '/source', [
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => [ 'id' => [ 'type' => 'string', 'pattern' => '^[0-9a-f-]{36}$', 'required' => true ] ],
			'callback'            => static function ( $r ) {
				$src = self::source( (string) $r['id'] );
				if ( ! $src ) {
					return new WP_Error( 'scrim_no_source', 'No such video.', [ 'status' => 404 ] );
				}
				$res = rest_ensure_response( $src );
				$res->header( 'Cache-Control', 'public, max-age=300' );
				return $res;
			},
		] );
	}

	/**
	 * Providers whose videos may have panes on top (1.18.0). YouTube's Required Minimum
	 * Functionality forbids "overlays, frames, or other visual elements in front of any part
	 * of a YouTube embedded player", and Vimeo's API terms (§3.4 Player Integrity) and
	 * Rumble's player license say the same of theirs, so those videos are framed: their
	 * panes go around the video, never on it, so as not to risk violating
	 * YouTube's terms. Only video the site plays in its own player qualifies.
	 */
	public static function overlays_ok( $provider ) {
		return in_array( (string) $provider, (array) apply_filters( 'scrim_overlay_providers', [ 'file' ] ), true );
	}

	/** A published Scrim video by uid, as the player needs it, or null. */
	public static function source( $uid, $any_status = false ) {
		$q = get_posts( [
			'post_type'      => self::SOURCE,
			'post_status'    => $any_status ? [ 'publish', 'draft', 'private' ] : 'publish',
			'posts_per_page' => 1,
			'meta_key'       => '_scrim_uid', // phpcs:ignore WordPress.DB.SlowDBQuery -- one indexed lookup.
			'meta_value'     => (string) $uid, // phpcs:ignore WordPress.DB.SlowDBQuery
		] );
		$d = $q ? self::doc( $q[0] ) : null;
		if ( ! $d ) {
			return null;
		}
		// Media Library files resolve here, so the URL follows the site (http locally, https live).
		$media = (int) ( $d['media'] ?? 0 ) ? wp_get_attachment_url( (int) $d['media'] ) : '';
		if ( $media ) {
			$d['src'] = $media;
		}
		$poster = (int) ( $d['posterMedia'] ?? 0 ) ? wp_get_attachment_image_url( (int) $d['posterMedia'], 'large' ) : '';
		if ( $poster ) {
			$d['poster'] = $poster;
		}
		if ( '' === ( $d['src'] ?? '' ) ) {
			return null;
		}
		$d['id']    = (string) $uid;
		$d['title'] = '' !== ( $d['title'] ?? '' ) ? $d['title'] : $q[0]->post_title;
		return $d;
	}

	/** Every published Scrim video. @return array[] */
	public static function sources() {
		$out = [];
		foreach ( get_posts( [ 'post_type' => self::SOURCE, 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'ID', 'order' => 'ASC' ] ) as $p ) {
			$uid = (string) get_post_meta( $p->ID, '_scrim_uid', true );
			$s   = '' !== $uid ? self::source( $uid ) : null;
			if ( $s ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/** Video ids that have a published stage, for one provider. @return string[] */
	public static function live_videos( $provider = 'youtube' ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_scrim_video' AND p.post_type = %s AND p.post_status = 'publish' AND m.meta_value LIKE %s",
			self::STAGE,
			$wpdb->esc_like( $provider . ':' ) . '%'
		) );
		return array_values( array_filter( array_map( static fn( $v ) => substr( (string) $v, strlen( $provider ) + 1 ), (array) $rows ) ) );
	}

	public static function register() {
		$common = [
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => false, // 1.17.0: Scrim Studio is where panes and stages are made; no menu items of their own
			'supports'     => [ 'title', 'revisions' ],
			'capability_type' => 'post',
			'map_meta_cap' => true,
			'capabilities' => [ 'create_posts' => 'manage_options', 'edit_posts' => 'manage_options', 'edit_others_posts' => 'manage_options', 'publish_posts' => 'manage_options', 'delete_posts' => 'manage_options' ],
		];
		register_post_type( self::PANE, $common + [ 'labels' => [ 'name' => 'Scrim panes', 'singular_name' => 'Scrim pane', 'add_new_item' => 'Add pane', 'edit_item' => 'Edit pane', 'menu_name' => 'Scrim panes' ] ] );
		register_post_type( self::SOURCE, $common + [ 'labels' => [ 'name' => 'Scrim videos', 'singular_name' => 'Scrim video', 'add_new_item' => 'Add video', 'edit_item' => 'Edit video', 'menu_name' => 'Scrim videos' ] ] );
		register_post_type( self::STAGE, $common + [ 'labels' => [ 'name' => 'Scrim stages', 'singular_name' => 'Scrim stage', 'add_new_item' => 'Add stage', 'edit_item' => 'Edit stage', 'menu_name' => 'Scrim stages' ] ] );
	}

	/** types.json, decoded once. */
	public static function types() {
		if ( null === self::$types ) {
			$raw         = file_get_contents( SCRIM_DIR . 'types.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
			self::$types = json_decode( (string) $raw, true ) ?: [ 'common' => [], 'types' => [], 'cue' => [], 'anim' => [ 'props' => [], 'eases' => [] ] ];
		}
		return self::$types;
	}

	/* ---------------- Validation ---------------- */

	/** One field value by its types.json spec; null drops it. */
	private static function field( $spec, $v ) {
		switch ( $spec['kind'] ) {
			case 'number':
				if ( ! is_numeric( $v ) ) {
					return null;
				}
				return max( (float) ( $spec['min'] ?? -1e9 ), min( (float) ( $spec['max'] ?? 1e9 ), round( (float) $v, 3 ) ) );
			case 'bool':
				return (bool) $v;
			case 'enum':
				return in_array( (string) $v, $spec['options'], true ) ? (string) $v : null;
			case 'color':
				$v = trim( (string) $v );
				return preg_match( '/^(#[0-9a-f]{3,8}|rgba?\(\s*[\d.]+\s*,\s*[\d.]+\s*,\s*[\d.]+\s*(,\s*[\d.]+\s*)?\)|transparent|currentColor)$/i', $v ) ? $v : null;
			case 'url':
				$v = esc_url_raw( trim( (string) $v ), [ 'https' ] );
				return 0 === strpos( $v, 'https://' ) ? $v : null;
			case 'video':
				// YouTube ids (11) and Scrim video uids (36).
				return preg_match( '/^[A-Za-z0-9_-]{6,40}$/', (string) $v ) ? (string) $v : null;
			case 'html':
				// Runs sandboxed on the page, but only trusted users may save it.
				return current_user_can( 'unfiltered_html' ) ? mb_substr( (string) $v, 0, 100000 ) : null;
			case 'longtext':
				return mb_substr( sanitize_textarea_field( (string) $v ), 0, 2000 );
			case 'text':
			default:
				return mb_substr( sanitize_text_field( (string) $v ), 0, 400 );
		}
	}

	private static function fields( array $specs, $in ) {
		$out = [];
		foreach ( $specs as $k => $spec ) {
			if ( is_array( $in ) && array_key_exists( $k, $in ) ) {
				$v = self::field( $spec, $in[ $k ] );
				if ( null !== $v ) {
					$out[ $k ] = $v;
				}
			}
		}
		return $out;
	}

	/** A pane node (and its children). $count is shared across the tree. */
	public static function sanitize_pane( $in, $depth = 0, &$count = 0 ) {
		$t = self::types();
		if ( ! is_array( $in ) || ++$count > self::MAX_NODES || $depth > self::MAX_DEPTH ) {
			return null;
		}
		$type = (string) ( $in['type'] ?? '' );
		if ( ! isset( $t['types'][ $type ] ) ) {
			return null;
		}
		$out = [ 'scrim' => 1, 'type' => $type ] + self::fields( $t['common'], $in );
		$out['props'] = self::fields( $t['types'][ $type ]['fields'], $in['props'] ?? [] );
		if ( 'html' === $type && ! isset( $out['props']['html'] ) && isset( $in['props']['html'] ) ) {
			return null; // html the saver may not write
		}
		$anim = [];
		foreach ( array_slice( (array) ( $in['anim'] ?? [] ), 0, 40 ) as $k ) {
			if ( ! is_array( $k ) || ! in_array( $k['prop'] ?? '', $t['anim']['props'], true ) ) {
				continue;
			}
			$anim[] = [
				't'    => max( 0, min( 3600, (float) ( $k['t'] ?? 0 ) ) ),
				'd'    => max( 0, min( 3600, (float) ( $k['d'] ?? 0 ) ) ),
				'prop' => $k['prop'],
				'from' => (float) ( $k['from'] ?? 0 ),
				'to'   => (float) ( $k['to'] ?? 0 ),
				'ease' => in_array( $k['ease'] ?? '', $t['anim']['eases'], true ) ? $k['ease'] : 'inout',
			];
		}
		if ( $anim ) {
			$out['anim'] = $anim;
		}
		if ( 'group' === $type ) {
			$kids = [];
			foreach ( (array) ( $in['children'] ?? [] ) as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$box = [];
				foreach ( [ 'x', 'y', 'w', 'h' ] as $k ) {
					$box[ $k ] = max( -100, min( 200, round( (float) ( $c[ $k ] ?? ( in_array( $k, [ 'w', 'h' ], true ) ? 100 : 0 ) ), 3 ) ) );
				}
				if ( ! empty( $c['ref'] ) ) {
					$kids[] = $box + [ 'ref' => absint( $c['ref'] ) ];
				} elseif ( isset( $c['pane'] ) ) {
					$p = self::sanitize_pane( $c['pane'], $depth + 1, $count );
					if ( $p ) {
						$kids[] = $box + [ 'pane' => $p ];
					}
				}
			}
			$out['children'] = $kids;
		}
		return $out;
	}

	public static function sanitize_stage( $in ) {
		$t = self::types();
		if ( ! is_array( $in ) ) {
			return null;
		}
		$vid = self::fields( $t['stageVideo'] ?? $t['types']['video']['fields'], $in['video'] ?? [] );
		$out = [ 'scrim' => 1, 'video' => [ 'provider' => $vid['provider'] ?? 'youtube', 'id' => $vid['id'] ?? '' ] ] + self::fields( $t['stage'] ?? [], $in );
		if ( isset( $in['info'] ) && is_array( $in['info'] ) ) {
			$info = self::fields( $t['info'] ?? [], $in['info'] );
			if ( $info ) {
				$out['info'] = $info;
			}
		}
		$out['cues'] = [];
		$count = 0;
		foreach ( array_slice( (array) ( $in['cues'] ?? [] ), 0, 50 ) as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$cue = self::fields( $t['cue'], $c );
			$lay = self::sanitize_layouts( $c['layouts'] ?? null );
			if ( $lay ) {
				$cue['layouts'] = $lay;
			}
			if ( isset( $c['pane'] ) && is_numeric( $c['pane'] ) ) {
				$cue['pane'] = absint( $c['pane'] );
			} elseif ( isset( $c['pane'] ) ) {
				$p = self::sanitize_pane( $c['pane'], 0, $count );
				if ( ! $p ) {
					continue;
				}
				$cue['pane'] = $p;
			} else {
				continue;
			}
			$out['cues'][] = $cue;
		}
		return $out;
	}

	/** A Scrim video document (1.18.0): needs a Media Library video or an https file. */
	public static function sanitize_source( $in ) {
		if ( ! is_array( $in ) ) {
			return null;
		}
		$out = [ 'scrim' => 1 ] + self::fields( self::types()['source'] ?? [], $in );
		foreach ( [ 'media', 'posterMedia' ] as $k ) {
			if ( isset( $out[ $k ] ) ) {
				$out[ $k ] = (int) $out[ $k ];
			}
		}
		$media = (int) ( $out['media'] ?? 0 );
		if ( $media && 0 !== strpos( (string) get_post_mime_type( $media ), 'video/' ) ) {
			unset( $out['media'] );
			$media = 0;
		}
		return ( $media || '' !== ( $out['src'] ?? '' ) ) ? $out : null;
	}

	/**
	 * Per-screen cue layouts (1.15.0). Desktop is the cue's own x/y/w; phone, tablet and wide
	 * (the two-column widescreen layout) may override it with their own x/y/w, or hide the cue.
	 * A phone layout without x/y/w means "automatic": below the video.
	 */
	public static function sanitize_layouts( $in ) {
		if ( ! is_array( $in ) ) {
			return [];
		}
		$out = [];
		foreach ( self::LAYOUTS as $k ) {
			if ( ! isset( $in[ $k ] ) || ! is_array( $in[ $k ] ) ) {
				continue;
			}
			$l = [];
			if ( ! empty( $in[ $k ]['hide'] ) ) {
				$l['hide'] = true;
			}
			if ( isset( $in[ $k ]['x'], $in[ $k ]['y'], $in[ $k ]['w'] ) && is_numeric( $in[ $k ]['x'] ) && is_numeric( $in[ $k ]['y'] ) && is_numeric( $in[ $k ]['w'] ) ) {
				$l['x'] = round( max( 0, min( 100, (float) $in[ $k ]['x'] ) ), 1 );
				$l['y'] = round( max( 0, min( 100, (float) $in[ $k ]['y'] ) ), 1 );
				$l['w'] = round( max( 1, min( 100, (float) $in[ $k ]['w'] ) ), 1 );
			}
			if ( $l ) {
				$out[ $k ] = $l;
			}
		}
		return $out;
	}

	/* ---------------- Saving (JSON editor) ---------------- */

	private static function is_ours( $type ) {
		return in_array( $type, [ self::PANE, self::STAGE, self::SOURCE ], true );
	}

	/** Validate the JSON from the editor box and store the cleaned document as the content. */
	public static function on_save( $data, $post ) {
		if ( ! self::is_ours( $data['post_type'] ) || ! isset( $_POST['scrim_json'], $_POST['scrim_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked below.
			return $data;
		}
		if ( ! wp_verify_nonce( sanitize_key( $_POST['scrim_nonce'] ), 'scrim_save' ) || ! current_user_can( 'manage_options' ) ) {
			return $data;
		}
		/*
		 * The box holds a JSON document, which may carry an HTML pane's markup, so it can't go
		 * through a text sanitizer whole. Instead every field of the decoded document is
		 * sanitized by type (sanitize_text_field, esc_url_raw, a pattern for ids and colors, HTML only from users with unfiltered_html, numbers
		 * clamped, unknown keys dropped) in sanitize_any() before anything is stored. 1.33.3.
		 */
		$json = is_string( $_POST['scrim_json'] ) ? wp_unslash( $_POST['scrim_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded, then every field sanitized by sanitize_any() on the next line.
		$raw  = json_decode( $json, true ); // not trusted: sanitize_any() rebuilds it field by field
		$doc  = is_array( $raw ) ? self::sanitize_any( $data['post_type'], $raw ) : null;
		if ( ! $doc ) {
			set_transient( 'scrim_err_' . get_current_user_id(), 'That JSON isn’t a valid Scrim ' . self::kind( $data['post_type'] ) . ', so nothing was changed.', 60 );
			return $data;
		}
		$data['post_content'] = wp_slash( wp_json_encode( $doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		return $data;
	}

	/** Validate a document of any Scrim post type. */
	public static function sanitize_any( $type, $raw ) {
		if ( self::PANE === $type ) {
			return self::sanitize_pane( $raw );
		}
		return self::SOURCE === $type ? self::sanitize_source( $raw ) : self::sanitize_stage( $raw );
	}

	/** pane, stage or video. */
	public static function kind( $type ) {
		return [ self::PANE => 'pane', self::STAGE => 'stage', self::SOURCE => 'video' ][ $type ] ?? 'document';
	}

	public static function index_stage( $post_id, $post ) {
		$doc = self::doc( $post );
		$id  = $doc['video']['id'] ?? '';
		if ( '' !== $id ) {
			update_post_meta( $post_id, '_scrim_video', ( $doc['video']['provider'] ?? 'youtube' ) . ':' . $id );
		} else {
			delete_post_meta( $post_id, '_scrim_video' );
		}
	}

	public static function editor( $post ) {
		if ( ! self::is_ours( $post->post_type ) ) {
			return;
		}
		$doc  = self::doc( $post );
		$json = $doc ? wp_json_encode( $doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : ( self::PANE === $post->post_type ? "{\n  \"type\": \"text\",\n  \"aspect\": 3,\n  \"glass\": true,\n  \"props\": { \"text\": \"Hello\" }\n}" : ( self::SOURCE === $post->post_type ? "{\n  \"src\": \"https://\",\n  \"poster\": \"\",\n  \"license\": \"own\",\n  \"credit\": \"\"\n}" : "{\n  \"video\": { \"provider\": \"youtube\", \"id\": \"\" },\n  \"cues\": []\n}" ) );
		wp_nonce_field( 'scrim_save', 'scrim_nonce' );
		echo '<p style="margin:16px 0 6px"><strong>Document (JSON)</strong>: the format is in <code>scrim/MODEL.md</code>. Scrim Studio is the visual editor for the same document. Unknown fields are dropped when you save.' . ( self::PANE === $post->post_type ? ' Pane id: <code>' . (int) $post->ID . '</code> (use it as <code>"ref"</code> or a cue\'s <code>"pane"</code>).' : '' ) . '</p>';
		echo '<textarea name="scrim_json" rows="26" style="width:100%;font:13px/1.45 ui-monospace,Menlo,monospace" spellcheck="false">' . esc_textarea( $json ) . '</textarea>';
	}

	public static function notice() {
		$k = 'scrim_err_' . get_current_user_id();
		$m = get_transient( $k );
		if ( $m ) {
			delete_transient( $k );
			echo '<div class="notice notice-error"><p>' . esc_html( $m ) . '</p></div>';
		}
	}

	/* ---------------- Reading ---------------- */

	public static function doc( $post ) {
		$post = get_post( $post );
		if ( ! $post || '' === trim( $post->post_content ) ) {
			return null;
		}
		$d = json_decode( $post->post_content, true );
		return is_array( $d ) ? $d : null;
	}

	/** The published stage for a video, or null. */
	public static function stage_for( $provider, $id ) {
		static $memo = [];
		$key = $provider . ':' . $id;
		if ( array_key_exists( $key, $memo ) ) {
			return $memo[ $key ];
		}
		$q = get_posts( [
			'post_type'      => self::STAGE,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_key'       => '_scrim_video', // phpcs:ignore WordPress.DB.SlowDBQuery -- one indexed lookup.
			'meta_value'     => $provider . ':' . $id, // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => 'modified',
		] );
		return $memo[ $key ] = $q ? self::doc( $q[0] ) : null;
	}

	/** Inline saved panes ("ref" children and numeric cue panes); cycles and missing panes are cut. */
	public static function resolve( $node, array $seen = [], $depth = 0 ) {
		if ( ! is_array( $node ) || $depth > self::MAX_DEPTH ) {
			return null;
		}
		if ( 'group' === ( $node['type'] ?? '' ) ) {
			$kids = [];
			foreach ( $node['children'] ?? [] as $c ) {
				if ( isset( $c['ref'] ) ) {
					$id = (int) $c['ref'];
					$p  = in_array( $id, $seen, true ) ? null : self::published_pane( $id );
					$p  = $p ? self::resolve( $p, array_merge( $seen, [ $id ] ), $depth + 1 ) : null;
					if ( $p ) {
						$c['pane'] = $p + [ 'ref' => $id ];
						unset( $c['ref'] );
						$kids[] = $c;
					}
				} elseif ( isset( $c['pane'] ) ) {
					$p = self::resolve( $c['pane'], $seen, $depth + 1 );
					if ( $p ) {
						$c['pane'] = $p;
						$kids[] = $c;
					}
				}
			}
			$node['children'] = $kids;
		}
		if ( 'video' === ( $node['type'] ?? '' ) ) {
			$node['props'] = self::video_defaults( $node['props'] ?? [] );
		}
		return $node;
	}

	private static function published_pane( $id ) {
		$p = get_post( $id );
		return ( $p && self::PANE === $p->post_type && 'publish' === $p->post_status ) ? self::doc( $p ) : null;
	}

	/** A stage ready for the page: refs inlined, video text filled in. */
	public static function prepare_stage( array $stage ) {
		$cues = [];
		foreach ( $stage['cues'] ?? [] as $c ) {
			$p = is_array( $c['pane'] ?? null ) ? $c['pane'] : self::published_pane( (int) ( $c['pane'] ?? 0 ) );
			$p = $p ? self::resolve( $p, is_int( $c['pane'] ) ? [ $c['pane'] ] : [] ) : null;
			if ( $p ) {
				$c['pane'] = $p;
				$cues[]    = $c;
			}
		}
		$stage['cues'] = $cues;
		return $stage;
	}

	/** Empty title / description on a video pane = the video's own (cached a day). */
	public static function video_defaults( array $props ) {
		$id = $props['id'] ?? '';
		if ( '' === $id || ( '' !== ( $props['title'] ?? '' ) && '' !== ( $props['description'] ?? '' ) ) ) {
			return $props;
		}
		$m = self::video_meta( $id );
		if ( '' === ( $props['title'] ?? '' ) ) {
			$props['title'] = $m['title'] ?? '';
		}
		if ( '' === ( $props['description'] ?? '' ) ) {
			$props['description'] = $m['description'] ?? '';
		}
		return $props;
	}

	public static function video_meta( $id ) {
		$ck  = 'scrim_vm3_' . $id; // v3 adds the length and a longer summary
		$hit = get_transient( $ck );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$out = [ 'title' => '', 'description' => '', 'summary' => '', 'channel' => '', 'channel_id' => '', 'duration' => 0 ];
		$key = (string) apply_filters( 'scrim_youtube_api_key', '' );
		if ( '' !== $key ) {
			$r  = wp_remote_get( add_query_arg( [ 'part' => 'snippet,contentDetails', 'id' => $id, 'key' => $key ], 'https://www.googleapis.com/youtube/v3/videos' ), [ 'timeout' => 8 ] );
			$it = json_decode( (string) wp_remote_retrieve_body( $r ), true )['items'][0] ?? null;
			$sn = $it['snippet'] ?? null;
			if ( $sn ) {
				$desc = trim( preg_replace( '/\s+/', ' ', (string) ( $sn['description'] ?? '' ) ) );
				$out  = [
					'title'       => (string) ( $sn['title'] ?? '' ),
					'description' => wp_html_excerpt( $desc, 220, '…' ),
					'summary'     => wp_html_excerpt( trim( (string) ( $sn['description'] ?? '' ) ), 1200, '…' ),
					'channel'     => (string) ( $sn['channelTitle'] ?? '' ),
					'channel_id'  => (string) ( $sn['channelId'] ?? '' ),
					'duration'    => self::iso_seconds( (string) ( $it['contentDetails']['duration'] ?? '' ) ),
				];
			}
		}
		if ( '' === $out['title'] ) {
			$r = wp_remote_get( add_query_arg( [ 'url' => rawurlencode( 'https://www.youtube.com/watch?v=' . $id ), 'format' => 'json' ], 'https://www.youtube.com/oembed' ), [ 'timeout' => 8 ] );
			$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
			$out['title'] = (string) ( $j['title'] ?? '' );
			$out['channel'] = (string) ( $j['author_name'] ?? '' );
		}
		$dur     = (int) $out['duration'];
		$summary = sanitize_textarea_field( $out['summary'] );
		$out     = array_map( 'sanitize_text_field', $out );
		$out['duration'] = $dur;
		$out['summary']  = $summary;
		set_transient( $ck, $out, DAY_IN_SECONDS );
		return $out;
	}

	/** "PT1H2M3S" to seconds. */
	private static function iso_seconds( $iso ) {
		if ( ! preg_match( '/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $iso, $m ) ) {
			return 0;
		}
		return ( (int) ( $m[1] ?? 0 ) ) * 86400 + ( (int) ( $m[2] ?? 0 ) ) * 3600 + ( (int) ( $m[3] ?? 0 ) ) * 60 + (int) ( $m[4] ?? 0 );
	}
}
