/* FILE: blocks-editor.js
   PATH: network/wp-theme/scrim/assets/js/blocks-editor.js
   Editor side of the theme's five server-rendered blocks (inc/chrome.php, inc/menus.php): each
   shows its live output in the Site Editor. The Site menu and Footer blocks get a menu picker
   in the block settings (a Navigation menu from Appearance → Editor → Navigation); left on
   "Automatic", they use the menu the previous theme used, else the newest one (#110).
   No build step: plain wp.* globals. */
(function (wp) {
	var el = wp.element.createElement;
	var SSR = wp.serverSideRender;
	var __ = wp.i18n.__;
	var Inspector = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var useSelect = wp.data.useSelect;

	function MenuPicker(props) {
		var menus = useSelect(function (select) {
			return select('core').getEntityRecords('postType', 'wp_navigation', { per_page: -1, status: 'publish' });
		}, []);
		var options = [{ value: '0', label: __('Automatic', 'scrim') }];
		(menus || []).forEach(function (m) {
			var t = m.title && (m.title.rendered || m.title.raw);
			options.push({ value: String(m.id), label: t || __('(untitled)', 'scrim') + ' #' + m.id });
		});
		return el(Inspector, {}, el(PanelBody, { title: __('Menu', 'scrim') }, el(SelectControl, {
			label: __('Navigation menu', 'scrim'),
			value: String(props.attributes.ref || 0),
			options: options,
			help: props.help,
			onChange: function (v) { props.setAttributes({ ref: parseInt(v, 10) || 0 }); },
			__nextHasNoMarginBottom: true
		})));
	}

	[
		['scrim/logo', __('Scrim logo', 'scrim'), 'format-image'],
		['scrim/section', __('Scrim section', 'scrim'), 'arrow-right-alt2'],
		['scrim/site-menu', __('Scrim site menu', 'scrim'), 'menu', __('Automatic: the menu the previous theme’s header used, else the newest menu. Submenus show as dropdowns.', 'scrim')],
		['scrim/theme-toggle', __('Light/dark toggle', 'scrim'), 'admin-appearance'],
		['scrim/footer', __('Scrim footer', 'scrim'), 'editor-insertmore', __('The footer’s links. Automatic: the previous theme’s footer links, else Privacy and Support.', 'scrim')]
	].forEach(function (b) {
		var hasMenu = !!b[3];
		wp.blocks.registerBlockType(b[0], {
			apiVersion: 3,
			title: b[1],
			icon: b[2],
			category: 'theme',
			supports: { html: false },
			attributes: hasMenu ? { ref: { type: 'number', default: 0 } } : {},
			edit: function (props) {
				var blockProps = wp.blockEditor.useBlockProps ? wp.blockEditor.useBlockProps() : {};
				var view = el(SSR, { block: b[0], attributes: hasMenu ? { ref: props.attributes.ref || 0 } : undefined });
				return el(wp.element.Fragment, {},
					hasMenu ? el(MenuPicker, { attributes: props.attributes, setAttributes: props.setAttributes, help: b[3] }) : null,
					el('div', blockProps, view));
			},
			save: function () { return null; }
		});
	});
})(window.wp);
