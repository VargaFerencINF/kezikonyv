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
	var dirty = false;
	var uid = 0;
	var hero = { id: (cfg.hero || {}).id || 0, url: (cfg.hero || {}).url || '' };
	var layout = cfg.layout === 'hub' ? 'hub' : 'manual';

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
	function designSection() {
		function option(value, label, help) {
			var id = 'fxl-design-' + value;
			var input = el('input', { type: 'radio', name: 'fxl-design', id: id, value: value, checked: layout === value, 'aria-describedby': id + '-d' });
			input.addEventListener('change', function () { if (input.checked) { layout = value; changed(); } });
			return el('div', { 'class': 'fxl-design-opt' }, [
				input,
				el('label', { 'for': id }, [el('strong', { text: label }), el('span', { id: id + '-d', 'class': 'description', text: help })])
			]);
		}
		return el('section', { 'class': 'fxl-panel fxl-design', 'aria-labelledby': 'fxl-design-h' }, [
			el('h2', { id: 'fxl-design-h', text: t.design }),
			el('fieldset', {}, [
				el('legend', { 'class': 'screen-reader-text', text: t.design }),
				option('manual', t.designManual, t.designManualD),
				option('hub', t.designHub, t.designHubD)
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
		var ic = el('span', { 'class': 'fxl-card-ic', 'aria-hidden': 'true' });
		if (c.icon) { ic.appendChild(el('img', { src: c.icon, alt: '' })); } else { ic.innerHTML = iconSvg('folder'); }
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
		var preview = el('span', { 'class': 'fxl-tab-ic', 'aria-hidden': 'true' });
		var select = el('select', { 'class': 'fxl-icon', 'aria-label': label });
		select.appendChild(el('option', { value: '', text: t.defaultIcon }));
		icons.forEach(function (i) {
			var o = el('option', { value: i.name, text: i.name.replace(/-/g, ' ') });
			if (i.name === current) { o.selected = true; }
			select.appendChild(o);
		});
		function paint() { preview.innerHTML = iconSvg(select.value || 'folder'); }
		select.addEventListener('change', function () { paint(); changed(); });
		paint();
		return [preview, select];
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
			body: JSON.stringify({ groups: groups, hero_image_id: hero.id, layout: layout })
		}).then(function (res) {
			return res.json().then(function (data) { if (!res.ok) { throw new Error(data.message || String(res.status)); } return data; });
		}).then(function () {
			dirty = false;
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
