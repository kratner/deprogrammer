<?php
/**
 * FILE: class-scrim-wall-settings.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-settings.php
 *
 * Settings, stored in one option (cn_settings). The YouTube Data API key can instead be
 * defined in wp-config.php as SCRIM_WALL_YT_API_KEY, which keeps it out of the database; the
 * constant wins when both are set.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Settings {

	const OPTION = 'scrim_wall_settings';

	public static function defaults() {
		return [
			'source'          => 'auto', // auto = Data API when a key is set, else RSS. Or 'rss' / 'api'.
			'api_key'         => '',
			'refresh_minutes' => 30,
			'per_channel'     => 5,      // most videos any one channel gets in the stream (the top-weighted channel)
			'habit_strength'  => 10,     // ×0.1: how much the site owner's viewing habits outweigh recency (0 = newest first)
			'max_age_days'    => 7,      // older videos drop out of the stream
			'exclude_shorts'  => 1,
			'hero'            => 1,      // Scrim hero: first highlight as a full-screen background video
			'hero_source'     => 'highlight', // 1.18.0: highlight (first highlight; YouTube = framed) or showcase (first Showcase video)
			'showcase_kicker' => 'Showcase · Scrim overlays', // 1.19.1: the label over a Showcase video's title (configurable; this is the default)
			'credit_optin'    => 0,      // "Made with Scrim · A Four Ounces project" in the footer: shown only after an admin ticks
			                             // Settings → Footer credit (1.33.5: a new key, so no value stored before the opt-in counts)
			'hero_captions'   => 'on',   // Scrim captions: on (shown, framed to stay visible) / viewer (YouTube's default) / off
			'hero_cc_guard'   => 'move', // panels covering captions: move (clear them) / allow (creator accepts the overlap)
			'field_guide'     => 0,      // "Know the hooks before you watch" section; on hold
			'members_enabled' => 0,      // member sign-in (Google / email link), follows, saves
			'notify_videos'   => 1,      // email the site admin when a member suggests a video (1.13.1)
			'notify_channels' => 1,      // … when a visitor suggests a channel (1.13.2)
			'notify_feedback' => 1,      // … when someone writes in the suggestion box (1.13.2)
			'support_url'      => '',    // Ko-fi (or other) support page; empty = no support links
			'contact_url'      => '',    // the suggestion box's "Want to talk?" link: https address or mailto:; empty = no link
			'google_client_id' => '',    // OAuth client for Google sign-in; empty = Site Kit's Sign in with Google client
			// 1.28.0: the wall's brand, moved here from the theme's Customize → Brand.
			'wall_name'        => '',    // what the wall calls itself; empty = the host's name, else the site title
			'logo'             => 0,     // attachment ids; empty = the host's logo for that slot, else the Site Logo
			'logo_dark'        => 0,
			'logo_mark'        => 0,
		];
	}

	public static function all() {
		$saved = get_option( self::OPTION, [] );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : [] );
		unset( $all['credit'] ); // before 1.33.5; never read, so an old value can't show the credit
		return $all;
	}

	public static function get( $key ) {
		if ( 'credit' === $key ) {
			$key = 'credit_optin'; // the old name, still asked for by the Scrim theme
		}
		$all = self::all();
		$v   = $all[ $key ] ?? null;
		if ( in_array( $key, [ 'refresh_minutes', 'per_channel', 'max_age_days', 'exclude_shorts', 'habit_strength', 'field_guide', 'members_enabled', 'hero', 'credit_optin', 'notify_videos', 'notify_channels', 'notify_feedback' ], true ) ) {
			$v = (int) $v;
		}
		if ( 'refresh_minutes' === $key ) {
			$v = max( 15, $v ); // keep well inside the Data API's free quota
		}
		return $v;
	}

	public static function api_key() {
		if ( defined( 'SCRIM_WALL_YT_API_KEY' ) && SCRIM_WALL_YT_API_KEY ) {
			return (string) SCRIM_WALL_YT_API_KEY;
		}
		return (string) self::get( 'api_key' );
	}

	/** The source actually used: 'api' or 'rss'. */
	public static function effective_source() {
		$s = self::get( 'source' );
		if ( 'api' === $s || ( 'auto' === $s && '' !== self::api_key() ) ) {
			return '' !== self::api_key() ? 'api' : 'rss';
		}
		return 'rss';
	}

	/** A contact link: an https address, or an email address (stored as mailto:). '' when neither. */
	public static function contact( $raw ) {
		$raw   = trim( $raw );
		$email = sanitize_email( preg_replace( '/^mailto:/i', '', $raw ) );
		if ( '' !== $email && is_email( $email ) ) {
			return 'mailto:' . $email;
		}
		$url = esc_url_raw( $raw, [ 'https' ] );
		return 0 === strpos( $url, 'https://' ) && str_contains( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) ? $url : '';
	}

	public static function sanitize( $input ) {
		$d   = self::defaults();
		$out = self::all();
		$out['source']          = in_array( $input['source'] ?? '', [ 'auto', 'rss', 'api' ], true ) ? $input['source'] : $d['source'];
		$out['refresh_minutes'] = max( 15, min( 1440, absint( $input['refresh_minutes'] ?? $d['refresh_minutes'] ) ) );
		$out['per_channel']     = max( 1, min( 15, absint( $input['per_channel'] ?? $d['per_channel'] ) ) );
		$out['max_age_days']    = max( 1, min( 60, absint( $input['max_age_days'] ?? $d['max_age_days'] ) ) );
		$out['habit_strength']  = max( 0, min( 30, absint( $input['habit_strength'] ?? $d['habit_strength'] ) ) );
		$out['exclude_shorts']  = empty( $input['exclude_shorts'] ) ? 0 : 1;
		$out['field_guide']     = empty( $input['field_guide'] ) ? 0 : 1;
		$out['hero']            = empty( $input['hero'] ) ? 0 : 1;
		$out['showcase_kicker'] = isset( $input['showcase_kicker'] ) ? mb_substr( sanitize_text_field( (string) $input['showcase_kicker'] ), 0, 60 ) : $d['showcase_kicker'];
		$out['hero_source']     = in_array( $input['hero_source'] ?? '', [ 'highlight', 'showcase' ], true ) ? $input['hero_source'] : $d['hero_source'];
		$out['credit_optin']    = empty( $input['credit_optin'] ) ? 0 : 1; // only the Settings checkbox (or an admin's settings call) sets it
		$out['hero_captions']   = in_array( $input['hero_captions'] ?? '', [ 'on', 'viewer', 'off' ], true ) ? $input['hero_captions'] : $d['hero_captions'];
		$out['hero_cc_guard']   = in_array( $input['hero_cc_guard'] ?? '', [ 'move', 'allow' ], true ) ? $input['hero_cc_guard'] : $d['hero_cc_guard'];
		$out['members_enabled'] = empty( $input['members_enabled'] ) ? 0 : 1;
		$out['notify_videos']   = empty( $input['notify_videos'] ) ? 0 : 1;
		$out['notify_channels'] = empty( $input['notify_channels'] ) ? 0 : 1;
		$out['notify_feedback'] = empty( $input['notify_feedback'] ) ? 0 : 1;
		$sup = esc_url_raw( trim( (string) ( $input['support_url'] ?? '' ) ), [ 'https' ] );
		$out['support_url'] = 0 === strpos( $sup, 'https://' ) ? $sup : '';
		$out['contact_url'] = self::contact( (string) ( $input['contact_url'] ?? $out['contact_url'] ) );
		// The intro is the wall page's content, not an option (1.26.0): written there, never stored here.
		if ( isset( $input['intro'] ) ) {
			Scrim_Wall_Page::set_intro( (string) $input['intro'] );
		}
		unset( $out['intro'] );
		$out['wall_name'] = isset( $input['wall_name'] ) ? mb_substr( sanitize_text_field( (string) $input['wall_name'] ), 0, 60 ) : $out['wall_name'];
		foreach ( [ 'logo', 'logo_dark', 'logo_mark' ] as $k ) {
			if ( isset( $input[ $k ] ) ) {
				$id        = absint( $input[ $k ] );
				$out[ $k ] = $id && wp_attachment_is_image( $id ) ? $id : 0;
			}
		}
		// The wall page is the page carrying the _cn_network_page marker, not an option (1.28.0).
		if ( isset( $input['wall_page'] ) ) {
			Scrim_Wall_Page::set_page_id( absint( $input['wall_page'] ) );
		}
		unset( $out['wall_page'] );
		$gid = trim( (string) ( $input['google_client_id'] ?? '' ) );
		$out['google_client_id'] = preg_match( '/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', $gid ) ? $gid : '';
		// An empty key field means "keep the saved key"; a lone "-" clears it.
		$key = trim( (string) ( $input['api_key'] ?? '' ) );
		if ( '-' === $key ) {
			$out['api_key'] = '';
		} elseif ( '' !== $key ) {
			$out['api_key'] = preg_replace( '/[^A-Za-z0-9_\-]/', '', $key );
		}
		return $out;
	}
}
