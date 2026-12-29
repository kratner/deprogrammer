<?php
/**
 * FILE: network.php
 * PATH: network/wp-plugin/scrim/wall/templates/network.php
 *
 * Full-page template for the Deprogramming network page (see Scrim_Wall_Page). Works without
 * JavaScript: every card is in the HTML, and network.js only adds filtering, "show more",
 * live relative times, the in-page player and AJAX form submission.
 */

defined( 'ABSPATH' ) || exit;

$scrim_wall_cats     = Scrim_Wall_Lineup::category_labels();
$scrim_wall_channels = Scrim_Wall_Lineup::channels();
// Filter chips only for categories with channels (1.27.0): a new, still empty category would filter to nothing.
$scrim_wall_chip_cats = array_intersect_key( $scrim_wall_cats, array_flip( array_column( $scrim_wall_channels, 'category' ) ) );
$scrim_wall_watched  = Scrim_Wall_Lineup::watched();
// Uploads already shown under "Recently watched" don't repeat in the uploads feed.
$scrim_wall_seen     = array_flip( array_column( $scrim_wall_watched['items'], 'id' ) );
$scrim_wall_stream   = array_values( array_filter( Scrim_Wall_Feeds::stream(), static fn( $v ) => ! isset( $scrim_wall_seen[ $v['id'] ] ) ) );
$scrim_wall_cache    = Scrim_Wall_Feeds::cache();
$scrim_wall_latest   = Scrim_Wall_Feeds::latest();
$scrim_wall_hl       = array_slice( Scrim_Wall_Highlights::current(), 0, Scrim_Wall_Highlights::SHOW );
$scrim_wall_hl_more  = $scrim_wall_hl ? Scrim_Wall_Highlights::archive( $scrim_wall_hl ) : []; // "See all highlights", newest first
// Scrim hero: the first highlight, or since 1.18.0 the first Showcase video, fills the
// screen under the top bar. When it's the first highlight, the Highlighted section starts at
// the second one (its feature card is skipped). In Studio's canvas (1.16.0), the video being edited.
$scrim_wall_hero     = Scrim_Wall_Page::hero();
$scrim_wall_hero_hl  = $scrim_wall_hero && 'file' !== $scrim_wall_hero['provider'] && $scrim_wall_hl && $scrim_wall_hl[0]['id'] === $scrim_wall_hero['id'];
$scrim_wall_hl_shown = $scrim_wall_hl && ( ! $scrim_wall_hero_hl || count( $scrim_wall_hl ) > 1 || $scrim_wall_hl_more || Scrim_Wall_Members::enabled() );
$scrim_wall_show     = Scrim_Wall_Showcase::cards();
// Sections "Edit this page" can reorder and hide (keys match Scrim_Wall_Members::sanitize_layout()).
$scrim_wall_sections = [
	'highlights' => __( 'Highlighted', 'scrim' ),
	'latest'  => __( 'The Latest', 'scrim' ),
	'showcase' => __( 'Showcase', 'scrim' ),
	'watched' => __( 'Recently watched', 'scrim' ),
	'uploads' => __( 'Latest from the network', 'scrim' ),
	'saved'   => __( 'Saved for later', 'scrim' ),
	'lineup'  => __( 'The lineup', 'scrim' ),
	'suggest' => __( 'Suggest a channel', 'scrim' ),
];
if ( ! Scrim_Wall_Members::enabled() ) {
	unset( $scrim_wall_sections['saved'] );
}
if ( ! $scrim_wall_hl_shown ) {
	unset( $scrim_wall_sections['highlights'] );
}
if ( ! $scrim_wall_show ) {
	unset( $scrim_wall_sections['showcase'] );
}
$scrim_wall_updated  = (int) $scrim_wall_cache['refreshed_at'];
$scrim_wall_guide    = Scrim_Wall_Settings::get( 'field_guide' ) ? Scrim_Wall_Page::field_guide() : [];
$scrim_wall_page     = get_queried_object();
$scrim_wall_intro    = trim( (string) $scrim_wall_page->post_content );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://i.ytimg.com">
<link rel="preconnect" href="https://yt3.ggpht.com">
<?php wp_print_inline_script_tag( "try{var t=localStorage.getItem('cn-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);}catch(e){}" ); // a saved light/dark choice, before first paint (no flash) ?>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'cn' ); ?>>
<?php wp_body_open(); ?>
<a class="cn-skip" href="#cn-stream"><?php esc_html_e( 'Skip to videos', 'scrim' ); ?></a>

