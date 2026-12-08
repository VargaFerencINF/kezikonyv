/**
 * Flexium Docs: Docs → Order screen.
 * Lists [data-fx-docs-sortable] (kbs, categories, group, docs) are reordered inside
 * themselves: drag handle (pointer events; mouse, pen, touch), up / down
 * buttons, or Alt + ArrowUp / ArrowDown on a focused item. A live region
 * announces moves. "Save order" sends every list in one request.
 * Config: window.fxDocsOrder { rest, nonce, i18n }.
 */
(function () {
	'use strict';

	var cfg = window.fxDocsOrder || {};
	var t = cfg.i18n || {};
	var root = document.querySelector('[data-fx-docs-order]');
	if (!root) { return; }

	var save = root.querySelector('[data-fx-docs-order-save]');
	var status = root.querySelector('.fx-docs-order-status');
	var dirty = false;

	function fmt(str, args) {
		var i = 0;
		return String(str || '').replace(/%(\d)\$[sd]|%[sd]/g, function (m, n) { return n ? args[n - 1] : args[i++]; });
	}

	function items(list) {
		return [].filter.call(list.children, function (el) { return el.matches('.fx-docs-order-item'); });
	}

	function changed(item) {
		dirty = true;
		if (save) { save.disabled = false; }
		var list = item.parentNode;
		var all = items(list);
		status.textContent = fmt(t.moved, [item.getAttribute('data-name'), all.indexOf(item) + 1, all.length]);
	}

	function move(item, step) {
		var list = item.parentNode;
		var all = items(list);
		var to = all.indexOf(item) + step;
		if (to < 0 || to >= all.length) {
			// Nothing to move: say so instead of doing nothing silently.
			status.textContent = fmt(step < 0 ? t.first : t.last, [item.getAttribute('data-name')]);
			return false;
		}
		if (step < 0) { list.insertBefore(item, all[to]); } else { list.insertBefore(item, all[to].nextSibling); }
		changed(item);
		return true;
	}

	/* buttons */
	root.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-fx-docs-move]');
		if (!btn) { return; }
		var item = btn.closest('.fx-docs-order-item');
		if (move(item, parseInt(btn.getAttribute('data-fx-docs-move'), 10))) { btn.focus(); }
	});

	/* Alt + arrows on anything inside the item row */
	root.addEventListener('keydown', function (e) {
		if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) { return; }
		var row = e.target.closest('.fx-docs-order-row');
		if (!row) { return; }
		e.preventDefault();
		var focused = document.activeElement;
		move(row.parentNode, e.key === 'ArrowUp' ? -1 : 1);
		if (focused && focused.focus) { focused.focus(); }
	});

	/* pointer drag inside the item's own list */
	var drag = null;
	root.addEventListener('pointerdown', function (e) {
		var handle = e.target.closest('.fx-docs-order-handle');
		if (!handle || e.button !== 0) { return; }
		var item = handle.closest('.fx-docs-order-item');
		e.preventDefault();
		drag = { item: item, list: item.parentNode, moved: false };
		item.classList.add('is-dragging');
		handle.setPointerCapture(e.pointerId);
	});
	root.addEventListener('pointermove', function (e) {
		if (!drag) { return; }
		var siblings = items(drag.list).filter(function (el) { return el !== drag.item; });
		var before = null;
		for (var i = 0; i < siblings.length; i++) {
			var r = siblings[i].querySelector('.fx-docs-order-row').getBoundingClientRect();
			if (e.clientY < r.top + r.height / 2) { before = siblings[i]; break; }
		}
		var next = items(drag.list)[items(drag.list).indexOf(drag.item) + 1] || null;
		if (before !== next && before !== drag.item) {
			drag.list.insertBefore(drag.item, before);
			drag.moved = true;
		}
	});
	function endDrag() {
		if (!drag) { return; }
		drag.item.classList.remove('is-dragging');
		if (drag.moved) { changed(drag.item); }
		drag = null;
	}
	root.addEventListener('pointerup', endDrag);
	root.addEventListener('pointercancel', endDrag);

	/* save */
	function collect() {
		var data = { kbs: [], categories: {}, docs: {}, groups: {} };
		[].forEach.call(root.querySelectorAll('[data-fx-docs-sortable]'), function (list) {
			var ids = items(list).map(function (el) { return parseInt(el.getAttribute('data-id'), 10); });
			var kind = list.getAttribute('data-fx-docs-sortable');
			if (kind === 'kbs') { data.kbs = ids; }
			if (kind === 'categories') { data.categories[list.getAttribute('data-parent')] = ids; }
			if (kind === 'docs') { data.docs[list.getAttribute('data-category')] = ids; }
			if (kind === 'group') { data.groups[list.getAttribute('data-kb') + ':' + list.getAttribute('data-group')] = ids; }
		});
		return data;
	}

	if (save) {
		save.addEventListener('click', function () {
			save.disabled = true;
			status.textContent = t.saving || '';
			fetch(cfg.rest, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify(collect())
			}).then(function (res) {
				if (!res.ok) { throw new Error(String(res.status)); }
				dirty = false;
				status.textContent = t.saved || '';
			}).catch(function () {
				save.disabled = false;
				status.textContent = t.error || '';
			});
		});
	}

	window.addEventListener('beforeunload', function (e) {
		if (dirty) { e.preventDefault(); e.returnValue = t.unsaved || ''; }
	});
}());
