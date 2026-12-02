/**
 * Flexium Docs: behaviour of docs components embedded with shortcodes
 * outside the docs templates (.fx-docs-embed). The KB landing page has its
 * own script (home.js); this one only handles the collapsible
 * sub-categories of the category cards: the "#" title link becomes a
 * button with aria-expanded / aria-controls.
 */
(function () {
	'use strict';

	var uid = 0;

	function setup(root) {
		if (root.getAttribute('data-fx-docs-js')) { return; }
		root.setAttribute('data-fx-docs-js', '1');

		[].forEach.call(root.querySelectorAll('.betterdocs-nested-category-wrapper'), function (li) {
			var link = li.querySelector(':scope > .betterdocs-nested-category-title > a');
			var list = li.querySelector(':scope > .betterdocs-nested-category-list');
			if (!link || !list) { return; }

			if (!list.id) { list.id = 'fx-docs-nest-' + (++uid); }
			link.setAttribute('role', 'button');
			link.setAttribute('aria-controls', list.id);
			link.setAttribute('aria-expanded', 'false');

			function toggle(e) {
				e.preventDefault();
				var open = link.getAttribute('aria-expanded') !== 'true';
				link.setAttribute('aria-expanded', open ? 'true' : 'false');
				li.classList.toggle('is-open', open);
				list.style.display = open ? '' : 'none';
			}

			link.addEventListener('click', toggle);
			link.addEventListener('keydown', function (e) {
				if (e.key === ' ' || e.key === 'Spacebar') { toggle(e); }
			});
		});
	}

	function init() {
		[].forEach.call(document.querySelectorAll('.fx-docs-embed'), setup);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
}());
