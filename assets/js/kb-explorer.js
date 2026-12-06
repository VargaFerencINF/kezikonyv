/**
 * KB home, "explorer" design (templates/kb-explorer.php): the side
 * navigation marks the category card in view (aria-current) and, as a row
 * of chips on narrow screens, keeps that chip visible.
 * Hooks: [data-fx-docs-explorer-nav], sections .fx-x-cat. No dependencies.
 */
( function () {
	'use strict';

	const nav = document.querySelector( '[data-fx-docs-explorer-nav]' );
	if ( ! nav || ! ( 'IntersectionObserver' in window ) ) {
		return;
	}

	const links = {};
	nav.querySelectorAll( 'a[href^="#fx-x-c-"]' ).forEach( function ( a ) {
		links[ a.getAttribute( 'href' ).slice( 1 ) ] = a;
	} );
	const sections = Array.prototype.filter.call( document.querySelectorAll( '.fx-x-cat' ), function ( s ) {
		return !! links[ s.id ];
	} );
	if ( ! sections.length ) {
		return;
	}

	const reduced = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const visible = new Set();
	let current = null;

	function mark( id ) {
		if ( id === current ) {
			return;
		}
		if ( current && links[ current ] ) {
			links[ current ].removeAttribute( 'aria-current' );
		}
		current = id;
		const link = links[ id ];
		if ( ! link ) {
			return;
		}
		link.setAttribute( 'aria-current', 'true' );

		// Keep the active item in view inside the navigation (vertical list or chip row).
		const box = nav.getBoundingClientRect();
		const r = link.getBoundingClientRect();
		const horizontal = nav.scrollWidth > nav.clientWidth + 1;
		if ( horizontal && ( r.left < box.left || r.right > box.right ) ) {
			nav.scrollTo( { left: nav.scrollLeft + r.left - box.left - 16, behavior: reduced.matches ? 'auto' : 'smooth' } );
		} else if ( ! horizontal && ( r.top < box.top || r.bottom > box.bottom ) ) {
			nav.scrollTo( { top: nav.scrollTop + r.top - box.top - 12, behavior: reduced.matches ? 'auto' : 'smooth' } );
		}
	}

	// The first card (in document order) of those crossing the reading band.
	const observer = new IntersectionObserver(
		function ( entries ) {
			entries.forEach( function ( e ) {
				if ( e.isIntersecting ) {
					visible.add( e.target );
				} else {
					visible.delete( e.target );
				}
			} );
			const first = sections.find( function ( s ) {
				return visible.has( s );
			} );
			if ( first ) {
				mark( first.id );
			}
		},
		{ rootMargin: '-20% 0px -55% 0px' }
	);
	sections.forEach( function ( s ) {
		observer.observe( s );
	} );

	// A click marks its target at once (the smooth scroll passes other cards).
	nav.addEventListener( 'click', function ( e ) {
		const a = e.target.closest( 'a[href^="#fx-x-c-"]' );
		if ( a ) {
			mark( a.getAttribute( 'href' ).slice( 1 ) );
		}
	} );
}() );
