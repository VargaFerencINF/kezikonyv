/**
 * Flexium Docs live search: turns every form[data-fx-docs-search] into an
 * ARIA 1.2 combobox with a results listbox.
 * - debounced (200 ms), from window.fxDocsSearch.minChars characters;
 * - ArrowDown / ArrowUp move (aria-activedescendant), Enter opens the active
 *   result or submits the form (results page), Esc closes / clears;
 * - "All results (N)" links to the results page;
 * - a search counts in the log when a result is opened or the results were
 *   on screen for 2 s (the results page logs on its own).
 * Config: window.fxDocsSearch { rest, minChars, limit, i18n } (Templates\Loader); the nonce
 * of the search log comes from GET /token (the page HTML carries none, so it can be cached).
 */
(function () {
	'use strict';

	var cfg = window.fxDocsSearch || {};
	var t = cfg.i18n || {};
	var MIN = cfg.minChars || 2;
	var uid = 0;

	function fmt(str, n) { return String(str || '').replace('%d', n); }

	// Nonce of the search log, fetched once per page (the cached page has none).
	var tokenRequest = null;
	function token() {
		if (!tokenRequest) {
			tokenRequest = fetch(cfg.rest + 'token', { credentials: 'same-origin', cache: 'no-store' })
				.then(function (res) { return res.ok ? res.json() : {}; })
				.then(function (body) { return (body && body.nonce) || ''; })
				.catch(function () { tokenRequest = null; return ''; });
		}
		return tokenRequest;
	}

	function url(path, params) {
		var base = cfg.rest + path;
		var q = Object.keys(params).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
		return base + (base.indexOf('?') >= 0 ? '&' : '?') + q;
	}

	function setup(form) {
		var input = form.querySelector('input[type="search"]');
		if (!input || !cfg.rest || !window.fetch) { return; }

		var kb = form.getAttribute('data-kb') || '';
		var id = 'fx-docs-ac-' + (++uid);
		var host = form.parentNode;
		var timer = null, logTimer = null, ctrl = null;
		var items = [], active = -1, lastQuery = '', total = 0, moreUrl = '';
		var logged = {};

		var pop = document.createElement('div');
		pop.className = 'fx-docs-ac';
		pop.hidden = true;
		pop.innerHTML = '<ul class="fx-docs-ac-list" role="listbox"></ul><p class="fx-docs-ac-msg" hidden></p><a class="fx-docs-ac-all" hidden></a>';
		var list = pop.querySelector('ul');
		var msg = pop.querySelector('.fx-docs-ac-msg');
		var all = pop.querySelector('.fx-docs-ac-all');
		list.id = id;
		list.setAttribute('aria-label', t.label || 'Search results');

		var status = document.createElement('p');
		status.className = 'fx-docs-sr';
		status.setAttribute('role', 'status');
		status.setAttribute('aria-live', 'polite');

		host.classList.add('fx-docs-ac-host');
		host.appendChild(pop);
		host.appendChild(status);

		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-autocomplete', 'list');
		input.setAttribute('aria-expanded', 'false');
		input.setAttribute('aria-controls', id);

		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

		function open() {
			if (!pop.hidden) { return; }
			pop.hidden = false;
			input.setAttribute('aria-expanded', 'true');
		}

		// Small screens: scroll so the list fits, keeping the input visible.
		function reveal() {
			var over = pop.getBoundingClientRect().bottom - window.innerHeight + 12;
			var room = form.getBoundingClientRect().top - 12;
			if (over > 0 && room > 0) {
				try { window.scrollBy({ top: Math.min(over, room), behavior: reduce ? 'auto' : 'smooth' }); } catch (e) { window.scrollBy(0, Math.min(over, room)); }
			}
		}

		function close() {
			pop.hidden = true;
			input.setAttribute('aria-expanded', 'false');
			setActive(-1);
		}

		function setActive(i) {
			if (active >= 0 && items[active]) { items[active].setAttribute('aria-selected', 'false'); }
			active = i;
			if (active >= 0 && items[active]) {
				items[active].setAttribute('aria-selected', 'true');
				input.setAttribute('aria-activedescendant', items[active].id);
				items[active].scrollIntoView({ block: 'nearest' });
			} else {
				input.removeAttribute('aria-activedescendant');
			}
		}

		function log(q) {
			var key = q.toLowerCase();
			if (!q || logged[key]) { return; }
			logged[key] = true;
			try {
				token().then(function (nonce) {
					return fetch(cfg.rest + 'search/log', {
						method: 'POST',
						credentials: 'same-origin',
						keepalive: true,
						headers: { 'Content-Type': 'application/json' },
						body: JSON.stringify({ q: q, kb: kb, nonce: nonce })
					});
				}).catch(function () {});
			} catch (e) { /* logging is best effort */ }
		}

		function message(text) {
			msg.textContent = text || '';
			msg.hidden = !text;
		}

		function render(data, q) {
			list.textContent = '';
			items = [];
			active = -1;
			input.removeAttribute('aria-activedescendant');
			total = data.total || 0;
			moreUrl = data.more_url || '';

			(data.results || []).forEach(function (r, i) {
				var li = document.createElement('li');
				li.id = id + '-o' + i;
				li.className = 'fx-docs-ac-item';
				li.setAttribute('role', 'option');
				li.setAttribute('aria-selected', 'false');
				// Options hold no links (ARIA: no interactive content in an
				// option); a click or Enter navigates.
				li.setAttribute('data-href', r.url);
				var a = document.createElement('span');
				a.className = 'fx-docs-ac-a';
				var title = document.createElement('span');
				title.className = 'fx-docs-ac-t';
				title.innerHTML = r.title_html; // server-escaped, <mark> only
				a.appendChild(title);
				if (r.path && r.path.length) {
					var path = document.createElement('span');
					path.className = 'fx-docs-ac-p';
					path.textContent = r.path.join(' › ');
					a.appendChild(path);
				}
				if (r.snippet) {
					var snip = document.createElement('span');
					snip.className = 'fx-docs-ac-s';
					snip.innerHTML = r.snippet; // server-escaped, <mark> only
					a.appendChild(snip);
				}
				li.appendChild(a);
				li.addEventListener('mousedown', function (e) { e.preventDefault(); });
				li.addEventListener('click', function (e) {
					log(q);
					if (e.ctrlKey || e.metaKey || e.button === 1) {
						window.open(r.url, '_blank', 'noopener');
					} else {
						window.location.href = r.url;
					}
				});
				list.appendChild(li);
				items.push(li);
			});

			if (!items.length) {
				message(t.none);
				status.textContent = t.none || '';
			} else {
				message('');
				status.textContent = total === 1 ? (t.one || '1') : fmt(t.results, total);
			}

			all.hidden = !items.length || !moreUrl;
			if (moreUrl) {
				all.href = moreUrl;
				all.textContent = fmt(t.all, total);
			}

			open();
			reveal();

			clearTimeout(logTimer);
			logTimer = setTimeout(function () {
				if (input.value.trim() === q && !pop.hidden) { log(q); }
			}, 2000);
		}

		function run() {
			var q = input.value.trim();
			if (q === lastQuery && !pop.hidden) { return; }
			lastQuery = q;
			if (ctrl) { ctrl.abort(); }
			if (q.length < MIN) {
				close();
				list.textContent = '';
				items = [];
				status.textContent = '';
				return;
			}
			ctrl = window.AbortController ? new AbortController() : null;
			form.setAttribute('aria-busy', 'true');
			status.textContent = t.searching || '';
			fetch(url('search', { q: q, kb: kb, limit: cfg.limit || 8 }), { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined, headers: { Accept: 'application/json' } })
				.then(function (res) { return res.ok ? res.json() : Promise.reject(res.status); })
				.then(function (data) {
					form.removeAttribute('aria-busy');
					if (input.value.trim() === q) { render(data, q); }
				}, function (err) {
					if (err && err.name === 'AbortError') { form.removeAttribute('aria-busy'); return; }
					form.removeAttribute('aria-busy');
					list.textContent = '';
					items = [];
					all.hidden = true;
					message(t.error);
					status.textContent = t.error || '';
					open();
				});
		}

		input.addEventListener('input', function () {
			clearTimeout(timer);
			timer = setTimeout(run, 200);
		});

		input.addEventListener('focus', function () {
			if (input.value.trim().length >= MIN && (items.length || !msg.hidden)) { open(); }
		});

		input.addEventListener('keydown', function (e) {
			switch (e.key) {
				case 'ArrowDown':
					if (!items.length) { return; }
					e.preventDefault();
					open();
					setActive(active + 1 >= items.length ? 0 : active + 1);
					break;
				case 'ArrowUp':
					if (!items.length) { return; }
					e.preventDefault();
					open();
					setActive(active - 1 < 0 ? items.length - 1 : active - 1);
					break;
				case 'Enter':
					if (!pop.hidden && active >= 0 && items[active]) {
						e.preventDefault();
						log(input.value.trim());
						window.location.href = items[active].getAttribute('data-href');
					}
					// Otherwise the form submits to the results page.
					break;
				case 'Escape':
					if (!pop.hidden) {
						e.preventDefault();
						e.stopPropagation();
						close();
					} else if (input.value) {
						e.preventDefault();
						input.value = '';
						lastQuery = '';
						status.textContent = '';
					}
					break;
				case 'Tab':
					close();
					break;
			}
		});

		form.addEventListener('submit', function () {
			// The results page logs this search.
			logged[input.value.trim().toLowerCase()] = true;
		});

		document.addEventListener('click', function (e) {
			if (!host.contains(e.target)) { close(); }
		});
		host.addEventListener('focusout', function (e) {
			if (e.relatedTarget && host.contains(e.relatedTarget)) { return; }
			setTimeout(function () { if (!host.contains(document.activeElement)) { close(); } }, 0);
		});
	}

	function init() {
		[].forEach.call(document.querySelectorAll('form[data-fx-docs-search]'), setup);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
}());
