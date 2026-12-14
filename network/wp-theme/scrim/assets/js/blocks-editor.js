/* FILE: blocks-editor.js
   PATH: network/wp-theme/scrim/assets/js/blocks-editor.js
   Editor side of the theme's four server-rendered blocks (inc/chrome.php): each shows its
   live output in the Site Editor. No build step: plain wp.* globals. */
(function (wp) {
	var el = wp.element.createElement;
	var SSR = wp.serverSideRender;
	var __ = wp.i18n.__;
	[
		['scrim/logo', __('Scrim logo', 'scrim'), 'format-image'],
		['scrim/site-menu', __('Scrim site menu', 'scrim'), 'menu'],
		['scrim/theme-toggle', __('Light/dark toggle', 'scrim'), 'admin-appearance'],
		['scrim/footer', __('Scrim footer', 'scrim'), 'editor-insertmore']
	].forEach(function (b) {
		wp.blocks.registerBlockType(b[0], {
			apiVersion: 3,
			title: b[1],
			icon: b[2],
			category: 'theme',
			supports: { html: false },
			edit: function () {
				return el('div', wp.blockEditor && wp.blockEditor.useBlockProps ? wp.blockEditor.useBlockProps() : {}, el(SSR, { block: b[0] }));
			},
			save: function () { return null; }
		});
	});
})(window.wp);
