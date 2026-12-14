/* FILE: scrim.js
   PATH: network/wp-theme/scrim/assets/js/scrim.js
   The light/dark toggle in the header (theme 0.4.0, kratner/planning #110). Works like the
   wall's: the page follows the system until the visitor picks; the choice is saved as
   localStorage "cn-theme" (the wall's key) and applied before first paint by an inline <head>
   script (inc/chrome.php). The button is hidden in the HTML so it only shows when this runs.
   The site menu's narrow-screen panel closes on Escape and on a click outside it. */
(function () {
	'use strict';
	var root = document.documentElement;
	var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
	var effective = function () {
		var t = root.getAttribute('data-theme');
		return t === 'light' || t === 'dark' ? t : (media && media.matches ? 'dark' : 'light');
	};
	document.querySelectorAll('.scrim-theme').forEach(function (btn) {
		var label = function () {
			var dark = effective() === 'dark';
			btn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
			btn.title = dark ? 'Light mode' : 'Dark mode';
		};
		btn.hidden = false;
		label();
		btn.addEventListener('click', function () {
			var next = effective() === 'dark' ? 'light' : 'dark';
			root.setAttribute('data-theme', next);
			try { localStorage.setItem('cn-theme', next); } catch (e) { /* private mode: works for this visit */ }
			label();
		});
		if (media && media.addEventListener) media.addEventListener('change', label);
	});

	var menus = document.querySelectorAll('.scrim-menu-more');
	document.addEventListener('click', function (e) {
		menus.forEach(function (d) { if (d.open && !d.contains(e.target)) d.open = false; });
	});
	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') return;
		menus.forEach(function (d) { if (d.open) { d.open = false; d.querySelector('summary').focus(); } });
	});
})();