<header class="cn-top">
	<div class="cn-wrap cn-top-row">
		<div class="cn-brand">
			<a class="cn-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php echo Scrim_Wall_Page::logo_html( get_bloginfo( 'name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
			</a>
			<span class="cn-brand-sep" aria-hidden="true">/</span>
			<h1 class="cn-title"><?php echo esc_html( get_the_title( $scrim_wall_page ) ); ?></h1>
		</div>
		<div class="cn-top-actions">
			<?php echo Scrim_Wall_Page::site_menu(); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the theme. ?>
			<?php if ( Scrim_Wall_Page::support_url() ) : ?>
				<a class="cn-support-link" href="<?php echo esc_url( Scrim_Wall_Page::support_url() ); ?>" target="_blank" rel="noopener" data-support="topbar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg><?php esc_html_e( 'Support', 'scrim' ); ?></a>
			<?php endif; ?>
			<a class="cn-suggest-link" href="#cn-suggest"><?php esc_html_e( 'Suggest a channel', 'scrim' ); ?></a>
			<?php if ( Scrim_Wall_Members::enabled() ) : ?>
				<div class="cn-signin-wrap">
					<button type="button" class="cn-signin" aria-expanded="false" aria-controls="cn-auth" hidden><?php esc_html_e( 'Sign in', 'scrim' ); ?></button>
					<div class="cn-auth" id="cn-auth" role="dialog" aria-labelledby="cn-auth-h" hidden>
						<button type="button" class="cn-auth-close" aria-label="<?php esc_attr_e( 'Close', 'scrim' ); ?>">×</button>
						<p class="cn-auth-h" id="cn-auth-h"><?php /* translators: %s: the wall's name */ echo esc_html( sprintf( __( 'Sign in to %s', 'scrim' ), Scrim_Wall_Plugin::name() ) ); ?></p>
						<p class="cn-auth-sub"><?php esc_html_e( 'Follow channels and save videos for later. Free, no password.', 'scrim' ); ?></p>
						<div class="cn-gsi" id="cn-gsi"></div>
						<p class="cn-auth-or"><span><?php esc_html_e( 'or', 'scrim' ); ?></span></p>
						<form class="cn-auth-form" novalidate>
							<label for="cn-auth-email"><?php esc_html_e( 'Email me a sign-in link', 'scrim' ); ?></label>
							<div class="cn-auth-row">
								<input id="cn-auth-email" name="email" type="email" autocomplete="email" required maxlength="190" placeholder="you@example.com">
								<button type="submit" class="cn-btn cn-btn-primary"><?php esc_html_e( 'Send link', 'scrim' ); ?></button>
							</div>
							<div class="cn-hp" aria-hidden="true"><label for="cn-auth-website">Website</label><input id="cn-auth-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
							<label class="cn-auth-check"><input type="checkbox" name="newsletter" id="cn-auth-newsletter" value="1"> <?php esc_html_e( 'Also email me the weekly roundup (you\'ll confirm by email; unsubscribe anytime)', 'scrim' ); ?></label>
							<p class="cn-auth-status" role="status" aria-live="polite"></p>
						</form>
						<p class="cn-auth-fine"><?php
							$scrim_wall_pp = Scrim_Wall_Page::privacy_url();
							esc_html_e( 'We store your name and email to run your account, plus the channels you follow and videos you save.', 'scrim' );
							if ( $scrim_wall_pp ) {
								echo ' <a href="' . esc_url( $scrim_wall_pp ) . '">' . esc_html__( 'Privacy policy', 'scrim' ) . '</a>';
							}
						?></p>
					</div>
				</div>
				<div class="cn-account" hidden>
					<button type="button" class="cn-account-btn" aria-haspopup="true" aria-expanded="false" aria-label="<?php esc_attr_e( 'Your account', 'scrim' ); ?>"><img alt="" width="32" height="32"></button>
					<div class="cn-account-menu" role="menu" hidden>
						<p class="cn-account-name"></p>
						<button type="button" role="menuitem" data-act="mine"><?php esc_html_e( 'My network', 'scrim' ); ?></button>
						<button type="button" role="menuitem" data-act="saved"><?php esc_html_e( 'Saved videos', 'scrim' ); ?></button>
						<?php if ( Scrim_Wall_Page::support_url() ) : ?>
							<a role="menuitem" href="<?php echo esc_url( Scrim_Wall_Page::support_url() ); ?>" target="_blank" rel="noopener" data-support="account_menu"><?php esc_html_e( 'Support the project', 'scrim' ); ?></a>
						<?php endif; ?>
						<button type="button" role="menuitem" data-act="logout"><?php esc_html_e( 'Sign out', 'scrim' ); ?></button>
						<button type="button" role="menuitem" data-act="delete" class="cn-danger"><?php esc_html_e( 'Delete my account', 'scrim' ); ?></button>
					</div>
				</div>
			<?php endif; ?>
			<button type="button" class="cn-theme" aria-label="<?php esc_attr_e( 'Switch between light and dark mode', 'scrim' ); ?>" hidden>
				<svg class="cn-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
				<svg class="cn-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
			</button>
		</div>
	</div>
	<nav class="cn-wrap cn-filters-row" aria-label="<?php esc_attr_e( 'Filter by category', 'scrim' ); ?>">
		<button type="button" class="cn-chip" data-filter="all" aria-pressed="true"><?php esc_html_e( 'All', 'scrim' ); ?></button>
		<?php if ( Scrim_Wall_Members::enabled() ) : ?>
			<button type="button" class="cn-chip cn-chip-mine" data-filter="mine" aria-pressed="false" hidden><?php esc_html_e( 'My network', 'scrim' ); ?></button>
		<?php endif; ?>
		<?php foreach ( $scrim_wall_chip_cats as $key => $label ) : ?>
			<button type="button" class="cn-chip" data-filter="<?php echo esc_attr( $key ); ?>" aria-pressed="false"><?php echo esc_html( $label ); ?></button>
		<?php endforeach; ?>
	</nav>
</header>

<?php if ( $scrim_wall_hero ) : ?>
<div class="cn-layout cn-layout--hero">
	<?php include SCRIM_WALL_DIR . 'templates/hero.php'; ?>
<div class="cn-flow">
<?php endif; ?>

