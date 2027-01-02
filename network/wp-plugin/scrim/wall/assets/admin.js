/*
 * FILE: admin.js
 * PATH: network/wp-plugin/scrim/wall/assets/admin.js
 *
 * Scrim admin page (Scrim → Settings and its tabs), enqueued by Scrim_Wall_Admin::assets().
 * Moved out of inline tags in 1.33.3; written out in full (no build step, nothing minified) in
 * 1.33.5, when the inline onclick handlers also moved here as data-confirm / data-check-all.
 */

( function () {
	'use strict';

	/* Buttons and links that ask first: data-confirm="Question?" (1.33.5). */
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( '[data-confirm]' );
		if ( el && ! window.confirm( el.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	/* A table's "select all" checkbox: data-check-all=".selector-of-the-row-boxes" (1.33.5). */
	document.addEventListener( 'click', function ( e ) {
		var all = e.target.closest( 'input[data-check-all]' );
		if ( ! all ) {
			return;
		}
		document.querySelectorAll( all.getAttribute( 'data-check-all' ) ).forEach( function ( box ) {
			box.checked = all.checked;
		} );
	} );

	/* Highlighted tab: "Copy link" (1.33.0). */
	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '.scrim-wall-copy' );
		if ( ! button ) {
			return;
		}
		e.preventDefault();
		var url = button.getAttribute( 'data-copy' );

		function done( ok ) {
			var text = button.textContent;
			button.textContent = ok ? 'Copied' : 'Copy failed';
			setTimeout( function () {
				button.textContent = text;
			}, 1500 );
		}

		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( url ).then(
				function () { done( true ); },
				function () { done( false ); }
			);
			return;
		}
		// Older browsers, or a page not served over https: copy through a hidden text field.
		var area = document.createElement( 'textarea' );
		area.value = url;
		document.body.appendChild( area );
		area.select();
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( err ) {
			ok = false;
		}
		area.remove();
		done( ok );
	} );

	/* Quick approve panel: open and cancel. */
	document.addEventListener( 'click', function ( e ) {
		var toggle = e.target.closest( '.cn-qa-toggle, .cn-qa-cancel' );
		if ( ! toggle ) {
			return;
		}
		var panel = toggle.classList.contains( 'cn-qa-cancel' )
			? toggle.closest( '.cn-qa' )
			: document.getElementById( toggle.getAttribute( 'aria-controls' ) );
		if ( ! panel ) {
			return;
		}
		panel.hidden = ! panel.hidden;
		var opener = document.querySelector( '[aria-controls="' + panel.id + '"]' );
		if ( opener ) {
			opener.setAttribute( 'aria-expanded', String( ! panel.hidden ) );
		}
		if ( ! panel.hidden ) {
			var first = panel.querySelector( 'input' );
			if ( first ) {
				first.focus();
			}
		}
	} );

	/* Settings: the wall page picker, a searchable list of the site's pages (REST API). */
	( function () {
		var box = document.querySelector( '.cn-combo' );
		if ( ! box ) {
			return;
		}
		var hidden = box.querySelector( 'input[type=hidden]' );
		var input = box.querySelector( '.cn-combo-input' );
		var list = box.querySelector( '.cn-combo-list' );
		var view = document.querySelector( '.cn-combo-view' );
		var rest = box.getAttribute( 'data-rest' );
		var nonce = box.getAttribute( 'data-nonce' );
		var chosen = input.value;
		var items = [];
		var active = -1;
		var timer;
		var seq = 0;

		function label( page ) {
			return page.title + ( page.status && 'publish' !== page.status ? ' (' + page.status + ')' : '' );
		}

		function open( on ) {
			list.hidden = ! on;
			input.setAttribute( 'aria-expanded', on ? 'true' : 'false' );
			if ( ! on ) {
				active = -1;
				input.removeAttribute( 'aria-activedescendant' );
			}
		}

		function draw( note ) {
			list.innerHTML = '';
			items.forEach( function ( page, i ) {
				var li = document.createElement( 'li' );
				li.id = 'cn-wall-opt-' + i;
				li.setAttribute( 'role', 'option' );
				li.setAttribute( 'aria-selected', i === active ? 'true' : 'false' );
				if ( String( page.id ) === hidden.value ) {
					li.className = 'is-current';
				}
				li.textContent = page.title;
				if ( page.status && 'publish' !== page.status ) {
					var state = document.createElement( 'span' );
					state.className = 'cn-combo-state';
					state.textContent = ' (' + page.status + ')';
					li.appendChild( state );
				}
				li.addEventListener( 'mousedown', function ( e ) {
					e.preventDefault();
					pick( page );
				} );
				list.appendChild( li );
			} );
			if ( note ) {
				var n = document.createElement( 'li' );
				n.className = 'cn-combo-note';
				n.setAttribute( 'role', 'presentation' );
				n.textContent = note;
				list.appendChild( n );
			}
			open( true );
		}

		// The REST API returns titles as HTML: strip tags and turn the common entities back into characters.
		function plainTitle( rendered ) {
			return rendered
				.replace( /<[^>]*>/g, '' )
				.replace( /&#8217;/g, '\u2019' )
				.replace( /&amp;/g, '&' )
				.replace( /&#8211;/g, '\u2013' )
				.replace( /&#8220;|&#8221;/g, '"' );
		}

		function search( q ) {
			var my = ++seq;
			var url = rest + ( rest.indexOf( '?' ) < 0 ? '?' : '&' ) +
				'per_page=20&orderby=' + ( q ? 'relevance' : 'title' ) +
				'&order=asc&status=publish,draft,private,pending,future&_fields=id,title,status,link' +
				( q ? '&search=' + encodeURIComponent( q ) : '' );
			draw( 'Searching\u2026' );
			fetch( url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce } } )
				.then( function ( r ) {
					return r.json().then( function ( d ) {
						return { d: d, total: +r.headers.get( 'X-WP-Total' ) || 0 };
					} );
				} )
				.then( function ( res ) {
					if ( my !== seq ) {
						return; // a newer search has started
					}
					var pages = Array.isArray( res.d ) ? res.d.map( function ( p ) {
						return {
							id: p.id,
							title: ( p.title && p.title.rendered ? plainTitle( p.title.rendered ) : '' ) || '(no title)',
							status: p.status,
							link: p.link
						};
					} ) : [];
					items = ( q ? [] : [ { id: 0, title: '\u2014 None \u2014' } ] ).concat( pages );
					active = -1;
					var note = '';
					if ( ! pages.length ) {
						note = 'No pages match \u201c' + q + '\u201d.';
					} else if ( res.total > pages.length ) {
						note = 'Showing ' + pages.length + ' of ' + res.total + '. Type to narrow it down.';
					}
					draw( note );
				} )
				.catch( function () {
					if ( my === seq ) {
						items = [];
						draw( 'Couldn\u2019t load pages. Try again.' );
					}
				} );
		}

		function pick( page ) {
			hidden.value = String( page.id );
			input.value = chosen = page.id ? label( page ) : '';
			if ( view ) {
				if ( page.id && page.link ) {
					view.href = page.link;
					view.hidden = false;
				} else {
					view.hidden = true;
				}
			}
			open( false );
		}

		function move( step ) {
			if ( list.hidden ) {
				search( input.value === chosen ? '' : input.value.trim() );
				return;
			}
			if ( ! items.length ) {
				return;
			}
			active = ( active + step + items.length ) % items.length;
			list.querySelectorAll( '[role=option]' ).forEach( function ( li, i ) {
				li.setAttribute( 'aria-selected', i === active ? 'true' : 'false' );
			} );
			var li = document.getElementById( 'cn-wall-opt-' + active );
			if ( li ) {
				input.setAttribute( 'aria-activedescendant', li.id );
				li.scrollIntoView( { block: 'nearest' } );
			}
		}

		input.addEventListener( 'focus', function () {
			input.select();
		} );
		input.addEventListener( 'click', function () {
			if ( list.hidden ) {
				search( '' );
			}
		} );
		input.addEventListener( 'input', function () {
			clearTimeout( timer );
			var q = input.value.trim();
			timer = setTimeout( function () {
				search( q );
			}, 200 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				move( 1 );
			} else if ( 'ArrowUp' === e.key ) {
				e.preventDefault();
				move( -1 );
			} else if ( 'Enter' === e.key ) {
				if ( ! list.hidden ) {
					e.preventDefault();
					if ( active >= 0 && items[ active ] ) {
						pick( items[ active ] );
					}
				}
			} else if ( 'Escape' === e.key ) {
				if ( ! list.hidden ) {
					e.preventDefault();
					open( false );
					input.value = chosen;
				}
			}
		} );
		input.addEventListener( 'blur', function () {
			setTimeout( function () {
				open( false );
				input.value = chosen;
			}, 0 );
		} );
	}() );

	/* Settings: logo pickers (the WordPress media library). */
	document.querySelectorAll( '.cn-logo-pick' ).forEach( function ( cell ) {
		var input = cell.querySelector( 'input' );
		var tile = cell.querySelector( '.cn-logo-tile' );
		var img = tile.querySelector( 'img' );
		var label = tile.querySelector( '.cn-logo-tile-label' );
		var from = cell.querySelector( '.cn-logo-from' );
		var clear = cell.querySelector( '.cn-logo-clear' );
		var fallback = cell.getAttribute( 'data-fallback' ) || '';
		var name = cell.previousElementSibling.textContent;
		var frame;

		function show( src, own ) {
			if ( src ) {
				img.src = src;
				img.hidden = false;
			} else {
				img.removeAttribute( 'src' );
				img.hidden = true;
			}
			tile.classList.toggle( 'is-empty', ! src );
			label.textContent = src ? 'Replace\u2026' : 'Choose image\u2026';
			tile.setAttribute( 'aria-label', ( src ? 'Replace: ' : 'Choose an image: ' ) + name );
			from.hidden = own || ! src;
			clear.hidden = ! own;
		}

		tile.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = wp.media( {
					title: 'Choose a logo',
					library: { type: 'image' },
					multiple: false,
					button: { text: 'Use this image' }
				} );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					input.value = a.id;
					show( a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url, true );
				} );
			}
			frame.open();
		} );

		clear.addEventListener( 'click', function () {
			input.value = '0';
			show( fallback, false );
			tile.focus();
		} );
	} );

	/* Categories tab: reorder and remove rows. */
	( function () {
		var form = document.querySelector( '.cn-cat-form' );
		if ( ! form ) {
			return;
		}

		// Rows are read in page order, so the field names just need unique indexes in that order.
		function renumber() {
			form.querySelectorAll( '.cn-cat-row' ).forEach( function ( tr, i ) {
				tr.querySelectorAll( '[name^="cat["]' ).forEach( function ( el ) {
					el.name = el.name.replace( /^cat\[\d+\]/, 'cat[' + i + ']' );
				} );
			} );
		}

		form.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '.cn-cat-up, .cn-cat-down' );
			if ( ! button ) {
				return;
			}
			var tr = button.closest( 'tr' );
			var up = button.classList.contains( 'cn-cat-up' );
			var sibling = up ? tr.previousElementSibling : tr.nextElementSibling;
			if ( ! sibling ) {
				return;
			}
			if ( up ) {
				tr.parentNode.insertBefore( tr, sibling );
			} else {
				tr.parentNode.insertBefore( sibling, tr );
			}
			renumber();
			button.focus();
		} );

		form.addEventListener( 'change', function ( e ) {
			if ( ! e.target.classList.contains( 'cn-cat-remove' ) ) {
				return;
			}
			var tr = e.target.closest( 'tr' );
			var moveTo = tr.querySelector( '.cn-cat-move' );
			var name = tr.querySelector( 'input[type=text]' );
			if ( moveTo ) {
				moveTo.hidden = ! e.target.checked;
				moveTo.querySelector( 'select' ).required = e.target.checked;
			}
			if ( name ) {
				name.required = ! e.target.checked;
			}
		} );
	}() );
}() );
