<?php
/**
 * FILE: class-scrim-kses.php
 * PATH: network/wp-plugin/scrim/includes/class-scrim-kses.php
 *
 * The HTML Scrim prints from markup it builds (admin table rows, logos, avatars, the site menu a
 * theme hands the wall, the tour notice), for wp_kses() at the point of output (1.33.5). Every
 * piece is escaped where it is built as well; this is the second, late escape the WordPress.org
 * guidelines ask for. Only the tags and attributes that markup uses are allowed.
 *
 * @package Scrim
 */

defined( 'ABSPATH' ) || exit;

final class Scrim_Kses {

	/** @var array|null */
	private static $allowed = null;

	/**
	 * The allowed tags and attributes, for wp_kses( $html, Scrim_Kses::allowed() ).
	 *
	 * @return array
	 */
	public static function allowed() {
		if ( null !== self::$allowed ) {
			return self::$allowed;
		}
		$common = [
			'class'            => true,
			'id'               => true,
			'style'            => true,
			'title'            => true,
			'hidden'           => true,
			'role'             => true,
			'tabindex'         => true,
			'lang'             => true,
			'dir'              => true,
			'data-*'           => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-describedby' => true,
			'aria-hidden'      => true,
			'aria-controls'    => true,
			'aria-expanded'    => true,
			'aria-haspopup'    => true,
			'aria-current'     => true,
			'aria-pressed'     => true,
			'aria-selected'    => true,
			'aria-live'        => true,
			'aria-modal'       => true,
		];
		$svg = [
			'viewbox'           => true,
			'width'             => true,
			'height'            => true,
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'opacity'           => true,
			'transform'         => true,
			'xmlns'             => true,
			'focusable'         => true,
			'preserveaspectratio' => true,
		];
		$tags = [
			'a'        => [ 'href' => true, 'target' => true, 'rel' => true, 'download' => true ],
			'abbr'     => [],
			'b'        => [],
			'br'       => [],
			'button'   => [ 'type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'form' => true ],
			'code'     => [],
			'details'  => [ 'open' => true ],
			'div'      => [],
			'em'       => [],
			'form'     => [ 'method' => true, 'action' => true, 'enctype' => true ],
			'h2'       => [],
			'h3'       => [],
			'i'        => [],
			'img'      => [ 'src' => true, 'srcset' => true, 'sizes' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true, 'decoding' => true, 'referrerpolicy' => true, 'fetchpriority' => true ],
			'input'    => [ 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'placeholder' => true, 'required' => true, 'maxlength' => true, 'min' => true, 'max' => true, 'step' => true, 'size' => true, 'autocomplete' => true, 'readonly' => true, 'disabled' => true, 'accept' => true ],
			'label'    => [ 'for' => true ],
			'li'       => [],
			'nav'      => [],
			'ol'       => [],
			'optgroup' => [ 'label' => true ],
			'option'   => [ 'value' => true, 'selected' => true, 'disabled' => true ],
			'p'        => [],
			'select'   => [ 'name' => true, 'required' => true, 'multiple' => true, 'disabled' => true ],
			'small'    => [],
			'span'     => [],
			'strong'   => [],
			'summary'  => [],
			'table'    => [],
			'tbody'    => [],
			'td'       => [ 'colspan' => true ],
			'textarea' => [ 'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true, 'required' => true, 'maxlength' => true ],
			'th'       => [ 'scope' => true, 'colspan' => true ],
			'thead'    => [],
			'time'     => [ 'datetime' => true ],
			'tr'       => [],
			'ul'       => [],
			'svg'      => $svg,
			'g'        => $svg,
			'path'     => $svg + [ 'd' => true ],
			'circle'   => $svg + [ 'cx' => true, 'cy' => true, 'r' => true ],
			'rect'     => $svg + [ 'x' => true, 'y' => true, 'rx' => true, 'ry' => true ],
			'line'     => $svg + [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
			'polyline' => $svg + [ 'points' => true ],
			'polygon'  => $svg + [ 'points' => true ],
		];
		foreach ( $tags as $tag => $attrs ) {
			$tags[ $tag ] = $attrs + $common;
		}
		/**
		 * Filters the tags and attributes Scrim lets through when it prints markup it built.
		 *
		 * @param array $tags wp_kses() allowed-HTML array.
		 */
		self::$allowed = (array) apply_filters( 'scrim_kses_allowed_html', $tags );
		return self::$allowed;
	}

	/**
	 * Escape markup Scrim built, for output.
	 *
	 * @param string $html The markup.
	 * @return string
	 */
	public static function html( $html ) {
		return wp_kses( (string) $html, self::allowed() );
	}
}
