/* FILE: studio-panels.js
   PATH: network/wp-plugin/channel-network/assets/scrim/studio-panels.js
   Scrim Studio panels (1.17.0). Keith, 2026-12-11: "stage editor: remove the left column,
   make it a draggable resizable panel. Do the same for the right column items: video,
   captions, info card, cues."

   Panels sit in a dock (the columns at the left and right of the work area), stacked, or
   float over the work area. Drag a panel by its title bar: into a dock (a line shows where
   it goes) or onto the work area to float it. Floating panels move and resize, snap to the
   work area's edges and to each other (8px), and come to the front when touched; the
   double-click on a title floats or docks it. Docks resize at their inner edge; a panel
   folds to its title or closes (the Panels menu brings it back). The layout is kept in this
   browser. Under 900px wide nothing floats: floating panels sit in the right dock.

   ScrimPanels.create({ key, work, docks: { left, right }, splits: { left, right },
                        panels: [{ id, title, body }], defaults }) returns
   { el(id), reveal(id), menu(), reset(), destroy() }. */
(function () {
	'use strict';
	var MIN_W = 240, MAX_W = 620, MIN_H = 120, DOCK_MIN = 220, DOCK_MAX = 620, SNAP = 8, START = 4;

	function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
	function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }

	function create(o) {
		var ids = o.panels.map(function (p) { return p.id; });
		var defs = {};
		var narrowQ = window.matchMedia('(max-width: 900px)');
		var narrow = function () { return narrowQ.matches; };
		var work = o.work, docks = o.docks, splits = o.splits;
		var guides = [el('div', 'sst-pguide'), el('div', 'sst-pguide')];
		var line = el('div', 'sst-pdropline'), ghost = el('div', 'sst-pfloatghost');
		guides.forEach(function (g) { g.hidden = true; work.appendChild(g); });
		line.hidden = ghost.hidden = true;
		work.appendChild(ghost);
		document.body.appendChild(line);

		/* ---- the panels ---- */
		o.panels.forEach(function (p) {
			var fold = el('button', 'sst-pfold', '▾'); fold.type = 'button';
			var title = el('span', 'sst-ptitle', p.title);
			var close = el('button', 'sst-pclose', '×'); close.type = 'button';
			close.setAttribute('aria-label', 'Close ' + p.title); close.title = 'Close (the Panels menu brings it back)';
			var head = el('div', 'sst-ph');
			head.title = 'Drag to move; double-click to float or dock';
			head.append(fold, title, close);
			var body = el('div', 'sst-pbody'); body.appendChild(p.body);
			var grip = el('span', 'sst-prz'); grip.setAttribute('aria-hidden', 'true');
			var box = el('section', 'sst-panel'); box.setAttribute('data-panel', p.id); box.setAttribute('aria-label', p.title);
			box.append(head, body, grip);
			defs[p.id] = { el: box, head: head, fold: fold, title: p.title };
			fold.addEventListener('click', function () { ws.folded[p.id] = !ws.folded[p.id]; changed(); });
			close.addEventListener('click', function () { ws.closed[p.id] = true; changed(); });
			head.addEventListener('pointerdown', function (e) { if (e.button === 0 && !e.target.closest('button')) startMove(e, p.id); });
			head.addEventListener('dblclick', function (e) { if (!e.target.closest('button')) toggleFloat(p.id); });
			box.addEventListener('pointerdown', function () { if (ws.float[p.id]) raise(p.id); });
			grip.addEventListener('pointerdown', function (e) { if (e.button === 0) startResize(e, p.id); });
		});

		/* ---- the layout ---- */
		function norm(l) {
			l = l && typeof l === 'object' ? l : {};
			var d = o.defaults, seen = {}, out = { left: [], right: [], widths: Object.assign({}, d.widths, l.widths || {}), folded: Object.assign({}, l.folded || {}), closed: Object.assign({}, l.closed || {}), float: {} };
			var fl = l.float && typeof l.float === 'object' ? l.float : {};
			Object.keys(fl).forEach(function (id) { var f = cleanFloat(fl[id]); if (ids.indexOf(id) >= 0 && f) { out.float[id] = f; seen[id] = 1; } });
			['left', 'right'].forEach(function (k) { (l[k] || []).forEach(function (id) { if (ids.indexOf(id) >= 0 && !seen[id]) { seen[id] = 1; out[k].push(id); } }); });
			ids.forEach(function (id) { if (!seen[id]) out[d.left.indexOf(id) >= 0 ? 'left' : 'right'].push(id); });
			['left', 'right'].forEach(function (k) { out.widths[k] = clamp(+out.widths[k] || d.widths[k], DOCK_MIN, DOCK_MAX); });
			out.name = typeof l.name === 'string' ? l.name.slice(0, 60) : '';
			return out;
		}
		function cleanFloat(f) {
			if (!f || typeof f !== 'object') return null;
			var n = function (v, lo, hi, def) { return typeof v === 'number' && isFinite(v) ? clamp(Math.round(v), lo, hi) : def; };
			return { ax: f.ax === 'r' ? 'r' : 'l', x: n(f.x, 0, 9000, 0), ay: f.ay === 'b' ? 'b' : 't', y: n(f.y, 0, 9000, 0), w: n(f.w, MIN_W, MAX_W, 320), h: n(f.h, MIN_H, 4000, 360), z: n(f.z, 0, 99, 0), from: f.from === 'left' ? 'left' : 'right' };
		}
		var ws;
		try { ws = norm(JSON.parse(localStorage.getItem(o.key))); } catch (e) { ws = norm(null); }
		function keep() { try { localStorage.setItem(o.key, JSON.stringify(ws)); } catch (e) { /* private mode */ } }
		function changed() { keep(); apply(); }

		function area() { return { W: work.clientWidth, H: work.clientHeight }; }
		function shownH(id, h) { return ws.folded[id] ? defs[id].head.offsetHeight + 2 : Math.min(h, area().H); }
		function inside(r) {
			var a = area();
			r.w = Math.min(r.w, a.W); r.h = Math.min(r.h, a.H);
			r.x = clamp(r.x, 0, Math.max(0, a.W - r.w)); r.y = clamp(r.y, 0, Math.max(0, a.H - r.h));
			return r;
		}
		/* A saved float in the work area as it is now: from its anchored edges, kept inside. */
		function floatRect(id) {
			var f = ws.float[id], a = area(), w = Math.min(f.w, a.W), h = shownH(id, f.h);
			return inside({ x: f.ax === 'r' ? a.W - f.x - w : f.x, y: f.ay === 'b' ? a.H - f.y - h : f.y, w: w, h: h });
		}
		/* A rect back to a saved float, measured from the nearer edge on each axis. */
		function toFloat(id, r, from) {
			var a = area(), f = ws.float[id] || {}, l = r.x + r.w / 2 < a.W / 2, t = r.y + r.h / 2 < a.H / 2;
			return { ax: l ? 'l' : 'r', x: Math.round(l ? r.x : a.W - r.x - r.w), ay: t ? 't' : 'b', y: Math.round(t ? r.y : a.H - r.y - r.h), w: Math.round(r.w), h: ws.folded[id] ? (f.h || 360) : Math.round(r.h), z: f.z || 0, from: from || f.from || 'right' };
		}
		function setRect(box, r, folded) { box.style.left = r.x + 'px'; box.style.top = r.y + 'px'; box.style.width = r.w + 'px'; box.style.height = folded ? '' : r.h + 'px'; }
		function placeFloats() {
			if (narrow()) return;
			Object.keys(ws.float).sort(function (a, b) { return ws.float[a].z - ws.float[b].z; }).forEach(function (id, i) {
				var d = defs[id]; d.el.style.zIndex = 20 + i;
				if (!d.el.hidden && !(act && act.id === id && act.live)) setRect(d.el, floatRect(id), !!ws.folded[id]);
			});
		}
		function raise(id) {
			var order = Object.keys(ws.float).sort(function (a, b) { return ws.float[a].z - ws.float[b].z; });
			if (order[order.length - 1] === id) return;
			order.splice(order.indexOf(id), 1); order.push(id);
			order.forEach(function (q, i) { ws.float[q].z = i; });
			keep(); placeFloats();
		}
		function apply() {
			var nw = narrow();
			['left', 'right'].forEach(function (k) {
				/* Move a panel only when its place changes: moving the node between two clicks stops the double-click. */
				var prev = null;
				ws[k].concat(nw && k === 'right' ? Object.keys(ws.float) : []).forEach(function (id) {
					var e = defs[id].el;
					if (e.parentNode !== docks[k] || e.previousElementSibling !== prev) docks[k].insertBefore(e, prev ? prev.nextSibling : docks[k].firstChild);
					prev = e;
				});
				docks[k].style.width = ws.widths[k] + 'px';
			});
			ids.forEach(function (id) {
				var d = defs[id], f = !!ws.folded[id], fl = !!ws.float[id] && !nw;
				d.el.hidden = !!ws.closed[id];
				d.el.classList.toggle('is-folded', f);
				d.fold.textContent = f ? '▸' : '▾';
				d.fold.setAttribute('aria-expanded', String(!f));
				d.fold.setAttribute('aria-label', (f ? 'Open ' : 'Fold ') + d.title);
				d.el.classList.toggle('is-floating', fl);
				if (fl && d.el.parentNode !== work) work.appendChild(d.el);
				else { d.el.style.left = d.el.style.top = d.el.style.width = d.el.style.height = d.el.style.zIndex = ''; }
			});
			placeFloats();
			['left', 'right'].forEach(function (k) {
				var any = ws[k].concat(nw && k === 'right' ? Object.keys(ws.float) : []).some(function (id) { return !defs[id].el.hidden; });
				docks[k].classList.toggle('is-empty', !any);
				splits[k].classList.toggle('is-empty', !any);
			});
			if (menuEl && !menuEl.hidden) renderMenu();
		}

		/* ---- snapping (floating panels): the work area's edges and the other floats' edges ---- */
		function lines(self) {
			var a = area(), m = work.getBoundingClientRect(), xs = [0, a.W], ys = [0, a.H];
			Object.keys(ws.float).forEach(function (id) {
				var b = defs[id].el; if (id === self || b.hidden || narrow()) return;
				var r = b.getBoundingClientRect(), x = r.left - m.left, y = r.top - m.top;
				xs.push(x, x + r.width); ys.push(y, y + r.height);
			});
			return { xs: xs, ys: ys };
		}
		function nearest(edges, ls) {
			var best = null;
			edges.forEach(function (e) { ls.forEach(function (l) { var d = l - e; if (Math.abs(d) <= SNAP && (!best || Math.abs(d) < Math.abs(best.d))) best = { d: d, at: l }; }); });
			return best;
		}
		function showGuides(gx, gy) {
			var a = area();
			guides[0].hidden = gx == null; if (gx != null) guides[0].style.cssText = 'left:' + (gx - 1) + 'px;top:0;width:2px;height:' + a.H + 'px';
			guides[1].hidden = gy == null; if (gy != null) guides[1].style.cssText = 'left:0;top:' + (gy - 1) + 'px;width:' + a.W + 'px;height:2px';
		}
		function snapMove(id, r) {
			var L = lines(id), sx = nearest([r.x, r.x + r.w], L.xs), sy = nearest([r.y, r.y + r.h], L.ys);
			if (sx) r.x += sx.d; if (sy) r.y += sy.d;
			inside(r); showGuides(sx ? sx.at : null, sy ? sy.at : null);
			return r;
		}

		/* ---- dragging a panel by its title ---- */
		var act = null;
		function dockAt(x, y) {
			var hit = null;
			['left', 'right'].forEach(function (k) {
				var r = docks[k].getBoundingClientRect();
				if (r.width && x >= r.left && x <= r.right && y >= r.top && y <= r.bottom) hit = k;
			});
			return hit;
		}
		/* Where in dock k a panel dropped at y goes: an index and the y of the line. */
		function slot(k, y, self) {
			var list = ws[k].filter(function (id) { return id !== self && !defs[id].el.hidden; }), dr = docks[k].getBoundingClientRect();
			for (var i = 0; i < list.length; i++) {
				var r = defs[list[i]].el.getBoundingClientRect();
				if (y < r.top + r.height / 2) return { before: list[i], y: r.top };
			}
			var last = list.length ? defs[list[list.length - 1]].el.getBoundingClientRect().bottom : dr.top + 4;
			return { before: null, y: last };
		}
		function startMove(e, id) {
			var b = defs[id].el.getBoundingClientRect(), m = work.getBoundingClientRect();
			act = { id: id, x0: e.clientX, y0: e.clientY, dx: e.clientX - b.left, dy: e.clientY - b.top, w: b.width, h: b.height, wasFloat: !!ws.float[id] && !narrow(), from: dockOf(id), live: false, to: null, m: m };
			if (act.wasFloat) raise(id);
			window.addEventListener('pointermove', onMove);
			window.addEventListener('pointerup', onUp, { once: true });
		}
		function dockOf(id) { return ws.left.indexOf(id) >= 0 ? 'left' : ws.right.indexOf(id) >= 0 ? 'right' : (ws.float[id] && ws.float[id].from) || 'right'; }
		function onMove(e) {
			if (!act) return;
			if (!act.live) {
				if (Math.abs(e.clientX - act.x0) + Math.abs(e.clientY - act.y0) < START) return;
				act.live = true;
				document.body.classList.add('sst-pdragging');
				defs[act.id].el.classList.add('is-dragging');
			}
			e.preventDefault();
			var k = narrow() ? 'right' : dockAt(e.clientX, e.clientY);
			var m = work.getBoundingClientRect();
			if (k) {
				var s = slot(k, e.clientY, act.id), dr = docks[k].getBoundingClientRect();
				act.to = { dock: k, before: s.before };
				line.hidden = false;
				line.style.cssText = 'left:' + (dr.left + 6) + 'px;top:' + (s.y - 2) + 'px;width:' + (dr.width - 12) + 'px';
				ghost.hidden = true; showGuides(null, null);
				if (act.wasFloat) defs[act.id].el.classList.add('is-leaving');
				return;
			}
			line.hidden = true;
			if (act.wasFloat) defs[act.id].el.classList.remove('is-leaving');
			var w = clamp(act.wasFloat ? act.w : Math.min(act.w, 360), MIN_W, MAX_W), h = clamp(act.wasFloat ? act.h : Math.min(act.h, 420), MIN_H, 4000);
			var r = snapMove(act.id, { x: e.clientX - m.left - (act.wasFloat ? act.dx : Math.min(act.dx, w - 24)), y: e.clientY - m.top - Math.min(act.dy, 20), w: w, h: ws.folded[act.id] ? defs[act.id].head.offsetHeight + 2 : h });
			act.to = { float: r };
			if (act.wasFloat) { setRect(defs[act.id].el, r, !!ws.folded[act.id]); ghost.hidden = true; }
			else { ghost.hidden = false; ghost.style.cssText = 'left:' + r.x + 'px;top:' + r.y + 'px;width:' + r.w + 'px;height:' + r.h + 'px'; }
		}
		function onUp() {
			window.removeEventListener('pointermove', onMove);
			var a = act; act = null;
			line.hidden = ghost.hidden = true; showGuides(null, null);
			document.body.classList.remove('sst-pdragging');
			if (!a) return;
			defs[a.id].el.classList.remove('is-dragging', 'is-leaving');
			if (!a.live || !a.to) { apply(); return; }
			takeOut(a.id);
			if (a.to.dock) {
				var list = ws[a.to.dock], at = a.to.before ? list.indexOf(a.to.before) : -1;
				if (at < 0) list.push(a.id); else list.splice(at, 0, a.id);
			} else {
				ws.float[a.id] = toFloat(a.id, a.to.float, a.from);
				ws.float[a.id].z = 99;
				Object.keys(ws.float).sort(function (x, y) { return ws.float[x].z - ws.float[y].z; }).forEach(function (q, i) { ws.float[q].z = i; });
			}
			changed();
		}
		function takeOut(id) { ws.left = ws.left.filter(function (q) { return q !== id; }); ws.right = ws.right.filter(function (q) { return q !== id; }); delete ws.float[id]; }
		/* Double-click: a docked panel floats near its dock; a floating one goes back to the end of the dock it came from. */
		function toggleFloat(id) {
			if (narrow()) return;
			if (ws.float[id]) { var from = ws.float[id].from; takeOut(id); ws[from].push(id); changed(); return; }
			var from2 = dockOf(id), a = area(), b = defs[id].el.getBoundingClientRect();
			var w = clamp(b.width, MIN_W, Math.min(MAX_W, 360)), h = clamp(b.height, MIN_H, 420);
			takeOut(id);
			ws.float[id] = toFloat(id, inside({ x: from2 === 'left' ? 16 : a.W - w - 16, y: 16 + 28 * (Object.keys(ws.float).length % 6), w: w, h: h }), from2);
			ws.float[id].z = 99;
			changed();
			raise(id);
		}

		/* ---- resizing a floating panel (corner grip) ---- */
		function startResize(e, id) {
			if (!ws.float[id] || narrow()) return;
			e.preventDefault(); e.stopPropagation();
			raise(id);
			var r0 = floatRect(id), x0 = e.clientX, y0 = e.clientY;
			act = { id: id, live: true };
			document.body.classList.add('sst-presizing');
			function mv(ev) {
				var a = area(), r = { x: r0.x, y: r0.y, w: clamp(r0.w + ev.clientX - x0, MIN_W, Math.min(MAX_W, a.W - r0.x)), h: clamp(r0.h + ev.clientY - y0, MIN_H, a.H - r0.y) };
				var L = lines(id), sx = nearest([r.x + r.w], L.xs), sy = nearest([r.y + r.h], L.ys);
				if (sx) r.w = clamp(r.w + sx.d, MIN_W, MAX_W); if (sy) r.h = Math.max(MIN_H, r.h + sy.d);
				showGuides(sx ? sx.at : null, sy ? sy.at : null);
				setRect(defs[id].el, r, false);
				act.r = r;
			}
			function up() {
				window.removeEventListener('pointermove', mv);
				document.body.classList.remove('sst-presizing');
				showGuides(null, null);
				var r = act && act.r; act = null;
				if (r) ws.float[id] = Object.assign(toFloat(id, r), { z: ws.float[id].z });
				changed();
			}
			window.addEventListener('pointermove', mv);
			window.addEventListener('pointerup', up, { once: true });
		}

		/* ---- dock widths ---- */
		['left', 'right'].forEach(function (k) {
			splits[k].addEventListener('pointerdown', function (e) {
				if (e.button !== 0) return;
				e.preventDefault();
				var x0 = e.clientX, w0 = ws.widths[k];
				document.body.classList.add('sst-presizing');
				function mv(ev) { ws.widths[k] = clamp(Math.round(w0 + (k === 'left' ? ev.clientX - x0 : x0 - ev.clientX)), DOCK_MIN, DOCK_MAX); docks[k].style.width = ws.widths[k] + 'px'; placeFloats(); }
				function up() { window.removeEventListener('pointermove', mv); document.body.classList.remove('sst-presizing'); keep(); }
				window.addEventListener('pointermove', mv);
				window.addEventListener('pointerup', up, { once: true });
			});
			splits[k].addEventListener('dblclick', function () { ws.widths[k] = o.defaults.widths[k]; changed(); });
		});

		/* ---- the Panels menu: show or hide each panel, reset the layout ---- */
		var menuEl = null;
		function renderMenu() {
			menuEl.textContent = '';
			ids.forEach(function (id) {
				var b = el('button', 'sst-pmenu-item' + (ws.closed[id] ? '' : ' is-on'));
				b.type = 'button'; b.setAttribute('role', 'menuitemcheckbox'); b.setAttribute('aria-checked', String(!ws.closed[id]));
				b.append(el('span', 'sst-pmenu-check', ws.closed[id] ? '' : '✓'), el('span', null, defs[id].title), el('small', null, ws.float[id] ? 'floating' : dockOf(id)));
				b.addEventListener('click', function () { if (ws.closed[id]) delete ws.closed[id]; else ws.closed[id] = true; changed(); });
				menuEl.appendChild(b);
			});
			/* Workspaces */
			menuEl.appendChild(el('div', 'sst-pmenu-head', 'Workspaces'));
			var names = Object.keys(named).sort(function (a, b) { return a.localeCompare(b); });
			if (!names.length) menuEl.appendChild(el('p', 'sst-pmenu-note', 'Save this layout to come back to it, on any computer.'));
			names.forEach(function (n) {
				var cur = n === ws.name, row = el('div', 'sst-pmenu-ws' + (cur ? ' is-current' : ''));
				var b = el('button', 'sst-pmenu-item'); b.type = 'button'; b.setAttribute('role', 'menuitemradio'); b.setAttribute('aria-checked', String(cur));
				b.append(el('span', 'sst-pmenu-check', cur ? '●' : ''), el('span', null, n), el('small', null, cur && changedFrom(n) ? 'changed' : ''));
				b.title = 'Load this workspace';
				b.addEventListener('click', function () { load(n); });
				var x = el('button', 'sst-pmenu-del', '×'); x.type = 'button'; x.title = 'Delete'; x.setAttribute('aria-label', 'Delete the workspace ' + n);
				x.addEventListener('click', function () { remove(n); });
				row.append(b, x);
				menuEl.appendChild(row);
			});
			if (ws.name && named[ws.name] && changedFrom(ws.name)) {
				var up = el('button', 'sst-pmenu-item is-act', 'Save changes to "' + ws.name + '"'); up.type = 'button';
				up.addEventListener('click', function () { saveAs(ws.name); });
				menuEl.appendChild(up);
			}
			var sv = el('button', 'sst-pmenu-item is-act', 'Save as a new workspace…'); sv.type = 'button';
			sv.addEventListener('click', function () { var n = window.prompt('Name this workspace (the panels, where they are, their sizes and which are open):', ws.name ? ws.name + ' 2' : ''); if (n) saveAs(n); });
			menuEl.appendChild(sv);
			var r = el('button', 'sst-pmenu-item is-reset', 'Reset the layout'); r.type = 'button';
			r.addEventListener('click', function () { reset(); menuEl.hidden = true; });
			menuEl.appendChild(r);
		}
		function menu() {
			var wrap = el('div', 'sst-pmenu-wrap'), btn = el('button', 'sst-btn is-ghost sst-pmenu-btn', 'Panels ▾');
			btn.type = 'button'; btn.setAttribute('aria-haspopup', 'menu'); btn.setAttribute('aria-expanded', 'false');
			menuEl = el('div', 'sst-pmenu'); menuEl.setAttribute('role', 'menu'); menuEl.hidden = true;
			btn.addEventListener('click', function () { menuEl.hidden = !menuEl.hidden; btn.setAttribute('aria-expanded', String(!menuEl.hidden)); if (!menuEl.hidden) renderMenu(); });
			document.addEventListener('pointerdown', onDocDown, true);
			wrap.append(btn, menuEl);
			return wrap;
		}
		function onDocDown(e) { if (menuEl && !menuEl.hidden && !e.target.closest('.sst-pmenu-wrap')) { menuEl.hidden = true; menuEl.previousSibling.setAttribute('aria-expanded', 'false'); } }
		function reset() { ws = norm(JSON.parse(JSON.stringify(o.defaults))); ws.float = {}; ws.folded = {}; ws.closed = {}; ws.name = ''; changed(); docks.left.scrollTop = docks.right.scrollTop = 0; }

		/* ---- named workspaces: saved layouts, loaded from the menu ---- */
		var named = Object.assign({}, o.named || {});
		function say(msg, kind) { if (o.notify) o.notify(msg, kind); }
		function stable(v) { /* JSON with sorted keys, to compare layouts */
			if (Array.isArray(v)) return '[' + v.map(stable).join(',') + ']';
			if (v && typeof v === 'object') return '{' + Object.keys(v).sort().map(function (k) { return JSON.stringify(k) + ':' + stable(v[k]); }).join(',') + '}';
			return JSON.stringify(v);
		}
		function layoutOf(l) { var c = JSON.parse(JSON.stringify(l)); delete c.name; return c; }
		function changedFrom(name) { return !named[name] || stable(layoutOf(norm(named[name]))) !== stable(layoutOf(ws)); }
		function persist(next, done) {
			if (!o.saveNamed) { named = next; done(); return; }
			o.saveNamed(next).then(function (saved) { named = Object.assign({}, saved || next); done(); })
				.catch(function (err) { say('Workspace not saved: ' + (err && err.message || 'error'), 'err'); });
		}
		function saveAs(name) {
			name = String(name || '').trim().slice(0, 60);
			if (!name) return;
			if (named[name] && name !== ws.name && !window.confirm('Replace the workspace "' + name + '"?')) return;
			if (!named[name] && Object.keys(named).length >= 30) { say('Up to 30 workspaces: delete one first.', 'err'); return; }
			var next = Object.assign({}, named); next[name] = layoutOf(ws);
			persist(next, function () { ws.name = name; keep(); say('Workspace "' + name + '" saved.'); if (menuEl && !menuEl.hidden) renderMenu(); });
		}
		function load(name) {
			if (!named[name]) return;
			ws = norm(JSON.parse(JSON.stringify(named[name]))); ws.name = name;
			changed(); docks.left.scrollTop = docks.right.scrollTop = 0;
		}
		function remove(name) {
			if (!window.confirm('Delete the workspace "' + name + '"? The panels stay where they are.')) return;
			var next = Object.assign({}, named); delete next[name];
			persist(next, function () { if (ws.name === name) { ws.name = ''; keep(); } if (menuEl && !menuEl.hidden) renderMenu(); });
		}
		/* Bring a panel into view: open it if folded, scroll its dock to it, flash it. */
		function reveal(id) {
			var d = defs[id]; if (!d || ws.closed[id]) return;
			if (ws.folded[id]) { delete ws.folded[id]; changed(); }
			if (ws.float[id]) raise(id); else d.el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			d.el.classList.remove('is-flash'); void d.el.offsetWidth; d.el.classList.add('is-flash');
		}

		var ro = window.ResizeObserver ? new ResizeObserver(placeFloats) : null;
		if (ro) ro.observe(work);
		narrowQ.addEventListener('change', apply);
		apply();
		return {
			el: function (id) { return defs[id] && defs[id].el; },
			reveal: reveal, menu: menu, reset: reset,
			destroy: function () { if (ro) ro.disconnect(); narrowQ.removeEventListener('change', apply); document.removeEventListener('pointerdown', onDocDown, true); line.remove(); }
		};
	}
	window.ScrimPanels = { create: create };
})();
