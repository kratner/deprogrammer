<?php
/**
 * FILE: class-scrim-wall-suggestions.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-suggestions.php
 *
 * Visitor channel suggestions: the {prefix}cn_suggestions table, the public REST endpoint
 * POST /wp-json/scrim-wall/v1/suggest, and WordPress privacy export/erase hooks.
 *
 * The same table holds members' highlight suggestions (kind = 'highlight', with user_id and
 * the video's title; see Scrim_Wall_Highlights). Channel suggestions are kind = 'channel'.
 *
 * Spam defences, in order:
 *   - honeypot field ("website") must be empty;
 *   - a signed form token must be at least 3 seconds and at most 2 days old;
 *   - at most 5 submissions per IP per hour;
 *   - Akismet, when it's active with a key. Spam is stored with status 'spam' but the
 *     submitter still sees "thanks", so bots learn nothing.
 * IPs are stored only as a keyed hash, and that hash and the user agent are wiped after
 * 30 days (prune_personal_data runs on the refresh cron).
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Suggestions {

	const DB_VERSION = '3'; // 2: kind, user_id, title (highlight suggestions); 3: anonymous
	const KINDS      = [ 'channel', 'highlight', 'feedback' ]; // feedback = the suggestion box (1.6.6)
	const BRIEF      = 280; // characters: suggestions stay short so the queue stays manageable
	const STATUSES   = [ 'new', 'added', 'rejected', 'duplicate', 'spam' ];

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'scrim_wall_suggestions';
	}

	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
		add_action( 'plugins_loaded', [ __CLASS__, 'maybe_upgrade' ] );
		add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ __CLASS__, 'register_eraser' ] );
		add_action( 'deleted_user', [ __CLASS__, 'forget_user' ] );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(16) NOT NULL DEFAULT 'channel',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				channel_input varchar(300) NOT NULL,
				channel_key varchar(190) NOT NULL DEFAULT '',
				title varchar(255) NOT NULL DEFAULT '',
				reason text NOT NULL,
				email varchar(190) NOT NULL DEFAULT '',
				category varchar(32) NOT NULL DEFAULT '',
				ip_hash char(64) NOT NULL DEFAULT '',
				user_agent varchar(255) NOT NULL DEFAULT '',
				akismet varchar(10) NOT NULL DEFAULT 'unchecked',
				status varchar(16) NOT NULL DEFAULT 'new',
				reviewed_at datetime NULL DEFAULT NULL,
				note varchar(255) NOT NULL DEFAULT '',
				anonymous tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY status (status),
				KEY kind (kind),
				KEY user_id (user_id),
				KEY channel_key (channel_key),
				KEY created_at (created_at),
				KEY email (email)
			) $charset;"
		);
		update_option( 'scrim_wall_db_version', self::DB_VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'scrim_wall_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function register_routes() {
		register_rest_route(
			'scrim-wall/v1',
			'/suggest',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => [ __CLASS__, 'handle_submit' ],
				'args'                => [
					'channel'  => [ 'type' => 'string', 'required' => true ],
					'reason'   => [ 'type' => 'string', 'default' => '' ],
					'email'    => [ 'type' => 'string', 'default' => '' ],
					'category' => [ 'type' => 'string', 'default' => '' ],
					'website'  => [ 'type' => 'string', 'default' => '' ],
					'token'    => [ 'type' => 'string', 'default' => '' ],
				],
			]
		);
		register_rest_route(
			'scrim-wall/v1',
			'/feedback',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => [ __CLASS__, 'handle_feedback' ],
				'args'                => [
					'message' => [ 'type' => 'string', 'required' => true ],
					'website' => [ 'type' => 'string', 'default' => '' ],
					'token'   => [ 'type' => 'string', 'default' => '' ],
				],
			]
		);
	}

	/**
	 * The suggestion box (1.6.6): anyone, no sign-in, one short message. Same defences as the
	 * channel form (form token, honeypot, 5 per IP per hour, Akismet as a label only).
	 */
	public static function handle_feedback( WP_REST_Request $req ) {
		$thanks = new WP_REST_Response( [ 'ok' => true, 'status' => 'queued', 'message' => __( 'Thanks! The curator reads every one.', 'scrim' ) ], 200 );
		if ( '' !== trim( (string) $req['website'] ) || ! self::token_ok( $req['token'] ) ) {
			return $thanks; // bots: look like success, store nothing
		}
		$msg = trim( sanitize_textarea_field( (string) $req['message'] ) );
		if ( '' === $msg ) {
			return self::error( 'message', __( 'Please write a suggestion first.', 'scrim' ) );
		}
		if ( mb_strlen( $msg ) > self::BRIEF ) {
			/* translators: %d: character limit */
			return self::error( 'message', sprintf( __( 'Please keep it under %d characters.', 'scrim' ), self::BRIEF ) );
		}
		$ip_hash = self::ip_hash();
		$rate    = 'scrim_wall_rate_fb_' . substr( $ip_hash, 0, 32 );
		$count   = (int) get_transient( $rate );
		if ( $count >= 5 ) {
			return self::error( 'rate', __( 'You\'ve sent several already. Please try again in an hour.', 'scrim' ), 429, 'rate_limited' );
		}
		set_transient( $rate, $count + 1, HOUR_IN_SECONDS );
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
		$akismet = self::akismet_check( '', $msg, '', $ua, $req );
		global $wpdb;
		$wpdb->insert(
			self::table(),
			[
				'kind'          => 'feedback',
				'created_at'    => current_time( 'mysql', true ),
				'channel_input' => '',
				'channel_key'   => 'f:' . substr( md5( mb_strtolower( $msg ) ), 0, 16 ), // identical messages count as repeats
				'reason'        => $msg,
				'ip_hash'       => $ip_hash,
				'user_agent'    => $ua,
				'akismet'       => $akismet,
				'status'        => 'new', // a spam verdict is a label, never a silent filter
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
		if ( $wpdb->insert_id ) {
			self::notify_feedback( $msg, $akismet );
		}
		return $thanks;
	}

	/** A token the form carries: issue time + HMAC, so direct POSTs without the page fail. */
	public static function form_token() {
		$t = (string) time();
		return $t . '.' . hash_hmac( 'sha256', $t, wp_salt( 'nonce' ) . 'scrim_wall_form' );
	}

	private static function token_ok( $token ) {
		if ( ! preg_match( '/^(\d{10})\.([a-f0-9]{64})$/', (string) $token, $m ) ) {
			return false;
		}
		$age = time() - (int) $m[1];
		return hash_equals( hash_hmac( 'sha256', $m[1], wp_salt( 'nonce' ) . 'scrim_wall_form' ), $m[2] )
			&& $age >= 3 && $age <= 2 * DAY_IN_SECONDS;
	}

	private static function ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) . 'scrim_wall_ip' );
	}

	/**
	 * Normalize what a visitor typed to a comparable key: "uc…" id, "@handle", "v:<videoId>",
	 * or "" if it isn't recognizably a YouTube channel or video.
	 */
	public static function channel_key( $input ) {
		$s = trim( (string) $input );
		if ( preg_match( '/^(UC[\w-]{22})$/', $s, $m ) ) {
			return strtolower( $m[1] );
		}
		if ( preg_match( '/^@([\w.\-]{3,100})$/u', $s, $m ) ) {
			return '@' . strtolower( $m[1] );
		}
		if ( ! preg_match( '~^(https?://)?((www|m)\.)?(youtube\.com|youtu\.be)/~i', $s ) ) {
			return '';
		}
		$url = preg_match( '~^https?://~i', $s ) ? $s : 'https://' . $s;
		if ( preg_match( '~youtube\.com/channel/(UC[\w-]{22})~i', $url, $m ) ) {
			return strtolower( $m[1] );
		}
		if ( preg_match( '~youtube\.com/(@[^/?#\s]+)~iu', $url, $m ) ) {
			// The decoded handle must still be a plain handle (letters, digits, . _ -): it ends up
			// in a request URL to YouTube (1.33.3).
			$h = rawurldecode( $m[1] );
			return preg_match( '/^@[\w.\-]{3,100}$/u', $h ) ? strtolower( $h ) : '';
		}
		if ( preg_match( '~youtube\.com/(c|user)/([\w.\-]{1,100})(?:[/?#]|$)~iu', $url, $m ) ) {
			return strtolower( $m[1] . '/' . $m[2] );
		}
		if ( preg_match( '~(?:youtu\.be/|[?&]v=|/shorts/|/live/)([\w-]{11})~', $url, $m ) ) {
			return 'v:' . $m[1];
		}
		return '';
	}

	public static function handle_submit( WP_REST_Request $req ) {
		$thanks = new WP_REST_Response( [ 'ok' => true, 'status' => 'queued', 'message' => __( 'Thanks! Your suggestion is in the queue for review.', 'scrim' ) ], 200 );

		// Bots: answer like a success, store nothing.
		if ( '' !== trim( (string) $req['website'] ) || ! self::token_ok( $req['token'] ) ) {
			return $thanks;
		}

		$channel = trim( sanitize_text_field( (string) $req['channel'] ) );
		$reason  = trim( sanitize_textarea_field( (string) $req['reason'] ) );
		$email   = trim( sanitize_email( (string) $req['email'] ) );
		$raw_em  = trim( (string) $req['email'] );
		$cat     = sanitize_key( (string) $req['category'] );
		$key     = self::channel_key( $channel );

		if ( '' === $key || strlen( $channel ) > 300 ) {
			return self::error( 'channel', __( 'Please enter a YouTube channel link, an @handle, or a link to one of its videos.', 'scrim' ) );
		}
		if ( '' !== $raw_em && ( '' === $email || ! is_email( $email ) ) ) {
			return self::error( 'email', __( 'That email address doesn\'t look right. Leave it blank if you prefer.', 'scrim' ) );
		}
		if ( mb_strlen( $reason ) > self::BRIEF ) {
			/* translators: %d: character limit */
			return self::error( 'reason', sprintf( __( 'Please keep the note under %d characters.', 'scrim' ), self::BRIEF ) );
		}
		if ( '' !== $cat && ! isset( Scrim_Wall_Lineup::category_labels()[ $cat ] ) ) {
			$cat = '';
		}

		$known = Scrim_Wall_Lineup::known_keys();
		if ( isset( $known[ $key ] ) ) {
			return new WP_REST_Response(
				[
					'ok'      => true,
					'status'  => 'listed',
					/* translators: %s: channel name */
					'message' => sprintf( __( '%s is already in the network. Thanks for the suggestion!', 'scrim' ), $known[ $key ] ),
				],
				200
			);
		}

		$ip_hash = self::ip_hash();
		$rate    = 'scrim_wall_rate_' . substr( $ip_hash, 0, 32 );
		$count   = (int) get_transient( $rate );
		if ( $count >= 5 ) {
			return self::error( 'rate', __( 'You\'ve sent several suggestions already. Please try again in an hour.', 'scrim' ), 429, 'rate_limited' );
		}
		set_transient( $rate, $count + 1, HOUR_IN_SECONDS );

		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
		$akismet = self::akismet_check( $channel, $reason, $email, $ua, $req );

		global $wpdb;
		$wpdb->insert(
			self::table(),
			[
				'created_at'    => current_time( 'mysql', true ),
				'channel_input' => $channel,
				'channel_key'   => $key,
				'reason'        => $reason,
				'email'         => $email,
				'category'      => $cat,
				'ip_hash'       => $ip_hash,
				'user_agent'    => $ua,
				'akismet'       => $akismet,
				// Link-only suggestions are exactly what Akismet tends to flag, so its verdict is a
				// label in the queue, never a silent filter (1.6.6; a real suggestion once vanished that way).
				'status'        => 'new',
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
		if ( $wpdb->insert_id ) {
			self::notify_channel( $channel, $reason, $email, $cat, $akismet );
		}
		/* translators: %s: what the visitor entered */
		return new WP_REST_Response( [ 'ok' => true, 'status' => 'queued', 'message' => sprintf( __( 'Thanks! We got %s. Every suggestion is reviewed by hand.', 'scrim' ), mb_strimwidth( $channel, 0, 80, '…' ) ) ], 200 );
	}

	private static function error( $field, $message, $status = 400, $code = 'invalid' ) {
		return new WP_REST_Response( [ 'ok' => false, 'status' => $code, 'field' => $field, 'message' => $message ], $status );
	}

	/** @return string 'spam' | 'ham' | 'unchecked' */
	private static function akismet_check( $channel, $reason, $email, $ua, WP_REST_Request $req ) {
		if ( ! class_exists( 'Akismet' ) || ! method_exists( 'Akismet', 'get_api_key' ) || ! Akismet::get_api_key() ) {
			return 'unchecked';
		}
		$query = http_build_query(
			[
				'blog'                 => home_url(),
				'user_ip'              => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'user_agent'           => $ua,
				'referrer'             => (string) $req->get_header( 'referer' ),
				'permalink'            => home_url( '/network/' ),
				'comment_type'         => 'contact-form',
				'comment_author_email' => $email,
				'comment_content'      => $channel . "\n\n" . $reason,
				'blog_lang'            => get_locale(),
				'blog_charset'         => get_option( 'blog_charset' ),
			]
		);
		$response = Akismet::http_post( $query, 'comment-check' );
		if ( ! is_array( $response ) || ! isset( $response[1] ) ) {
			return 'unchecked';
		}
		return 'true' === trim( $response[1] ) ? 'spam' : ( 'false' === trim( $response[1] ) ? 'ham' : 'unchecked' );
	}

	/**
	 * Query suggestions, each with 'times' = how many non-spam suggestions share its channel.
	 *
	 * @return array<int, object>
	 */
	public static function query( $status = 'new', $limit = 200, $kind = 'channel' ) {
		global $wpdb;
		$t = self::table();
		// Fully prepared (1.33.3): %i for the table, and "all" = every status but spam.
		$all = 'all' === $status;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table, read fresh for the admin queue.
			$wpdb->prepare(
				"SELECT s.*, (SELECT COUNT(*) FROM %i c WHERE c.channel_key = s.channel_key AND c.kind = s.kind AND c.status <> 'spam') AS times
				 FROM %i s WHERE ( ( %d = 1 AND s.status <> 'spam' ) OR ( %d = 0 AND s.status = %s ) ) AND s.kind = %s
				 ORDER BY s.created_at DESC, s.id DESC LIMIT %d",
				$t,
				$t,
				$all ? 1 : 0,
				$all ? 1 : 0,
				$all ? '' : $status,
				$kind,
				$limit
			)
		);
	}

	/** Rows by id (any kind). */
	public static function get_many( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return [];
		}
		$t = self::table();
		return $wpdb->get_results( "SELECT * FROM $t WHERE id IN (" . implode( ',', $ids ) . ')' ); // phpcs:ignore -- ints only.
	}

	/** Whether this member already has a suggestion for this key waiting for review. */
	public static function user_has_pending( $user_id, $kind, $key ) {
		global $wpdb;
		$t = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE user_id = %d AND kind = %s AND channel_key = %s AND status = 'new' LIMIT 1", $user_id, $kind, $key ) ); // phpcs:ignore
	}

	/**
	 * Store a member's highlight suggestion (see Scrim_Wall_Highlights::handle_suggest).
	 * $anonymous is the member's own choice on the form: the row then keeps nothing that
	 * identifies them (no user id, IP hash or browser string) and Akismet gets no email.
	 */
	public static function insert_highlight( WP_User $user, $url, $key, $title, $reason, WP_REST_Request $req, $anonymous = false ) {
		global $wpdb;
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
		$akismet = self::akismet_check( $url . "\n" . $title, $reason, $anonymous ? '' : $user->user_email, $ua, $req );
		$ok      = $wpdb->insert(
			self::table(),
			[
				'kind'          => 'highlight',
				'user_id'       => $anonymous ? 0 : (int) $user->ID,
				'created_at'    => current_time( 'mysql', true ),
				'channel_input' => substr( $url, 0, 300 ),
				'channel_key'   => $key,
				'title'         => mb_substr( (string) $title, 0, 255 ),
				'reason'        => $reason,
				'email'         => '', // the account has it; don't copy it here
				'ip_hash'       => $anonymous ? '' : self::ip_hash(),
				'user_agent'    => $anonymous ? '' : $ua,
				'akismet'       => $akismet,
				'status'        => 'new', // Akismet is a label in the queue, never a silent filter (1.6.6)
				'anonymous'     => $anonymous ? 1 : 0,
			],
			[ '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ]
		);
		if ( $ok ) {
			self::notify_video( (int) $wpdb->insert_id, $user, $url, $title, $reason, $anonymous, $akismet );
		}
		return $ok;
	}

	/** A member's video suggestion (Highlights queue). */
	public static function notify_video( $id, WP_User $user, $url, $title, $reason, $anonymous, $akismet ) {
		$lines = [
			'A member suggested a video for the highlights.',
			'',
			'Video: ' . ( '' !== (string) $title ? $title : '(no title)' ),
			'Link: ' . $url,
			'From: ' . ( $anonymous ? 'A member (sent anonymously)' : sprintf( '%s (%s)', $user->display_name, $user->user_login ) ),
		];
		if ( '' !== trim( (string) $reason ) ) {
			$lines[] = 'Note: ' . $reason;
		}
		return self::notify( 'notify_videos', 'Video suggestion: ' . mb_strimwidth( (string) $title, 0, 90, '…' ), $lines, $akismet, [ 'tab' => 'highlights' ] );
	}

	/** A visitor's channel suggestion (Suggestions queue). */
	public static function notify_channel( $channel, $reason, $email, $cat, $akismet ) {
		$lines = [ 'A visitor suggested a channel for the network.', '', 'Channel: ' . $channel ];
		if ( '' !== (string) $cat ) {
			$lines[] = 'Category: ' . ( Scrim_Wall_Lineup::category_labels()[ $cat ] ?? $cat );
		}
		if ( '' !== trim( (string) $reason ) ) {
			$lines[] = 'Why: ' . $reason;
		}
		$lines[] = 'From: ' . ( '' !== (string) $email ? $email : 'no email given' );
		return self::notify( 'notify_channels', 'Channel suggestion: ' . mb_strimwidth( (string) $channel, 0, 90, '…' ), $lines, $akismet, [ 'tab' => 'suggestions' ] );
	}

	/** A message from the suggestion box (Suggestion box queue). */
	public static function notify_feedback( $msg, $akismet ) {
		$lines = [ 'Someone wrote in the suggestion box.', '', 'Message: ' . $msg ];
		return self::notify( 'notify_feedback', 'Suggestion box: ' . mb_strimwidth( (string) $msg, 0, 70, '…' ), $lines, $akismet, [ 'tab' => 'feedback' ] );
	}

	/**
	 * Email the site admin about something new in a queue, with a direct link to it
	 * (Channel Network, that tab, filtered to new). Each kind has its own on/off setting;
	 * the address is the site's admin email unless the 'scrim_wall_notify_email' filter changes it.
	 */
	private static function notify( $setting, $subject, array $lines, $akismet, array $queue ) {
		if ( ! Scrim_Wall_Settings::get( $setting ) ) {
			return false;
		}
		$to = (string) apply_filters( 'scrim_wall_notify_email', get_option( 'admin_email' ) );
		if ( ! is_email( $to ) ) {
			return false;
		}
		if ( 'spam' === $akismet ) {
			$lines[] = 'Akismet thinks this is spam.';
		}
		$lines[] = '';
		$lines[] = 'Review it:';
		$lines[] = add_query_arg( $queue + [ 'page' => Scrim_Wall_Admin::SLUG, 'status' => 'new' ], admin_url( 'admin.php' ) );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return wp_mail( $to, sprintf( '[%s] %s', $site, $subject ), implode( "\n", $lines ) );
	}

	/** A member deleted their account: keep the suggestion, drop the link to them. */
	public static function forget_user( $user_id ) {
		global $wpdb;
		$wpdb->update( self::table(), [ 'user_id' => 0, 'ip_hash' => '', 'user_agent' => '' ], [ 'user_id' => (int) $user_id ] );
	}

	/** Status counts for one kind ('channel' or 'highlight'). */
	public static function counts( $kind = 'channel' ) {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) n FROM $t WHERE kind = %s GROUP BY status", $kind ), OBJECT_K ); // phpcs:ignore
		$out  = array_fill_keys( self::STATUSES, 0 );
		foreach ( $rows as $s => $r ) {
			$out[ $s ] = (int) $r->n;
		}
		return $out;
	}

	public static function set_status( array $ids, $status, $note = '' ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		$n = 0;
		foreach ( array_map( 'absint', $ids ) as $id ) {
			$data = [ 'status' => $status, 'reviewed_at' => current_time( 'mysql', true ) ];
			if ( '' !== $note ) {
				$data['note'] = substr( sanitize_text_field( $note ), 0, 255 );
			}
			$n += (int) $wpdb->update( self::table(), $data, [ 'id' => $id ] );
		}
		return $n;
	}

	public static function delete( array $ids ) {
		global $wpdb;
		$n = 0;
		foreach ( array_map( 'absint', $ids ) as $id ) {
			$n += (int) $wpdb->delete( self::table(), [ 'id' => $id ] );
		}
		return $n;
	}

	/** Wipe IP hashes and user agents older than 30 days; delete spam older than 30 days. */
	public static function prune_personal_data() {
		global $wpdb;
		$t      = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET ip_hash = '', user_agent = '' WHERE created_at < %s AND (ip_hash <> '' OR user_agent <> '')", $cutoff ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE status = 'spam' AND created_at < %s", $cutoff ) ); // phpcs:ignore
	}

	public static function register_exporter( $exporters ) {
		$exporters['scrim-wall'] = [
			'exporter_friendly_name' => __( 'Channel suggestions', 'scrim' ),
			'callback'               => [ __CLASS__, 'export_personal_data' ],
		];
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['scrim-wall'] = [
			'eraser_friendly_name' => __( 'Channel suggestions', 'scrim' ),
			'callback'             => [ __CLASS__, 'erase_personal_data' ],
		];
		return $erasers;
	}

	public static function export_personal_data( $email, $page = 1 ) {
		global $wpdb;
		$t     = self::table();
		$user  = get_user_by( 'email', $email );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE email = %s OR ( user_id > 0 AND user_id = %d ) ORDER BY id", $email, $user ? $user->ID : 0 ) ); // phpcs:ignore
		$items = [];
		foreach ( $rows as $r ) {
			$items[] = [
				'group_id'    => 'scrim-wall',
				'group_label' => __( 'Channel and video suggestions', 'scrim' ),
				'item_id'     => 'cn-suggestion-' . $r->id,
				'data'        => [
					[ 'name' => __( 'Submitted', 'scrim' ), 'value' => $r->created_at . ' UTC' ],
					[ 'name' => 'highlight' === $r->kind ? __( 'Video', 'scrim' ) : __( 'Channel', 'scrim' ), 'value' => $r->channel_input ],
					[ 'name' => __( 'Reason', 'scrim' ), 'value' => $r->reason ],
					[ 'name' => __( 'Email', 'scrim' ), 'value' => $r->email ],
				],
			];
		}
		return [ 'data' => $items, 'done' => true ];
	}

	public static function erase_personal_data( $email, $page = 1 ) {
		global $wpdb;
		$t = self::table();
		$user = get_user_by( 'email', $email );
		$n    = (int) $wpdb->query( $wpdb->prepare( "UPDATE $t SET email = '', user_id = 0, ip_hash = '', user_agent = '' WHERE email = %s OR ( user_id > 0 AND user_id = %d )", $email, $user ? $user->ID : 0 ) ); // phpcs:ignore
		return [ 'items_removed' => $n > 0, 'items_retained' => false, 'messages' => [], 'done' => true ];
	}
}
