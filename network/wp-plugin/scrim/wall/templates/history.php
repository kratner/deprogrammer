<?php
/**
 * FILE: history.php
 * PATH: network/wp-plugin/scrim/wall/templates/history.php
 *
 * The full watch history (see Scrim_Wall_History). The page ships only the index (days and counts);
 * assets/history.js lays out every day up front from those counts, renders just the rows
 * near the viewport, fetches one month of videos at a time as they come into range, and
 * drives the date scrubber on the right.
 */

defined( 'ABSPATH' ) || exit;

$scrim_wall_page    = get_queried_object();
$scrim_wall_data    = Scrim_Wall_History::client_data();
$scrim_wall_home    = get_permalink( $scrim_wall_page );
$scrim_wall_preload = Scrim_Wall_History::preload_url();
$scrim_wall_cats    = $scrim_wall_data ? $scrim_wall_data['cats'] : [];
$scrim_wall_counts  = [];
if ( $scrim_wall_data ) {
	foreach ( $scrim_wall_data['days'] as $scrim_wall_d ) {
		foreach ( $scrim_wall_d[2] as $scrim_wall_ci => $scrim_wall_n ) {
			$scrim_wall_counts[ $scrim_wall_ci ] = ( $scrim_wall_counts[ $scrim_wall_ci ] ?? 0 ) + $scrim_wall_n;
		}
	}
}
$scrim_wall_fmt = static function ( $ymd, $fmt = 'M j, Y' ) {
	return wp_date( $fmt, strtotime( $ymd . ' 12:00' ) );
};
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://i.ytimg.com">
<link rel="preconnect" href="https://yt3.ggpht.com">
<?php if ( $scrim_wall_preload ) : ?>
<link rel="preload" as="fetch" type="application/json" crossorigin="anonymous" href="<?php echo esc_url( $scrim_wall_preload ); ?>">
<?php endif; ?>
<?php wp_print_inline_script_tag( "try{var t=localStorage.getItem('cn-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);}catch(e){}" ); // a saved light/dark choice, before first paint (no flash) ?>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'cn cn-history-page' ); ?>>
<?php wp_body_open(); ?>
<a class="cn-skip" href="#cn-hist"><?php esc_html_e( 'Skip to videos', 'scrim' ); ?></a>

<header class="cn-top">
	<div class="cn-wrap cn-top-row">
		<div class="cn-brand">
			<a class="cn-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php echo Scrim_Wall_Page::logo_html( get_bloginfo( 'name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
			</a>
			<span class="cn-brand-sep" aria-hidden="true">/</span>
			<a class="cn-crumb" href="<?php echo esc_url( $scrim_wall_home ); ?>"><?php echo esc_html( get_the_title( $scrim_wall_page ) ); ?></a>
			<span class="cn-brand-sep cn-crumb-sep" aria-hidden="true">/</span>
			<h1 class="cn-title"><?php esc_html_e( 'Watch history', 'scrim' ); ?></h1>
		</div>
		<div class="cn-top-actions">
			<?php echo Scrim_Wall_Page::site_menu(); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
			<a class="cn-back-link" href="<?php echo esc_url( $scrim_wall_home ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg><span><?php esc_html_e( 'Back to the network', 'scrim' ); ?></span></a>
			<button type="button" class="cn-theme" aria-label="<?php esc_attr_e( 'Switch between light and dark mode', 'scrim' ); ?>" hidden>
				<svg class="cn-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
				<svg class="cn-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
			</button>
		</div>
	</div>
	<?php if ( $scrim_wall_data ) : ?>
	<nav class="cn-wrap cn-filters-row" aria-label="<?php esc_attr_e( 'Filter by category', 'scrim' ); ?>">
		<button type="button" class="cn-chip" data-filter="all" aria-pressed="true"><?php esc_html_e( 'All', 'scrim' ); ?> <span class="cn-chip-n"><?php echo esc_html( number_format_i18n( $scrim_wall_data['total'] ) ); ?></span></button>
		<?php foreach ( $scrim_wall_cats as $scrim_wall_ci => [ $scrim_wall_key, $scrim_wall_label ] ) :
			if ( empty( $scrim_wall_counts[ $scrim_wall_ci ] ) ) {
				continue;
			} ?>
			<button type="button" class="cn-chip" data-filter="<?php echo esc_attr( $scrim_wall_key ); ?>" aria-pressed="false"><?php echo esc_html( $scrim_wall_label ); ?> <span class="cn-chip-n"><?php echo esc_html( number_format_i18n( $scrim_wall_counts[ $scrim_wall_ci ] ) ); ?></span></button>
		<?php endforeach; ?>
	</nav>
	<?php endif; ?>
</header>

<main id="cn-hist-main">
	<div class="cn-wrap cn-intro-band">
		<p class="cn-intro"><?php
		if ( $scrim_wall_data ) {
			echo esc_html(
				sprintf(
					/* translators: 1: number of videos, 2: date like "Oct 7, 2026" */
					__( 'Every news video the curator has watched from the network, newest first: %1$s videos since %2$s.', 'scrim' ),
					number_format_i18n( $scrim_wall_data['total'] ),
					$scrim_wall_fmt( end( $scrim_wall_data['days'] )[0] )
				)
			);
		} else {
			esc_html_e( 'No watch history has been published yet.', 'scrim' );
		}
		?></p>
		<?php if ( $scrim_wall_data ) : ?>
			<p class="cn-meta"><?php
				/* translators: %s: date like "Nov 19" */
				echo esc_html( sprintf( __( 'updated %s', 'scrim' ), $scrim_wall_fmt( $scrim_wall_data['updated'], 'M j' ) ) );
			?></p>
		<?php endif; ?>
	</div>

	<?php if ( $scrim_wall_data ) : ?>
	<div class="cn-wrap">
		<div class="cn-hist" id="cn-hist" tabindex="-1" aria-label="<?php esc_attr_e( 'Watch history, newest first', 'scrim' ); ?>">
			<noscript><p class="cn-empty"><?php esc_html_e( 'The full history needs JavaScript. The latest videos are on the network page.', 'scrim' ); ?> <a href="<?php echo esc_url( $scrim_wall_home ); ?>"><?php esc_html_e( 'Go to the network', 'scrim' ); ?></a></p></noscript>
		</div>
		<p class="cn-hist-end" hidden><?php
			/* translators: %s: date like "Oct 7, 2026" */
			echo esc_html( sprintf( __( 'That\'s everything since %s.', 'scrim' ), $scrim_wall_fmt( end( $scrim_wall_data['days'] )[0] ) ) );
		?> <a href="<?php echo esc_url( $scrim_wall_home ); ?>"><?php esc_html_e( 'Back to the network', 'scrim' ); ?></a></p>
	</div>

	<div class="cn-scrub" hidden>
		<div class="cn-scrub-track">
			<div class="cn-scrub-labels" aria-hidden="true"></div>
			<div class="cn-scrub-hover" aria-hidden="true"><span></span></div>
			<div class="cn-scrub-thumb" role="slider" tabindex="0" aria-label="<?php esc_attr_e( 'Jump to a date', 'scrim' ); ?>" aria-orientation="vertical" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
				<span class="cn-scrub-bubble"></span>
			</div>
		</div>
	</div>
	<script type="application/json" id="cn-history-data"><?php echo wp_json_encode( $scrim_wall_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
	<?php endif; ?>
</main>

<?php include SCRIM_WALL_DIR . 'templates/footer.php'; ?>
<?php wp_footer(); ?>
</body>
</html>
