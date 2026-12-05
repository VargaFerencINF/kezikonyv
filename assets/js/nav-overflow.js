/**
 * Flexium Docs: overflow hint of the tab bar on the docs root / KB home
 * (plugin addition, not in the mockups). With many or long tabs the chip
 * list scrolls sideways inside its pill; this marks the pill with
 * fx-docs-more-left / fx-docs-more-right while chips are hidden on that side
 * (CSS fades the edge and shows an arrow button that scrolls one view).
 * Keyboard users reach every chip with Tab (focus scrolls it into view), so
 * the arrows are mouse / touch helpers outside the tab order.
 */
(function () {
	'use strict';

	var pill = document.querySelector('.fxd-nav-pill');
	var list = pill && pill.querySelector('.fxd-nav-list');
	if (!list) { return; }

	var smooth = !window.matchMedia || !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function arrow(dir) {
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'fx-docs-nav-more fx-docs-nav-more--' + dir;
		b.tabIndex = -1;
		b.setAttribute('aria-hidden', 'true');
		b.addEventListener('click', function () {
			list.scrollBy({ left: (dir === 'left' ? -1 : 1) * list.clientWidth * 0.7, behavior: smooth ? 'smooth' : 'auto' });
		});
		pill.appendChild(b);
	}
	arrow('left');
	arrow('right');

	var left = pill.querySelector('.fx-docs-nav-more--left');
	var right = pill.querySelector('.fx-docs-nav-more--right');
	function update() {
		var max = list.scrollWidth - list.clientWidth;
		// The arrows sit on the edges of the chip list (the search button may come first).
		left.style.left = (list.offsetLeft + 4) + 'px';
		right.style.right = Math.max(4, pill.clientWidth - list.offsetLeft - list.clientWidth + 4) + 'px';
		pill.classList.toggle('fx-docs-more-left', list.scrollLeft > 2);
		pill.classList.toggle('fx-docs-more-right', max - list.scrollLeft > 2);
	}
	list.addEventListener('scroll', update, { passive: true });
	window.addEventListener('resize', update);
	if (window.ResizeObserver) { new window.ResizeObserver(update).observe(list); }
	update();
}());
