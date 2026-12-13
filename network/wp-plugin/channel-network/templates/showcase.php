<?php
/**
 * FILE: showcase.php
 * PATH: network/wp-plugin/channel-network/templates/showcase.php
 *
 * The Showcase section (1.18.0), just above Recently watched: hand-picked videos that show
 * off Scrim's overlays (Keith, 2026-12-12). Expects $cn_show (CN_Showcase::cards()) and
 * $cn_cats from templates/network.php.
 *
 * - A Scrim video (provider "file") is a card with its poster and credit; network.js opens it
 *   in the page's player, our own <video>, with its panes on top.
 * - A YouTube video is a normal card (templates/card.php); its panes play beside the player.
 * Without JavaScript a Scrim video's link plays the file itself.
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="cn-wrap cn-section cn-feed cn-showcase" id="cn-showcase" data-section="showcase" data-hide-empty aria-labelledby="cn-showcase-h">
	<div class="cn-stream-head">
		<div>
			<h2 class="cn-h2" id="cn-showcase-h"><?php esc_html_e( 'Showcase', 'channel-network' ); ?></h2>
			<p class="cn-sub"><?php esc_html_e( 'Videos with live overlays: panels that appear and move in time with the video.', 'channel-network' ); ?></p>
		</div>
	</div>
	<ol class="cn-grid">
		<?php foreach ( $cn_show as $cn_i => $sc ) :
			if ( 'youtube' === $sc['provider'] ) {
				$cn_ch   = [ 'name' => $sc['channel'], 'channelId' => $sc['channelId'] ?? '' ];
				$cn_card = [
					'id'             => $sc['id'],
					'title'          => $sc['title'],
					'cat'            => '',
					'channel_id'     => $sc['channelId'] ?? '',
					'cat_label'      => __( 'Showcase', 'channel-network' ),
					'ts'             => 0,
					'avatar_channel' => $cn_ch,
					'channel_name'   => $sc['channel'],
					'channel_url'    => '' !== ( $sc['channelId'] ?? '' ) ? 'https://www.youtube.com/channel/' . $sc['channelId'] : 'https://www.youtube.com/watch?v=' . $sc['id'],
					'time_html'      => '',
					'index'          => 20 + $cn_i,
				];
				include CN_DIR . 'templates/card.php';
				continue;
			}
			$cn_load = $cn_i < 4 ? 'eager' : 'lazy';
			?>
			<li class="cn-card cn-card--scrim" data-cat="" data-ts="0" data-provider="file">
				<a class="cn-thumb" href="<?php echo esc_url( $sc['src'] ); ?>" data-source="<?php echo esc_attr( $sc['id'] ); ?>" data-title="<?php echo esc_attr( $sc['title'] ); ?>" tabindex="-1" aria-hidden="true">
					<?php if ( '' !== $sc['poster'] ) : ?>
						<img src="<?php echo esc_url( $sc['poster'] ); ?>" alt="" width="320" height="180" loading="<?php echo esc_attr( $cn_load ); ?>" decoding="async">
						<span class="cn-thumb-bg" style="--bg:url('<?php echo esc_url( $sc['poster'] ); ?>')"></span>
					<?php endif; ?>
					<span class="cn-tag"><?php echo esc_html( $sc['stage'] ? __( 'Live overlays', 'channel-network' ) : __( 'Showcase', 'channel-network' ) ); ?></span>
					<span class="cn-play" aria-hidden="true"></span>
				</a>
				<div class="cn-card-body">
					<div class="cn-card-text">
						<h3 class="cn-card-title"><a href="<?php echo esc_url( $sc['src'] ); ?>" data-source="<?php echo esc_attr( $sc['id'] ); ?>" data-title="<?php echo esc_attr( $sc['title'] ); ?>"><?php echo esc_html( $sc['title'] ); ?></a></h3>
						<?php if ( '' !== $sc['credit'] ) : ?>
							<p class="cn-card-meta">
								<?php if ( '' !== $sc['creditUrl'] ) : ?>
									<a class="cn-card-credit" href="<?php echo esc_url( $sc['creditUrl'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $sc['credit'] ); ?></a>
								<?php else : ?>
									<span class="cn-card-credit"><?php echo esc_html( $sc['credit'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</div>
				</div>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
