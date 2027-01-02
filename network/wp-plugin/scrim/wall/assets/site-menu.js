/*
 * FILE: site-menu.js
 * PATH: network/wp-plugin/scrim/wall/assets/site-menu.js
 *
 * The site menu in the wall's bar (1.33.5): an open menu closes on a click outside it and on
 * Escape, and opening one closes the others. The same behavior as the Scrim theme's menu, which
 * brings this script itself on the theme's own pages; window.scrimMenuReady keeps it to one copy.
 */
( function () {
	'use strict';
	if ( window.scrimMenuReady ) {
		return;
	}
	window.scrimMenuReady = 1;

	function openMenus() {
		return document.querySelectorAll( '.scrim-menu details[open]' );
	}

	document.addEventListener( 'click', function ( e ) {
		openMenus().forEach( function ( menu ) {
			if ( ! menu.contains( e.target ) ) {
				menu.open = false;
			}
		} );
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) {
			return;
		}
		openMenus().forEach( function ( menu ) {
			var hadFocus = menu.contains( document.activeElement );
			menu.open = false;
			if ( hadFocus ) {
				menu.querySelector( 'summary' ).focus();
			}
		} );
	} );
}() );
