<?php
/**
 * FILE: class-scrim-files.php
 * PATH: network/wp-plugin/scrim/includes/class-scrim-files.php
 *
 * Where Scrim writes files (1.33.3): only inside the uploads directory, in its own "scrim"
 * folder (wp_upload_dir()/scrim/), resolved at runtime. The folder gets an index.php and an
 * .htaccess so its contents can't be listed or fetched directly. Since 1.33.4 every file name
 * also ends in a random key kept per site (option scrim_files_key), so a file can't be fetched
 * by guessing its name on servers that ignore .htaccess (nginx). Used by the WP-CLI exports
 * and the test bed's mail log; nothing else in the plugin writes files.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Files {

	const DIR = 'scrim';
	const KEY = 'scrim_files_key';

	/** This site's random file-name key: made once, kept in an option that isn't autoloaded. */
	private static function key() {
		$key = (string) get_option( self::KEY, '' );
		if ( ! preg_match( '/^[a-z0-9]{20}$/', $key ) ) {
			$key = strtolower( wp_generate_password( 20, false, false ) );
			update_option( self::KEY, $key, false );
		}
		return $key;
	}

	/** The scrim folder in uploads, created and protected on first use. '' if it can't be made. */
	public static function dir() {
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) ) {
			return '';
		}
		$dir = trailingslashit( $up['basedir'] ) . self::DIR;
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$guards = [
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
		];
		foreach ( $guards as $name => $body ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a guard file in our own uploads folder.
			}
		}
		return $dir;
	}

	/**
	 * A safe path in the scrim folder for a file name someone gave: the directory part is
	 * dropped, the name cleaned, the site's random key added, and the extension forced to $ext
	 * (name "export" → export-<key>.json). '' when there's no folder.
	 */
	public static function path( $name, $ext = 'json' ) {
		$dir = self::dir();
		if ( '' === $dir ) {
			return '';
		}
		$base = sanitize_file_name( pathinfo( wp_basename( (string) $name ), PATHINFO_FILENAME ) );
		if ( '' === $base ) {
			$base = 'scrim-' . gmdate( 'Ymd-His' );
		}
		return $dir . '/' . $base . '-' . self::key() . '.' . $ext;
	}

	/** Write $data to $name (see path()). Returns the full path, or '' on failure. */
	public static function write( $name, $data, $ext = 'json', $append = false ) {
		$file = self::path( $name, $ext );
		if ( '' === $file ) {
			return '';
		}
		return false === file_put_contents( $file, $data, $append ? FILE_APPEND : 0 ) ? '' : $file; // phpcs:ignore WordPress.WP.AlternativeFunctions -- inside wp_upload_dir()/scrim/ only.
	}
}
