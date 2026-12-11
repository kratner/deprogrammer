/*
 * FILE: tracker.js
 * PATH: aid-tracker/wp-plugin/aid-cuts-tracker/assets/tracker.js
 *
 * Aid Cuts Tracker: theme toggle, the live "projected so far" counter, the 2025-2030
 * timeline (Lancet projection vs independent estimates) and the world heat map. Reads
 * data/tracker.json (window.ACT.data) and the world-atlas 110m countries (window.ACT.world).
 * Every figure here is also server-rendered in the page, so nothing is lost without JS.
 */
(function () {
	'use strict';
	var root = document.documentElement;
	var DAY = 864e5;
	var fmt = function (v) { return Math.round(v).toLocaleString('en-US'); };
	var fmtM = function (v) { return v >= 1e6 ? (v / 1e6).toFixed(v >= 1e7 ? 1 : 2).replace(/\.?0+$/, '') + 'M' : v >= 1e3 ? Math.round(v / 1e3) + 'K' : fmt(v); };
	var money = function (v) { return v >= 1e9 ? '$' + (v / 1e9).toFixed(2) + 'B' : v >= 1e6 ? '$' + (v / 1e6).toFixed(1) + 'M' : '$' + fmt(v); };
	var parse = function (s) { return new Date(s + 'T00:00:00Z'); };
	var css = function (name) { return getComputedStyle(root).getPropertyValue(name).trim(); };
	var dateFmt = function (d) { return d.toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }); };

	/* ---- Theme toggle (same localStorage key as the network page) ---- */
	var themeBtn = document.querySelector('.act-theme');
	var listeners = [];
	function isDark() {
		var t = root.getAttribute('data-theme');
		return t ? t === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
	}
	if (themeBtn) {
		themeBtn.hidden = false;
		themeBtn.addEventListener('click', function () {
			var next = isDark() ? 'light' : 'dark';
			root.setAttribute('data-theme', next);
			try { localStorage.setItem('cn-theme', next); } catch (e) { /* private mode */ }
			listeners.forEach(function (fn) { fn(); });
		});
	}
	window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () { listeners.forEach(function (fn) { fn(); }); });

	/* ---- Sharing ---- */
	function track(method) {
		// GA4 through the site's existing Google tag, when present (no new scripts).
		if (typeof window.gtag === 'function') { window.gtag('event', 'share', { method: method, content_type: 'page', item_id: 'aid-cuts' }); }
	}
	function shareSetup() {
		var S = (window.ACT && window.ACT.share) || { url: location.href.split('#')[0], title: document.title, text: document.title };
		var tagged = function (src) { return S.url + (S.url.indexOf('?') < 0 ? '?' : '&') + 'utm_source=' + src + '&utm_medium=share'; };
		function copy(text) {
			if (navigator.clipboard && window.isSecureContext) { return navigator.clipboard.writeText(text); }
			var t = document.createElement('textarea'); t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
			document.body.appendChild(t); t.select();
			try { document.execCommand('copy'); } finally { document.body.removeChild(t); }
			return Promise.resolve();
		}
		document.querySelectorAll('[data-act-share]').forEach(function (box) {
			var msg = box.querySelector('.act-share-msg');
			var say = function (t) { msg.textContent = t; clearTimeout(box._t); box._t = setTimeout(function () { msg.textContent = ''; }, 6000); };
			var nat = box.querySelector('[data-share=native]');
			if (nat && navigator.share) { nat.hidden = false; }
			box.querySelectorAll('[data-share=copy],[data-share=substack]').forEach(function (b) { b.hidden = false; });
			box.addEventListener('click', function (ev) {
				var b = ev.target.closest('[data-share]'); if (!b) { return; }
				var kind = b.getAttribute('data-share');
				track(kind);
				if (kind === 'native') {
					ev.preventDefault();
					navigator.share({ title: S.title, text: S.text, url: tagged('native') }).catch(function () {});
				} else if (kind === 'copy') {
					copy(tagged('copy')).then(function () { say('Link copied.'); });
				} else if (kind === 'substack') {
					copy(tagged('substack')).then(function () { say('Link copied. Paste it into a Substack Note or post; it shows as a preview card with the map.'); });
					window.open('https://substack.com/notes', '_blank', 'noopener');
				} else if (kind === 'instagram') {
					// Phones that can share files send the image straight to the Instagram app;
					// elsewhere the link downloads it.
					if (navigator.canShare && window.fetch && window.File) {
						ev.preventDefault();
						fetch(S.ig).then(function (r) { return r.blob(); }).then(function (blob) {
							var file = new File([blob], 'aid-cuts-tracker.png', { type: 'image/png' });
							if (navigator.canShare({ files: [file] })) {
								copy(S.url).catch(function () {});
								say('Link copied for your caption or link sticker.');
								return navigator.share({ files: [file], title: S.title, text: S.text + ' ' + S.url });
							}
							var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'aid-cuts-tracker-instagram.png';
							document.body.appendChild(a); a.click(); a.remove();
							say('Image saved. Post it on Instagram and add deprogrammer.org/aid-cuts as a link sticker or in your bio.');
						}).catch(function () {});
					} else {
						say('Image saved. Post it on Instagram and add deprogrammer.org/aid-cuts as a link sticker or in your bio.');
					}
				} else {
					// Facebook / X / Bluesky open their own share window from the link.
					var href = b.getAttribute('href');
					if (href) {
						ev.preventDefault();
						window.open(href.replace(encodeURIComponent(S.url), encodeURIComponent(tagged(kind))), 'act-share', 'width=600,height=640,noopener');
					}
				}
			});
		});
		// Top-bar Share: the native sheet on phones, else jump to the share row at the end.
		var top = document.querySelector('[data-act-share-top]');
		if (top && navigator.share) {
			top.addEventListener('click', function (ev) { ev.preventDefault(); track('native-topbar'); navigator.share({ title: S.title, text: S.text, url: tagged('native') }).catch(function () {}); });
		}
		document.querySelectorAll('[data-kofi]').forEach(function (a) {
			a.addEventListener('click', function () { if (typeof window.gtag === 'function') { window.gtag('event', 'kofi_click', { placement: a.getAttribute('data-kofi'), page: 'aid-cuts' }); } });
		});
	}
	shareSetup();

	if (!window.ACT || !window.d3) { return; }

	Promise.all([
		fetch(window.ACT.data).then(function (r) { return r.json(); }),
		fetch(window.ACT.world).then(function (r) { return r.json(); })
	]).then(function (res) {
		var data = res[0], world = res[1];
		ticker(data);
		var tl = timeline(data);
		var mp = map(data, world);
		listeners.push(function () { tl && tl.draw(); mp && mp.paint(); });
		var t;
		window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(function () { tl && tl.draw(); mp && mp.draw(); }, 120); });
	}).catch(function (e) { if (window.console) { console.warn('Aid Cuts Tracker:', e); } });

	/* ---- Projection model: the 2030 totals spread evenly over the period ---- */
	function model(p) {
		var t0 = parse(p.start).getTime(), t1 = parse(p.end).getTime() + DAY;
		function frac(t) { return Math.max(0, Math.min(1, (t - t0) / (t1 - t0))); }
		return {
			t0: t0, t1: t1,
			at: function (t, k, which) { return p[k][which || 'central'] * frac(t); },
			perMs: p.total.central / (t1 - t0)
		};
	}

	/* ---- Live counter ---- */
	function ticker(data) {
		var el = document.querySelector('[data-act-ticker]');
		if (!el) { return; }
		var m = model(data.estimates.projection);
		var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		function tick() { el.textContent = fmt(m.at(Date.now(), 'total')); }
		tick();
		// About one projected death every 13 seconds; update once a second.
		if (!reduce) { setInterval(tick, 1000); }
	}

	/* ---- Timeline ---- */
	function timeline(data) {
		var host = document.querySelector('[data-act-timeline]');
		if (!host) { return null; }
		var p = data.estimates.projection, m = model(p);
		var pts = data.estimates.estimates.filter(function (e) { return e.total; }).map(function (e) {
			return { d: parse(e.date), v: e.total, lo: e.low || e.total, hi: e.high || e.total, label: e.label, e: e };
		}).sort(function (a, b) { return a.d - b.d; });
		var range = 'all';
		var seg = host.closest('section').querySelector('.act-seg');
		if (seg) {
			seg.hidden = false;
			seg.addEventListener('click', function (ev) {
				var b = ev.target.closest('button'); if (!b) { return; }
				range = b.getAttribute('data-range');
				seg.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
				draw();
			});
		}
		var tip = document.createElement('div'); tip.className = 'act-tip'; host.appendChild(tip);

		function draw() {
			d3.select(host).select('svg').remove();
			var W = host.clientWidth, narrow = W < 560;
			var H = narrow ? 300 : 380;
			var M = { t: 16, r: narrow ? 16 : 104, b: 30, l: narrow ? 44 : 56 };
			var now = Date.now();
			var xEnd = range === 'all' ? m.t1 : Math.max(now, pts.length ? pts[pts.length - 1].d.getTime() : now) + 75 * DAY;
			var x = d3.scaleUtc().domain([m.t0, xEnd]).range([M.l, W - M.r]);
			var yMax = range === 'all' ? p.total.high : Math.max(m.at(xEnd, 'total', 'high'), d3.max(pts, function (q) { return q.hi; }) || 0);
			var y = d3.scaleLinear().domain([0, yMax]).nice().range([H - M.b, M.t]);
			var svg = d3.select(host).insert('svg', ':first-child').attr('viewBox', [0, 0, W, H]).attr('role', 'img')
				.attr('aria-label', 'Cumulative projected deaths 2025 to 2030 compared with estimates to date');

			// grid + axes
			svg.append('g').selectAll('line').data(y.ticks(5)).join('line').attr('class', 'act-gridline')
				.attr('x1', M.l).attr('x2', W - M.r).attr('y1', y).attr('y2', y);
			svg.append('g').attr('class', 'act-axis').attr('transform', 'translate(0,' + (H - M.b) + ')')
				.call(d3.axisBottom(x).tickValues(x.ticks(range === 'all' ? d3.utcYear.every(1) : (narrow ? 4 : 8)).filter(function (t) { return t < m.t1; })).tickSizeOuter(0)
					.tickFormat(range === 'all' ? d3.utcFormat('%Y') : d3.utcFormat(narrow ? '%b %y' : '%b %Y')))
				.call(function (g) { g.select('.domain').remove(); });
			svg.append('g').attr('class', 'act-axis').attr('transform', 'translate(' + M.l + ',0)')
				.call(d3.axisLeft(y).ticks(5).tickSize(0).tickPadding(8).tickFormat(fmtM))
				.call(function (g) { g.select('.domain').remove(); });

			var proj = css('--act-proj'), est = css('--act-est');
			var steps = d3.range(m.t0, xEnd + 1, Math.max(DAY, (xEnd - m.t0) / 120));
			steps.push(xEnd);
			// uncertainty band
			svg.append('path').datum(steps).attr('fill', css('--act-proj-band'))
				.attr('d', d3.area().x(function (t) { return x(t); })
					.y0(function (t) { return y(m.at(t, 'total', 'low')); })
					.y1(function (t) { return y(m.at(t, 'total', 'high')); }));
			var line = function (k) { return d3.line().x(function (t) { return x(t); }).y(function (t) { return y(m.at(t, k)); }); };
			svg.append('path').datum(steps).attr('fill', 'none').attr('stroke', proj).attr('stroke-width', 2).attr('d', line('total'));
			svg.append('path').datum(steps).attr('fill', 'none').attr('stroke', proj).attr('stroke-width', 2).attr('stroke-dasharray', '6 4').attr('d', line('under5'));

			// direct labels at the right end (wide) or inside (narrow)
			var endT = xEnd;
			var lx = narrow ? x(endT) - 4 : x(endT) + 8, anchor = narrow ? 'end' : 'start';
			var ly1 = y(m.at(endT, 'total')), ly2 = y(m.at(endT, 'under5'));
			if (narrow) { ly1 -= 10; ly2 -= 10; }
			if (Math.abs(ly1 - ly2) < 30) { ly2 = ly1 + 30; }
			svg.append('text').attr('class', 'act-lbl act-lbl-proj').attr('x', lx).attr('y', ly1).attr('text-anchor', anchor).attr('dy', '0.32em')
				.text(range === 'all' ? fmtM(p.total.central) + ', all ages' : 'All ages');
			svg.append('text').attr('class', 'act-lbl').attr('x', lx).attr('y', ly2).attr('text-anchor', anchor).attr('dy', '0.32em')
				.text(range === 'all' ? fmtM(p.under5.central) + ', under 5' : 'Under 5');

			// today
			if (now < xEnd) {
				var tg = svg.append('g').attr('class', 'act-today');
				tg.append('line').attr('x1', x(now)).attr('x2', x(now)).attr('y1', M.t).attr('y2', H - M.b);
				var nearEdge = x(now) > W - M.r - 50;
				tg.append('text').attr('x', x(now) + (nearEdge ? -4 : 4)).attr('y', M.t + 10).attr('text-anchor', nearEdge ? 'end' : 'start').text('Today');
			}

			// estimates: range whisker + point (2px surface ring)
			var g = svg.append('g');
			pts.forEach(function (q) {
				if (q.hi > q.lo) {
					g.append('line').attr('x1', x(q.d)).attr('x2', x(q.d)).attr('y1', y(q.lo)).attr('y2', y(q.hi))
						.attr('stroke', est).attr('stroke-width', 2).attr('stroke-linecap', 'round');
				}
				g.append('circle').attr('cx', x(q.d)).attr('cy', y(q.v)).attr('r', 5.5).attr('fill', est)
					.attr('stroke', css('--act-surface')).attr('stroke-width', 2);
			});
			if (range === 'near' && !narrow) {
				pts.forEach(function (q) {
					g.append('text').attr('class', 'act-lbl').attr('x', x(q.d) + 10).attr('y', y(q.v)).attr('dy', '0.32em')
						.text(q.label.replace(/\s*\(.*\)|,.*$/g, ''));
				});
			} else if (pts.length) {
				var last = pts[pts.length - 1];
				g.append('text').attr('class', 'act-lbl').attr('x', x(last.d) + 10).attr('y', y(last.v) + (range === 'all' ? -12 : 0)).attr('dy', '0.32em')
					.text('Estimates so far');
			}

			// hover: crosshair + tooltip
			var cross = svg.append('line').attr('stroke', css('--act-muted')).attr('stroke-width', 1).attr('y1', M.t).attr('y2', H - M.b).attr('opacity', 0);
			svg.append('rect').attr('x', M.l).attr('y', M.t).attr('width', W - M.l - M.r).attr('height', H - M.t - M.b).attr('fill', 'transparent')
				.on('pointermove', function (ev) {
					var px = d3.pointer(ev)[0], t = x.invert(px).getTime();
					var near = null;
					pts.forEach(function (q) { if (Math.abs(x(q.d) - px) < 14 && (!near || Math.abs(x(q.d) - px) < Math.abs(x(near.d) - px))) { near = q; } });
					if (near) { t = near.d.getTime(); }
					cross.attr('x1', x(t)).attr('x2', x(t)).attr('opacity', 1);
					var h = '<b>' + dateFmt(new Date(t)) + '</b>' +
						'<div class="row"><span><i class="k" style="background:' + proj + '"></i>Projected, all ages</span><span>' + fmt(m.at(t, 'total')) + '</span></div>' +
						'<div class="row"><span>&nbsp;&nbsp;&nbsp;&nbsp;range</span><span>' + fmtM(m.at(t, 'total', 'low')) + ' to ' + fmtM(m.at(t, 'total', 'high')) + '</span></div>' +
						'<div class="row"><span><i class="k" style="background:' + proj + ';opacity:.6"></i>Projected, under 5</span><span>' + fmt(m.at(t, 'under5')) + '</span></div>';
					if (near) {
						h += '<div class="row" style="margin-top:6px"><span><i class="k" style="background:' + est + '"></i>' + near.label + '</span><span>' + fmt(near.v) + (near.hi > near.v ? ' to ' + fmt(near.hi) : '') + '</span></div>';
					}
					tip.innerHTML = h;
					var tw = tip.offsetWidth, left = x(t) + 14;
					if (left + tw > W) { left = x(t) - tw - 14; }
					tip.style.left = Math.max(0, left) + 'px';
					tip.style.top = (M.t + 8) + 'px';
					tip.classList.add('on');
				})
				.on('pointerleave', function () { tip.classList.remove('on'); cross.attr('opacity', 0); });
		}
		draw();
		return { draw: draw };
	}

	/* ---- World heat map ---- */
	function map(data, world) {
		var host = document.querySelector('[data-act-map]');
		if (!host || !window.topojson) { return null; }
		var byId = {};
		data.countries.forEach(function (c) {
			if (c.id) { byId[String(c.id).padStart(3, '0')] = c; }
		});
		var feats = topojson.feature(world, world.objects.countries).features.filter(function (f) { return f.id !== '010'; }); // drop Antarctica
		var LAYERS = {
			deaths: { v: function (c) { return c.implied_deaths; }, f: fmt, unit: 'implied deaths',
				sub: 'Implied deaths in fiscal year 2025 from the drop in US global health and humanitarian aid to each country, FY2024 to FY2025, at the Center for Global Development’s cost per life saved. Darker red is higher.' },
			cut: { v: function (c) { return c.cut; }, f: money, unit: 'aid cut',
				sub: 'Drop in US global health and humanitarian aid obligations to each country, fiscal year 2024 to 2025 (USAspending.gov). Darker red is a bigger cut.' },
			percap: { v: function (c) { return c.pop ? c.cut / c.pop : null; }, f: function (v) { return '$' + v.toFixed(2); }, unit: 'cut per person',
				sub: 'The same drop in aid divided by population (World Bank, 2024): how hard the cut lands on each country. Darker red is higher.' }
		};
		var layer = 'deaths';
		var section = host.closest('section');
		var seg = section.querySelector('.act-seg'), sub = section.querySelector('[data-act-map-sub]'), legend = section.querySelector('[data-act-legend]');
		if (seg) {
			seg.hidden = false;
			seg.addEventListener('click', function (ev) {
				var b = ev.target.closest('button'); if (!b) { return; }
				layer = b.getAttribute('data-layer');
				seg.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
				if (sub) { sub.textContent = LAYERS[layer].sub; }
				paint();
			});
		}
		var tip = document.createElement('div'); tip.className = 'act-tip'; host.appendChild(tip);
		var svg, paths, color;

		function scale() {
			var L = LAYERS[layer];
			var vals = data.countries.map(L.v).filter(function (v) { return v != null && v > 0; });
			// Square-root scale: the cuts are heavy-tailed; a linear ramp would leave most of
			// Africa pale beside the few largest totals.
			var max = d3.quantile(vals.sort(d3.ascending), 0.98) || 1;
			var ramp = [0, 1, 2, 3, 4, 5].map(function (i) { return css('--act-ramp-' + i); });
			var interp = d3.interpolateRgbBasis(ramp);
			color = function (v) { return v == null ? css('--act-nodata') : interp(Math.min(1, Math.sqrt(Math.max(0, v) / max))); };
			color.max = max; color.ramp = ramp;
		}

		function draw() {
			d3.select(host).select('svg').remove();
			var W = host.clientWidth, H = Math.round(W / 2);
			var proj = d3.geoEqualEarth().fitExtent([[4, 4], [W - 4, H - 4]], { type: 'FeatureCollection', features: feats });
			var path = d3.geoPath(proj);
			svg = d3.select(host).insert('svg', ':first-child').attr('viewBox', [0, 0, W, H]).attr('role', 'img')
				.attr('aria-label', 'World map shaded by the drop in US aid in 2025; the country table below has the figures');
			paths = svg.append('g').selectAll('path').data(feats).join('path').attr('class', function (f) { return 'c' + (byId[f.id] ? ' has' : ''); }).attr('d', path)
				.on('pointermove', function (ev, f) {
					var c = byId[f.id], name = c ? c.name : (f.properties && f.properties.name) || '';
					var h = '<b>' + name + '</b>';
					if (c) {
						h += '<div class="row"><span>Implied deaths, FY2025</span><span>' + fmt(c.implied_deaths) + '</span></div>' +
							'<div class="row"><span>Health aid</span><span>' + money(c.health.fy2024) + ' → ' + money(c.health.fy2025) + '</span></div>' +
							'<div class="row"><span>Humanitarian aid</span><span>' + money(c.humanitarian.fy2024) + ' → ' + money(c.humanitarian.fy2025) + '</span></div>' +
							(c.pop ? '<div class="row"><span>Cut per person</span><span>$' + (c.cut / c.pop).toFixed(2) + '</span></div>' : '');
					} else {
						h += '<div>No US health or humanitarian aid recorded</div>';
					}
					tip.innerHTML = h;
					var r = host.getBoundingClientRect(), px = ev.clientX - r.left, py = ev.clientY - r.top;
					var tw = tip.offsetWidth, th = tip.offsetHeight;
					tip.style.left = Math.max(0, Math.min(W - tw, px + 14)) + 'px';
					tip.style.top = Math.max(0, py - th - 12) + 'px';
					tip.classList.add('on');
				})
				.on('pointerleave', function () { tip.classList.remove('on'); });
			paint();
		}

		function paint() {
			if (!paths) { return; }
			scale();
			var L = LAYERS[layer];
			paths.attr('fill', function (f) { var c = byId[f.id]; return color(c ? L.v(c) : null); });
			if (legend) {
				legend.innerHTML = '<span>0</span><span class="ramp">' + color.ramp.map(function (h) { return '<span style="background:' + h + '"></span>'; }).join('') +
					'</span><span>' + L.f(color.max) + '+ ' + L.unit + '</span><span><i class="nd"></i> no data</span>';
			}
		}
		draw();
		return { draw: draw, paint: paint };
	}
})();
