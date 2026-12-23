<?php
/**
 * FILE: tracker.php
 * PATH: aid-tracker/wp-plugin/aid-cuts-tracker/templates/tracker.php
 *
 * Full-page template for the Aid Cuts Tracker. Every figure below comes from
 * data/tracker.json (see aid-tracker/data/estimates.json for the sources). The page reads
 * fully without JavaScript; tracker.js draws the timeline, the live projection counter
 * and the world map into the empty .act-viz containers.
 */

defined( 'ABSPATH' ) || exit;

require_once ACT_DIR . 'includes/icons.php';

$act      = ACT_Page::data();
$kofi     = ACT_Page::support_url();
$est      = $act['estimates'] ?? [];
$proj     = $est['projection'] ?? [];
$fund     = $act['funding'] ?? [];
$act_page = get_queried_object();
$intro    = trim( (string) $act_page->post_content );
$n        = static fn( $v ) => number_format_i18n( (float) $v );
$m        = static fn( $v ) => number_format_i18n( $v / 1e6, 1 ) . 'M';
$d        = static fn( $s ) => $s ? date_i18n( 'j M Y', strtotime( $s ) ) : '';
$byid     = [];
foreach ( array_merge( $est['estimates'] ?? [], $est['observed'] ?? [] ) as $e ) {
	$byid[ $e['id'] ] = $e;
}
$ic       = $byid['impact-counter-1yr'] ?? null;
$zam      = $byid['zambia-nber-2026'] ?? null;
// The projection at an even pace from its start to its end date, as of today.
$t0       = strtotime( $proj['start'] ?? '2025-01-01' );
$t1       = strtotime( ( $proj['end'] ?? '2030-12-31' ) . ' 23:59:59' );
$frac     = max( 0, min( 1, ( time() - $t0 ) / max( 1, $t1 - $t0 ) ) );
$proj_now = (int) round( ( $proj['total']['central'] ?? 0 ) * $frac );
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
<body <?php body_class( 'act' ); ?>>
<?php wp_body_open(); ?>
<a class="act-skip" href="#act-main"><?php esc_html_e( 'Skip to content', 'aid-cuts-tracker' ); ?></a>

