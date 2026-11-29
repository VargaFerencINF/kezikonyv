/**
 * Category icon picker (doc_category add/edit screens).
 *
 * Uses the WordPress Media Library (wp.media). No jQuery in our code.
 * Markup: src/Admin/TermFields.php::icon_picker(), hooks via data-fx-docs-*.
 */
( function () {
	'use strict';

	const l10n = window.fxDocsTermIcon || {};

	function setIcon( picker, id, url ) {
		const input = picker.querySelector( '[data-fx-docs-icon-input]' );
		const preview = picker.querySelector( '[data-fx-docs-icon-preview]' );
		const remove = picker.querySelector( '[data-fx-docs-icon-remove]' );

		input.value = id ? String( id ) : '0';
		preview.textContent = '';
		if ( id && url ) {
			const img = document.createElement( 'img' );
			img.src = url;
			img.alt = '';
			preview.appendChild( img );
		}
		remove.hidden = ! id;
	}

	function openFrame( picker ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: l10n.title || '',
			button: { text: l10n.button || '' },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', function () {
			const attachment = frame.state().get( 'selection' ).first().toJSON();
			const sizes = attachment.sizes || {};
			const url = ( sizes.thumbnail && sizes.thumbnail.url ) || attachment.url;
			setIcon( picker, attachment.id, url );
		} );
		frame.open();
	}

	document.addEventListener( 'click', function ( event ) {
		const choose = event.target.closest( '[data-fx-docs-icon-choose]' );
		const remove = event.target.closest( '[data-fx-docs-icon-remove]' );
		const picker = event.target.closest( '[data-fx-docs-icon-picker]' );

		if ( choose && picker ) {
			event.preventDefault();
			openFrame( picker );
		} else if ( remove && picker ) {
			event.preventDefault();
			setIcon( picker, 0, '' );
		}
	} );

	// The "Add New Category" form is submitted via AJAX and WordPress only
	// clears text fields. Reset the picker when the new row appears in the list.
	const list = document.getElementById( 'the-list' );
	const addForm = document.getElementById( 'addtag' );
	if ( list && addForm && 'MutationObserver' in window ) {
		new MutationObserver( function ( mutations ) {
			const added = mutations.some( function ( m ) {
				return m.addedNodes.length > 0;
			} );
			if ( added ) {
				addForm.querySelectorAll( '[data-fx-docs-icon-picker]' ).forEach( function ( picker ) {
					setIcon( picker, 0, '' );
				} );
			}
		} ).observe( list, { childList: true } );
	}
}() );
