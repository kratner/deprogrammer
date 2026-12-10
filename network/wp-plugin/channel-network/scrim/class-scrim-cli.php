<?php
/**
 * FILE: class-scrim-cli.php
 * PATH: network/wp-plugin/channel-network/scrim/class-scrim-cli.php
 *
 * WP-CLI for the Scrim overlay model (#81):
 *   wp scrim demo --video=<id> [--next=<id>]   sample panes + a stage for a video
 *   wp scrim validate                          re-check every saved pane and stage
 *   wp scrim remove-demo                       delete what "demo" made
 */

defined( 'ABSPATH' ) || exit;

class Scrim_CLI {

	/**
	 * Create sample panes (neon, glass lower third, video, compound with a saved pane) and a stage.
	 *
	 * ## OPTIONS
	 * --video=<id>
	 * : YouTube id of the source video (the hero's).
	 * [--next=<id>]
	 * : YouTube id for the "Up next" video pane. Default: fttOhpURQGg.
	 */
	public function demo( $args, $assoc ) {
		$vid  = (string) $assoc['video'];
		$next = (string) ( $assoc['next'] ?? 'fttOhpURQGg' );

		$neon = $this->save( Scrim_Model::PANE, 'Demo: neon "Deprogramming"', [
			'type' => 'neon', 'aspect' => 4.2, 'props' => [ 'text' => 'DEPROGRAMMING', 'effect' => 'pulse', 'color' => '#4db748' ],
		] );
		$lower = $this->save( Scrim_Model::PANE, 'Demo: lower third', [
			'type' => 'group', 'aspect' => 3.4, 'glass' => true, 'length' => 8, 'loop' => true,
			'children' => [
				[ 'x' => 6, 'y' => 18, 'w' => 1.2, 'h' => 64, 'pane' => [ 'type' => 'shape', 'props' => [ 'shape' => 'rect', 'fill' => '#4db748', 'strokeWidth' => 0 ] ] ],
				[ 'x' => 11, 'y' => 14, 'w' => 84, 'h' => 22, 'pane' => [ 'type' => 'text', 'props' => [ 'text' => 'NOW PLAYING', 'size' => 70, 'weight' => '800', 'color' => '#4db748', 'font' => 'mono' ] ] ],
				[ 'x' => 11, 'y' => 38, 'w' => 84, 'h' => 46, 'pane' => [ 'type' => 'text', 'props' => [ 'text' => 'Overlays that follow the video', 'size' => 42, 'weight' => '800' ] ],
					'anim' => [] ],
			],
			'anim' => [
				[ 't' => 0, 'd' => 0.9, 'prop' => 'x', 'from' => -4, 'to' => 0, 'ease' => 'out' ],
				[ 't' => 6.8, 'd' => 1.2, 'prop' => 'opacity', 'from' => 1, 'to' => 0.55, 'ease' => 'inout' ],
			],
		] );
		$video = $this->save( Scrim_Model::PANE, 'Demo: video pane', [
			'type' => 'video', 'aspect' => 16 / 9, 'glass' => true, 'props' => [ 'provider' => 'youtube', 'id' => $next, 'play' => 'poster' ],
		] );
		$card = $this->save( Scrim_Model::PANE, 'Demo: up next (compound)', [
			'type' => 'group', 'aspect' => 1.45,
			'children' => [
				[ 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 16, 'pane' => [ 'type' => 'neon', 'props' => [ 'text' => 'UP NEXT', 'effect' => 'flicker', 'color' => '#7fd6ff', 'font' => 'mono' ] ] ],
				[ 'x' => 0, 'y' => 22, 'w' => 100, 'h' => 78, 'ref' => $video ],
			],
		] );
		$stage = $this->save( Scrim_Model::STAGE, 'Demo stage: ' . $vid, [
			'video' => [ 'provider' => 'youtube', 'id' => $vid ],
			'cues'  => [
				[ 'pane' => $neon, 'at' => 0, 'dur' => 0, 'x' => 100, 'y' => 0, 'w' => 24, 'anchor' => 'tr', 'enter' => 'fade' ],
				[ 'pane' => $lower, 'at' => 2, 'dur' => 0, 'x' => 0, 'y' => 0, 'w' => 34, 'anchor' => 'tl', 'enter' => 'flip' ],
				[ 'pane' => $card, 'at' => 4, 'dur' => 0, 'x' => 100, 'y' => 18, 'w' => 22, 'anchor' => 'tr', 'enter' => 'slide' ],
			],
		] );
		\WP_CLI::success( sprintf( 'Panes %d, %d, %d, %d and stage %d for %s.', $neon, $lower, $video, $card, $stage, $vid ) );
	}

	/** Delete every pane and stage whose title starts with "Demo". */
	public function remove_demo() {
		$n = 0;
		foreach ( get_posts( [ 'post_type' => [ Scrim_Model::PANE, Scrim_Model::STAGE ], 'post_status' => 'any', 'posts_per_page' => -1 ] ) as $p ) {
			if ( 0 === strpos( $p->post_title, 'Demo' ) ) {
				wp_delete_post( $p->ID, true );
				++$n;
			}
		}
		\WP_CLI::success( "Deleted $n." );
	}

	/** Re-check every saved document against types.json; reports what would change. */
	public function validate() {
		$bad = 0;
		foreach ( get_posts( [ 'post_type' => [ Scrim_Model::PANE, Scrim_Model::STAGE ], 'post_status' => 'any', 'posts_per_page' => -1 ] ) as $p ) {
			$doc   = Scrim_Model::doc( $p );
			$clean = Scrim_Model::PANE === $p->post_type ? Scrim_Model::sanitize_pane( $doc ) : Scrim_Model::sanitize_stage( $doc );
			if ( wp_json_encode( $clean ) !== wp_json_encode( $doc ) ) {
				++$bad;
				\WP_CLI::warning( sprintf( '%s %d "%s" does not match the schema.', $p->post_type, $p->ID, $p->post_title ) );
			}
		}
		$bad ? \WP_CLI::error( "$bad document(s) need attention." ) : \WP_CLI::success( 'All Scrim documents are valid.' );
	}

	private function save( $type, $title, array $doc ) {
		$clean = Scrim_Model::PANE === $type ? Scrim_Model::sanitize_pane( $doc ) : Scrim_Model::sanitize_stage( $doc );
		if ( ! $clean ) {
			\WP_CLI::error( "Invalid document: $title" );
		}
		$id = wp_insert_post( [
			'post_type'    => $type,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => wp_slash( wp_json_encode( $clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ),
		], true );
		if ( is_wp_error( $id ) ) {
			\WP_CLI::error( $id->get_error_message() );
		}
		if ( Scrim_Model::STAGE === $type ) {
			Scrim_Model::index_stage( $id, get_post( $id ) );
		}
		return (int) $id;
	}
}

\WP_CLI::add_command( 'scrim', 'Scrim_CLI' );