<?php
// The site's shared parts (logo, menu, footer credit), when the Scrim theme provides them (#110).
$site_menu    = (string) apply_filters( 'scrim_site_menu', '' );
$site_section = apply_filters( 'scrim_site_section', null ); // [ label, url ]: where this page sits in the site's menu.
$site_logo = apply_filters( 'scrim_site_logo', null );
$site_logo = is_array( $site_logo ) && ! empty( $site_logo['light'] ) ? $site_logo : [
	'light' => ACT_URL . 'assets/logo/logo-light.svg',
	'dark'  => ACT_URL . 'assets/logo/logo-dark.svg',
	'mark'  => ACT_URL . 'assets/logo/mark.svg',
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
			<?php else : ?>
				<span class="act-crumb"><?php esc_html_e( 'Tracker', 'aid-cuts-tracker' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="act-top-actions">
			<?php echo $site_menu; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
			<a class="act-pill act-pill-wall" href="<?php echo esc_url( home_url( '/network/' ) ); ?>" aria-label="<?php esc_attr_e( 'Video wall: the Deprogramming network', 'aid-cuts-tracker' ); ?>"><?php echo act_icon( 'video' ); // phpcs:ignore ?><span><?php esc_html_e( 'Video wall', 'aid-cuts-tracker' ); ?></span></a>
			<a class="act-pill act-pill-tip" href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="topbar"><?php echo act_icon( 'kofi' ); // phpcs:ignore ?><span><?php esc_html_e( 'Tip', 'aid-cuts-tracker' ); ?></span></a>
			<a class="act-pill" href="#act-share-end" data-act-share-top><?php echo act_icon( 'share' ); // phpcs:ignore ?><span><?php esc_html_e( 'Share', 'aid-cuts-tracker' ); ?></span></a>
		<button type="button" class="act-theme" aria-label="<?php esc_attr_e( 'Switch light or dark', 'aid-cuts-tracker' ); ?>" hidden>
			<svg class="act-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9A7 7 0 0 1 12 3z"/></svg><svg class="act-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="currentColor"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
		</button>
		</div>
	</div>
</header>

<main id="act-main" class="act-wrap">

	<section class="act-hero">
		<p class="act-kicker"><?php esc_html_e( 'US foreign-aid cuts, 2025 to 2030', 'aid-cuts-tracker' ); ?></p>
		<h1 class="act-h1"><?php echo esc_html( get_the_title( $act_page ) ); ?></h1>
		<p class="act-lede">
			<?php if ( $intro ) : ?>
				<?php echo esc_html( wp_strip_all_tags( $intro ) ); ?>
			<?php else : ?>
				<?php
				printf(
					/* translators: 1: projected deaths, 2: children under 5 */
					esc_html__( 'In 2025 the United States shut down USAID and cancelled most of its programs. A study in The Lancet projects %1$s additional deaths by 2030 if the cuts stand, %2$s of them children under five. This page tracks that projection against independent estimates and counted deaths as they come in.', 'aid-cuts-tracker' ),
					'<strong>' . esc_html( $n( $proj['total']['central'] ?? 0 ) ) . '</strong>',
					'<strong>' . esc_html( $n( $proj['under5']['central'] ?? 0 ) ) . '</strong>'
				);
				?>
			<?php endif; ?>
		</p>
		<p class="act-pub">
			<?php
			// Eastern time: the site's clock is UTC, which would show the next day for an evening publish.
			$act_pub_ts = (int) get_post_timestamp( $act_page );
			$act_pub_tz = new DateTimeZone( 'America/New_York' );
			printf(
				/* translators: %s: publish date */
				esc_html__( 'Published %s', 'aid-cuts-tracker' ),
				'<time datetime="' . esc_attr( wp_date( 'c', $act_pub_ts, $act_pub_tz ) ) . '">' . esc_html( wp_date( 'F j, Y', $act_pub_ts, $act_pub_tz ) ) . '</time>'
			);
			?>
		</p>

		<div class="act-tiles">
			<div class="act-tile act-tile-proj">
				<p class="act-tile-label"><?php esc_html_e( 'Projected deaths by 2030', 'aid-cuts-tracker' ); ?></p>
				<p class="act-tile-num"><?php echo esc_html( $n( $proj['total']['central'] ?? 0 ) ); ?></p>
				<p class="act-tile-note">
					<?php
					printf(
						/* translators: 1: low, 2: high */
						esc_html__( 'Range %1$s to %2$s. The Lancet, June 2025.', 'aid-cuts-tracker' ),
						esc_html( $m( $proj['total']['low'] ?? 0 ) ),
						esc_html( $m( $proj['total']['high'] ?? 0 ) )
					);
					?>
				</p>
			</div>
			<div class="act-tile act-tile-proj">
				<p class="act-tile-label"><?php esc_html_e( 'On that pace, projected so far', 'aid-cuts-tracker' ); ?></p>
				<p class="act-tile-num" data-act-ticker><?php echo esc_html( $n( $proj_now ) ); ?></p>
				<p class="act-tile-note"><?php esc_html_e( 'The 2030 total spread evenly from January 2025. The paper gives no year-by-year figures.', 'aid-cuts-tracker' ); ?></p>
			</div>
			<?php if ( $ic ) : ?>
			<div class="act-tile act-tile-est">
				<p class="act-tile-label"><?php esc_html_e( 'Estimated deaths in year one', 'aid-cuts-tracker' ); ?></p>
				<p class="act-tile-num"><?php echo esc_html( $n( $ic['total'] ) ); ?></p>
				<p class="act-tile-note">
					<?php
					printf(
						/* translators: %s: children */
						esc_html__( '%s of them children. Impact Counter, Boston University, to Jan 2026.', 'aid-cuts-tracker' ),
						esc_html( $n( $ic['under5'] ) )
					);
					?>
				</p>
			</div>
			<?php endif; ?>
			<?php if ( $zam ) : ?>
			<div class="act-tile act-tile-count">
				<p class="act-tile-label"><?php esc_html_e( 'Counted, not modeled', 'aid-cuts-tracker' ); ?></p>
				<p class="act-tile-num">+26%</p>
				<p class="act-tile-note">
					<?php
					printf(
						/* translators: %s: recorded deaths */
						esc_html__( 'HIV deaths in USAID-run provinces of Zambia: %s recorded deaths by April 2026. NBER, Dec 2026.', 'aid-cuts-tracker' ),
						esc_html( $n( $zam['deaths_recorded'] ) )
					);
					?>
				</p>
			</div>
			<?php endif; ?>
		</div>
		<?php include ACT_DIR . 'templates/share.php'; ?>
	</section>

	<section class="act-section" aria-labelledby="act-timeline-h">
		<div class="act-section-head">
			<h2 id="act-timeline-h"><?php esc_html_e( 'Projected deaths, 2025 to 2030, and estimates so far', 'aid-cuts-tracker' ); ?></h2>
			<div class="act-seg" role="group" aria-label="<?php esc_attr_e( 'Time range', 'aid-cuts-tracker' ); ?>" hidden>
				<button type="button" data-range="all" aria-pressed="true"><?php esc_html_e( '2025 to 2030', 'aid-cuts-tracker' ); ?></button>
				<button type="button" data-range="near" aria-pressed="false"><?php esc_html_e( 'To date', 'aid-cuts-tracker' ); ?></button>
			</div>
		</div>
		<p class="act-sub"><?php esc_html_e( 'Cumulative deaths. The red line is the Lancet projection at an even pace, with its uncertainty range shaded; the dashed line is children under five. Blue points are independent estimates of deaths that have already happened.', 'aid-cuts-tracker' ); ?></p>
		<div class="act-viz act-timeline" data-act-timeline aria-hidden="true"></div>

		<div class="act-table-wrap">
			<table class="act-table act-table-est">
				<caption><?php esc_html_e( 'Projection vs estimates at each estimate date', 'aid-cuts-tracker' ); ?></caption>
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Date', 'aid-cuts-tracker' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Estimate', 'aid-cuts-tracker' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Estimated deaths', 'aid-cuts-tracker' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Projection to that date', 'aid-cuts-tracker' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				$rows = array_filter( $est['estimates'] ?? [], static fn( $e ) => ! empty( $e['total'] ) );
				usort( $rows, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
				foreach ( $rows as $e ) :
					$f  = max( 0, min( 1, ( strtotime( $e['date'] ) - $t0 ) / max( 1, $t1 - $t0 ) ) );
					$pj = (int) round( ( $proj['total']['central'] ?? 0 ) * $f );
					?>
					<tr>
						<td class="act-est-date"><?php echo esc_html( $d( $e['date'] ) ); ?></td>
						<td class="act-est-name"><a href="<?php echo esc_url( $e['url'] ); ?>" rel="noopener" target="_blank"><?php echo esc_html( $e['label'] ); ?></a></td>
						<td class="num" data-label="<?php esc_attr_e( 'Estimated deaths', 'aid-cuts-tracker' ); ?>">
							<?php echo esc_html( $n( $e['total'] ) ); ?>
							<?php if ( ! empty( $e['high'] ) && $e['high'] > $e['total'] ) : ?>
								<span class="act-muted"><?php echo esc_html( sprintf( '(to %s)', $n( $e['high'] ) ) ); ?></span>
							<?php endif; ?>
						</td>
						<td class="num" data-label="<?php esc_attr_e( 'Projection by then', 'aid-cuts-tracker' ); ?>"><?php echo esc_html( $n( $pj ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="act-note"><?php esc_html_e( 'These aren\'t like-for-like. The Lancet model covers all USAID programs in 133 countries, including nutrition, water, education and humanitarian aid, and assumes funding falls to the lowest tier everywhere. The estimates cover narrower sets of programs. A gap between them is a question, not a contradiction.', 'aid-cuts-tracker' ); ?></p>
	</section>

	<section class="act-section" aria-labelledby="act-map-h">
		<div class="act-section-head">
			<h2 id="act-map-h"><?php esc_html_e( 'Where the aid stopped', 'aid-cuts-tracker' ); ?></h2>
			<div class="act-seg" role="group" aria-label="<?php esc_attr_e( 'Map measure', 'aid-cuts-tracker' ); ?>" hidden>
				<button type="button" data-layer="deaths" aria-pressed="true"><?php esc_html_e( 'Implied deaths', 'aid-cuts-tracker' ); ?></button>
				<button type="button" data-layer="cut" aria-pressed="false"><?php esc_html_e( 'Dollars cut', 'aid-cuts-tracker' ); ?></button>
				<button type="button" data-layer="percap" aria-pressed="false"><?php esc_html_e( 'Per person', 'aid-cuts-tracker' ); ?></button>
			</div>
		</div>
		<p class="act-sub" data-act-map-sub><?php esc_html_e( 'Implied deaths in fiscal year 2025 from the drop in US global health and humanitarian aid to each country, FY2024 to FY2025, at the Center for Global Development\'s cost per life saved. Darker red is higher.', 'aid-cuts-tracker' ); ?></p>
		<div class="act-viz act-map" data-act-map aria-hidden="true"></div>
		<div class="act-legend" data-act-legend></div>

		<div class="act-table-wrap act-scroll">
			<table class="act-table" data-act-countries>
				<caption><?php esc_html_e( 'Countries with the largest implied deaths, FY2025', 'aid-cuts-tracker' ); ?></caption>
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Country', 'aid-cuts-tracker' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Implied deaths', 'aid-cuts-tracker' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Health aid cut', 'aid-cuts-tracker' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Humanitarian aid cut', 'aid-cuts-tracker' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Per person', 'aid-cuts-tracker' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( array_slice( $act['countries'] ?? [], 0, 25 ) as $c ) : ?>
					<tr>
						<td><?php echo esc_html( $c['name'] ); ?></td>
						<td class="num"><?php echo esc_html( $n( $c['implied_deaths'] ) ); ?></td>
						<td class="num">$<?php echo esc_html( $m( $c['cut_health'] ) ); ?></td>
						<td class="num">$<?php echo esc_html( $m( $c['cut_humanitarian'] ) ); ?></td>
						<td class="num"><?php echo ! empty( $c['pop'] ) ? esc_html( '$' . number_format_i18n( $c['cut'] / $c['pop'], 2 ) ) : '&ndash;'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="act-note">
			<?php
			printf(
				/* translators: 1: implied total, 2: hq health, 3: hq humanitarian */
				esc_html__( 'Across every country the method implies %1$s deaths, close to CGD\'s own 1.6 million for the same comparison. It is a rough guide: it applies one average cost per life to every country. Not on the map: %2$s of health and %3$s of humanitarian money in FY2024 that was booked to the United States and other high-income countries (mostly US contractors and agency headquarters: WHO, Gavi and the Global Fund in Geneva, WFP in Rome) and can\'t be placed on the countries it served. Like the Lancet study, the map leaves out high-income countries.', 'aid-cuts-tracker' ),
				esc_html( $n( $fund['implied_deaths_total'] ?? 0 ) ),
				'$' . esc_html( number_format_i18n( ( $fund['hq']['health']['fy2024'] ?? 0 ) / 1e9, 1 ) ) . 'B',
				'$' . esc_html( number_format_i18n( ( $fund['hq']['humanitarian']['fy2024'] ?? 0 ) / 1e9, 1 ) ) . 'B'
			);
			?>
		</p>
	</section>

	<?php if ( $ic ) : ?>
	<section class="act-section" aria-labelledby="act-year1-h">
		<h2 id="act-year1-h"><?php esc_html_e( 'Year one, by cause', 'aid-cuts-tracker' ); ?></h2>
		<p class="act-sub"><?php esc_html_e( 'Modeled deaths in the first year of the cuts, January 2025 to January 2026. Impact Counter (Boston University), frozen at the one-year mark.', 'aid-cuts-tracker' ); ?></p>
		<ol class="act-bars" data-act-bars>
			<?php
			$bars = $ic['breakdown'];
			usort( $bars, static fn( $a, $b ) => $b['deaths'] <=> $a['deaths'] );
			$bmax = $bars ? $bars[0]['deaths'] : 1;
			foreach ( $bars as $b ) :
				?>
				<li>
					<span class="act-bar-label"><?php echo esc_html( $b['label'] ); ?></span>
					<span class="act-bar-track"><span class="act-bar" style="--w:<?php echo esc_attr( round( 100 * $b['deaths'] / $bmax, 2 ) ); ?>%"></span></span>
					<span class="act-bar-val"><?php echo esc_html( $n( $b['deaths'] ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>
	<?php endif; ?>

	<?php if ( $zam ) : ?>
	<section class="act-section act-counted" aria-labelledby="act-zambia-h">
		<h2 id="act-zambia-h"><?php esc_html_e( 'The first count of real deaths: Zambia', 'aid-cuts-tracker' ); ?></h2>
		<p class="act-sub"><?php echo esc_html( $zam['scope'] ); ?></p>
		<ul class="act-facts">
			<li><strong><?php echo esc_html( $zam['headline'] ); ?></strong></li>
			<?php foreach ( $zam['facts'] as $f ) : ?>
				<li><?php echo esc_html( $f ); ?></li>
			<?php endforeach; ?>
		</ul>
		<p class="act-note">
			<a href="<?php echo esc_url( $zam['url'] ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'NBER working paper w36054', 'aid-cuts-tracker' ); ?></a>
			&middot;
			<a href="<?php echo esc_url( $zam['coverage'] ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'NPR coverage, 9 Dec 2026', 'aid-cuts-tracker' ); ?></a>
		</p>
	</section>
	<?php endif; ?>

	<?php if ( ! empty( $est['studies'] ) ) : ?>
	<section class="act-section act-studies" aria-labelledby="act-studies-h">
		<h2 id="act-studies-h"><?php esc_html_e( 'Other studies of the cuts', 'aid-cuts-tracker' ); ?></h2>
		<p class="act-sub"><?php esc_html_e( 'Narrower studies of one disease or a few countries. Their figures cover less than the Lancet projection, so they are not added to the timeline.', 'aid-cuts-tracker' ); ?></p>
		<div class="act-study-grid">
			<?php foreach ( $est['studies'] as $s ) : ?>
				<article class="act-study act-study-<?php echo esc_attr( $s['kind'] ); ?>">
					<p class="act-study-kind"><?php echo esc_html( $s['kind_label'] ); ?></p>
					<h3><?php echo esc_html( $s['label'] ); ?></h3>
					<p class="act-study-fig"><strong><?php echo esc_html( $s['figure'] ); ?></strong> <span><?php echo esc_html( $s['figure_note'] ); ?></span></p>
					<ul>
						<?php foreach ( $s['facts'] as $f ) : ?>
							<li><?php echo esc_html( $f ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p class="act-note"><?php echo esc_html( $s['scope'] ); ?> <a href="<?php echo esc_url( $s['url'] ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'Read the study', 'aid-cuts-tracker' ); ?></a></p>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( ! empty( $proj['retrospective'] ) ) : $r = $proj['retrospective']; ?>
	<section class="act-section" aria-labelledby="act-before-h">
		<h2 id="act-before-h"><?php esc_html_e( 'What USAID funding prevented, 2001 to 2021', 'aid-cuts-tracker' ); ?></h2>
		<p class="act-sub">
			<?php
			printf(
				/* translators: 1: deaths averted, 2: children */
				esc_html__( 'The same Lancet study estimates USAID funding prevented %1$s deaths over those 21 years, %2$s of them children under five. Deaths prevented by cause:', 'aid-cuts-tracker' ),
				esc_html( $n( $r['deaths_averted']['central'] ) ),
				esc_html( $n( $r['under5_averted']['central'] ) )
			);
			?>
		</p>
		<ol class="act-bars act-bars-past">
			<?php
			$bmax = max( array_column( $r['by_cause_averted'], 'deaths' ) );
			foreach ( $r['by_cause_averted'] as $b ) :
				?>
				<li>
					<span class="act-bar-label"><?php echo esc_html( $b['cause'] ); ?></span>
					<span class="act-bar-track"><span class="act-bar" style="--w:<?php echo esc_attr( round( 100 * $b['deaths'] / $bmax, 2 ) ); ?>%"></span></span>
					<span class="act-bar-val"><?php echo esc_html( $m( $b['deaths'] ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>
	<?php endif; ?>

	<section class="act-section act-support" id="act-share-end" aria-labelledby="act-support-h">
		<div class="act-support-copy">
			<h2 id="act-support-h"><?php esc_html_e( 'Keep this tracker going', 'aid-cuts-tracker' ); ?></h2>
			<p><?php esc_html_e( 'The Deprogrammer Project is independent and reader-supported, with no ads and no paywall. Every new estimate on this page is checked against its source by hand. A tip of any size helps keep it updated through 2030.', 'aid-cuts-tracker' ); ?></p>
			<a class="act-kofi" href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="band"><?php echo act_icon( 'kofi' ); // phpcs:ignore ?><span><?php esc_html_e( 'Tip on Ko-fi', 'aid-cuts-tracker' ); ?></span></a>
		</div>
		<?php include ACT_DIR . 'templates/share.php'; ?>
	</section>

	<section class="act-section act-sources" aria-labelledby="act-src-h">
		<h2 id="act-src-h"><?php esc_html_e( 'Sources and method', 'aid-cuts-tracker' ); ?></h2>
		<dl>
			<dt><?php esc_html_e( 'Projection', 'aid-cuts-tracker' ); ?></dt>
			<dd>
				<?php echo esc_html( $proj['citation'] ?? '' ); ?>
				<a href="<?php echo esc_url( 'https://doi.org/' . ( $proj['doi'] ?? '' ) ); ?>" rel="noopener" target="_blank">doi:<?php echo esc_html( $proj['doi'] ?? '' ); ?></a>
				<?php echo esc_html( ' ' . ( $proj['scenario'] ?? '' ) . ' ' . ( $proj['pace_note'] ?? '' ) ); ?>
			</dd>
			<dt><?php esc_html_e( 'Estimates and counts', 'aid-cuts-tracker' ); ?></dt>
			<dd><ul>
				<?php foreach ( array_merge( $est['estimates'] ?? [], $est['observed'] ?? [] ) as $e ) : ?>
					<li>
						<a href="<?php echo esc_url( $e['url'] ?? $e['coverage'] ); ?>" rel="noopener" target="_blank"><?php echo esc_html( $e['label'] ); ?></a>:
						<?php echo esc_html( $e['scope'] ?? ( $e['range_note'] ?? '' ) ); ?>
						<?php if ( ! empty( $e['method'] ) ) : ?><?php echo esc_html( ' ' . $e['method'] ); ?><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul></dd>
			<?php if ( ! empty( $est['studies'] ) ) : ?>
				<dt><?php esc_html_e( 'Other studies', 'aid-cuts-tracker' ); ?></dt>
				<dd><ul>
					<?php foreach ( $est['studies'] as $s ) : ?>
						<li><?php echo esc_html( $s['citation'] . ' ' ); ?><a href="<?php echo esc_url( $s['url'] ); ?>" rel="noopener" target="_blank">doi:<?php echo esc_html( preg_replace( '#^https://doi.org/#', '', $s['url'] ) ); ?></a></li>
					<?php endforeach; ?>
				</ul></dd>
			<?php endif; ?>
			<?php foreach ( $est['other_projections'] ?? [] as $o ) : ?>
				<dt><?php esc_html_e( 'Related projection', 'aid-cuts-tracker' ); ?></dt>
				<dd>
					<?php echo esc_html( $o['citation'] . ' ' . $o['scope'] . ' ' ); ?>
					<?php foreach ( $o['scenarios'] as $s ) : ?>
						<?php echo esc_html( sprintf( '%s: %s deaths by 2030 (%s children under five). ', $s['name'], $m( $s['total'] ), $m( $s['under5'] ) ) ); ?>
					<?php endforeach; ?>
					<a href="<?php echo esc_url( $o['url'] ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'Report', 'aid-cuts-tracker' ); ?></a>
				</dd>
			<?php endforeach; ?>
			<dt><?php esc_html_e( 'Map', 'aid-cuts-tracker' ); ?></dt>
			<dd>
				<?php
				printf(
					/* translators: 1: method */
					esc_html__( 'US obligations by country from %1$s, budget accounts for global health (incl. PEPFAR) and for humanitarian and food aid, fiscal year 2024 (Oct 2023 to Sep 2024) vs fiscal year 2025. Population: World Bank, 2024. %2$s Obligations include money pulled back from cancelled awards, so they show the cuts sooner than spending does.', 'aid-cuts-tracker' ),
					'<a href="https://www.usaspending.gov/" rel="noopener" target="_blank">USAspending.gov</a>',
					esc_html( $fund['method'] ?? '' )
				);
				?>
			</dd>
			<?php if ( ! empty( $est['funding']['gao_2026'] ) ) : ?>
				<dt><?php esc_html_e( 'The cuts', 'aid-cuts-tracker' ); ?></dt>
				<dd><a href="<?php echo esc_url( $est['funding']['gao_url'] ); ?>" rel="noopener" target="_blank"><?php echo esc_html( $est['funding']['gao_2026'] ); ?></a></dd>
			<?php endif; ?>
		</dl>
		<p class="act-note">
			<?php
			printf(
				/* translators: 1: estimates checked date, 2: data built date */
				esc_html__( 'Estimates last checked %1$s. Funding data pulled %2$s. New estimates are added as they are published.', 'aid-cuts-tracker' ),
				esc_html( $d( $est['updated'] ?? '' ) ),
				esc_html( $d( substr( (string) ( $act['built'] ?? '' ), 0, 10 ) ) )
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
		<a href="<?php echo esc_url( home_url( '/network/' ) ); ?>"><?php esc_html_e( 'Deprogramming network', 'aid-cuts-tracker' ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
		<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( $kofi ); ?>" target="_blank" rel="noopener" data-kofi="footer"><?php esc_html_e( 'Support on Ko-fi', 'aid-cuts-tracker' ); ?></a>
		<?php if ( '' !== $site_menu && apply_filters( 'scrim_site_privacy_url', '' ) ) : ?>
			<span class="act-foot-sep" aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( apply_filters( 'scrim_site_privacy_url', '' ) ); ?>"><?php esc_html_e( 'Privacy', 'aid-cuts-tracker' ); ?></a>
		<?php endif; ?>
		<?php echo '' !== $site_menu ? (string) apply_filters( 'scrim_site_credit', '' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
