/**
 * Flexium Docs: category names in the sidebar open their tree in place
 * (plugin addition, not in the mockups). A click on the name of a top-level
 * category runs its toggle button (the design scripts keep one category open
 * at a time) instead of loading the category page; the first item of the
 * opened tree links to that page. Modified clicks (new tab, middle button)
 * still follow the link, and without JavaScript the name stays a plain link.
 */
(function () {
	'use strict';

	var side = document.querySelector('.fx-docs .fxc-side');
	if (!side) { return; }

	function sync() {
		[].forEach.call(side.querySelectorAll('.fxc-cat'), function (li) {
			var a = li.querySelector('.fxc-cat-a');
			if (a && a.hasAttribute('aria-controls')) {
				a.setAttribute('aria-expanded', li.classList.contains('is-open') ? 'true' : 'false');
			}
		});
	}

	[].forEach.call(side.querySelectorAll('.fxc-cat'), function (li) {
		var a = li.querySelector('.fxc-cat-a');
		var btn = li.querySelector('.fxc-cat-tg');
		if (a && btn && btn.getAttribute('aria-controls')) {
			a.setAttribute('aria-controls', btn.getAttribute('aria-controls'));
		}
	});
	sync();

	side.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('.fxc-cat-a');
		if (a && side.contains(a)) {
			if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) { return; }
			var btn = a.parentNode.querySelector('.fxc-cat-tg');
			if (!btn) { return; }
			e.preventDefault();
			btn.click();
		}
		// The design scripts toggle is-open on their own listeners; mirror it.
		if (e.target.closest && e.target.closest('.fxc-cat-a, .fxc-cat-tg')) {
			window.setTimeout(sync, 0);
		}
	});
}());
