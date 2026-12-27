<?php
/**
 * FILE: class-scrim-wall-categories-admin.php
 * PATH: network/wp-plugin/scrim/wall/includes/class-scrim-wall-categories-admin.php
 *
 * The "Categories" tab of Channel Network's admin page (Scrim 1.27.0): the category list
 * (rename, reorder with the arrow buttons, remove, add) and, below it, every channel with its
 * category. Two separate forms, each saved on its own. The logic is in Scrim_Wall_Categories.
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Wall_Categories_Admin {

	public static function init() {
		add_action( 'admin_post_scrim_wall_categories_save', [ __CLASS__, 'handle_categories' ] );
		add_action( 'admin_post_scrim_wall_channels_save', [ __CLASS__, 'handle_channels' ] );
	}

	private static function url( $args = [] ) {
		return add_query_arg( $args + [ 'page' => Scrim_Wall_Admin::SLUG, 'tab' => 'categories' ], admin_url( 'admin.php' ) );
	}

	private static function back( $ok, $msg ) {
		wp_safe_redirect( self::url( [ $ok ? 'scrim_wall_msg' : 'scrim_wall_err' => rawurlencode( $msg ) ] ) );
		exit;
	}

	public static function handle_categories() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed', 403 );
		}
		check_admin_referer( 'scrim_wall_categories_save' );
		$rows  = [];
		$moves = [];
		foreach ( (array) wp_unslash( $_POST['cat'] ?? [] ) as $r ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Scrim_Wall_Categories::save sanitizes.
			$key   = sanitize_key( (string) ( $r['key'] ?? '' ) );
			$label = trim( (string) ( $r['label'] ?? '' ) );
			if ( '' === $key && '' === $label ) {
				continue; // an unused "add" row
			}
			if ( '' !== $key && ! empty( $r['remove'] ) ) {
				$moves[ $key ] = (string) ( $r['move'] ?? '' );
				continue;
			}
			$rows[] = [ 'key' => $key, 'label' => $label ];
		}
		$res = Scrim_Wall_Categories::save( $rows, $moves );
		if ( is_wp_error( $res ) ) {
			self::back( false, $res->get_error_message() );
		}
		$bits = [];
		foreach ( [ 'added' => 'Added', 'renamed' => 'Renamed', 'removed' => 'Removed' ] as $k => $label ) {
			if ( $res[ $k ] ) {
				$bits[] = $label . ': ' . implode( ', ', $res[ $k ] );
			}
		}
		if ( $res['moved'] ) {
			/* translators: %d: number of channels */
			$bits[] = sprintf( _n( '%d channel moved', '%d channels moved', $res['moved'], 'scrim' ), $res['moved'] );
		}
		self::back( true, 'Categories saved. ' . ( $bits ? implode( '. ', $bits ) . '.' : 'Order updated.' ) );
	}

	public static function handle_channels() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed', 403 );
		}
		check_admin_referer( 'scrim_wall_channels_save' );
		$map = [];
		foreach ( (array) wp_unslash( $_POST['chan'] ?? [] ) as $id => $cat ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked in set_channels.
			if ( Scrim_Wall_Lineup::valid_id( $id ) ) {
				$map[ (string) $id ] = (string) $cat;
			}
		}
		$n = Scrim_Wall_Categories::set_channels( $map );
		/* translators: %d: number of channels */
		self::back( true, $n ? sprintf( _n( '%d channel moved.', '%d channels moved.', $n, 'scrim' ), $n ) : 'No channel changed category.' );
	}

	public static function render() {
		if ( isset( $_GET['scrim_wall_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sanitize_text_field( wp_unslash( $_GET['scrim_wall_err'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		$cats = Scrim_Wall_Categories::all();
		$post = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<h2>Categories</h2>
		<p>The filter buttons at the top of the page, in this order, and the label on each video. Rename one by editing its name; use the arrows to change the order. A category with channels in it can be removed once you choose where its channels go.</p>
		<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>" class="cn-cat-form">
			<input type="hidden" name="action" value="scrim_wall_categories_save">
			<?php wp_nonce_field( 'scrim_wall_categories_save' ); ?>
			<table class="widefat striped cn-cat-table" style="max-width:900px">
				<thead><tr><th style="width:5.5em">Order</th><th>Name</th><th style="width:7em">Channels</th><th>Remove</th></tr></thead>
				<tbody>
				<?php foreach ( $cats as $i => $c ) : ?>
					<tr class="cn-cat-row">
						<td><button type="button" class="button button-small cn-cat-up" aria-label="<?php echo esc_attr( sprintf( 'Move %s up', $c['label'] ) ); ?>">↑</button> <button type="button" class="button button-small cn-cat-down" aria-label="<?php echo esc_attr( sprintf( 'Move %s down', $c['label'] ) ); ?>">↓</button></td>
						<td><input type="hidden" name="cat[<?php echo (int) $i; ?>][key]" value="<?php echo esc_attr( $c['key'] ); ?>"><input type="text" class="regular-text" maxlength="60" required name="cat[<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( $c['label'] ); ?>" aria-label="<?php esc_attr_e( 'Category name', 'scrim' ); ?>"> <code style="opacity:.6">#<?php echo esc_html( $c['key'] ); ?></code></td>
						<td><?php echo (int) $c['channels']; ?></td>
						<td>
							<label><input type="checkbox" class="cn-cat-remove" name="cat[<?php echo (int) $i; ?>][remove]" value="1"> Remove</label>
							<?php if ( $c['channels'] ) : ?>
								<span class="cn-cat-move" hidden> · move its channels to
								<select name="cat[<?php echo (int) $i; ?>][move]">
									<option value="">Choose…</option>
									<?php foreach ( $cats as $o ) : ?>
										<?php if ( $o['key'] !== $c['key'] ) : ?>
											<option value="<?php echo esc_attr( $o['key'] ); ?>"><?php echo esc_html( $o['label'] ); ?></option>
										<?php endif; ?>
									<?php endforeach; ?>
								</select></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<?php for ( $j = 0; $j < 2; $j++ ) : ?>
					<tr class="cn-cat-row cn-cat-new">
						<td><button type="button" class="button button-small cn-cat-up" aria-label="Move up">↑</button> <button type="button" class="button button-small cn-cat-down" aria-label="Move down">↓</button></td>
						<td><input type="hidden" name="cat[<?php echo (int) ( count( $cats ) + $j ); ?>][key]" value=""><input type="text" class="regular-text" maxlength="60" name="cat[<?php echo (int) ( count( $cats ) + $j ); ?>][label]" value="" placeholder="<?php esc_attr_e( 'New category', 'scrim' ); ?>" aria-label="<?php esc_attr_e( 'New category name', 'scrim' ); ?>"></td>
						<td>–</td><td></td>
					</tr>
				<?php endfor; ?>
				</tbody>
			</table>
			<p><button class="button button-primary">Save categories</button></p>
		</form>
		<script>
		( function () {
			var form = document.querySelector( '.cn-cat-form' );
			if ( ! form ) { return; }
			function renumber() {
				// Rows are read in page order, so the field names just need unique indexes in that order.
				form.querySelectorAll( '.cn-cat-row' ).forEach( function ( tr, i ) {
					tr.querySelectorAll( '[name^="cat["]' ).forEach( function ( el ) { el.name = el.name.replace( /^cat\[\d+\]/, 'cat[' + i + ']' ); } );
				} );
			}
			form.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( '.cn-cat-up, .cn-cat-down' );
				if ( ! b ) { return; }
				var tr = b.closest( 'tr' ), sib = b.classList.contains( 'cn-cat-up' ) ? tr.previousElementSibling : tr.nextElementSibling;
				if ( ! sib ) { return; }
				b.classList.contains( 'cn-cat-up' ) ? tr.parentNode.insertBefore( tr, sib ) : tr.parentNode.insertBefore( sib, tr );
				renumber();
				b.focus();
			} );
			form.addEventListener( 'change', function ( e ) {
				if ( ! e.target.classList.contains( 'cn-cat-remove' ) ) { return; }
				var tr = e.target.closest( 'tr' ), mv = tr.querySelector( '.cn-cat-move' ), name = tr.querySelector( 'input[type=text]' );
				if ( mv ) { mv.hidden = ! e.target.checked; mv.querySelector( 'select' ).required = e.target.checked; }
				if ( name ) { name.required = ! e.target.checked; }
			} );
		} )();
		</script>

		<h2 style="margin-top:2em">Channels</h2>
		<p>Each channel's category. Moving a channel changes its videos' label and which filter shows them, from the next page load.</p>
		<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>">
			<input type="hidden" name="action" value="scrim_wall_channels_save">
			<?php wp_nonce_field( 'scrim_wall_channels_save' ); ?>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Channel</th><th>Category</th></tr></thead>
				<tbody>
				<?php
				$chs = Scrim_Wall_Lineup::channels();
				usort( $chs, static fn( $a, $b ) => strcasecmp( $a['name'], $b['name'] ) );
				foreach ( $chs as $ch ) :
					?>
					<tr>
						<td><a href="<?php echo esc_url( $ch['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $ch['name'] ); ?></a></td>
						<td><select name="chan[<?php echo esc_attr( $ch['channelId'] ); ?>]" aria-label="<?php echo esc_attr( sprintf( 'Category for %s', $ch['name'] ) ); ?>">
							<?php foreach ( $cats as $o ) : ?>
								<option value="<?php echo esc_attr( $o['key'] ); ?>" <?php selected( $ch['category'], $o['key'] ); ?>><?php echo esc_html( $o['label'] ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button class="button button-primary">Save channel categories</button></p>
		</form>
		<?php
	}
}
