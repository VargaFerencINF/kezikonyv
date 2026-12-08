<?php
/**
 * Admin icon picker assets (D4).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Front\IconLibrary;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues assets/js/admin-icon-picker.js (window.fxDocsIconPicker) with its
 * data URL and texts. Called by the screens that use it: the category screens
 * (TermFields) and the landing page editor (LandingEditor).
 */
final class IconPicker {

	public const HANDLE = 'fx-docs-admin-icon-picker';

	/**
	 * Enqueues the picker script and the admin styles.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_script( self::HANDLE, FX_DOCS_URL . 'assets/js/admin-icon-picker.js', array(), FX_DOCS_VERSION, array( 'strategy' => 'defer' ) );
		wp_localize_script(
			self::HANDLE,
			'fxDocsIconPickerData',
			array(
				'url'  => IconLibrary::picker_url(),
				'l10n' => array(
					'title'       => __( 'Choose an icon', 'flexium-docs' ),
					'close'       => __( 'Close', 'flexium-docs' ),
					'cancel'      => __( 'Cancel', 'flexium-docs' ),
					'search'      => __( 'Search icons', 'flexium-docs' ),
					'placeholder' => __( 'Search, e.g. warehouse, invoice, truck', 'flexium-docs' ),
					'sets'        => __( 'Icon sets', 'flexium-docs' ),
					/* translators: %d: number of icons. */
					'site'        => __( 'Used on the website (%d)', 'flexium-docs' ),
					/* translators: %d: number of icons. */
					'own'         => __( 'Flexium icons (%d)', 'flexium-docs' ),
					/* translators: %d: number of icons. */
					'all'         => __( 'All icons (%d)', 'flexium-docs' ),
					'onSite'      => __( 'used on the website', 'flexium-docs' ),
					'icons'       => __( 'Icons', 'flexium-docs' ),
					'more'        => __( 'Show more icons', 'flexium-docs' ),
					/* translators: %d: number of icons found. */
					'found'       => __( '%d icons found.', 'flexium-docs' ),
					'none'        => __( 'No icon found. Try another word, in Hungarian or English.', 'flexium-docs' ),
					'loading'     => __( 'Loading the icons…', 'flexium-docs' ),
					'error'       => __( 'The icons could not be loaded. Reload the page and try again.', 'flexium-docs' ),
					'note'        => __( 'Flexium: own icons for our topics. Lucide: the set of the website pages. Tabler: more icons in the same style. Marked: used on the website.', 'flexium-docs' ),
					'setNames'    => array(
						'flexium' => __( 'Flexium', 'flexium-docs' ),
						'lucide'  => 'Lucide',
						'tabler'  => 'Tabler',
					),
				),
			)
		);
	}
}
