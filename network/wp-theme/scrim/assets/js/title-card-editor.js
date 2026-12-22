/* FILE: title-card-editor.js
   PATH: network/wp-theme/scrim/assets/js/title-card-editor.js
   Post settings → "Title card" (theme 0.4.5, kratner/planning #125): turn the card on, pick the
   words shown in the accent color, and write the line under the title. Saves the post meta that
   inc/title-card.php reads. No build step: plain wp.* globals. */
(function (wp) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var useEntityProp = wp.coreData.useEntityProp;
	var Panel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
	if (!Panel || !wp.plugins) { return; }

	function TitleCardPanel() {
		var postType = useSelect(function (select) { return select('core/editor').getCurrentPostType(); }, []);
		var title = useSelect(function (select) { return select('core/editor').getEditedPostAttribute('title') || ''; }, []);
		var entity = useEntityProp('postType', postType, 'meta');
		var meta = entity[0] || {};
		var setMeta = entity[1];
		if (postType !== 'post' && postType !== 'page') { return null; }

		function set(key, value) {
			var next = Object.assign({}, meta);
			next[key] = value;
			setMeta(next);
		}

		var on = !!meta.scrim_title_card;
		var colon = title.indexOf(': ');
		var kicker = colon > 0 ? title.slice(0, colon) : '';
		var main = colon > 0 ? title.slice(colon + 2) : title;
		var accent = (meta.scrim_title_card_accent || '').trim();
		var accentOk = !accent || main.toLowerCase().indexOf(accent.toLowerCase()) !== -1;

		return el(Panel, { name: 'scrim-title-card', title: __('Title card', 'scrim'), className: 'scrim-title-card-panel' },
			el(c.ToggleControl, {
				label: __('Show the title as a card', 'scrim'),
				help: __('On this post’s page, the title is drawn as a large card in place of the plain title and the featured image. The featured image is still used in lists and when the post is shared.', 'scrim'),
				checked: on,
				onChange: function (v) { set('scrim_title_card', !!v); },
				__nextHasNoMarginBottom: true
			}),
			on ? el('p', { className: 'components-base-control__help', style: { marginTop: '12px' } },
				kicker
					? __('Small line above: ', 'scrim') + '“' + kicker + '”. ' + __('Large title: ', 'scrim') + '“' + main + '”.'
					: __('Tip: text before a colon in the title becomes the small line above it.', 'scrim')) : null,
			on ? el(c.TextControl, {
				label: __('Words in the accent color', 'scrim'),
				help: accentOk ? __('Copy them from the large title, e.g. its last words. Leave empty for none.', 'scrim')
					: __('These words aren’t in the large title, so nothing will be colored.', 'scrim'),
				value: meta.scrim_title_card_accent || '',
				onChange: function (v) { set('scrim_title_card_accent', v); },
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true
			}) : null,
			on ? el(c.TextareaControl, {
				label: __('Line under the title', 'scrim'),
				help: __('Leave empty to use the post’s excerpt, if it has one.', 'scrim'),
				value: meta.scrim_title_card_dek || '',
				rows: 3,
				onChange: function (v) { set('scrim_title_card_dek', v); },
				__nextHasNoMarginBottom: true
			}) : null
		);
	}

	wp.plugins.registerPlugin('scrim-title-card', { render: TitleCardPanel });
})(window.wp);
