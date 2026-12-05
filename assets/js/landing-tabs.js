/**
 * Flexium Docs: tabs of the KB home page (plugin addition, not in the
 * mockups). The chips of the floating nav switch between the tab sections
 * instead of scrolling to them: only the chosen tab's categories are shown,
 * the page does not jump, the address keeps #tab-id (shareable; opening it
 * shows that tab). Without JavaScript every tab section stays visible.
 *
 * Runs before home.js (design script): the chips get href "#tab-{id}", so
 * home.js finds no section to scroll to and keeps only its sticky / search
 * behaviour; the active chip and its sliding indicator are set here.
 */
(function () {
	'use strict';

	var root = document.getElementById('fx-docs-home');
	if (!root) { return; }
	var chips = [].slice.call(root.querySelectorAll('.fxd-chip'));
	if (chips.length < 2) { return; }
	var list = root.querySelector('.fxd-nav-list');
	var ind = root.querySelector('.fxd-nav-ind');
	var nav = root.querySelector('.fxd-nav');
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	var ids = chips.map(function (c) { return (c.getAttribute('href') || '').slice(1); });
	var secs = ids.map(function (id) { return document.getElementById(id); });
	if (secs.some(function (s) { return !s; })) { return; }

	chips.forEach(function (c, i) {
		c.setAttribute('href', '#tab-' + ids[i]);
		c.setAttribute('data-fx-docs-tab', ids[i]);
		c.setAttribute('aria-controls', ids[i]);
	});
	root.classList.add('fx-docs-tabs');

	var current = -1;
	function indicator() {
		var c = chips[current];
		if (!c || !ind || !list) { return; }
		ind.style.width = c.offsetWidth + 'px';
		ind.style.transform = 'translateX(' + c.offsetLeft + 'px)';
		list.classList.add('is-ready');
		if (list.scrollWidth > list.clientWidth + 2) {
			var x = c.offsetLeft - (list.clientWidth - c.offsetWidth) / 2;
			try { list.scrollTo({ left: x, behavior: reduce ? 'auto' : 'smooth' }); } catch (e) { list.scrollLeft = x; }
		}
	}
	function show(i, fromClick) {
		current = i;
		secs.forEach(function (s, j) {
			var on = j === i;
			s.classList.toggle('fx-docs-tab-off', !on);
			if (on) { s.classList.add('fxd-sec--first', 'fxd-sec--last'); }
		});
		chips.forEach(function (c, j) {
			if (j === i) { c.setAttribute('aria-current', 'true'); } else { c.removeAttribute('aria-current'); }
		});
		indicator();
		if (!fromClick) { return; }
		try { history.replaceState(null, '', '#' + ids[i]); } catch (e) { /* ignore */ }
		// Scrolled below the start of the tabs (sticky nav): bring the new tab's top into view.
		var navBottom = nav ? nav.getBoundingClientRect().bottom : 0;
		var top = secs[i].getBoundingClientRect().top;
		if (top < navBottom) {
			var y = top + window.pageYOffset - navBottom - 12;
			try { window.scrollTo({ top: y, behavior: reduce ? 'auto' : 'smooth' }); } catch (e) { window.scrollTo(0, y); }
		}
	}

	root.addEventListener('click', function (e) {
		var chip = e.target.closest && e.target.closest('[data-fx-docs-tab]');
		if (!chip) { return; }
		e.preventDefault();
		e.stopPropagation();
		show(chips.indexOf(chip), true);
	}, true);

	var start = ids.indexOf(decodeURIComponent((location.hash || '').replace(/^#(tab-)?/, '')));
	show(start >= 0 ? start : 0, false);
	window.addEventListener('resize', indicator);
	window.addEventListener('load', indicator);
}());
