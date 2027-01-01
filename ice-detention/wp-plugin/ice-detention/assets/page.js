/*
 * FILE: page.js
 * PATH: ice-detention/wp-plugin/ice-detention/assets/page.js
 *
 * The Human Cost of Mass Detention: theme toggle and sharing (copied from AI Progress page.js,
 * 2027-01-01) and one chart (1.1.0; Keith: "condense the line charts into a single chart"): habeas
 * petitions, deaths (6-month average) and people held, each as a multiple of its 2024 level, log
 * scale. Plain SVG, no libraries. Reads data/ice-data.json (window.ICD.data).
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

	/* ---- The chart: all four series as multiples of their 2024 level (log scale) ---- */
	var host = document.querySelector('[data-icd-chart]');
	if (!host || !window.ICD) { return; }
	var MO = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
	var NS = 'http://www.w3.org/2000/svg';
	var fmt = function (v, d) { return (+v).toLocaleString('en-US', { maximumFractionDigits: d || 0 }); };
	var times = function (v) { return (v >= 10 ? fmt(v) : fmt(v, 1)) + '×'; };
	// Months as a number: 2024-01 = 0 (days add a fraction of a month).
	var mi = function (s) { var p = String(s).split('-'); return (+p[0] - 2024) * 12 + (+p[1] - 1) + (p[2] ? (+p[2] - 1) / 30.5 : 0); };
	var ml = function (s) { var p = String(s).split('-'); return (p[2] ? +p[2] + ' ' : '') + MO[+p[1] - 1] + ' ' + p[0]; };

	fetch(window.ICD.data).then(function (r) { return r.json(); }).then(function (D) { chart(host, D); })
		.catch(function (e) { if (window.console) { console.warn('Mass detention:', e); } });

	function chart(el, D) {
		var tip = document.createElement('div'); tip.className = 'act-tip'; el.appendChild(tip);
		var svg = document.createElementNS(NS, 'svg'); el.insertBefore(svg, tip);
		var I = D.index, B = I.base;
		var S = [
			{ k: 'habeas', name: 'Habeas petitions', end: 'petitions', pts: I.habeas, unit: function (p) { return fmt(p.v) + ' filed'; } },
			{ k: 'deaths', name: 'Deaths in custody', end: 'deaths', pts: I.deaths, unit: function (p) { return fmt(p.v, 1) + ' a month (6-month avg.)'; } },
			{ k: 'bookins', name: 'Booked in', end: 'booked in', pts: I.bookins, unit: function (p) { return fmt(p.v) + ' that month'; } },
			{ k: 'held', name: 'People held', end: 'people held', pts: I.held, unit: function (p) { return fmt(p.v) + ' on ' + ml(p.x); }, dots: true }
		];
		S.forEach(function (s) { s.pts.forEach(function (p) { p.t = mi(p.x); }); });
		var x0 = -0.5, x1 = 35.5, lo = 0.5, hi = 400;
		var ticks = [0.5, 1, 2, 5, 10, 20, 50, 100, 200];
		var events = (D.events || []).map(function (e) { return { t: mi(e.date), label: e.label, short: e.short || e.label }; });

		function draw() {
			var W = el.clientWidth, narrow = W < 640;
			var H = narrow ? 400 : Math.min(520, Math.max(440, W * 0.44));
			var pl = narrow ? 38 : 48, pr = narrow ? 70 : 118, pt = 52, pb = 28;
			var X = function (t) { return pl + (t - x0) / (x1 - x0) * (W - pl - pr); };
			var Y = function (v) { return pt + (1 - (Math.log(v) - Math.log(lo)) / (Math.log(hi) - Math.log(lo))) * (H - pt - pb); };
			var s = '<text class="icd-ytitle" x="0" y="14">Times the 2024 level</text><text class="icd-ysub" x="0" y="32">Each step up the scale multiplies, so all four fit</text>';
			ticks.forEach(function (v) {
				s += '<line class="act-gridline' + (v === 1 ? ' icd-base' : '') + '" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + Y(v) + '" y2="' + Y(v) + '"/>';
				s += '<text x="' + (pl - 6) + '" y="' + (Y(v) + 4) + '" text-anchor="end">' + v + '×</text>';
			});
			s += '<text class="icd-baselbl" x="' + (W - pr - 4) + '" y="' + (Y(1) + 15) + '" text-anchor="end">2024 level</text>';
			for (var yr = 2024; yr <= 2026; yr++) {
				var jan = (yr - 2024) * 12 - 0.5;
				if (yr > 2024) { s += '<line class="icd-yeartick" x1="' + X(jan) + '" x2="' + X(jan) + '" y1="' + (H - pb) + '" y2="' + (H - pb + 6) + '"/>'; }
				s += '<text x="' + X(jan + 6) + '" y="' + (H - 6) + '" text-anchor="middle">' + yr + '</text>';
			}
			events.forEach(function (e, i) {
				var left = X(e.t) < W * 0.35;
				s += '<line class="icd-event" x1="' + X(e.t) + '" x2="' + X(e.t) + '" y1="' + (pt - 4) + '" y2="' + (H - pb) + '"/>';
				s += '<text class="icd-eventlbl" x="' + (X(e.t) + (left ? 5 : -5)) + '" y="' + (pt + 10 + i * 16) + '" text-anchor="' + (left ? 'start' : 'end') + '">' + (narrow ? e.short : e.label) + '</text>';
			});
			S.forEach(function (sr) {
				var P = sr.pts;
				for (var i = 1; i < P.length; i++) {
					var gap = P[i].t - P[i - 1].t > (sr.dots ? 4 : 1.5); // nothing published in between
					s += '<line class="icd-line icd-line-' + sr.k + (gap ? ' icd-gapline' : '') + '" x1="' + X(P[i - 1].t) + '" y1="' + Y(P[i - 1].i) + '" x2="' + X(P[i].t) + '" y2="' + Y(P[i].i) + '"/>';
				}
				if (sr.dots) { P.forEach(function (p) { s += '<circle class="icd-dot" cx="' + X(p.t) + '" cy="' + Y(p.i) + '" r="4"/>'; }); }
			});
			// End labels, nudged apart when they'd overlap.
			var ends = S.map(function (sr) { var p = sr.pts[sr.pts.length - 1]; return { sr: sr, p: p, y: Y(p.i) }; }).sort(function (a, b) { return a.y - b.y; });
			for (var j = 1; j < ends.length; j++) { if (ends[j].y - ends[j - 1].y < 40) { ends[j].y = ends[j - 1].y + 40; } }
			ends.forEach(function (e) {
				var x = X(x1) + 8;
				s += '<circle class="icd-enddot icd-fill-' + e.sr.k + '" cx="' + X(e.p.t) + '" cy="' + Y(e.p.i) + '" r="4.5"/>';
				s += '<text class="icd-endnum icd-fill-' + e.sr.k + '" x="' + x + '" y="' + (e.y + 2) + '">' + times(e.p.i) + '</text>';
				s += '<text class="icd-endlbl" x="' + x + '" y="' + (e.y + 18) + '">' + e.sr.end + '</text>';
			});
			s += '<line class="icd-x" y1="' + pt + '" y2="' + (H - pb) + '" opacity="0"/>';
			s += '<rect class="icd-hit" x="' + pl + '" y="' + pt + '" width="' + (W - pl - pr) + '" height="' + (H - pt - pb) + '" fill="transparent"/>';
			svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
			svg.setAttribute('height', H);
			svg.innerHTML = s;

			var hit = svg.querySelector('.icd-hit'), xl = svg.querySelector('.icd-x');
			function move(ev) {
				var b = svg.getBoundingClientRect(), t = x0 + (ev.clientX - b.left - pl) / (W - pl - pr) * (x1 - x0);
				var m = Math.max(0, Math.min(35, Math.round(t)));
				var rows = '';
				S.forEach(function (sr) {
					var near = sr.pts.reduce(function (a, c) { return Math.abs(c.t - m) < Math.abs(a.t - m) ? c : a; });
					if (Math.abs(near.t - m) > (sr.dots ? 1.5 : 0.5)) { return; }
					rows += '<div class="row"><span><i class="k icd-k-' + sr.k + '"></i>' + sr.name + '</span><span>' + times(near.i) + '</span></div><div class="icd-tipsub">' + sr.unit(near) + '</div>';
				});
				if (!rows) { tip.classList.remove('on'); xl.setAttribute('opacity', 0); return; }
				tip.innerHTML = '<b>' + MO[m % 12] + ' ' + (2024 + Math.floor(m / 12)) + '</b>' + rows;
				xl.setAttribute('x1', X(m)); xl.setAttribute('x2', X(m)); xl.setAttribute('opacity', 1);
				tip.classList.add('on');
				var tw = tip.offsetWidth, left = X(m) + 14;
				if (left + tw > W) { left = X(m) - tw - 14; }
				tip.style.left = Math.max(0, left) + 'px';
				tip.style.top = Math.max(0, ev.clientY - b.top - 90) + 'px';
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
