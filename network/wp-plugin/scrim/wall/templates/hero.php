<?php
/**
 * FILE: hero.php
 * PATH: network/wp-plugin/scrim/wall/templates/hero.php
 *
 * Scrim hero (kratner/planning #80): the first highlight as a full-screen, muted, looping
 * background video under the top bar, with a glass info pane on the stage. Works without
 * JavaScript (poster + pane, and the Watch button links to YouTube); the Scrim plugin's assets/scrim.js
 * adds the video, the controls and pausing; network.js's player opens the Watch button.
 *
 * Expects $cn_hero (CN_Page::hero()) from templates/network.php: a highlight card plus
 * provider "youtube", or (1.18.0) a Showcase card for a Scrim video (provider "file": src,
 * poster, credit, creditUrl).
 *
 * Since 1.29.0 a Vimeo highlight can be the hero too (provider "vimeo", id "vimeo:ID", its
 * player id in "video", its picture in "thumb"); data-video-id carries the player's own id.
 *
 * YouTube and Vimeo heroes are framed (class is-framed, scrim.css): the whole player, uncropped, with
 * the card, panes and controls below it, because YouTube's terms forbid anything on top of
 * its player. Scrim videos play in our own <video>, full-bleed, with panes on top.
 */

defined( 'ABSPATH' ) || exit;

