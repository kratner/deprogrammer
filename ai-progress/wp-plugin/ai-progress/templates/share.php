<?php
/**
 * FILE: share.php
 * PATH: ai-progress/wp-plugin/ai-progress/templates/share.php
 *
 * The share row. Plain links work without JavaScript (Facebook, X, Bluesky); tracker.js adds
 * the native share sheet (phones: Instagram, WhatsApp, Messages...), Copy link, the Substack
 * copy-and-paste flow and "Save image for Instagram". Included with $aip_share_id set.
 */

defined( 'ABSPATH' ) || exit;

$aip_u = get_permalink( get_queried_object() );
$aip_t = AIP_Page::share_text();
$aip_links = [
	'facebook' => [ 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $aip_u ) ],
	'x'        => [ 'X', 'https://x.com/intent/post?text=' . rawurlencode( $aip_t ) . '&url=' . rawurlencode( $aip_u ) ],
	'bluesky'  => [ 'Bluesky', 'https://bsky.app/intent/compose?text=' . rawurlencode( $aip_t . ' ' . $aip_u ) ],
];
?>
<div class="act-share" data-act-share>
	<p class="act-share-label"><?php echo esc_html( $aip_share_label ?? __( 'Share this page', 'ai-progress' ) ); ?></p>
	<div class="act-share-row">
		<button type="button" class="act-sbtn act-sbtn-main" data-share="native" hidden><?php echo aip_icon( 'share' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e( 'Share', 'ai-progress' ); ?></span></button>
		<button type="button" class="act-sbtn" data-share="copy" hidden><?php echo aip_icon( 'link' ); // phpcs:ignore ?><span><?php esc_html_e( 'Copy link', 'ai-progress' ); ?></span></button>
		<?php foreach ( $aip_links as $k => $l ) : ?>
			<a class="act-sbtn" data-share="<?php echo esc_attr( $k ); ?>" href="<?php echo esc_url( $l[1] ); ?>" target="_blank" rel="noopener"><?php echo aip_icon( $k ); // phpcs:ignore ?><span><?php echo esc_html( $l[0] ); ?></span></a>
		<?php endforeach; ?>
		<button type="button" class="act-sbtn" data-share="substack" hidden><?php echo aip_icon( 'substack' ); // phpcs:ignore ?><span>Substack</span></button>
		<a class="act-sbtn" data-share="instagram" href="<?php echo esc_url( AIP_Page::image( 'ig' ) ); ?>" download="ai-progress-instagram.png"><?php echo aip_icon( 'instagram' ); // phpcs:ignore ?><span><?php esc_html_e( 'Image for Instagram', 'ai-progress' ); ?></span></a>
	</div>
	<p class="act-share-msg" role="status" aria-live="polite"></p>
</div>
