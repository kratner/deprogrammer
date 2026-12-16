<?php
/**
 * FILE: page.php
 * PATH: ai-progress/wp-plugin/ai-progress/templates/page.php
 *
 * Full-page template for AI Progress to 2031. Every figure comes from data/progress.json
 * (built from ai-progress/data/eci.json). The page reads fully without JavaScript; page.js
 * draws the chart into the empty .act-viz container. Classes reuse the Aid Cuts Tracker's
 * act- styles (copied into assets/page.css) so the two pages look like one set.
 */

defined( 'ABSPATH' ) || exit;

require_once AIP_DIR . 'includes/icons.php';

$aip      = AIP_Page::data();
$kofi     = AIP_Page::support_url();
$src      = $aip['source'] ?? [];
$tr       = $aip['trend'] ?? [];
$sc       = $aip['scenarios'] ?? [];
$aip_page = get_queried_object();
$intro    = trim( (string) $aip_page->post_content );
$r        = static fn( $v ) => number_format_i18n( round( (float) $v ) );
$f1       = static fn( $v ) => number_format_i18n( (float) $v, 1 );
$mon      = static fn( $ym ) => $ym ? date_i18n( 'M Y', strtotime( $ym . '-15' ) ) : __( 'after 2031', 'ai-progress' );
$d        = static fn( $s ) => $s ? date_i18n( 'j M Y', strtotime( $s ) ) : '';
$keys     = [ 'fade', 'hold', 'accelerate', 'takeoff' ];
$data_hub = get_page_by_path( 'data' );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<script>/* Same light/dark choice as the Deprogramming page, applied before first paint. */try{var t=localStorage.getItem('cn-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);}catch(e){}</script>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'act aip' ); ?>>
<?php wp_body_open(); ?>
<a class="act-skip" href="#act-main"><?php esc_html_e( 'Skip to content', 'ai-progress' ); ?></a>

<?php
// The site's shared parts (logo, menu, footer credit), when the Scrim theme provides them (#110).
$site_menu    = (string) apply_filters( 'scrim_site_menu', '' );
$site_section = apply_filters( 'scrim_site_section', null ); // [ label, url ]: where this page sits in the site's menu.
$site_logo = apply_filters( 'scrim_site_logo', null );
$site_logo = is_array( $site_logo ) && ! empty( $site_logo['light'] ) ? $site_logo : [
	'light' => AIP_URL . 'assets/logo/logo-light.svg',
	'dark'  => AIP_URL . 'assets/logo/logo-dark.svg',
	'mark'  => AIP_URL . 'assets/logo/mark.svg',
];
?>
<header class="act-top<?php echo '' !== $site_menu ? ' act-top--site' : ''; ?>">
	<div class="act-wrap act-top-row">
		<div class="act-brand">
			<a class="act-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<img class="act-logo-light" src="<?php echo esc_url( $site_logo['light'] ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" width="137" height="34">
				<img class="act-logo-dark" src="<?php echo esc_url( $site_logo['dark'] ?: $site_logo['light'] ); ?>" alt="" aria-hidden="true" width="137" height="34">
				<img class="act-logo-mark" src="<?php echo esc_url( $site_logo['mark'] ?: $site_logo['light'] ); ?>" alt="" aria-hidden="true" width="34" height="34">
			</a>
			<span class="act-brand-sep" aria-hidden="true">/</span>
			<?php if ( is_array( $site_section ) && ! empty( $site_section['label'] ) ) : ?>
				<a class="act-crumb" href="<?php echo esc_url( $site_section['url'] ); ?>"><?php echo esc_html( $site_section['label'] ); ?></a>
			<?php elseif ( $data_hub && 'publish' === $data_hub->post_status ) : ?>
				<a class="act-crumb" href="<?php echo esc_url( get_permalink( $data_hub ) ); ?>"><?php esc_html_e( 'Data', 'ai-progress' ); ?></a>
			<?php else : ?>
				<span class="act-crumb"><?php esc_html_e( 'Data', 'ai-progress' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="act-top-actions">
			<?php echo $site_menu; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
			<a class="act-pill act-pill-wall" href="<?php echo esc_url( home_url( '/network/' ) ); ?>" aria-label="<?php esc_attr_e( 'Video wall: the Deprogramming network', 'ai-progress' ); ?>"><?php echo aip_icon( 'video' ); // phpcs:ignore ?><span><?php esc_html_e( 'Video wall', 'ai-progress' ); ?></span></a>
			<a class="act-pill act-pill-tip" href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="topbar"><?php echo aip_icon( 'kofi' ); // phpcs:ignore ?><span><?php esc_html_e( 'Tip', 'ai-progress' ); ?></span></a>
			<a class="act-pill" href="#act-share-end" data-act-share-top><?php echo aip_icon( 'share' ); // phpcs:ignore ?><span><?php esc_html_e( 'Share', 'ai-progress' ); ?></span></a>
			<button type="button" class="act-theme" aria-label="<?php esc_attr_e( 'Switch light or dark', 'ai-progress' ); ?>" hidden>
				<svg class="act-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9A7 7 0 0 1 12 3z"/></svg><svg class="act-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="currentColor"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
			</button>
		</div>
	</div>
</header>

<main id="act-main" class="act-wrap">

	<section class="act-hero">
		<p class="act-kicker"><?php esc_html_e( 'Anthropic\'s capability index, 2024 to 2031', 'ai-progress' ); ?></p>
		<h1 class="act-h1"><?php echo esc_html( get_the_title( $aip_page ) ); ?></h1>
		<p class="act-lede">
			<?php if ( $intro ) : ?>
				<?php echo esc_html( wp_strip_all_tags( $intro ) ); ?>
			<?php else : ?>
				<?php
				printf(
					/* translators: 1: slope before, 2: slope after, 3: hold end, 4: takeoff end, rounded down to a hundred */
					esc_html__( 'Anthropic, the company behind Claude, scores its models on one combined capability index. Its own chart shows the index rising %1$s points a year until October 2025, then %2$s a year since: more than twice as fast. Here is that trend carried forward month by month to December 2031. If the newer pace holds, the index reaches about %3$s. If AI learns to build better AI and progress takes off, it could pass %4$s.', 'ai-progress' ),
					esc_html( $f1( $tr['slope_before'] ?? 0 ) ),
					'<strong>' . esc_html( $f1( $tr['slope_after'] ?? 0 ) ) . '</strong>',
					'<strong>' . esc_html( $r( $sc['hold']['end'] ?? 0 ) ) . '</strong>',
					'<strong>' . esc_html( $r( floor( (float) ( $sc['takeoff']['end'] ?? 0 ) / 100 ) * 100 ) ) . '</strong>'
				);
				?>
			<?php endif; ?>
		</p>

		<div class="act-tiles">
			<?php foreach ( $keys as $k ) : ?>
				<div class="act-tile aip-tile-<?php echo esc_attr( $k ); ?>">
					<p class="act-tile-label">
						<?php
						/* translators: %s: scenario name */
						echo esc_html( sprintf( 'takeoff' === $k ? __( 'Dec 2031 if AI %s', 'ai-progress' ) : __( 'Dec 2031 if the pace %s', 'ai-progress' ), strtolower( $sc[ $k ]['label'] ?? '' ) ) );
						?>
					</p>
					<p class="act-tile-num"><?php echo esc_html( $r( $sc[ $k ]['end'] ?? 0 ) ); ?></p>
					<p class="act-tile-note">
						<?php if ( 'hold' === $k ) : ?>
							<?php
							printf(
								/* translators: 1: low, 2: high */
								esc_html__( 'Range %1$s to %2$s from the report\'s own uncertainty on the speed-up.', 'ai-progress' ),
								esc_html( $r( $sc['hold']['end_low'] ?? 0 ) ),
								esc_html( $r( $sc['hold']['end_high'] ?? 0 ) )
							);
							?>
						<?php elseif ( 'fade' === $k ) : ?>
							<?php esc_html_e( 'The speed-up was a one-off and the old pace returns.', 'ai-progress' ); ?>
						<?php elseif ( 'takeoff' === $k ) : ?>
							<?php esc_html_e( 'A what-if: AI builds better AI, and the pace doubles every year.', 'ai-progress' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'The same jump in speed happens again every two years.', 'ai-progress' ); ?>
						<?php endif; ?>
					</p>
				</div>
			<?php endforeach; ?>
			<div class="act-tile aip-tile-now">
				<p class="act-tile-label"><?php esc_html_e( 'Where the trend stands now', 'ai-progress' ); ?></p>
				<p class="act-tile-num"><?php echo esc_html( $r( $tr['now'] ?? 0 ) ); ?></p>
				<p class="act-tile-note">
					<?php
					printf(
						/* translators: %s: date */
						esc_html__( 'The fitted trend at the newest model on the chart, %s. It was about 124 in early 2024.', 'ai-progress' ),
						esc_html( $d( $tr['now_date'] ?? '' ) )
					);
					?>
				</p>
			</div>
		</div>
		<?php $aip_share_label = __( 'Share this page', 'ai-progress' ); include AIP_DIR . 'templates/share.php'; ?>
	</section>

	<section class="act-section" aria-labelledby="aip-chart-h">
		<h2 id="aip-chart-h"><?php esc_html_e( 'Four paths to 2031', 'ai-progress' ); ?></h2>
		<p class="aip-plain"><strong><?php esc_html_e( 'What is the score?', 'ai-progress' ); ?></strong> <?php esc_html_e( 'Think of it as a report card for AI. Anthropic gives its AI models about 200 different tests, like science problems, puzzles and general knowledge, and rolls the results into one number. A higher number means the AI can solve harder problems. It isn\'t out of 100, and a score twice as high doesn\'t mean twice as smart.', 'ai-progress' ); ?></p>
		<div class="aip-view" hidden>
			<div class="act-seg" role="group" aria-label="<?php esc_attr_e( 'Chart view', 'ai-progress' ); ?>">
				<button type="button" data-aip-scale="log" aria-pressed="true"><?php esc_html_e( 'Fit all four', 'ai-progress' ); ?></button>
				<button type="button" data-aip-scale="linear" aria-pressed="false"><?php esc_html_e( 'True height', 'ai-progress' ); ?></button>
			</div>
			<p class="aip-view-note" data-aip-note="log"><?php esc_html_e( 'This view squeezes the top of the chart so all four lines are easy to see (a log scale).', 'ai-progress' ); ?></p>
			<p class="aip-view-note" data-aip-note="linear" hidden><?php esc_html_e( 'This view shows the real heights. "Takes off" makes the hockey-stick shape: flat, then almost straight up.', 'ai-progress' ); ?></p>
		</div>
		<div class="act-viz aip-chart" data-aip-chart aria-hidden="true"></div>
		<ul class="aip-key">
			<li><span class="aip-sw aip-sw-model"></span><?php esc_html_e( 'Model score', 'ai-progress' ); ?></li>
			<li><span class="aip-sw aip-sw-trend"></span><?php esc_html_e( 'Fitted trend', 'ai-progress' ); ?></li>
			<?php foreach ( $keys as $k ) : ?>
				<li><span class="aip-sw aip-sw-<?php echo esc_attr( $k ); ?>"></span><?php echo esc_html( $sc[ $k ]['label'] ?? '' ); ?></li>
			<?php endforeach; ?>
		</ul>
		<p class="act-sub aip-howto"><?php esc_html_e( 'Dots are real models as scored on Anthropic\'s chart (hollow: not its best at the time). The solid line through them is the report\'s fitted trend. Everything after November 2026 is a projection. The shaded band is the range on the "holds" path.', 'ai-progress' ); ?></p>
	</section>

	<section class="act-section" aria-labelledby="aip-says-h">
		<h2 id="aip-says-h"><?php esc_html_e( 'What Anthropic\'s chart shows', 'ai-progress' ); ?></h2>
		<div class="aip-cols">
			<p><strong><?php esc_html_e( 'Two speeds, one break.', 'ai-progress' ); ?></strong>
				<?php
				printf(
					/* translators: 1: ratio, 2: low, 3: high */
					esc_html__( 'From Claude 3 Opus in early 2024 (about 124) to Claude Sonnet 4.5 in September 2025 (about 147), the index climbed a steady 15 points a year. The report fits a break at October 2025 and 32.6 points a year after it: %1$s× faster, with a 95%% range of %2$s× to %3$s×. The answer depends on the method: the report says changing one modeling choice gives 1.1×, and another gives 4.0×.', 'ai-progress' ),
					esc_html( $tr['ratio'] ?? '' ),
					esc_html( $tr['ratio_low'] ?? '' ),
					esc_html( $tr['ratio_high'] ?? '' )
				);
				?>
			</p>
			<p><strong><?php esc_html_e( 'Releases come faster too.', 'ai-progress' ); ?></strong> <?php esc_html_e( 'Before the break a new top model arrived every three to four months. In the year or so since, the chart adds 15 points, eight of them between August and November 2026. Five of those eight are shown only by number, not by a public name.', 'ai-progress' ); ?></p>
			<p><strong><?php esc_html_e( 'The newest models are on the line, not below it.', 'ai-progress' ); ?></strong> <?php esc_html_e( 'The latest scores (about 183 and 187) end level with the trend. Nothing on the chart in the last six months suggests the faster pace is fading yet.', 'ai-progress' ); ?></p>
			<p><strong><?php esc_html_e( 'Each score is uncertain.', 'ai-progress' ); ?></strong> <?php esc_html_e( 'The chart\'s 95% range for each model since July 2026 spans roughly 16 to 27 points, about six to ten months of progress at the new pace. One release can\'t confirm or break the trend; only a run of them can.', 'ai-progress' ); ?></p>
		</div>
	</section>

	<section class="act-section" aria-labelledby="aip-scen-h">
		<h2 id="aip-scen-h"><?php esc_html_e( 'Four ways it could go', 'ai-progress' ); ?></h2>
		<ul class="aip-scen">
			<?php foreach ( $keys as $k ) : ?>
				<li class="aip-scen-<?php echo esc_attr( $k ); ?>">
					<strong><?php echo esc_html( $sc[ $k ]['label'] ?? '' ); ?></strong>
					<span><?php echo esc_html( $sc[ $k ]['about'] ?? '' ); ?>
					<?php
					/* translators: %s: value */
					echo esc_html( sprintf( __( 'December 2031: %s.', 'ai-progress' ), $r( $sc[ $k ]['end'] ?? 0 ) ) );
					?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<div class="act-table-wrap">
			<table class="act-table">
				<caption><?php esc_html_e( 'When each path crosses a round number', 'ai-progress' ); ?></caption>
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Index', 'ai-progress' ); ?></th>
					<?php foreach ( $keys as $k ) : ?>
						<th scope="col" class="num"><?php echo esc_html( $sc[ $k ]['label'] ?? '' ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $aip['milestones'] ?? [] as $ms ) : ?>
					<tr>
						<td><?php echo esc_html( $r( $ms['value'] ) ); ?></td>
						<?php foreach ( $keys as $k ) : ?>
							<td class="num<?php echo empty( $ms[ $k ] ) ? ' act-muted' : ''; ?>"><?php echo esc_html( $mon( $ms[ $k ] ?? '' ) ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>

	<section class="act-section" aria-labelledby="aip-months-h">
		<h2 id="aip-months-h"><?php esc_html_e( 'Month by month to December 2031', 'ai-progress' ); ?></h2>
		<p class="act-sub"><?php esc_html_e( 'Where each path\'s trend line sits in the middle of each month. So far individual models have landed within about 3 points of the trend, so these are not the scores of any one model.', 'ai-progress' ); ?></p>
		<div class="act-table-wrap act-scroll aip-months">
			<table class="act-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Month', 'ai-progress' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Fades', 'ai-progress' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Holds', 'ai-progress' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Holds range', 'ai-progress' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Accelerates', 'ai-progress' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Takes off', 'ai-progress' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $aip['months'] ?? [] as $mo ) : ?>
					<tr<?php echo '-12' === substr( $mo['month'], -3 ) ? ' class="aip-yr"' : ''; ?>>
						<td><?php echo esc_html( $mon( $mo['month'] ) ); ?></td>
						<td class="num"><?php echo esc_html( $f1( $mo['fade'] ) ); ?></td>
						<td class="num"><?php echo esc_html( $f1( $mo['hold'] ) ); ?></td>
						<td class="num act-muted"><?php echo esc_html( $r( $mo['hold_low'] ) . '–' . $r( $mo['hold_high'] ) ); ?></td>
						<td class="num"><?php echo esc_html( $f1( $mo['accelerate'] ) ); ?></td>
						<td class="num"><?php echo esc_html( $f1( $mo['takeoff'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>

	<section class="act-section" aria-labelledby="aip-read-h">
		<h2 id="aip-read-h"><?php esc_html_e( 'How to read a projection like this', 'ai-progress' ); ?></h2>
		<ul class="act-facts">
			<li><strong><?php esc_html_e( 'It\'s the company\'s own yardstick.', 'ai-progress' ); ?></strong> <?php echo esc_html( $aip['metric']['about'] ?? '' ); ?> <?php
				printf(
					/* translators: %s: link to METR's assessment */
					esc_html__( 'One outside group has looked: %s, a nonprofit given access to Anthropic\'s internal scores, put the speed-up at 1.9× (95%% range 1.5× to 2.8×) in November 2026. It said it wouldn\'t be surprised if the truth was closer to 1.3× or 3×.', 'ai-progress' ),
					'<a href="' . esc_url( $src['metr_url'] ?? '' ) . '" rel="noopener" target="_blank">METR</a>'
				);
				?></li>
			<li><strong><?php esc_html_e( '"Takes off" is a what-if, not a prediction.', 'ai-progress' ); ?></strong> <?php esc_html_e( 'It assumes AI that builds its own successors with no human help. Anthropic says its models can\'t do that today, but that AI systems across the industry could plausibly get there "in the relatively near future" unless development slows down. Its CEO calls building it "dangerous and ill-advised". METR says it doesn\'t see clear evidence of a runaway curve in these scores, though it saw other evidence, which Anthropic kept private, that makes one more plausible. The doubling every year is our assumption; nobody knows the real number.', 'ai-progress' ); ?></li>
			<li><strong><?php esc_html_e( 'A trend line isn\'t a forecast.', 'ai-progress' ); ?></strong> <?php esc_html_e( 'Carrying a line forward assumes whatever drove it keeps going: computing power, money, data and research breakthroughs. Any of those can stall or jump.', 'ai-progress' ); ?></li>
			<li><strong><?php esc_html_e( 'Indexes can top out.', 'ai-progress' ); ?></strong> <?php esc_html_e( 'The index can only measure what its tests can measure. The report says just a few of its tests are still harder than its newest model, so scores near the top are already less certain. Numbers like 700 or 1,600 would need tests that don\'t exist yet.', 'ai-progress' ); ?></li>
			<li><strong><?php esc_html_e( 'The scenarios are illustrations.', 'ai-progress' ); ?></strong> <?php esc_html_e( '"Holds" is the report\'s own fit, extended. "Fades", "accelerates" and "takes off" are ours, not anyone\'s prediction. The real path could fall outside all four.', 'ai-progress' ); ?></li>
			<li><strong><?php esc_html_e( 'Ask who benefits.', 'ai-progress' ); ?></strong> <?php esc_html_e( 'A chart of fast progress, from the company making the progress, is also a message to investors, rivals and regulators. That doesn\'t make it wrong. It\'s a reason to watch for independent measurements.', 'ai-progress' ); ?></li>
		</ul>
	</section>

	<section class="act-section act-support" id="act-share-end" aria-labelledby="act-support-h">
		<div class="act-support-copy">
			<h2 id="act-support-h"><?php esc_html_e( 'Keep these pages going', 'ai-progress' ); ?></h2>
			<p><?php esc_html_e( 'The Deprogrammer Project is independent and reader-supported, with no ads and no paywall. Every figure on these data pages is checked against its source by hand. A tip of any size helps keep them updated.', 'ai-progress' ); ?></p>
			<a class="act-kofi" href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="band"><?php echo aip_icon( 'kofi' ); // phpcs:ignore ?><span><?php esc_html_e( 'Tip on Ko-fi', 'ai-progress' ); ?></span></a>
		</div>
		<?php include AIP_DIR . 'templates/share.php'; ?>
	</section>

	<section class="act-section act-sources" aria-labelledby="act-src-h">
		<h2 id="act-src-h"><?php esc_html_e( 'Sources and method', 'ai-progress' ); ?></h2>
		<dl>
			<dt><?php esc_html_e( 'Chart', 'ai-progress' ); ?></dt>
			<dd>
				<?php
				printf(
					/* translators: 1: figure, 2: publisher, 3: report link, 4: date, 5: page */
					esc_html__( '%1$s, in %2$s\'s %3$s (%4$s), page %5$s.', 'ai-progress' ),
					esc_html( $src['figure'] ?? '' ),
					esc_html( $src['publisher'] ?? '' ),
					'<a href="' . esc_url( $src['url'] ?? '' ) . '" rel="noopener" target="_blank">' . esc_html( $src['document'] ?? '' ) . '</a>',
					esc_html( $d( $src['date'] ?? '' ) ),
					esc_html( $src['page'] ?? '' )
				);
				echo ' ';
				printf(
					/* translators: 1: video link, 2: channel, 3: timestamp */
					esc_html__( 'We first saw it in %1$s (%2$s, at %3$s).', 'ai-progress' ),
					'<a href="' . esc_url( $src['video_url'] ?? '' ) . '" rel="noopener" target="_blank">' . esc_html( $src['video_title'] ?? '' ) . '</a>',
					esc_html( $src['video_channel'] ?? '' ),
					esc_html( $src['video_time'] ?? '' )
				);
				?>
				<?php echo esc_html( ' ' . ( $src['read_note'] ?? '' ) ); ?>
			</dd>
			<dt><?php esc_html_e( 'Metric', 'ai-progress' ); ?></dt>
			<dd><?php echo esc_html( ( $aip['metric']['name'] ?? '' ) . '. ' . ( $aip['metric']['about'] ?? '' ) ); ?></dd>
			<dt><?php esc_html_e( 'Trend', 'ai-progress' ); ?></dt>
			<dd>
				<?php
				printf(
					/* translators: 1: before, 2: after, 3: ratio, 4: low, 5: high */
					esc_html__( 'The report\'s fit: %1$s points a year, a breakpoint at October 2025, then %2$s a year (%3$s× the earlier slope, 95%% range %4$s× to %5$s×).', 'ai-progress' ),
					esc_html( $f1( $tr['slope_before'] ?? 0 ) ),
					esc_html( $f1( $tr['slope_after'] ?? 0 ) ),
					esc_html( $tr['ratio'] ?? '' ),
					esc_html( $tr['ratio_low'] ?? '' ),
					esc_html( $tr['ratio_high'] ?? '' )
				);
				?>
			</dd>
			<dt><?php esc_html_e( 'Outside check', 'ai-progress' ); ?></dt>
			<dd><a href="<?php echo esc_url( $src['metr_url'] ?? '' ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'METR\'s independent assessment of AI R&D acceleration at Anthropic', 'ai-progress' ); ?></a>, <?php esc_html_e( '5 Nov 2026. It covers earlier data, before the December update.', 'ai-progress' ); ?></dd>
			<dt><?php esc_html_e( 'Projections', 'ai-progress' ); ?></dt>
			<dd>
				<?php
				printf(
					/* translators: 1: low slope, 2: high slope */
					esc_html__( 'Ours, not the report\'s. Holds: the post-break slope continues; its band uses the report\'s 95%% range on the slope change (%1$s to %2$s points a year). Fades: the slope eases linearly back to 15 a year through 2027. Accelerates: the slope is multiplied by the same 2.17 in October 2027, 2029 and 2031. Takes off: the slope starts at 32.6 in January 2027 and doubles every year, smoothly. Values are mid-month.', 'ai-progress' ),
					esc_html( $f1( $tr['slope_low'] ?? 0 ) ),
					esc_html( $f1( $tr['slope_high'] ?? 0 ) )
				);
				?>
			</dd>
		</dl>
		<p class="act-note">
			<?php
			printf(
				/* translators: %s: date */
				esc_html__( 'Figures last checked %s. Updated when Anthropic publishes new scores.', 'ai-progress' ),
				esc_html( $d( $aip['updated'] ?? '' ) )
			);
			?>
		</p>
	</section>
</main>

<footer class="act-foot">
	<div class="act-wrap">
		<a class="act-foot-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><?php // The site's logo above the links (Keith, 2026-12-14). ?>
			<img class="act-logo-light" src="<?php echo esc_url( $site_logo['light'] ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" width="281" height="70" loading="lazy">
			<img class="act-logo-dark" src="<?php echo esc_url( $site_logo['dark'] ?: $site_logo['light'] ); ?>" alt="" aria-hidden="true" width="281" height="70" loading="lazy">
		</a>
		<a href="<?php echo esc_url( home_url( '/network/' ) ); ?>"><?php esc_html_e( 'Deprogramming network', 'ai-progress' ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( home_url( '/aid-cuts/' ) ); ?>"><?php esc_html_e( 'The Cost of the Aid Cuts', 'ai-progress' ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="footer"><?php esc_html_e( 'Support on Ko-fi', 'ai-progress' ); ?></a>
		<?php if ( '' !== $site_menu && apply_filters( 'scrim_site_privacy_url', '' ) ) : ?>
			<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( apply_filters( 'scrim_site_privacy_url', '' ) ); ?>"><?php esc_html_e( 'Privacy', 'ai-progress' ); ?></a>
		<?php endif; ?>
		<?php echo '' !== $site_menu ? (string) apply_filters( 'scrim_site_credit', '' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
