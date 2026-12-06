/**
 * Icon picker (D4): the bundled Lucide icon set of flexium.hu in a dialog
 * with search (Hungarian keywords + English tags), the icons used on the site
 * first. Used by the category screens (admin-term-icon.js) and the landing
 * page editor (admin-landing.js).
 *
 *     window.fxDocsIconPicker.open( {
 *         value: 'lucide:truck',            // current value ('' = none)
 *         title: 'Category icon',           // dialog title (optional)
 *         opener: buttonElement,            // gets the focus back (optional)
 *         onSelect: function ( value, svg ) {}, // 'lucide:name', SVG markup
 *         noneLabel: 'Default icon',        // optional button: onSelect( '', '' )
 *     } );
 *     window.fxDocsIconPicker.svg( 'lucide:truck', 24 ) // Promise<string>
 *
 * Data: assets/icons/lucide.json (tools/build-icons.py), loaded on the first
 * open. Config: window.fxDocsIconPickerData = { url, l10n }.
 */
( function () {
	'use strict';

	const cfg = window.fxDocsIconPickerData || {};
	const t = cfg.l10n || {};
	const PREFIX = 'lucide:';
	const PAGE = 180;

	let data = null;
	let loading = null;
	let dialog = null;
	let state = null;

	function load() {
		if ( data ) {
			return Promise.resolve( data );
		}
		if ( ! loading ) {
			loading = fetch( cfg.url, { credentials: 'same-origin' } )
				.then( function ( res ) {
					if ( ! res.ok ) {
						throw new Error( String( res.status ) );
					}
					return res.json();
				} )
				.then( function ( json ) {
					const site = new Set( json.site || [] );
					const icons = ( json.icons || [] ).map( function ( row ) {
						return {
							name: row[ 0 ],
							inner: row[ 1 ],
							site: site.has( row[ 0 ] ),
							hay: fold( row[ 0 ].replace( /-/g, ' ' ) + ' ' + row[ 2 ] ),
						};
					} );
					const byName = {};
					icons.forEach( function ( i ) {
						byName[ i.name ] = i;
					} );
					data = { icons: icons, byName: byName, site: icons.filter( function ( i ) {
						return i.site;
					} ), version: json.version };
					return data;
				} )
				.catch( function ( err ) {
					loading = null;
					throw err;
				} );
		}
		return loading;
	}

	function fold( text ) {
		return String( text ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
	}

	function svgMarkup( inner, size ) {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + inner + '</svg>';
	}

	function el( tag, attrs, text ) {
		const node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function fmt( text, n ) {
		return String( text || '' ).replace( '%d', String( n ) );
	}

	function build() {
		dialog = el( 'dialog', { class: 'fxip', 'aria-labelledby': 'fxip-t' } );
		const head = el( 'div', { class: 'fxip-head' } );
		const title = el( 'h2', { id: 'fxip-t' } );
		const close = el( 'button', { type: 'button', class: 'fxip-x', 'aria-label': t.close || 'Close' } );
		close.innerHTML = '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>';
		head.append( title, close );

		const bar = el( 'div', { class: 'fxip-bar' } );
		const label = el( 'label', { for: 'fxip-q', class: 'screen-reader-text' }, t.search || 'Search' );
		const input = el( 'input', { type: 'search', id: 'fxip-q', class: 'fxip-q', autocomplete: 'off', placeholder: t.placeholder || '' } );
		const sets = el( 'div', { class: 'fxip-sets', role: 'group', 'aria-label': t.sets || '' } );
		const siteBtn = el( 'button', { type: 'button', class: 'fxip-set', 'data-set': 'site', 'aria-pressed': 'true' } );
		const allBtn = el( 'button', { type: 'button', class: 'fxip-set', 'data-set': 'all', 'aria-pressed': 'false' } );
		sets.append( siteBtn, allBtn );
		bar.append( label, input, sets );

		const status = el( 'p', { class: 'fxip-status', 'aria-live': 'polite' } );
		const grid = el( 'ul', { class: 'fxip-grid', 'aria-label': t.icons || 'Icons' } );
		const more = el( 'button', { type: 'button', class: 'button fxip-more', hidden: '' }, t.more || 'More' );
		const foot = el( 'div', { class: 'fxip-foot' } );
		const note = el( 'span', { class: 'fxip-note' }, t.note || '' );
		const cancel = el( 'button', { type: 'button', class: 'button' }, t.cancel || 'Cancel' );
		const none = el( 'button', { type: 'button', class: 'button fxip-none', hidden: '' } );
		const actions = el( 'span', { class: 'fxip-actions' } );
		actions.append( none, cancel );
		foot.append( note, actions );

		dialog.append( head, bar, status, grid, more, foot );
		document.body.appendChild( dialog );

		const parts = { title, input, siteBtn, allBtn, status, grid, more, none };
		dialog.fxip = parts;

		close.addEventListener( 'click', function () {
			dialog.close();
		} );
		cancel.addEventListener( 'click', function () {
			dialog.close();
		} );
		none.addEventListener( 'click', function () {
			const done = state && state.onSelect;
			dialog.close();
			if ( done ) {
				done( '', '' );
			}
		} );
		dialog.addEventListener( 'click', function ( e ) {
			if ( e.target === dialog ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', function () {
			const opener = state && state.opener;
			state = null;
			if ( opener && opener.focus ) {
				opener.focus();
			}
		} );
		input.addEventListener( 'input', function () {
			state.limit = PAGE;
			render();
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key ) {
				const first = grid.querySelector( 'button' );
				if ( first ) {
					e.preventDefault();
					first.focus();
				}
			}
		} );
		[ siteBtn, allBtn ].forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				state.set = b.getAttribute( 'data-set' );
				state.limit = PAGE;
				render();
			} );
		} );
		more.addEventListener( 'click', function () {
			state.limit += PAGE;
			const focusIndex = grid.children.length;
			render();
			const next = grid.children[ focusIndex ];
			if ( next ) {
				next.querySelector( 'button' ).focus();
			}
		} );
		grid.addEventListener( 'click', function ( e ) {
			const btn = e.target.closest( 'button[data-v]' );
			if ( btn ) {
				choose( btn.getAttribute( 'data-v' ) );
			}
		} );
		grid.addEventListener( 'keydown', arrows );
	}

	// Arrow keys move between the icons of the grid.
	function arrows( e ) {
		const keys = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: 0, ArrowDown: 0, Home: 0, End: 0 };
		if ( ! ( e.key in keys ) ) {
			return;
		}
		const buttons = Array.prototype.slice.call( dialog.fxip.grid.querySelectorAll( 'button' ) );
		const index = buttons.indexOf( document.activeElement );
		if ( index < 0 ) {
			return;
		}
		const top = buttons[ 0 ].offsetTop;
		let cols = buttons.findIndex( function ( b ) {
			return b.offsetTop !== top;
		} );
		cols = cols > 0 ? cols : buttons.length;
		let next = index;
		if ( 'ArrowLeft' === e.key || 'ArrowRight' === e.key ) {
			next = index + keys[ e.key ];
		} else if ( 'ArrowUp' === e.key ) {
			next = index - cols;
			if ( next < 0 ) {
				e.preventDefault();
				dialog.fxip.input.focus();
				return;
			}
		} else if ( 'ArrowDown' === e.key ) {
			next = index + cols;
		} else if ( 'Home' === e.key ) {
			next = 0;
		} else if ( 'End' === e.key ) {
			next = buttons.length - 1;
		}
		if ( next >= 0 && next < buttons.length ) {
			e.preventDefault();
			buttons[ next ].focus();
		}
	}

	function matches( query ) {
		const words = fold( query ).split( /\s+/ ).filter( Boolean );
		const found = data.icons.filter( function ( i ) {
			return words.every( function ( w ) {
				return i.hay.indexOf( w ) !== -1;
			} );
		} );
		const first = words[ 0 ] || '';
		// Icons of the site first, then names that start with the query.
		return found.sort( function ( a, b ) {
			const sa = ( a.site ? 0 : 2 ) + ( 0 === a.name.indexOf( first ) ? 0 : 1 );
			const sb = ( b.site ? 0 : 2 ) + ( 0 === b.name.indexOf( first ) ? 0 : 1 );
			return sa - sb || ( a.name < b.name ? -1 : 1 );
		} );
	}

	function render() {
		const p = dialog.fxip;
		const query = p.input.value.trim();
		let list;
		if ( '' !== query ) {
			list = matches( query );
		} else {
			list = 'site' === state.set ? data.site : data.icons;
		}
		p.siteBtn.setAttribute( 'aria-pressed', String( '' === query && 'site' === state.set ) );
		p.allBtn.setAttribute( 'aria-pressed', String( '' === query && 'all' === state.set ) );

		const shown = list.slice( 0, state.limit );
		const frag = document.createDocumentFragment();
		shown.forEach( function ( i ) {
			const value = PREFIX + i.name;
			const li = el( 'li' );
			const btn = el( 'button', {
				type: 'button',
				class: 'fxip-i' + ( i.site ? ' fxip-i--site' : '' ),
				'data-v': value,
				title: i.name,
				'aria-label': i.name + ( i.site ? ' (' + ( t.onSite || '' ) + ')' : '' ),
			} );
			if ( value === state.value ) {
				btn.classList.add( 'is-current' );
				btn.setAttribute( 'aria-current', 'true' );
			}
			btn.innerHTML = svgMarkup( i.inner, 24 );
			btn.appendChild( el( 'span', { class: 'fxip-n' }, i.name ) );
			li.appendChild( btn );
			frag.appendChild( li );
		} );
		p.grid.textContent = '';
		p.grid.appendChild( frag );
		p.more.hidden = list.length <= shown.length;
		p.status.textContent = '' !== query ? fmt( t.found, list.length ) : '';
		if ( '' !== query && 0 === list.length ) {
			p.status.textContent = t.none || '';
		}
	}

	function choose( value ) {
		const icon = data.byName[ value.slice( PREFIX.length ) ];
		const done = state && state.onSelect;
		dialog.close();
		if ( icon && done ) {
			done( value, svgMarkup( icon.inner, 24 ) );
		}
	}

	function open( options ) {
		if ( ! dialog ) {
			build();
		}
		const p = dialog.fxip;
		state = {
			value: options.value || '',
			onSelect: options.onSelect,
			opener: options.opener || document.activeElement,
			set: 'site',
			limit: PAGE,
		};
		p.title.textContent = options.title || t.title || '';
		p.none.hidden = ! options.noneLabel;
		p.none.textContent = options.noneLabel || '';
		p.input.value = '';
		p.grid.textContent = '';
		p.status.textContent = t.loading || '';
		dialog.showModal();
		p.input.focus();

		load().then( function ( d ) {
			if ( ! state ) {
				return;
			}
			p.siteBtn.textContent = fmt( t.site, d.site.length );
			p.allBtn.textContent = fmt( t.all, d.icons.length );
			// The current icon is not on the site list: start with all icons.
			if ( state.value && ! ( d.byName[ state.value.slice( PREFIX.length ) ] || {} ).site ) {
				state.set = 'all';
			}
			render();
			const current = p.grid.querySelector( '.is-current' );
			if ( current ) {
				current.scrollIntoView( { block: 'center' } );
			}
		} ).catch( function () {
			p.status.textContent = t.error || '';
		} );
	}

	function svg( value, size ) {
		return load().then( function ( d ) {
			const icon = d.byName[ String( value ).slice( PREFIX.length ) ];
			return icon ? svgMarkup( icon.inner, size || 24 ) : '';
		} );
	}

	window.fxDocsIconPicker = { open: open, svg: svg };
}() );
