/**
 * Flexium Docs: image field of the settings page (e.g. the PDF logo).
 * Picks an image from the Media Library (wp.media) into a hidden id input.
 * Markup: SettingsPage::field_row() type "image", hooks via data-fx-docs-*.
 */
( function () {
	'use strict';

	document.querySelectorAll( '[data-fx-docs-image-field]' ).forEach( function ( field ) {
		const input = field.querySelector( '[data-fx-docs-image-input]' );
		const preview = field.querySelector( '[data-fx-docs-image-preview]' );
		const choose = field.querySelector( '[data-fx-docs-image-choose]' );
		const remove = field.querySelector( '[data-fx-docs-image-remove]' );
		let frame = null;

		function set( id, url ) {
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

		choose.addEventListener( 'click', function () {
			if ( ! window.wp || ! window.wp.media ) {
				return;
			}
			if ( ! frame ) {
				frame = window.wp.media( { title: choose.getAttribute( 'data-title' ) || '', library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					const a = frame.state().get( 'selection' ).first().toJSON();
					set( a.id, a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
				} );
			}
			frame.open();
		} );
		remove.addEventListener( 'click', function () {
			set( 0, '' );
			choose.focus();
		} );
	} );
}() );
