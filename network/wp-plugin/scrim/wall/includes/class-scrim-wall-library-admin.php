<?php
/**
 * FILE: class-scrim-wall-library-admin.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-library-admin.php
 *
 * The "Import / export" tab of Channel Network's admin page (Scrim 1.25.0).
 *
 * - Export downloads the wall's scrim-library.json.
 * - Import is two steps: upload a file, see what it would add, update and skip (a dry run,
 *   nothing changed yet), then press Import. The uploaded file waits in a transient for the
 *   person who uploaded it (one hour), so the second step applies exactly what was previewed.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Library_Admin {

	const PENDING = 'scrim_wall_library_pending_';

	public static function init() {
		add_action( 'admin_post_scrim_wall_library_export', [ __CLASS__, 'handle_export' ] );
		add_action( 'admin_post_scrim_wall_library_preview', [ __CLASS__, 'handle_preview' ] );
		add_action( 'admin_post_scrim_wall_library_apply', [ __CLASS__, 'handle_apply' ] );
	}

	private static function url( $args = [] ) {
		return add_query_arg( $args + [ 'page' => Scrim_Wall_Admin::SLUG, 'tab' => 'library' ], admin_url( 'admin.php' ) );
	}

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed', 403 );
		}
		check_admin_referer( $nonce );
	}

	public static function handle_export() {
		self::guard( 'scrim_wall_library_export' );
		$host = preg_replace( '/[^a-z0-9.-]/', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="scrim-library-' . $host . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( Scrim_Wall_Library::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	public static function handle_preview() {
		self::guard( 'scrim_wall_library_preview' );
		$f    = $_FILES['library'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Missing -- nonce checked in guard() above; only the uploaded temp file is read.
		$text = is_array( $f ) && UPLOAD_ERR_OK === (int) $f['error'] && (int) $f['size'] <= 5 * MB_IN_BYTES && is_uploaded_file( $f['tmp_name'] ) ? (string) file_get_contents( $f['tmp_name'] ) : ''; // phpcs:ignore
		$lib  = Scrim_Wall_Library::clean( json_decode( $text, true ) ); // only known fields, each sanitized, before it's kept
		$res  = Scrim_Wall_Library::import( $lib, true );
		if ( is_wp_error( $res ) || '' === $text ) {
			$msg = '' === $text ? 'Choose a scrim-library .json file (5 MB at most).' : ( is_wp_error( $res ) ? $res->get_error_message() : 'That file isn\'t valid JSON.' );
			wp_safe_redirect( self::url( [ 'scrim_wall_err' => rawurlencode( $msg ) ] ) );
			exit;
		}
		set_transient( self::PENDING . get_current_user_id(), [ 'library' => $lib, 'name' => sanitize_file_name( (string) $f['name'] ) ], HOUR_IN_SECONDS );
		wp_safe_redirect( self::url( [ 'preview' => 1 ] ) );
		exit;
	}

	public static function handle_apply() {
		self::guard( 'scrim_wall_library_apply' );
		$key     = self::PENDING . get_current_user_id();
		$pending = get_transient( $key );
		if ( ! is_array( $pending ) ) {
			wp_safe_redirect( self::url( [ 'scrim_wall_err' => rawurlencode( 'The uploaded file expired. Upload it again.' ) ] ) );
			exit;
		}
		delete_transient( $key );
		if ( ! empty( $_POST['cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
			wp_safe_redirect( self::url( [ 'scrim_wall_msg' => rawurlencode( 'Import cancelled. Nothing changed.' ) ] ) );
			exit;
		}
		$res = Scrim_Wall_Library::import( $pending['library'], false );
		$msg = is_wp_error( $res ) ? $res->get_error_message() : 'Imported. ' . implode( '. ', Scrim_Wall_Library::summary( $res ) ) . '.' . ( ! empty( $res['next'] ) ? ' ' . $res['next'] : '' );
		wp_safe_redirect( self::url( [ is_wp_error( $res ) ? 'scrim_wall_err' : 'scrim_wall_msg' => rawurlencode( $msg ) ] ) );
		exit;
	}

	public static function render() {
		if ( isset( $_GET['scrim_wall_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sanitize_text_field( wp_unslash( $_GET['scrim_wall_err'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		$pending = get_transient( self::PENDING . get_current_user_id() );
		if ( ! empty( $_GET['preview'] ) && is_array( $pending ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::render_preview( $pending );
			return;
		}
		$post = admin_url( 'admin-post.php' );
		$n    = [ count( Scrim_Wall_Lineup::categories() ), count( Scrim_Wall_Lineup::channels() ), count( Scrim_Wall_Highlights::all() ) ];
		echo '<h2>Export</h2>';
		printf( '<p>Download this wall\'s library as a <code>scrim-library.json</code> file: %d categories, %d channels and %d highlighted videos. Import it on another site to give it the same lineup.</p>', (int) $n[0], (int) $n[1], (int) $n[2] );
		printf( '<form method="post" action="%s"><input type="hidden" name="action" value="scrim_wall_library_export">%s<p><button class="button">Download scrim-library.json</button></p></form>', esc_url( $post ), wp_nonce_field( 'scrim_wall_library_export', '_wpnonce', true, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<h2>Import</h2>';
		echo '<p>Add categories, channels and highlighted videos from a <code>scrim-library.json</code> file. Rows that are already here are updated if the file changes them; nothing is deleted. You\'ll see what the file would change before anything is saved. Only YouTube rows are imported for now.</p>';
		printf( '<form method="post" action="%s" enctype="multipart/form-data"><input type="hidden" name="action" value="scrim_wall_library_preview">%s<p><input type="file" name="library" accept=".json,application/json" required> <button class="button button-primary">Preview import</button></p></form>', esc_url( $post ), wp_nonce_field( 'scrim_wall_library_preview', '_wpnonce', true, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function render_preview( array $pending ) {
		$res = Scrim_Wall_Library::import( $pending['library'], true );
		if ( is_wp_error( $res ) ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $res->get_error_message() ) );
			return;
		}
		printf( '<h2>Preview: %s</h2><p>Nothing has changed yet. This is what importing the file would do.</p>', esc_html( (string) $pending['name'] ) );
		$any = false;
		foreach ( [ 'categories' => 'Categories', 'channels' => 'Channels', 'videos' => 'Highlighted videos' ] as $k => $label ) {
			$r    = $res[ $k ];
			$any  = $any || $r['added'] || $r['updated'];
			printf( '<h3>%s</h3><p>%d to add, %d to update, %d unchanged, %d skipped.</p>', esc_html( $label ), count( $r['added'] ), count( $r['updated'] ), (int) $r['unchanged'], count( $r['skipped'] ) );
			$rows = array_merge(
				array_map( static fn( $x ) => [ 'Add', $x ], $r['added'] ),
				array_map( static fn( $x ) => [ 'Update', $x ], $r['updated'] ),
				array_map( static fn( $x ) => [ 'Skip', sprintf( 'Row %d%s: %s', $x['row'], ! empty( $x['name'] ) ? ' (' . $x['name'] . ')' : '', $x['reason'] ) ], $r['skipped'] )
			);
			if ( $rows ) {
				echo '<table class="widefat striped" style="max-width:900px"><tbody>';
				foreach ( array_slice( $rows, 0, 300 ) as $row ) {
					printf( '<tr><td style="width:6em"><strong>%s</strong></td><td>%s</td></tr>', esc_html( $row[0] ), esc_html( $row[1] ) );
				}
				echo '</tbody></table>';
				if ( count( $rows ) > 300 ) {
					printf( '<p class="description">And %d more.</p>', count( $rows ) - 300 );
				}
			}
		}
		printf( '<form method="post" action="%s" style="margin-top:1.5em"><input type="hidden" name="action" value="scrim_wall_library_apply">%s', esc_url( admin_url( 'admin-post.php' ) ), wp_nonce_field( 'scrim_wall_library_apply', '_wpnonce', true, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $any ) {
			echo '<button class="button button-primary">Import</button> ';
		} else {
			echo '<p>The file matches this site: there\'s nothing to import.</p>';
		}
		echo '<button class="button" name="cancel" value="1">Cancel</button></form>';
	}
}