<div class="cn-wrap cn-intro-band">
	<?php if ( '' !== $scrim_wall_intro ) : ?>
		<p class="cn-intro"><?php echo esc_html( wp_strip_all_tags( apply_filters( 'the_content', $scrim_wall_intro ) ) ); ?></p>
	<?php endif; ?>
	<p class="cn-meta">
		<?php
		/* translators: %d: number of channels */
		echo esc_html( sprintf( _n( '%d channel', '%d channels', count( $scrim_wall_channels ), 'scrim' ), count( $scrim_wall_channels ) ) );
		if ( $scrim_wall_updated ) {
			echo ' · ';
			printf(
				/* translators: %s: relative time */
				esc_html__( 'updated %s', 'scrim' ),
				'<time data-ago datetime="' . esc_attr( gmdate( 'c', $scrim_wall_updated ) ) . '">' . esc_html( Scrim_Wall_Page::ago( $scrim_wall_updated ) ) . '</time>'
			);
		}
		?>
	</p>
	<button type="button" class="cn-edit-btn" aria-expanded="false" aria-controls="cn-edit">
		<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4"/></svg>
		<?php esc_html_e( 'Edit this page', 'scrim' ); ?>
	</button>
</div>

<section class="cn-wrap cn-edit" id="cn-edit" aria-labelledby="cn-edit-h" hidden>
	<div class="cn-edit-card">
		<div class="cn-edit-head">
			<h2 class="cn-edit-h" id="cn-edit-h"><?php esc_html_e( 'Edit this page', 'scrim' ); ?></h2>
			<p class="cn-edit-note"></p>
		</div>
		<div class="cn-edit-grid">
			<fieldset class="cn-edit-group">
				<legend><?php esc_html_e( 'Sections', 'scrim' ); ?></legend>
				<p class="cn-edit-hint"><?php esc_html_e( 'Drag to reorder, or use the arrows. Untick to hide.', 'scrim' ); ?></p>
				<ol class="cn-edit-list">
					<?php foreach ( $scrim_wall_sections as $key => $label ) : ?>
						<li class="cn-edit-item" data-key="<?php echo esc_attr( $key ); ?>" draggable="true">
							<span class="cn-grip" aria-hidden="true">⋮⋮</span>
							<label><input type="checkbox" checked data-show="<?php echo esc_attr( $key ); ?>"> <?php echo esc_html( $label ); ?></label>
							<span class="cn-edit-moves">
								<button type="button" data-move="-1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s section */ __( 'Move %s up', 'scrim' ), $label ) ); ?>">↑</button>
								<button type="button" data-move="1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s section */ __( 'Move %s down', 'scrim' ), $label ) ); ?>">↓</button>
							</span>
						</li>
					<?php endforeach; ?>
				</ol>
			</fieldset>
			<div class="cn-edit-side">
				<fieldset class="cn-edit-group">
					<legend><label for="cn-edit-cat"><?php esc_html_e( 'Open the page on', 'scrim' ); ?></label></legend>
					<select id="cn-edit-cat" class="cn-edit-select">
						<option value="all"><?php esc_html_e( 'All categories', 'scrim' ); ?></option>
						<?php if ( Scrim_Wall_Members::enabled() ) : ?>
							<option value="mine" data-members-only><?php esc_html_e( 'My network (channels I follow)', 'scrim' ); ?></option>
						<?php endif; ?>
						<?php foreach ( $scrim_wall_chip_cats as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</fieldset>
				<fieldset class="cn-edit-group">
					<legend><?php esc_html_e( 'Video layout', 'scrim' ); ?></legend>
					<label class="cn-radio"><input type="radio" name="cn-density" value="cards" checked> <?php esc_html_e( 'Big cards', 'scrim' ); ?></label>
					<label class="cn-radio"><input type="radio" name="cn-density" value="compact"> <?php esc_html_e( 'Compact list', 'scrim' ); ?></label>
				</fieldset>
			</div>
		</div>
		<div class="cn-edit-actions">
			<button type="button" class="cn-btn cn-edit-reset"><?php esc_html_e( 'Reset to default', 'scrim' ); ?></button>
			<button type="button" class="cn-btn cn-btn-primary cn-edit-done"><?php esc_html_e( 'Done', 'scrim' ); ?></button>
		</div>
	</div>
</section>

<main id="cn-main">
	<?php if ( $scrim_wall_hl_shown ) :
		$scrim_wall_f   = Scrim_Wall_Highlights::card( $scrim_wall_hl[0], 0 );
		$scrim_wall_fimg = 'https://i.ytimg.com/vi/' . $scrim_wall_f['id'];
		$scrim_wall_f_yt = 'youtube' === $scrim_wall_f['provider']; // a Vimeo highlight (1.29.0) has one picture, from Vimeo
		?>
	<section class="cn-wrap cn-section cn-highlights" id="cn-highlights" data-section="highlights" aria-labelledby="cn-hl-h">
		<div class="cn-stream-head">
			<div>
				<h2 class="cn-h2" id="cn-hl-h"><?php esc_html_e( 'Highlighted', 'scrim' ); ?></h2>
				<p class="cn-sub"><?php esc_html_e( 'Hand-picked by the curator', 'scrim' ); ?></p>
			</div>
			<?php if ( Scrim_Wall_Members::enabled() ) : ?>
				<button type="button" class="cn-btn cn-hl-suggest-btn" aria-expanded="false" aria-controls="cn-hl-form" hidden><?php esc_html_e( 'Suggest a video', 'scrim' ); ?></button>
			<?php endif; ?>
		</div>
		<?php if ( Scrim_Wall_Members::enabled() ) : ?>
			<form class="cn-hl-form" id="cn-hl-form" novalidate hidden>
				<p class="cn-hl-form-intro"><?php esc_html_e( 'Seen something everyone should watch? Suggest it for this section. The curator reviews every suggestion before anything is shown.', 'scrim' ); ?></p>
				<div class="cn-field">
					<label for="cn-hl-url"><?php esc_html_e( 'YouTube video link', 'scrim' ); ?> <span class="cn-req"><?php esc_html_e( '(required)', 'scrim' ); ?></span></label>
					<input id="cn-hl-url" name="url" type="text" inputmode="url" autocomplete="off" required maxlength="300" placeholder="https://www.youtube.com/watch?v=…">
				</div>
				<div class="cn-field">
					<label for="cn-hl-reason"><?php esc_html_e( 'Why it stands out', 'scrim' ); ?> <span class="cn-opt"><?php esc_html_e( '(optional)', 'scrim' ); ?></span></label>
					<textarea id="cn-hl-reason" name="reason" rows="2" maxlength="500"></textarea>
				</div>
				<label class="cn-auth-check cn-hl-anon"><input type="checkbox" name="anonymous" id="cn-hl-anonymous" value="1"> <span><?php esc_html_e( 'Suggest anonymously', 'scrim' ); ?><span class="cn-hl-anon-hint"><?php esc_html_e( 'The curator won\'t see who sent it, and you won\'t be credited if it\'s highlighted.', 'scrim' ); ?></span></span></label>
				<div class="cn-hp" aria-hidden="true"><label for="cn-hl-website">Website</label><input id="cn-hl-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
				<p class="cn-form-actions">
					<button type="submit" class="cn-btn cn-btn-primary"><?php esc_html_e( 'Send suggestion', 'scrim' ); ?></button>
					<button type="button" class="cn-btn cn-hl-cancel"><?php esc_html_e( 'Cancel', 'scrim' ); ?></button>
				</p>
				<p class="cn-form-status" role="status" aria-live="polite"></p>
			</form>
		<?php endif; ?>
		<?php if ( ! $scrim_wall_hero_hl ) : ?>
		<article class="cn-card cn-hl-feature" data-cat="<?php echo esc_attr( $scrim_wall_f['cat'] ); ?>" data-ch="<?php echo esc_attr( $scrim_wall_f['channel_id'] ); ?>" data-ts="0">
			<a class="cn-thumb" href="<?php echo esc_url( Scrim_Wall_Highlights::watch_url( $scrim_wall_f['id'] ) ); ?>" data-video="<?php echo esc_attr( $scrim_wall_f['id'] ); ?>" data-title="<?php echo esc_attr( $scrim_wall_f['title'] ); ?>" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true">
				<?php if ( $scrim_wall_f_yt ) : ?><img src="<?php echo esc_url( $scrim_wall_fimg . '/hqdefault.jpg' ); ?>" srcset="<?php echo esc_attr( $scrim_wall_fimg . '/mqdefault.jpg 320w, ' . $scrim_wall_fimg . '/hqdefault.jpg 480w, ' . $scrim_wall_fimg . '/sddefault.jpg 640w' ); ?>"<?php else : ?><img src="<?php echo esc_url( Scrim_Providers::thumbs( $scrim_wall_f['provider'], $scrim_wall_f['video'], $scrim_wall_f['thumb'] )[1] ); ?>"<?php endif; ?> sizes="(max-width: 759px) 100vw, 60vw" alt="" width="480" height="270" loading="eager" fetchpriority="high" decoding="async" data-hi>
				<span class="cn-tag"><?php echo esc_html( $scrim_wall_f['cat_label'] ); ?></span>
				<span class="cn-play" aria-hidden="true"></span>
			</a>
			<?php if ( Scrim_Wall_Members::enabled() && $scrim_wall_f_yt ) : ?>
				<button type="button" class="cn-save" aria-pressed="false" aria-label="<?php esc_attr_e( 'Save for later', 'scrim' ); ?>" data-video="<?php echo esc_attr( $scrim_wall_f['id'] ); ?>" data-title="<?php echo esc_attr( $scrim_wall_f['title'] ); ?>" data-channel-id="<?php echo esc_attr( $scrim_wall_f['channel_id'] ); ?>" data-channel="<?php echo esc_attr( $scrim_wall_f['channel_name'] ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4.5L5 21V4a1 1 0 0 1 1-1z"/></svg></button>
			<?php endif; ?>
			<div class="cn-hl-body">
				<h3 class="cn-card-title"><a href="<?php echo esc_url( Scrim_Wall_Highlights::watch_url( $scrim_wall_f['id'] ) ); ?>" data-video="<?php echo esc_attr( $scrim_wall_f['id'] ); ?>" data-title="<?php echo esc_attr( $scrim_wall_f['title'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $scrim_wall_f['title'] ); ?></a></h3>
				<?php if ( '' !== $scrim_wall_f['note'] ) : ?>
					<p class="cn-hl-note"><?php echo esc_html( $scrim_wall_f['note'] ); ?></p>
				<?php endif; ?>
				<p class="cn-card-meta">
					<?php echo Scrim_Wall_Page::avatar_html( $scrim_wall_f['avatar_channel'], 28, 'cn-avatar cn-avatar-sm', true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
					<a class="cn-card-channel" href="<?php echo esc_url( $scrim_wall_f['channel_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $scrim_wall_f['channel_name'] ); ?></a>
				</p>
			</div>
		</article>
		<?php endif; ?>
		<?php if ( count( $scrim_wall_hl ) > 1 ) : ?>
			<ol class="cn-grid cn-hl-grid">
				<?php foreach ( array_slice( $scrim_wall_hl, 1 ) as $scrim_wall_i => $h ) :
					$scrim_wall_card = Scrim_Wall_Highlights::card( $h, $scrim_wall_i + 1 );
					include SCRIM_WALL_DIR . 'templates/card.php';
				endforeach; ?>
			</ol>
		<?php endif; ?>
		<?php if ( $scrim_wall_hl_more ) :
			/* translators: %d: number of earlier highlights */
			$scrim_wall_hl_label = sprintf( _n( 'See all highlights (%d more)', 'See all highlights (%d more)', count( $scrim_wall_hl_more ), 'scrim' ), count( $scrim_wall_hl_more ) );
			// When the hero took the only current highlight, the section would be empty: open the archive.
			$scrim_wall_hl_open  = $scrim_wall_hero_hl && count( $scrim_wall_hl ) < 2;
			?>
			<div class="cn-hl-all">
				<p class="cn-hl-all-row"><button type="button" class="cn-btn cn-hl-all-btn" aria-expanded="<?php echo $scrim_wall_hl_open ? 'true' : 'false'; ?>" aria-controls="cn-hl-archive" data-label="<?php echo esc_attr( $scrim_wall_hl_label ); ?>" data-label-open="<?php esc_attr_e( 'Hide earlier highlights', 'scrim' ); ?>"><?php echo esc_html( $scrim_wall_hl_open ? __( 'Hide earlier highlights', 'scrim' ) : $scrim_wall_hl_label ); ?></button></p>
				<div class="cn-hl-archive" id="cn-hl-archive"<?php echo $scrim_wall_hl_open ? '' : ' hidden'; ?>>
					<h3 class="cn-hl-archive-h"><?php esc_html_e( 'Earlier highlights', 'scrim' ); ?></h3>
					<ol class="cn-grid cn-hl-grid cn-hl-archive-grid">
						<?php foreach ( $scrim_wall_hl_more as $scrim_wall_i => $h ) :
							$scrim_wall_card              = Scrim_Wall_Highlights::card( $h, 100 + $scrim_wall_i ); // lazy images
							$scrim_wall_card['time_html'] = '<span class="cn-hl-when">' . esc_html( sprintf( /* translators: %s: date */ __( 'Highlighted %s', 'scrim' ), wp_date( 'M j', Scrim_Wall_Highlights::fresh_from( $h ) ) ) ) . '</span>';
							include SCRIM_WALL_DIR . 'templates/card.php';
						endforeach; ?>
					</ol>
					<p class="cn-more-row cn-hl-more-row" hidden><button type="button" class="cn-btn cn-hl-more"><?php esc_html_e( 'Show more', 'scrim' ); ?></button></p>
				</div>
			</div>
		<?php endif; ?>
	</section>
	<?php endif; ?>
	<?php if ( $scrim_wall_latest ) : ?>
	<section class="cn-wrap cn-section cn-feed cn-rail-section" id="cn-the-latest" data-section="latest" data-no-lead data-hide-empty aria-labelledby="cn-the-latest-h">
		<div class="cn-stream-head">
			<div>
				<h2 class="cn-h2" id="cn-the-latest-h"><?php esc_html_e( 'The Latest', 'scrim' ); ?></h2>
				<p class="cn-sub"><?php esc_html_e( 'Newest uploads across the network, newest first', 'scrim' ); ?></p>
			</div>
		</div>
		<ol class="cn-grid cn-rail" data-page-size="40">
			<?php foreach ( $scrim_wall_latest as $scrim_wall_i => $v ) :
				$ch      = $v['channel'];
				$scrim_wall_card = [
					'id'             => $v['id'],
					'title'          => $v['title'],
					'cat'            => $ch['category'],
					'channel_id'     => $ch['channelId'],
					'cat_label'      => $scrim_wall_cats[ $ch['category'] ] ?? '',
					'ts'             => (int) $v['published'],
					'avatar_channel' => $ch,
					'channel_name'   => $ch['name'],
					'channel_url'    => $ch['url'],
					'time_html'      => '<time data-ago datetime="' . esc_attr( gmdate( 'c', $v['published'] ) ) . '">' . esc_html( Scrim_Wall_Page::ago( $v['published'] ) ) . '</time>',
					'index'          => $scrim_wall_i < 4 ? $scrim_wall_i : $scrim_wall_i + 20,
					'thumb'          => $v['thumb'] ?? '', // Vimeo channels (1.30.0)
				];
				include SCRIM_WALL_DIR . 'templates/card.php';
			endforeach; ?>
		</ol>
	</section>
	<?php endif; ?>

	<?php if ( $scrim_wall_show ) {
		include SCRIM_WALL_DIR . 'templates/showcase.php';
	} ?>

	<?php if ( $scrim_wall_watched['items'] ) : ?>
	<section class="cn-wrap cn-section cn-feed" id="cn-stream" data-section="watched" data-hide-empty aria-labelledby="cn-watched-h">
		<div class="cn-stream-head">
			<div>
				<h2 class="cn-h2" id="cn-watched-h"><?php esc_html_e( 'Recently watched', 'scrim' ); ?></h2>
				<p class="cn-sub"><?php
					echo esc_html(
						$scrim_wall_watched['updated']
							/* translators: %s: date like "Oct 13" */
							? sprintf( __( 'Picked from the curator\'s own viewing · updated %s', 'scrim' ), wp_date( 'M j', strtotime( $scrim_wall_watched['updated'] . ' 12:00' ) ) )
							: __( 'Picked from the curator\'s own viewing', 'scrim' )
					);
				?></p>
			</div>
			<?php if ( Scrim_Wall_History::total() ) : ?>
				<a class="cn-hist-link" href="<?php echo esc_url( Scrim_Wall_History::url() ); ?>"><?php
					/* translators: %s: number of videos */
					echo esc_html( sprintf( __( 'Full history · %s', 'scrim' ), number_format_i18n( Scrim_Wall_History::total() ) ) );
				?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
			<?php endif; ?>
		</div>
		<ol class="cn-grid" data-page-size="13">
			<?php foreach ( $scrim_wall_watched['items'] as $scrim_wall_i => $w ) :
				$scrim_wall_up  = $w['uploaderId'] ?? $w['channelId'];
				$scrim_wall_own = $scrim_wall_up === $w['channelId'];
				$scrim_wall_card = [
					'id'             => $w['id'],
					'title'          => $w['title'],
					'cat'            => $w['channel']['category'],
					'channel_id'     => $w['channel']['channelId'],
					'cat_label'      => $scrim_wall_cats[ $w['channel']['category'] ] ?? '',
					'ts'             => 0,
					'avatar_channel' => $scrim_wall_own ? $w['channel'] : [ 'name' => $w['uploaderName'] ?? $w['channel']['name'], 'channelId' => $scrim_wall_up ],
					'channel_name'   => $w['uploaderName'] ?? $w['channel']['name'],
					'channel_url'    => $scrim_wall_own ? $w['channel']['url'] : 'https://www.youtube.com/channel/' . $scrim_wall_up,
					'time_html'      => '',
					'index'          => $scrim_wall_i,
				];
				include SCRIM_WALL_DIR . 'templates/card.php';
			endforeach; ?>
		</ol>
		<p class="cn-more-row" hidden><button type="button" class="cn-btn cn-more"><?php esc_html_e( 'Show more', 'scrim' ); ?></button></p>
	</section>
	<?php endif; ?>

	<section class="cn-wrap cn-section cn-feed" id="<?php echo $scrim_wall_watched['items'] ? 'cn-latest' : 'cn-stream'; ?>" data-section="uploads" data-sortable aria-labelledby="cn-latest-h">
		<div class="cn-stream-head">
			<h2 class="cn-h2" id="cn-latest-h"><?php echo $scrim_wall_watched['items'] ? esc_html__( 'Latest from the network', 'scrim' ) : esc_html__( 'Latest', 'scrim' ); ?></h2>
			<div class="cn-sort" role="group" aria-label="<?php esc_attr_e( 'Sort videos', 'scrim' ); ?>" hidden>
				<button type="button" class="cn-sort-btn" data-sort="top" aria-pressed="true" title="<?php esc_attr_e( 'Ranked by how much the curator watches each channel, blended with how new each video is', 'scrim' ); ?>"><?php esc_html_e( 'Top picks', 'scrim' ); ?></button>
				<button type="button" class="cn-sort-btn" data-sort="newest" aria-pressed="false"><?php esc_html_e( 'Newest', 'scrim' ); ?></button>
			</div>
		</div>
		<?php if ( ! $scrim_wall_stream ) : ?>
			<p class="cn-empty"><?php esc_html_e( 'New videos are on their way. Check back in a few minutes.', 'scrim' ); ?></p>
		<?php else : ?>
			<ol class="cn-grid" data-page-size="24">
				<?php foreach ( $scrim_wall_stream as $scrim_wall_i => $v ) :
					$ch      = $v['channel'];
					$scrim_wall_card = [
						'id'             => $v['id'],
						'title'          => $v['title'],
						'cat'            => $ch['category'],
						'channel_id'     => $ch['channelId'],
						'cat_label'      => $scrim_wall_cats[ $ch['category'] ] ?? '',
						'ts'             => (int) $v['published'],
						'avatar_channel' => $ch,
						'channel_name'   => $ch['name'],
						'channel_url'    => $ch['url'],
						'time_html'      => '<time data-ago datetime="' . esc_attr( gmdate( 'c', $v['published'] ) ) . '">' . esc_html( Scrim_Wall_Page::ago( $v['published'] ) ) . '</time>',
						'index'          => $scrim_wall_watched['items'] ? $scrim_wall_i + 8 : $scrim_wall_i,
						'thumb'          => $v['thumb'] ?? '', // Vimeo channels (1.30.0)
					];
					include SCRIM_WALL_DIR . 'templates/card.php';
				endforeach; ?>
			</ol>
			<p class="cn-more-row" hidden><button type="button" class="cn-btn cn-more"><?php esc_html_e( 'Show more', 'scrim' ); ?></button></p>
			<p class="cn-empty cn-filter-empty" hidden><?php esc_html_e( 'No new videos in this category this week.', 'scrim' ); ?></p>
		<?php endif; ?>
	</section>

	<?php if ( Scrim_Wall_Members::enabled() ) : ?>
	<section class="cn-wrap cn-section" id="cn-saved" data-section="saved" aria-labelledby="cn-saved-h" hidden>
		<div class="cn-stream-head"><h2 class="cn-h2" id="cn-saved-h"><?php esc_html_e( 'Saved for later', 'scrim' ); ?></h2></div>
		<ol class="cn-saved-list"></ol>
	</section>
	<?php endif; ?>

	<section class="cn-wrap cn-section" id="cn-lineup" data-section="lineup" aria-labelledby="cn-lineup-h">
		<h2 class="cn-h2" id="cn-lineup-h"><?php esc_html_e( 'The lineup', 'scrim' ); ?></h2>
		<div class="cn-lineup">
			<?php foreach ( $scrim_wall_cats as $key => $label ) :
				$in = Scrim_Wall_Lineup::by_weight( array_filter( $scrim_wall_channels, static fn( $c ) => $c['category'] === $key ) );
				if ( ! $in ) {
					continue;
				}
				?>
				<div class="cn-lineup-group" data-cat="<?php echo esc_attr( $key ); ?>">
					<h3 class="cn-h3"><?php echo esc_html( $label ); ?> <span class="cn-count"><?php echo (int) count( $in ); ?></span></h3>
					<ul class="cn-channels">
						<?php foreach ( $in as $c ) :
							$last = Scrim_Wall_Feeds::last_upload( $c['channelId'] );
							?>
							<li>
								<a class="cn-channel" href="<?php echo esc_url( $c['url'] ); ?>" target="_blank" rel="noopener">
									<?php echo Scrim_Wall_Page::avatar_html( $c, 40, 'cn-avatar cn-avatar-lg' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
									<span class="cn-channel-text">
										<span class="cn-channel-name"><?php echo esc_html( $c['name'] ); ?></span>
										<?php if ( ! empty( $c['network'] ) ) : ?>
											<span class="cn-badge"><?php echo esc_html( $c['network'] ); ?></span>
										<?php endif; ?>
										<?php if ( $last ) : ?>
											<span class="cn-channel-last"><?php esc_html_e( 'Last upload', 'scrim' ); ?> <time data-ago datetime="<?php echo esc_attr( gmdate( 'c', $last ) ); ?>"><?php echo esc_html( Scrim_Wall_Page::ago( $last ) ); ?></time></span>
										<?php endif; ?>
									</span>
								</a>
								<?php if ( Scrim_Wall_Members::enabled() ) : ?>
									<button type="button" class="cn-follow" aria-pressed="false" data-channel-id="<?php echo esc_attr( $c['channelId'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s channel */ __( 'Follow %s', 'scrim' ), $c['name'] ) ); ?>"><span class="cn-follow-on"><?php esc_html_e( 'Follow', 'scrim' ); ?></span><span class="cn-follow-off"><?php esc_html_e( 'Following', 'scrim' ); ?></span></button>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</div>
	</section>

	<?php if ( $scrim_wall_guide ) : ?>
		<section class="cn-section cn-guide" aria-labelledby="cn-guide-h">
			<div class="cn-wrap">
				<p class="cn-eyebrow"><?php esc_html_e( 'Field guide', 'scrim' ); ?></p>
				<h2 class="cn-h2" id="cn-guide-h"><?php esc_html_e( 'Know the hooks before you watch', 'scrim' ); ?></h2>
				<p class="cn-guide-sub">
					<?php
					/* translators: %s: site name */
					printf( esc_html__( 'Short reads from the %s archive on how news, algorithms and our own brains pull us in.', 'scrim' ), esc_html( get_bloginfo( 'name' ) ) );
					?>
				</p>
				<ul class="cn-guide-list">
					<?php foreach ( $scrim_wall_guide as $p ) : ?>
						<li>
							<a class="cn-guide-item" href="<?php echo esc_url( get_permalink( $p ) ); ?>">
								<span class="cn-guide-title"><?php echo esc_html( get_the_title( $p ) ); ?></span>
								<span class="cn-guide-excerpt"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $p->post_excerpt ? $p->post_excerpt : strip_shortcodes( $p->post_content ) ), 22 ) ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</section>
	<?php endif; ?>

	<section class="cn-wrap cn-section" id="cn-suggest" data-section="suggest" aria-labelledby="cn-suggest-h">
		<div class="cn-suggest">
			<div class="cn-suggest-copy">
				<h2 class="cn-h2" id="cn-suggest-h"><?php esc_html_e( 'Suggest a channel', 'scrim' ); ?></h2>
				<p><?php esc_html_e( 'Know a channel that belongs here? Send it in. Every suggestion is reviewed by hand.', 'scrim' ); ?></p>
			</div>
			<form class="cn-form" method="post" action="<?php echo esc_url( rest_url( 'scrim-wall/v1/suggest' ) ); ?>" novalidate>
				<div class="cn-field">
					<label for="cn-channel"><?php esc_html_e( 'YouTube channel', 'scrim' ); ?> <span class="cn-req"><?php esc_html_e( '(required)', 'scrim' ); ?></span></label>
					<input id="cn-channel" name="channel" type="text" inputmode="url" autocomplete="off" required maxlength="300" placeholder="https://www.youtube.com/@channel" aria-describedby="cn-channel-help">
					<p class="cn-help" id="cn-channel-help"><?php esc_html_e( 'A channel link, an @handle, or a link to any of its videos.', 'scrim' ); ?></p>
				</div>
				<div class="cn-field">
					<label for="cn-category"><?php esc_html_e( 'Category', 'scrim' ); ?> <span class="cn-opt"><?php esc_html_e( '(optional)', 'scrim' ); ?></span></label>
					<select id="cn-category" name="category">
						<option value=""><?php esc_html_e( 'Not sure', 'scrim' ); ?></option>
						<?php foreach ( $scrim_wall_cats as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="cn-field">
					<label for="cn-reason"><?php esc_html_e( 'Why it belongs', 'scrim' ); ?> <span class="cn-opt"><?php esc_html_e( '(optional, a sentence or two)', 'scrim' ); ?></span></label>
					<textarea id="cn-reason" name="reason" rows="2" maxlength="<?php echo (int) Scrim_Wall_Suggestions::BRIEF; ?>"></textarea>
				</div>
				<div class="cn-hp" aria-hidden="true">
					<label for="cn-website">Website</label>
					<input id="cn-website" name="website" type="text" tabindex="-1" autocomplete="off">
				</div>
				<input type="hidden" name="token" value="<?php echo esc_attr( Scrim_Wall_Suggestions::form_token() ); ?>">
				<p class="cn-form-actions">
					<button type="submit" class="cn-btn cn-btn-primary"><?php esc_html_e( 'Send suggestion', 'scrim' ); ?></button>
				</p>
				<p class="cn-form-status" role="status" aria-live="polite"></p>
			</form>
		</div>
		<?php $scrim_wall_contact = (string) apply_filters( 'scrim_wall_contact_url', (string) Scrim_Wall_Settings::get( 'contact_url' ) ); ?>
		<div class="cn-suggest cn-feedback" id="cn-feedback">
			<div class="cn-suggest-copy">
				<h2 class="cn-h2" id="cn-feedback-h"><?php esc_html_e( 'Suggestion box', 'scrim' ); ?></h2>
				<p>
					<?php
					/* translators: %d: character limit */
					echo esc_html( sprintf( __( 'An idea for this page? Keep it short, %d characters. The curator reads every one.', 'scrim' ), Scrim_Wall_Suggestions::BRIEF ) );
					if ( 0 === strpos( $scrim_wall_contact, 'mailto:' ) ) {
						$scrim_wall_contact_mail = antispambot( substr( $scrim_wall_contact, 7 ) );
						echo ' ' . sprintf(
							/* translators: %s: the curator's email address, as a link */
							esc_html__( 'Want to talk? Email %s.', 'scrim' ),
							'<a href="' . esc_attr( 'mailto:' . $scrim_wall_contact_mail ) . '">' . esc_html( $scrim_wall_contact_mail ) . '</a>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both parts escaped here (esc_attr / esc_html keep antispambot's entities).
						);
					} elseif ( '' !== $scrim_wall_contact ) {
						$scrim_wall_contact_host = preg_replace( '/^www\./', '', (string) wp_parse_url( $scrim_wall_contact, PHP_URL_HOST ) );
						$scrim_wall_contact_name = preg_match( '/(^|\.)substack\.com$/', $scrim_wall_contact_host ) ? 'Substack' : $scrim_wall_contact_host;
						echo ' ' . sprintf(
							/* translators: %s: link to the curator's contact page, named after its site (e.g. Substack) */
							esc_html__( 'Want to talk? Find me on %s.', 'scrim' ),
							'<a href="' . esc_url( $scrim_wall_contact ) . '" target="_blank" rel="noopener">' . esc_html( $scrim_wall_contact_name ) . '</a>'
						);
					}
					?>
				</p>
			</div>
			<form class="cn-form cn-feedback-form" method="post" action="<?php echo esc_url( rest_url( 'scrim-wall/v1/feedback' ) ); ?>" novalidate aria-labelledby="cn-feedback-h">
				<div class="cn-field">
					<label for="cn-fb-message"><?php esc_html_e( 'Your suggestion', 'scrim' ); ?></label>
					<textarea id="cn-fb-message" name="message" rows="3" required maxlength="<?php echo (int) Scrim_Wall_Suggestions::BRIEF; ?>" aria-describedby="cn-fb-count"></textarea>
					<p class="cn-help cn-fb-count" id="cn-fb-count" aria-live="polite"><?php echo (int) Scrim_Wall_Suggestions::BRIEF; ?> <?php esc_html_e( 'characters left', 'scrim' ); ?></p>
				</div>
				<div class="cn-hp" aria-hidden="true"><label for="cn-fb-website">Website</label><input id="cn-fb-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
				<input type="hidden" name="token" value="<?php echo esc_attr( Scrim_Wall_Suggestions::form_token() ); ?>">
				<p class="cn-form-actions"><button type="submit" class="cn-btn cn-btn-primary"><?php esc_html_e( 'Send', 'scrim' ); ?></button></p>
				<p class="cn-form-status" role="status" aria-live="polite"></p>
			</form>
		</div>
	</section>
</main>
<?php if ( $scrim_wall_hero ) : ?>
</div><!-- .cn-flow -->
</div><!-- .cn-layout -->
<?php endif; ?>

<?php if ( Scrim_Wall_Page::support_url() ) : ?>
<aside class="cn-wrap" aria-label="<?php esc_attr_e( 'Support the project', 'scrim' ); ?>">
	<div class="cn-support-band">
	<p><?php /* translators: %s: the wall's name */ echo esc_html( sprintf( __( '%s is free and ad-free. If it saves you time, you can chip in to keep it going.', 'scrim' ), Scrim_Wall_Plugin::name() ) ); ?></p>
	<a class="cn-btn cn-btn-primary" href="<?php echo esc_url( Scrim_Wall_Page::support_url() ); ?>" target="_blank" rel="noopener" data-support="band"><?php esc_html_e( 'Support on Ko-fi', 'scrim' ); ?></a>
	</div>
</aside>
<?php endif; ?>

<?php include SCRIM_WALL_DIR . 'templates/footer.php'; ?>
<?php wp_footer(); ?>
</body>
</html>
