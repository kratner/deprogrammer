/* FILE: scrim-panes.js
   PATH: network/wp-plugin/scrim/assets/scrim-panes.js
   Scrim panes and cues (kratner/planning #81). Renders pane documents (scrim/MODEL.md)
   and plays a stage's cues on a hero, driven by the hero player's clock, so seeking,
   pausing and looping keep overlays in sync. Loads after scrim.js, only on pages whose
   hero video has a stage.

   - Scrim.types[type] = { render(node, el, ctx), tick?(node, el, t) }: one per pane type
     (text, image, shape, neon, video, html, group). New types register here and in
     scrim/types.json.
   - Scrim.renderPane(node, ctx) builds a pane's DOM (nested panes included).
   - Scrim.stage(hero, doc) mounts and plays a stage. */
(function () {
	'use strict';

	var Scrim = window.Scrim = window.Scrim || {};
	var SVGNS = 'http://www.w3.org/2000/svg';
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var FONTS = {
		sans: 'Inter, system-ui, -apple-system, "Segoe UI", sans-serif',
		serif: '"Noto Serif", Georgia, serif',
		mono: 'ui-monospace, Menlo, Consolas, monospace',
		display: '"Arial Black", Inter, system-ui, sans-serif'
	};

	function el(tag, cls, parent) {
		var e = document.createElement(tag);
		if (cls) e.className = cls;
		if (parent) parent.appendChild(e);
		return e;
	}
	function svg(tag, attrs, parent) {
		var e = document.createElementNS(SVGNS, tag);
		Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
		if (parent) parent.appendChild(e);
		return e;
	}
	function P(node) { return node.props || {}; }

	/* ---------- Pane types ---------- */
	Scrim.types = Scrim.types || {};

	Scrim.types.text = {
		render: function (node, box) {
			var p = P(node), t = el('div', 'scrim-text', box), inner = el('div', 'scrim-text-in', t);
			inner.textContent = p.text || '';
			t.style.fontFamily = FONTS[p.font] || FONTS.sans;
			t.style.fontWeight = p.weight || '600';
			t.style.color = p.color || '';
			t.style.textAlign = p.align || 'left';
			t.style.justifyContent = { top: 'flex-start', middle: 'center', bottom: 'flex-end' }[p.valign || 'middle'];
			t._size = p.size || 22;
			t.style.fontSize = t._size + 'cqh';
			node._fit = function () { fitText(t); };
			watchFit(t);
		}
	};

	/* Text fits its box (1.20.0). Keith, 2026-12-13: overlay text was "trimmed" at the top,
	   bottom and right, and users need help to "design attractive and readable displays".
	   The size set on a text pane is now its largest size: when the words don't fit the box
	   at that size, they shrink (wrapping at spaces first) until every line fits, so text is
	   never cut off. Below MIN_PX it stops shrinking and shows in full past the box rather
	   than being cut. data-fit on the text says how far it shrank (Studio warns from it). */
	var MIN_PX = 10;
	function fits(t, inner) {
		/* Exact heights (offsetHeight rounds); a scale animation scales both alike. */
		return inner.getBoundingClientRect().height <= t.getBoundingClientRect().height + 0.5 && inner.scrollWidth <= inner.clientWidth;
	}
	function fitText(t) {
		var inner = t.firstChild;
		if (!inner || !t.isConnected || !t.clientHeight || !t.clientWidth) return;
		var size = t._size, lo = 0, hi = 1, i;
		t.style.fontSize = size + 'cqh';
		if (fits(t, inner)) { t.removeAttribute('data-fit'); t.classList.remove('is-spill'); return; }
		for (i = 0; i < 8; i++) {
			var mid = (lo + hi) / 2;
			t.style.fontSize = (size * mid) + 'cqh';
			if (fits(t, inner)) lo = mid; else hi = mid;
		}
		t.style.fontSize = (size * lo) + 'cqh';
		var px = parseFloat(getComputedStyle(t).fontSize) || 0;
		var spill = px < MIN_PX;
		if (spill) t.style.fontSize = MIN_PX + 'px';
		t.classList.toggle('is-spill', spill);
		t.setAttribute('data-fit', lo.toFixed(2));
	}
	/* Refit whenever a text box changes size (shown, resized, a new screen layout) and when
	   web fonts arrive (they change how wide the words are). */
	var fitRO = 'ResizeObserver' in window ? new ResizeObserver(function (es) {
		es.forEach(function (e) { fitText(e.target); });
	}) : null;
	function watchFit(t) { if (fitRO) fitRO.observe(t); }
	function refitAll() { Array.prototype.forEach.call(document.querySelectorAll('.scrim-text'), fitText); }
	if (document.fonts && document.fonts.addEventListener) document.fonts.addEventListener('loadingdone', refitAll);
	Scrim.fitText = fitText;
	Scrim.refitText = refitAll;

	Scrim.types.image = {
		render: function (node, box) {
			var p = P(node);
			if (!p.src) return;
			var i = el('img', 'scrim-img', box);
			i.src = p.src;
			i.alt = p.alt || '';
			i.decoding = 'async';
			i.loading = 'lazy';
			i.style.objectFit = p.fit || 'cover';
			if (p.radius) i.style.borderRadius = p.radius + '%';
		}
	};

	Scrim.types.shape = {
		render: function (node, box) {
			var p = P(node), sw = p.strokeWidth == null ? 2 : p.strokeWidth;
			if (p.shape === 'rect' || p.shape === 'ellipse' || !p.shape) {
				var d = el('div', 'scrim-shape', box);
				d.style.background = p.fill || 'transparent';
				d.style.border = sw ? sw + 'px solid ' + (p.stroke || 'transparent') : '0';
				d.style.borderRadius = p.shape === 'ellipse' ? '50%' : (p.radius || 0) + '%';
				return;
			}
			var s = svg('svg', { viewBox: '0 0 100 100', preserveAspectRatio: 'none', class: 'scrim-svg', 'aria-hidden': 'true' }, box);
			var common = { fill: p.shape === 'line' ? 'none' : (p.fill || 'none'), stroke: p.stroke || 'none', 'stroke-width': sw, 'vector-effect': 'non-scaling-stroke', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' };
			if (p.shape === 'line') svg('line', Object.assign({ x1: 0, y1: 50, x2: 100, y2: 50 }, common), s);
			else if (p.d) svg('path', Object.assign({ d: p.d }, common), s);
		}
	};

	/* Animated SVG text: a blurred glow copy under a crisp core, fitted to the pane. */
	Scrim.types.neon = {
		render: function (node, box) {
			var p = P(node), color = p.color || '#4db748', id = 'sn' + Math.random().toString(36).slice(2, 8);
			var s = svg('svg', { class: 'scrim-svg scrim-neon scrim-neon--' + (p.effect || 'pulse'), role: 'img', 'aria-label': p.text || '' }, box);
			var defs = svg('defs', {}, s);
			var f = svg('filter', { id: id, x: '-20%', y: '-40%', width: '140%', height: '180%' }, defs);
			svg('feGaussianBlur', { stdDeviation: '4', result: 'b' }, f);
			var m = svg('feMerge', {}, f);
			svg('feMergeNode', { in: 'b' }, m);
			svg('feMergeNode', { in: 'b' }, m);
			svg('feMergeNode', { in: 'SourceGraphic' }, m);
			var attrs = { x: 0, y: 0, 'dominant-baseline': 'middle', 'font-family': FONTS[p.font] || FONTS.display, 'font-size': 60, 'font-weight': 800, 'letter-spacing': 2 };
			var glow = svg('text', Object.assign({ fill: 'none', stroke: color, 'stroke-width': 3, filter: 'url(#' + id + ')', class: 'scrim-neon-glow' }, attrs), s);
			var core = svg('text', Object.assign({ fill: '#fff', stroke: color, 'stroke-width': 1.2, class: 'scrim-neon-core' }, attrs), s);
			glow.textContent = core.textContent = p.text || '';
			s.style.setProperty('--neon', color);
			/* Fit the viewBox to the text once it's in the document. */
			node._fit = function () {
				try { var b = core.getBBox(); if (b.width) s.setAttribute('viewBox', [b.x - 12, b.y - 14, b.width + 24, b.height + 28].join(' ')); } catch (e) { /* not laid out yet */ }
			};
		}
	};

	/* A video pane: a poster (or a muted mini embed) with its title and text. */
	Scrim.types.video = {
		render: function (node, box, ctx) {
			var p = P(node);
			if (!p.id) return;
			var poster = el('img', 'scrim-img', box);
			poster.src = 'https://i.ytimg.com/vi/' + p.id + '/hqdefault.jpg';
			poster.alt = '';
			poster.loading = 'lazy';
			if (p.play === 'muted' && !ctx.still) {
				var mount = el('div', 'scrim-mini', box);
				node._show = function () {
					if (!node._ctl && Scrim.providers && Scrim.providers.youtube) {
						node._ctl = Scrim.providers.youtube.create(mount, p.id, { autoplay: true, loop: true, captions: false, title: p.title || 'Video' });
						node._ctl.on('playing', function () { box.classList.add('is-playing'); });
					} else if (node._ctl) node._ctl.play();
				};
				node._hide = function () { if (node._ctl) node._ctl.pause(); };
			}
			if (p.showText !== false && (p.title || p.description)) {
				var t = el('div', 'scrim-video-text', box);
				if (p.title) el('div', 'scrim-video-title', t).textContent = p.title;
				if (p.description) el('div', 'scrim-video-desc', t).textContent = p.description;
			}
			var a = el('a', 'scrim-video-link', box);
			a.href = 'https://www.youtube.com/watch?v=' + p.id;
			a.target = '_blank';
			a.rel = 'noopener';
			a.setAttribute('data-video', p.id); /* the page's own player opens it, like other cards */
			a.setAttribute('data-title', p.title || '');
			a.setAttribute('aria-label', 'Watch: ' + (p.title || 'video'));
		}
	};

	/* HTML5 animation: sandboxed (scripts, no same-origin), so it can't touch the page. */
	Scrim.types.html = {
		render: function (node, box) {
			var f = el('iframe', 'scrim-html', box);
			f.setAttribute('sandbox', 'allow-scripts');
			f.setAttribute('title', node.name || 'Animation');
			f.setAttribute('loading', 'lazy');
			f.srcdoc = '<!doctype html><meta charset="utf-8"><style>html,body{margin:0;height:100%;background:transparent;overflow:hidden}</style>' + (P(node).html || '');
		}
	};

	Scrim.types.group = {
		render: function (node, box, ctx) {
			(node.children || []).forEach(function (c) {
				if (!c.pane) return;
				var slot = el('div', 'scrim-slot', box);
				slot.style.left = c.x + '%';
				slot.style.top = c.y + '%';
				slot.style.width = c.w + '%';
				slot.style.height = c.h + '%';
				slot.appendChild(Scrim.renderPane(c.pane, ctx, true));
			});
		}
	};

	/* ---------- Rendering ---------- */
	Scrim.renderPane = function (node, ctx, nested) {
		ctx = ctx || {};
		var box = el('div', 'scrim-node scrim-node--' + node.type + (node.glass ? ' scrim-glass' : ''));
		if (!nested) box.style.aspectRatio = String(node.aspect || 1.6);
		if (node.ref) box.setAttribute('data-pane-ref', node.ref);
		if (node.glass) el('span', 'scrim-glass-sheen', box);
		var type = Scrim.types[node.type];
		if (type) type.render(node, box, ctx);
		node._el = box;
		(ctx.nodes = ctx.nodes || []).push(node);
		return box;
	};

	/* Keyframe value of one property at pane-local time t. */
	var EASE = {
		linear: function (k) { return k; },
		in: function (k) { return k * k; },
		out: function (k) { return 1 - (1 - k) * (1 - k); },
		inout: function (k) { return k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2; }
	};
	function valueAt(keys, t) {
		var v = keys[0].from;
		for (var i = 0; i < keys.length; i++) {
			var k = keys[i];
			if (t < k.t) break;
			if (t >= k.t + k.d) { v = k.to; continue; }
			var q = k.d ? (t - k.t) / k.d : 1;
			v = k.from + (k.to - k.from) * (EASE[k.ease] || EASE.inout)(q);
		}
		return v;
	}
	function animate(node, local) {
		if (!node.anim || !node.anim.length || !node._el) return;
		var by = node._by;
		if (!by) {
			by = node._by = {};
			node.anim.slice().sort(function (a, b) { return a.t - b.t; }).forEach(function (k) { (by[k.prop] = by[k.prop] || []).push(k); });
		}
		var s = node._el.style, v = function (p, d) { return by[p] ? valueAt(by[p], local) : d; };
		if (by.opacity) s.opacity = v('opacity', 1);
		if (by.x || by.y) s.translate = v('x', 0) + '% ' + v('y', 0) + '%';
		if (by.scale) s.scale = String(v('scale', 1));
		if (by.rotate) s.rotate = v('rotate', 0) + 'deg';
		if (by.blur) s.filter = 'blur(' + v('blur', 0) + 'px)';
	}

	Scrim.animate = animate; /* Studio scrubs pane timelines with it */

	/* ---------- Stage: cues on the hero's clock ---------- */
	/* opts.edit (Studio): cues appear and go without transitions, captions guard off (Studio
	   warns instead), and every cue whose window includes the time shows. */
	/* ---------- Screen layouts (1.15.0) ----------
	   Keith, 2026-12-11: Studio needs phone, tablet and widescreen previews and "the ability
	   to adjust layouts based on the preset resolutions". A cue's own x/y/w is the desktop
	   layout; cue.layouts.phone|tablet|wide may give that screen its own x/y/w or hide it.
	   - phone: under 760px wide. The hero puts the video on top and the card below; a cue
	     with no phone position goes in the band below the video ("Below the video", Keith,
	     2026-12-11), one with a phone position sits over the video.
	     Landscape phones (520px tall or less, under 1280px wide) use the phone layout too,
	     with the band in a column beside the video.
	   - tablet: 760-1279px. wide: the two-column layout (1440px+ and wider than 3:2).
	     desktop: everything else. Tablet and wide fall back to the desktop position. */
	Scrim.LAYOUTS = ['phone', 'tablet', 'desktop', 'wide'];
	Scrim.layoutOf = function (win) {
		win = win || window;
		var w = win.innerWidth, h = win.innerHeight || 1;
		if (w < 760) return 'phone';
		if (h <= 520 && w > h && w < 1280) return 'phone'; /* landscape phones (1.15.1): video left, panes right */
		if (w >= 1440 && w / h >= 1.5) return 'wide';
		if (w < 1280) return 'tablet';
		return 'desktop';
	};
	/* Where a cue goes on a layout: { hide } | { flow } | { x, y, w }. */
	Scrim.placement = function (c, layout) {
		var o = (c.layouts && c.layouts[layout]) || null;
		if (o && o.hide) return { hide: true };
		var own = o && o.x != null && o.y != null && o.w != null;
		if (layout === 'phone') {
			if (own) return { x: o.x, y: o.y, w: o.w, own: true };
			if (c.small === 'hide') return { hide: true };
			return { flow: true };
		}
		if (own) return { x: o.x, y: o.y, w: o.w, own: true };
		return { x: c.x || 0, y: c.y || 0, w: c.w || 30 };
	};

	/* Framed stages (1.18.0): a stage whose video plays in a player that forbids anything on
	   top of it (YouTube, Vimeo, Rumble: see Scrim.overlays in scrim.js) puts every cue in the
	   band beside or below the video, on every screen. Its own x/y/w are kept for when the
	   same stage is moved to a video that allows overlays. Keith, 2026-12-12: "Panes around
	   the video for YouTube … We cannot risk violating YouTubes T and C's." */
	Scrim.framed = function (doc) {
		var p = doc && doc.video && doc.video.provider;
		return !(Scrim.overlaysOk ? Scrim.overlaysOk(p) : p === 'file');
	};

	/* Transitions (1.31.0, Keith 2026-12-21: "we should be able to fade panes in and out, with
	   adjustable fade settings. Transitions should get their own context-aware panels"). Each
	   one lists the settings it takes (params) and its own length and easing for In and Out;
	   a cue's enterDur/enterEase and exitDur/exitEase override them. The keyframes are in
	   scrim-panes.css. New transitions: add one here and its CSS rules. */
	Scrim.transitions = {
		none: { label: 'None', params: [] },
		fade: { label: 'Fade', params: ['dur', 'ease'], in: { dur: 0.6, ease: 'out' }, out: { dur: 0.4, ease: 'in' } },
		flip: { label: 'Flip', params: ['dur', 'ease'], in: { dur: 0.8, ease: 'out' }, out: { dur: 0.4, ease: 'in' } },
		slide: { label: 'Slide up', params: ['dur', 'ease'], in: { dur: 0.7, ease: 'out' }, out: { dur: 0.4, ease: 'in' } }
	};
	Scrim.easings = { out: 'ease-out', 'in': 'ease-in', inout: 'ease-in-out', linear: 'linear' };
	/* The length (s) and easing key a cue (or the info card) uses for 'in' or 'out'. */
	Scrim.fxTiming = function (c, way) {
		var name = way === 'in' ? c.enter : c.exit, T = Scrim.transitions[name] || Scrim.transitions[way === 'in' ? 'flip' : 'fade'];
		if (name === 'none' || !T[way]) return { dur: 0, ease: 'linear' };
		var d = way === 'in' ? c.enterDur : c.exitDur, e = way === 'in' ? c.enterEase : c.exitEase;
		return { dur: d > 0 ? +d : T[way].dur, ease: e && e !== 'auto' && Scrim.easings[e] ? e : T[way].ease };
	};
	/* Set a cue's own lengths and easings on its fx element (the CSS falls back to the transition's own). */
	function fxVars(fx, c) {
		[['in', 'enterDur', 'enterEase'], ['out', 'exitDur', 'exitEase']].forEach(function (w) {
			if (c[w[1]] > 0) fx.style.setProperty('--scrim-' + w[0] + '-dur', c[w[1]] + 's'); else fx.style.removeProperty('--scrim-' + w[0] + '-dur');
			if (c[w[2]] && Scrim.easings[c[w[2]]]) fx.style.setProperty('--scrim-' + w[0] + '-ease', Scrim.easings[c[w[2]]]); else fx.style.removeProperty('--scrim-' + w[0] + '-ease');
		});
	}
	/* The info card is timed when its window doesn't start at 0 or has an end. */
	Scrim.infoTimed = function (info) { return !!info && ((+info.at || 0) > 0 || (+info.dur || 0) > 0); };

	/* opts.edit (Studio): cues appear and go without transitions, captions guard off (Studio
	   warns instead), and every cue whose window includes the time shows. opts.layout: a
	   function giving the layout key (default Scrim.layoutOf of the hero's window). opts.flow,
	   or a [data-scrim-flow] element in the hero, takes the phone band; otherwise one is
	   made at the start of the stage. */
	Scrim.stage = function (hero, doc, opts) {
		opts = opts || {};
		var stage = hero.querySelector('[data-scrim-stage]');
		if (!stage || !doc || !doc.cues) return null;
		var win = hero.ownerDocument.defaultView || window;
		var layer = el('div', 'scrim-cues', stage);
		var flow = opts.flow || hero.querySelector('[data-scrim-flow]'), ownFlow = !flow;
		if (!flow) { flow = el('div', 'scrim-cues-flow', stage); stage.insertBefore(flow, stage.firstChild); }
		flow.hidden = true;
		var still = reduce || hero.classList.contains('is-still');
		var framed = Scrim.framed(doc);
		/* hero.php marks a framed hero from the server already; Studio swaps stages, so set it here too. */
		hero.classList.toggle('is-framed', framed);
		var heroGuard = hero.getAttribute('data-cc-guard') || 'move';
		var cues = doc.cues.map(function (c, i) {
			var ctx = { still: still, nodes: [] };
			var wrap = el('div', 'scrim-cue scrim-cue--' + (c.anchor || 'tl'), layer);
			if (!opts.edit) wrap.setAttribute('data-scrim-guard', '');
			wrap.setAttribute('data-cue', String(i));
			var g = c.ccGuard && c.ccGuard !== 'inherit' ? c.ccGuard : heroGuard;
			wrap.setAttribute('data-cc-guard', g);
			wrap.hidden = true;
			var fx = el('div', 'scrim-cue-fx' + (opts.edit ? '' : ' scrim-enter--' + (c.enter || 'flip') + ' scrim-exit--' + (c.exit || 'fade')), wrap);
			if (!opts.edit) fxVars(fx, c);
			if (c.pane && typeof c.pane === 'object') fx.appendChild(Scrim.renderPane(c.pane, ctx));
			return { c: c, wrap: wrap, fx: fx, nodes: ctx.nodes, on: false, timer: null, off: false, flow: false };
		});

		/* Put every cue where the current layout says; again whenever the layout changes. */
		var layout = null;
		function place(force) {
			var L = opts.layout ? opts.layout() : Scrim.layoutOf(win);
			if (L === layout && !force) return;
			layout = L;
			entry.layout = L;
			hero.setAttribute('data-scrim-layout', L);
			cues.forEach(function (q) {
				var p = Scrim.placement(q.c, L);
				if (framed && !p.hide) p = { flow: true };
				q.off = !!p.hide;
				q.flow = !!p.flow;
				q.wrap.classList.toggle('is-flow', q.flow);
				q.wrap.classList.toggle('is-own', !!p.own);
				if (q.flow) {
					if (q.wrap.parentNode !== flow) flow.appendChild(q.wrap);
					q.wrap.style.left = q.wrap.style.top = '';
					q.wrap.style.width = Math.min(100, Math.max(55, (q.c.w || 30) * 2.4)) + '%'; /* readable: wider than on desktop */
				} else {
					if (q.wrap.parentNode !== layer) layer.appendChild(q.wrap);
					if (!q.off) { q.wrap.style.left = p.x + '%'; q.wrap.style.top = p.y + '%'; q.wrap.style.width = p.w + '%'; }
				}
				if (q.off && q.on) hide(q);
			});
			band();
		}
		/* The band below the video shows only while one of its cues is up. */
		function band() {
			flow.hidden = !cues.some(function (q) { return q.flow && !q.off && !q.wrap.hidden; });
		}
		function fit() { place(false); }
		var ro = 'ResizeObserver' in window ? new ResizeObserver(fit) : null;
		if (ro) ro.observe(layer);

		function show(q) {
			clearTimeout(q.timer);
			q.on = true;
			q.wrap.hidden = false;
			q.fx.classList.remove('is-out');
			q.fx.classList.add('is-in');
			band();
			q.nodes.forEach(function (n) { if (n._fit) n._fit(); if (n._show) n._show(); });
			requestAnimationFrame(function () { if (Scrim.guard && !opts.edit) Scrim.guard(hero); });
		}
		function hide(q) {
			q.on = false;
			q.fx.classList.remove('is-in');
			q.fx.classList.add('is-out');
			q.nodes.forEach(function (n) { if (n._hide) n._hide(); });
			q.timer = setTimeout(function () { if (!q.on) { q.wrap.hidden = true; band(); } }, still || opts.edit ? 0 : outMs(q.c));
		}
		function outMs(c) { var d = Scrim.fxTiming(c, 'out').dur; return d > 0 ? d * 1000 + 50 : 0; }

		/* The info card (1.31.0): the hero's own card, shown from info.at for info.dur seconds
		   with its own In and Out. Hidden with visibility, so nothing around it moves. Untimed
		   cards (and reduced motion) are left alone. */
		var infoEl = stage.querySelector('.scrim-pane--info'), ic = doc.info || {};
		var info = infoEl && Scrim.infoTimed(ic) && !still ? { c: { at: +ic.at || 0, dur: +ic.dur || 0, enter: ic.enter || 'none', exit: ic.exit || 'none', enterDur: ic.enterDur, enterEase: ic.enterEase, exitDur: ic.exitDur, exitEase: ic.exitEase }, on: null, timer: null } : null;
		var infoFx = [];
		if (infoEl && !info) infoEl.classList.remove('is-timed-off');
		if (info) {
			infoFx = ['scrim-cue-fx'].concat(opts.edit ? [] : ['scrim-enter--' + info.c.enter, 'scrim-exit--' + info.c.exit]);
			infoFx.forEach(function (k) { infoEl.classList.add(k); });
			if (!opts.edit) fxVars(infoEl, info.c);
		}
		function infoAt(t) {
			if (!info) return;
			var c = info.c, end = c.dur > 0 ? c.at + c.dur : Infinity, want = t >= c.at && t < end;
			if (want === info.on) return;
			info.on = want;
			clearTimeout(info.timer);
			if (want) {
				infoEl.classList.remove('is-timed-off', 'is-out');
				infoEl.classList.add('is-in');
			} else {
				infoEl.classList.remove('is-in');
				infoEl.classList.add('is-out');
				var ms = opts.edit ? 0 : outMs(c);
				if (ms) info.timer = setTimeout(function () { if (!info.on) infoEl.classList.add('is-timed-off'); }, ms); else infoEl.classList.add('is-timed-off');
			}
			if (Scrim.guard && !opts.edit) requestAnimationFrame(function () { Scrim.guard(hero); });
		}
		function live(q, t) { var c = q.c, end = c.dur > 0 ? c.at + c.dur : Infinity; return !q.off && t >= (c.at || 0) && t < end; }
		function frame(t) {
			infoAt(t);
			/* The band below the video shows one cue at a time: the one that started last. */
			var lead = null;
			cues.forEach(function (q) { if (q.flow && live(q, t) && (!lead || (q.c.at || 0) >= (lead.c.at || 0))) lead = q; });
			cues.forEach(function (q) {
				var c = q.c;
				var active = live(q, t) && (!q.flow || q === lead);
				if (active && !q.on) show(q);
				else if (!active && q.on) hide(q);
				if (!active || still) return;
				q.nodes.forEach(function (n) {
					var local = t - (c.at || 0), len = n.length || 0;
					if (len > 0) local = c.play === 'once' || n.loop === false ? Math.min(local, len) : local % len;
					animate(n, local);
				});
			});
		}

		var alive = true;
		var entry = { hero: hero, cues: cues, frame: frame, fit: fit, layer: layer, flow: flow, layout: null, framed: framed, relayout: function () { place(true); },
			destroy: function () {
				alive = false;
				if (ro) ro.disconnect();
				win.removeEventListener('resize', fit);
				cues.forEach(function (q) { clearTimeout(q.timer); q.nodes.forEach(function (n) { if (n._hide) n._hide(); }); if (q.wrap.parentNode) q.wrap.parentNode.removeChild(q.wrap); });
				if (info) {
					clearTimeout(info.timer);
					infoFx.concat(['is-in', 'is-out', 'is-timed-off']).forEach(function (k) { infoEl.classList.remove(k); });
					['--scrim-in-dur', '--scrim-in-ease', '--scrim-out-dur', '--scrim-out-ease'].forEach(function (k) { infoEl.style.removeProperty(k); });
				}
				layer.remove();
				if (ownFlow) flow.remove(); else flow.hidden = true;
				hero.removeAttribute('data-scrim-layout');
				Scrim.stages = (Scrim.stages || []).filter(function (x) { return x !== entry; });
				if (Scrim.guard) Scrim.guard(hero);
			} };
		(Scrim.stages = Scrim.stages || []).push(entry);
		place(true);
		win.addEventListener('resize', fit);

		if (still && !opts.clock) { frame(0); return entry; }
		var h = Scrim.heroes && Scrim.heroes.filter(function (x) { return x.el === hero; })[0];
		var last = -1;
		(function loop() {
			if (!alive) return;
			var t;
			if (opts.clock) t = opts.clock();
			else { var ctl = h && h.player(); t = ctl && hero.classList.contains('is-playing') ? ctl.time() : (last < 0 ? 0 : last); }
			if (t !== last) { frame(t); last = t; }
			requestAnimationFrame(loop);
		})();
		return entry;
	};

	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-scrim-hero]'), function (hero) {
			var s = hero.querySelector('script[data-scrim-stage-doc]');
			if (!s) return;
			try { Scrim.stage(hero, JSON.parse(s.textContent)); } catch (e) { if (window.console) console.warn('Scrim: bad stage document', e); }
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
})();
