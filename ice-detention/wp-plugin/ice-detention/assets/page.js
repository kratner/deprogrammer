/*
 * FILE: page.js
 * PATH: ice-detention/wp-plugin/ice-detention/assets/page.js
 *
 * The Human Cost of Mass Detention: theme toggle and sharing (copied from AI Progress page.js,
 * 2027-01-01) and three charts: habeas petitions a month (line), deaths a month (columns) and
 * people held (one-day counts). Plain SVG, no libraries. Reads data/ice-data.json (window.ICD.data).
 * Every figure is also server-rendered in the page.
 */
(function () {
	'use strict';
	var root = document.documentElement;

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
		if (typeof window.gtag === 'function') { window.gtag('event', 'share', { method: method, content_type: 'page', item_id: 'ice-detention' }); }
	}
	function shareSetup() {
		var S = (window.ICD && window.ICD.share) || { url: location.href.split('#')[0], title: document.title, text: document.title };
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
					copy(tagged('substack')).then(function () { say('Link copied. Paste it into a Substack Note or post; it shows as a preview card with the chart.'); });
					window.open('https://substack.com/notes', '_blank', 'noopener');
				} else if (kind === 'instagram') {
					// Phones that can share files send the image straight to the Instagram app;
					// elsewhere the link downloads it.
					if (navigator.canShare && window.fetch && window.File) {
						ev.preventDefault();
						fetch(S.ig).then(function (r) { return r.blob(); }).then(function (blob) {
							var file = new File([blob], 'ice-detention.png', { type: 'image/png' });
							if (navigator.canShare({ files: [file] })) {
								copy(S.url).catch(function () {});
								say('Link copied for your caption or link sticker.');
								return navigator.share({ files: [file], title: S.title, text: S.text + ' ' + S.url });
							}
							var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'ice-detention-instagram.png';
							document.body.appendChild(a); a.click(); a.remove();
							say('Image saved. Post it on Instagram and add deprogrammer.org/mass-detention as a link sticker or in your bio.');
						}).catch(function () {});
					} else {
						say('Image saved. Post it on Instagram and add deprogrammer.org/mass-detention as a link sticker or in your bio.');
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
			a.addEventListener('click', function () { if (typeof window.gtag === 'function') { window.gtag('event', 'kofi_click', { placement: a.getAttribute('data-kofi'), page: 'ice-detention' }); } });
		});
	}
	shareSetup();

	/* ---- Charts ---- */
	var hosts = document.querySelectorAll('[data-icd-chart]');
	if (!hosts.length || !window.ICD) { return; }
	var MO = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
	var MOL = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
	var NS = 'http://www.w3.org/2000/svg';
	var fmt = function (v) { return Math.round(v).toLocaleString('en-US'); };
	var short = function (v) { return v >= 1000 ? (v / 1000).toLocaleString('en-US', { maximumFractionDigits: 1 }) + 'k' : String(v); };
	// Months as a number: 2024-01 = 0, 2024-02 = 1 ... (days add a fraction of a month).
	var mi = function (s) { var p = String(s).split('-'); return (+p[0] - 2024) * 12 + (+p[1] - 1) + (p[2] ? (+p[2] - 1) / 30.5 : 0); };
	var mlabel = function (ym) { var p = ym.split('-'); return MOL[+p[1] - 1] + ' ' + p[0]; };
	var dlabel = function (s) { var p = s.split('-'); return +p[2] + ' ' + MO[+p[1] - 1] + ' ' + p[0]; };
	var niceMax = function (v) { var e = Math.pow(10, Math.floor(Math.log10(v))), m = v / e; return (m <= 1 ? 1 : m <= 2 ? 2 : m <= 2.5 ? 2.5 : m <= 5 ? 5 : 10) * e; };

	fetch(window.ICD.data).then(function (r) { return r.json(); }).then(function (D) {
		hosts.forEach(function (el) { chart(el, D, el.getAttribute('data-icd-chart')); });
	}).catch(function (e) { if (window.console) { console.warn('ICE Detention:', e); } });

	function chart(el, D, kind) {
		var tip = document.createElement('div'); tip.className = 'act-tip'; el.appendChild(tip);
		var svg = document.createElementNS(NS, 'svg'); el.insertBefore(svg, tip);
		var pts, x0, x1, yMax, title, sub;
		if (kind === 'habeas') {
			pts = D.months.filter(function (m) { return m.habeas !== null; }).map(function (m) { return { x: mi(m.month), v: m.habeas, label: mlabel(m.month) }; });
			x0 = pts[0].x - 0.5; x1 = pts[pts.length - 1].x + 0.5;
			title = 'Habeas petitions a month'; sub = 'Filed by people in immigration detention';
		} else if (kind === 'deaths') {
			pts = D.months.map(function (m) { return { x: mi(m.month), v: m.deaths, label: mlabel(m.month) }; });
			x0 = -0.5; x1 = pts.length - 0.5;
			title = 'Deaths a month'; sub = 'In ICE custody';
		} else {
			pts = D.detention.points.map(function (p) { return { x: mi(p.date), v: p.count, label: dlabel(p.date) }; });
			x0 = Math.floor(pts[0].x); x1 = 36;
			title = 'People held'; sub = 'On the day of each count';
		}
		var vmax = Math.max.apply(null, pts.map(function (p) { return p.v; }));
		yMax = kind === 'deaths' ? 8 : niceMax(vmax * 1.08);
		var events = (D.events || []).map(function (e) { return { x: mi(e.date), label: e.label, short: e.short || e.label }; }).filter(function (e) { return e.x > x0 && e.x < x1; });

		function draw() {
			var W = el.clientWidth, narrow = W < 640;
			var big = kind === 'habeas';
			var H = big ? (narrow ? 340 : Math.min(460, Math.max(380, W * 0.4))) : (narrow ? 260 : 300);
			var pl = narrow ? 36 : 48, pr = narrow ? 10 : 20, pt = 48, pb = 28;
			var X = function (x) { return pl + (x - x0) / (x1 - x0) * (W - pl - pr); };
			var Y = function (v) { return pt + (1 - v / yMax) * (H - pt - pb); };
			var s = '<text class="icd-ytitle" x="0" y="14">' + title + '</text><text class="icd-ysub" x="0" y="32">' + sub + '</text>';
			var step = kind === 'deaths' ? 2 : yMax / 4;
			for (var v = 0; v <= yMax + 0.001; v += step) {
				s += '<line class="act-gridline" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + Y(v) + '" y2="' + Y(v) + '"/>';
				s += '<text x="' + (pl - 6) + '" y="' + (Y(v) + 4) + '" text-anchor="end">' + (kind === 'deaths' ? v : short(v)) + '</text>';
			}
			// Year ticks at each January, labels centred on the year's span.
			for (var yr = 2023; yr <= 2026; yr++) {
				var jan = (yr - 2024) * 12 - 0.5;
				if (jan > x0 && jan < x1) { s += '<line class="icd-yeartick" x1="' + X(jan) + '" x2="' + X(jan) + '" y1="' + (H - pb) + '" y2="' + (H - pb + 6) + '"/>'; }
				var a = Math.max(x0, jan), b = Math.min(x1, jan + 12);
				if (b - a >= 2) { s += '<text x="' + X((a + b) / 2) + '" y="' + (H - 6) + '" text-anchor="middle">' + (narrow && b - a < 5 ? "'" + String(yr).slice(2) : yr) + '</text>'; }
			}
			events.forEach(function (e, i) {
				s += '<line class="icd-event" x1="' + X(e.x) + '" x2="' + X(e.x) + '" y1="' + (pt - 4) + '" y2="' + (H - pb) + '"/>';
				if (!narrow || big) { var left = X(e.x) < W * 0.35; // near the left edge the label goes right of its line
					s += '<text class="icd-eventlbl" x="' + (X(e.x) + (left ? 5 : -5)) + '" y="' + (pt + 10 + i * 16) + '" text-anchor="' + (left ? 'start' : 'end') + '">' + (narrow ? e.short : e.label) + '</text>'; }
			});
			if (kind === 'deaths') {
				var bw = Math.max(2, (W - pl - pr) / (x1 - x0) * 0.72);
				pts.forEach(function (p) {
					if (p.v > 0) { s += '<rect class="icd-col" x="' + (X(p.x) - bw / 2) + '" y="' + Y(p.v) + '" width="' + bw + '" height="' + (Y(0) - Y(p.v)) + '" rx="2"/>'; }
				});
			} else {
				var line = pts.map(function (p, i) { return (i ? 'L' : 'M') + X(p.x).toFixed(1) + ' ' + Y(p.v).toFixed(1); }).join('');
				if (big) { s += '<path class="icd-area" d="' + line + 'L' + X(pts[pts.length - 1].x) + ' ' + Y(0) + 'L' + X(pts[0].x) + ' ' + Y(0) + 'Z"/>'; }
				// Long gaps between counts are drawn dashed: nothing was published in between.
				for (var i = 1; i < pts.length; i++) {
					var gap = kind === 'held' && pts[i].x - pts[i - 1].x > 4;
					s += '<line class="icd-line icd-line-' + kind + (gap ? ' icd-gapline' : '') + '" x1="' + X(pts[i - 1].x) + '" y1="' + Y(pts[i - 1].v) + '" x2="' + X(pts[i].x) + '" y2="' + Y(pts[i].v) + '"/>';
				}
				if (kind === 'held') { pts.forEach(function (p) { s += '<circle class="icd-dot" cx="' + X(p.x) + '" cy="' + Y(p.v) + '" r="4.5"/>'; }); }
				if (big) {
					var first = pts[0], top = pts.reduce(function (a, c) { return c.v > a.v ? c : a; }), last = pts[pts.length - 1];
					s += '<circle class="icd-dot icd-dot-hab" cx="' + X(first.x) + '" cy="' + Y(first.v) + '" r="4.5"/>';
					s += '<circle class="icd-dot icd-dot-hab" cx="' + X(top.x) + '" cy="' + Y(top.v) + '" r="4.5"/>';
					s += '<text class="act-lbl" x="' + (X(first.x) + 8) + '" y="' + (Y(first.v) - 10) + '">' + fmt(first.v) + (narrow ? '' : ' in ' + first.label) + '</text>';
					s += '<text class="act-lbl" x="' + (X(top.x) - 8) + '" y="' + (Y(top.v) - 12) + '" text-anchor="end">' + fmt(top.v) + (narrow ? '' : ' in ' + top.label) + '</text>';
					if (!narrow) { s += '<text class="act-lbl" x="' + (X(last.x) + 4) + '" y="' + (Y(last.v) + 22) + '" text-anchor="end">' + fmt(last.v) + '</text>'; }
				} else {
					var hi = pts.reduce(function (a, c) { return c.v > a.v ? c : a; });
					s += '<text class="act-lbl" x="' + (X(hi.x) - 8) + '" y="' + (Y(hi.v) - 10) + '" text-anchor="end">' + fmt(hi.v) + '</text>';
					s += '<text class="act-lbl" x="' + (X(pts[0].x) + 6) + '" y="' + (Y(pts[0].v) - 10) + '">' + fmt(pts[0].v) + '</text>';
				}
			}
			s += '<line class="icd-x" y1="' + pt + '" y2="' + (H - pb) + '" opacity="0"/>';
			s += '<rect class="icd-hit" x="' + pl + '" y="' + pt + '" width="' + (W - pl - pr) + '" height="' + (H - pt - pb) + '" fill="transparent"/>';
			svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
			svg.setAttribute('height', H);
			svg.innerHTML = s;

			var hit = svg.querySelector('.icd-hit'), xl = svg.querySelector('.icd-x');
			var unit = kind === 'habeas' ? 'petitions' : kind === 'deaths' ? 'deaths' : 'people held';
			function move(ev) {
				var b = svg.getBoundingClientRect(), x = x0 + (ev.clientX - b.left - pl) / (W - pl - pr) * (x1 - x0);
				var p = pts.reduce(function (a, c) { return Math.abs(c.x - x) < Math.abs(a.x - x) ? c : a; });
				tip.innerHTML = '<b>' + p.label + '</b><div class="row"><span><i class="k icd-k-' + kind + '"></i>' + unit + '</span><span>' + fmt(p.v) + '</span></div>';
				xl.setAttribute('x1', X(p.x)); xl.setAttribute('x2', X(p.x)); xl.setAttribute('opacity', 1);
				tip.classList.add('on');
				var tw = tip.offsetWidth, left = X(p.x) + 14;
				if (left + tw > W) { left = X(p.x) - tw - 14; }
				tip.style.left = Math.max(0, left) + 'px';
				tip.style.top = Math.max(0, ev.clientY - b.top - 60) + 'px';
			}
			hit.addEventListener('pointermove', move);
			hit.addEventListener('pointerdown', move);
			hit.addEventListener('pointerleave', function () { tip.classList.remove('on'); xl.setAttribute('opacity', 0); });
		}
		draw();
		listeners.push(draw);
		var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(draw, 120); });
	}
})();
