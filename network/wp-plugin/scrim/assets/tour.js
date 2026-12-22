/* FILE: tour.js
   PATH: network/wp-plugin/scrim/assets/tour.js
   Guided tour (kratner/planning #105, plugin 1.19.0). Steps, progress and every string come
   from window.ScrimTourBoot (Scrim_Tour::boot()). A step runs on its own screen: Next goes
   to that screen's URL when it is somewhere else, and the tour carries on there.
   API: window.ScrimTour.start(), .resume(), .open(stepIndex). */
(function () {
	'use strict';
	const B = window.ScrimTourBoot;
	if (!B || !Array.isArray(B.steps) || !B.steps.length) return;
	const T = B.text || {};
	const steps = B.steps;
	let state = B.state || { status: 'new', step: '' };
	let ui = null; /* { shade, spot, pop, i, target, raf } */

	const fmt = (s, ...a) => String(s || '').replace(/%(\d)\$d/g, (m, n) => a[n - 1]);
	function el(tag, cls, attrs) {
		const e = document.createElement(tag);
		if (cls) e.className = cls;
		if (attrs) Object.keys(attrs).forEach((k) => {
			if (k === 'text') e.textContent = attrs[k];
			else if (k === 'html') e.innerHTML = attrs[k];
			else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), attrs[k]);
			else if (attrs[k] != null) e.setAttribute(k, attrs[k]);
		});
		return e;
	}
	function save(status, step) {
		state = { status, step: step || '' };
		return fetch(B.rest, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': B.nonce }, body: JSON.stringify(state) }).catch(() => {});
	}
	const indexOf = (id) => Math.max(0, steps.findIndex((s) => s.id === id));

	/* Is this step's screen the one we're on? */
	function here(step) {
		if (!step.screen || step.screen === 'any') return true;
		const q = new URLSearchParams(location.search);
		if (step.screen.page && q.get('page') !== step.screen.page) return false;
		if (step.screen.tab && (q.get('tab') || step.screen.defaultTab || '') !== step.screen.tab) return false;
		return true;
	}

	function close() {
		if (!ui) return;
		cancelAnimationFrame(ui.raf);
		window.removeEventListener('keydown', onKey, true);
		[ui.shade, ui.spot, ui.pop].forEach((x) => x && x.remove());
		const back = ui.focusBack;
		ui = null;
		if (back && back.focus) try { back.focus(); } catch (e) { /* gone */ }
	}
	function onKey(e) {
		if (!ui) return;
		if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); pause(); return; }
		if (!ui.pop.contains(document.activeElement)) return;
		if (e.key === 'ArrowRight') { e.preventDefault(); next(); }
		else if (e.key === 'ArrowLeft' && ui.i > 0) { e.preventDefault(); open(ui.i - 1); }
	}
	function pause() { if (ui) save('paused', steps[ui.i].id); close(); }
	function end() { save('done', ''); close(); }
	function next() {
		if (!ui) return;
		if (ui.i >= steps.length - 1) { end(); return; }
		open(ui.i + 1);
	}

	/* Wait for the step's control (Studio draws its screens after load). */
	function findTarget(sel, ms) {
		return new Promise((res) => {
			if (!sel) { res(null); return; }
			const t0 = Date.now();
			(function poll() {
				let n = null;
				try { n = document.querySelector(sel); } catch (e) { res(null); return; }
				if (n && n.getClientRects().length) { res(n); return; }
				if (Date.now() - t0 > ms) { res(null); return; }
				setTimeout(poll, 150);
			}());
		});
	}

	function place() {
		if (!ui) return;
		const pad = 6, gap = 14, vw = window.innerWidth, vh = window.innerHeight;
		const pop = ui.pop, pw = pop.offsetWidth, ph = pop.offsetHeight;
		let r = ui.target && ui.target.isConnected ? ui.target.getBoundingClientRect() : null;
		if (r && (r.width === 0 || r.bottom < 0 || r.top > vh)) r = r.width === 0 ? null : r;
		if (!r) {
			ui.spot.hidden = true; ui.shade.hidden = false;
			pop.style.left = Math.max(12, (vw - pw) / 2) + 'px';
			pop.style.top = Math.max(12, (vh - ph) / 2) + 'px';
			pop.dataset.side = 'center';
		} else {
			ui.shade.hidden = true; ui.spot.hidden = false;
			const top = Math.max(0, r.top - pad), left = Math.max(0, r.left - pad);
			const bottom = Math.min(vh, r.bottom + pad), right = Math.min(vw, r.right + pad);
			Object.assign(ui.spot.style, { top: top + 'px', left: left + 'px', width: Math.max(0, right - left) + 'px', height: Math.max(0, bottom - top) + 'px' });
			const cx = Math.min(Math.max(12, (left + right) / 2 - pw / 2), vw - pw - 12);
			let x, y, side;
			if (vh - bottom - gap >= ph + 12) { x = cx; y = bottom + gap; side = 'below'; }
			else if (top - gap >= ph + 12) { x = cx; y = top - gap - ph; side = 'above'; }
			else if (vw - right - gap >= pw + 12) { x = right + gap; y = Math.min(Math.max(12, top), vh - ph - 12); side = 'right'; }
			else if (left - gap >= pw + 12) { x = left - gap - pw; y = Math.min(Math.max(12, top), vh - ph - 12); side = 'left'; }
			else { x = vw - pw - 24; y = vh - ph - 24; side = 'inside'; }
			pop.style.left = Math.max(12, x) + 'px';
			pop.style.top = Math.max(12, y) + 'px';
			pop.dataset.side = side;
		}
		ui.raf = requestAnimationFrame(place);
	}

	async function open(i) {
		i = Math.min(Math.max(0, i), steps.length - 1);
		const step = steps[i];
		if (!here(step)) {
			if (step.url) {
				close();
				save('running', step.id).then(() => { location.href = step.url; });
				const wait = el('div', 'scrim-tour-pop scrim-tour-wait', { role: 'status', text: T.loading || '' });
				document.body.append(wait);
				return;
			}
		}
		const focusBack = ui ? ui.focusBack : document.activeElement;
		close();
		save('running', step.id);
		const target = await findTarget(step.target, 5000);
		if (target) {
			const r = target.getBoundingClientRect();
			if (r.top < 0 || r.bottom > window.innerHeight) target.scrollIntoView({ block: r.height > window.innerHeight * 0.8 ? 'start' : 'center', behavior: 'instant' });
		}
		const shade = el('div', 'scrim-tour-shade', { 'aria-hidden': 'true' });
		const spot = el('div', 'scrim-tour-spot', { 'aria-hidden': 'true' });
		const titleId = 'scrim-tour-t-' + step.id;
		const pop = el('div', 'scrim-tour-pop', { role: 'dialog', 'aria-modal': 'false', 'aria-labelledby': titleId, tabindex: '-1' });
		const list = el('ol', 'scrim-tour-list', { hidden: '' });
		steps.forEach((s, j) => {
			const li = el('li');
			li.append(el('button', 'scrim-tour-li' + (j === i ? ' is-on' : ''), { type: 'button', text: s.title, 'aria-current': j === i ? 'step' : null, onclick: () => open(j) }));
			list.append(li);
		});
		const count = el('button', 'scrim-tour-count', { type: 'button', 'aria-expanded': 'false', title: T.steps, text: fmt(T.of, i + 1, steps.length) });
		count.addEventListener('click', () => { const on = list.hidden; list.hidden = !on; count.setAttribute('aria-expanded', on ? 'true' : 'false'); });
		const head = el('div', 'scrim-tour-head');
		head.append(el('span', 'scrim-tour-icon', { html: B.icon, 'aria-hidden': 'true' }), count, el('button', 'scrim-tour-x', { type: 'button', 'aria-label': T.close, title: T.close, text: '×', onclick: pause }));
		const body = el('div', 'scrim-tour-body');
		body.append(el('h2', 'scrim-tour-title', { id: titleId, text: step.title, hidden: step.hide_title ? '' : null }), el('p', 'scrim-tour-text', { text: step.text }));
		if (step.target && !target) body.append(el('p', 'scrim-tour-missing', { text: T.missing }));
		if (step.link) body.append(el('p', 'scrim-tour-link', {}).appendChild(el('a', '', { href: step.link[1], text: step.link[0] + ' ↗', target: '_blank', rel: 'noopener' })).parentNode);
		const foot = el('div', 'scrim-tour-foot');
		const last = i === steps.length - 1;
		foot.append(
			last ? el('span') : el('button', 'scrim-tour-end', { type: 'button', text: T.end, onclick: end }),
			el('span', 'scrim-tour-gap'),
			i > 0 ? el('button', 'scrim-tour-btn', { type: 'button', text: T.back, onclick: () => open(i - 1) }) : el('span'),
			el('button', 'scrim-tour-btn is-primary', { type: 'button', text: last ? T.done : T.next, onclick: next }));
		pop.append(head, list, body, foot);
		document.body.append(shade, spot, pop);
		ui = { shade, spot, pop, i, target, raf: 0, focusBack };
		window.addEventListener('keydown', onKey, true);
		place();
		pop.focus({ preventScroll: true });
	}

	function start() { open(0); }
	function resume() { open(state.step ? indexOf(state.step) : 0); }
	window.ScrimTour = { start, resume, open, close };

	/* A small "carry on" pill when the tour is running but this screen isn't the step's. */
	function pill() {
		const p = el('div', 'scrim-tour-pill', { role: 'region', 'aria-label': T.tour });
		p.append(el('span', 'scrim-tour-icon', { html: B.icon, 'aria-hidden': 'true' }),
			el('button', 'scrim-tour-btn is-primary', { type: 'button', text: T.resume + ' · ' + fmt(T.of, indexOf(state.step) + 1, steps.length), onclick: () => { p.remove(); resume(); } }),
			el('button', 'scrim-tour-x', { type: 'button', 'aria-label': T.close, title: T.close, text: '×', onclick: () => { p.remove(); save('paused', state.step); } }));
		document.body.append(p);
	}

	function boot() {
		/* The notice's buttons, the toolbar launcher, and Studio's header button. Only these:
		   a step's target also carries data-scrim-tour (a Settings row, 1.31.1), and a click
		   there must stay an ordinary click (a dropdown, a checkbox), not start the tour. */
		document.addEventListener('click', (e) => {
			const a = e.target.closest && e.target.closest('[data-scrim-tour="start"], [data-scrim-tour="dismiss"], [data-scrim-tour="launch"], #wp-admin-bar-scrim-tour > a');
			if (!a) return;
			e.preventDefault();
			const what = a.getAttribute('data-scrim-tour') || 'launch';
			const notice = a.closest('.scrim-tour-notice');
			if (notice) notice.remove();
			if (what === 'dismiss') { save('dismissed', ''); return; }
			document.querySelectorAll('.scrim-tour-pill').forEach((x) => x.remove());
			if (what === 'start' || state.status === 'new' || state.status === 'done' || state.status === 'dismissed') start();
			else resume();
		});
		const q = new URLSearchParams(location.search);
		if (q.get('scrim_tour') === 'start') {
			q.delete('scrim_tour');
			history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : '') + location.hash);
			if (state.status === 'running' || state.status === 'paused') resume(); else start();
			return;
		}
		if (state.status === 'running') {
			const s = steps[indexOf(state.step)];
			if (here(s)) open(indexOf(state.step)); else pill();
		}
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
}());
