/**
 * Landing groups editor (knowledge base edit screen).
 *
 * Reads its data from [data-fx-docs-groups] (JSON), writes the groups into
 * the hidden [data-fx-docs-groups-input] as JSON on every change. Buttons and
 * selects only, so every action works with the keyboard. Vanilla JS.
 * Markup: src/Admin/KbLanding.php.
 */
( function () {
	'use strict';

	const root = document.querySelector( '[data-fx-docs-groups]' );
	const input = document.querySelector( '[data-fx-docs-groups-input]' );
	const live = document.querySelector( '[data-fx-docs-groups-live]' );
	if ( ! root || ! input ) {
		return;
	}

	const data = JSON.parse( root.getAttribute( 'data-fx-docs-groups' ) || '{}' );
	const t = data.i18n || {};
	const names = {};
	( data.categories || [] ).forEach( function ( c ) {
		names[ c.id ] = c.name;
	} );
	let groups = ( data.groups || [] ).map( function ( g ) {
		return {
			label: g.label || '',
			icon: g.icon || '',
			term_ids: ( g.term_ids || [] ).filter( function ( id ) {
				return names[ id ] !== undefined;
			} ),
		};
	} );

	function el( tag, attrs, text ) {
		const node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}

	function button( label, action, extra ) {
		const b = el( 'button', Object.assign( { type: 'button', class: 'button button-small', 'data-action': action }, extra || {} ), label );
		return b;
	}

	function save( message ) {
		input.value = JSON.stringify(
			groups.filter( function ( g ) {
				return g.label.trim() !== '';
			} )
		);
		if ( message && live ) {
			live.textContent = message;
		}
	}

	function used() {
		const ids = {};
		groups.forEach( function ( g ) {
			g.term_ids.forEach( function ( id ) {
				ids[ id ] = true;
			} );
		} );
		return ids;
	}

	function move( list, i, dir ) {
		const j = i + dir;
		if ( j < 0 || j >= list.length ) {
			return false;
		}
		const tmp = list[ i ];
		list[ i ] = list[ j ];
		list[ j ] = tmp;
		return true;
	}

	function render( focus ) {
		root.textContent = '';
		const taken = used();

		groups.forEach( function ( g, gi ) {
			const box = el( 'fieldset', { class: 'fx-docs-group', 'data-group': gi } );
			box.appendChild( el( 'legend', {}, ( t.group || 'Group' ) + ' ' + ( gi + 1 ) ) );

			const head = el( 'div', { class: 'fx-docs-group__head' } );
			const labelId = 'fx-docs-group-label-' + gi;
			head.appendChild( el( 'label', { for: labelId, class: 'screen-reader-text' }, t.label ) );
			const label = el( 'input', { type: 'text', id: labelId, value: g.label, placeholder: t.label, 'data-field': 'label' } );
			head.appendChild( label );

			const iconId = 'fx-docs-group-icon-' + gi;
			head.appendChild( el( 'label', { for: iconId, class: 'screen-reader-text' }, t.icon ) );
			const icon = el( 'select', { id: iconId, 'data-field': 'icon' } );
			icon.appendChild( el( 'option', { value: '' }, t.noIcon ) );
			( data.icons || [] ).forEach( function ( name ) {
				const o = el( 'option', { value: name }, name );
				if ( name === g.icon ) {
					o.selected = true;
				}
				icon.appendChild( o );
			} );
			head.appendChild( icon );
			head.appendChild( button( t.up, 'group-up', { 'aria-label': t.up + ': ' + g.label } ) );
			head.appendChild( button( t.down, 'group-down', { 'aria-label': t.down + ': ' + g.label } ) );
			head.appendChild( button( t.removeGroup, 'group-remove', { class: 'button button-small button-link-delete' } ) );
			box.appendChild( head );

			const list = el( 'ol', { class: 'fx-docs-group__list' } );
			if ( ! g.term_ids.length ) {
				list.appendChild( el( 'li', { class: 'fx-docs-group__empty' }, t.empty ) );
			}
			g.term_ids.forEach( function ( id, ci ) {
				const li = el( 'li', { 'data-cat': ci } );
				li.appendChild( el( 'span', { class: 'fx-docs-group__name' }, names[ id ] ) );
				li.appendChild( button( '↑', 'cat-up', { 'aria-label': t.up + ': ' + names[ id ] } ) );
				li.appendChild( button( '↓', 'cat-down', { 'aria-label': t.down + ': ' + names[ id ] } ) );
				li.appendChild( button( '×', 'cat-remove', { 'aria-label': t.remove + ': ' + names[ id ] } ) );
				list.appendChild( li );
			} );
			box.appendChild( list );

			const addId = 'fx-docs-group-add-' + gi;
			box.appendChild( el( 'label', { for: addId, class: 'screen-reader-text' }, t.add ) );
			const add = el( 'select', { id: addId, 'data-field': 'add' } );
			add.appendChild( el( 'option', { value: '' }, t.add ) );
			( data.categories || [] ).forEach( function ( c ) {
				if ( ! taken[ c.id ] ) {
					add.appendChild( el( 'option', { value: String( c.id ) }, c.name ) );
				}
			} );
			box.appendChild( add );
			root.appendChild( box );
		} );

		root.appendChild( button( t.addGroup, 'group-add', { class: 'button' } ) );
		save();

		if ( focus ) {
			const target = root.querySelector( focus );
			if ( target ) {
				target.focus();
			}
		}
	}

	root.addEventListener( 'click', function ( e ) {
		const b = e.target.closest( 'button[data-action]' );
		if ( ! b ) {
			return;
		}
		const box = b.closest( '[data-group]' );
		const gi = box ? Number( box.getAttribute( 'data-group' ) ) : -1;
		const li = b.closest( '[data-cat]' );
		const ci = li ? Number( li.getAttribute( 'data-cat' ) ) : -1;
		const action = b.getAttribute( 'data-action' );

		if ( action === 'group-add' ) {
			groups.push( { label: ( t.group || 'Group' ) + ' ' + ( groups.length + 1 ), icon: '', term_ids: [] } );
			render( '[data-group="' + ( groups.length - 1 ) + '"] input' );
		} else if ( action === 'group-remove' ) {
			groups.splice( gi, 1 );
			render( '[data-action="group-add"]' );
		} else if ( action === 'group-up' || action === 'group-down' ) {
			const dir = action === 'group-up' ? -1 : 1;
			if ( move( groups, gi, dir ) ) {
				render( '[data-group="' + ( gi + dir ) + '"] [data-action="' + action + '"]' );
				save( t.moved );
			}
		} else if ( action === 'cat-remove' ) {
			groups[ gi ].term_ids.splice( ci, 1 );
			render( '[data-group="' + gi + '"] select[data-field="add"]' );
		} else if ( action === 'cat-up' || action === 'cat-down' ) {
			const dir = action === 'cat-up' ? -1 : 1;
			if ( move( groups[ gi ].term_ids, ci, dir ) ) {
				render( '[data-group="' + gi + '"] [data-cat="' + ( ci + dir ) + '"] [data-action="' + action + '"]' );
				save( t.moved );
			}
		}
	} );

	root.addEventListener( 'change', function ( e ) {
		const box = e.target.closest( '[data-group]' );
		if ( ! box ) {
			return;
		}
		const gi = Number( box.getAttribute( 'data-group' ) );
		const field = e.target.getAttribute( 'data-field' );
		if ( field === 'icon' ) {
			groups[ gi ].icon = e.target.value;
			save();
		} else if ( field === 'add' && e.target.value ) {
			groups[ gi ].term_ids.push( Number( e.target.value ) );
			render( '[data-group="' + gi + '"] select[data-field="add"]' );
		}
	} );

	root.addEventListener( 'input', function ( e ) {
		const box = e.target.closest( '[data-group]' );
		if ( box && e.target.getAttribute( 'data-field' ) === 'label' ) {
			groups[ Number( box.getAttribute( 'data-group' ) ) ].label = e.target.value;
			save();
		}
	} );

	render();
}() );
