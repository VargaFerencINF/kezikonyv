/**
 * Flexium Docs: doc page components that talk to the server.
 * - print button   [data-fx-docs-print]
 * - helpful vote   [data-fx-docs-helpful] → POST flexium-docs/v1/feedback (+ /{id}/message)
 * - help form      form[data-fx-docs-help] → POST flexium-docs/v1/help
 * - view counter   cfg.viewDoc → POST flexium-docs/v1/view (once per tab session)
 * Config: window.fxDocsConfig { rest, i18n } (Templates\Loader). The page
 * carries no nonce (page caches may keep it for days): it is fetched from
 * GET /token on the first request and fetched again once when it expired.
 * The dialog of the help form itself is handled by single.js (mockup script).
 */
(function () {
	'use strict';

	var cfg = window.fxDocsConfig || {};
	var t = cfg.i18n || {};
	var STORE = 'fxDocsVotes';

	var tokenRequest = null;
	function token(fresh) {
		if (fresh || !tokenRequest) {
			tokenRequest = fetch(cfg.rest + 'token', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
				.then(function (res) { return res.ok ? res.json() : {}; })
				.then(function (body) { return (body && body.nonce) || ''; })
				.catch(function () { tokenRequest = null; return ''; });
		}
		return tokenRequest;
	}

	function send(path, data, fresh) {
		return token(fresh).then(function (nonce) {
			data.nonce = nonce;
			return fetch(cfg.rest + path, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
				body: JSON.stringify(data)
			});
		}).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (body) {
				return { ok: res.ok, status: res.status, body: body };
			});
		});
	}

	function post(path, data) {
		return send(path, data, false).then(function (r) {
			// Expired nonce (e.g. the tab was open for a day): once more with a fresh one.
			return r.status === 403 && r.body && r.body.code === 'fx_docs_bad_nonce' ? send(path, data, true) : r;
		});
	}

	function votes() {
		try { return JSON.parse(window.localStorage.getItem(STORE) || '{}') || {}; } catch (e) { return {}; }
	}

	function remember(docId, value) {
		try {
			var all = votes();
			all[docId] = value;
			window.localStorage.setItem(STORE, JSON.stringify(all));
		} catch (e) { /* storage blocked: the server still dedupes */ }
	}

	/* ---------- print ---------- */
	/* Page-cache lazy loaders (W3 Total Cache) leave images that were never
	   scrolled into view as placeholders (data-src): load them all before the
	   page is printed or saved as PDF, else the printout shows empty frames. */
	function loadLazyImages() {
		var pending = [];
		[].forEach.call(document.querySelectorAll('.fx-docs img[data-src], .fx-docs img[data-lazy-src], .fx-docs img[data-srcset], .fx-docs-print-brand img'), function (img) {
			var src = img.getAttribute('data-src') || img.getAttribute('data-lazy-src');
			var set = img.getAttribute('data-srcset') || img.getAttribute('data-lazy-srcset');
			if (set) { img.setAttribute('srcset', set); img.removeAttribute('data-srcset'); img.removeAttribute('data-lazy-srcset'); }
			if (src && img.getAttribute('src') !== src) {
				img.setAttribute('src', src);
				img.removeAttribute('data-src');
				img.removeAttribute('data-lazy-src');
			}
			img.removeAttribute('loading');
			img.classList.remove('lazy');
			if (!img.complete) {
				pending.push(new Promise(function (done) {
					img.addEventListener('load', done, { once: true });
					img.addEventListener('error', done, { once: true });
				}));
			}
		});
		return pending;
	}

	function printButtons() {
		window.addEventListener('beforeprint', loadLazyImages);
		[].forEach.call(document.querySelectorAll('[data-fx-docs-print]'), function (btn) {
			if (typeof window.print !== 'function') { return; }
			btn.hidden = false;
			btn.addEventListener('click', function () {
				var pending = loadLazyImages();
				if (!pending.length || !window.Promise) { window.print(); return; }
				// Wait for the images, but never longer than 4 s.
				Promise.race([Promise.all(pending), new Promise(function (done) { setTimeout(done, 4000); })]).then(function () { window.print(); });
			});
		});
	}

	/* ---------- helpful vote ---------- */
	function helpful(box) {
		var docId = box.getAttribute('data-doc');
		var buttons = [].slice.call(box.querySelectorAll('[data-fx-docs-vote]'));
		var status = box.querySelector('.fxa-helpful-status');
		var more = box.querySelector('[data-fx-docs-helpful-message]');
		var vote = null;

		function say(text) { if (status) { status.textContent = text || ''; } }

		function lock(value) {
			buttons.forEach(function (b) {
				var on = b.getAttribute('data-fx-docs-vote') === value;
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
				b.disabled = true;
				b.classList.toggle('is-selected', on);
			});
			box.classList.add('is-done');
		}

		box.hidden = false;

		var previous = votes()[docId];
		if (previous) {
			lock(previous);
			say(t.voted);
			return;
		}

		buttons.forEach(function (btn) {
			btn.addEventListener('click', function () {
				var value = btn.getAttribute('data-fx-docs-vote');
				buttons.forEach(function (b) { b.disabled = true; });
				say(t.sending);
				post('feedback', { doc_id: parseInt(docId, 10), vote: value }).then(function (r) {
					if (r.ok) {
						vote = r.body;
						remember(docId, value);
						lock(value);
						if (value === 'no' && more) {
							say(t.thanksNo);
							more.hidden = false;
							var area = more.querySelector('textarea');
							if (area) { area.focus(); }
						} else {
							say(t.thanks);
						}
					} else if (r.status === 409) {
						remember(docId, value);
						lock(value);
						say(t.voted);
					} else {
						buttons.forEach(function (b) { b.disabled = false; });
						say((r.body && r.body.message) || t.error);
					}
				}, function () {
					buttons.forEach(function (b) { b.disabled = false; });
					say(t.error);
				});
			});
		});

		if (more) {
			more.addEventListener('submit', function (e) {
				e.preventDefault();
				var area = more.querySelector('textarea');
				var text = area ? area.value.trim() : '';
				if (!vote || !text) { if (area) { area.focus(); } return; }
				var send = more.querySelector('button[type="submit"]');
				if (send) { send.disabled = true; }
				say(t.sending);
				post('feedback/' + vote.id + '/message', { token: vote.token, message: text }).then(function (r) {
					if (r.ok) {
						more.hidden = true;
						say(t.messageSent);
					} else {
						if (send) { send.disabled = false; }
						say((r.body && r.body.message) || t.error);
					}
				}, function () {
					if (send) { send.disabled = false; }
					say(t.error);
				});
			});
		}
	}

	/* ---------- help form ---------- */
	function helpForm(form) {
		var wrap = form.closest('.form-wrapper');
		var response = wrap ? wrap.querySelector('.response') : null;
		var submit = form.querySelector('[type="submit"]');

		function say(text, ok) {
			if (!response) { return; }
			response.textContent = text || '';
			response.classList.toggle('is-error', ok === false);
			response.classList.toggle('is-success', ok === true);
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			[].forEach.call(form.querySelectorAll('[aria-invalid]'), function (el) { el.removeAttribute('aria-invalid'); });

			if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
				var bad = form.querySelector(':invalid');
				if (bad) { bad.setAttribute('aria-invalid', 'true'); bad.focus(); }
				say(t.invalid, false);
				return;
			}

			var data = {};
			[].forEach.call(form.elements, function (el) {
				if (el.name && el.type !== 'submit') { data[el.name] = el.value; }
			});
			data.doc_id = parseInt(data.doc_id, 10);
			delete data.nonce;

			if (submit) { submit.disabled = true; }
			say(t.sending);

			post('help', data).then(function (r) {
				if (submit) { submit.disabled = false; }
				if (r.ok) {
					form.reset();
					form.hidden = true;
					say(r.body.message || t.messageSent, true);
					if (response) { response.setAttribute('tabindex', '-1'); response.focus(); }
					return;
				}
				var fields = r.body && r.body.data && r.body.data.fields;
				if (fields) {
					Object.keys(fields).forEach(function (name) {
						var el = form.elements[name];
						if (el) { el.setAttribute('aria-invalid', 'true'); }
					});
				}
				say((r.body && r.body.message) || t.error, false);
			}, function () {
				if (submit) { submit.disabled = false; }
				say(t.error, false);
			});
		});
	}

	/* ---------- view counter: one beacon per doc and tab session ---------- */
	function countView() {
		if (!cfg.viewDoc || !cfg.rest) { return; }
		var key = 'fxDocsViewed:' + cfg.viewDoc;
		try {
			if (window.sessionStorage.getItem(key)) { return; }
			window.sessionStorage.setItem(key, '1');
		} catch (e) { /* storage blocked: count anyway */ }
		var body = JSON.stringify({ doc_id: cfg.viewDoc });
		var url = cfg.rest + 'view';
		var sent = false;
		if (navigator.sendBeacon && window.Blob) {
			try { sent = navigator.sendBeacon(url, new Blob([body], { type: 'application/json' })); } catch (e) { sent = false; }
		}
		if (!sent && window.fetch) {
			fetch(url, { method: 'POST', keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: body }).catch(function () {});
		}
	}

	function init() {
		countView();
		if (!cfg.rest || !window.fetch) {
			printButtons();
			return;
		}
		printButtons();
		[].forEach.call(document.querySelectorAll('[data-fx-docs-helpful]'), helpful);
		[].forEach.call(document.querySelectorAll('form[data-fx-docs-help]'), helpForm);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
}());
