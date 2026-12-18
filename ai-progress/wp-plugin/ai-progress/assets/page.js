/*
 * FILE: page.js
 * PATH: ai-progress/wp-plugin/ai-progress/assets/page.js
 *
 * AI Progress to 2031: theme toggle and sharing (copied from the Aid Cuts Tracker's
 * tracker.js, 2026-12-13) and the chart: model scores, the fitted trend and four projected
 * paths to 2031, on a log scale or at true height, with a crosshair tooltip. Plain SVG, no libraries. Reads
 * data/progress.json (window.AIP.data). Every figure is also server-rendered in the page.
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
		if (typeof window.gtag === 'function') { window.gtag('event', 'share', { method: method, content_type: 'page', item_id: 'ai-progress' }); }
	}
	function shareSetup() {
		var S = (window.AIP && window.AIP.share) || { url: location.href.split('#')[0], title: document.title, text: document.title };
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
							var file = new File([blob], 'ai-progress.png', { type: 'image/png' });
							if (navigator.canShare({ files: [file] })) {
								copy(S.url).catch(function () {});
								say('Link copied for your caption or link sticker.');
								return navigator.share({ files: [file], title: S.title, text: S.text + ' ' + S.url });
							}
							var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'ai-progress-instagram.png';
							document.body.appendChild(a); a.click(); a.remove();
							say('Image saved. Post it on Instagram and add deprogrammer.org/ai-progress as a link sticker or in your bio.');
						}).catch(function () {});
					} else {
						say('Image saved. Post it on Instagram and add deprogrammer.org/ai-progress as a link sticker or in your bio.');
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
			a.addEventListener('click', function () { if (typeof window.gtag === 'function') { window.gtag('event', 'kofi_click', { placement: a.getAttribute('data-kofi'), page: 'ai-progress' }); } });
		});
	}
	shareSetup();


	/* ---- Chart ---- */
	var host = document.querySelector('[data-aip-chart]');
	var leadHost = document.querySelector('[data-aip-lead]');
	if ((!host && !leadHost) || !window.AIP) { return; }
	var MO = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
	var KEYS = ['fade', 'hold', 'accelerate', 'takeoff'];
	var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var ym = function (s) { var p = String(s).split('-'); return MO[+p[1] - 1] + ' ' + p[0]; };
	var dmy = function (s) { var p = String(s).split('-'); return +p[2] + ' ' + MO[+p[1] - 1] + ' ' + p[0]; };
	var f1 = function (v) { return (+v).toFixed(1); };

	fetch(window.AIP.data).then(function (r) { return r.json(); }).then(function (D) {
		if (leadHost) { leadChart(leadHost, D); }
		if (!host) { return; }
		var tip = document.createElement('div'); tip.className = 'act-tip'; host.appendChild(tip);
		var NS = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS(NS, 'svg'); host.insertBefore(svg, tip);
		var T = D.trend, M = D.months, P = D.models;
		var tEnd = M[M.length - 1].t, tNow = P[P.length - 1].t;
		var trend = function (t) { return T.value_at_break + (t < T.break_t ? T.slope_before : T.slope_after) * (t - T.break_t); };
		var x0 = Math.floor(P[0].t), x1 = Math.ceil(tEnd), scale = 'log';
		var yMax = Math.max.apply(null, M.map(function (m) { return Math.max(m.takeoff, m.hold_high); })) * 1.08;

		function draw() {
			var W = host.clientWidth, narrow = W < 640;
			var H = narrow ? 400 : Math.min(560, Math.max(460, W * 0.48));
			var pl = narrow ? 34 : 44, pr = narrow ? 78 : 104, pt = 52, pb = 30;
			var log = scale === 'log', y0 = log ? 110 : 0;
			var X = function (t) { return pl + (t - x0) / (x1 - x0) * (W - pl - pr); };
			var L = log ? Math.log : function (v) { return v; }, Y = function (v) { return pt + (1 - (L(v) - L(y0)) / (L(yMax) - L(y0))) * (H - pt - pb); };
			var s = '';
			// The axis title sits above the numbers, in plain words (Keith: "so a 5th grader could understand").
			s += '<text class="aip-ytitle" x="0" y="14">AI test score</text>';
			s += '<text class="aip-ysub" x="0" y="32">▲ Higher = the AI can solve harder problems</text>';
			(log ? [120, 150, 200, 300, 400, 600, 800, 1200, 1600] : [0, 200, 400, 600, 800, 1000, 1200, 1400, 1600]).forEach(function (v) {
				if (v > yMax) { return; }
				s += '<line class="act-gridline" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + Y(v) + '" y2="' + Y(v) + '"/>';
				s += '<text x="' + (pl - 6) + '" y="' + (Y(v) + 4) + '" text-anchor="end">' + v.toLocaleString('en-US') + '</text>';
			});
			for (var yr = x0; yr <= x1; yr++) {
				s += '<text x="' + X(yr) + '" y="' + (H - 8) + '" text-anchor="middle">' + (narrow ? "'" + String(yr).slice(2) : yr) + '</text>';
			}
			s += '<rect class="aip-future" x="' + X(tNow) + '" y="' + pt + '" width="' + (W - pr - X(tNow)) + '" height="' + (H - pt - pb) + '"/>';
			s += '<text x="' + (X(tNow) + 6) + '" y="' + (pt + 12) + '">' + 'Our projection' + '</text>';
			var pts = function (k) { return M.map(function (m) { return X(m.t).toFixed(1) + ',' + Y(m[k]).toFixed(1); }); };
			var start = X(tNow).toFixed(1) + ',' + Y(trend(tNow)).toFixed(1);
			s += '<polygon class="aip-band" points="' + start + ' ' + pts('hold_high').join(' ') + ' ' + pts('hold_low').reverse().join(' ') + '"/>';
			s += '<polyline class="aip-trend" points="' + X(P[0].t - 0.05) + ',' + Y(trend(P[0].t - 0.05)) + ' ' + X(T.break_t) + ',' + Y(T.value_at_break) + ' ' + start + '"/>';
			KEYS.forEach(function (k) { s += '<polyline class="aip-line aip-line-' + k + '" points="' + start + ' ' + pts(k).join(' ') + '"/>'; });
			P.forEach(function (p) { s += '<circle class="aip-dot' + (p.below_frontier ? ' below' : '') + '" cx="' + X(p.t) + '" cy="' + Y(p.score) + '" r="4.5"/>'; });
			// End labels, pushed apart so they never overlap.
			var ends = KEYS.map(function (k) { var v = M[M.length - 1][k]; return { k: k, v: v, y: Y(v) }; }).sort(function (a, b) { return a.y - b.y; });
			for (var i = 1; i < ends.length; i++) { if (ends[i].y - ends[i - 1].y < 32) { ends[i].y = ends[i - 1].y + 32; } }
			ends.forEach(function (e) {
				s += '<text class="aip-end aip-end-' + e.k + '" x="' + (W - pr + 6) + '" y="' + e.y + '">' + esc(D.scenarios[e.k].label) + '</text>';
				s += '<text x="' + (W - pr + 6) + '" y="' + (e.y + 15) + '">' + Math.round(e.v).toLocaleString('en-US') + '</text>';
			});
			if (!narrow && log) {
				s += '<text x="' + X(P[0].t + 0.1) + '" y="' + (Y(trend(P[0].t + 0.1)) - 24) + '">+' + T.slope_before + ' points a year</text>';
				s += '<text x="' + X(T.break_t + 0.35) + '" y="' + (Y(trend(T.break_t + 0.35)) + 34) + '">+' + T.slope_after + ' points a year</text>';
			}
			s += '<line class="aip-x" y1="' + pt + '" y2="' + (H - pb) + '" opacity="0"/>';
			s += '<rect class="aip-hit" x="' + pl + '" y="' + pt + '" width="' + (W - pl - pr) + '" height="' + (H - pt - pb) + '" fill="transparent"/>';
			svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
			svg.setAttribute('height', H);
			svg.innerHTML = s;

			var hit = svg.querySelector('.aip-hit'), xl = svg.querySelector('.aip-x');
			function move(ev) {
				var b = svg.getBoundingClientRect(), px = ev.clientX - b.left, t = x0 + (px - pl) / (W - pl - pr) * (x1 - x0), h, at;
				if (t > tNow + 1 / 24) {
					var m = M.reduce(function (a, c) { return Math.abs(c.t - t) < Math.abs(a.t - t) ? c : a; });
					at = m.t;
					h = '<b>' + ym(m.month) + '</b>' + KEYS.map(function (k) {
						return '<div class="row"><span><i class="k ' + k + '"></i>' + esc(D.scenarios[k].label) + '</span><span>' + f1(m[k]) + '</span></div>';
					}).join('') + '<div class="row"><span>Holds range</span><span>' + Math.round(m.hold_low) + '–' + Math.round(m.hold_high) + '</span></div>';
				} else {
					var p = P.reduce(function (a, c) { return Math.abs(c.t - t) < Math.abs(a.t - t) ? c : a; });
					at = p.t;
					h = '<b>' + esc(p.name) + '</b><div class="row"><span><i class="k model"></i>' + dmy(p.date) + '</span><span>' + Math.round(p.score) + '</span></div>' +
						(p.below_frontier ? '<div class="row"><span>Below the internal frontier</span><span></span></div>' : '') +
						'<div class="row"><span>Trend then</span><span>' + f1(trend(p.t)) + '</span></div>';
				}
				xl.setAttribute('x1', X(at)); xl.setAttribute('x2', X(at)); xl.setAttribute('opacity', 1);
				tip.innerHTML = h; tip.classList.add('on');
				var tw = tip.offsetWidth, left = X(at) + 14;
				if (left + tw > W) { left = X(at) - tw - 14; }
				tip.style.left = Math.max(0, left) + 'px';
				tip.style.top = Math.max(0, ev.clientY - b.top - 70) + 'px';
			}
			hit.addEventListener('pointermove', move);
			hit.addEventListener('pointerdown', move);
			hit.addEventListener('pointerleave', function () { tip.classList.remove('on'); xl.setAttribute('opacity', 0); });
		}
		draw();
		var view = document.querySelector('.aip-view');
		if (view) {
			view.hidden = false;
			view.addEventListener('click', function (ev) {
				var b = ev.target.closest('[data-aip-scale]'); if (!b) { return; }
				scale = b.getAttribute('data-aip-scale');
				view.querySelectorAll('[data-aip-scale]').forEach(function (o) { o.setAttribute('aria-pressed', String(o === b)); });
				view.querySelectorAll('[data-aip-note]').forEach(function (n) { n.hidden = n.getAttribute('data-aip-note') !== scale; });
				tip.classList.remove('on');
				draw();
			});
		}
		listeners.push(draw);
		var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(draw, 120); });
	}).catch(function (e) { if (window.console) { console.warn('AI Progress:', e); } });

	/*
	 * Lead chart: Anthropic's Figure 2.1.1.A redrawn (Keith, 2026-12-17: "it shows more of the
	 * hockey stick"). Real models only, no projection: released models filled, internal ones
	 * hollow, the pre-October-2025 pace continued as a dashed line, and the gap above it shaded.
	 */
	function leadChart(el, D) {
		var NS = 'http://www.w3.org/2000/svg';
		var tip = document.createElement('div'); tip.className = 'act-tip'; el.appendChild(tip);
		var svg = document.createElementNS(NS, 'svg'); el.insertBefore(svg, tip);
		var T = D.trend, P = D.models, last = P[P.length - 1];
		var old = function (t) { return T.value_at_break + T.slope_before * (t - T.break_t); };
		var x0 = Math.floor(P[0].t), x1 = Math.max(Math.ceil(last.t), last.t + 0.12);
		var yLo = 115, yHi = Math.ceil((last.score + 9) / 10) * 10;
		var frontier = P.filter(function (p) { return p.t > T.break_t && !p.below_frontier; });

		function draw() {
			var W = el.clientWidth, narrow = W < 640;
			var H = narrow ? 360 : Math.min(520, Math.max(420, W * 0.44));
			var pl = narrow ? 34 : 44, pr = narrow ? 16 : 120, pt = 52, pb = 30;
			var X = function (t) { return pl + (t - x0) / (x1 - x0) * (W - pl - pr); };
			var Y = function (v) { return pt + (1 - (v - yLo) / (yHi - yLo)) * (H - pt - pb); };
			var s = '';
			s += '<text class="aip-ytitle" x="0" y="14">AI test score</text>';
			s += '<text class="aip-ysub" x="0" y="32">▲ Higher = the AI can solve harder problems</text>';
			for (var v = 120; v <= yHi; v += 10) {
				s += '<line class="act-gridline" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + Y(v) + '" y2="' + Y(v) + '"/>';
				if (v % 20 === 0) { s += '<text x="' + (pl - 6) + '" y="' + (Y(v) + 4) + '" text-anchor="end">' + v + '</text>'; }
			}
			for (var yr = x0; yr <= Math.floor(x1); yr++) {
				s += '<text x="' + X(yr) + '" y="' + (H - 8) + '" text-anchor="middle">' + (narrow ? "'" + String(yr).slice(2) : yr) + '</text>';
			}
			// The gap: from the break, up along the best model so far, back down along the old pace.
			var gap = [X(T.break_t) + ',' + Y(T.value_at_break)];
			frontier.forEach(function (p) { gap.push(X(p.t) + ',' + Y(p.score)); });
			gap.push(X(last.t) + ',' + Y(old(last.t)));
			s += '<polygon class="aip-gap" points="' + gap.join(' ') + '"/>';
			s += '<line class="aip-trend" x1="' + X(P[0].t) + '" y1="' + Y(old(P[0].t)) + '" x2="' + X(T.break_t) + '" y2="' + Y(T.value_at_break) + '"/>';
			s += '<line class="aip-trend aip-trend-old" x1="' + X(T.break_t) + '" y1="' + Y(T.value_at_break) + '" x2="' + X(last.t) + '" y2="' + Y(old(last.t)) + '"/>';
			// The gap at the newest model, measured.
			var gx = X(last.t) + 14, gTop = Y(last.score), gBot = Y(old(last.t)), pts = Math.round(last.score - old(last.t));
			s += '<path class="aip-gapmark" d="M' + (gx - 4) + ' ' + gTop + 'H' + gx + 'V' + gBot + 'H' + (gx - 4) + '"/>';
			if (!narrow) {
				s += '<text class="aip-gaplbl" x="' + (gx + 8) + '" y="' + ((gTop + gBot) / 2 - 4) + '">+' + pts + ' points</text>';
				s += '<text x="' + (gx + 8) + '" y="' + ((gTop + gBot) / 2 + 13) + '">ahead of the</text>';
				s += '<text x="' + (gx + 8) + '" y="' + ((gTop + gBot) / 2 + 28) + '">old pace</text>';
				s += '<text x="' + X(P[0].t + 0.15) + '" y="' + (Y(old(P[0].t + 0.15)) - 30) + '">+' + T.slope_before + ' points a year</text>';
				s += '<text x="' + X(T.break_t + 0.62) + '" y="' + (Y(old(T.break_t + 0.62)) + 24) + '">Old pace, continued</text>';
				var o46 = frontier[0];
				if (o46) { s += '<text class="aip-gaplbl" x="' + (X(o46.t) - 12) + '" y="' + (Y(o46.score) - 14) + '" text-anchor="end">Since late 2025: ' + (+T.ratio).toFixed(1) + '× faster</text>'; }
			} else {
				var mx = X(T.break_t + 0.5) - 6;
				s += '<text class="aip-gaplbl" x="' + mx + '" y="' + Y(last.score - 4) + '" text-anchor="end">+' + pts + ' points</text>';
				s += '<text x="' + mx + '" y="' + (Y(last.score - 4) + 16) + '" text-anchor="end">ahead of the old pace</text>';
			}
			P.forEach(function (p) { s += '<circle class="aip-dot' + (p.internal ? ' below' : '') + '" cx="' + X(p.t) + '" cy="' + Y(p.score) + '" r="5"/>'; });
			var named = narrow ? [P[0]] : [P[0], P.filter(function (p) { return p.name === 'Claude Opus 4.5'; })[0], P.filter(function (p) { return p.name === 'Claude Mythos Preview'; })[0]];
			named.forEach(function (p) {
				if (!p) { return; }
				var up = p.name === 'Claude Mythos Preview';
				s += '<text class="act-lbl" x="' + (X(p.t) + (up ? -9 : 9)) + '" y="' + (Y(p.score) + (up ? -12 : 18)) + '"' + (up ? ' text-anchor="end"' : '') + '>' + esc(p.name) + '</text>';
			});
			s += '<text class="act-lbl" x="' + (X(last.t) - 9) + '" y="' + (Y(last.score) - 12) + '" text-anchor="end">Newest: ' + esc(last.name) + '</text>';
			s += '<line class="aip-x" y1="' + pt + '" y2="' + (H - pb) + '" opacity="0"/>';
			s += '<rect class="aip-hit" x="' + pl + '" y="' + pt + '" width="' + (W - pl - pr) + '" height="' + (H - pt - pb) + '" fill="transparent"/>';
			svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
			svg.setAttribute('height', H);
			svg.innerHTML = s;

			var hit = svg.querySelector('.aip-hit'), xl = svg.querySelector('.aip-x');
			function move(ev) {
				var b = svg.getBoundingClientRect(), t = x0 + (ev.clientX - b.left - pl) / (W - pl - pr) * (x1 - x0);
				var p = P.reduce(function (a, c) { return Math.abs(c.t - t) < Math.abs(a.t - t) ? c : a; });
				tip.innerHTML = '<b>' + esc(p.name) + '</b><div class="row"><span><i class="k model"></i>' + dmy(p.date) + '</span><span>' + Math.round(p.score) + '</span></div>' +
					'<div class="row"><span>' + (p.internal ? 'Used only inside Anthropic' : 'Released') + '</span><span></span></div>' +
					'<div class="row"><span>Old pace would be</span><span>' + Math.round(old(p.t)) + '</span></div>';
				xl.setAttribute('x1', X(p.t)); xl.setAttribute('x2', X(p.t)); xl.setAttribute('opacity', 1);
				tip.classList.add('on');
				var tw = tip.offsetWidth, left = X(p.t) + 14;
				if (left + tw > W) { left = X(p.t) - tw - 14; }
				tip.style.left = Math.max(0, left) + 'px';
				tip.style.top = Math.max(0, ev.clientY - b.top - 70) + 'px';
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
