<?php
/**
 * FILE: card.php
 * PATH: network/wp-plugin/scrim/wall/templates/card.php
 *
 * One video card, shared by both feeds. Expects $scrim_wall_card:
 *   id, title, cat (category key), cat_label, ts (unix, for the Newest sort; 0 if n/a),
 *   avatar_channel (array for Scrim_Wall_Page::avatar_html), channel_name, channel_url,
 *   time_html (already escaped; '' for none), index (position in its feed, for image loading priority),
 *   note (optional; the curator's note on a highlight),
 *   thumb (optional, 1.29.0: the picture of a non-YouTube video; id is then "vimeo:ID").
 */

defined( 'ABSPATH' ) || exit;

// Any host (1.29.0): a card with a "vimeo:ID" id carries its thumb (highlights 1.29.0, stream cards from Vimeo channels 1.30.0).
[ $scrim_wall_prov, $scrim_wall_vid ] = Scrim_Wall_Highlights::provider_of( $scrim_wall_card['id'] );
$scrim_wall_watch = Scrim_Providers::watch_url( $scrim_wall_prov, $scrim_wall_vid );
[ $scrim_wall_img_sm, $scrim_wall_img_lg ] = Scrim_Providers::thumbs( $scrim_wall_prov, $scrim_wall_vid, $scrim_wall_card['thumb'] ?? '' );
$scrim_wall_load  = $scrim_wall_card['index'] < 4 ? 'loading="eager"' . ( 0 === $scrim_wall_card['index'] ? ' fetchpriority="high"' : '' ) : 'loading="lazy"';
?>
<li class="cn-card" data-cat="<?php echo esc_attr( $scrim_wall_card['cat'] ); ?>" data-ch="<?php echo esc_attr( $scrim_wall_card['channel_id'] ?? '' ); ?>" data-ts="<?php echo (int) $scrim_wall_card['ts']; ?>">
	<a class="cn-thumb" href="<?php echo esc_url( $scrim_wall_watch ); ?>" data-video="<?php echo esc_attr( $scrim_wall_card['id'] ); ?>" data-title="<?php echo esc_attr( $scrim_wall_card['title'] ); ?>" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true">
		<img src="<?php echo esc_url( $scrim_wall_img_sm ); ?>"<?php if ( 'youtube' === $scrim_wall_prov ) : ?> srcset="<?php echo esc_attr( $scrim_wall_img_sm . ' 320w, ' . $scrim_wall_img_lg . ' 480w' ); ?>"<?php endif; ?> sizes="(max-width: 599px) 168px, (max-width: 1100px) 50vw, 33vw" alt="" width="320" height="180" <?php echo $scrim_wall_load; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed strings. ?> decoding="async">
		<span class="cn-thumb-bg" style="--bg:url('<?php echo esc_url( $scrim_wall_img_sm ); ?>')"></span>
		<span class="cn-tag"><?php echo esc_html( $scrim_wall_card['cat_label'] ); ?></span>
		<span class="cn-play" aria-hidden="true"></span>
	</a>
	<?php if ( Scrim_Wall_Members::enabled() && 'youtube' === $scrim_wall_prov ) : // saving other hosts' videos: later ?>
		<button type="button" class="cn-save" aria-pressed="false" aria-label="<?php esc_attr_e( 'Save for later', 'scrim' ); ?>" data-video="<?php echo esc_attr( $scrim_wall_card['id'] ); ?>" data-title="<?php echo esc_attr( $scrim_wall_card['title'] ); ?>" data-channel-id="<?php echo esc_attr( $scrim_wall_card['channel_id'] ?? '' ); ?>" data-channel="<?php echo esc_attr( $scrim_wall_card['channel_name'] ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4.5L5 21V4a1 1 0 0 1 1-1z"/></svg></button>
	<?php endif; ?>
	<div class="cn-card-body">
		<?php echo Scrim_Wall_Page::avatar_html( $scrim_wall_card['avatar_channel'], 36, 'cn-avatar', $scrim_wall_card['index'] < 8 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
		<div class="cn-card-text">
			<h3 class="cn-card-title"><a href="<?php echo esc_url( $scrim_wall_watch ); ?>" data-video="<?php echo esc_attr( $scrim_wall_card['id'] ); ?>" data-title="<?php echo esc_attr( $scrim_wall_card['title'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $scrim_wall_card['title'] ); ?></a></h3>
			<?php if ( ! empty( $scrim_wall_card['note'] ) ) : ?>
				<p class="cn-hl-note"><?php echo esc_html( $scrim_wall_card['note'] ); ?></p>
			<?php endif; ?>
			<p class="cn-card-meta">
				<a class="cn-card-channel" href="<?php echo esc_url( $scrim_wall_card['channel_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $scrim_wall_card['channel_name'] ); ?></a>
				<?php if ( '' !== $scrim_wall_card['time_html'] ) : ?>
					<span class="cn-dot" aria-hidden="true">·</span>
					<?php echo $scrim_wall_card['time_html']; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the caller. ?>
				<?php endif; ?>
			</p>
		</div>
	</div>
</li>
