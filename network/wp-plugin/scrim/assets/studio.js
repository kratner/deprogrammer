/* FILE: studio.js
   PATH: network/wp-plugin/scrim/assets/studio.js
   Scrim Studio (kratner/planning #82), the overlay editor in wp-admin.
   - Library: stages and panes; open, duplicate, delete; drag a pane onto a stage.
   - Pane Designer: fields from scrim/types.json, compound panes (inline or saved panes),
     drag and resize children, keyframes on the pane's own timeline.
   - Stage: the real hero for the stage's video in an iframe at a chosen screen size;
     drag and resize cues, a timeline track per cue, caption warnings with fixes.
   Reads come from the boot data; writes go through the scrim/* abilities over REST, so
   they are validated exactly as WP-CLI and MCP writes are. Modern browsers only (admin). */
(function () {
	'use strict';

	const B = window.SCRIM_STUDIO;
	const root = document.getElementById('scrim-studio');
	if (!B || !root || !window.Scrim) return;
	const Scrim = window.Scrim;
	const T = B.types;

	/* ================= helpers ================= */
	function h(tag, props, ...kids) {
		const m = /^([a-z0-9]+)((?:[.#][\w-]+)*)$/i.exec(tag);
		const e = document.createElement(m ? m[1] : tag);
		if (m && m[2]) m[2].replace(/([.#])([\w-]+)/g, (_, k, v) => { if (k === '.') e.classList.add(v); else e.id = v; });
		for (const [k, v] of Object.entries(props || {})) {
			if (v == null || v === false) continue;
			if (k === 'text') e.textContent = v;
			else if (k === 'html') e.innerHTML = v;
			else if (k === 'style' && typeof v === 'object') Object.assign(e.style, v);
			else if (k.startsWith('on') && typeof v === 'function') e.addEventListener(k.slice(2), v);
			else if (k === 'value') e.value = v;
			else if (k === 'checked') e.checked = !!v;
			else e.setAttribute(k, v === true ? '' : v);
		}
		for (const k of kids.flat(Infinity)) if (k != null && k !== false) e.append(k.nodeType ? k : String(k));
		return e;
	}
	const clone = (o) => (o == null ? o : JSON.parse(JSON.stringify(o)));
	const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
	const r1 = (v) => Math.round(v * 10) / 10;
	const r2 = (v) => Math.round(v * 100) / 100;
	const fmt = (t) => { t = Math.max(0, t || 0); const m = Math.floor(t / 60), s = t - m * 60; return m + ':' + (s < 10 ? '0' : '') + s.toFixed(1); };
	const human = (k) => k.replace(/([A-Z])/g, ' $1').replace(/^./, (c) => c.toUpperCase()).replace(/\bcc\b/i, 'CC');
	const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
	const typing = (e) => e && e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) || (e && e.target && e.target.isContentEditable);
	/* A video's key (1.29.0, Scrim_Providers): a YouTube id, a Scrim video's uid, or
	   "vimeo:ID". A stage keeps provider and id apart; vkey() joins them, vsplit() parts them. */
	function parseVideo(s) {
		s = String(s || '').trim();
		if (/^[0-9a-f]{8}-[0-9a-f-]{27}$/i.test(s)) return s.toLowerCase(); /* a Scrim video's uid */
		if (/^vimeo:\d{3,12}$/.test(s)) return s;
		const vm = /vimeo\.com\/(?:video\/|.*\/)?(\d{3,12})(?:[/?#]|$)/.exec(s);
		if (vm) return 'vimeo:' + vm[1];
		const m = /(?:v=|youtu\.be\/|embed\/|shorts\/|live\/)([A-Za-z0-9_-]{6,20})/.exec(s);
		if (m) return m[1];
		return /^[A-Za-z0-9_-]{6,20}$/.test(s) ? s : '';
	}
	/* A Scrim video (our own file, 1.18.0) is named by its uuid; "vimeo:ID" is Vimeo; the rest is YouTube. */
	const isFile = (id) => /^[0-9a-f]{8}-[0-9a-f-]{27}$/.test(String(id || ''));
	const vsplit = (key) => { key = String(key || ''); const m = /^([a-z]+):(.+)$/.exec(key); return m ? { provider: m[1], id: m[2] } : { provider: isFile(key) ? 'file' : 'youtube', id: key }; };
	const vkey = (provider, id) => (!provider || provider === 'youtube' || provider === 'file' ? String(id || '') : provider + ':' + id);
	const PROV_NAME = { youtube: 'YouTube', vimeo: 'Vimeo', file: 'Scrim video' };
	/* YouTube's picture comes from the id; another host's from the server's lookup (videoMeta). */
	const thumb = (id, q) => (vsplit(id).provider === 'youtube' ? 'https://i.ytimg.com/vi/' + id + '/' + (q || 'mqdefault') + '.jpg' : '');
	const watchUrl = (key) => { const v = vsplit(key); return v.provider === 'vimeo' ? 'https://vimeo.com/' + v.id : v.provider === 'youtube' ? 'https://www.youtube.com/watch?v=' + v.id : '#'; };
	const posterOf = (v, q) => (v && v.poster) || (isFile(v && v.id) ? '' : thumb(v.id, q));

	let toastTimer;
	function toast(msg, kind) {
		let t = document.querySelector('.sst-toast');
		if (!t) { t = h('div.sst-toast', { role: 'status', 'aria-live': 'polite' }); document.body.append(t); }
		t.className = 'sst-toast is-on' + (kind ? ' is-' + kind : '');
		t.textContent = msg;
		clearTimeout(toastTimer);
		toastTimer = setTimeout(() => t.classList.remove('is-on'), kind === 'err' ? 7000 : 2600);
	}

	/* ================= REST ================= */
	function url(path, query) {
		let u = B.rest + path.replace(/^\//, '');
		if (query) u += (u.includes('?') ? '&' : '?') + query;
		return u;
	}
	function qs(prefix, v) {
		if (v == null) return [];
		if (typeof v === 'object') return Object.entries(v).flatMap(([k, x]) => qs(prefix + '[' + k + ']', x));
		return [encodeURIComponent(prefix) + '=' + encodeURIComponent(typeof v === 'boolean' ? (v ? '1' : '0') : v)];
	}
	async function req(path, opts) {
		opts = opts || {};
		const init = { method: opts.method || 'GET', headers: { 'X-WP-Nonce': B.nonce }, credentials: 'same-origin' };
		if (opts.body !== undefined) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
		const r = await fetch(url(path, opts.query), init);
		let j = null;
		try { j = await r.json(); } catch (e) { /* empty */ }
		if (!r.ok) throw new Error((j && (j.message || j.code)) || 'HTTP ' + r.status);
		return j;
	}
	function ability(name, input) {
		const method = B.abilities[name] || 'POST';
		const path = 'wp-abilities/v1/abilities/' + name + '/run';
		if (method === 'POST') return req(path, { method, body: { input: input || {} } });
		return req(path, { method, query: input ? qs('input', input).join('&') : '' });
	}
	const metaCache = new Map();
	const metaReady = new Map(); /* video id -> { title, description } once fetched */
	function videoMeta(id) {
		if (!metaCache.has(id)) metaCache.set(id, req('scrim/v1/studio/video', { query: 'id=' + encodeURIComponent(id) }).catch(() => ({ id, title: '' })));
		return metaCache.get(id);
	}

	/* ================= store ================= */
	const store = {
		panes: new Map(B.panes.map((p) => [p.id, p])),
		stages: new Map(B.stages.map((p) => [p.id, p]))
	};
	const paneTitle = (id) => { const p = store.panes.get(id); return p ? p.title || 'Pane ' + id : 'Missing pane ' + id; };
	const typeLabel = (t) => (T.types[t] && T.types[t].label) || t;

	/* Pane documents with saved panes inlined, keeping the tree 1:1 with the source so
	   Studio can map selections to DOM: missing panes and cycles become placeholders. */
	function placeholder(text) {
		return { scrim: 1, type: 'text', glass: true, aspect: 3, props: { text, size: 26, color: '#ffb4b4', align: 'center' } };
	}
	function resolve(node, seen) {
		if (!node || !T.types[node.type]) return placeholder('Unknown pane');
		const n = clone(node);
		if (n.type === 'video' && n.props && n.props.id && (!n.props.title || !n.props.description)) {
			const meta = metaReady.get(n.props.id);
			if (meta) {
				if (!n.props.title) n.props.title = meta.title || '';
				if (!n.props.description) n.props.description = meta.description || '';
			} else {
				videoMeta(n.props.id).then((m) => { metaReady.set(n.props.id, m); if (app.editor && app.editor.refresh) app.editor.refresh(); });
			}
		}
		if (n.type === 'group') {
			n.children = (n.children || []).map((c) => {
				const out = { x: c.x, y: c.y, w: c.w, h: c.h };
				if (c.ref) {
					const p = store.panes.get(c.ref);
					out.pane = !p ? placeholder('Missing pane') : seen.has(c.ref) ? placeholder('Loop: pane contains itself') : resolve(p.doc, new Set([...seen, c.ref]));
					out.pane.ref = c.ref;
				} else out.pane = resolve(c.pane, seen);
				return out;
			});
		}
		return n;
	}

	function defaultsOf(specs) { const o = {}; for (const [k, s] of Object.entries(specs)) o[k] = clone(s.default); return o; }
	function newNode(type, root) {
		const c = defaultsOf(T.common);
		const n = { scrim: 1, type, props: defaultsOf(T.types[type].fields) };
		n.name = root ? 'New ' + typeLabel(type).toLowerCase() : '';
		if (root) n.aspect = c.aspect;
		n.glass = type === 'group' || type === 'video' ? true : false;
		n.length = c.length;
		n.loop = c.loop;
		if (type === 'group') n.children = [];
		if (type === 'text') n.props.size = root ? 40 : 30;
		return n;
	}
	function newCue(pane, t) { return Object.assign(defaultsOf(T.cue), { pane, at: r1(t || 0), dur: 8, x: 4, y: 6, w: 32 }); }

	/* Who uses a saved pane (for delete warnings and "used in" lists). */
	function usersOf(id) {
		const out = [];
		const walk = (n) => (n && n.children || []).some((c) => c.ref === id || walk(c.pane));
		for (const p of store.panes.values()) if (p.id !== id && walk(p.doc)) out.push('pane “' + p.title + '”');
		for (const s of store.stages.values()) if ((s.doc && s.doc.cues || []).some((c) => c.pane === id || walk(typeof c.pane === 'object' ? c.pane : null))) out.push('stage “' + s.title + '”');
		return out;
	}

	/* ================= form controls (from types.json specs) ================= */
	function control(spec, value, set, key) {
		const v = value === undefined ? spec.default : value;
		const id = 'sst-f-' + Math.random().toString(36).slice(2, 8);
		let c;
		switch (spec.kind) {
			case 'longtext':
			case 'html':
				c = h('textarea', { id, rows: spec.kind === 'html' ? 8 : 3, class: spec.kind === 'html' ? 'is-code' : null, value: v || '', placeholder: spec.placeholder || null, disabled: spec.kind === 'html' && !B.canHtml, oninput: (e) => set(e.target.value) });
				break;
			case 'number':
				c = h('input', { id, type: 'number', step: 'any', min: spec.min, max: spec.max, value: v, oninput: (e) => { if (e.target.value === '' || isNaN(+e.target.value)) return; set(clamp(+e.target.value, spec.min ?? -Infinity, spec.max ?? Infinity)); } });
				break;
			case 'bool':
				c = h('input', { id, type: 'checkbox', checked: !!v, onchange: (e) => set(e.target.checked) });
				break;
			case 'enum':
				c = h('select', { id, onchange: (e) => set(e.target.value) }, (spec.options || []).map((o) => h('option', { value: o, selected: String(o) === String(v) ? true : null, text: spec.optionLabels && spec.optionLabels[o] || human(String(o)) })));
				break;
			case 'color': {
				const hex = /^#[0-9a-f]{6}$/i.test(v || '') ? v : null;
				const pick = h('input', { type: 'color', value: hex || '#ffffff', 'aria-label': 'Pick a color', oninput: (e) => { text.value = e.target.value; set(e.target.value); } });
				const text = h('input', { id, type: 'text', value: v || '', spellcheck: 'false', oninput: (e) => { if (/^#[0-9a-f]{6}$/i.test(e.target.value)) pick.value = e.target.value; set(e.target.value); } });
				c = h('div.sst-color', {}, pick, text);
				break;
			}
			case 'video':
				c = h('input', { id, type: 'text', value: v || '', placeholder: 'YouTube link or id', spellcheck: 'false', onchange: (e) => { const vid = parseVideo(e.target.value); e.target.value = vid; set(vid); } });
				break;
			case 'url':
				c = h('input', { id, type: 'url', value: v || '', placeholder: 'https://', oninput: (e) => set(e.target.value) });
				break;
			default:
				c = h('input', { id, type: 'text', value: v || '', placeholder: spec.placeholder || null, oninput: (e) => set(e.target.value) });
		}
		const label = spec.label || human(key || '');
		if (spec.kind === 'bool') return h('label.sst-field.is-check', { for: id }, c, h('span', { text: label }));
		return h('div.sst-field', {}, h('label', { for: id, text: label }), c, spec.kind === 'html' && !B.canHtml ? h('p.sst-note', { text: 'Only users who may post unfiltered HTML can change this.' }) : null);
	}
	const put = (el, ...kids) => el.append(...kids.flat().filter((k) => k != null && k !== false)); /* append, skipping empty slots */
	const section = (title, ...kids) => h('section.sst-sec', {}, title ? h('h3', { text: title }) : null, ...kids);

	/* ================= shared timeline ================= */
	/* rows: [{ id, label, start, end, sel, warn, draft }], end null = to the end. */
	function Timeline(o) {
		/* Zoom (1.31.0, Keith 2026-12-21: "The timeline needs to fit dynamically based on video
		   length"): the slider runs from the whole video fitting the width (left end, and where
		   it opens) to MAXP px a second, on a log scale so both ends are usable. */
		const MAXP = 200;
		let pps = null, atFit = true, drag = null;
		const ruler = h('div.sst-tl-ruler');
		const lanes = h('div.sst-tl-lanes');
		const head = h('div.sst-tl-playhead');
		const inner = h('div.sst-tl-inner', {}, ruler, lanes, head);
		const scroll = h('div.sst-tl-scroll', {}, inner);
		const fitPps = () => { const w = scroll.clientWidth; return w > 220 ? Math.min(MAXP, (w - 160 - 24) / Math.max(1, o.duration())) : (o.pps || 24); };
		const toV = (p) => { const f = fitPps(); return f >= MAXP ? 0 : Math.round(1000 * Math.log(p / f) / Math.log(MAXP / f)); };
		const toP = (v) => { const f = fitPps(); return f * Math.pow(MAXP / f, v / 1000); };
		const setP = (p) => { const f = fitPps(); pps = clamp(p, f, MAXP); atFit = pps <= f * 1.001; zoom.value = toV(pps); };
		const zoom = h('input', { type: 'range', min: 0, max: 1000, step: 1, value: 0, 'aria-label': 'Timeline zoom', title: 'Left: the whole video', oninput: (e) => { setP(toP(+e.target.value)); render(); } });
		const fit = h('button.sst-btn.is-ghost', { type: 'button', text: 'Fit', title: 'Show the whole video', onclick: () => { setP(fitPps()); render(); scroll.scrollLeft = 0; } });
		const el = h('div.sst-tl', {}, h('div.sst-tl-tools', {}, o.tools || null, h('span.sst-spacer'), h('span.sst-tl-zoom', {}, 'Zoom', zoom, fit)), scroll);
		/* Pinch on the trackpad (Ctrl + wheel) or Ctrl/⌘ + scroll over the timeline zooms the timeline, keeping
		   the time under the pointer in place; the stage has its own zoom (1.17.4). */
		scroll.addEventListener('wheel', (e) => {
			if (!(e.ctrlKey || e.metaKey)) return;
			e.preventDefault();
			const mx = e.clientX - scroll.getBoundingClientRect().left, t = T2(e.clientX);
			setP(pps * clamp(Math.exp(-e.deltaY * 0.01), 0.8, 1.25)); render();
			scroll.scrollLeft = X(t) - mx;
		}, { passive: false });
		/* At Fit, stay fitted when the panel or the video length changes. */
		if ('ResizeObserver' in window) { let lastW = 0; new ResizeObserver(() => { const w = scroll.clientWidth; if (w && w !== lastW) { lastW = w; if (atFit || pps == null) render(); } }).observe(scroll); }
		const X = (t) => 160 + t * pps;
		const T2 = (clientX) => Math.max(0, (clientX - inner.getBoundingClientRect().left - 160) / pps);

		function render() {
			const dur = Math.max(1, o.duration());
			if (pps == null || atFit) setP(fitPps()); else setP(pps);
			inner.style.width = X(dur) + 24 + 'px';
			ruler.textContent = '';
			const steps = [0.1, 0.25, 0.5, 1, 2, 5, 10, 15, 30, 60, 120, 300, 600, 900, 1800, 3600];
			const step = steps.find((s) => s * pps >= 64) || 3600;
			for (let t = 0; t <= dur + 1e-6; t += step) ruler.append(h('span.sst-tick', { style: { left: X(t) + 'px' }, text: step < 1 ? t.toFixed(step < 0.5 ? 2 : 1) + 's' : fmt(t).replace(/\.0$/, '') }));
			ruler.append(h('span.sst-tl-end', { style: { left: X(dur) + 'px' } }));
			lanes.textContent = '';
			const rows = o.rows();
			if (!rows.length) lanes.append(h('div.sst-tl-empty', { text: o.empty || 'Nothing here yet.' }));
			rows.forEach((r) => {
				const end = r.end == null ? dur : r.end;
				const bar = h('div.sst-bar' + (r.sel ? '.is-sel' : '') + (r.warn ? '.is-warn' : '') + (r.draft ? '.is-draft' : '') + (r.locked ? '.is-locked' : ''), {
					style: { left: X(r.start) + 'px', width: Math.max(6, (end - r.start) * pps) + 'px' }, title: r.label + ' · ' + fmt(r.start) + ' to ' + (r.end == null ? 'the end' : fmt(end))
				}, r.fin > 0 ? h('span.sst-bar-ramp.is-in', { style: { width: Math.max(3, r.fin * pps) + 'px' }, title: 'In: ' + r.fin + ' s' }) : null,
					r.fout > 0 && r.end != null ? h('span.sst-bar-ramp.is-out', { style: { width: Math.max(3, r.fout * pps) + 'px' }, title: 'Out: ' + r.fout + ' s' }) : null,
					r.locked ? null : h('span.sst-bar-h.is-l', { title: 'Drag to change when it starts' }), h('span.sst-bar-t', { text: r.label }), r.end == null ? h('span.sst-bar-inf', { text: '→' }) : null,
					r.locked ? null : h('span.sst-bar-h.is-r', { title: r.end == null ? 'Shows to the end. Drag left to end it earlier.' : 'Drag to change when it ends. Drag to the end of the video to keep it to the end.' }));
				/* Drags follow the pointer on the window (1.31.0): selecting redraws the timeline,
				   which replaced the pressed bar and lost the first drag on an unselected bar. */
				bar.setAttribute('data-row', String(r.id));
				bar.addEventListener('pointerdown', (e) => {
					e.preventDefault();
					const mode = e.target.classList.contains('is-l') ? 'l' : e.target.classList.contains('is-r') ? 'r' : 'm';
					o.onSelect(r.id);
					if (r.locked) return;
					drag = { id: r.id, mode, x: e.clientX, start: r.start, end: r.end, moved: false };
					const move = (ev) => {
						if (!drag) return;
						const dt = (ev.clientX - drag.x) / pps;
						if (Math.abs(ev.clientX - drag.x) > 2) drag.moved = true;
						if (!drag.moved) return;
						let s = drag.start, en = drag.end;
						const snap = (v) => Math.round(v * 10) / 10;
						if (drag.mode === 'm') { s = snap(Math.max(0, drag.start + dt)); if (en != null) en = snap(s + (drag.end - drag.start)); }
						else if (drag.mode === 'l') { s = snap(clamp(drag.start + dt, 0, (en == null ? dur : en) - 0.1)); }
						else { en = snap(Math.max(s + 0.1, (drag.end == null ? dur : drag.end) + dt)); if (en >= dur - 0.05) en = null; } /* to the end of the video = "to the end" */
						o.onChange(drag.id, s, en, false);
						const b = lanes.querySelector('.sst-bar[data-row="' + drag.id + '"]');
						if (b) { b.style.left = X(s) + 'px'; b.style.width = Math.max(6, ((en == null ? dur : en) - s) * pps) + 'px'; b.classList.toggle('is-open', en == null); }
					};
					const up = () => {
						window.removeEventListener('pointermove', move);
						window.removeEventListener('pointerup', up);
						window.removeEventListener('pointercancel', up);
						const d = drag; drag = null;
						if (d && d.moved) o.onChange(d.id, null, null, true);
					};
					window.addEventListener('pointermove', move);
					window.addEventListener('pointerup', up);
					window.addEventListener('pointercancel', up);
				});
				lanes.append(h('div.sst-lane' + (r.sel ? '.is-sel' : ''), {}, h('div.sst-lane-label', { text: r.label, title: r.label, onclick: () => o.onSelect(r.id) }), bar));
			});
			tick();
		}
		let scrubbing = false;
		const seekAt = (e) => o.onSeek(clamp(T2(e.clientX), 0, o.duration()), scrubbing);
		ruler.addEventListener('pointerdown', (e) => { scrubbing = true; try { ruler.setPointerCapture(e.pointerId); } catch (err) { /* synthetic pointer */ } seekAt(e); });
		ruler.addEventListener('pointermove', (e) => { if (scrubbing) seekAt(e); });
		ruler.addEventListener('pointerup', (e) => { scrubbing = false; seekAt(e); o.onSeek(null, false, true); });
		lanes.addEventListener('pointerdown', (e) => { if (e.target === lanes || e.target.classList.contains('sst-lane')) o.onSeek(clamp(T2(e.clientX), 0, o.duration()), false, true); });

		let lastFollow = 0;
		function tick() {
			const t = o.time();
			head.style.left = X(t) + 'px';
			if (o.playing && o.playing() && performance.now() - lastFollow > 500) {
				const x = X(t), vw = scroll.clientWidth;
				if (x < scroll.scrollLeft + 160 || x > scroll.scrollLeft + vw - 40) scroll.scrollLeft = x - 200;
				lastFollow = performance.now();
			}
		}
		return { el, render, tick, setPps: (v) => { setP(v); render(); } };
	}

	/* ================= app shell ================= */
	const app = { editor: null, tab: localStorage.getItem('sst-tab') || 'stages', q: '' };
	const headTitle = h('div.sst-head-title');
	const modeLabel = h('span.sst-mode');
	const MODES = { stage: 'Stage Editor', pane: 'Pane Designer', home: 'Home' };
	const headActions = h('div.sst-head-actions');
	/* Back to Home from an editor (1.17.3, Keith 2026-12-11: "it should be smooth to switch
	   back and forth from the home screen stage to the stage editor"). The browser's Back
	   and Forward work too. */
	const homeBtn = h('button.sst-btn.is-ghost.sst-homebtn', { type: 'button', title: 'Back to Home: every video on the page (browser Back works too)', onclick: () => open('home') }, '‹ Home');
	const libList = h('div.sst-lib-list');
	const tabs = h('div.sst-tabs', { role: 'tablist' });
	const lib = h('aside.sst-lib', {},
		tabs,
		h('div.sst-lib-search', {}, h('input', { type: 'search', placeholder: 'Search', 'aria-label': 'Search the library', oninput: (e) => { app.q = e.target.value.toLowerCase(); renderLib(); } })),
		libList,
		h('div.sst-lib-new', {},
			h('button.sst-btn', { type: 'button', text: '+ New stage', onclick: () => newStageDialog() }),
			h('button.sst-btn', { type: 'button', text: '+ New pane', onclick: () => newPaneDialog() }))
	);
	const main = h('main.sst-main');
	/* Home has no library column (Keith, 2026-12-11, scrim-studio.tldraw, "Home only"): the
	   wall runs full width and lists the panes itself. The editors keep the column, which is
	   where panes are dragged onto a video from. */
	const bodyEl = h('div.sst-body', {}, lib, main);
	root.textContent = '';
	root.removeAttribute('aria-busy');
	root.append(
		h('header.sst-head', {}, h('div.sst-brand', { title: 'Home', onclick: () => { if (app.kind !== 'home') open('home'); } }, h('span.sst-logo', { 'aria-hidden': 'true' }), h('div.sst-brand-text', {}, h('div.sst-brand-top', {}, h('strong', { text: 'Scrim Studio' }), h('span.sst-site', { text: B.site.name || '' })), modeLabel)), homeBtn, headTitle, headActions,
			window.ScrimTourBoot ? h('button.sst-tour-btn', { type: 'button', 'data-scrim-tour': 'launch', title: (window.ScrimTourBoot.text || {}).tour || 'Guided tour', 'aria-label': (window.ScrimTourBoot.text || {}).tour || 'Guided tour', html: window.ScrimTourBoot.icon }) : null),
		bodyEl
	);

	function renderTabs() {
		tabs.textContent = '';
		[['stages', 'Stages', store.stages.size], ['panes', 'Panes', store.panes.size]].forEach(([k, label, n]) => {
			tabs.append(h('button.sst-tab' + (app.tab === k ? '.is-on' : ''), { type: 'button', role: 'tab', 'aria-selected': app.tab === k ? 'true' : 'false', onclick: () => { app.tab = k; localStorage.setItem('sst-tab', k); renderLib(); } }, label, h('span.sst-count', { text: n })));
		});
	}
	function miniPane(doc) {
		const box = h('div.sst-mini');
		try {
			const ctx = { still: true, nodes: [] };
			box.append(Scrim.renderPane(resolve(doc, new Set()), ctx));
			requestAnimationFrame(() => ctx.nodes.forEach((n) => n._fit && n._fit()));
		} catch (e) { /* a broken doc just shows nothing */ }
		return box;
	}
	function renderLib() {
		renderTabs();
		libList.textContent = '';
		const cur = app.editor && app.editor.ref;
		const match = (s) => !app.q || String(s).toLowerCase().includes(app.q);
		if (app.tab === 'stages') {
			const items = [...store.stages.values()].filter((s) => match(s.title) || match(s.doc && s.doc.video && s.doc.video.id));
			if (!items.length) libList.append(h('p.sst-empty', { text: app.q ? 'No stage matches.' : 'No stages yet. A stage holds the overlays for one video.' }));
			items.forEach((s) => {
				const vid = s.doc && s.doc.video && vkey(s.doc.video.provider, s.doc.video.id);
				const img = h('img.sst-item-thumb', { src: vid && !isFile(vid) ? thumb(vid, 'default') : '', alt: '', loading: 'lazy' });
				if (vid && !thumb(vid)) videoMeta(vid).then((m) => { if (m.poster) img.src = m.poster; });
				libList.append(h('button.sst-item' + (cur && cur.kind === 'stage' && cur.id === s.id ? '.is-on' : ''), { type: 'button', onclick: () => open('stage', s.id) },
					img,
					h('span.sst-item-text', {}, h('span.sst-item-title', { text: s.title || 'Untitled stage' }),
						h('span.sst-item-sub', {}, h('span.sst-badge' + (s.status === 'publish' ? '.is-live' : ''), { text: s.status === 'publish' ? 'Live' : 'Draft' }), ' ', ((s.doc && s.doc.cues) || []).length + ' cues'))));
			});
		} else {
			if (B.starterMissing && !app.q) libList.append(h('button.sst-btn.is-ghost.sst-starter', { type: 'button', text: 'Restore starter panes (' + B.starterMissing + ')', title: 'Bring back the ready-made panes that were deleted. Your own panes are not changed.', onclick: async (e) => {
				e.target.disabled = true;
				try { const r = await ability('scrim/install-starter', { restore: true }); toast('Added ' + r.created.length + ' starter panes.'); setTimeout(() => location.reload(), 700); }
				catch (err) { toast('Not added: ' + err.message, 'err'); e.target.disabled = false; }
			} }));
			const items = [...store.panes.values()].filter((p) => match(p.title) || match(p.doc && p.doc.type));
			if (!items.length) libList.append(h('p.sst-empty', { text: app.q ? 'No pane matches.' : 'No panes yet. Panes are the overlays you place on videos.' }));
			items.forEach((p) => {
				const it = h('button.sst-item.is-pane' + (cur && cur.kind === 'pane' && cur.id === p.id ? '.is-on' : ''), { type: 'button', draggable: 'true', title: 'Open, or drag onto a stage', onclick: () => open('pane', p.id) },
					miniPane(p.doc),
					h('span.sst-item-text', {}, h('span.sst-item-title', { text: p.title || 'Untitled pane' }),
						h('span.sst-item-sub', {}, h('span.sst-badge' + (p.status === 'publish' ? '.is-live' : ''), { text: p.status === 'publish' ? 'Ready' : 'Draft' }), ' ', typeLabel(p.doc && p.doc.type))));
				it.addEventListener('dragstart', (e) => { e.dataTransfer.setData('text/scrim-pane', String(p.id)); e.dataTransfer.effectAllowed = 'copy'; document.body.classList.add('sst-dragging-pane'); });
				it.addEventListener('dragend', () => document.body.classList.remove('sst-dragging-pane'));
				libList.append(it);
			});
		}
	}

	function setHead(title, actions) {
		headTitle.textContent = '';
		headActions.textContent = '';
		if (title) headTitle.append(title);
		(actions || []).forEach((a) => a && headActions.append(a));
	}

	function canLeave() { return !(app.editor && app.editor.dirty()) || window.confirm('You have unsaved changes. Leave them?'); }
	/* The address of a view: #stage=ID, #pane=ID, #video=YT (a new, unsaved stage), or none (Home). */
	function hashFor(kind, id, seed) {
		if (kind === 'stage' && !id && seed && seed.video) return 'video=' + vkey(seed.provider, seed.video);
		return kind && kind !== 'home' ? kind + (id ? '=' + id : '') : '';
	}
	/* how: 'push' (default) adds a history entry, 'replace' swaps it, 'pop' came from Back/Forward. */
	function open(kind, id, seed, how) {
		if (!canLeave()) return false;
		if (app.kind === 'home') { const w = main.querySelector('.sst-wall'); app.homeScroll = w ? w.scrollTop : 0; }
		const prev = app.editor && app.editor.ref;
		/* Escape in a pane opened from a stage goes back to that stage (1.17.4). */
		app.from = kind === 'pane' && prev && prev.kind === 'stage' && prev.id ? { kind: 'stage', id: prev.id } : kind === 'pane' && app.from && how === 'pop' ? app.from : null;
		if (app.editor) app.editor.destroy();
		app.kind = kind || 'home';
		homeBtn.hidden = app.kind === 'home';
		if (lib.parentNode !== bodyEl) bodyEl.insertBefore(lib, main); /* back from the stage editor's Library panel */
		main.textContent = '';
		modeLabel.textContent = MODES[kind] || MODES.home;
		/* No library column on Home or in the Stage Editor (1.17.0: there it is a panel). */
		bodyEl.classList.toggle('is-home', kind !== 'pane');
		app.editor = kind === 'pane' ? PaneEditor(id, seed) : kind === 'stage' ? StageEditor(id, seed) : Home();
		if (kind === 'pane' || kind === 'stage') { app.tab = kind + 's'; }
		const hash = hashFor(kind, id, seed), url = location.pathname + location.search + (hash ? '#' + hash : '');
		if (how !== 'pop') {
			if (how === 'replace' || url === location.pathname + location.search + location.hash) history.replaceState(null, '', url);
			else history.pushState(null, '', url);
		}
		app.url = url;
		renderLib();
		if (app.kind === 'home' && app.homeScroll) {
			const y = app.homeScroll;
			requestAnimationFrame(() => { const w = main.querySelector('.sst-wall'); if (w) w.scrollTop = y; });
		}
		return true;
	}
	/* Back / Forward: open what the address names; if unsaved changes keep us here, put the address back. */
	function route(how) {
		const m = /^#(pane|stage)=(\d+)$/.exec(location.hash), v = /^#video=((?:[a-z]+:)?[A-Za-z0-9_-]{3,40})$/.exec(location.hash);
		if (m) return open(m[1], +m[2], null, how);
		if (v) {
			const s = stageFor(v[1]);
			if (s) return open('stage', s.id, null, how);
			const known = (Array.isArray(B.wall) ? B.wall : []).flatMap((x) => x.items || []).find((x) => x.id === v[1]);
			const p = vsplit(v[1]);
			return open('stage', null, { video: p.id, provider: p.provider, title: (known && known.title) || v[1] }, how);
		}
		return open('home', null, null, how);
	}
	window.addEventListener('popstate', () => { if (!route('pop') && app.url) history.pushState(null, '', app.url); });
	window.addEventListener('beforeunload', (e) => { if (app.editor && app.editor.dirty()) { e.preventDefault(); e.returnValue = ''; } });

	/* Keyboard: save, delete, nudge, play. The canvas iframe forwards its keys here. */
	/* Escape closes what is in front, one thing per press (Keith 2026-12-12): a dialog (the browser closes it),
	   the Panels menu, a text field, the selection, a pane opened from a stage (back to the stage), then the
	   editor itself (back to Home, asking first about unsaved changes). On Home it clears the selected card. */
	function escape(e) {
		if (document.querySelector('dialog[open]')) return;
		const menu = document.querySelector('.sst-pmenu:not([hidden])');
		if (menu) { menu.hidden = true; if (menu.previousSibling) menu.previousSibling.setAttribute('aria-expanded', 'false'); return; }
		if (typing(e)) { e.target.blur(); return; }
		const ed = app.editor;
		if (app.kind === 'home') { if (ed && ed.deselect) ed.deselect(); return; }
		if (ed && ed.hasSel && ed.hasSel()) { ed.deselect(); return; }
		if (app.from) open(app.from.kind, app.from.id);
		else open('home');
	}
	function onKey(e) {
		const ed = app.editor;
		if (e.key === 'Escape' && !e.defaultPrevented) { escape(e); return; }
		if (!ed) return;
		if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (ed.save) ed.save(); return; }
		if (typing(e)) return;
		if ((e.key === 'Delete' || e.key === 'Backspace') && ed.removeSel) { e.preventDefault(); ed.removeSel(); }
		else if (e.key.startsWith('Arrow') && ed.nudge) { e.preventDefault(); const d = e.shiftKey ? 2 : 0.5; ed.nudge(e.key === 'ArrowLeft' ? -d : e.key === 'ArrowRight' ? d : 0, e.key === 'ArrowUp' ? -d : e.key === 'ArrowDown' ? d : 0); }
		else if (e.key === ' ' && ed.toggle) { e.preventDefault(); ed.toggle(); }
		else if (ed.zoomKey && !e.metaKey && !e.ctrlKey && !e.altKey && ['+', '=', '-', '0'].includes(e.key)) { e.preventDefault(); ed.zoomKey(e.key); }
		else if (!e.metaKey && !e.ctrlKey && !e.altKey && ed.tool && (e.key === 'v' || e.key === 'p')) ed.tool(e.key === 'v' ? 'select' : 'preview');
	}
	document.addEventListener('keydown', onKey);

	/* ================= dialogs ================= */
	function dialog(title, body, onClose) {
		const d = h('dialog.sst-dialog', {}, h('form', { method: 'dialog' }, h('header', {}, h('h2', { text: title }), h('button.sst-x', { value: 'cancel', 'aria-label': 'Close', text: '×' })), body));
		document.body.append(d);
		d.addEventListener('close', () => { d.remove(); if (onClose) onClose(); });
		d.showModal();
		return d;
	}
	function newPaneDialog() {
		const grid = h('div.sst-typegrid');
		const d = dialog('New pane', h('div', {}, h('p.sst-note', { text: 'Pick what the pane is. A compound pane holds other panes, including saved ones.' }), grid));
		Object.entries(T.types).forEach(([k, t]) => {
			const n = newNode(k, true);
			grid.append(h('button.sst-typecard', { type: 'button', onclick: () => { d.close(); open('pane', null, { title: n.name, doc: n }); } }, miniPane(k === 'group' ? sampleGroup() : sampleOf(n)), h('strong', { text: t.label })));
		});
	}
	function sampleOf(n) {
		const s = clone(n);
		if (s.type === 'text') s.props.text = 'Text';
		if (s.type === 'neon') s.props.text = 'NEON';
		if (s.type === 'image' && !s.props.src) return Object.assign(newNode('shape', true), { props: { shape: 'rect', fill: 'rgba(255,255,255,.06)', stroke: '#7d8a84', strokeWidth: 1, radius: 6 } });
		if (s.type === 'video' && !s.props.id && B.videos[0]) s.props.id = B.videos[0].id;
		if (s.type === 'html') { s.type = 'text'; s.props = { text: '</>', size: 50, align: 'center', color: '#4db748', font: 'mono' }; }
		return s;
	}
	function sampleGroup() {
		const g = newNode('group', true);
		g.children = [{ x: 6, y: 18, w: 40, h: 64, pane: sampleOf(newNode('shape')) }, { x: 52, y: 25, w: 42, h: 50, pane: Object.assign(newNode('text'), { props: Object.assign(defaultsOf(T.types.text.fields), { text: 'Aa', size: 70 }) }) }];
		return g;
	}
	/* New stage: paste a link (or pick a highlight), see the video, then create. */
	/* New stage, or (1.30.4) "+ Add video": the same link box and preview, then the video goes
	   into a hand-picked section of the page (Keith, 2026-12-15: "We should be able to add
	   videos from within Scrim Studio"). o.add = { sections, sec, onAdded(sections, message) }. */
	function newStageDialog(o) {
		const add = o && o.add, addSecs = add ? add.sections : [];
		let addTo = add ? (addSecs.find((x) => x.key === add.sec) || addSecs[0]) : null;
		const firstBox = add ? h('input', { type: 'checkbox' }) : null;
		const firstHint = h('small');
		const secChips = add ? h('div.sst-chips', { role: 'radiogroup', 'aria-label': 'Add it to' }) : null;
		const input = h('input', { type: 'text', placeholder: 'Paste a YouTube or Vimeo link, or a video id', spellcheck: 'false', autocomplete: 'off', 'aria-label': 'YouTube or Vimeo link, or video id' });
		const msg = h('p.sst-vp-msg', { role: 'status', 'aria-live': 'polite' });
		const pv = h('div.sst-vp', { hidden: true });
		const goText = () => (add ? 'Add to ' + addTo.label : 'Create stage');
		const go = h('button.sst-btn.is-primary', { type: 'button', text: goText(), disabled: true, onclick: () => create() });
		const list = h('div.sst-vidlist');
		let cur = null, seq = 0, d = null;
		const say = (t, kind) => { msg.textContent = t || ''; msg.className = 'sst-vp-msg' + (kind ? ' is-' + kind : ''); };
		function reset() { cur = null; pv.hidden = true; pv.textContent = ''; go.disabled = true; go.textContent = goText(); }
		/* Add mode: can this video go into the chosen section? '' = yes, else why not. */
		function addBlock(id, m) {
			const p = (m && m.provider) || vsplit(id).provider;
			if (addTo.key === 'highlights' && p === 'file') return 'Highlighted takes YouTube and Vimeo videos. A Scrim video goes in the Showcase.';
			if (addTo.key === 'showcase' && p === 'vimeo') return 'The Showcase takes YouTube videos and Scrim videos. Add this one to Highlighted instead.';
			if (addTo.items.some((x) => x.id === id)) return 'This video is already in ' + addTo.label + '.';
			return '';
		}
		function setTo(sec) {
			addTo = sec;
			firstBox.checked = sec.key === 'highlights'; /* new highlights lead; a Showcase pick joins the end */
			const heroFirst = sec.items[0] && sec.items[0].flag === 'Hero';
			firstHint.textContent = heroFirst ? 'First place is the hero video at the top of the page.' : '';
			secChips.textContent = '';
			addSecs.forEach((x) => secChips.append(h('button.sst-chip' + (x === sec ? '.is-on' : ''), { type: 'button', role: 'radio', 'aria-checked': x === sec ? 'true' : 'false', onclick: () => { setTo(x); if (cur) show(cur.id, cur.m); } }, x.label, h('span', { text: x.items.length }))));
			go.textContent = goText();
		}
		async function check(raw) {
			const n = ++seq;
			raw = String(raw || '').trim();
			if (!raw) { reset(); say(''); return; }
			const id = parseVideo(raw);
			if (!id) { reset(); say('That is not a YouTube or Vimeo link, a video id or a Scrim video id.', 'err'); return; }
			if (input.value !== id) input.value = id; /* the paste, corrected to its video id */
			if (cur && cur.id === id) return;
			reset();
			say('Looking up the video…');
			const m = await videoMeta(id);
			if (n !== seq) return;
			cur = { id, m };
			show(id, m);
		}
		function show(id, m) {
			const file = m.provider === 'file', pv0 = vsplit(id);
			const player = h('div.sst-vp-player', {}, h('img', { src: m.poster || thumb(id, 'hqdefault'), alt: '' }));
			const len = h('span', { text: m.duration ? fmt(m.duration).replace(/\.\d$/, '') : '' });
			const meta = h('p.sst-vp-meta', {}, m.channel ? h('span', { text: m.channel }) : null, len);
			pv.textContent = '';
			put(pv, player, h('div.sst-vp-info', {},
				h('h3.sst-vp-title', { text: m.title || id }),
				meta,
				m.stage ? h('p.sst-vp-has', { text: 'This video already has a stage. You can open it instead of making a new one.' }) : null,
				m.summary || m.description ? h('p.sst-vp-desc', { text: m.summary || m.description }) : h('p.sst-vp-desc.is-empty', { text: 'No description available.' })));
			pv.hidden = false;
			go.disabled = false;
			go.textContent = add ? goText() : m.stage ? 'Open its stage' : 'Create stage';
			if (add) {
				const why = addBlock(id, m);
				if (why) { go.disabled = true; say(why, 'err'); }
				else if (file && !m.title) { go.disabled = true; say('No Scrim video with that id.', 'err'); }
				else say(m.title || file ? '' : (PROV_NAME[pv0.provider] || 'The host') + ' did not return this video’s details. It may be private or removed; check the preview before you add it.', m.title || file ? '' : 'warn');
				if (file) return;
			} else if (file) { say(m.title ? 'A Scrim video: panes can sit over the picture.' : 'No Scrim video with that id.', m.title ? '' : 'err'); if (!m.title) go.disabled = true; return; }
			if (!add) say(m.title ? '' : (PROV_NAME[pv0.provider] || 'The host') + ' did not return this video’s details. It may be private or removed; check the preview before you go on.', m.title ? '' : 'warn');
			/* Play a muted preview; its player also gives the length when the server could not. */
			if (pv0.provider === 'vimeo' && Scrim.providers && Scrim.providers.vimeo) {
				const mount = h('div');
				player.append(mount);
				const c = Scrim.providers.vimeo.create(mount, pv0.id, { autoplay: true, loop: true, title: m.title || 'Vimeo video' });
				c.on('ready', () => { if (!cur || cur.id !== id) { c.destroy(); return; } player.classList.add('is-live'); });
				c.on('playing', () => { if (!m.duration && c.duration()) len.textContent = fmt(c.duration()).replace(/\.\d$/, ''); });
			} else if (pv0.provider === 'youtube' && Scrim.loadYouTube) {
				Scrim.loadYouTube().then((YT) => {
					if (!cur || cur.id !== id || !player.isConnected) return;
					const mount = h('div');
					player.append(mount);
					new YT.Player(mount, {
						host: 'https://www.youtube-nocookie.com', videoId: id,
						playerVars: { autoplay: 1, mute: 1, playsinline: 1, rel: 0, modestbranding: 1 },
						events: { onReady: (e) => { player.classList.add('is-live'); if (!m.duration) { const d = e.target.getDuration(); if (d) len.textContent = fmt(d).replace(/\.\d$/, ''); } } }
					});
				}).catch(() => { /* thumbnail stays */ });
			}
		}
		function create() {
			if (!cur) return;
			if (add) {
				if (go.disabled) return;
				go.disabled = true;
				say('Adding…');
				const c = cur, first = !!firstBox.checked, to = addTo;
				ability(WA.add, { section: to.key, video: c.id, first }).then((r) => {
					d.close();
					add.onAdded(r && r.sections, '“' + (c.m.title || c.id) + '” added to ' + to.label + (first ? ', first.' : ', last.'), c.id, to.key);
				}, (err) => { go.disabled = false; say('Not added: ' + err.message, 'err'); });
				return;
			}
			d.close();
			if (cur.m.stage) { open('stage', cur.m.stage); return; }
			const v = vsplit(cur.id);
			open('stage', null, { video: v.id, provider: cur.m.provider || v.provider, title: cur.m.title || cur.id });
		}
		/* Every video on the page, top down, each marked with whether it has a scrim (1.14.0). */
		const pick = (v) => { input.value = v.id; check(v.id); };
		const vidRow = (v, pos) => {
			const sc = scrimState(v.id);
			return h('button.sst-vid' + (sc ? '.has-scrim' : ''), { type: 'button', onclick: () => pick(v) },
				h('img', { src: posterOf(v), alt: '', loading: 'lazy' }),
				h('span', {}, h('strong', { text: v.title || v.id }),
					h('small', {}, pos ? h('b.sst-vid-pos', { text: '#' + pos }) : null, v.flag ? h('span.sst-wc-flag', { text: v.flag }) : null, v.pinned ? h('span.sst-wc-flag', { text: 'Pinned' }) : null, v.channel || v.note || ''),
					h('span.sst-scrimtag' + (sc ? '.is-' + sc : ''), { text: sc === 'live' ? 'Scrim · live' : sc === 'draft' ? 'Scrim · draft' : 'No scrim yet' })));
		};
		if (add) {
			setTo(addTo);
			wire(dialog('Add a video', h('div', {},
				h('p.sst-note', { text: 'Paste a link. The video goes on the page as soon as you add it; open it afterwards to give it a scrim.' }),
				h('div.sst-addto', {}, h('span', { text: 'Add it to' }), secChips),
				h('div.sst-row', {}, input, go), msg, pv,
				h('label.sst-addfirst', {}, firstBox, h('span', {}, 'Put it first', firstHint)))));
			return;
		}
		if (wall.sections.length) {
			wall.sections.forEach((sec) => {
				if (!sec.items.length) return;
				list.append(h('h3.sst-vid-h', {}, sec.label, h('span', { text: sec.items.length + (sec.key === 'archive' ? '' : ' on the page') })));
				sec.items.forEach((v, i) => list.append(vidRow(v, sec.key === 'archive' ? 0 : i + 1)));
			});
		} else B.videos.forEach((v) => list.append(vidRow(v, 0)));
		wire(dialog('New stage', h('div', {}, h('p.sst-note', { text: 'A stage holds the overlays for one video. Paste a link, or pick a video from the page below; any video can have a scrim.' }),
			h('div.sst-row', {}, input, go), msg, pv,
			wall.sections.length || B.videos.length ? h('h3', { text: 'Videos on the page, top down' }) : null, list)));
		function wire(dd) {
			d = dd;
			const later = debounce(() => check(input.value), 350);
			input.addEventListener('paste', () => setTimeout(() => check(input.value), 120));
			input.addEventListener('input', later);
			input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); if (cur && parseVideo(input.value) === cur.id) create(); else check(input.value); } });
			input.focus();
		}
	}

	/* ================= home: the page as a wall (1.14.0) =================
	   Keith, 2026-12-11: "the main Scrim Studio admin screen should be the preview of the
	   page itself, each video being clickable and editable." Every video on the page in page
	   order; ones with a scrim are lit up and play a live preview of their panes. Highlighted
	   and Recently watched can be dragged into order and pinned. */
	const wall = { sections: Array.isArray(B.wall) ? B.wall : [], filter: localStorage.getItem('sst-wall-filter') || 'all', open: {} };
	const WA = B.wallActions || {};
	function stageFor(vid) {
		let best = null;
		for (const s of store.stages.values()) {
			const v = s.doc && s.doc.video;
			if (v && vkey(v.provider, v.id) === vid && (!best || (s.status === 'publish' && best.status !== 'publish'))) best = s;
		}
		return best;
	}
	function scrimState(vid) { const s = stageFor(vid); return !s ? '' : s.status === 'publish' ? 'live' : 'draft'; }
	function openVideo(v) { const s = stageFor(v.id); if (s) open('stage', s.id); else { const p = vsplit(v.id); open('stage', null, { video: p.id, provider: p.provider, title: v.title || v.id }); } }
	/* A stage document with its saved panes inlined, ready for Scrim.stage. */
	function prepareStage(doc) {
		return { scrim: 1, video: doc.video, info: doc.info, cues: (doc.cues || []).map((c) => Object.assign({}, c, { pane: typeof c.pane === 'number' ? (store.panes.get(c.pane) ? Object.assign(resolve(store.panes.get(c.pane).doc, new Set([c.pane])), { ref: c.pane }) : placeholder('Missing pane')) : resolve(c.pane, new Set()) })) };
	}

	/* Live preview on a card: the real stage, rendered at 960x540 and scaled to the card, on
	   a clock that plays the first seconds of each cue in turn. Mounted only while on screen. */
	const PREV_W = 960;
	function cardPreview(media, s) {
		const cues = ((s.doc && s.doc.cues) || []).slice().sort((a, b) => (a.at || 0) - (b.at || 0));
		if (!cues.length) return null;
		const segs = cues.map((c) => ({ from: (c.at || 0) + 0.05, len: Math.min(c.dur > 0 ? c.dur : 4, 3.2) }));
		const total = segs.reduce((n, g) => n + g.len, 0);
		const box = h('div.sst-wc-stage', { 'data-scrim-stage': '' });
		const scaler = h('div.sst-wc-scale', {}, box);
		media.append(scaler);
		const fit = () => { scaler.style.transform = 'scale(' + (media.clientWidth / PREV_W) + ')'; };
		fit();
		const t0 = performance.now();
		const clock = () => {
			let t = ((performance.now() - t0) / 1000) % total;
			for (const g of segs) { if (t < g.len) return g.from + t; t -= g.len; }
			return segs[0].from;
		};
		let entry = null;
		try { entry = Scrim.stage(scaler, prepareStage(s.doc), { edit: true, clock, layout: () => 'desktop' }); } catch (e) { /* a broken stage just shows the thumbnail */ }
		return { fit, destroy() { if (entry) entry.destroy(); scaler.remove(); } };
	}

	function Home() {
		modeLabel.textContent = MODES.home;
		/* A click selects a card; the pencil (on hover or when selected), a double-click or Enter opens it (1.17.4). */
		const pick = (li) => { main.querySelectorAll('.sst-wc.is-selected').forEach((x) => { if (x !== li) x.classList.remove('is-selected'); }); li.classList.add('is-selected'); };
		const editBtn = (label, name, go) => h('button.sst-wc-edit', { type: 'button', title: label, 'aria-label': label + ': ' + name,
			onclick: (e) => { e.stopPropagation(); go(); }, ondblclick: (e) => e.stopPropagation() },
			h('span', { html: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4l10.5-10.5a2.1 2.1 0 0 0-3-3L5 17v3zM14.5 7.5l3 3"/></svg>' }));
		const chips = h('div.sst-chips', { role: 'group', 'aria-label': 'Show' });
		setHead(h('span', { text: 'The page · ' + (B.site.name || 'this site') }), [
			WA.add && wall.sections.some((x) => x.add) ? h('button.sst-btn', { type: 'button', text: '+ Add video', onclick: () => addVideo() }) : null,
			h('button.sst-btn', { type: 'button', text: '+ New stage', onclick: () => newStageDialog() }),
			h('button.sst-btn', { type: 'button', text: '+ New pane', onclick: () => newPaneDialog() })]);
		const body = h('div.sst-wall-body');
		const stats = h('p.sst-note');
		const scroller = h('div.sst-wall', {},
			h('div.sst-wall-top', {},
				h('div', {}, h('h1', { text: 'The page' }), h('p.sst-lead', { text: 'Every video on the page, top down, as visitors see it. Lit-up cards have a scrim; double-click a video, or its pencil, to open its stage (Esc comes back here). Drag Highlighted and Recently watched into order; a pin keeps a video at the top.' })),
				chips),
			stats, body);
		main.append(scroller);
		const live = new Map(); /* media element -> preview */
		const io = 'IntersectionObserver' in window ? new IntersectionObserver((ents) => ents.forEach((en) => {
			const m = en.target;
			if (en.isIntersecting && !live.has(m) && m._stage) { const p = cardPreview(m, m._stage); if (p) live.set(m, p); }
			else if (!en.isIntersecting && live.has(m)) { live.get(m).destroy(); live.delete(m); }
		}), { root: scroller, rootMargin: '200px 0px' }) : null;
		const ro = 'ResizeObserver' in window ? new ResizeObserver(() => live.forEach((p) => p.fit())) : null;
		if (ro) ro.observe(scroller);
		let busy = false;

		function addVideo(key) {
			newStageDialog({ add: { sections: wall.sections.filter((x) => x.add), sec: key, onAdded: (secs, ok, id, to) => {
				if (Array.isArray(secs)) wall.sections = secs;
				/* Keith, 2026-12-15: an added video "doesn't show up". The saved Unscrimmed filter hid
				   it (it already had a stage). Show All when the filter would hide the new card. */
				const sec = wall.sections.find((x) => x.key === to), v = sec && sec.items.find((x) => x.id === id);
				if (v && !matches(v)) { wall.filter = 'all'; localStorage.setItem('sst-wall-filter', 'all'); ok += ' Showing All, so you can see it.'; }
				toast(ok);
				render();
				requestAnimationFrame(() => {
					const li = [...scroller.querySelectorAll('[data-sec="' + to + '"] .sst-wc')].find((x) => x.dataset.id === id);
					if (!li) return;
					li.scrollIntoView({ block: 'center', behavior: 'smooth' });
					li.classList.add('is-new');
					setTimeout(() => li.classList.remove('is-new'), 2400);
				});
			} } });
		}
		function clearPreviews() { live.forEach((p) => p.destroy()); live.clear(); if (io) io.disconnect(); }
		function matches(v) { const sc = scrimState(v.id); return wall.filter === 'all' || (wall.filter === 'scrim' ? !!sc : !sc); }
		function renderChips() {
			const ids = new Map();
			wall.sections.forEach((sec) => sec.items.forEach((v) => ids.set(v.id, v)));
			const all = [...ids.values()], withS = all.filter((v) => scrimState(v.id)).length;
			chips.textContent = '';
			[['all', 'All', all.length], ['scrim', 'Scrimmed', withS], ['none', 'Unscrimmed', all.length - withS]].forEach(([k, label, n]) => {
				chips.append(h('button.sst-chip' + (wall.filter === k ? '.is-on' : ''), { type: 'button', 'aria-pressed': wall.filter === k ? 'true' : 'false', onclick: () => { wall.filter = k; localStorage.setItem('sst-wall-filter', k); render(); } }, label, h('span', { text: n })));
			});
			const liveN = all.filter((v) => scrimState(v.id) === 'live').length;
			stats.textContent = all.length + ' videos on the page · ' + withS + ' with a scrim (' + liveN + ' live) · ' + store.panes.size + ' panes. Visitors see a scrim on the hero and in the video player.';
		}
		async function act(name, input, ok) {
			if (!name || busy) return;
			busy = true;
			scroller.classList.add('is-busy');
			try {
				const r = await ability(name, input);
				if (r && Array.isArray(r.sections)) wall.sections = r.sections;
				toast(ok);
			} catch (err) { toast('Not saved: ' + err.message, 'err'); }
			busy = false;
			scroller.classList.remove('is-busy');
			render();
		}
		function card(sec, v, i) {
			const sc = scrimState(v.id), s = stageFor(v.id);
			/* Drag works under any filter (1.30.3, Keith 2026-12-15: the drop separator "is no longer
			   working"; a saved Scrim/Unscrimmed filter had silently turned dragging off). A card lands
			   next to the visible card it is dropped beside; hidden cards keep their places. */
			const canDrag = !!sec.order;
			const media = h('div.sst-wc-media', {}, h('img', { src: posterOf(v), alt: '', loading: 'lazy' }));
			const rm = sec.remove && WA.remove ? h('button.sst-wc-pin.sst-wc-rm', {
				type: 'button', title: 'Take it out of the ' + sec.label + ' (the video itself is kept)', 'aria-label': 'Remove ' + (v.title || v.id) + ' from the ' + sec.label,
				onclick: (e) => { e.stopPropagation(); if (window.confirm('Take “' + (v.title || v.id) + '” out of the ' + sec.label + '? The video and its stage are kept.')) act(WA.remove, { id: v.id }, 'Removed.'); }
			}, h('span', { html: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" fill="none" stroke-linecap="round"/></svg>' })) : null;
			const pin = sec.pin ? h('button.sst-wc-pin' + (v.pinned ? '.is-on' : ''), {
				type: 'button', 'aria-pressed': v.pinned ? 'true' : 'false',
				title: v.pinned ? 'Unpin' : sec.key === 'watched' ? 'Pin: keep it at the top when the viewing history updates' : 'Pin: keep it up front',
				'aria-label': (v.pinned ? 'Unpin ' : 'Pin ') + (v.title || v.id),
				onclick: (e) => { e.stopPropagation(); act(WA.pin, { section: sec.key, video: v.id, pinned: !v.pinned }, v.pinned ? 'Unpinned.' : 'Pinned.'); }
			}, h('span', { html: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 3l6 6-3 1-4 4 1 5-2 2-4-4-5 5-1-1 5-5-4-4 2-2 5 1 4-4z"/></svg>' })) : null;
			put(media,
				h('span.sst-wc-badge' + (sc ? '.is-' + sc : ''), { text: sc === 'live' ? 'Scrim · live' : sc === 'draft' ? 'Scrim · draft' : 'No scrim' }),
				sec.order || sec.key !== 'archive' ? h('span.sst-wc-pos', { text: String(i + 1) }) : null,
				h('span.sst-wc-tools', {}, editBtn(s ? 'Open its stage' : 'Make a scrim for this video', (v.title || v.id), () => openVideo(v)), pin, rm));
			if (s) media._stage = s;
			const li = h('li.sst-wc' + (sc ? '.has-scrim.is-' + sc : '') + (v.pinned ? '.is-pinned' : '') + (matches(v) ? '' : '.is-filtered'), {
				tabindex: '0', role: 'button', draggable: canDrag ? 'true' : null, 'data-id': v.id,
				'aria-label': (v.title || v.id) + (sc ? ', has a scrim (' + sc + ')' : ', no scrim') + '. Enter or double-click opens its stage.',
				title: (s ? 'Double-click, or the pencil, to open its stage' : 'Double-click, or the pencil, to make a scrim for this video'),
				onclick: (e) => pick(e.currentTarget),
				ondblclick: () => openVideo(v),
				onkeydown: (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openVideo(v); } }
			}, media,
			h('div.sst-wc-text', {},
				h('strong', { text: v.title || v.id }),
				h('small', {}, v.flag ? h('span.sst-wc-flag', { text: v.flag }) : null, v.channel || ''),
				v.note ? h('em', { text: v.note }) : null));
			if (io && s) io.observe(media);
			if (canDrag) {
				li.addEventListener('dragstart', (e) => { drag = { li, sec, v, to: null, ok: false }; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', v.id); requestAnimationFrame(() => { li.classList.add('is-dragging'); li.parentNode.classList.add('is-sorting'); }); });
				li.addEventListener('dragend', () => {
					li.classList.remove('is-dragging'); li.parentNode.classList.remove('is-sorting'); sepHide();
					/* The card moves only when it is dropped on its grid, to where the separator showed. */
					if (drag && drag.ok && drag.to) drag.li.parentNode.insertBefore(drag.li, drag.to.after ? drag.to.ref.nextSibling : drag.to.ref);
					if (drag && !drag.ok) drag = null;
					dropped();
				});
			}
			return li;
		}
		let drag = null;
		function dropped() {
			const d = drag;
			drag = null;
			if (!d) return;
			const grid = d.li.parentNode;
			const ids = [...grid.children].map((c) => c.getAttribute('data-id'));
			const before = d.sec.items.map((x) => x.id);
			if (ids.join() === before.join()) return;
			if (d.sec.key === 'watched' || d.sec.pinsOnly) {
				/* Only pinned videos keep a place; the dragged one is pinned if it lands among them. */
				const pinned = new Set(d.sec.items.filter((x) => x.pinned).map((x) => x.id));
				const at = ids.indexOf(d.v.id);
				const nowPinned = ids.slice(0, at).every((id) => pinned.has(id));
				if (nowPinned) pinned.add(d.v.id); else pinned.delete(d.v.id);
				if (!nowPinned && !d.v.pinned) { toast('Pin a video to give it a place: the rest follow the viewing history.'); render(); return; }
				act(WA.order, { section: d.sec.key, videos: ids.filter((id) => pinned.has(id)) }, nowPinned ? 'Order saved. Pinned videos stay at the top.' : 'Unpinned.');
			} else act(WA.order, { section: d.sec.key, videos: ids }, d.sec.key === 'highlights' && ids[0] !== before[0] ? 'Order saved. The new first video is the hero.' : 'Order saved.');
		}
		/* The drop separator: a glowing bar in the gap where the dragged card will land. */
		const sep = h('div.sst-wsep', { 'aria-hidden': 'true', hidden: true }, h('span', { text: 'Drops here' }));
		function sepHide() { sep.hidden = true; if (sep.parentNode) sep.remove(); }
		/* The card nearest the pointer (its row first), and which side of it. */
		function dropSpot(grid, x, y) {
			let best = null;
			[...grid.children].forEach((c) => {
				if (!c.classList.contains('sst-wc') || c.classList.contains('is-filtered')) return;
				const r = c.getBoundingClientRect();
				const dy = y < r.top ? r.top - y : y > r.bottom ? y - r.bottom : 0;
				const dx = x < r.left ? r.left - x : x > r.right ? x - r.right : 0;
				const d = dy * 4 + dx;
				if (!best || d < best.d) best = { d, ref: c, r, after: x > r.left + r.width / 2 };
			});
			return best;
		}
		function onOver(e) {
			if (!drag || drag.li.parentNode !== e.currentTarget) return;
			e.preventDefault();
			e.dataTransfer.dropEffect = 'move';
			const grid = e.currentTarget, spot = dropSpot(grid, e.clientX, e.clientY);
			if (!spot) return;
			/* Next to the dragged card itself the order would not change: no separator. */
			/* Neighbors among the cards on show (a filter hides some). */
			const shownSib = (el, dir) => { let n = el && el[dir]; while (n && (!n.classList.contains('sst-wc') || n.classList.contains('is-filtered'))) n = n[dir]; return n; };
			const prev = spot.after ? spot.ref : shownSib(spot.ref, 'previousElementSibling'), next = spot.after ? shownSib(spot.ref, 'nextElementSibling') : spot.ref;
			if (spot.ref === drag.li || prev === drag.li || next === drag.li) { drag.to = null; sepHide(); return; }
			drag.to = { ref: spot.ref, after: spot.after };
			const gap = parseFloat(getComputedStyle(grid).columnGap) || 16, g = grid.getBoundingClientRect();
			const x = (spot.after ? spot.r.right + gap / 2 : spot.r.left - gap / 2) - g.left;
			if (sep.parentNode !== grid) grid.append(sep);
			sep.hidden = false;
			sep.style.cssText = 'left:' + (x - 3) + 'px;top:' + (spot.r.top - g.top) + 'px;height:' + spot.r.height + 'px';
		}
		function render() {
			clearPreviews();
			renderChips();
			body.textContent = '';
			if (!wall.sections.length) { body.append(h('p.sst-empty', { text: 'This site does not list its videos. Use New stage to pick one by link.' })); return; }
			wall.sections.forEach((sec) => {
				const shown = sec.items.filter(matches);
				const grid = h('ol.sst-wgrid' + (sec.order ? '.is-sortable' : ''), { 'aria-label': sec.label, 'data-sec': sec.key });
				sec.items.forEach((v, i) => grid.append(card(sec, v, i)));
				grid.addEventListener('dragover', onOver);
				grid.addEventListener('drop', (e) => { e.preventDefault(); if (drag && drag.li.parentNode === grid) drag.ok = true; });
				grid.addEventListener('dragleave', (e) => { if (drag && !grid.contains(e.relatedTarget)) { drag.to = null; sepHide(); } });
				const pins = sec.pin ? sec.items.filter((v) => v.pinned).length : 0;
				const head = h('header.sst-ws-head', {},
					h('h2', {}, sec.label, h('span.sst-count', { text: wall.filter === 'all' ? sec.items.length : shown.length + ' of ' + sec.items.length })),
					h('p', { text: (sec.sub || '') + (pins ? ' ' + pins + ' pinned.' : '') }),
					wall.filter !== 'all' && shown.length < sec.items.length ? h('div.sst-ws-hidden', {},
						h('span', { text: (sec.items.length - shown.length) + ' hidden by the ' + (wall.filter === 'scrim' ? 'Scrimmed' : 'Unscrimmed') + ' filter.' }),
						h('button.sst-linkbtn', { type: 'button', text: 'Show all', onclick: () => { wall.filter = 'all'; localStorage.setItem('sst-wall-filter', 'all'); render(); } })) : null,
					sec.add && WA.add ? h('div.sst-row', {}, h('button.sst-btn', { type: 'button', text: '+ Add to ' + sec.label, title: sec.add, onclick: () => addVideo(sec.key) })) : null);
				if (sec.collapsed) {
					const det = h('details.sst-ws', { open: wall.open[sec.key] ? true : null }, h('summary', {}, head), grid);
					det.addEventListener('toggle', () => { wall.open[sec.key] = det.open; });
					body.append(det);
				} else body.append(h('section.sst-ws' + (sec.order ? '.is-editable' : '') + (shown.length ? '' : '.is-none'), {}, head, sec.items.length ? grid : h('p.sst-empty', { text: 'Nothing here right now.' })));
			});
			body.append(panesSection());
		}
		/* The panes, under the videos: open one in the Pane Designer, make one, or bring
		   back deleted starter panes. */
		function panesSection() {
			const items = [...store.panes.values()];
			const grid = h('ol.sst-wgrid.is-panes', { 'aria-label': 'Panes' }, items.map((p) => h('li.sst-wc.is-pane', {
				tabindex: '0', role: 'button', 'aria-label': (p.title || 'Untitled pane') + '. Enter or double-click opens it in the Pane Designer.', title: 'Double-click, or the pencil, to open it in the Pane Designer',
				onclick: (e) => pick(e.currentTarget),
				ondblclick: () => open('pane', p.id),
				onkeydown: (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open('pane', p.id); } }
			}, h('div.sst-wc-media.is-pane', {}, miniPane(p.doc), h('span.sst-wc-badge' + (p.status === 'publish' ? '.is-live' : '.is-draft'), { text: p.status === 'publish' ? 'Ready' : 'Draft' }),
				h('span.sst-wc-tools', {}, editBtn('Open in the Pane Designer', p.title || 'Untitled pane', () => open('pane', p.id)))),
			h('div.sst-wc-text', {}, h('strong', { text: p.title || 'Untitled pane' }), h('small', { text: typeLabel(p.doc && p.doc.type) + ((usersOf(p.id) || []).length ? ' · used in ' + usersOf(p.id).length : '') })))));
			const restore = B.starterMissing ? h('button.sst-btn.is-ghost', { type: 'button', text: 'Restore starter panes (' + B.starterMissing + ')', title: 'Bring back the ready-made panes that were deleted. Your own panes are not changed.', onclick: async (e) => {
				e.target.disabled = true;
				try { const r = await ability('scrim/install-starter', { restore: true }); toast('Added ' + r.created.length + ' starter panes.'); setTimeout(() => location.reload(), 700); }
				catch (err) { toast('Not added: ' + err.message, 'err'); e.target.disabled = false; }
			} }) : null;
			return h('section.sst-ws.sst-ws-panes', {},
				h('header.sst-ws-head', {},
					h('h2', {}, 'Panes', h('span.sst-count', { text: items.length })),
					h('p', { text: 'The overlays you place on videos. Open one to edit it; in a stage, drag one from the list onto the video.' }),
					h('div.sst-row', {}, h('button.sst-btn', { type: 'button', text: '+ New pane', onclick: () => newPaneDialog() }), restore)),
				items.length ? grid : h('p.sst-empty', { text: 'No panes yet.' }));
		}
		render();
		/* Pick up stages saved since the page loaded, and order changes made elsewhere. */
		if (WA.list) ability(WA.list).then((r) => { if (r && Array.isArray(r.sections) && main.contains(scroller)) { wall.sections = r.sections; render(); } }).catch(() => {});
		return { ref: null, dirty: () => false, deselect: () => main.querySelectorAll('.sst-wc.is-selected').forEach((x) => x.classList.remove('is-selected')), destroy() { clearPreviews(); if (ro) ro.disconnect(); } };
	}

	/* ================= common editor header ================= */
	function headFor(st, kind, onSave, extra) {
		const title = h('input.sst-title', { type: 'text', value: st.title, 'aria-label': (kind === 'pane' ? 'Pane' : 'Stage') + ' name', oninput: (e) => { st.title = e.target.value; st.markDirty(); } });
		const status = h('select.sst-status', { 'aria-label': 'Status', onchange: (e) => { st.status = e.target.value; st.markDirty(); } },
			h('option', { value: 'publish', selected: st.status === 'publish' ? true : null, text: kind === 'stage' ? 'Live on the site' : 'Ready to use' }),
			h('option', { value: 'draft', selected: st.status === 'draft' ? true : null, text: kind === 'stage' ? 'Draft (not shown)' : 'Draft (not shown on the site)' }));
		const save = h('button.sst-btn.is-primary.sst-save', { type: 'button', text: 'Save', onclick: onSave });
		st.saveBtn = save;
		setHead(h('div.sst-titlebox', {}, h('span.sst-kind', { text: kind === 'pane' ? 'Pane' : 'Stage' }), title), [status, ...(extra || []), save]);
	}
	function dirtyState(st) {
		st.isDirty = false;
		st.markDirty = () => { st.isDirty = true; st.untouched = false; if (st.saveBtn) { st.saveBtn.textContent = 'Save'; st.saveBtn.classList.add('is-dirty'); } };
		st.markClean = () => { st.isDirty = false; if (st.saveBtn) { st.saveBtn.textContent = 'Saved'; st.saveBtn.classList.remove('is-dirty'); } };
	}

	/* ================= Pane Designer ================= */
	function PaneEditor(id, seed) {
		const rec = id ? store.panes.get(id) : null;
		if (id && !rec) { toast('That pane no longer exists.', 'err'); return Home(); }
		const st = { id: rec ? rec.id : null, title: rec ? rec.title : (seed && seed.title) || 'New pane', status: rec ? rec.status : 'publish', doc: clone(rec ? rec.doc : seed.doc), sel: [], t: 0, playing: false, kf: -1, zoom: +(localStorage.getItem('sst-pane-zoom') || 40) };
		dirtyState(st);

		const nodeAt = (p) => { let n = st.doc; for (const i of p) { const c = n && n.children && n.children[i]; if (!c || c.ref) return null; n = c.pane; } return n; };
		const childAt = (p) => (p.length ? (nodeAt(p.slice(0, -1)) || {}).children[p[p.length - 1]] : null);
		const same = (a, b) => a.length === b.length && a.every((x, i) => x === b[i]);

		const layers = h('div.sst-layers');
		const backdrop = h('div.sst-backdrop');
		const frame = h('div.sst-pe-frame.is-editing');
		const overlay = h('div.sst-pe-ov');
		const canvas = h('div.sst-pe-canvas', {}, backdrop, frame, overlay);
		const zoomSel = h('select', { 'aria-label': 'Preview size', onchange: (e) => { st.zoom = +e.target.value; localStorage.setItem('sst-pane-zoom', st.zoom); layout(); } },
			[20, 30, 40, 60, 80, 100].map((z) => h('option', { value: z, selected: z === st.zoom ? true : null, text: z + '% of the video width' })));
		const inspector = h('div.sst-insp');
		const kfForm = h('div.sst-kf');
		const playBtn = h('button.sst-btn.is-ghost.sst-play', { type: 'button', 'aria-label': 'Play', text: '▶', onclick: () => toggle() });
		const timeOut = h('span.sst-time', { text: fmt(0) });
		const tl = Timeline({
			pps: 80,
			tools: [playBtn, timeOut, h('button.sst-btn.is-ghost', { type: 'button', text: '+ Keyframe', onclick: () => addKey() })],
			empty: 'Nothing in this pane yet.',
			duration: () => st.doc.length || 4,
			time: () => st.t,
			playing: () => st.playing,
			/* The pane is a clip with its own timeline (1.21.0, Keith 2026-12-13: "Each pane should be its own
			   self-contained clip which can contain any number of objects, with its own timeline"): a row for
			   every part, with its keyframes under it. Select a row to select the part; drag a keyframe to retime it. */
			rows: () => {
				const out = [];
				const walk = (n, p, depth, label) => {
					if (!n) return;
					out.push({ id: 'n' + p.join('.'), label: '\u00a0\u00a0\u00a0'.repeat(depth) + label, start: 0, end: null, sel: same(p, st.sel) && st.kf < 0, locked: true });
					(n.anim || []).forEach((k, i) => out.push({ id: 'k' + p.join('.') + ':' + i, label: '\u00a0\u00a0\u00a0'.repeat(depth) + '↳ ' + k.prop + ' ' + k.from + ' → ' + k.to, start: k.t, end: k.t + k.d, sel: same(p, st.sel) && i === st.kf }));
					(n.children || []).forEach((c, i) => { if (c.ref) out.push({ id: 'n' + p.concat(i).join('.'), label: '\u00a0\u00a0\u00a0'.repeat(depth + 1) + '↗ ' + paneTitle(c.ref), start: 0, end: null, sel: same(p.concat(i), st.sel), locked: true }); else walk(c.pane, p.concat(i), depth + 1, layerName(c)); });
				};
				walk(st.doc, [], 0, st.title || 'Pane');
				return out;
			},
			onSelect: (id) => {
				const m = /^([nk])([\d.]*)(?::(\d+))?$/.exec(String(id));
				if (!m) return;
				const p = m[2] ? m[2].split('.').map(Number) : [];
				st.sel = p; st.kf = m[1] === 'k' ? +m[3] : -1;
				renderLayers(); drawOverlay(); renderInspector(); renderKf(); tl.render();
			},
			onChange: (id, s, e, done) => {
				const m = /^k([\d.]*):(\d+)$/.exec(String(id));
				const n = m && nodeAt(m[1] ? m[1].split('.').map(Number) : []);
				if (!n || !n.anim) return;
				const k = n.anim[+m[2]];
				if (!done) { k.t = s; k.d = r2(Math.max(0, e - s)); n._by = null; applyTime(); renderKf(); }
				else { st.markDirty(); refresh(); }
			},
			onSeek: (t, scrubbing) => { if (t == null) return; st.t = t; st.playing = false; playBtn.textContent = '▶'; applyTime(); tl.tick(); timeOut.textContent = fmt(t); }
		});
		const body = h('div.sst-pe', {},
			h('div.sst-col.sst-col-layers', {}, h('h3.sst-colh', { text: 'Layers' }), layers),
			h('div.sst-col.sst-col-canvas', {}, h('div.sst-canvas-tools', {}, h('span.sst-note', { text: 'Preview at' }), zoomSel), canvas),
			h('div.sst-col.sst-col-insp', {}, inspector),
			h('div.sst-pe-tl', {}, tl.el, kfForm));
		main.append(body);
		if (B.videos[0]) backdrop.style.backgroundImage = 'url(' + thumb(B.videos[0].id, 'hqdefault') + ')';

		const actions = [];
		if (app.from) { const back = app.from; actions.push(h('button.sst-btn.is-ghost', { type: 'button', text: '‹ Back to the stage', title: 'Back to the stage you opened this pane from (Escape)', onclick: () => open(back.kind, back.id) })); }
		if (st.id) actions.push(h('button.sst-btn.is-ghost', { type: 'button', text: 'Duplicate', onclick: () => open('pane', null, { title: 'Copy of ' + st.title, doc: clone(st.doc) }) }));
		if (st.id) actions.push(h('button.sst-btn.is-ghost.is-danger', { type: 'button', text: 'Delete', onclick: () => del() }));
		headFor(st, 'pane', () => save(), actions);
		if (!st.id) st.markDirty(); else st.markClean();

		let view = null;
		function refresh() {
			frame.textContent = '';
			const ctx = { still: false, nodes: [] };
			const res = resolve(st.doc, new Set(st.id ? [st.id] : []));
			const el = Scrim.renderPane(res, ctx);
			frame.append(el);
			view = { res, ctx, el };
			frame.setAttribute('data-name', 'Editing: ' + (st.title || 'Pane'));
			/* A part with nothing to show yet says what it needs, instead of an empty outline (1.21.0). */
			ctx.nodes.forEach((n) => {
				const pr = n.props || {};
				const need = n.type === 'video' && !pr.id ? 'Video: paste a YouTube link on the right' : n.type === 'image' && !pr.src ? 'Image: choose one on the right' : (n.type === 'text' || n.type === 'neon') && !String(pr.text || '').trim() ? 'Text: type it on the right' : n.type === 'html' && !String(pr.html || '').trim() ? 'HTML: add it on the right' : '';
				if (need && n._el) n._el.append(h('div.sst-pe-need', { text: need }));
			});
			requestAnimationFrame(() => { ctx.nodes.forEach((n) => n._fit && n._fit()); drawOverlay(); });
			applyTime();
			renderLayers();
			tl.render();
		}
		const refreshSoon = debounce(refresh, 120);
		function elAt(p) { let n = view && view.res; for (const i of p) { if (!n || !n.children || !n.children[i]) return null; n = n.children[i].pane; } return n && n._el; }
		function layout() {
			const r = canvas.getBoundingClientRect();
			let bw = r.width - 32, bh = bw * 9 / 16;
			if (bh > r.height - 32) { bh = r.height - 32; bw = bh * 16 / 9; }
			Object.assign(backdrop.style, { width: bw + 'px', height: bh + 'px' });
			frame.style.width = bw * st.zoom / 100 + 'px';
			requestAnimationFrame(drawOverlay);
		}
		const ro = new ResizeObserver(layout);
		ro.observe(canvas);

		/* Selection boxes for the children of the group being edited. */
		function drawOverlay() {
			overlay.textContent = '';
			if (!view) return;
			const c = canvas.getBoundingClientRect();
			const selNode = nodeAt(st.sel);
			const ctxPath = selNode && selNode.type === 'group' ? st.sel : st.sel.length ? st.sel.slice(0, -1) : null;
			const g = ctxPath ? nodeAt(ctxPath) : null;
			const rootEl = view.el.getBoundingClientRect();
			overlay.append(h('div.sst-box.is-root' + (st.sel.length === 0 ? '.is-sel' : ''), { style: box(rootEl, c) }));
			if (!g) return;
			(g.children || []).forEach((ch, i) => {
				const p = ctxPath.concat(i);
				const e = elAt(p);
				if (!e) return;
				const slot = e.parentElement;
				const sel = same(p, st.sel);
				const b = h('div.sst-box' + (sel ? '.is-sel' : ''), { style: box(slot.getBoundingClientRect(), c), title: layerName(ch) }, sel ? h('span.sst-box-knob', { 'aria-hidden': 'true' }) : null);
				b.addEventListener('pointerdown', (ev) => startDrag(ev, p, slot, ev.target.classList.contains('sst-box-knob')));
				overlay.append(b);
			});
		}
		function box(r, c) { return { left: r.left - c.left + 'px', top: r.top - c.top + 'px', width: r.width + 'px', height: r.height + 'px' }; }
		function startDrag(ev, p, slot, resize) {
			ev.preventDefault();
			ev.stopPropagation();
			const boxEl = ev.currentTarget;
			if (!same(p, st.sel)) { st.sel = p; st.kf = -1; renderLayers(); renderInspector(); renderKf(); tl.render(); boxEl.classList.add('is-sel'); }
			const ch = childAt(p);
			if (!ch) { drawOverlay(); return; }
			const par = slot.parentElement.getBoundingClientRect(), cr = canvas.getBoundingClientRect();
			const s = { x: ev.clientX, y: ev.clientY, cx: ch.x, cy: ch.y, cw: ch.w, chh: ch.h, moved: false };
			const move = (e) => {
				const dx = (e.clientX - s.x) / par.width * 100, dy = (e.clientY - s.y) / par.height * 100;
				if (Math.abs(e.clientX - s.x) + Math.abs(e.clientY - s.y) > 2) s.moved = true;
				if (!s.moved) return;
				if (resize) {
					ch.w = r1(clamp(s.cw + dx, 1, 200));
					ch.h = r1(e.shiftKey ? clamp(s.chh * ch.w / s.cw, 1, 200) : clamp(s.chh + dy, 1, 200));
				} else {
					ch.x = r1(clamp(s.cx + dx, -100, 200));
					ch.y = r1(clamp(s.cy + dy, -100, 200));
				}
				Object.assign(slot.style, { left: ch.x + '%', top: ch.y + '%', width: ch.w + '%', height: ch.h + '%' });
				Object.assign(boxEl.style, box(slot.getBoundingClientRect(), cr));
			};
			const up = () => {
				window.removeEventListener('pointermove', move);
				if (s.moved) { st.markDirty(); renderInspector(); refresh(); } else drawOverlay();
			};
			window.addEventListener('pointermove', move);
			window.addEventListener('pointerup', up, { once: true });
		}
		canvas.addEventListener('pointerdown', (e) => { if (e.target === canvas || e.target === backdrop || e.target === overlay) select([]); });

		function layerName(c) { return c.ref ? '↗ ' + paneTitle(c.ref) : (c.pane && (c.pane.name || typeLabel(c.pane.type))) || 'Part'; }
		function renderLayers() {
			layers.textContent = '';
			const row = (label, p, depth, kind) => {
				const sel = same(p, st.sel);
				const item = h('div.sst-layer' + (sel ? '.is-sel' : ''), { style: { paddingLeft: 10 + depth * 16 + 'px' } },
					h('button.sst-layer-name', { type: 'button', onclick: () => select(p) }, h('span.sst-layer-type', { text: kind }), h('span', { text: label })));
				if (sel && p.length) item.append(h('span.sst-layer-acts', {},
					h('button', { type: 'button', title: 'Move up (drawn underneath)', text: '↑', onclick: () => reorder(p, -1) }),
					h('button', { type: 'button', title: 'Move down (drawn on top)', text: '↓', onclick: () => reorder(p, 1) }),
					h('button', { type: 'button', title: 'Remove', text: '✕', onclick: () => removeSel() })));
				layers.append(item);
			};
			const walk = (n, p, depth) => {
				(n.children || []).forEach((c, i) => {
					const cp = p.concat(i);
					row(layerName(c), cp, depth, c.ref ? 'saved' : typeShort(c.pane && c.pane.type));
					if (!c.ref && c.pane && c.pane.type === 'group') walk(c.pane, cp, depth + 1);
				});
			};
			row(st.title || 'Pane', [], 0, typeShort(st.doc.type));
			walk(st.doc, [], 1);
			const g = nodeAt(st.sel);
			const target = g && g.type === 'group' ? st.sel : st.doc.type === 'group' ? [] : null;
			if (target) {
				const add = h('select.sst-add', { 'aria-label': 'Add a part', onchange: (e) => { if (e.target.value) addChild(target, e.target.value); e.target.value = ''; } },
					h('option', { value: '', text: '+ Add to ' + (target.length ? 'this group' : 'the pane') + '…' }),
					h('optgroup', { label: 'New' }, Object.entries(T.types).map(([k, t]) => h('option', { value: 'new:' + k, text: t.label }))),
					store.panes.size ? h('optgroup', { label: 'Saved panes' }, [...store.panes.values()].filter((p) => p.id !== st.id).map((p) => h('option', { value: 'ref:' + p.id, text: p.title }))) : null);
				layers.append(add);
			} else if (st.doc.type !== 'group') {
				layers.append(h('p.sst-note', { text: 'To combine parts, make this a compound pane (Type, on the right).' }));
			}
		}
		const typeShort = (t) => ({ text: 'Aa', image: 'img', shape: '◻', neon: 'neon', video: '▶', html: '</>', group: '▦' }[t] || t);

		function addChild(p, v, at) {
			const g = nodeAt(p);
			const pa = (p.length ? null : st.doc.aspect) || 1.6;
			let c;
			if (v.startsWith('ref:')) {
				const rid = +v.slice(4), a = (store.panes.get(rid).doc.aspect || 1.6);
				c = { x: 8, y: 8, w: 40, h: r1(clamp(40 * pa / a, 5, 100)), ref: rid };
			} else {
				const t = v.slice(4);
				c = { x: 8, y: 8, w: 50, h: 40, pane: newNode(t) };
				if (t === 'text') c.pane.props.text = 'Text';
				if (t === 'neon') c.pane.props.text = 'LIVE';
			}
			if (at) { c.x = r1(clamp(at.x - c.w / 2, -50, 95)); c.y = r1(clamp(at.y - c.h / 2, -50, 95)); }
			g.children = g.children || [];
			g.children.push(c);
			st.markDirty();
			rebuild(p.concat(g.children.length - 1));
		}
		/* Does saved pane a use saved pane b anywhere inside it? (A pane can't contain itself.) */
		function uses(a, b, seen = new Set()) {
			if (a === b) return true;
			if (seen.has(a)) return false;
			seen.add(a);
			const rec = store.panes.get(a);
			const walk = (n) => (n && n.children || []).some((c) => (c.ref ? uses(c.ref, b, seen) : walk(c.pane)));
			return !!rec && walk(rec.doc);
		}
		/* Drag a pane from the Panes list into the pane being edited (1.21.0, Keith 2026-12-13: "We should be
		   able to drag other panes into the current pane being edited in addition to the object primitives"). */
		const dropTarget = () => { const g = nodeAt(st.sel); return g && g.type === 'group' ? st.sel : st.doc.type === 'group' ? [] : null; };
		canvas.addEventListener('dragover', (e) => {
			if (![...e.dataTransfer.types].includes('text/scrim-pane')) return;
			e.preventDefault();
			e.dataTransfer.dropEffect = dropTarget() ? 'copy' : 'none';
			canvas.classList.add('is-over');
		});
		canvas.addEventListener('dragleave', (e) => { if (!canvas.contains(e.relatedTarget)) canvas.classList.remove('is-over'); });
		canvas.addEventListener('drop', (e) => {
			e.preventDefault();
			canvas.classList.remove('is-over');
			document.body.classList.remove('sst-dragging-pane');
			const pid = +e.dataTransfer.getData('text/scrim-pane');
			if (!pid) return;
			const tp = dropTarget();
			if (!tp) { toast('To put panes inside this one, make it a compound pane first (Type, on the right).'); return; }
			if (st.id && uses(pid, st.id)) { toast('That pane contains this one, so it can’t go inside it.', 'err'); return; }
			const gel = tp.length ? elAt(tp) : view && view.el;
			const r = gel ? gel.getBoundingClientRect() : null;
			const at = r && r.width ? { x: (e.clientX - r.left) / r.width * 100, y: (e.clientY - r.top) / r.height * 100 } : null;
			addChild(tp, 'ref:' + pid, at);
		});
		/* Pinch on a trackpad or touch screen, or Ctrl/⌘ + scroll, zooms the preview. */
		const setPeZoom = (z) => {
			st.zoom = Math.round(clamp(z, 10, 100));
			if (![...zoomSel.options].some((o) => +o.value === st.zoom)) zoomSel.append(h('option', { value: st.zoom, text: st.zoom + '% of the video width' }));
			zoomSel.value = String(st.zoom);
			localStorage.setItem('sst-pane-zoom', st.zoom);
			layout();
		};
		canvas.addEventListener('wheel', (e) => { if (!(e.ctrlKey || e.metaKey)) return; e.preventDefault(); setPeZoom(st.zoom * clamp(Math.exp(-e.deltaY * 0.01), 0.8, 1.25)); }, { passive: false });
		let peG = 0;
		canvas.addEventListener('gesturestart', (e) => { e.preventDefault(); peG = st.zoom; });
		canvas.addEventListener('gesturechange', (e) => { e.preventDefault(); setPeZoom(peG * e.scale); });
		let pePinch = null;
		canvas.addEventListener('touchmove', (e) => {
			if (e.touches.length !== 2) { pePinch = null; return; }
			e.preventDefault();
			const d = Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY);
			if (!pePinch) pePinch = { d, z: st.zoom }; else setPeZoom(pePinch.z * d / pePinch.d);
		}, { passive: false });
		canvas.addEventListener('touchend', () => { pePinch = null; });
		function reorder(p, d) {
			const g = nodeAt(p.slice(0, -1)), i = p[p.length - 1], j = i + d;
			if (j < 0 || j >= g.children.length) return;
			[g.children[i], g.children[j]] = [g.children[j], g.children[i]];
			st.markDirty();
			rebuild(p.slice(0, -1).concat(j));
		}
		function removeSel() {
			if (!st.sel.length) return;
			const g = nodeAt(st.sel.slice(0, -1));
			g.children.splice(st.sel[st.sel.length - 1], 1);
			st.markDirty();
			rebuild(st.sel.slice(0, -1));
		}
		function select(p) { st.sel = p; st.kf = -1; renderLayers(); drawOverlay(); renderInspector(); renderKf(); tl.render(); }
		function rebuild(p) { st.sel = p; st.kf = -1; refresh(); renderInspector(); renderKf(); } /* structure changed */

		function renderInspector() {
			inspector.textContent = '';
			const p = st.sel, ch = childAt(p), n = nodeAt(p);
			if (ch) {
				const geo = (k, label) => control({ kind: 'number', min: k === 'w' || k === 'h' ? 1 : -100, max: 200, label }, ch[k], (v) => { ch[k] = v; st.markDirty(); refreshSoon(); }, k);
				put(inspector, section('Place in the group', h('div.sst-grid2', {}, geo('x', 'Left %'), geo('y', 'Top %'), geo('w', 'Width %'), geo('h', 'Height %'))));
			}
			if (ch && ch.ref) {
				const src = store.panes.get(ch.ref);
				put(inspector, section('Saved pane', h('p', { text: src ? src.title : 'This saved pane is missing.' }),
					h('p.sst-note', { text: 'Changes to the saved pane show everywhere it is used.' }),
					h('div.sst-row', {}, src ? h('button.sst-btn', { type: 'button', text: 'Open it', onclick: () => open('pane', ch.ref) }) : null,
						src ? h('button.sst-btn.is-ghost', { type: 'button', text: 'Copy it in here', title: 'Stop following the saved pane and edit a copy', onclick: () => { ch.pane = clone(src.doc); delete ch.pane.scrim; delete ch.ref; st.markDirty(); rebuild(p); } }) : null)));
				return;
			}
			if (!n) return;
			const set = (k, root) => (v) => { (root ? n : (n.props = n.props || {}))[k] = v; st.markDirty(); if (k === 'name' && !p.length) renderLayers(); refreshSoon(); };
			const typeSel = h('select', { onchange: (e) => changeType(n, e.target.value) }, Object.entries(T.types).map(([k, t]) => h('option', { value: k, selected: k === n.type ? true : null, text: t.label })));
			const common = [h('div.sst-field', {}, h('label', { text: 'Type' }), typeSel), control(T.common.name, n.name, set('name', true), 'name')];
			if (!p.length) common.push(control(T.common.aspect, n.aspect, set('aspect', true), 'aspect'));
			common.push(control(T.common.glass, n.glass, set('glass', true), 'glass'));
			put(inspector, section(p.length ? 'Part' : 'Pane', ...common));
			const fields = T.types[n.type].fields;
			if (Object.keys(fields).length) put(inspector, section(typeLabel(n.type), ...Object.entries(fields).map(([k, s]) => control(s, (n.props || {})[k], set(k), k))));
			put(inspector, section('Timeline', h('div.sst-grid2', {}, control(T.common.length, n.length, (v) => { n.length = v; st.markDirty(); tl.render(); }, 'length'), control(T.common.loop, n.loop, (v) => { n.loop = v; st.markDirty(); }, 'loop')),
				h('p.sst-note', { text: (n.anim || []).length + ' keyframes. Edit them in the timeline below.' })));
			if (!p.length && st.id) {
				const used = usersOf(st.id);
				put(inspector, section('Used in', h('p.sst-note', { text: used.length ? used.join(', ') : 'Not used yet. Add it to a stage, or inside a compound pane.' })));
			}
		}
		function changeType(n, t) {
			if (t === n.type) return;
			const fresh = newNode(t, false);
			n.type = t;
			n.props = Object.assign(fresh.props, ['text', 'color'].reduce((o, k) => (n.props && n.props[k] !== undefined && fresh.props[k] !== undefined ? Object.assign(o, { [k]: n.props[k] }) : o), {}));
			if (t === 'group') n.children = n.children || []; else delete n.children;
			st.markDirty();
			rebuild(st.sel);
		}

		/* Keyframes */
		function addKey() {
			const n = nodeAt(st.sel);
			if (!n) { toast('Select a part of the pane first.'); return; }
			n.anim = n.anim || [];
			n.anim.push({ t: r1(st.t), d: 0.6, prop: 'opacity', from: 0, to: 1, ease: 'out' });
			st.kf = n.anim.length - 1;
			st.markDirty();
			refresh();
			renderKf();
		}
		const PROP = { opacity: [0, 1, 0.05, 'Opacity (0-1)'], x: [-200, 200, 1, 'Move across (% of pane)'], y: [-200, 200, 1, 'Move down (% of pane)'], scale: [0, 5, 0.05, 'Scale'], rotate: [-720, 720, 1, 'Rotate (°)'], blur: [0, 40, 0.5, 'Blur (px)'] };
		function renderKf() {
			kfForm.textContent = '';
			const n = nodeAt(st.sel), k = n && n.anim && n.anim[st.kf];
			if (!k) return;
			const upd = (f) => (v) => { k[f] = v; st.markDirty(); tl.render(); applyTime(); };
			const pr = PROP[k.prop] || PROP.opacity;
			kfForm.append(h('div.sst-kf-row', {},
				control({ kind: 'enum', options: T.anim.props, label: 'Property', optionLabels: Object.fromEntries(Object.entries(PROP).map(([a, b]) => [a, b[3]])) }, k.prop, (v) => { k.prop = v; st.markDirty(); refresh(); renderKf(); }),
				control({ kind: 'number', min: 0, max: 3600, label: 'Starts (s)' }, k.t, upd('t')),
				control({ kind: 'number', min: 0, max: 3600, label: 'Lasts (s)' }, k.d, upd('d')),
				control({ kind: 'number', min: pr[0], max: pr[1], label: 'From' }, k.from, upd('from')),
				control({ kind: 'number', min: pr[0], max: pr[1], label: 'To' }, k.to, upd('to')),
				control({ kind: 'enum', options: T.anim.eases, label: 'Easing' }, k.ease, upd('ease')),
				h('button.sst-btn.is-ghost.is-danger', { type: 'button', text: 'Remove', onclick: () => { n.anim.splice(st.kf, 1); st.kf = -1; st.markDirty(); refresh(); renderKf(); } })));
		}

		/* Preview playback on the pane's own clock (the same rules as the page). */
		function applyTime() {
			if (!view) return;
			view.ctx.nodes.forEach((n) => {
				let local = st.t;
				const len = n.length || 0;
				if (len > 0) local = n.loop === false ? Math.min(local, len) : local % len;
				Scrim.animate(n, local);
			});
			/* Paused, a part that is invisible at the playhead (before it fades in, say) shows as a faint ghost so
			   it can still be seen and edited (1.21.0: a pane that fades in from 0 looked empty at 0:00). */
			view.ctx.nodes.forEach((n) => { if (n._el) n._el.classList.toggle('sst-ghost', !st.playing && parseFloat(n._el.style.opacity === '' ? 1 : n._el.style.opacity) < 0.25); });
		}
		let raf = 0, last = 0;
		function toggle() {
			st.playing = !st.playing;
			playBtn.textContent = st.playing ? '❚❚' : '▶';
			playBtn.setAttribute('aria-label', st.playing ? 'Pause' : 'Play');
			last = performance.now();
			if (st.playing) loop(); else applyTime();
		}
		function loop() {
			if (!st.playing) return;
			const now = performance.now();
			st.t += (now - last) / 1000;
			last = now;
			const len = st.doc.length || 4;
			if (st.t > len) st.t = st.doc.loop === false ? (st.playing = false, len) : st.t % len;
			applyTime();
			tl.tick();
			timeOut.textContent = fmt(st.t);
			raf = requestAnimationFrame(loop);
		}

		async function save() {
			st.saveBtn.disabled = true;
			try {
				const r = await ability('scrim/save-pane', Object.assign({ title: st.title || 'Untitled pane', status: st.status, doc: st.doc }, st.id ? { id: st.id } : {}));
				store.panes.set(r.id, r);
				const fresh = !st.id;
				st.id = r.id;
				st.doc = clone(r.doc);
				st.markClean();
				toast('Saved “' + r.title + '”.');
				if (fresh) { open('pane', r.id, null, 'replace'); return; }
				refresh();
				renderInspector();
				renderLib();
			} catch (e) { toast('Not saved: ' + e.message, 'err'); } finally { st.saveBtn.disabled = false; }
		}
		async function del() {
			const used = usersOf(st.id);
			if (!window.confirm('Delete “' + st.title + '”?' + (used.length ? '\n\nIt is used in ' + used.join(', ') + '. Those places will show nothing for it.' : '') + '\n\nIt goes to the trash.')) return;
			try {
				await ability('scrim/delete-pane', { id: st.id });
				store.panes.delete(st.id);
				st.isDirty = false;
				toast('Moved to the trash.');
				open('home');
			} catch (e) { toast('Not deleted: ' + e.message, 'err'); }
		}

		/* Open where the pane has finished coming in, so it shows as designed (not invisible at 0:00). */
		(() => {
			let t = 0;
			const walk = (n) => { if (!n) return; (n.anim || []).forEach((k) => { if (k.t < 1.5) t = Math.max(t, k.t + k.d); }); (n.children || []).forEach((c) => walk(c.pane)); };
			walk(st.doc);
			st.t = r2(Math.min(t, st.doc.length || 4));
			timeOut.textContent = fmt(st.t);
		})();
		refresh();
		renderInspector();
		layout();
		return {
			ref: { kind: 'pane', id: st.id },
			dirty: () => st.isDirty,
			save, removeSel, toggle, refresh,
			deselect: () => select([]),
			hasSel: () => !!(st.sel && st.sel.length),
			nudge: (dx, dy) => { const c = childAt(st.sel); if (!c) return; c.x = r1(c.x + dx); c.y = r1(c.y + dy); st.markDirty(); refresh(); renderInspector(); },
			destroy() { st.playing = false; cancelAnimationFrame(raf); ro.disconnect(); }
		};
	}

	/* ================= Stage editor ================= */
	/* Screen views (1.16.0, Keith 2026-12-11: "separate previews for each supported
	   resolution. Maybe we can scroll between extra wide, widescreen, hd/tv, tablet, and
	   mobile views"), plus the landscape phone (1.15.1). */
	const VIEWS = [
		/* 32:9 "super ultrawide" (Dual QHD) monitors (1.17.2, Keith 2026-12-11). */
		{ key: 'uwide', name: 'Super ultrawide', size: '5120x1440' },
		{ key: 'xwide', name: 'Extra wide', size: '2560x1080' },
		{ key: 'wide', name: 'Widescreen', size: '1920x1080' },
		{ key: 'hd', name: 'HD / TV', size: '1280x720' },
		{ key: 'tablet', name: 'Tablet', size: '820x1180' },
		{ key: 'mobile', name: 'Mobile', size: '390x844' },
		{ key: 'land', name: 'Mobile landscape', size: '844x390' }
	];
	/* Screen layouts (1.15.0): each screen size falls into one of four layouts, the same
	   test the page uses (Scrim.layoutOf). Desktop is a cue's own position; the others can
	   have their own, or hide it. */
	const LAYOUT_NAMES = { phone: 'Phone', tablet: 'Tablet', desktop: 'Desktop', wide: 'Widescreen' };
	const layoutOfSize = (p) => { const [w, hh] = p.split('x').map(Number); return Scrim.layoutOf({ innerWidth: w, innerHeight: hh }); };
	const STACKED = '(max-width: 759px), (max-width: 1279px) and (max-aspect-ratio: 1 / 1), (orientation: landscape) and (max-height: 520px) and (max-width: 1279px)';
	function StageEditor(id, seed) {
		const rec = id ? store.stages.get(id) : null;
		if (id && !rec) { toast('That stage no longer exists.', 'err'); return Home(); }
		const doc = clone(rec ? rec.doc : { scrim: 1, video: { provider: seed.provider || (isFile(seed.video) ? 'file' : 'youtube'), id: seed.video }, captions: 'inherit', cues: [] });
		doc.cues = doc.cues || [];
		doc.captions = doc.captions || 'inherit';
		doc.info = Object.assign({}, doc.info || {});
		const st = { id: rec ? rec.id : null, title: rec ? rec.title : 'Stage: ' + (seed.title || seed.video), status: rec ? rec.status : 'draft', doc, sel: -1, preview: false, zone: localStorage.getItem('sst-zone') !== '0', preset: localStorage.getItem('sst-preset') || '1440x900', scrub: null, scrubUntil: 0, paused: false, dur: 0 };
		dirtyState(st);
		const vid = doc.video.id, fileVid = doc.video.provider === 'file', vk = vkey(doc.video.provider, vid); /* vk: the key the page and the server use */
		/* YouTube forbids anything over its player, so a YouTube stage is framed: every pane
		   shows in the band beside the video, never on it (1.18.0). Overlays need a Scrim video. */
		const framed = !fileVid;
		videoMeta(vk).then((m) => { st.vtitle = m.title || vid; if (m.poster && vThumb) vThumb.src = m.poster; if (m.src && srcLink) srcLink.href = m.src; if (st.sel < 0) renderInspector(); });
		let vThumb = null, srcLink = null;
		const effCaptions = () => (st.doc.captions && st.doc.captions !== 'inherit' ? st.doc.captions : B.site.captions || 'on');
		const effGuard = (c) => (c.ccGuard && c.ccGuard !== 'inherit' ? c.ccGuard : B.site.ccGuard || 'move');

		/* One live preview of the real page per screen view, side by side in a strip you
		   scroll (or pick from the tabs). The view in the middle is the one you edit; the
		   others mirror it. */
		const stagebox = h('div.sst-stagebox', { role: 'group', 'aria-label': 'Screen previews' });
		const views = VIEWS.map((d) => {
			const v = Object.assign({}, d, { W: null, D: null, hero: null, heroApi: null, entry: null, selBox: null, zoneEl: null, hoverEl: null, guideEl: null, hover: null, k: 1, started: false });
			v.iframe = h('iframe.sst-canvas', { title: 'Stage canvas, ' + d.name + ': the page as visitors see it', src: 'about:blank' });
			v.scaler = h('div.sst-scaler', {}, v.iframe);
			v.catcher = h('div.sst-catch', { 'aria-hidden': 'true' });
			v.shield = h('button.sst-view-shield', { type: 'button', 'aria-label': 'Edit the ' + d.name + ' view', onclick: () => go(v) });
			v.box = h('div.sst-view-box', {}, v.scaler, v.catcher, v.shield);
			v.el = h('div.sst-view', { 'data-view': d.key },
				h('div.sst-view-head', {}, h('b', { text: d.name }), h('span', { text: d.size.replace('x', ' × ') }), h('span.sst-view-lay', { text: LAYOUT_NAMES[layoutOfSize(d.size)] + ' layout' })),
				v.box);
			v.iframe.addEventListener('load', () => onLoad(v));
			stagebox.append(v.el);
			return v;
		});
		let act = views.find((v) => v.key === localStorage.getItem('sst-view')) || views.find((v) => v.key === 'wide');
		st.preset = act.size;
		const lay = () => layoutOfSize(st.preset);
		const vlay = (v) => layoutOfSize(v.size);
		/* Edit view v (and scroll it to the middle unless the strip was scrolled there). */
		function go(v, scroll = true) {
			if (scroll) v.el.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
			if (v === act) return;
			const old = act, t = now();
			[old.selBox, old.zoneEl, old.hoverEl, old.moreEl].forEach((x) => { if (x) x.hidden = true; });
			if (old.guideEl) old.guideEl.textContent = '';
			old.hover = null;
			if (old.heroApi) old.heroApi.setPaused(true);
			act = v;
			sz = 1; old.box.scrollLeft = old.box.scrollTop = 0;
			st.preset = v.size;
			localStorage.setItem('sst-view', v.key);
			views.forEach((x) => x.el.classList.toggle('is-active', x === v));
			fitFrame();
			alias(v);
			if (!v.started) start(v);
			if (heroApi) { heroApi.ensure(); heroApi.setPaused(st.paused); }
			seek(t);
			drag = null;
			renderLayoutBar();
			mount();
			renderInspector();
			tl.render();
		}
		function showLayout(L) { const v = views.find((x) => vlay(x) === L); if (v) go(v); }
		function step(d) { const v = views[views.indexOf(act) + d]; if (v) go(v); }
		const prevBtn = h('button.sst-view-arrow.is-prev', { type: 'button', 'aria-label': 'Previous screen size', text: '‹', onclick: () => step(-1) });
		const nextBtn = h('button.sst-view-arrow.is-next', { type: 'button', 'aria-label': 'Next screen size', text: '›', onclick: () => step(1) });
		const layoutBar = h('div.sst-layouts', { role: 'tablist', 'aria-label': 'Screen size' });
		function renderLayoutBar() {
			layoutBar.textContent = '';
			views.forEach((v) => {
				const L = vlay(v), own = st.doc.cues.filter((c) => c.layouts && c.layouts[L]).length;
				layoutBar.append(h('button.sst-layout' + (v === act ? '.is-on' : ''), { type: 'button', role: 'tab', 'aria-selected': v === act ? 'true' : 'false', title: v.name + ' ' + v.size.replace('x', ' × ') + ' · ' + LAYOUT_NAMES[L] + ' layout' + (own ? ' · ' + own + ' cue' + (own > 1 ? 's' : '') + ' placed for it' : ''), onclick: () => go(v) },
					v.name, own ? h('span.sst-layout-n', { text: own }) : null));
			});
			prevBtn.disabled = act === views[0];
			nextBtn.disabled = act === views[views.length - 1];
		}
		const zoneBtn = h('button.sst-btn.is-ghost.sst-toggle', { type: 'button', 'aria-pressed': st.zone ? 'true' : 'false', text: 'Caption area', onclick: () => { st.zone = !st.zone; zoneBtn.setAttribute('aria-pressed', st.zone ? 'true' : 'false'); localStorage.setItem('sst-zone', st.zone ? '1' : '0'); } });
		/* Tool bar: Select (edit) or Preview, add a pane, the info card. */
		const ICON = {
			home: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11.5 12 4l9 7.5M5.5 9.5V20h5v-6h3v6h5V9.5"/></svg>',
			select: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3l14 8-6 1.5L10 19z"/></svg>',
			preview: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>',
			add: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M12 8v8M8 12h8"/></svg>',
			info: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="13" height="9" rx="2"/><path d="M6 14.5h7M6 17h4"/></svg>'
		};
		const toolBtn = (k, label, onclick) => { const b = h('button.sst-tool', { type: 'button', title: label, 'aria-label': label, onclick }); b.innerHTML = ICON[k]; return b; };
		const tSelect = toolBtn('select', 'Select and move (V)', () => setTool('select'));
		const tPreview = toolBtn('preview', 'Preview as visitors see it (P)', () => setTool('preview'));
		const tAdd = toolBtn('add', 'Add a pane at the playhead', () => { setTool('select'); try { addSel.showPicker(); } catch (e) { addSel.focus(); } });
		const tInfo = toolBtn('info', 'Info card', () => { setTool('select'); select('info'); });
		const tHome = toolBtn('home', 'Back to Home (browser Back works too)', () => open('home'));
		const toolbar = h('div.sst-se-bar', { role: 'toolbar', 'aria-label': 'Tools', 'aria-orientation': 'vertical' }, tHome, h('span.sst-tool-sep'), tSelect, tPreview, h('span.sst-tool-sep'), tAdd, tInfo);
		function setTool(t) {
			const pv = t === 'preview';
			tSelect.setAttribute('aria-pressed', pv ? 'false' : 'true');
			tPreview.setAttribute('aria-pressed', pv ? 'true' : 'false');
			if (pv === st.preview) return;
			st.preview = pv;
			if (pv) st.sel = -1;
			mount();
			renderInspector();
			tl.render();
		}
		const addSel = h('select.sst-add', { 'aria-label': 'Add a pane at the playhead', onchange: (e) => { if (e.target.value) addCue(+e.target.value); e.target.value = ''; } });
		const playBtn = h('button.sst-btn.is-ghost.sst-play', { type: 'button', text: '❚❚', 'aria-label': 'Pause', onclick: () => toggle() });
		const timeOut = h('span.sst-time', { text: '0:00.0' });
		/* Panels (1.17.0, Keith 2026-12-11: "stage editor: remove the left column, make it a
		   draggable resizable panel. Do the same for the right column items: video,
		   captions, info card, cues."), plus the selected pane's settings. */
		const pSel = h('div.sst-insp'), pFx = h('div.sst-insp'), pVideo = h('div.sst-insp'), pCaptions = h('div.sst-insp'), pInfo = h('div.sst-insp'), pCues = h('div.sst-insp');
		const tl = Timeline({
			pps: 8,
			tools: [playBtn, timeOut, addSel],
			empty: 'No cues yet. Add a pane at the playhead, or drag one from the Panes list onto the video.',
			duration: () => st.dur || Math.max(60, ...st.doc.cues.map((c) => (c.at || 0) + (c.dur || 0) + 10)),
			time: () => now(),
			playing: () => !st.paused,
			rows: () => [(() => { const inf = st.doc.info, fx = infoFx(); return { id: 'info', label: 'Info card' + (inf.show === false ? ' (hidden)' : ''), start: +inf.at || 0, end: inf.dur > 0 ? (+inf.at || 0) + +inf.dur : null, sel: st.sel === 'info', draft: inf.show === false, fin: ramp(fx, 'in'), fout: ramp(fx, 'out') }; })()]
				.concat(st.doc.cues.map((c, i) => { const hid = Scrim.placement(c, lay()).hide; return { id: i, label: cueLabel(c) + (hid ? ' (hidden on ' + LAYOUT_NAMES[lay()].toLowerCase() + ')' : ''), start: c.at || 0, end: c.dur > 0 ? (c.at || 0) + c.dur : null, sel: i === st.sel, warn: warnings[i], draft: isDraft(c) || hid, fin: ramp(c, 'in'), fout: ramp(c, 'out') }; })),
			onSelect: (i) => select(i, true),
			onChange: (i, s, e, done) => {
				if (done) { st.markDirty(); mount(); tl.render(); return; }
				const c = i === 'info' ? st.doc.info : st.doc.cues[i];
				c.at = s; c.dur = e == null ? 0 : r1(e - s); /* e null: to the end */
				if (i === 'info') { if (!c.at) delete c.at; if (!c.dur) delete c.dur; }
				seek((c.at || 0) + 0.05, true); renderInspector();
			},
			onSeek: (t, scrubbing, done) => { if (t != null) seek(t, scrubbing); }
		});
		const dockL = h('div.sst-dock.is-left', { 'aria-label': 'Left panels' }), dockR = h('div.sst-dock.is-right', { 'aria-label': 'Right panels' });
		const splitL = h('div.sst-psplit.is-left', { title: 'Drag to resize; double-click for the usual width' }), splitR = h('div.sst-psplit.is-right', { title: 'Drag to resize; double-click for the usual width' });
		const stageArea = h('div.sst-se-stage', {}, stagebox, prevBtn, nextBtn);
		/* Stage zoom (1.17.4, Keith 2026-12-12: "zoom capability on the stage separately from the timeline zoom.
		   Pinch and zoom trackpad compatibility"): 1 = the screen fits the area. Pinch on a trackpad (the browser
		   sends it as Ctrl + wheel; Safari as gesture events), pinch on a touch screen, Ctrl/⌘ + scroll, the
		   buttons, or the keys + − 0. Zoomed in, scroll or drag with two fingers to move around. */
		let sz = 1;
		const SZ_MIN = 0.25, SZ_MAX = 8;
		const zLbl = h('button.sst-btn.is-ghost.sst-zoom-lbl', { type: 'button', title: 'Fit the screen to the area (0)', text: 'Fit', onclick: () => setZoom(1) });
		const zoomBar = h('div.sst-zoom', { role: 'group', 'aria-label': 'Stage zoom' },
			h('button.sst-btn.is-ghost', { type: 'button', title: 'Zoom out (−)', 'aria-label': 'Zoom out', text: '−', onclick: () => setZoom(sz / 1.25) }),
			zLbl,
			h('button.sst-btn.is-ghost', { type: 'button', title: 'Zoom in (+). Pinch on the trackpad or screen works too.', 'aria-label': 'Zoom in', text: '+', onclick: () => setZoom(sz * 1.25) }));
		/* What the strip is (1.21.0, Keith 2026-12-13: "should have a label or icon telling the user what those
		   labels mean (i.e., Target Screen Sizes)"). */
		const layLbl = h('span.sst-layouts-lbl', { title: 'Target screen sizes: the screens visitors see this page on, from very wide monitors to phones. Each is a live preview of the page at that size; pick one to edit how it looks there.' });
		layLbl.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="15" height="11" rx="1.5"/><path d="M7 19h5M9.5 15v4"/><rect x="17" y="9" width="5" height="11" rx="1"/></svg><span>Target screen sizes</span>';
		layoutBar.setAttribute('aria-label', 'Target screen sizes');
		const tools = h('div.sst-se-tools', {}, layLbl, layoutBar, zoneBtn, zoomBar, h('span.sst-spacer'), h('span.sst-hint', { text: 'Pinch or Ctrl/⌘ + scroll to zoom the stage · scroll between screens · drag panes on the video (Alt: no snapping)' }));
		const body = h('div.sst-se.has-panels', {},
			tools,
			toolbar,
			dockL, splitL, stageArea, splitR, dockR,
			h('div.sst-se-tl', {}, tl.el));
		main.append(body);
		const panels = ScrimPanels.create({
			key: 'sst-ws-stage', work: stageArea, docks: { left: dockL, right: dockR }, splits: { left: splitL, right: splitR },
			panels: [
				{ id: 'library', title: 'Library', body: lib },
				{ id: 'selection', title: 'Selected pane', body: pSel },
				{ id: 'transitions', title: 'Transitions', body: pFx },
				{ id: 'video', title: 'Video', body: pVideo },
				{ id: 'captions', title: 'Captions', body: pCaptions },
				{ id: 'info', title: 'Info card', body: pInfo },
				{ id: 'cues', title: 'Cues', body: pCues }
			],
			defaults: { left: ['library'], right: ['selection', 'transitions', 'video', 'captions', 'info', 'cues'], widths: { left: 280, right: 340 } },
			/* Named workspaces (1.17.1): kept in the user's WordPress account, so they follow them between computers. */
			named: (B.workspaces && B.workspaces['sst-ws-stage']) || {},
			saveNamed: (items) => req('scrim/v1/studio/workspaces', { method: 'POST', body: { key: 'sst-ws-stage', items } })
				.then((r) => { B.workspaces = B.workspaces || {}; B.workspaces['sst-ws-stage'] = r.items; return r.items; }),
			notify: (msg, kind) => toast(msg, kind)
		});
		tools.append(panels.menu());
		renderLayoutBar();
		tSelect.setAttribute('aria-pressed', 'true');
		tPreview.setAttribute('aria-pressed', 'false');

		srcLink = h('a.sst-btn.is-ghost', { href: watchUrl(vk), target: '_blank', rel: 'noopener', text: fileVid ? 'Video file ↗' : (PROV_NAME[doc.video.provider] || 'Source') + ' ↗' });
		const actions = [srcLink];
		if (st.id) actions.push(h('button.sst-btn.is-ghost.is-danger', { type: 'button', text: 'Delete', onclick: () => del() }));
		headFor(st, 'stage', () => save(), actions);
		/* A new stage shows Save lit, but leaving it before any change asks nothing. */
		if (!st.id) { st.markDirty(); st.untouched = true; } else st.markClean();

		function fillAdd() {
			addSel.textContent = '';
			addSel.append(h('option', { value: '', text: '+ Add a pane at the playhead…' }), ...[...store.panes.values()].map((p) => h('option', { value: p.id, text: p.title + (p.status === 'draft' ? ' (draft)' : '') })));
		}
		fillAdd();
		const cueLabel = (c) => (typeof c.pane === 'number' ? paneTitle(c.pane) : (c.pane && (c.pane.name || typeLabel(c.pane.type))) || 'Inline pane');
		const isDraft = (c) => typeof c.pane === 'number' && store.panes.get(c.pane) && store.panes.get(c.pane).status === 'draft';

		/* ---- canvases: one iframe per view, each the real page in canvas mode ---- */
		let W = null, D = null, hero = null, heroApi = null, entry = null, selBox = null, zoneEl = null, warnings = [];
		/* The editing code works on the view being edited through these names. */
		function alias(v) { W = v.W; D = v.D; hero = v.hero; heroApi = v.heroApi; entry = v.entry; selBox = v.selBox; zoneEl = v.zoneEl; }
		function fitFrame() {
			views.forEach((v) => {
				const [pw, ph] = v.size.split('x').map(Number);
				const r = v.box.getBoundingClientRect();
				if (!r.width || !r.height) return;
				const fitK = Math.min((r.width - 8) / pw, (r.height - 8) / ph, 1);
				const k = v === act ? clamp(fitK * sz, 0.02, 4) : fitK;
				Object.assign(v.iframe.style, { width: pw + 'px', height: ph + 'px', transform: 'scale(' + k + ')' });
				Object.assign(v.scaler.style, { width: pw * k + 'px', height: ph * k + 'px' });
				v.k = k;
				v.box.classList.toggle('is-zoomed', v === act && sz > 1);
				zoom(v);
			});
			zLbl.textContent = sz === 1 ? 'Fit' : Math.round(act.k * 100) + '%';
			zLbl.title = sz === 1 ? 'The screen fits the area. Pinch, Ctrl/⌘ + scroll, + or − to zoom.' : 'Back to fit (0). Now ' + Math.round(sz * 100) + '% of fit.';
		}
		/* Zoom the stage around a point (client coordinates of this window; default: the middle of the view). */
		function setZoom(z, cx, cy) {
			const v = act, box = v.box;
			z = clamp(z, SZ_MIN, SZ_MAX);
			if (Math.abs(z - 1) < 0.04) z = 1;
			if (z === sz) return;
			const br = box.getBoundingClientRect(), sr = v.scaler.getBoundingClientRect(), old = v.k || 1;
			if (cx == null) { cx = br.left + br.width / 2; cy = br.top + br.height / 2; }
			const px = (cx - sr.left) / old, py = (cy - sr.top) / old;
			sz = z;
			fitFrame();
			const nr = v.scaler.getBoundingClientRect();
			box.scrollLeft += nr.left + px * v.k - cx;
			box.scrollTop += nr.top + py * v.k - cy;
		}
		/* A point inside a view's canvas (its own coordinates) as a point in this window. */
		const outer = (v, x, y) => { const r = v.iframe.getBoundingClientRect(); return [r.left + x * v.k, r.top + y * v.k]; };
		function onWheel(e, v) {
			if (v && v !== act) return;
			if (e.ctrlKey || e.metaKey) {
				e.preventDefault();
				const [x, y] = v ? outer(v, e.clientX, e.clientY) : [e.clientX, e.clientY];
				setZoom(sz * clamp(Math.exp(-e.deltaY * (e.deltaMode === 1 ? 0.05 : 0.01)), 0.8, 1.25), x, y);
			} else if (v && sz > 1) { e.preventDefault(); act.box.scrollLeft += e.deltaX; act.box.scrollTop += e.deltaY; }
			/* At fit: sideways scrolling moves between screens (an iframe keeps its wheel events, so pass them
			   on); up and down scrolls the page in the preview, to reach what sits below the first screen. */
			else if (v && Math.abs(e.deltaX) > Math.abs(e.deltaY)) { e.preventDefault(); stagebox.scrollLeft += e.deltaX; }
		}
		/* Safari on the Mac: trackpad pinch comes as gesture events. */
		let gBase = 1;
		const onGStart = (e) => { e.preventDefault(); gBase = sz; };
		const onGChange = (e, v) => { e.preventDefault(); const [x, y] = v ? outer(v, e.clientX, e.clientY) : [e.clientX, e.clientY]; setZoom(gBase * e.scale, x, y); };
		/* Touch screens: two fingers pinch to zoom and drag to move around; one finger still edits. */
		let pinch = null;
		function onTouch(e, v) {
			if (v && v !== act) return;
			const pt = (t) => (v ? outer(v, t.clientX, t.clientY) : [t.clientX, t.clientY]);
			if (e.touches.length === 2) {
				e.preventDefault();
				const [a, b] = [pt(e.touches[0]), pt(e.touches[1])];
				const d = Math.hypot(a[0] - b[0], a[1] - b[1]), m = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
				if (!pinch || e.type === 'touchstart') { pinch = { d, sz, m }; if (drag && !drag.moved) drag = null; return; }
				setZoom(pinch.sz * d / pinch.d, m[0], m[1]);
				act.box.scrollLeft -= m[0] - pinch.m[0]; act.box.scrollTop -= m[1] - pinch.m[1];
				pinch.m = m;
			} else if (e.type === 'touchend' || e.type === 'touchcancel') pinch = null;
		}
		stagebox.addEventListener('wheel', (e) => onWheel(e, null), { passive: false });
		['gesturestart', 'gesturechange'].forEach((t) => stagebox.addEventListener(t, (e) => (t === 'gesturestart' ? onGStart(e) : onGChange(e, null))));
		['touchstart', 'touchmove', 'touchend', 'touchcancel'].forEach((t) => stagebox.addEventListener(t, (e) => onTouch(e, null), { passive: false }));
		/* The canvas is drawn scaled down; --sst-z (1/scale, at most 3) keeps Studio's own
		   marks (glow, labels, guide lines) a readable size on screen. */
		function zoom(v) { if (v.D && v.D.documentElement) v.D.documentElement.style.setProperty('--sst-z', String(Math.min(3, 1 / (v.k || 1)).toFixed(3))); }
		const ro = new ResizeObserver(fitFrame);
		ro.observe(stagebox);
		const canvasUrl = () => B.canvas + '&video=' + encodeURIComponent(vk) + '&captions=' + encodeURIComponent(effCaptions());
		function start(v) {
			if (v.entry) v.entry.destroy();
			Object.assign(v, { started: true, W: null, D: null, hero: null, heroApi: null, entry: null, selBox: null, zoneEl: null, hoverEl: null, moreEl: null, guideEl: null, hover: null });
			if (v === act) alias(v);
			v.iframe.src = canvasUrl();
		}
		/* Captions changed: reload every view that has loaded. */
		function loadCanvas() { views.forEach((v) => { if (v.started) start(v); }); }
		/* A view loads when it first comes into sight in the strip. */
		const io = new IntersectionObserver((es) => es.forEach((e) => { const v = views.find((x) => x.el === e.target); if (e.isIntersecting && v && !v.started) start(v); }), { root: stagebox, threshold: 0.02 });
		function onLoad(v) {
			try { v.W = v.iframe.contentWindow; v.D = v.iframe.contentDocument; } catch (e) { return; }
			const Dv = v.D;
			v.hero = Dv && Dv.querySelector('[data-scrim-hero]');
			if (!v.hero || !v.W.Scrim) return;
			const wait = () => {
				if (!v.W || v.D !== Dv) return;
				v.heroApi = (v.W.Scrim.heroes || []).find((x) => x.el === v.hero);
				if (!v.heroApi) { setTimeout(wait, 50); return; }
				if (v === act) { v.heroApi.ensure(); v.heroApi.setPaused(st.paused); }
				const add = (cls, html) => { const el = Dv.body.appendChild(Object.assign(Dv.createElement('div'), { className: cls, hidden: true })); el.innerHTML = html; return el; };
				v.selBox = add('sst-sel', '<span class="sst-sel-tag"></span><span class="sst-knob sst-knob--r"></span>');
				v.zoneEl = add('sst-cc-zone', '<span>Captions</span>');
				v.hoverEl = add('sst-hover', '<span class="sst-hover-tag"></span>');
				v.moreEl = add('sst-more', '<span>More below ↓</span>');
				zoom(v);
				v.guideEl = Dv.body.appendChild(Object.assign(Dv.createElement('div'), { className: 'sst-guides' }));
				Dv.addEventListener('pointerdown', (e) => {
					if (v !== act || !e.isPrimary) return;
					if (e.target.closest && e.target.closest('.sst-more')) { e.preventDefault(); scrollCanvasTo(v.hero.getBoundingClientRect().bottom - v.W.innerHeight + 24); return; }
					onCanvasDown(e);
				});
				/* Double-click a pane to open it in the Pane Designer (1.21.0, Keith 2026-12-13: "Double-clicking
				   on a pane should open a Pane Editor which should be its own stage"). Escape or "Back to the
				   stage" comes back here. */
				Dv.addEventListener('dblclick', (e) => {
					if (v !== act || st.preview) return;
					const w = e.target.closest && e.target.closest('.scrim-cue');
					if (!w) return;
					const c = st.doc.cues[+w.getAttribute('data-cue')];
					if (c && typeof c.pane === 'number' && store.panes.get(c.pane)) open('pane', c.pane);
					else toast('This pane was made inside this stage only, so it has no designer of its own.');
				});
				Dv.documentElement.style.touchAction = 'none'; /* the stage handles pinch itself; the browser must not zoom the canvas page */
				Dv.addEventListener('wheel', (e) => onWheel(e, v), { passive: false });
				Dv.addEventListener('gesturestart', onGStart);
				Dv.addEventListener('gesturechange', (e) => onGChange(e, v));
				['touchstart', 'touchmove', 'touchend', 'touchcancel'].forEach((t) => Dv.addEventListener(t, (e) => onTouch(e, v), { passive: false }));
				Dv.addEventListener('pointerover', (e) => { v.hover = e.target.closest ? e.target.closest('.scrim-cue, .scrim-pane--info') : null; });
				Dv.addEventListener('pointerout', (e) => { if (!e.relatedTarget) v.hover = null; });
				/* Editing: nothing on the page acts as a link. Previewing: the page's own
				   controls work (CC, mute, the player), but nothing leaves the page. */
				Dv.addEventListener('click', (ev) => {
					const a = ev.target.closest && ev.target.closest('a, button');
					if (!a) return;
					if (!st.preview || v !== act) { ev.preventDefault(); ev.stopPropagation(); return; }
					if (a.tagName === 'A' && !a.hasAttribute('data-video') && !/^#/.test(a.getAttribute('href') || '#')) { ev.preventDefault(); ev.stopPropagation(); toast('Links open on the live page, not in the preview.'); }
				}, true);
				Dv.addEventListener('keydown', onKey);
				if (v === act) alias(v);
				mountView(v);
				if (v === act) alias(v);
			};
			wait();
		}
		function mountView(v) {
			if (!v.W || !v.hero || !v.heroApi) return;
			if (v.entry) v.entry.destroy();
			const edit = v === act && !st.preview;
			v.hero.classList.toggle('is-studio-edit', edit);
			v.entry = v.W.Scrim.stage(v.hero, prepareStage(st.doc), { edit, clock: now });
			applyInfoTo(v);
		}
		function mount() { views.forEach(mountView); alias(act); }

		/* ---- the info card (the hero's built-in pane), driven by st.doc.info ---- */
		function infoEl(v) { const hh = v ? v.hero : hero; return hh && hh.querySelector('.scrim-pane--info'); }
		function infoDefaults(a = infoEl()) {
			if (!a) return {};
			if (!a._sstDef) {
				const q = (sel) => a.querySelector(sel);
				a._sstDef = { kicker: q('.scrim-pane-kicker') ? q('.scrim-pane-kicker').textContent.trim() : '', title: q('.scrim-pane-title a') ? q('.scrim-pane-title a').textContent.trim() : '', note: q('.scrim-pane-note') ? q('.scrim-pane-note').textContent.trim() : '', button: q('.scrim-btn-label') ? q('.scrim-btn-label').textContent.trim() : '' };
			}
			return a._sstDef;
		}
		function applyInfo() { views.forEach(applyInfoTo); }
		function applyInfoTo(v) {
			const a = infoEl(v);
			if (!a) return;
			const inf = st.doc.info, def = infoDefaults(a), pv = st.preview || v !== act;
			const txt = (k) => (inf[k] != null && String(inf[k]) !== '' ? String(inf[k]) : def[k]);
			const q = (sel) => a.querySelector(sel);
			if (q('.scrim-pane-kicker')) q('.scrim-pane-kicker').textContent = txt('kicker');
			if (q('.scrim-pane-title a')) q('.scrim-pane-title a').textContent = txt('title');
			if (q('.scrim-pane-note')) { q('.scrim-pane-note').textContent = txt('note'); q('.scrim-pane-note').hidden = !txt('note'); }
			if (q('.scrim-btn-label')) q('.scrim-btn-label').textContent = txt('button');
			const placed = inf.place === 'custom';
			a.classList.toggle('is-placed', placed);
			['x', 'y', 'w'].forEach((k) => { if (placed) a.style.setProperty('--' + k, inf[k] != null ? inf[k] : T.info[k].default); else a.style.removeProperty('--' + k); });
			const off = inf.show === false;
			a.hidden = off && pv;
			a.classList.toggle('is-studio-hidden', off && !pv);
			if (v.W.Scrim.guard) v.W.Scrim.guard(v.hero);
		}
		function setInfo(k, v) {
			const inf = st.doc.info;
			if (v === '' || v == null || (k === 'show' && v === true) || (k === 'place' && v === 'auto') || ((k === 'at' || k === 'dur') && !(v > 0))) delete inf[k]; else inf[k] = v;
			if (k === 'place' && v === 'auto') { delete inf.x; delete inf.y; delete inf.w; }
			st.markDirty();
			applyInfo();
			if (k === 'show') tl.render();
			if (k === 'at' || k === 'dur') { mountSoon(); tl.render(); }
		}
		const phoneCanvas = () => !!(W && W.matchMedia && W.matchMedia(STACKED).matches); /* the stacked hero: card in its own row */
		/* The stage's safe area: the box cue and info positions are % of. */
		function safeBox() {
			const sg = hero.querySelector('[data-scrim-stage]'), r = sg.getBoundingClientRect(), cs = W.getComputedStyle(sg);
			const pl = parseFloat(cs.paddingLeft), pr = parseFloat(cs.paddingRight), pt = parseFloat(cs.paddingTop), pb = parseFloat(cs.paddingBottom);
			return { left: r.left + pl, top: r.top + pt, width: r.width - pl - pr, height: r.height - pt - pb };
		}
		/* First drag of an automatically placed card: pin it where it is now. */
		function pinInfo() {
			const inf = st.doc.info;
			if (inf.place === 'custom') return;
			const a = infoEl(), b = safeBox(), r = a.getBoundingClientRect(), lift = parseFloat(a.getAttribute('data-lift') || 0);
			inf.place = 'custom';
			inf.x = r1(clamp((r.left - b.left) / b.width * 100, 0, 100));
			inf.y = r1(clamp((r.top + lift - b.top) / b.height * 100, 0, 100));
			inf.w = r1(clamp(r.width / b.width * 100, T.info.w.min, 100));
			applyInfo();
		}
		function ctl() { return heroApi && heroApi.player(); }
		function now() {
			if (st.scrub != null) {
				const c = ctl(), t = c ? c.time() : st.scrub;
				if (performance.now() < st.scrubUntil && Math.abs(t - st.scrub) > 0.4) return st.scrub;
				st.scrub = null;
			}
			const c = ctl();
			return c ? c.time() : 0;
		}
		function seek(t, live) {
			st.scrub = t;
			st.scrubUntil = performance.now() + 1500;
			const c = ctl();
			if (c && c.seek) c.seek(t);
		}
		function toggle() {
			st.paused = !st.paused;
			if (heroApi) heroApi.setPaused(st.paused);
			playBtn.textContent = st.paused ? '▶' : '❚❚';
			playBtn.setAttribute('aria-label', st.paused ? 'Play' : 'Pause');
		}

		/* Drag / resize cues inside the canvas. */
		let drag = null;
		function onCanvasDown(e) {
			if (st.preview || !entry) return;
			const knob = e.target.closest && e.target.closest('.sst-knob');
			const onInfo = knob ? st.sel === 'info' : e.target.closest && e.target.closest('.scrim-pane--info');
			if (onInfo) {
				e.preventDefault();
				if (st.sel !== 'info') select('info');
				if (phoneCanvas()) return; /* phones: the card always spans the bottom */
				/* Framed (YouTube) stages: the card sits in the band below the video, so only its width can change. */
				if (entry.framed && !knob) { bandHint(); return; }
				const lift = parseFloat(infoEl().getAttribute('data-lift') || 0);
				drag = { info: true, knob: !!knob, x: e.clientX, y: e.clientY, lr: safeBox(), moved: false, lift, org: rectOf(infoEl()) };
				D.addEventListener('pointermove', onCanvasMove);
				D.addEventListener('pointerup', onCanvasUp, { once: true });
				return;
			}
			const wrap = knob ? entry.cues[st.sel] && entry.cues[st.sel].wrap : e.target.closest && e.target.closest('.scrim-cue');
			if (!wrap) { if (!e.target.closest('.scrim-pane, .scrim-hero-controls')) select(-1); return; }
			e.preventDefault();
			const i = +wrap.getAttribute('data-cue');
			if (i !== st.sel) select(i);
			const c = st.doc.cues[i];
			const pl = Scrim.placement(c, lay());
			/* In the band below the video (phones, and every screen of a framed YouTube stage) panes are placed
			   automatically: dragging them used to move them about on top of the band's own layout (1.21.0). */
			if ((entry.cues[i] && entry.cues[i].flow) || pl.flow || pl.hide) { if (entry.framed) bandHint(); return; }
			const lr = entry.layer.getBoundingClientRect();
			drag = { i, c, wrap, knob: !!knob, x: e.clientX, y: e.clientY, cx: pl.x, cy: pl.y, cw: pl.w, lr, moved: false, tgt: null, org: rectOf(wrap) };
			D.addEventListener('pointermove', onCanvasMove);
			D.addEventListener('pointerup', onCanvasUp, { once: true });
		}
		function onCanvasMove(e) {
			if (!drag) return;
			const dx = (e.clientX - drag.x) / drag.lr.width * 100, dy = (e.clientY - drag.y) / drag.lr.height * 100;
			if (Math.abs(e.clientX - drag.x) + Math.abs(e.clientY - drag.y) > 2) drag.moved = true;
			if (!drag.moved) return;
			if (drag.info) {
				const inf = st.doc.info;
				if (drag.cx == null) { pinInfo(); drag.cx = inf.x; drag.cy = inf.y; drag.cw = inf.w; }
				if (drag.knob) inf.w = r1(clamp(drag.cw + dx, T.info.w.min, 100));
				else { inf.x = r1(clamp(drag.cx + dx, 0, 100)); inf.y = r1(clamp(drag.cy + dy, 0, 100)); }
				applyInfo();
				snap(e, infoEl(), inf, 'tl', T.info.w.min, applyInfo);
				return;
			}
			const c = drag.c;
			if (!drag.tgt) drag.tgt = posTarget(c);
			const t = drag.tgt;
			if (drag.knob) {
				const a = c.anchor || 'tl', sign = a === 'tr' || a === 'br' ? -1 : 1, f = a === 'c' ? 2 : 1;
				t.w = r1(clamp(drag.cw + sign * f * dx, 1, 100));
				drag.wrap.style.width = t.w + '%';
			} else {
				t.x = r1(clamp(drag.cx + dx, 0, 100));
				t.y = r1(clamp(drag.cy + dy, 0, 100));
				drag.wrap.style.left = t.x + '%';
				drag.wrap.style.top = t.y + '%';
			}
			snap(e, drag.wrap, t, c.anchor || 'tl', 1, () => { drag.wrap.style.left = t.x + '%'; drag.wrap.style.top = t.y + '%'; drag.wrap.style.width = t.w + '%'; });
		}
		const rectOf = (el) => { const r = el.getBoundingClientRect(); return { left: r.left, top: r.top, right: r.right, bottom: r.bottom, width: r.width, height: r.height }; };
		let hinted = false;
		function bandHint() {
			if (hinted) return;
			hinted = true;
			toast((PROV_NAME[st.doc.video.provider] || 'Its host') + ' allows nothing over its player, so on this stage the info card and the panes sit in the band below the video, laid out automatically. Drag the info card’s handle to change its width.');
		}
		/* The page in a preview scrolls like the real one (1.21.0, Keith 2026-12-13: an info card below the video
		   was "getting trimmed on the bottom in the stage editor, so resizing handles may be trimmed as well").
		   The screen keeps its real size, because the page's layout depends on the screen's height; instead the
		   preview scrolls to keep what you select, its label and its handles in sight. */
		function scrollCanvasTo(dy) { const se = D && D.scrollingElement; if (se && dy) se.scrollBy({ top: dy, behavior: 'smooth' }); }
		function reveal() {
			requestAnimationFrame(() => {
				if (!entry || !W) return;
				const el = st.sel === 'info' ? infoEl() : entry.cues[st.sel] && entry.cues[st.sel].wrap;
				if (!el || el.hidden) return;
				const r = el.getBoundingClientRect(), zf = Math.min(3, 1 / (act.k || 1)), top = 44 * zf, bot = 20 * zf, H = W.innerHeight;
				if (r.bottom + bot > H) scrollCanvasTo(Math.min(r.bottom + bot - H, r.top - top));
				else if (r.top - top < 0) scrollCanvasTo(r.top - top);
			});
		}
		/* Drag guides (1.16.0, Keith: "Clicking and dragging should include guides to preview
		   drop zones as objects are dragged to different positions"): the area a pane can sit
		   in, its center lines and where the pane started; a line lights up when an edge or the
		   middle of the pane lines up with the area, another pane or the top of the captions,
		   and the pane snaps to it. Hold Alt to place it freely. */
		function guideLines() {
			const lr = drag.lr, xs = [], ys = [];
			const add = (r, kind) => { xs.push([r.left, kind], [r.left + r.width / 2, kind], [r.right, kind]); ys.push([r.top, kind], [r.top + r.height / 2, kind], [r.bottom, kind]); };
			add(lr, 'area');
			entry.cues.forEach((q) => { if (q.wrap === drag.wrap || q.wrap.hidden) return; const r = q.wrap.getBoundingClientRect(); if (r.width && r.height) add(r, 'pane'); });
			const ia = infoEl();
			if (ia && !drag.info && !ia.hidden) add(ia.getBoundingClientRect(), 'pane');
			const z = effCaptions() !== 'off' ? W.Scrim.captions.zone(hero, true) : null;
			if (z) ys.push([z.top, 'captions']);
			return { xs, ys };
		}
		function nearest(edges, lines, th) {
			let best = null;
			edges.forEach((e) => lines.forEach(([g, kind]) => { const d = g - e; if (Math.abs(d) <= th && (!best || Math.abs(d) < Math.abs(best.d))) best = { d, g, kind }; }));
			return best;
		}
		/* el: the element being dragged; t: its x/y/w (% of drag.lr); redraw: applies t. */
		function snap(e, el, t, anchor, minW, redraw) {
			const G = guideLines(), lr = drag.lr, th = 7 / (act.k || 1);
			let r = el.getBoundingClientRect(), sx = null, sy = null;
			if (!e.altKey) {
				if (drag.knob) {
					if (anchor !== 'c') {
						const right = !['tr', 'br'].includes(anchor);
						sx = nearest([right ? r.right : r.left], G.xs, th);
						if (sx) t.w = r1(clamp(t.w + (right ? sx.d : -sx.d) / lr.width * 100, minW, 100));
					}
				} else {
					sx = nearest([r.left, r.left + r.width / 2, r.right], G.xs, th);
					sy = nearest([r.top, r.top + r.height / 2, r.bottom], G.ys, th);
					if (sx) t.x = r1(clamp(t.x + sx.d / lr.width * 100, 0, 100));
					if (sy) t.y = r1(clamp(t.y + sy.d / lr.height * 100, 0, 100));
				}
				if (sx || sy) { redraw(); r = el.getBoundingClientRect(); }
			}
			drag.read = drag.knob ? 'width ' + t.w + '%' : 'x ' + t.x + '% · y ' + t.y + '%';
			const g = act.guideEl;
			if (!g) return;
			g.textContent = '';
			guideBox(g, 'sst-g-area', lr, drag.info ? 'Card area' : 'Video area');
			guideBox(g, 'sst-g-mid is-v', { left: lr.left + lr.width / 2, right: lr.left + lr.width / 2, top: lr.top, bottom: lr.bottom });
			guideBox(g, 'sst-g-mid is-h', { left: lr.left, right: lr.right, top: lr.top + lr.height / 2, bottom: lr.top + lr.height / 2 });
			if (drag.org) guideBox(g, 'sst-g-ghost', drag.org, 'Start');
			if (sx) guideBox(g, 'sst-g-snap is-v', { left: sx.g, right: sx.g, top: Math.min(lr.top, r.top), bottom: Math.max(lr.bottom, r.bottom) });
			if (sy) guideBox(g, 'sst-g-snap is-h' + (sy.kind === 'captions' ? ' is-cc' : ''), { left: Math.min(lr.left, r.left), right: Math.max(lr.right, r.right), top: sy.g, bottom: sy.g }, sy.kind === 'captions' ? 'Top of the captions' : null);
		}
		function guideBox(g, cls, r, label) {
			const d = g.ownerDocument.createElement('div');
			d.className = cls;
			Object.assign(d.style, { left: r.left + 'px', top: r.top + 'px', width: Math.max(0, r.right - r.left) + 'px', height: Math.max(0, r.bottom - r.top) + 'px' });
			if (label) d.setAttribute('data-label', label);
			g.append(d);
		}
		function clearGuides() { views.forEach((v) => { if (v.guideEl) v.guideEl.textContent = ''; }); }
		/* Dragging a pane in from the Panes list: show where it will land. */
		function dropPreview(p) {
			const g = act.guideEl;
			if (!entry || !g) return;
			const lr = entry.layer.getBoundingClientRect(), L = lay();
			const over = p.px >= lr.left && p.px <= lr.right && p.py >= lr.top && p.py <= lr.bottom;
			g.textContent = '';
			guideBox(g, 'sst-g-area' + (over ? ' is-on' : ''), lr, 'Over the video');
			if (L === 'phone' && !over) {
				const sr = hero.querySelector('[data-scrim-stage]').getBoundingClientRect();
				guideBox(g, 'sst-g-band', sr, W.innerWidth > W.innerHeight ? 'Beside the video' : 'Below the video');
				return;
			}
			const x = clamp((p.px - lr.left) / lr.width * 100, 0, 95), y = clamp((p.py - lr.top) / lr.height * 100, 0, 95), w = L === 'phone' ? 60 : 32;
			const left = lr.left + x / 100 * lr.width, top = lr.top + y / 100 * lr.height, wid = Math.min(w / 100 * lr.width, lr.right - left);
			guideBox(g, 'sst-g-drop', { left, top, right: left + wid, bottom: top + Math.max(48, wid * 0.42) }, 'Drops here');
		}
		function onCanvasUp() {
			D.removeEventListener('pointermove', onCanvasMove);
			clearGuides();
			if (drag && drag.moved) { st.markDirty(); if (!drag.info) mount(); renderInspector(); renderLayoutBar(); }
			drag = null;
		}

		/* Drop a pane from the library onto the video. */
		views.forEach((v) => {
			const cat = v.catcher;
			const point = (e) => { const fr = v.iframe.getBoundingClientRect(), k = v.k || 1; return { px: (e.clientX - fr.left) / k, py: (e.clientY - fr.top) / k }; };
			cat.addEventListener('dragover', (e) => { if (v !== act || ![...e.dataTransfer.types].includes('text/scrim-pane')) return; e.preventDefault(); cat.classList.add('is-over'); dropPreview(point(e)); });
			cat.addEventListener('dragleave', () => { cat.classList.remove('is-over'); clearGuides(); });
			cat.addEventListener('drop', (e) => {
				e.preventDefault();
				cat.classList.remove('is-over');
				clearGuides();
				document.body.classList.remove('sst-dragging-pane');
				const pid = +e.dataTransfer.getData('text/scrim-pane');
				if (!pid || !entry || v !== act) return;
				const { px, py } = point(e);
				const lr = entry.layer.getBoundingClientRect();
				const pos = { x: r1(clamp((px - lr.left) / lr.width * 100, 0, 95)), y: r1(clamp((py - lr.top) / lr.height * 100, 0, 95)) };
				const L = lay(), over = px >= lr.left && px <= lr.right && py >= lr.top && py <= lr.bottom;
				/* Desktop takes the drop point; another layout gets it as its own position too
				   (on a phone only when dropped over the video; elsewhere it goes below it). */
				if (L !== 'desktop' && (L !== 'phone' || over)) pos.layouts = { [L]: { x: pos.x, y: pos.y, w: L === 'phone' ? 60 : 32 } };
				addCue(pid, pos);
			});
		});

		/* The x/y/w a drag writes to: the cue itself on desktop, else that layout's own
		   position (made from where the cue shows now). */
		function posTarget(c) {
			const L = lay();
			if (L === 'desktop') return c;
			const p = Scrim.placement(c, L);
			c.layouts = c.layouts || {};
			if (!c.layouts[L] || c.layouts[L].x == null) c.layouts[L] = { x: p.x != null ? p.x : 4, y: p.y != null ? p.y : 6, w: p.w != null ? p.w : 60 };
			return c.layouts[L];
		}
		/* mode: 'base' (same as desktop / below the video on phones), 'own', 'hide' */
		function setPlacement(c, L, mode) {
			c.layouts = c.layouts || {};
			if (mode === 'hide') c.layouts[L] = { hide: true };
			else if (mode === 'own') {
				const p = Scrim.placement(Object.assign({}, c, { layouts: {} }), L);
				c.layouts[L] = L === 'phone' ? { x: 4, y: 6, w: 60 } : { x: p.x, y: p.y, w: p.w };
			} else delete c.layouts[L];
			if (L === 'phone') delete c.small;
			if (!Object.keys(c.layouts).length) delete c.layouts;
			st.markDirty();
			mount();
			renderInspector();
			renderLayoutBar();
			tl.render();
		}
		function addCue(pid, pos) {
			const c = Object.assign(newCue(pid, now()), pos || {});
			st.doc.cues.push(c);
			st.markDirty();
			mount();
			select(st.doc.cues.length - 1);
		}
		function select(i, jump) {
			st.sel = i;
			const c = st.doc.cues[i], w = i === 'info' ? st.doc.info : c; /* a timed info card jumps into its window too (1.31.0) */
			if (w && jump) {
				const at = +w.at || 0, t = now(), end = w.dur > 0 ? at + +w.dur : Infinity;
				if (t < at || t >= end) seek(at + 0.05);
			}
			tl.render();
			renderInspector();
			if (i === 'info') panels.reveal('info'); else if (c) panels.reveal('selection');
			if (i === 'info' || c) reveal();
		}
		function removeSel() {
			if (st.sel === 'info') {
				if (st.doc.info.show === false) return;
				setInfo('show', false);
				renderInspector();
				toast('Info card hidden. Turn it back on with “Show the info card”.');
				return;
			}
			if (st.sel < 0) return;
			st.doc.cues.splice(st.sel, 1);
			st.sel = -1;
			st.markDirty();
			mount();
			tl.render();
			renderInspector();
		}

		/* ---- per-frame: playhead, selection box, caption zone, warnings ---- */
		let raf = 0, lastWarn = '';
		function clip(a, b) { return a && b && Math.min(a.right, b.right) > Math.max(a.left, b.left) && Math.min(a.bottom, b.bottom) > Math.max(a.top, b.top); }
		function frame() {
			raf = requestAnimationFrame(frame);
			const c = ctl();
			if (c && c.duration && c.duration() > 0 && Math.abs((st.dur || 0) - c.duration()) > 0.5) { st.dur = c.duration(); tl.render(); }
			const t = now();
			timeOut.textContent = fmt(t) + (st.dur ? ' / ' + fmt(st.dur) : '');
			tl.tick();
			if (!entry || !hero || !selBox) return;
			/* Hover (1.16.0, Keith: "Hover effect should be more apparent, with a pulsing glow
			   effect on hover"): a glowing frame and the pane's name on what a click selects. */
			const hv = act.hoverEl;
			if (hv) {
				let tg = !st.preview && !drag && act.hover && act.hover.isConnected ? act.hover : null;
				const isInfo = tg && tg.classList.contains('scrim-pane--info');
				if (tg && (isInfo ? st.sel === 'info' : +tg.getAttribute('data-cue') === st.sel)) tg = null;
				hv.hidden = !tg;
				if (tg) {
					const r = tg.getBoundingClientRect();
					Object.assign(hv.style, { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' });
					const c = !isInfo && st.doc.cues[+tg.getAttribute('data-cue')];
					hv.firstChild.textContent = (isInfo ? 'Info card' : c ? cueLabel(c) : 'Pane') + ' · click to select';
				}
			}
			const reading = drag && drag.moved && drag.read ? ' · ' + drag.read : '';
			const ccOn = effCaptions() !== 'off';
			const z = ccOn ? W.Scrim.captions.zone(hero, true) : null;
			warnings = entry.cues.map((q) => !q.wrap.hidden && clip(z, q.wrap.getBoundingClientRect()));
			fitWarn = fitCheck(entry.cues[st.sel]);
			const sig = warnings.join() + '|' + (fitWarn ? fitWarn.sig : '');
			if (sig !== lastWarn) { lastWarn = sig; tl.render(); renderWarn(); }
			const ia = st.sel === 'info' && !st.preview && infoEl();
			if (ia) {
				const r = ia.getBoundingClientRect();
				Object.assign(selBox.style, { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' });
				selBox.hidden = false;
				selBox.classList.remove('is-warn');
				selBox.firstChild.textContent = 'Info card' + (st.doc.info.show === false ? ' · hidden' : '') + (phoneCanvas() ? ' · placed automatically on this screen' : entry.framed && !reading ? ' · drag the handle to set its width' : '') + reading;
				selBox.lastChild.className = 'sst-knob sst-knob--r';
				selBox.lastChild.hidden = phoneCanvas();
			}
			const q = !ia && !st.preview && entry.cues[st.sel];
			const hit = q && warnings[st.sel];
			if (ia) { /* drawn above */ } else if (q && !q.wrap.hidden) {
				const r = q.wrap.getBoundingClientRect();
				Object.assign(selBox.style, { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' });
				selBox.hidden = false;
				selBox.classList.toggle('is-warn', !!hit);
				const L = lay(), pl = Scrim.placement(st.doc.cues[st.sel], L);
				selBox.firstChild.textContent = cueLabel(st.doc.cues[st.sel]) + (q.flow ? (entry.framed ? ' · in the band below the video, placed automatically' : ' · below the video (phones)') : pl.flow ? ' · below the video (phones)' : L !== 'desktop' ? (pl.own ? ' · ' + LAYOUT_NAMES[L].toLowerCase() + ' position' : ' · desktop position') : '') + (hit ? ' · over captions' : '') + reading;
				const kn = selBox.lastChild, right = !['tr', 'br'].includes(st.doc.cues[st.sel].anchor);
				kn.className = 'sst-knob ' + (right ? 'sst-knob--r' : 'sst-knob--l');
				kn.hidden = !!(pl.flow || q.flow);
			} else selBox.hidden = true;
			const mo = act.moreEl;
			if (mo) mo.hidden = st.preview || !!drag || hero.getBoundingClientRect().bottom <= W.innerHeight + 2;
			const showZone = z && !st.preview && (st.zone || drag || hit);
			zoneEl.hidden = !showZone;
			if (showZone) { Object.assign(zoneEl.style, { left: z.left + 'px', top: z.top + 'px', width: z.right - z.left + 'px', height: z.bottom - z.top + 'px' }); zoneEl.classList.toggle('is-hit', !!hit); }
		}
		raf = requestAnimationFrame(frame);

		/* Text that had to shrink to fit its box, or reads too small (1.20.0). Keith,
		   2026-12-13: "design the overlays themselves to help users avoid design errors ...
		   make it easy for users to design attractive and readable displays". Text never gets
		   cut off now (it shrinks to fit), so Studio says when it shrank a lot or ends up
		   small for the screen, and offers to make the pane bigger. */
		let fitWarn = null;
		function fitCheck(q) {
			if (!q || q.wrap.hidden || !hero) return null;
			const hr = hero.getBoundingClientRect(), phone = lay() === 'phone';
			const ref = phone ? hr.width * 0.032 : hr.height * 0.016; /* about 12-13px on a real screen */
			const shrunk = [], small = [];
			q.wrap.querySelectorAll('.scrim-text').forEach((tx) => {
				const words = (tx.textContent || '').trim();
				if (!words) return;
				const k = parseFloat(tx.getAttribute('data-fit') || '1');
				const px = parseFloat(getComputedStyle(tx).fontSize) || 0;
				if (px < ref) small.push(words);
				else if (k < 0.75) shrunk.push({ words, pct: Math.round(k * 100) });
			});
			if (!shrunk.length && !small.length) return null;
			return { shrunk, small, sig: shrunk.map((x) => x.words + x.pct).join() + '/' + small.join() };
		}
		function cut(t) { return t.length > 40 ? t.slice(0, 38) + '…' : t; }

		/* ---- inspector ---- */
		const warnBox = h('div.sst-warnbox');
		function renderWarn() {
			warnBox.textContent = '';
			const c = st.doc.cues[st.sel];
			if (c && fitWarn) {
				const f = fitWarn, L = lay(), pl = Scrim.placement(c, L);
				const bigger = () => { const t = posTarget(c); t.w = r1(Math.min(100, (t.w || 30) * 1.25)); st.markDirty(); mount(); renderInspector(); renderLayoutBar(); };
				warnBox.append(h('div.sst-warn.sst-warn--fit', { role: 'status' },
					h('strong', { text: f.small.length ? 'Some text is too small to read here.' : 'Text shrank to fit this pane.' }),
					f.small.length ? h('p', { text: '“' + f.small.map(cut).join('”, “') + '” shows very small on ' + LAYOUT_NAMES[L].toLowerCase() + ' screens. Make the pane bigger, or use fewer words.' }) : null,
					f.shrunk.length ? h('p', { text: f.shrunk.map((x) => '“' + cut(x.words) + '” shows at ' + x.pct + '% of its size').join('; ') + ', because the words are longer than their box. Nothing is cut off, but bigger boxes or fewer words read better.' }) : null,
					!pl.flow ? h('div.sst-row', {}, h('button.sst-btn', { type: 'button', text: 'Make the pane bigger', onclick: bigger })) : null));
			}
			if (!c || !warnings[st.sel]) return;
			const g = effGuard(c);
			warnBox.append(h('div.sst-warn', { role: 'status' },
				h('strong', { text: g === 'move' ? 'This pane is over the captions area.' : 'This pane covers the captions.' }),
				h('p', { text: g === 'move' ? 'Visitors see it lifted clear of the captions while they show, if there is room above. Keep captions readable for everyone who needs them.' : 'Viewers who rely on captions will not be able to read them under this pane.' }),
				h('div.sst-row', {},
					g !== 'move' ? h('button.sst-btn', { type: 'button', text: 'Move clear of captions', onclick: () => { c.ccGuard = 'move'; st.markDirty(); renderInspector(); } }) : null,
					g !== 'allow' ? h('button.sst-btn.is-ghost', { type: 'button', text: 'Keep it here anyway', onclick: () => { c.ccGuard = 'allow'; st.markDirty(); renderInspector(); } }) : null,
					h('button.sst-btn.is-ghost', { type: 'button', text: 'Turn captions off for this video', onclick: () => { if (!window.confirm('Turn captions off for this video? Viewers can still turn them on with the CC button.')) return; st.doc.captions = 'off'; st.markDirty(); loadCanvas(); renderInspector(); } }))));
		}
		/* The panels' contents. Video and Captions are built once; the rest follow the stage. */
		const vTitle = h('span', { text: vid }), vDraft = h('p.sst-note.is-hint', { text: 'This stage is a draft. Set it to “Live on the site” and save to show it on this video.' });
		vThumb = h('img', { src: thumb(vk), alt: '' });
		put(pVideo, h('div.sst-video', {}, vThumb, vTitle), vDraft,
			framed ? h('p.sst-note.is-hint.sst-framed-note', { text: 'Framed: ' + (PROV_NAME[doc.video.provider] || 'Its host') + ' does not allow anything over its player, so on the site every pane here shows in the band beside the video, one at a time. Positions you set only matter for a Scrim video (a file this site plays itself).' })
				: h('p.sst-note.sst-framed-note', { text: 'Scrim video: played by this site, so panes can sit over the picture.' }));
		const capSpec = Object.assign({}, T.stage.captions, { optionLabels: { inherit: 'Site setting (' + human(B.site.captions || 'on') + ')', on: 'Always on', viewer: 'Viewer’s YouTube setting', off: 'Off' } });
		put(pCaptions, control(capSpec, st.doc.captions, (v) => { st.doc.captions = v; st.markDirty(); loadCanvas(); }, 'captions'),
			h('p.sst-note', { text: 'Panes over the captions area are flagged. The site setting for panes over captions is “' + (B.site.ccGuard === 'allow' ? 'leave in place' : 'move clear') + '”; each cue can override it.' }));
		function renderInspector() {
			vTitle.textContent = st.vtitle || vid;
			vDraft.hidden = st.status !== 'draft';
			pCues.textContent = '';
			put(pCues, st.doc.cues.length ? h('ol.sst-cuelist', {}, st.doc.cues.map((q, i) => h('li', {}, h('button' + (i === st.sel ? '.is-on' : ''), { type: 'button', onclick: () => select(i, true) }, h('strong', { text: cueLabel(q) }), h('small', { text: fmt(q.at) + (q.dur > 0 ? ' – ' + fmt(q.at + q.dur) : ' → end') }))))) : h('p.sst-note', { text: 'No cues yet. Add a pane at the playhead, or drag one from the Library onto the video.' }));
			renderInfoInspector();
			renderFx();
			pSel.textContent = '';
			if (st.sel === 'info') { put(pSel, h('p.sst-note', { text: 'The info card is selected. Its settings are in the Info card panel.' }), h('div.sst-row', {}, h('button.sst-btn.is-ghost', { type: 'button', text: 'Show the Info card panel', onclick: () => panels.reveal('info') }))); return; }
			const c = st.doc.cues[st.sel];
			if (!c) { put(pSel, h('p.sst-note', { text: 'Select a pane on the video, in Cues or on the timeline to set it up here.' })); return; }
			const set = (k, re) => (v) => { c[k] = v; st.markDirty(); if (re !== false) mountSoon(); if (k === 'at' || k === 'dur') tl.render(); };
			const paneSel = h('select', { onchange: (e) => { c.pane = +e.target.value; st.markDirty(); mount(); tl.render(); renderInspector(); } },
				typeof c.pane !== 'number' ? h('option', { value: '', selected: true, text: 'Inline pane' }) : null,
				[...store.panes.values()].map((p) => h('option', { value: p.id, selected: p.id === c.pane ? true : null, text: p.title + (p.status === 'draft' ? ' (draft)' : '') })));
			const F = (k) => control(T.cue[k], c[k], set(k), k);
			put(pSel,
				section('Pane', h('div.sst-field', {}, h('label', { text: 'Shows' }), paneSel),
					h('div.sst-row', {}, typeof c.pane === 'number' ? h('button.sst-btn.is-ghost', { type: 'button', text: 'Edit this pane', onclick: () => open('pane', c.pane) }) : null),
					isDraft(c) ? h('p.sst-note.is-hint', { text: 'This pane is a draft, so visitors won’t see it. Set it to “Ready to use” in the pane.' }) : null),
				warnBox,
				section('Timing', h('div.sst-grid2', {}, F('at'), F('dur')), h('div.sst-row', {}, h('button.sst-btn.is-ghost', { type: 'button', text: 'Start at playhead', onclick: () => { c.at = r1(now()); st.markDirty(); mount(); tl.render(); renderInspector(); } }), h('button.sst-btn.is-ghost', { type: 'button', text: 'End at playhead', onclick: () => { const t = now(); if (t > c.at) { c.dur = r1(t - c.at); st.markDirty(); mount(); tl.render(); renderInspector(); } } }))),
				positionSection(c, F),
				section('Motion', F('play'), h('p.sst-note', { text: 'In: ' + (Scrim.transitions[c.enter || 'flip'] || {}).label + ' · Out: ' + (Scrim.transitions[c.exit || 'fade'] || {}).label + '. ' }, h('button.sst-linkbtn', { type: 'button', text: 'Transitions…', onclick: () => panels.reveal('transitions') }))),
				section('Captions', control(Object.assign({}, T.cue.ccGuard, { optionLabels: { inherit: 'Site setting (' + (B.site.ccGuard === 'allow' ? 'leave in place' : 'move clear') + ')', move: 'Move clear of captions', allow: 'Leave it over captions' } }), c.ccGuard, set('ccGuard', false), 'ccGuard')),
				h('div.sst-row.sst-insp-foot', {},
					h('button.sst-btn.is-ghost', { type: 'button', text: 'Duplicate', onclick: () => { const d = clone(c); d.at = r1((c.dur > 0 ? c.at + c.dur : c.at + 4)); st.doc.cues.push(d); st.markDirty(); mount(); select(st.doc.cues.length - 1, true); } }),
					h('button.sst-btn.is-ghost.is-danger', { type: 'button', text: 'Remove cue', onclick: () => removeSel() })));
			renderWarn();
		}
		const mountSoon = debounce(mount, 150);
		/* The info card's transition settings, with its defaults (no In or Out). */
		function infoFx() { const inf = st.doc.info; return Object.assign({}, inf, { enter: inf.enter || 'none', exit: inf.exit || 'none' }); }
		/* How long a bar's In or Out ramp is on the timeline, in seconds (0: none). */
		function ramp(c, way) { const tm = Scrim.fxTiming(Object.assign({ enter: 'flip', exit: 'fade' }, c), way); return tm.dur; }

		/* Transitions panel (1.31.0, Keith 2026-12-21: "Transitions should get their own
		   context-aware panels, displaying whichever controls are needed for that transition.
		   We can start with the fade transition"). For the selected cue or the info card: In and
		   Out, each a transition and only the settings that transition takes (Scrim.transitions). */
		function renderFx() {
			pFx.textContent = '';
			const isInfo = st.sel === 'info', c = isInfo ? st.doc.info : st.doc.cues[st.sel];
			if (!c) { put(pFx, h('p.sst-note', { text: 'Select a pane or the info card to set how it comes in and goes out.' })); return; }
			const eff = isInfo ? infoFx() : Object.assign({ enter: 'flip', exit: 'fade' }, c);
			const change = () => { st.markDirty(); mountSoon(); tl.render(); renderFx(); };
			const setK = (k, v, dflt) => { if (v == null || v === dflt) delete c[k]; else c[k] = v; change(); };
			const way = (w) => {
				const nk = w === 'in' ? 'enter' : 'exit', dk = w === 'in' ? 'enterDur' : 'exitDur', ek = w === 'in' ? 'enterEase' : 'exitEase';
				const name = eff[nk], TR = Scrim.transitions[name] || Scrim.transitions.none, tm = Scrim.fxTiming(eff, w), own = TR[w] || {};
				const pick = h('select', { 'aria-label': (w === 'in' ? 'In' : 'Out') + ' transition', onchange: (e) => setK(nk, e.target.value, isInfo ? 'none' : null) },
					Object.keys(Scrim.transitions).map((k) => h('option', { value: k, selected: k === name ? true : null, text: Scrim.transitions[k].label })));
				const kids = [h('div.sst-field', {}, h('label', { text: 'Transition' }), pick)];
				if (TR.params.indexOf('dur') >= 0) {
					const num = h('input', { type: 'number', min: 0.05, max: 10, step: 0.05, value: tm.dur, 'aria-label': 'Length in seconds', onchange: (e) => { const v = +e.target.value; if (v > 0) setK(dk, Math.round(clamp(v, 0.05, 10) * 100) / 100); } });
					const sl = h('input', { type: 'range', min: 0.05, max: 3, step: 0.05, value: Math.min(3, tm.dur), 'aria-label': 'Length', oninput: (e) => { num.value = e.target.value; }, onchange: (e) => setK(dk, +e.target.value) });
					kids.push(h('div.sst-field', {}, h('label', { text: 'Length (seconds)' }), h('div.sst-fxlen', {}, sl, num)),
						c[dk] > 0 ? h('button.sst-linkbtn', { type: 'button', text: 'Back to the ' + TR.label.toLowerCase() + '’s own (' + own.dur + ' s)', onclick: () => setK(dk, null) }) : null);
				}
				if (TR.params.indexOf('ease') >= 0) {
					const names = { auto: 'Standard (' + ({ out: 'ease out', 'in': 'ease in', inout: 'ease in and out', linear: 'linear' })[own.ease] + ')', out: 'Ease out: fast, then settles', 'in': 'Ease in: slow, then speeds up', inout: 'Ease in and out', linear: 'Linear: steady' };
					kids.push(h('div.sst-field', {}, h('label', { text: 'Easing' }), h('select', { onchange: (e) => setK(ek, e.target.value, 'auto') },
						Object.keys(names).map((k) => h('option', { value: k, selected: k === (c[ek] || 'auto') ? true : null, text: names[k] })))));
				}
				if (name === 'none') kids.push(h('p.sst-note', { text: w === 'in' ? 'Appears at once.' : 'Goes at once.' }));
				return section(w === 'in' ? 'In' : 'Out', kids);
			};
			put(pFx,
				h('p.sst-note', { text: (isInfo ? 'Info card' : cueLabel(c)) + '. The timeline shows each In and Out as a ramp on the bar. Press Preview (P) to see them as visitors do.' }),
				way('in'),
				!(c.dur > 0) && !(isInfo && !Scrim.infoTimed(c)) ? h('p.sst-note', { text: 'It shows to the end of the video, so Out runs only if you give it an end (drag the end of its bar).' }) : null,
				way('out'),
				isInfo && !Scrim.infoTimed(c) ? h('p.sst-note.is-hint', { text: 'The card shows for the whole video, so In and Out never run. Set when it starts or ends in the Info card panel, or drag its bar on the timeline.' }) : null);
		}

		/* Position, for the layout on screen; plus where the cue goes on the other layouts. */
		function positionSection(c, F) {
			const L = lay(), p = Scrim.placement(c, L), o = c.layouts && c.layouts[L];
			const own = (k) => control(T.cue[k], o[k], (v) => { o[k] = v; st.markDirty(); mountSoon(); }, k);
			const seg = (opts) => h('div.sst-seg', { role: 'group' }, opts.map(([mode, label, on]) => h('button.sst-segbtn' + (on ? '.is-on' : ''), { type: 'button', 'aria-pressed': on ? 'true' : 'false', text: label, onclick: () => { if (!on) setPlacement(c, L, mode); } })));
			const name = LAYOUT_NAMES[L];
			let body;
			if (L === 'desktop') {
				body = [h('div.sst-grid3', {}, F('x'), F('y'), F('w')), F('anchor'),
					h('p.sst-note', { text: 'Desktop is the starting point. Tablet and widescreen use it unless you place the cue there; phones put it below the video unless you place it over the video.' })];
			} else if (L === 'phone') {
				body = [seg([['base', 'Below the video', !!p.flow], ['own', 'Over the video', !!p.own], ['hide', 'Hidden', !!p.hide]]),
					p.own ? h('div.sst-grid3', {}, own('x'), own('y'), own('w')) : null,
					h('p.sst-note', { text: p.flow ? 'On phones the video sits on top and this pane shows in the band below it, one pane at a time. Nothing covers the picture.' : p.own ? 'Placed over the video on phones (% of the video). Drag it on the canvas to move it.' : 'Not shown on phones.' })];
			} else {
				body = [seg([['base', 'Same as desktop', !p.own && !p.hide], ['own', 'Own position', !!p.own], ['hide', 'Hidden', !!p.hide]]),
					p.own ? h('div.sst-grid3', {}, own('x'), own('y'), own('w')) : null,
					h('p.sst-note', { text: p.hide ? 'Not shown on ' + name.toLowerCase() + ' screens.' : p.own ? 'Its own position on ' + name.toLowerCase() + ' screens. Dragging it on the canvas changes only this layout.' : 'Uses the desktop position. Drag it on the canvas to give ' + name.toLowerCase() + ' screens their own.' })];
			}
			const others = Object.keys(LAYOUT_NAMES).filter((k) => k !== L).map((k) => {
				const q = Scrim.placement(c, k);
				return h('button.sst-lchip', { type: 'button', title: 'Show the ' + LAYOUT_NAMES[k] + ' layout', onclick: () => showLayout(k) }, LAYOUT_NAMES[k] + ': ', h('b', { text: q.hide ? 'hidden' : k === 'desktop' ? 'base' : q.flow ? 'below video' : q.own ? 'own' : 'as desktop' }));
			});
			return section('Position · ' + name + ' layout', body, h('div.sst-lchips', {}, others));
		}

		function renderInfoInspector() {
			pInfo.textContent = '';
			const inf = st.doc.info, def = infoDefaults();
			const I = (k, extra) => control(Object.assign({}, T.info[k], extra || {}), inf[k], (v) => { setInfo(k, v); if (k === 'show' || k === 'place') renderInspector(); }, k);
			const placed = inf.place === 'custom';
			put(pInfo,
				section(null,
					h('p.sst-note', { text: 'The card that sits on every hero video: kicker, title, note and the Watch button. Blank fields use the video’s own text.' }),
					I('show')),
				section('Text',
					I('kicker', { placeholder: def.kicker }),
					I('title', { placeholder: def.title }),
					I('note', { placeholder: def.note || 'No note' }),
					I('button', { placeholder: def.button })),
				section('Timing',
					h('div.sst-grid2', {}, I('at'), I('dur')),
					h('div.sst-row', {},
						h('button.sst-btn.is-ghost', { type: 'button', text: 'Start at playhead', onclick: () => { setInfo('at', r1(now())); renderInspector(); } }),
						h('button.sst-btn.is-ghost', { type: 'button', text: 'End at playhead', onclick: () => { const t = now(), a = +inf.at || 0; if (t > a) { setInfo('dur', r1(t - a)); renderInspector(); } } })),
					h('p.sst-note', { text: Scrim.infoTimed(inf) ? 'Shows ' + fmt(+inf.at || 0) + (inf.dur > 0 ? ' to ' + fmt((+inf.at || 0) + +inf.dur) : ' to the end') + '. Where it’s hidden, its space stays empty, so nothing on the page moves. In and Out are in the Transitions panel.' : 'Shows for the whole video. Drag the ends of its bar on the timeline to show it for part of the video.' }),
					h('div.sst-row', {}, h('button.sst-btn.is-ghost', { type: 'button', text: 'Transitions…', onclick: () => { select('info', true); panels.reveal('transitions'); } }))),
				section('Position',
					I('place', { optionLabels: { auto: 'Automatic (bottom left)', custom: 'Placed by you' } }),
					placed ? h('div.sst-grid3', {}, I('x'), I('y'), I('w')) : h('p.sst-note', { text: 'Drag the card on the video to place it yourself.' }),
					h('p.sst-note', { text: 'On phones and portrait tablets the card sits below the video, full width.' })),
				h('div.sst-row.sst-insp-foot', {},
					inf.show === false
						? h('button.sst-btn.is-ghost', { type: 'button', text: 'Show the card', onclick: () => { setInfo('show', true); renderInspector(); } })
						: h('button.sst-btn.is-ghost.is-danger', { type: 'button', text: 'Hide the card', onclick: () => removeSel() }),
					placed ? h('button.sst-btn.is-ghost', { type: 'button', text: 'Reset position', onclick: () => { setInfo('place', 'auto'); renderInspector(); } }) : null));
		}

		async function save() {
			st.saveBtn.disabled = true;
			try {
				const out = clone(st.doc);
				if (!Object.keys(out.info || {}).length) delete out.info;
				const r = await ability('scrim/save-stage', Object.assign({ title: st.title || 'Untitled stage', status: st.status, doc: out }, st.id ? { id: st.id } : {}));
				store.stages.set(r.id, r);
				const fresh = !st.id;
				st.id = r.id;
				st.doc = Object.assign(clone(r.doc), { captions: r.doc.captions || 'inherit', info: Object.assign({}, r.doc.info || {}) });
				st.markClean();
				metaCache.delete(vk);
				toast('Saved “' + r.title + '”' + (r.status === 'publish' ? '. It is live on this video.' : ' as a draft.'));
				if (fresh) { open('stage', r.id, null, 'replace'); return; }
				mount();
				tl.render();
				renderInspector();
				renderLib();
			} catch (e) { toast('Not saved: ' + e.message, 'err'); } finally { st.saveBtn.disabled = false; }
		}
		async function del() {
			if (!window.confirm('Delete “' + st.title + '”? Its video will show no overlays. It goes to the trash.')) return;
			try {
				await ability('scrim/delete-stage', { id: st.id });
				store.stages.delete(st.id);
				st.isDirty = false;
				toast('Moved to the trash.');
				open('home');
			} catch (e) { toast('Not deleted: ' + e.message, 'err'); }
		}

		views.forEach((x) => { x.el.classList.toggle('is-active', x === act); io.observe(x.el); });
		renderLayoutBar();
		requestAnimationFrame(() => { fitFrame(); stagebox.scrollLeft = act.el.offsetLeft - (stagebox.clientWidth - act.el.offsetWidth) / 2; if (!act.started) start(act); });
		/* Scrolled the strip by hand: edit the view that settled in the middle. */
		let scrollT = 0;
		stagebox.addEventListener('scroll', () => {
			clearTimeout(scrollT);
			scrollT = setTimeout(() => {
				const mid = stagebox.scrollLeft + stagebox.clientWidth / 2;
				let best = act, bd = Infinity;
				views.forEach((v) => { const d = Math.abs(v.el.offsetLeft + v.el.offsetWidth / 2 - mid); if (d < bd) { bd = d; best = v; } });
				if (best !== act) go(best, false);
			}, 140);
		}, { passive: true });
		renderInspector();
		tl.render();
		return {
			ref: { kind: 'stage', id: st.id },
			dirty: () => st.isDirty && !st.untouched,
			save, removeSel, toggle,
			refresh: () => mount(),
			deselect: () => select(-1),
			hasSel: () => st.sel !== -1 && st.sel != null,
			zoomKey: (k) => setZoom(k === '0' ? 1 : k === '-' ? sz / 1.25 : sz * 1.25),
			tool: setTool,
			nudge: (dx, dy) => {
				if (st.sel === 'info') { if (phoneCanvas()) return; pinInfo(); const inf = st.doc.info; inf.x = r1(clamp(inf.x + dx, 0, 100)); inf.y = r1(clamp(inf.y + dy, 0, 100)); st.markDirty(); applyInfo(); renderInspector(); return; }
				const c = st.doc.cues[st.sel]; if (!c) return; c.x = r1(clamp(c.x + dx, 0, 100)); c.y = r1(clamp(c.y + dy, 0, 100)); st.markDirty(); mount(); renderInspector(); },
			destroy() { cancelAnimationFrame(raf); ro.disconnect(); io.disconnect(); panels.destroy(); views.forEach((v) => { if (v.entry) v.entry.destroy(); v.iframe.src = 'about:blank'; }); }
		};
	}

	/* ================= start ================= */
	route('replace');
})();
