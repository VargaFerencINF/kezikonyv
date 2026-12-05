/**
 * Flexium Docs: Docs → Import screen.
 * "Start import" runs the uploaded import step by step through
 * POST {rest} {cursor, force}: "terms" → "docs:N" … → "finalize" → "done".
 * Progress goes to a <progress> and a polite live region; the counts of
 * every step are summed into the result table. A failed step can be
 * continued from where it stopped.
 * Config: window.fxDocsImport { rest, nonce, labels, i18n }.
 */
(function () {
	'use strict';

	var cfg = window.fxDocsImport || {};
	var t = cfg.i18n || {};
	var root = document.querySelector('[data-fx-docs-import]');
	if (!root) { return; }

	var start = root.querySelector('[data-fx-docs-import-start]');
	var force = root.querySelector('[data-fx-docs-import-force]');
	var bar = root.querySelector('.fx-docs-import-progress');
	var status = root.querySelector('.fx-docs-import-status');
	var table = root.querySelector('.fx-docs-import-result');
	var cancel = document.querySelector('.fx-docs-import-cancel');
	var totals = {};
	var cursor = 'terms';
	var running = false;

	function fmt(str, args) {
		var i = 0;
		return String(str || '').replace(/%(\d)\$[sd]|%[sd]/g, function (m, n) { return n ? args[n - 1] : args[i++]; });
	}

	function say(text) { status.textContent = text; }

	function render() {
		var body = table.querySelector('tbody');
		body.textContent = '';
		Object.keys(totals).forEach(function (key) {
			var tr = document.createElement('tr');
			var th = document.createElement('th');
			var td = document.createElement('td');
			th.scope = 'row';
			th.textContent = (cfg.labels || {})[key] || key;
			td.className = 'num';
			td.textContent = String(totals[key]);
			tr.appendChild(th);
			tr.appendChild(td);
			body.appendChild(tr);
		});
		table.hidden = !body.children.length;
	}

	function label(next, data) {
		if (next === 'finalize') { return t.finalize; }
		if (next.indexOf('docs:') === 0) { return fmt(t.docs, [data.done, data.total]); }
		return t.terms;
	}

	function step() {
		return fetch(cfg.rest, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify({ cursor: cursor, force: !!(force && force.checked) })
		}).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (data) {
				if (!res.ok) { throw new Error(data.message || String(res.status)); }
				return data;
			});
		}).then(function (data) {
			Object.keys(data.stats || {}).forEach(function (key) {
				totals[key] = (totals[key] || 0) + (parseInt(data.stats[key], 10) || 0);
			});
			render();
			cursor = data.cursor;
			// terms 5 %, docs 5–90 %, finalize 90–100 %.
			var pct = cursor === 'done' ? 100 : (cursor === 'finalize' ? 90 : 5 + Math.round(85 * (data.total ? data.done / data.total : 0)));
			bar.value = pct;
			if (cursor === 'done') {
				running = false;
				say(t.done);
				start.hidden = true;
				if (cancel) { cancel.hidden = true; }
				return null;
			}
			say(label(cursor, data));
			return step();
		});
	}

	start.addEventListener('click', function () {
		if (running) { return; }
		running = true;
		start.disabled = true;
		if (force) { force.disabled = true; }
		bar.hidden = false;
		if (cursor === 'terms') { say(t.terms); }
		step().catch(function (err) {
			running = false;
			start.disabled = false;
			start.textContent = t.retry;
			say(t.error + ' ' + err.message);
		});
	});

	window.addEventListener('beforeunload', function (e) {
		if (running) { e.preventDefault(); e.returnValue = t.leave || ''; }
	});
}());
