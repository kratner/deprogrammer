<?php
/**
 * FILE: page.php
 * PATH: ice-detention/wp-plugin/ice-detention/templates/page.php
 *
 * Full-page template for The Human Cost of Mass Detention. Every figure comes from
 * data/ice-data.json (built from ice-detention/data/ice.json). The page reads fully without
 * JavaScript; page.js draws the one chart into the empty .act-viz container. Classes reuse
 * the Aid Cuts Tracker's act- styles (copied into assets/page.css) so the data pages match.
 */

defined( 'ABSPATH' ) || exit;

require_once ICD_DIR . 'includes/icons.php';

$icd      = ICD_Page::data();
$hl       = $icd['headline'] ?? [];
$hab      = $icd['habeas'] ?? [];
$dea      = $icd['deaths'] ?? [];
$det      = $icd['detention'] ?? [];
$kofi     = ICD_Page::support_url();
$icd_page = get_queried_object();
$n        = static fn( $v ) => number_format_i18n( (float) $v );
$mon      = static fn( $ym ) => date_i18n( 'M Y', strtotime( $ym . '-15' ) );
$monl     = static fn( $ym ) => date_i18n( 'F Y', strtotime( $ym . '-15' ) );
$day      = static fn( $s ) => $s ? date_i18n( 'j M Y', strtotime( $s ) ) : '';
$a        = static fn( $url, $text ) => '<a href="' . esc_url( $url ) . '" rel="noopener" target="_blank">' . esc_html( $text ) . '</a>';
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
<body <?php body_class( 'act icd' ); ?>>
<?php wp_body_open(); ?>
<a class="act-skip" href="#act-main"><?php esc_html_e( 'Skip to content', 'ice-detention' ); ?></a>

