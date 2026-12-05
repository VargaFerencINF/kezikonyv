/**
 * Flexium Docs: block editor UI of the docs blocks (no build step).
 * flexium-docs/search and flexium-docs/category-grid are dynamic blocks:
 * the canvas shows the server-rendered preview, the settings live in the
 * block sidebar. Registration metadata comes from blocks/{name}/block.json.
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element) { return; }

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var useSelect = wp.data.useSelect;

	function useKbOptions() {
		var kbs = useSelect(function (select) {
			return select('core').getEntityRecords('taxonomy', (window.fxDocsBlocks || {}).kbTaxonomy || 'fx_knowledge_base', { per_page: 100, hide_empty: false });
		}, []);
		var options = [{ label: __('Current knowledge base (or all)', 'flexium-docs'), value: '' }];
		(kbs || []).forEach(function (kb) { options.push({ label: kb.name, value: kb.slug }); });
		return options;
	}

	function preview(name, attributes) {
		return el('div', { className: 'fx-docs-block-preview' },
			el(ServerSideRender, {
				block: name,
				attributes: attributes,
				EmptyResponsePlaceholder: function () {
					return el(c.Placeholder, { icon: 'info', label: __('Nothing to show', 'flexium-docs'), instructions: __('Check the knowledge base and the categories of the block.', 'flexium-docs') });
				}
			})
		);
	}

	wp.blocks.registerBlockType('flexium-docs/search', {
		title: __('Docs search', 'flexium-docs'),
		description: __('Search bar of the documentation with live results.', 'flexium-docs'),
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			return el(Fragment, null,
				el(be.InspectorControls, null,
					el(c.PanelBody, { title: __('Search', 'flexium-docs') },
						el(c.SelectControl, { label: __('Knowledge base', 'flexium-docs'), value: a.kb, options: useKbOptions(), onChange: function (v) { set({ kb: v }); }, __nextHasNoMarginBottom: true }),
						el(c.TextControl, { label: __('Placeholder', 'flexium-docs'), help: __('Empty: "Search".', 'flexium-docs'), value: a.placeholder, onChange: function (v) { set({ placeholder: v }); }, __nextHasNoMarginBottom: true })
					)
				),
				el('div', be.useBlockProps(), preview('flexium-docs/search', a))
			);
		},
		save: function () { return null; }
	});

	wp.blocks.registerBlockType('flexium-docs/category-grid', {
		title: __('Docs category grid', 'flexium-docs'),
		description: __('Category cards of a knowledge base, like its landing page.', 'flexium-docs'),
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			function toggle(key, label) {
				return el(c.ToggleControl, { label: label, checked: !!a[key], onChange: function (v) { var o = {}; o[key] = v; set(o); }, __nextHasNoMarginBottom: true });
			}
			return el(Fragment, null,
				el(be.InspectorControls, null,
					el(c.PanelBody, { title: __('Categories', 'flexium-docs') },
						el(c.SelectControl, { label: __('Knowledge base', 'flexium-docs'), value: a.kb, options: useKbOptions(), onChange: function (v) { set({ kb: v }); }, __nextHasNoMarginBottom: true }),
						el(c.TextControl, { label: __('Only these categories', 'flexium-docs'), help: __('Slugs or ids separated by commas, in display order. Empty: every top-level category of the knowledge base.', 'flexium-docs'), value: a.terms, onChange: function (v) { set({ terms: v }); }, __nextHasNoMarginBottom: true })
					),
					el(c.PanelBody, { title: __('Cards', 'flexium-docs') },
						el(c.RangeControl, { label: __('Columns (at most)', 'flexium-docs'), min: 1, max: 4, value: a.columns, onChange: function (v) { set({ columns: v || 3 }); }, __nextHasNoMarginBottom: true }),
						el(c.RangeControl, { label: __('Docs per card', 'flexium-docs'), help: __('0: the knowledge base setting.', 'flexium-docs'), min: 0, max: 30, value: a.limit, onChange: function (v) { set({ limit: v || 0 }); }, __nextHasNoMarginBottom: true }),
						el(c.SelectControl, { label: __('Card title heading', 'flexium-docs'), value: a.titleTag, options: [{ label: 'H2', value: 'h2' }, { label: 'H3', value: 'h3' }, { label: 'H4', value: 'h4' }], onChange: function (v) { set({ titleTag: v }); }, __nextHasNoMarginBottom: true }),
						toggle('showDocs', __('Show docs', 'flexium-docs')),
						toggle('nested', __('Show sub-categories', 'flexium-docs')),
						toggle('showCount', __('Show doc count', 'flexium-docs')),
						toggle('showIcon', __('Show icon', 'flexium-docs'))
					)
				),
				el('div', be.useBlockProps(), preview('flexium-docs/category-grid', a))
			);
		},
		save: function () { return null; }
	});
}(window.wp));
