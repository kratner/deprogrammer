<?php
/**
 * FILE: share.php
 * PATH: ice-detention/wp-plugin/ice-detention/templates/share.php
 *
 * The share row. Plain links work without JavaScript (Facebook, X, Bluesky); tracker.js adds
 * the native share sheet (phones: Instagram, WhatsApp, Messages...), Copy link, the Substack
 * copy-and-paste flow and "Save image for Instagram". Included with $icd_share_id set.
 */

defined( 'ABSPATH' ) || exit;

$icd_u = get_permalink( get_queried_object() );
$icd_t = ICD_Page::share_text();
$icd_links = [
	'facebook' => [ 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $icd_u ) ],
	'x'        => [ 'X', 'https://x.com/intent/post?text=' . rawurlencode( $icd_t ) . '&url=' . rawurlencode( $icd_u ) ],
	'bluesky'  => [ 'Bluesky', 'https://bsky.app/intent/compose?text=' . rawurlencode( $icd_t . ' ' . $icd_u ) ],
];
?>
<div class="act-share" data-act-share>
	<p class="act-share-label"><?php echo esc_html( $icd_share_label ?? __( 'Share this page', 'ice-detention' ) ); ?></p>
	<div class="act-share-row">
		<button type="button" class="act-sbtn act-sbtn-main" data-share="native" hidden><?php echo icd_icon( 'share' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e( 'Share', 'ice-detention' ); ?></span></button>
		<button type="button" class="act-sbtn" data-share="copy" hidden><?php echo icd_icon( 'link' ); // phpcs:ignore ?><span><?php esc_html_e( 'Copy link', 'ice-detention' ); ?></span></button>
		<?php foreach ( $icd_links as $k => $l ) : ?>
			<a class="act-sbtn" data-share="<?php echo esc_attr( $k ); ?>" href="<?php echo esc_url( $l[1] ); ?>" target="_blank" rel="noopener"><?php echo icd_icon( $k ); // phpcs:ignore ?><span><?php echo esc_html( $l[0] ); ?></span></a>
		<?php endforeach; ?>
		<button type="button" class="act-sbtn" data-share="substack" hidden><?php echo icd_icon( 'substack' ); // phpcs:ignore ?><span>Substack</span></button>
		<a class="act-sbtn" data-share="instagram" href="<?php echo esc_url( ICD_Page::image( 'ig' ) ); ?>" download="ice-detention-instagram.png"><?php echo icd_icon( 'instagram' ); // phpcs:ignore ?><span><?php esc_html_e( 'Image for Instagram', 'ice-detention' ); ?></span></a>
	</div>
	<p class="act-share-msg" role="status" aria-live="polite"></p>
</div>
