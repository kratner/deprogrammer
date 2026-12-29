/*
 * FILE: admin.js
 * PATH: network/wp-plugin/scrim/wall/assets/admin.js
 *
 * Scrim admin page (Scrim → Settings and its tabs). Moved out of inline tags in 1.33.3,
 * enqueued by Scrim_Wall_Admin::assets().
 */

/* Highlighted tab: "Copy link" (1.33.0). */
document.addEventListener("click",function(e){var b=e.target.closest(".scrim-wall-copy");if(!b)return;e.preventDefault();var u=b.getAttribute("data-copy"),done=function(ok){var t=b.textContent;b.textContent=ok?"Copied":"Copy failed";setTimeout(function(){b.textContent=t;},1500);};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(u).then(function(){done(true);},function(){done(false);});}else{var a=document.createElement("textarea");a.value=u;document.body.appendChild(a);a.select();var ok=false;try{ok=document.execCommand("copy");}catch(x){}a.remove();done(ok);}});

/* Quick approve panel: open / cancel. */
document.addEventListener("click",function(e){var t=e.target.closest(".cn-qa-toggle,.cn-qa-cancel");if(!t)return;var p=t.classList.contains("cn-qa-cancel")?t.closest(".cn-qa"):document.getElementById(t.getAttribute("aria-controls"));if(!p)return;p.hidden=!p.hidden;var b=document.querySelector("[aria-controls='"+p.id+"']");if(b)b.setAttribute("aria-expanded",String(!p.hidden));if(!p.hidden){var i=p.querySelector("input");if(i)i.focus();}});

		(function () {
			var box = document.querySelector('.cn-combo');
			if (!box) return;
			var hidden = box.querySelector('input[type=hidden]'), input = box.querySelector('.cn-combo-input'), list = box.querySelector('.cn-combo-list'),
				view = document.querySelector('.cn-combo-view'), rest = box.getAttribute('data-rest'), nonce = box.getAttribute('data-nonce'),
				chosen = input.value, items = [], active = -1, timer, seq = 0;
			function label(p) { return p.title + (p.status && p.status !== 'publish' ? ' (' + p.status + ')' : ''); }
			function open(on) { list.hidden = !on; input.setAttribute('aria-expanded', on ? 'true' : 'false'); if (!on) { active = -1; input.removeAttribute('aria-activedescendant'); } }
			function draw(note) {
				list.innerHTML = '';
				items.forEach(function (p, i) {
					var li = document.createElement('li');
					li.id = 'cn-wall-opt-' + i; li.setAttribute('role', 'option'); li.setAttribute('aria-selected', i === active ? 'true' : 'false');
					if (String(p.id) === hidden.value) li.className = 'is-current';
					li.textContent = p.title;
					if (p.status && p.status !== 'publish') { var st = document.createElement('span'); st.className = 'cn-combo-state'; st.textContent = ' (' + p.status + ')'; li.appendChild(st); }
					li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(p); });
					list.appendChild(li);
				});
				if (note) { var n = document.createElement('li'); n.className = 'cn-combo-note'; n.setAttribute('role', 'presentation'); n.textContent = note; list.appendChild(n); }
				open(true);
			}
			function search(q) {
				var my = ++seq, url = rest + (rest.indexOf('?') < 0 ? '?' : '&') + 'per_page=20&orderby=' + (q ? 'relevance' : 'title') + '&order=asc&status=publish,draft,private,pending,future&_fields=id,title,status,link' + (q ? '&search=' + encodeURIComponent(q) : '');
				draw('Searching\u2026');
				fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce } }).then(function (r) { return r.json().then(function (d) { return { d: d, total: +r.headers.get('X-WP-Total') || 0 }; }); }).then(function (res) {
					if (my !== seq) return;
					var pages = Array.isArray(res.d) ? res.d.map(function (p) { return { id: p.id, title: (p.title && p.title.rendered ? p.title.rendered.replace(/<[^>]*>/g, '').replace(/&#8217;/g, '\u2019').replace(/&amp;/g, '&').replace(/&#8211;/g, '\u2013').replace(/&#8220;|&#8221;/g, '"') : '') || '(no title)', status: p.status, link: p.link }; }) : [];
					items = (q ? [] : [{ id: 0, title: '\u2014 None \u2014' }]).concat(pages);
					active = -1;
					draw(!pages.length ? 'No pages match \u201c' + q + '\u201d.' : (res.total > pages.length ? 'Showing ' + pages.length + ' of ' + res.total + '. Type to narrow it down.' : ''));
				}).catch(function () { if (my === seq) { items = []; draw('Couldn\u2019t load pages. Try again.'); } });
			}
			function pick(p) {
				hidden.value = String(p.id);
				input.value = chosen = p.id ? label(p) : '';
				if (view) { if (p.id && p.link) { view.href = p.link; view.hidden = false; } else view.hidden = true; }
				open(false);
			}
			function move(d) {
				if (list.hidden) { search(input.value === chosen ? '' : input.value.trim()); return; }
				if (!items.length) return;
				active = (active + d + items.length) % items.length;
				[].forEach.call(list.querySelectorAll('[role=option]'), function (li, i) { li.setAttribute('aria-selected', i === active ? 'true' : 'false'); });
				var li = document.getElementById('cn-wall-opt-' + active);
				if (li) { input.setAttribute('aria-activedescendant', li.id); li.scrollIntoView({ block: 'nearest' }); }
			}
			input.addEventListener('focus', function () { input.select(); });
			input.addEventListener('click', function () { if (list.hidden) search(''); });
			input.addEventListener('input', function () { clearTimeout(timer); var q = input.value.trim(); timer = setTimeout(function () { search(q); }, 200); });
			input.addEventListener('keydown', function (e) {
				if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
				else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
				else if (e.key === 'Enter') { if (!list.hidden) { e.preventDefault(); if (active >= 0 && items[active]) pick(items[active]); } }
				else if (e.key === 'Escape') { if (!list.hidden) { e.preventDefault(); open(false); input.value = chosen; } }
			});
			input.addEventListener('blur', function () { setTimeout(function () { open(false); input.value = chosen; }, 0); });
		}());

		document.querySelectorAll('.cn-logo-pick').forEach(function (cell) {
			var input = cell.querySelector('input'), tile = cell.querySelector('.cn-logo-tile'), img = tile.querySelector('img'),
				label = tile.querySelector('.cn-logo-tile-label'), from = cell.querySelector('.cn-logo-from'),
				clear = cell.querySelector('.cn-logo-clear'), fallback = cell.getAttribute('data-fallback') || '', name = cell.previousElementSibling.textContent, frame;
			function show(src, own) {
				if (src) { img.src = src; img.hidden = false; } else { img.removeAttribute('src'); img.hidden = true; }
				tile.classList.toggle('is-empty', !src);
				label.textContent = src ? 'Replace\u2026' : 'Choose image\u2026';
				tile.setAttribute('aria-label', (src ? 'Replace: ' : 'Choose an image: ') + name);
				from.hidden = own || !src;
				clear.hidden = !own;
			}
			tile.addEventListener('click', function () {
				if (!frame) {
					frame = wp.media({ title: 'Choose a logo', library: { type: 'image' }, multiple: false, button: { text: 'Use this image' } });
					frame.on('select', function () {
						var a = frame.state().get('selection').first().toJSON();
						input.value = a.id;
						show(a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url, true);
					});
				}
				frame.open();
			});
			clear.addEventListener('click', function () { input.value = '0'; show(fallback, false); tile.focus(); });
		});

/* Categories tab: reorder and remove rows. */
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
