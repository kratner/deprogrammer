<?php
/**
 * FILE: class-scrim-sync.php
 * PATH: network/wp-plugin/channel-network/scrim/class-scrim-sync.php
 *
 * Scrim import / export (kratner/planning #81 follow-up). Keith, 2026-12-10: "Can we build
 * an import/export overlays feature so we can test locally and sync with the live site?"
 *
 * A bundle is one JSON file with every pane and stage (or one video's stage and the panes
 * it uses). Each document carries a permanent uid (meta _scrim_uid), and references
 * between documents (a group's "ref", a cue's "pane") are written as uids, because post
 * ids differ between sites. Importing matches on uid: new documents are created, changed
 * ones updated (WordPress keeps a revision), identical ones left alone. Nothing is deleted.
 *
 * Bundle: { "scrim_bundle": 1, "exported": ISO time, "site": host, "panes": [ item ],
 *           "stages": [ item ] }   item = { "uid", "title", "status", "doc" }
 *
 * Used from wp-admin (Scrim import/export page) and WP-CLI (wp scrim export / import).
 */

defined( 'ABSPATH' ) || exit;

class Scrim_Sync {

	const META = '_scrim_uid';
	const PAGE = 'scrim-sync';

	public static function init() {
		add_action( 'save_post_' . Scrim_Model::PANE, [ __CLASS__, 'ensure_uid' ] );
		add_action( 'save_post_' . Scrim_Model::STAGE, [ __CLASS__, 'ensure_uid' ] );
		add_action( 'save_post_' . Scrim_Model::SOURCE, [ __CLASS__, 'ensure_uid' ] ); // a file stage's video id is this uid
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 20 );
		add_action( 'admin_post_scrim_export', [ __CLASS__, 'download' ] );
		add_action( 'admin_post_scrim_import', [ __CLASS__, 'upload' ] );
	}

	/** The document's permanent id, created on first use. */
	public static function ensure_uid( $post_id ) {
		if ( wp_is_post_revision( $post_id ) ) {
			return '';
		}
		$uid = (string) get_post_meta( $post_id, self::META, true );
		if ( '' === $uid ) {
			$uid = wp_generate_uuid4();
			update_post_meta( $post_id, self::META, $uid );
		}
		return $uid;
	}

	private static function by_uid( $type, $uid ) {
		$q = get_posts( [ 'post_type' => $type, 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => self::META, 'meta_value' => $uid ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		return $q ? (int) $q[0] : 0;
	}

	/* ---------------- Export ---------------- */

	/** Swap post ids for uids (export) or uids for post ids (import) in a pane tree. */
	private static function map_refs( $node, callable $map ) {
		if ( ! is_array( $node ) ) {
			return $node;
		}
		foreach ( $node['children'] ?? [] as $i => $c ) {
			if ( isset( $c['ref'] ) ) {
				$to = $map( $c['ref'] );
				if ( null === $to ) {
					unset( $node['children'][ $i ] );
				} else {
					$node['children'][ $i ]['ref'] = $to;
				}
			} elseif ( isset( $c['pane'] ) ) {
				$node['children'][ $i ]['pane'] = self::map_refs( $c['pane'], $map );
			}
		}
		if ( isset( $node['children'] ) ) {
			$node['children'] = array_values( $node['children'] );
		}
		return $node;
	}

	private static function map_stage( $doc, callable $map ) {
		$cues = [];
		foreach ( $doc['cues'] ?? [] as $c ) {
			if ( isset( $c['pane'] ) && ! is_array( $c['pane'] ) ) {
				$to = $map( $c['pane'] );
				if ( null === $to ) {
					continue;
				}
				$c['pane'] = $to;
			} elseif ( isset( $c['pane'] ) ) {
				$c['pane'] = self::map_refs( $c['pane'], $map );
			}
			$cues[] = $c;
		}
		$doc['cues'] = $cues;
		return $doc;
	}

	/** Panes a document uses (by post id), followed through nested refs. */
	private static function used_panes( $doc, array &$seen ) {
		$ids  = [];
		$walk = static function ( $n ) use ( &$walk, &$ids ) {
			foreach ( $n['children'] ?? [] as $c ) {
				if ( isset( $c['ref'] ) ) {
					$ids[] = (int) $c['ref'];
				} elseif ( isset( $c['pane'] ) ) {
					$walk( $c['pane'] );
				}
			}
		};
		if ( isset( $doc['cues'] ) ) {
			foreach ( $doc['cues'] as $c ) {
				is_array( $c['pane'] ?? null ) ? $walk( $c['pane'] ) : ( $ids[] = (int) ( $c['pane'] ?? 0 ) );
			}
		} else {
			$walk( $doc );
		}
		foreach ( $ids as $id ) {
			if ( $id && ! isset( $seen[ $id ] ) ) {
				$seen[ $id ] = true;
				$p = get_post( $id );
				if ( $p && Scrim_Model::PANE === $p->post_type ) {
					self::used_panes( Scrim_Model::doc( $p ) ?: [], $seen );
				}
			}
		}
	}

	/**
	 * Build a bundle. $video = "<provider>:<id>" limits it to that video's stage(s) and
	 * the panes they use; empty = everything.
	 */
	public static function export( $video = '' ) {
		$stages_q = [ 'post_type' => Scrim_Model::STAGE, 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ];
		if ( '' !== $video ) {
			$stages_q['meta_key']   = '_scrim_video'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$stages_q['meta_value'] = $video; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$stages = get_posts( $stages_q );
		if ( '' === $video ) {
			$panes = get_posts( [ 'post_type' => Scrim_Model::PANE, 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] );
		} else {
			$seen = [];
			foreach ( $stages as $s ) {
				self::used_panes( Scrim_Model::doc( $s ) ?: [], $seen );
			}
			$panes = $seen ? get_posts( [ 'post_type' => Scrim_Model::PANE, 'post__in' => array_keys( $seen ), 'post_status' => 'any', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] ) : [];
		}
		$to_uid = static function ( $id ) {
			$p = get_post( (int) $id );
			return ( $p && Scrim_Model::PANE === $p->post_type ) ? self::ensure_uid( $p->ID ) : null;
		};
		$item = static function ( $p, $doc ) {
			return [ 'uid' => self::ensure_uid( $p->ID ), 'title' => $p->post_title, 'status' => $p->post_status, 'doc' => $doc ];
		};
		// Scrim videos (1.18.0): all of them, or the one a file stage plays. Media Library ids
		// mean nothing on another site, so they go out as the file's URL.
		$src_q = [ 'post_type' => Scrim_Model::SOURCE, 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ];
		if ( '' !== $video ) {
			$src_q['meta_key']   = self::META; // phpcs:ignore WordPress.DB.SlowDBQuery
			$src_q['meta_value'] = 0 === strpos( $video, 'file:' ) ? substr( $video, 5 ) : '-'; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$out = [ 'scrim_bundle' => 1, 'exported' => gmdate( 'c' ), 'site' => wp_parse_url( home_url(), PHP_URL_HOST ), 'videos' => [], 'panes' => [], 'stages' => [] ];
		foreach ( get_posts( $src_q ) as $v ) {
			$doc = Scrim_Model::source( self::ensure_uid( $v->ID ), true );
			if ( $doc ) {
				unset( $doc['id'], $doc['title'], $doc['media'], $doc['posterMedia'] );
				$out['videos'][] = $item( $v, $doc );
			}
		}
		if ( ! $out['videos'] ) {
			unset( $out['videos'] );
		}
		foreach ( $panes as $p ) {
			$out['panes'][] = $item( $p, self::map_refs( Scrim_Model::doc( $p ) ?: [], $to_uid ) );
		}
		foreach ( $stages as $s ) {
			$out['stages'][] = $item( $s, self::map_stage( Scrim_Model::doc( $s ) ?: [], $to_uid ) );
		}
		return $out;
	}

	/* ---------------- Import ---------------- */

	/**
	 * Apply a bundle. Returns [ 'created' => [], 'updated' => [], 'unchanged' => [], 'skipped' => [] ]
	 * (lists of "pane|stage: title"). $dry = report only.
	 */
	public static function import( $bundle, $dry = false ) {
		$r = [ 'created' => [], 'updated' => [], 'unchanged' => [], 'skipped' => [] ];
		if ( ! is_array( $bundle ) || 1 !== (int) ( $bundle['scrim_bundle'] ?? 0 ) ) {
			$r['skipped'][] = 'Not a Scrim bundle (missing "scrim_bundle": 1).';
			return $r;
		}
		$panes = array_values( array_filter( (array) ( $bundle['panes'] ?? [] ), [ __CLASS__, 'valid_item' ] ) );
		$stage = array_values( array_filter( (array) ( $bundle['stages'] ?? [] ), [ __CLASS__, 'valid_item' ] ) );
		$vids  = array_values( array_filter( (array) ( $bundle['videos'] ?? [] ), [ __CLASS__, 'valid_item' ] ) );

		// Scrim videos first: a file stage needs its video to exist. The uid is kept, so the
		// stage's video id still matches.
		// One already on this site is kept as it is: its file lives here.
		foreach ( $vids as $it ) {
			$have = self::by_uid( Scrim_Model::SOURCE, $it['uid'] );
			if ( $have ) {
				$r['unchanged'][] = 'video: ' . get_the_title( $have ) . ' (already on this site)';
				continue;
			}
			self::apply( Scrim_Model::SOURCE, $it, Scrim_Model::sanitize_source( $it['doc'] ), 0, $dry, $r );
		}

		// uid -> local post id: existing posts, and (pass 1) new ones created as empty drafts.
		$ids = [];
		foreach ( $panes as $it ) {
			$ids[ $it['uid'] ] = self::by_uid( Scrim_Model::PANE, $it['uid'] );
		}
		if ( ! $dry ) {
			foreach ( $panes as $it ) {
				if ( ! $ids[ $it['uid'] ] ) {
					$ids[ $it['uid'] ] = self::create( Scrim_Model::PANE, $it );
				}
			}
		}
		$to_id = static function ( $uid ) use ( &$ids ) {
			if ( isset( $ids[ $uid ] ) ) {
				return $ids[ $uid ] ?: -1; // -1: will exist after a real import
			}
			$local = self::by_uid( Scrim_Model::PANE, (string) $uid );
			return $local ?: null; // a ref to a pane that is in neither the bundle nor this site is dropped
		};

		foreach ( $panes as $it ) {
			$doc = Scrim_Model::sanitize_pane( self::map_refs( $it['doc'], $to_id ) );
			self::apply( Scrim_Model::PANE, $it, $doc, $ids[ $it['uid'] ], $dry, $r );
		}
		foreach ( $stage as $it ) {
			$doc = Scrim_Model::sanitize_stage( self::map_stage( $it['doc'], $to_id ) );
			self::apply( Scrim_Model::STAGE, $it, $doc, self::by_uid( Scrim_Model::STAGE, $it['uid'] ), $dry, $r );
		}
		return $r;
	}

	public static function valid_item( $it ) {
		return is_array( $it ) && is_array( $it['doc'] ?? null ) && preg_match( '/^[0-9a-f-]{36}$/', (string) ( $it['uid'] ?? '' ) );
	}

	private static function create( $type, $it ) {
		$id = wp_insert_post( [ 'post_type' => $type, 'post_status' => 'draft', 'post_title' => sanitize_text_field( (string) ( $it['title'] ?? '' ) ), 'post_content' => '' ], true );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, self::META, $it['uid'] );
		return (int) $id;
	}

	private static function apply( $type, $it, $doc, $id, $dry, array &$r ) {
		$kind  = Scrim_Model::PANE === $type ? 'pane' : ( Scrim_Model::SOURCE === $type ? 'video' : 'stage' );
		$title = sanitize_text_field( (string) ( $it['title'] ?? '' ) );
		$label = $kind . ': ' . ( '' !== $title ? $title : $it['uid'] );
		if ( ! $doc ) {
			$r['skipped'][] = $label . ( 'video' === $kind ? ' (needs an https file URL)' : ' (not valid against the schema)' );
			$p = $id > 0 ? get_post( $id ) : null;
			if ( ! $dry && $p && '' === $p->post_content ) {
				wp_delete_post( $id, true ); // the placeholder pass 1 made
			}
			return;
		}
		$status = in_array( $it['status'] ?? '', [ 'publish', 'draft', 'pending', 'private' ], true ) ? $it['status'] : 'draft';
		$json   = wp_json_encode( $doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$post   = $id > 0 ? get_post( $id ) : null;
		$isnew  = ! $post || '' === $post->post_content;
		if ( $post && ! $isnew && $post->post_content === $json && $post->post_title === $title && $post->post_status === $status ) {
			$r['unchanged'][] = $label;
			return;
		}
		$r[ $isnew ? 'created' : 'updated' ][] = $label;
		if ( $dry ) {
			return;
		}
		if ( ! $post ) {
			$id = self::create( $type, $it );
		}
		wp_update_post( [ 'ID' => $id, 'post_title' => $title, 'post_status' => $status, 'post_content' => wp_slash( $json ) ] );
		if ( Scrim_Model::STAGE === $type ) {
			Scrim_Model::index_stage( $id, get_post( $id ) );
		}
	}

	/* ---------------- wp-admin ---------------- */

	public static function menu() {
		$parent = apply_filters( 'scrim_admin_parent', 'tools.php' );
		add_submenu_page( is_string( $parent ) ? $parent : 'tools.php', 'Scrim import/export', 'Scrim import/export', 'manage_options', self::PAGE, [ __CLASS__, 'render' ] );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$report = get_transient( 'scrim_import_' . get_current_user_id() );
		delete_transient( 'scrim_import_' . get_current_user_id() );
		$np = wp_count_posts( Scrim_Model::PANE );
		$ns = wp_count_posts( Scrim_Model::STAGE );
		?>
		<div class="wrap">
			<h1>Scrim import/export</h1>
			<p>Move overlays between sites, for example from a local test site to the live one. A bundle file holds panes and stages with permanent ids, so importing the same overlays again updates them instead of making copies. Importing never deletes anything, and WordPress keeps a revision of everything it changes.</p>
			<?php if ( is_array( $report ) ) : ?>
				<div class="notice notice-<?php echo $report['skipped'] ? 'warning' : 'success'; ?>"><p><strong><?php echo $report['dry'] ? 'Preview (nothing changed yet):' : 'Imported:'; ?></strong>
					<?php echo esc_html( sprintf( '%d new, %d updated, %d unchanged, %d skipped.', count( $report['created'] ), count( $report['updated'] ), count( $report['unchanged'] ), count( $report['skipped'] ) ) ); ?></p>
					<?php foreach ( [ 'created' => 'New', 'updated' => 'Updated', 'skipped' => 'Skipped' ] as $k => $h ) : ?>
						<?php if ( $report[ $k ] ) : ?><p><?php echo esc_html( $h ); ?>: <?php echo esc_html( implode( '; ', $report[ $k ] ) ); ?></p><?php endif; ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<h2>Export</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="scrim_export">
				<?php wp_nonce_field( 'scrim_export' ); ?>
				<p><label>YouTube video id (optional): <input type="text" name="video" placeholder="all stages and panes" pattern="[A-Za-z0-9_-]{6,20}"></label></p>
				<p class="description">Empty exports everything (<?php echo (int) ( $np->publish + $np->draft ); ?> panes, <?php echo (int) ( $ns->publish + $ns->draft ); ?> stages). With an id, you get that video's stage and only the panes it uses.</p>
				<?php submit_button( 'Download bundle', 'secondary', 'submit', false ); ?>
			</form>

			<h2>Import</h2>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="scrim_import">
				<?php wp_nonce_field( 'scrim_import' ); ?>
				<p><input type="file" name="bundle" accept=".json,application/json" required></p>
				<p><label><input type="checkbox" name="dry" value="1" checked> Preview first: show what would change without changing anything</label></p>
				<?php if ( ! current_user_can( 'unfiltered_html' ) ) : ?><p class="description">Your account can't save HTML5 animation panes, so those will be skipped.</p><?php endif; ?>
				<?php submit_button( 'Import bundle', 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	public static function download() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'scrim_export' ) ) {
			wp_die( 'Not allowed.' );
		}
		$v      = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) wp_unslash( $_POST['video'] ?? '' ) );
		$bundle = self::export( '' !== $v ? 'youtube:' . $v : '' );
		$name   = 'scrim-' . sanitize_file_name( (string) $bundle['site'] ) . ( '' !== $v ? '-' . $v : '' ) . '-' . gmdate( 'Ymd-His' ) . '.json';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput -- a JSON download.
		exit;
	}

	public static function upload() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'scrim_import' ) ) {
			wp_die( 'Not allowed.' );
		}
		$file = $_FILES['bundle']['tmp_name'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- an uploaded temp path, read once.
		$raw  = ( $file && is_uploaded_file( $file ) && filesize( $file ) < 5 * MB_IN_BYTES ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$dry  = ! empty( $_POST['dry'] );
		$r    = self::import( json_decode( (string) $raw, true ), $dry );
		set_transient( 'scrim_import_' . get_current_user_id(), $r + [ 'dry' => $dry ], 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}
}
