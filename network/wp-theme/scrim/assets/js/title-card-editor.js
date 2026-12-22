/* FILE: title-card-editor.js
   PATH: network/wp-theme/scrim/assets/js/title-card-editor.js
   Post settings → "Title card" (theme 0.4.5, kratner/planning #125): turn the card on, pick the
   words shown in the accent color, and write the line under the title. Saves the post meta that
   inc/title-card.php reads. No build step: plain wp.* globals.

   0.4.6 (Keith, 2026-12-22: "build the editor preview"; he couldn't see where the small line is
   split from the rest): while the card is on, the editor canvas shows a live preview of the card
   above the title, drawn with the same markup and styles as the page, and the panel spells out
   the split. The title is still edited as one line of text; the text before its first ": " is
   the small line. The preview is decoration (aria-hidden, not editable, never saved). */
(function (wp) {
	var el = wp.element.createElement;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var useEntityProp = wp.coreData.useEntityProp;
	var Panel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
	if (!Panel || !wp.plugins) { return; }
	var cfg = window.scrimTitleCard || {};

	/* Same rules as inc/title-card.php: kicker = text before the first ": " (none when the title
	   starts with it); accent = the phrase's last match in the large title, any case. */
	function split(title) {
		var at = title.indexOf(': ');
		if (at <= 0) { return ['', title.trim()]; }
		return [title.slice(0, at).trim(), title.slice(at + 2).trim()];
	}
	function accentAt(main, accent) {
		return accent ? main.toLowerCase().lastIndexOf(accent.toLowerCase()) : -1;
	}

	/* ---------- Preview in the editor canvas ---------- */

	var PREVIEW_CSS = [
		'.scrim-tc-preview{margin:0 0 18px;user-select:none;-webkit-user-select:none;}',
		'.scrim-tc-preview .scrim-title-card{margin:0;pointer-events:none;}',
		'.scrim-tc-preview__note{margin:10px 2px 0;font:500 13px/1.45 Inter,system-ui,sans-serif;color:#8a8f98;}',
		'.scrim-tc-preview__note b{color:inherit;font-weight:700;}',
		'body[data-scrim-title-card] .editor-post-title{font-size:22px !important;line-height:1.3 !important;',
		'font-weight:600 !important;letter-spacing:0 !important;text-transform:none !important;',
		'padding:10px 12px !important;border:1px dashed rgba(138,143,152,.6) !important;border-radius:8px !important;}'
	].join('');

	function canvasDoc() {
		var frame = document.querySelector('iframe[name="editor-canvas"]');
		if (frame) {
			try { return frame.contentDocument; } catch (e) { return null; }
		}
		return document; // editor not in an iframe (older blocks on the page)
	}

	function span(doc, cls, text) {
		var s = doc.createElement('span');
		if (cls) { s.className = cls; }
		if (text) { s.textContent = text; }
		return s;
	}

	function drawPreview(doc, card) {
		var head = doc.head || doc.documentElement;
		if (!doc.getElementById('scrim-tc-preview-style')) {
			var st = doc.createElement('style');
			st.id = 'scrim-tc-preview-style';
			st.textContent = PREVIEW_CSS;
			head.appendChild(st);
		}
		var title = doc.querySelector('.editor-post-title');
		var old = doc.querySelector('.scrim-tc-preview');
		if (!card || !title || !title.parentNode) {
			if (old) { old.remove(); }
			if (doc.body) { doc.body.removeAttribute('data-scrim-title-card'); }
			return;
		}
		doc.body.setAttribute('data-scrim-title-card', '');

		var box = doc.createElement('div');
		box.className = 'scrim-tc-preview';
		box.setAttribute('contenteditable', 'false');
		box.setAttribute('aria-hidden', 'true');
		box.setAttribute('data-sig', card.sig);

		var header = doc.createElement('div');
		header.className = 'scrim-title-card';
		var h = doc.createElement('div');
		h.className = 'scrim-title-card__title';
		if (card.kicker) { h.appendChild(span(doc, 'scrim-title-card__kicker', card.kicker)); }
		var main = span(doc, 'scrim-title-card__main');
		var at = accentAt(card.main, card.accent);
		if (at < 0) {
			main.textContent = card.main || __('(Add a title)', 'scrim');
		} else {
			main.appendChild(doc.createTextNode(card.main.slice(0, at)));
			main.appendChild(span(doc, 'scrim-title-card__accent', card.main.slice(at, at + card.accent.length)));
			main.appendChild(doc.createTextNode(card.main.slice(at + card.accent.length)));
		}
		h.appendChild(main);
		header.appendChild(h);
		if (card.dek) {
			var dek = doc.createElement('p');
			dek.className = 'scrim-title-card__dek';
			dek.textContent = card.dek;
			header.appendChild(dek);
		}
		if (cfg.site) {
			var site = doc.createElement('p');
			site.className = 'scrim-title-card__site';
			site.textContent = cfg.site;
			header.appendChild(site);
		}
		box.appendChild(header);

		var note = doc.createElement('p');
		note.className = 'scrim-tc-preview__note';
		note.appendChild(doc.createTextNode(__('Preview of the title card. Edit the title in the box below: ', 'scrim')));
		var b = doc.createElement('b');
		b.textContent = __('the words before its first colon become the small line', 'scrim');
		note.appendChild(b);
		note.appendChild(doc.createTextNode(card.kicker ? '.' : __(' (this title has none).', 'scrim')));
		box.appendChild(note);

		if (old) { old.replaceWith(box); } else { title.parentNode.insertBefore(box, title); }
	}

	function TitleCardPreview(props) {
		var card = props.card;
		var sig = card ? card.sig : '';
		useEffect(function () {
			function sync() {
				var doc = canvasDoc();
				if (!doc || !doc.body) { return; }
				var cur = doc.querySelector('.scrim-tc-preview');
				// Redraw when the content changed, or the canvas was rebuilt (zoom, device preview).
				if (card ? (!cur || cur.getAttribute('data-sig') !== sig) : (cur || doc.body.hasAttribute('data-scrim-title-card'))) {
					drawPreview(doc, card);
				}
			}
			sync();
			var timer = window.setInterval(sync, 800);
			return function () {
				window.clearInterval(timer);
				var doc = canvasDoc();
				if (doc && doc.body) { drawPreview(doc, null); }
			};
		}, [sig]);
		return null;
	}

	/* ---------- Panel ---------- */

	function Row(label, value, muted) {
		return el('div', { style: { margin: '0 0 8px' } },
			el('div', { style: { fontSize: '11px', fontWeight: 600, textTransform: 'uppercase', letterSpacing: '.04em', opacity: 0.7 } }, label),
			el('div', { style: { fontSize: '13px', lineHeight: 1.4, fontStyle: muted ? 'italic' : 'normal', opacity: muted ? 0.75 : 1 } }, value)
		);
	}

	function TitleCardPanel() {
		var postType = useSelect(function (select) { return select('core/editor').getCurrentPostType(); }, []);
		var title = useSelect(function (select) { return select('core/editor').getEditedPostAttribute('title') || ''; }, []);
		var excerpt = useSelect(function (select) { return select('core/editor').getEditedPostAttribute('excerpt') || ''; }, []);
		var entity = useEntityProp('postType', postType, 'meta');
		var meta = entity[0] || {};
		var setMeta = entity[1];
		if (postType !== 'post' && postType !== 'page') { return null; }

		function set(key, value) {
			var next = Object.assign({}, meta);
			next[key] = value;
			setMeta(next);
		}

		var on = !!meta.scrim_title_card;
		var parts = split(title);
		var kicker = parts[0];
		var main = parts[1];
		var accent = (meta.scrim_title_card_accent || '').trim();
		var accentOk = !accent || accentAt(main, accent) !== -1;
		var dek = (meta.scrim_title_card_dek || '').trim() || String(excerpt).replace(/<[^>]*>/g, '').trim();
		var card = on ? {
			kicker: kicker, main: main, accent: accentOk ? accent : '', dek: dek,
			sig: JSON.stringify([kicker, main, accentOk ? accent : '', dek])
		} : null;

		return el(wp.element.Fragment, null,
			el(TitleCardPreview, { card: card }),
			el(Panel, { name: 'scrim-title-card', title: __('Title card', 'scrim'), className: 'scrim-title-card-panel' },
				el(c.ToggleControl, {
					label: __('Show the title as a card', 'scrim'),
					help: __('On this post’s page, the title is drawn as a large card in place of the plain title and the featured image. The featured image is still used in lists and when the post is shared.', 'scrim'),
					checked: on,
					onChange: function (v) { set('scrim_title_card', !!v); },
					__nextHasNoMarginBottom: true
				}),
				on ? el('div', { style: { margin: '16px 0', padding: '10px 12px', border: '1px solid #ddd', borderRadius: '4px' } },
					Row(__('Small line', 'scrim'), kicker || __('None. Start the title with a few words and a colon, e.g. “The Founder’s Other Obsession: …”.', 'scrim'), !kicker),
					Row(__('Large title', 'scrim'), main || '—', !main),
					el('p', { className: 'components-base-control__help', style: { margin: '4px 0 0' } },
						__('Both come from the post title: the words before its first colon are the small line. The editor shows a preview of the card above the title.', 'scrim'))
				) : null,
				on ? el(c.TextControl, {
					label: __('Words in the accent color', 'scrim'),
					help: accentOk ? __('Copy them from the large title, e.g. its last words. Leave empty for none.', 'scrim')
						: __('These words aren’t in the large title, so nothing will be colored.', 'scrim'),
					value: meta.scrim_title_card_accent || '',
					onChange: function (v) { set('scrim_title_card_accent', v); },
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true
				}) : null,
				on ? el(c.TextareaControl, {
					label: __('Line under the title', 'scrim'),
					help: __('Leave empty to use the post’s excerpt, if it has one.', 'scrim'),
					value: meta.scrim_title_card_dek || '',
					rows: 3,
					onChange: function (v) { set('scrim_title_card_dek', v); },
					__nextHasNoMarginBottom: true
				}) : null
			)
		);
	}

	wp.plugins.registerPlugin('scrim-title-card', { render: TitleCardPanel });
})(window.wp);
