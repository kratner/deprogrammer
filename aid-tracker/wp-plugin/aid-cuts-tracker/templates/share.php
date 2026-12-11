<?php
/**
 * FILE: share.php
 * PATH: aid-tracker/wp-plugin/aid-cuts-tracker/templates/share.php
 *
 * The share row. Plain links work without JavaScript (Facebook, X, Bluesky); tracker.js adds
 * the native share sheet (phones: Instagram, WhatsApp, Messages...), Copy link, the Substack
 * copy-and-paste flow and "Save image for Instagram". Included with $act_share_id set.
 */

defined( 'ABSPATH' ) || exit;

$act_u = get_permalink( get_queried_object() );
$act_t = ACT_Page::share_text();
$act_links = [
	'facebook' => [ 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $act_u ) ],
	'x'        => [ 'X', 'https://x.com/intent/post?text=' . rawurlencode( $act_t ) . '&url=' . rawurlencode( $act_u ) ],
	'bluesky'  => [ 'Bluesky', 'https://bsky.app/intent/compose?text=' . rawurlencode( $act_t . ' ' . $act_u ) ],
];
?>
<div class="act-share" data-act-share>
	<p class="act-share-label"><?php esc_html_e( 'Share the tracker', 'aid-cuts-tracker' ); ?></p>
	<div class="act-share-row">
		<button type="button" class="act-sbtn act-sbtn-main" data-share="native" hidden><?php echo act_icon( 'share' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e( 'Share', 'aid-cuts-tracker' ); ?></span></button>
		<button type="button" class="act-sbtn" data-share="copy" hidden><?php echo act_icon( 'link' ); // phpcs:ignore ?><span><?php esc_html_e( 'Copy link', 'aid-cuts-tracker' ); ?></span></button>
		<?php foreach ( $act_links as $k => $l ) : ?>
			<a class="act-sbtn" data-share="<?php echo esc_attr( $k ); ?>" href="<?php echo esc_url( $l[1] ); ?>" target="_blank" rel="noopener"><?php echo act_icon( $k ); // phpcs:ignore ?><span><?php echo esc_html( $l[0] ); ?></span></a>
		<?php endforeach; ?>
		<button type="button" class="act-sbtn" data-share="substack" hidden><?php echo act_icon( 'substack' ); // phpcs:ignore ?><span>Substack</span></button>
		<a class="act-sbtn" data-share="instagram" href="<?php echo esc_url( ACT_Page::image( 'ig' ) ); ?>" download="aid-cuts-tracker-instagram.png"><?php echo act_icon( 'instagram' ); // phpcs:ignore ?><span><?php esc_html_e( 'Image for Instagram', 'aid-cuts-tracker' ); ?></span></a>
	</div>
	<p class="act-share-msg" role="status" aria-live="polite"></p>
</div>