<?php
// The site's shared parts (logo, menu, footer credit), when the Scrim theme provides them (#110).
$site_menu    = (string) apply_filters( 'scrim_site_menu', '' );
$site_section = apply_filters( 'scrim_site_section', null ); // [ label, url ]: where this page sits in the site's menu.
$site_logo    = apply_filters( 'scrim_site_logo', null );
$site_logo    = is_array( $site_logo ) && ! empty( $site_logo['light'] ) ? $site_logo : [
	'light' => ICD_URL . 'assets/logo/logo-light.svg',
	'dark'  => ICD_URL . 'assets/logo/logo-dark.svg',
	'mark'  => ICD_URL . 'assets/logo/mark.svg',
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
				<a class="act-crumb" href="<?php echo esc_url( get_permalink( $data_hub ) ); ?>"><?php esc_html_e( 'Data', 'ice-detention' ); ?></a>
			<?php else : ?>
				<span class="act-crumb"><?php esc_html_e( 'Data', 'ice-detention' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="act-top-actions">
			<?php echo $site_menu; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
			<a class="act-pill act-pill-wall" href="<?php echo esc_url( home_url( '/network/' ) ); ?>" aria-label="<?php esc_attr_e( 'Video wall: the Deprogramming network', 'ice-detention' ); ?>"><?php echo icd_icon( 'video' ); // phpcs:ignore ?><span><?php esc_html_e( 'Video wall', 'ice-detention' ); ?></span></a>
			<a class="act-pill act-pill-tip" href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="topbar"><?php echo icd_icon( 'kofi' ); // phpcs:ignore ?><span><?php esc_html_e( 'Tip', 'ice-detention' ); ?></span></a>
			<a class="act-pill" href="#act-share-end" data-act-share-top><?php echo icd_icon( 'share' ); // phpcs:ignore ?><span><?php esc_html_e( 'Share', 'ice-detention' ); ?></span></a>
			<button type="button" class="act-theme" aria-label="<?php esc_attr_e( 'Switch light or dark', 'ice-detention' ); ?>" hidden>
				<svg class="act-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9A7 7 0 0 1 12 3z"/></svg><svg class="act-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="currentColor"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
			</button>
		</div>
	</div>
</header>

<main id="act-main" class="act-wrap">

	<section class="act-hero">
		<p class="act-kicker"><?php esc_html_e( 'Immigration detention, 2024 to 2026', 'ice-detention' ); ?></p>
		<h1 class="act-h1"><?php echo esc_html( get_the_title( $icd_page ) ); ?></h1>
		<p class="act-lede icd-lead">
			<?php
			printf(
				/* translators: 1: FY2024 petitions, 2: FY2026 petitions, 3: deaths 2024, 4: deaths 2025, 5: deaths 2026 */
				wp_kses( __( 'In fiscal 2024, people held by ICE filed <strong>%1$s</strong> habeas corpus petitions asking a federal judge to review their detention. In fiscal 2026 they filed <strong>%2$s</strong>. Deaths in ICE custody went from <strong>%3$s</strong> in 2024 to <strong>%4$s</strong> in 2025 and <strong>%5$s</strong> in 2026.', 'ice-detention' ), [ 'strong' => [] ] ),
				esc_html( $n( $hl['habeas_fy24'] ?? 0 ) ),
				esc_html( $n( $hl['habeas_fy26'] ?? 0 ) ),
				esc_html( $n( $hl['deaths_2024'] ?? 0 ) ),
				esc_html( $n( $hl['deaths_2025'] ?? 0 ) ),
				esc_html( $n( $hl['deaths_2026'] ?? 0 ) )
			);
			?>
		</p>
		<p class="icd-pub">
			<?php
			printf(
				/* translators: %s: publish date */
				esc_html__( 'Published %s', 'ice-detention' ),
				'<time datetime="' . esc_attr( get_the_date( 'c', $icd_page ) ) . '">' . esc_html( get_the_date( 'F j, Y', $icd_page ) ) . '</time>'
			);
			?>
		</p>
		<figure class="icd-fig">
			<div class="act-viz icd-chart" data-icd-chart="all" aria-hidden="true"></div>
			<ul class="icd-key">
				<li><span class="icd-sw icd-sw-habeas"></span><?php esc_html_e( 'Habeas petitions a month', 'ice-detention' ); ?></li>
				<li><span class="icd-sw icd-sw-deaths"></span><?php esc_html_e( 'Deaths in custody (6-month average)', 'ice-detention' ); ?></li>
				<li><span class="icd-sw icd-sw-bookins"></span><?php esc_html_e( 'People booked into detention a month', 'ice-detention' ); ?></li>
				<li><span class="icd-sw icd-sw-held"></span><?php esc_html_e( 'People held (one-day counts)', 'ice-detention' ); ?></li>
			</ul>
			<figcaption class="icd-fine">
				<?php
				$icd_b = $icd['index']['base'] ?? [];
				printf(
					/* translators: 1: habeas base, 2: deaths base, 3: held base, 4: book-ins base */
					esc_html__( 'Each line is measured against its own 2024 level, so 1× is 2024 and 10× is ten times as much. 2024 levels: %1$s petitions a month (fiscal 2024 average), %2$s deaths a month (11 in the year), %3$s people held (average of 2024\'s counts), %4$s people booked in a month. The scale multiplies at each step, so a line climbing from 1× to 10× rises as far as one climbing from 10× to 100×.', 'ice-detention' ),
					esc_html( number_format_i18n( (float) ( $icd_b['habeas'] ?? 0 ) ) ),
					esc_html( number_format_i18n( (float) ( $icd_b['deaths'] ?? 0 ), 1 ) ),
					esc_html( number_format_i18n( (float) ( $icd_b['held'] ?? 0 ) ) ),
					esc_html( number_format_i18n( (float) ( $icd_b['bookins'] ?? 0 ) ) )
				);
				?>
			</figcaption>
		</figure>

		<?php $icd_share_label = __( 'Share this page', 'ice-detention' ); include ICD_DIR . 'templates/share.php'; ?>
	</section>

	<section class="act-section" aria-label="<?php esc_attr_e( 'The numbers in brief', 'ice-detention' ); ?>">
		<div class="act-tiles">
			<div class="act-tile icd-tile-hab">
				<p class="act-tile-label"><?php esc_html_e( 'Habeas petitions, fiscal 2026', 'ice-detention' ); ?></p>
				<p class="act-tile-num"><?php echo esc_html( $n( $hl['habeas_fy26'] ?? 0 ) ); ?></p>
				<p class="act-tile-note">
					<?php
					/* translators: 1: multiple, 2: FY2025 */
					echo esc_html( sprintf( __( '%1$s times the %2$s filed the year before. About %3$s every day.', 'ice-detention' ), $n( $hl['habeas_x_fy25'] ?? 0 ), $n( $hl['habeas_fy25'] ?? 0 ), $n( $hl['habeas_per_day_fy26'] ?? 0 ) ) );
					?>
				</p>
			</div>
			<div class="act-tile icd-tile-death">
				<p class="act-tile-label"><?php esc_html_e( 'Deaths in ICE custody, 2025 and 2026', 'ice-detention' ); ?></p>
				<p class="act-tile-num"><?php echo esc_html( $n( $hl['deaths_2025_2026'] ?? 0 ) ); ?></p>
				<p class="act-tile-note">
					<?php
					/* translators: %s: deaths 2018 to 2024 */
					echo esc_html( sprintf( __( 'More than in the seven years from 2018 to 2024 put together (%s).', 'ice-detention' ), $n( $hl['deaths_2018_2024'] ?? 0 ) ) );
					?>
				</p>
			</div>
			<div class="act-tile icd-tile-held">
				<p class="act-tile-label"><?php esc_html_e( 'People held by ICE on one day', 'ice-detention' ); ?></p>
				<p class="act-tile-num"><?php echo esc_html( $n( $hl['held_latest'] ?? 0 ) ); ?></p>
				<p class="act-tile-note">
					<?php
					/* translators: 1: date, 2: count at the end of 2024 */
					echo esc_html( sprintf( __( 'On %1$s, the last count published. At the end of 2024 it was %2$s.', 'ice-detention' ), $day( $hl['held_latest_date'] ?? '' ), $n( $hl['held_end_2024'] ?? 0 ) ) );
					?>
				</p>
			</div>
			<div class="act-tile icd-tile-conv">
				<p class="act-tile-label"><?php esc_html_e( 'Held with no criminal conviction', 'ice-detention' ); ?></p>
				<p class="act-tile-num"><?php echo esc_html( number_format_i18n( (float) ( $hl['no_conviction_pct'] ?? 0 ), 1 ) ); ?>%</p>
				<p class="act-tile-note"><?php esc_html_e( 'Of everyone in ICE detention on that same day in July 2026.', 'ice-detention' ); ?></p>
			</div>
		</div>
	</section>

	<section class="act-section" aria-labelledby="icd-why-h">
		<h2 id="icd-why-h"><?php esc_html_e( 'Why the petitions jumped', 'ice-detention' ); ?></h2>
		<div class="icd-cols">
			<p><strong><?php esc_html_e( 'What a habeas petition is.', 'ice-detention' ); ?></strong> <?php echo esc_html( $hab['about'] ?? '' ); ?> <?php esc_html_e( 'It is one of the oldest protections in American law, and the Constitution allows it to be suspended only in cases of rebellion or invasion.', 'ice-detention' ); ?></p>
			<p><strong><?php esc_html_e( 'A door closed in immigration court.', 'ice-detention' ); ?></strong> <?php echo esc_html( $icd['context']['bond'] ?? '' ); ?></p>
			<p><strong><?php esc_html_e( 'Federal courts filled up.', 'ice-detention' ); ?></strong>
				<?php
				printf(
					/* translators: 1: share Oct 2024, 2: share Apr 2026 */
					esc_html__( 'In October 2024 these petitions were %1$s%% of all civil cases filed against the United States. By April 2026 they were %2$s%%. The monthly count peaked at %3$s in %4$s and has stayed above 7,500 since.', 'ice-detention' ),
					esc_html( number_format_i18n( (float) ( $hab['share_of_us_cases']['2024-10'] ?? 0 ), 1 ) ),
					esc_html( number_format_i18n( (float) ( $hab['share_of_us_cases']['2026-04'] ?? 0 ), 1 ) ),
					esc_html( $n( $hl['habeas_peak'] ?? 0 ) ),
					esc_html( $monl( $hl['habeas_peak_month'] ?? '2026-01' ) )
				);
				?>
			</p>
			<p><strong><?php esc_html_e( 'More petitions than people held.', 'ice-detention' ); ?></strong>
				<?php
				printf(
					/* translators: 1: FY2026 petitions, 2: peak one-day count */
					esc_html__( 'The %1$s petitions filed in fiscal 2026 outnumber the people ICE held on any single day in that time: the highest count published was %2$s. People move through detention, so many more than that were held over the year.', 'ice-detention' ),
					esc_html( $n( $hl['habeas_fy26'] ?? 0 ) ),
					esc_html( $n( $hl['held_peak'] ?? 0 ) )
				);
				?>
			</p>
		</div>
	</section>

	<section class="act-section" aria-labelledby="icd-deaths-h">
		<h2 id="icd-deaths-h"><?php esc_html_e( 'Deaths in ICE custody', 'ice-detention' ); ?></h2>
		<p class="act-sub">
			<?php
			/* translators: %s: worst month count */
			echo esc_html( sprintf( __( 'The worst months, September and December 2025, had %s deaths each. Every month is in the table below.', 'ice-detention' ), $n( $hl['deaths_worst'] ?? 0 ) ) );
			?>
		</p>
		<h3 class="icd-h3"><?php esc_html_e( 'Each year', 'ice-detention' ); ?></h3>
		<?php $icd_ymax = max( array_map( 'intval', $dea['years'] ?? [ 1 ] ) ) ?: 1; ?>
		<ul class="act-bars icd-years">
			<?php foreach ( $dea['years'] ?? [] as $y => $c ) : ?>
				<li class="<?php echo (int) $y >= 2025 ? 'is-hot' : ''; ?>">
					<span><?php echo esc_html( $y ); ?></span>
					<span class="act-bar-track"><span class="act-bar" style="--w:<?php echo esc_attr( round( 100 * (int) $c / $icd_ymax, 1 ) ); ?>%"></span></span>
					<span class="act-bar-val"><?php echo esc_html( $n( $c ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="icd-fine"><?php echo esc_html( ( $dea['years_note'] ?? '' ) . ' ' . __( '2026 includes three deaths in December reported in the news but not yet on ICE\'s list.', 'ice-detention' ) ); ?></p>
		<h3 class="icd-h3"><?php esc_html_e( 'More deaths than the rise in detention explains', 'ice-detention' ); ?></h3>
		<p class="icd-plain">
			<?php
			printf(
				/* translators: 1: held multiple, 2: deaths 2024, 3: deaths 2026 */
				esc_html__( 'ICE held about %1$s times as many people in mid-2026 as at the end of 2024. Deaths in custody tripled, from %2$s to %3$s a year. For every 100,000 people held on a typical day:', 'ice-detention' ),
				esc_html( number_format_i18n( (float) ( $hl['held_x'] ?? 0 ), 1 ) ),
				esc_html( $n( $hl['deaths_2024'] ?? 0 ) ),
				esc_html( $n( $hl['deaths_2026'] ?? 0 ) )
			);
			?>
		</p>
		<ul class="icd-rates">
			<?php foreach ( $icd['rates'] ?? [] as $rt ) : ?>
				<li><span><?php echo esc_html( $rt['year'] ); ?></span><strong><?php echo esc_html( sprintf( /* translators: %s: rate */ __( 'about %s deaths', 'ice-detention' ), $n( round( (float) $rt['per_100k'] ) ) ) ); ?></strong></li>
			<?php endforeach; ?>
		</ul>
		<p class="icd-fine"><?php esc_html_e( 'A rough measure: each year\'s deaths divided by the average of the one-day counts published that year (three or four counts a year). No counts were published for late 2025, when detention was probably near its peak, so the 2025 figure is likely too high. Either way, the rate roughly doubled.', 'ice-detention' ); ?></p>
	</section>

	<section class="act-section" aria-labelledby="icd-held-h">
		<h2 id="icd-held-h"><?php esc_html_e( 'How many people ICE holds', 'ice-detention' ); ?></h2>
		<p class="act-sub">
			<?php
			printf(
				/* translators: 1: end-2024 count, 2: peak, 3: peak date */
				esc_html__( 'About %1$s at the end of 2024; %2$s at the highest published count, on %3$s. Each dot on the chart above is one day\'s count.', 'ice-detention' ),
				esc_html( $n( $hl['held_end_2024'] ?? 0 ) ),
				esc_html( $n( $hl['held_peak'] ?? 0 ) ),
				esc_html( $day( $hl['held_peak_date'] ?? '' ) )
			);
			?>
		</p>
		<p class="icd-fine"><?php echo esc_html( $det['note'] ?? '' ); ?></p>
		<p class="act-sub">
			<?php
			$bkl = end( $icd['index']['bookins'] );
			printf(
				/* translators: 1: 2024 monthly average, 2: latest month's book-ins, 3: that month */
				esc_html__( 'The one-day counts show how many are held at once. The green line shows how many go in: ICE booked about %1$s people into detention a month in 2024, and %2$s in %3$s. Because people are released, deported or moved, far more pass through detention in a year than are ever held on one day.', 'ice-detention' ),
				esc_html( number_format_i18n( (float) ( $icd_b['bookins'] ?? 0 ) ) ),
				esc_html( number_format_i18n( (float) ( $bkl['v'] ?? 0 ) ) ),
				esc_html( date_i18n( 'F Y', strtotime( ( $bkl['x'] ?? '2026-06' ) . '-01' ) ) )
			);
			?>
		</p>
		<p class="icd-fine"><?php echo esc_html( $icd['bookins']['note'] ?? '' ); ?></p>
	</section>

	<section class="act-section" aria-labelledby="icd-months-h">
		<h2 id="icd-months-h"><?php esc_html_e( 'Month by month', 'ice-detention' ); ?></h2>
		<p class="act-sub"><?php esc_html_e( 'A dash means no figure has been published for that month.', 'ice-detention' ); ?></p>
		<div class="act-table-wrap act-scroll icd-months">
			<table class="act-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Month', 'ice-detention' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Habeas petitions', 'ice-detention' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Deaths in custody', 'ice-detention' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'People held (one day)', 'ice-detention' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $icd['months'] ?? [] as $mo ) : ?>
					<tr<?php echo '-12' === substr( $mo['month'], -3 ) ? ' class="icd-yr"' : ''; ?>>
						<td><?php echo esc_html( $mon( $mo['month'] ) ); ?></td>
						<td class="num<?php echo null === $mo['habeas'] ? ' act-muted' : ''; ?>"><?php echo esc_html( null === $mo['habeas'] ? '–' : $n( $mo['habeas'] ) ); ?></td>
						<td class="num"><?php echo esc_html( $n( $mo['deaths'] ) ); ?></td>
						<td class="num<?php echo null === $mo['detained'] ? ' act-muted' : ''; ?>"><?php echo esc_html( null === $mo['detained'] ? '–' : $n( $mo['detained'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="icd-fine">
			<?php
			printf(
				/* translators: %s: FY2024 total */
				esc_html__( 'Monthly habeas counts start in October 2024. For fiscal 2024 (October 2023 to September 2024) only the total is published in this series: %s, or about 36 a month.', 'ice-detention' ),
				esc_html( $n( $hl['habeas_fy24'] ?? 0 ) )
			);
			?>
		</p>
	</section>

	<section class="act-section" aria-labelledby="icd-read-h">
		<h2 id="icd-read-h"><?php esc_html_e( 'How to read these numbers', 'ice-detention' ); ?></h2>
		<ul class="act-facts">
			<li><strong><?php esc_html_e( 'A petition filed isn\'t a petition won.', 'ice-detention' ); ?></strong> <?php esc_html_e( 'These are filings. They show how many people went to a federal judge, not how many were released.', 'ice-detention' ); ?></li>
			<li><strong><?php esc_html_e( 'Tallies of deaths differ.', 'ice-detention' ); ?></strong> <?php echo esc_html( $dea['note'] ?? '' ); ?> <?php esc_html_e( 'We use ICE\'s own list wherever it has the month.', 'ice-detention' ); ?></li>
			<li><strong><?php esc_html_e( 'Detention counts have gaps.', 'ice-detention' ); ?></strong> <?php esc_html_e( 'ICE publishes a headcount for a single day, irregularly, and has stopped publishing it regularly. We show only counts TRAC published and didn\'t fill in the months between.', 'ice-detention' ); ?></li>
			<li><strong><?php esc_html_e( 'Fiscal years and calendar years.', 'ice-detention' ); ?></strong> <?php esc_html_e( 'Court and ICE figures often run by the federal fiscal year, October to September. Fiscal 2026 ended on 30 September 2026. Death totals on this page are calendar years unless they say "fiscal".', 'ice-detention' ); ?></li>
			<li><strong><?php esc_html_e( 'Recent months can still change.', 'ice-detention' ); ?></strong> <?php echo esc_html( $hab['note'] ?? '' ); ?></li>
		</ul>
	</section>

	<section class="act-section act-support" id="act-share-end" aria-labelledby="act-support-h">
		<div class="act-support-copy">
			<h2 id="act-support-h"><?php esc_html_e( 'Keep these pages going', 'ice-detention' ); ?></h2>
			<p><?php esc_html_e( 'The Deprogrammer Project is independent and reader-supported, with no ads and no paywall. Every figure on these data pages is checked against its source by hand. A tip of any size helps keep them updated.', 'ice-detention' ); ?></p>
			<a class="act-kofi" href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="band"><?php echo icd_icon( 'kofi' ); // phpcs:ignore ?><span><?php esc_html_e( 'Tip on Ko-fi', 'ice-detention' ); ?></span></a>
		</div>
		<?php include ICD_DIR . 'templates/share.php'; ?>
	</section>

	<section class="act-section act-sources" aria-labelledby="act-src-h">
		<h2 id="act-src-h"><?php esc_html_e( 'Sources and method', 'ice-detention' ); ?></h2>
		<dl>
			<dt><?php esc_html_e( 'Habeas petitions', 'ice-detention' ); ?></dt>
			<dd>
				<?php echo esc_html( ( $hab['source'] ?? '' ) . ': ' ); ?>
				<?php echo $a( $hab['source_url'] ?? '', __( 'the analysis', 'ice-detention' ) ); // phpcs:ignore ?>,
				<?php echo $a( $hab['data_url'] ?? '', __( 'monthly data (CSV)', 'ice-detention' ) ); // phpcs:ignore ?>.
				<?php
				$fy = $hab['fiscal_years'] ?? [];
				/* translators: 1-3: fiscal-year totals */
				echo esc_html( sprintf( __( 'Fiscal-year totals: 2024 %1$s, 2025 %2$s, 2026 %3$s.', 'ice-detention' ), $n( $fy['FY2024'] ?? 0 ), $n( $fy['FY2025'] ?? 0 ), $n( $fy['FY2026'] ?? 0 ) ) );
				?>
				<?php echo $a( 'https://tracreports.org/reports/773/', __( 'TRAC\'s report on the surge', 'ice-detention' ) ); // phpcs:ignore ?>.
			</dd>
			<dt><?php esc_html_e( 'Deaths in custody', 'ice-detention' ); ?></dt>
			<dd>
				<?php echo $a( $dea['source_url'] ?? '', __( 'ICE, Detainee Death Reporting', 'ice-detention' ) ); // phpcs:ignore ?>
				<?php esc_html_e( '(updated 9 December 2026, deaths to 29 October 2026). December 2026:', 'ice-detention' ); ?>
				<?php echo $a( $dea['extra_url'] ?? '', __( 'Wikipedia\'s list of deaths in ICE detention', 'ice-detention' ) ); // phpcs:ignore ?>,
				<?php
				$dfy = $dea['fiscal_years'] ?? [];
				/* translators: 1-3: fiscal-year deaths */
				echo esc_html( sprintf( __( 'which cites news reports. By fiscal year, from ICE\'s list: 2024 %1$s, 2025 %2$s, 2026 %3$s. Background:', 'ice-detention' ), $n( $dfy['FY2024'] ?? 0 ), $n( $dfy['FY2025'] ?? 0 ), $n( $dfy['FY2026'] ?? 0 ) ) );
				?>
				<?php echo $a( 'https://phr.org/wp-content/uploads/2026/06/PHR-HRW-Report-US-Deaths-ICE-detention-2026.pdf', __( 'Physicians for Human Rights and Human Rights Watch, "Dying in Detention" (June 2026)', 'ice-detention' ) ); // phpcs:ignore ?>;
				<?php echo $a( 'https://www.kff.org/racial-equity-and-health-policy/deaths-and-health-care-issues-in-ice-detention-centers-under-the-second-trump-administration/', __( 'KFF', 'ice-detention' ) ); // phpcs:ignore ?>.
			</dd>
			<dt><?php esc_html_e( 'People held', 'ice-detention' ); ?></dt>
			<dd>
				<?php echo esc_html( ( $det['source'] ?? '' ) . '. ' . __( 'Each count, with the TRAC bulletin that reported it:', 'ice-detention' ) ); ?>
				<?php
				$links = array_map( static fn( $p ) => $a( $p['url'], date_i18n( 'j M Y', strtotime( $p['date'] ) ) . ': ' . number_format_i18n( $p['count'] ) ), $det['points'] ?? [] );
				echo implode( '; ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $a.
				?>.
			</dd>
			<dt><?php esc_html_e( 'Book-ins', 'ice-detention' ); ?></dt>
			<dd>
				<?php echo esc_html( ( $icd['bookins']['source'] ?? '' ) . ': ' ); ?>
				<?php echo $a( $icd['bookins']['source_url'] ?? '', __( 'ICE detention management page', 'ice-detention' ) ); // phpcs:ignore ?>;
				<?php
				$bf = $icd['bookins']['files'] ?? [];
				echo implode( ', ', array_map( static fn( $k ) => $a( $bf[ $k ], $k . ' (XLSX)' ), array_keys( $bf ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $a.
				?>.
			</dd>
			<dt><?php esc_html_e( 'Death rate', 'ice-detention' ); ?></dt>
			<dd>
				<?php
				$parts = array_map( static fn( $r ) => sprintf( '%s: %s deaths ÷ %s average held (%s counts) = %s per 100,000', $r['year'], $r['deaths'], number_format_i18n( $r['mean_held'] ), $r['counts'], number_format_i18n( $r['per_100k'], 1 ) ), $icd['rates'] ?? [] );
				echo esc_html( __( 'Ours.', 'ice-detention' ) . ' ' . implode( '; ', $parts ) . '.' );
				?>
			</dd>
		</dl>
		<p class="act-note">
			<?php
			printf(
				/* translators: %s: date */
				esc_html__( 'Figures last checked %s. Updated when new court, ICE or TRAC figures come out.', 'ice-detention' ),
				esc_html( $day( $icd['updated'] ?? '' ) )
			);
			?>
		</p>
	</section>
</main>

<footer class="act-foot">
	<div class="act-wrap">
		<a class="act-foot-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
			<img class="act-logo-light" src="<?php echo esc_url( $site_logo['light'] ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" width="281" height="70" loading="lazy">
			<img class="act-logo-dark" src="<?php echo esc_url( $site_logo['dark'] ?: $site_logo['light'] ); ?>" alt="" aria-hidden="true" width="281" height="70" loading="lazy">
		</a>
		<a href="<?php echo esc_url( home_url( '/network/' ) ); ?>"><?php esc_html_e( 'Deprogramming network', 'ice-detention' ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( home_url( '/aid-cuts/' ) ); ?>"><?php esc_html_e( 'The Cost of the Aid Cuts', 'ice-detention' ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( home_url( '/ai-progress/' ) ); ?>"><?php esc_html_e( 'AI Progress to 2031', 'ice-detention' ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="footer"><?php esc_html_e( 'Support on Ko-fi', 'ice-detention' ); ?></a>
		<?php if ( '' !== $site_menu && apply_filters( 'scrim_site_privacy_url', '' ) ) : ?>
			<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( apply_filters( 'scrim_site_privacy_url', '' ) ); ?>"><?php esc_html_e( 'Privacy', 'ice-detention' ); ?></a>
		<?php endif; ?>
		<?php echo '' !== $site_menu ? (string) apply_filters( 'scrim_site_credit', '' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