$cn_h_prov  = (string) ( $cn_hero['provider'] ?? 'youtube' );
$cn_h_file  = 'file' === $cn_h_prov;
$cn_h_yt    = 'youtube' === $cn_h_prov;
// The player's own id (1.29.0): a Vimeo highlight's id is "vimeo:ID", its player wants ID.
$cn_h_vid   = $cn_h_file ? (string) $cn_hero['id'] : (string) ( $cn_hero['video'] ?? CN_Highlights::provider_of( $cn_hero['id'] )[1] );
$cn_h_img   = 'https://i.ytimg.com/vi/' . $cn_h_vid;
$cn_h_poster = $cn_h_file ? (string) $cn_hero['poster'] : ( $cn_h_yt ? $cn_h_img . '/hqdefault.jpg' : Scrim_Providers::thumbs( $cn_h_prov, $cn_h_vid, $cn_hero['thumb'] ?? '' )[1] );
$cn_h_watch = $cn_h_file ? (string) $cn_hero['src'] : CN_Highlights::watch_url( $cn_hero['id'] );
$cn_h_framed = ! Scrim_Model::overlays_ok( $cn_h_prov );
// The Watch button opens the page's player: data-video for YouTube, data-source for a Scrim video.
$cn_h_open  = $cn_h_file ? 'data-source="' . esc_attr( $cn_hero['id'] ) . '"' : 'data-video="' . esc_attr( $cn_hero['id'] ) . '"';
$cn_h_lang  = strtolower( substr( (string) get_locale(), 0, 2 ) ) ?: 'en';
// The stage's info card settings (Scrim Studio): blank text keeps the default.
$cn_h_info  = CN_Page::hero_info();
$cn_h_txt   = static fn( $k, $def ) => '' !== (string) ( $cn_h_info[ $k ] ?? '' ) ? (string) $cn_h_info[ $k ] : $def;
$cn_h_place = 'custom' === ( $cn_h_info['place'] ?? '' );
$cn_h_title = $cn_h_txt( 'title', $cn_hero['title'] );
$cn_h_note  = $cn_h_txt( 'note', $cn_hero['note'] );
?>
<section class="scrim-hero<?php echo $cn_h_framed ? ' is-framed' : ''; ?>" id="cn-hero" data-scrim-hero data-provider="<?php echo esc_attr( $cn_h_prov ); ?>" data-video-id="<?php echo esc_attr( $cn_h_vid ); ?>"<?php if ( $cn_h_file ) : ?> data-src="<?php echo esc_url( $cn_hero['src'] ); ?>" data-poster="<?php echo esc_url( $cn_h_poster ); ?>"<?php endif; ?> data-title="<?php echo esc_attr( $cn_hero['title'] ); ?>" data-scrim-yield-to=".cn-player" data-captions="<?php echo esc_attr( $cn_hero['captions'] ?? CN_Page::hero_captions() ); ?>" data-cc-guard="<?php echo esc_attr( CN_Settings::get( 'hero_cc_guard' ) ); ?>" data-lang="<?php echo esc_attr( $cn_h_lang ); ?>"<?php echo current_user_can( 'manage_options' ) ? ' data-scrim-editor' : ''; ?> aria-labelledby="cn-hero-h">
	<div class="scrim-hero-media" aria-hidden="true">
		<img class="scrim-hero-ambient" src="<?php echo esc_url( $cn_h_poster ); ?>" alt="" width="480" height="360" decoding="async">
		<div class="scrim-hero-frame">
		<?php if ( ! $cn_h_yt ) : ?>
		<img class="scrim-hero-poster" src="<?php echo esc_url( $cn_h_poster ); ?>" alt="" width="1280" height="720" fetchpriority="high" decoding="async">
		<?php else : ?>
		<img class="scrim-hero-poster" src="<?php echo esc_url( $cn_h_img . '/hqdefault.jpg' ); ?>" srcset="<?php echo esc_attr( $cn_h_img . '/hqdefault.jpg 480w, ' . $cn_h_img . '/sddefault.jpg 640w, ' . $cn_h_img . '/maxresdefault.jpg 1280w' ); ?>" sizes="100vw" alt="" width="1280" height="720" fetchpriority="high" decoding="async" onerror="this.removeAttribute('srcset')">
		<?php endif; ?>
		<div class="scrim-hero-player" data-scrim-player></div>
		</div>
		<div class="scrim-hero-shade"></div>
	</div>

	<div class="scrim-stage" data-scrim-stage>
		<article class="scrim-pane scrim-pane--info<?php echo $cn_h_place ? ' is-placed' : ''; ?><?php echo (float) ( $cn_h_info['at'] ?? 0 ) > 0 ? ' is-timed-off' : ''; ?>" data-pane="info" data-scrim-guard data-cat="<?php echo esc_attr( $cn_hero['cat'] ); ?>"<?php
			if ( $cn_h_place ) {
				printf( ' style="--x:%s;--y:%s;--w:%s"', esc_attr( (float) ( $cn_h_info['x'] ?? 0 ) ), esc_attr( (float) ( $cn_h_info['y'] ?? 50 ) ), esc_attr( (float) ( $cn_h_info['w'] ?? 45 ) ) );
			}
			echo false === ( $cn_h_info['show'] ?? true ) ? ' hidden' : '';
		?>>
			<span class="scrim-pane-sheen" aria-hidden="true"></span>
			<?php $cn_h_kick = $cn_h_txt( 'kicker', $cn_h_file ? (string) CN_Settings::get( 'showcase_kicker' ) : __( 'Highlighted', 'channel-network' ) . ( '' !== $cn_hero['cat'] ? ' · ' . $cn_hero['cat_label'] : '' ) ); ?>
			<p class="scrim-pane-kicker"<?php echo '' === $cn_h_kick ? ' hidden' : ''; ?>><?php echo esc_html( $cn_h_kick ); ?></p>
			<h2 class="scrim-pane-title" id="cn-hero-h"><a href="<?php echo esc_url( $cn_h_watch ); ?>" <?php echo $cn_h_open; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?> data-title="<?php echo esc_attr( $cn_hero['title'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $cn_h_title ); ?></a></h2>
			<p class="scrim-pane-note"<?php echo '' === $cn_h_note ? ' hidden' : ''; ?>><?php echo esc_html( $cn_h_note ); ?></p>
			<p class="scrim-pane-meta">
				<?php if ( $cn_h_file ) : ?>
					<?php if ( '' !== $cn_hero['credit'] ) : ?>
						<?php if ( '' !== $cn_hero['creditUrl'] ) : ?><a href="<?php echo esc_url( $cn_hero['creditUrl'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $cn_hero['credit'] ); ?></a><?php else : ?><span><?php echo esc_html( $cn_hero['credit'] ); ?></span><?php endif; ?>
					<?php endif; ?>
				<?php else : ?>
				<?php echo CN_Page::avatar_html( $cn_hero['avatar_channel'], 28, 'cn-avatar cn-avatar-sm', true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
				<a href="<?php echo esc_url( $cn_hero['channel_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $cn_hero['channel_name'] ); ?></a>
				<?php endif; ?>
			</p>
			<div class="scrim-pane-actions">
				<a class="scrim-btn scrim-btn-primary" href="<?php echo esc_url( $cn_h_watch ); ?>" <?php echo $cn_h_open; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?> data-title="<?php echo esc_attr( $cn_hero['title'] ); ?>" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l12-7.5z"/></svg><span class="scrim-btn-label"><?php echo esc_html( $cn_h_txt( 'button', ( ! empty( $cn_hero['silent'] ) ? __( 'Watch', 'channel-network' ) : __( 'Watch with sound', 'channel-network' ) ) ) ); ?></span></a>
			</div>
		</article>
	</div>
	<?php $cn_h_stage = CN_Page::hero_stage(); if ( $cn_h_stage ) : ?>
		<script type="application/json" data-scrim-stage-doc><?php echo wp_json_encode( $cn_h_stage, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON with < and & escaped. ?></script>
	<?php endif; ?>

	<div class="scrim-hero-controls" data-scrim-guard>
		<button type="button" class="scrim-ctl scrim-ctl-cc" data-scrim-cc<?php echo $cn_h_file ? ' hidden' : ''; ?> aria-pressed="false" aria-label="<?php esc_attr_e( 'Captions', 'channel-network' ); ?>">
			<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M10.5 10.2a2.4 2.4 0 1 0 0 3.6M17 10.2a2.4 2.4 0 1 0 0 3.6"/></svg>
		</button>
		<button type="button" class="scrim-ctl" data-scrim-sound aria-pressed="false" data-label-on="<?php esc_attr_e( 'Turn sound on', 'channel-network' ); ?>" data-label-off="<?php esc_attr_e( 'Turn sound off', 'channel-network' ); ?>" aria-label="<?php esc_attr_e( 'Turn sound on', 'channel-network' ); ?>">
			<svg class="off" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="m23 9-6 6M17 9l6 6"/></svg>
			<svg class="on" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/></svg>
		</button>
		<button type="button" class="scrim-ctl" data-scrim-pause aria-pressed="false" data-label-pause="<?php esc_attr_e( 'Pause background video', 'channel-network' ); ?>" data-label-play="<?php esc_attr_e( 'Play background video', 'channel-network' ); ?>" aria-label="<?php esc_attr_e( 'Pause background video', 'channel-network' ); ?>">
			<svg class="off" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14M16 5v14"/></svg>
			<svg class="on" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l12-7.5z"/></svg>
		</button>
	</div>

	<a class="scrim-hero-next" href="#cn-main" aria-label="<?php esc_attr_e( 'Skip to the videos below', 'channel-network' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>
</section>
