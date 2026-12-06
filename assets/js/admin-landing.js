/**
 * Flexium Docs: Docs → Landing page (KB home editor).
 * Builds the board from window.fxDocsLanding: header image, tabs (landing
 * groups) with their category cards, the "without tab" list. Cards move
 * between lists and inside them; tabs move inside the tab list. Ways to move:
 * pointer drag on the handle (mouse, pen, touch), up / down buttons, the
 * "tab" select of a card, Alt + ArrowUp / ArrowDown on a focused item.
 * A polite live region announces moves. New categories are created at once
 * (REST); tabs, order and image are saved with "Save" (one REST request).
 */
(function () {
	'use strict';

	var cfg = window.fxDocsLanding || {};
	var t = cfg.i18n || {};
	var root = document.querySelector('[data-fx-docs-landing]');
	if (!root || !cfg.kb) { return; }

	var cats = cfg.categories || {};
	var icons = cfg.icons || [];
	var glyphs = cfg.glyphs || {};
	var catIcons = {};
	var picker = window.fxDocsIconPicker;
	var dirty = false;
	var uid = 0;
	var hero = { id: (cfg.hero || {}).id || 0, url: (cfg.hero || {}).url || '' };
	var LAYOUTS = ['manual', 'explorer', 'hub', 'bento'];
	var layout = LAYOUTS.indexOf(cfg.layout) !== -1 ? cfg.layout : 'manual';

	/* ---------- helpers ---------- */
	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'text') { node.textContent = attrs[k]; } else if (k === 'html') { node.innerHTML = attrs[k]; } else if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) { node.setAttribute(k, attrs[k] === true ? '' : attrs[k]); }
		});
		(children || []).forEach(function (c) { if (c) { node.appendChild(c); } });
		return node;
	}
	function fmt(str, args) {
		var i = 0;
		return String(str || '').replace(/%(\d)\$[sd]|%[sd]/g, function (m, n) { return n ? args[n - 1] : args[i++]; });
	}
	function iconSvg(name) {
		if (name && glyphs[name]) { return glyphs[name]; }
		for (var i = 0; i < icons.length; i++) { if (icons[i].name === name) { return icons[i].svg; } }
		for (var j = 0; j < icons.length; j++) { if (icons[j].name === 'folder') { return icons[j].svg; } }
		return '';
	}
	function button(cls, label, html, extra) {
		var b = el('button', Object.assign({ type: 'button', 'class': 'button fxl-btn ' + cls, 'aria-label': label, title: label }, extra || {}));
		b.innerHTML = html;
		return b;
	}
	var ARROW_UP = '<span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span>';
	var ARROW_DOWN = '<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>';
	var HANDLE = '<span class="dashicons dashicons-move" aria-hidden="true"></span>';

	/* ---------- status ---------- */
	var status = el('p', { 'class': 'fxl-status', role: 'status', 'aria-live': 'polite' });
	var live = el('p', { 'class': 'screen-reader-text', 'aria-live': 'polite' });
	function say(text) { live.textContent = ''; window.setTimeout(function () { live.textContent = text; }, 30); }
	var saveBtn;
	function changed() {
		dirty = true;
		if (saveBtn) { saveBtn.disabled = false; }
		status.textContent = t.unsaved || '';
	}

	/* ---------- design of the home page ---------- */
	// Small schematic previews of the designs (decorative).
	var THUMBS = {
		manual: '<rect x="8" y="6" width="104" height="14" rx="3" class="t"/><rect x="8" y="26" width="32" height="6" rx="3"/><rect x="44" y="26" width="32" height="6" rx="3" class="s"/><rect x="8" y="38" width="32" height="34" rx="4" class="c"/><rect x="44" y="38" width="32" height="34" rx="4" class="c"/><rect x="80" y="38" width="32" height="34" rx="4" class="c"/>',
		explorer: '<rect x="8" y="6" width="58" height="8" rx="3" class="s"/><rect x="8" y="18" width="46" height="6" rx="3" class="t"/><rect x="74" y="6" width="38" height="22" rx="4" class="c"/><rect x="8" y="34" width="26" height="38" rx="4" class="c"/><rect x="12" y="40" width="18" height="5" rx="2" class="s"/><rect x="40" y="34" width="72" height="18" rx="4" class="c"/><rect x="40" y="56" width="72" height="16" rx="4" class="c"/>',
		hub: '<rect x="8" y="6" width="104" height="14" rx="3" class="t"/><rect x="8" y="26" width="68" height="12" rx="4" class="c"/><rect x="8" y="42" width="68" height="12" rx="4" class="c"/><rect x="8" y="58" width="68" height="12" rx="4" class="c"/><rect x="82" y="26" width="30" height="44" rx="4" class="c"/>',
		bento: '<rect x="8" y="6" width="50" height="8" rx="3" class="s"/><rect x="8" y="18" width="40" height="6" rx="3" class="t"/><rect x="68" y="4" width="44" height="26" rx="4" class="c"/><rect x="72" y="8" width="8" height="8" rx="2" class="s"/><rect x="84" y="8" width="8" height="8" rx="2" class="s"/><rect x="96" y="8" width="8" height="8" rx="2" class="s"/><rect x="72" y="19" width="8" height="8" rx="2" class="s"/><rect x="8" y="36" width="64" height="16" rx="4" class="s"/><rect x="76" y="36" width="36" height="16" rx="4" class="c"/><rect x="8" y="56" width="32" height="16" rx="4" class="c"/><rect x="44" y="56" width="68" height="16" rx="4" class="c"/>'
	};
	function designSection() {
		function option(value, label, help) {
			var id = 'fxl-design-' + value;
			var input = el('input', { type: 'radio', name: 'fxl-design', id: id, value: value, checked: layout === value, 'aria-describedby': id + '-d' });
			input.addEventListener('change', function () { if (input.checked) { layout = value; changed(); } });
			var thumb = el('span', { 'class': 'fxl-design-thumb', 'aria-hidden': 'true' });
			thumb.innerHTML = '<svg viewBox="0 0 120 78" width="120" height="78" focusable="false">' + THUMBS[value] + '</svg>';
			return el('div', { 'class': 'fxl-design-opt' }, [
				input,
				el('label', { 'for': id }, [thumb, el('strong', { text: label }), el('span', { id: id + '-d', 'class': 'description', text: help })])
			]);
		}
		return el('section', { 'class': 'fxl-panel fxl-design', 'aria-labelledby': 'fxl-design-h' }, [
			el('h2', { id: 'fxl-design-h', text: t.design }),
			el('fieldset', {}, [
				el('legend', { 'class': 'screen-reader-text', text: t.design }),
				el('p', { 'class': 'fxl-design-kind', text: t.designManualT }),
				el('div', { 'class': 'fxl-design-row' }, [
					option('manual', t.designManual, t.designManualD),
					option('explorer', t.designExplorer, t.designExplorerD)
				]),
				el('p', { 'class': 'fxl-design-kind', text: t.designHubT }),
				el('div', { 'class': 'fxl-design-row' }, [
					option('hub', t.designHub, t.designHubD),
					option('bento', t.designBento, t.designBentoD)
				])
			])
		]);
	}

	/* ---------- header image ---------- */
	function heroSection() {
		var preview = el('span', { 'class': 'fxl-hero-preview' });
		var remove = el('button', { type: 'button', 'class': 'button-link button-link-delete', text: t.remove, hidden: !hero.id });
		var choose = el('button', { type: 'button', 'class': 'button', text: t.choose });
		function paint() {
			preview.textContent = '';
			if (hero.url) { preview.appendChild(el('img', { src: hero.url, alt: '' })); }
			remove.hidden = !hero.id;
		}
		var frame = null;
		choose.addEventListener('click', function () {
			if (!window.wp || !window.wp.media) { return; }
			if (!frame) {
				frame = window.wp.media({ title: t.mediaTitle, button: { text: t.mediaButton }, library: { type: 'image' }, multiple: false });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					hero.id = a.id;
					hero.url = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url);
					paint(); changed(); choose.focus();
				});
			}
			frame.open();
		});
		remove.addEventListener('click', function () { hero.id = 0; hero.url = ''; paint(); changed(); choose.focus(); });
		paint();
		return el('section', { 'class': 'fxl-panel fxl-hero', 'aria-labelledby': 'fxl-hero-h' }, [
			el('h2', { id: 'fxl-hero-h', text: t.hero }),
			el('div', { 'class': 'fxl-hero-row' }, [preview, el('div', { 'class': 'fxl-hero-actions' }, [choose, remove])]),
			el('p', { 'class': 'description', text: t.heroHelp })
		]);
	}

	/* ---------- cards ---------- */
	function card(id) {
		var c = cats[String(id)] || { name: '#' + id, count: 0, icon: '', edit: '' };
		var ic = cardIcon(id, c);
		var select = el('select', { 'class': 'fxl-move', 'aria-label': t.moveTo + ': ' + c.name });
		var li = el('li', { 'class': 'fxl-card', 'data-fxl-item': 'card', 'data-id': String(id), 'data-name': c.name }, [
			button('fxl-handle', t.drag + ': ' + c.name, HANDLE, { tabindex: '-1' }),
			ic,
			el('span', { 'class': 'fxl-card-name' }, [
				el('span', { 'class': 'fxl-card-title', text: c.name }),
				el('span', { 'class': 'fxl-card-count', text: c.count + ' ' + t.docs })
			]),
			select,
			button('fxl-up', t.up + ': ' + c.name, ARROW_UP, { 'data-fxl-move': '-1' }),
			button('fxl-down', t.down + ': ' + c.name, ARROW_DOWN, { 'data-fxl-move': '1' }),
			c.edit ? el('a', { 'class': 'fxl-edit', href: c.edit, text: t.edit, 'aria-label': t.edit + ': ' + c.name }) : null
		]);
		return li;
	}

	// Category icon: a button that opens the icon picker (icon-set icon wins
	// over the image icon; saved with the tabs as category_icons).
	function paintCardIcon(ic, c) {
		ic.textContent = '';
		if (c.glyph && c.glyphSvg) { ic.innerHTML = c.glyphSvg; ic.classList.add('is-glyph'); return; }
		ic.classList.remove('is-glyph');
		if (c.icon) { ic.appendChild(el('img', { src: c.icon, alt: '' })); } else { ic.innerHTML = iconSvg('folder'); }
	}
	function cardIcon(id, c) {
		if (!cfg.canCreate || !picker) {
			var span = el('span', { 'class': 'fxl-card-ic', 'aria-hidden': 'true' });
			paintCardIcon(span, c);
			return span;
		}
		var b = el('button', { type: 'button', 'class': 'fxl-card-ic fxl-ic-btn', 'aria-label': fmt(t.changeIcon, [c.name]), title: fmt(t.changeIcon, [c.name]) });
		paintCardIcon(b, c);
		b.addEventListener('click', function () {
			picker.open({
				value: c.glyph || '',
				title: t.catIcon + ': ' + c.name,
				opener: b,
				noneLabel: c.glyph ? (c.icon ? t.ownImage : t.defaultIcon2) : '',
				onSelect: function (value, svg) {
					c.glyph = value; c.glyphSvg = svg;
					catIcons[String(id)] = value;
					paintCardIcon(b, c);
					changed();
				}
			});
		});
		return b;
	}

	function newCategoryForm() {
		if (!cfg.canCreate) { return null; }
		var id = 'fxl-new-' + (++uid);
		var input = el('input', { type: 'text', id: id, 'class': 'regular-text', maxlength: '200', autocomplete: 'off' });
		var add = el('button', { type: 'submit', 'class': 'button', text: t.addCategory });
		var form = el('form', { 'class': 'fxl-new' }, [el('label', { 'for': id, 'class': 'screen-reader-text', text: t.newCategory }), input, add]);
		input.setAttribute('placeholder', t.newCategory);
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var name = input.value.trim();
			if (!name) { input.focus(); return; }
			add.disabled = true;
			status.textContent = t.creating || '';
			fetch(cfg.rest.category, {
				method: 'POST', credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify({ name: name })
			}).then(function (res) {
				return res.json().then(function (data) { if (!res.ok) { throw new Error(data.message || String(res.status)); } return data; });
			}).then(function (data) {
				cats[String(data.id)] = data;
				var list = form.parentNode.querySelector('[data-fxl-list]');
				list.appendChild(card(data.id));
				input.value = '';
				refresh(); changed();
				status.textContent = fmt(t.created, [data.name]);
				say(fmt(t.created, [data.name]));
			}).catch(function (err) {
				status.textContent = (t.createError || '') + ' ' + err.message;
			}).then(function () { add.disabled = false; input.focus(); });
		});
		return form;
	}

	/* ---------- tabs ---------- */
	function iconSelect(current, label) {
		var input = el('input', { type: 'hidden', 'class': 'fxl-icon', value: current || '' });
		var b = el('button', { type: 'button', 'class': 'fxl-tab-ic fxl-ic-btn', 'aria-label': t.tabIcon, title: t.tabIcon });
		function paint() { b.innerHTML = iconSvg(input.value || 'folder'); }
		b.addEventListener('click', function () {
			if (!picker) { return; }
			picker.open({
				value: input.value,
				title: t.tabIcon,
				opener: b,
				noneLabel: input.value ? t.defaultIcon2 : '',
				onSelect: function (value, svg) {
					if (value) { glyphs[value] = svg.replace(/width="24" height="24"/, 'width="18" height="18"'); }
					input.value = value;
					paint(); changed();
				}
			});
		});
		paint();
		return [b, input];
	}

	function tab(group) {
		var id = 'fxl-tab-' + (++uid);
		var label = el('input', { type: 'text', id: id, 'class': 'fxl-label', value: group.label, maxlength: '80' });
		var ic = iconSelect(group.icon, t.icon);
		var list = el('ol', { 'class': 'fxl-cards', 'data-fxl-list': 'tab', 'aria-label': group.label });
		(group.ids || []).forEach(function (cid) { list.appendChild(card(cid)); });
		var del = el('button', { type: 'button', 'class': 'button-link button-link-delete fxl-delete', text: t.deleteTab });
		var li = el('li', { 'class': 'fxl-tab', 'data-fxl-item': 'tab', 'data-name': group.label }, [
			el('div', { 'class': 'fxl-tab-head' }, [
				button('fxl-handle', t.drag + ': ' + group.label, HANDLE, { tabindex: '-1' }),
				ic[0],
				el('label', { 'for': id, 'class': 'screen-reader-text', text: t.tabName }),
				label,
				ic[1],
				button('fxl-up', t.up + ': ' + group.label, ARROW_UP, { 'data-fxl-move': '-1' }),
				button('fxl-down', t.down + ': ' + group.label, ARROW_DOWN, { 'data-fxl-move': '1' }),
				del
			]),
			list,
			el('p', { 'class': 'fxl-empty description', text: t.emptyTab }),
			newCategoryForm()
		]);
		label.addEventListener('input', function () {
			li.setAttribute('data-name', label.value);
			list.setAttribute('aria-label', label.value);
			changed(); refreshSelects();
		});
		del.addEventListener('click', function () {
			if (!window.confirm(fmt(t.deleteConfirm, [label.value]))) { return; }
			var target = unassignedList;
			[].slice.call(list.children).forEach(function (c) { target.appendChild(c); });
			var next = li.nextElementSibling || li.previousElementSibling;
			li.parentNode.removeChild(li);
			refresh(); changed();
			(next ? next.querySelector('.fxl-label') : addTab).focus();
		});
		return li;
	}

	/* ---------- board ---------- */
	var tabsList = el('ol', { 'class': 'fxl-tabs', 'data-fxl-tabs': '', 'aria-label': t.tabs });
	(cfg.groups || []).forEach(function (g) { tabsList.appendChild(tab(g)); });
	var addTab = el('button', { type: 'button', 'class': 'button fxl-add-tab', text: '+ ' + t.newTab });
	addTab.addEventListener('click', function () {
		var li = tab({ label: t.newTabName, icon: '', ids: [] });
		tabsList.appendChild(li);
		refresh(); changed();
		var input = li.querySelector('.fxl-label');
		input.focus(); input.select();
	});
	var unassignedList = el('ol', { 'class': 'fxl-cards', 'data-fxl-list': 'none', 'aria-label': t.unassigned });
	(cfg.unassigned || []).forEach(function (cid) { unassignedList.appendChild(card(cid)); });
	var unassigned = el('section', { 'class': 'fxl-panel fxl-unassigned', 'aria-labelledby': 'fxl-un-h' }, [
		el('h3', { id: 'fxl-un-h', text: t.unassigned }),
		el('p', { 'class': 'description', text: t.unassignedHelp }),
		unassignedList,
		newCategoryForm()
	]);

	saveBtn = el('button', { type: 'button', 'class': 'button button-primary', text: t.save, disabled: true });
	var preview = cfg.kb.view ? el('a', { 'class': 'button', href: cfg.kb.view, target: '_blank', rel: 'noopener', text: t.preview }) : null;

	root.appendChild(designSection());
	root.appendChild(heroSection());
	root.appendChild(el('section', { 'class': 'fxl-panel fxl-board', 'aria-labelledby': 'fxl-tabs-h' }, [
		el('h2', { id: 'fxl-tabs-h', text: t.tabs }),
		el('p', { 'class': 'description', text: t.tabsHelp }),
		tabsList,
		addTab,
		unassigned
	]));
	root.appendChild(el('div', { 'class': 'fxl-bar' }, [saveBtn, preview, status]));
	root.appendChild(live);

	/* ---------- move-to selects and empty hints ---------- */
	function lists() { return [].slice.call(tabsList.querySelectorAll('[data-fxl-list]')).concat([unassignedList]); }
	function listName(list) {
		if (list === unassignedList) { return t.unassigned; }
		var input = list.parentNode.querySelector('.fxl-label');
		return input ? input.value : '';
	}
	function refreshSelects() {
		var all = lists();
		[].forEach.call(root.querySelectorAll('.fxl-card'), function (c) {
			var select = c.querySelector('.fxl-move');
			var own = c.parentNode;
			select.textContent = '';
			all.forEach(function (list, i) {
				var o = el('option', { value: String(i), text: listName(list) || '—' });
				if (list === own) { o.selected = true; }
				select.appendChild(o);
			});
		});
	}
	function refresh() {
		[].forEach.call(tabsList.querySelectorAll('.fxl-tab'), function (tabEl) {
			var empty = tabEl.querySelector('.fxl-empty');
			empty.hidden = tabEl.querySelector('.fxl-cards').children.length > 0;
		});
		refreshSelects();
	}
	refresh();

	function items(list) { return [].filter.call(list.children, function (n) { return n.hasAttribute('data-fxl-item'); }); }
	function announce(item) {
		var list = item.parentNode;
		var all = items(list);
		var where = item.getAttribute('data-fxl-item') === 'tab' ? t.tabs : listName(list);
		say(fmt(t.moved, [item.getAttribute('data-name'), all.indexOf(item) + 1, all.length, where]));
	}
	function move(item, step) {
		var list = item.parentNode;
		var all = items(list);
		var to = all.indexOf(item) + step;
		if (to < 0 || to >= all.length) { return false; }
		if (step < 0) { list.insertBefore(item, all[to]); } else { list.insertBefore(item, all[to].nextSibling); }
		refresh(); changed(); announce(item);
		return true;
	}

	root.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-fxl-move]');
		if (!btn) { return; }
		var item = btn.closest('[data-fxl-item]');
		if (move(item, parseInt(btn.getAttribute('data-fxl-move'), 10))) { btn.focus(); }
	});
	root.addEventListener('change', function (e) {
		if (!e.target.classList.contains('fxl-move')) { return; }
		var item = e.target.closest('.fxl-card');
		var target = lists()[parseInt(e.target.value, 10)];
		if (target && target !== item.parentNode) {
			target.appendChild(item);
			refresh(); changed(); announce(item);
			item.querySelector('.fxl-move').focus();
		}
	});
	root.addEventListener('keydown', function (e) {
		if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) { return; }
		var item = e.target.closest('.fxl-card') || e.target.closest('.fxl-tab');
		if (!item) { return; }
		e.preventDefault();
		var focused = document.activeElement;
		move(item, e.key === 'ArrowUp' ? -1 : 1);
		if (focused && focused.focus) { focused.focus(); }
	});

	/* ---------- pointer drag ---------- */
	var drag = null;
	root.addEventListener('pointerdown', function (e) {
		var handle = e.target.closest('.fxl-handle');
		if (!handle || e.button !== 0) { return; }
		var item = handle.closest('[data-fxl-item]');
		e.preventDefault();
		drag = { item: item, kind: item.getAttribute('data-fxl-item'), moved: false };
		item.classList.add('is-dragging');
		handle.setPointerCapture(e.pointerId);
	});
	root.addEventListener('pointermove', function (e) {
		if (!drag) { return; }
		var list = drag.item.parentNode;
		if (drag.kind === 'card') {
			var under = document.elementFromPoint(e.clientX, e.clientY);
			var target = under ? under.closest('[data-fxl-list]') : null;
			if (!target) {
				var tabEl = under ? under.closest('.fxl-tab, .fxl-unassigned') : null;
				target = tabEl ? tabEl.querySelector('[data-fxl-list]') : null;
			}
			if (target) { list = target; }
		}
		var siblings = items(list).filter(function (n) { return n !== drag.item; });
		var before = null;
		for (var i = 0; i < siblings.length; i++) {
			var r = siblings[i].getBoundingClientRect();
			if (e.clientY < r.top + r.height / 2) { before = siblings[i]; break; }
		}
		if (drag.item.parentNode !== list || drag.item.nextElementSibling !== before) {
			list.insertBefore(drag.item, before);
			drag.moved = true;
			refresh();
		}
	});
	function endDrag() {
		if (!drag) { return; }
		drag.item.classList.remove('is-dragging');
		if (drag.moved) { changed(); announce(drag.item); }
		drag = null;
	}
	root.addEventListener('pointerup', endDrag);
	root.addEventListener('pointercancel', endDrag);

	/* ---------- save ---------- */
	function collect() {
		return [].map.call(tabsList.querySelectorAll('.fxl-tab'), function (tabEl) {
			return {
				label: tabEl.querySelector('.fxl-label').value.trim(),
				icon: tabEl.querySelector('.fxl-icon').value,
				term_ids: items(tabEl.querySelector('.fxl-cards')).map(function (c) { return parseInt(c.getAttribute('data-id'), 10); })
			};
		});
	}
	saveBtn.addEventListener('click', function () {
		var groups = collect();
		for (var i = 0; i < groups.length; i++) {
			if (!groups[i].label) {
				status.textContent = t.nameMissing;
				tabsList.querySelectorAll('.fxl-label')[i].focus();
				return;
			}
		}
		saveBtn.disabled = true;
		status.textContent = t.saving || '';
		fetch(cfg.rest.save, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify({ groups: groups, hero_image_id: hero.id, layout: layout, category_icons: Object.keys(catIcons).length ? catIcons : undefined })
		}).then(function (res) {
			return res.json().then(function (data) { if (!res.ok) { throw new Error(data.message || String(res.status)); } return data; });
		}).then(function () {
			dirty = false;
			catIcons = {};
			status.textContent = t.saved || '';
		}).catch(function (err) {
			saveBtn.disabled = false;
			status.textContent = (t.saveError || '') + ' ' + err.message;
		});
	});

	window.addEventListener('beforeunload', function (e) {
		if (dirty) { e.preventDefault(); e.returnValue = t.unsaved || ''; }
	});
}());
