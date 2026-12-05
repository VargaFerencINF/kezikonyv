<?php
/**
 * Admin notice of the parallel (test) mode.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Compat\ParallelMode;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Tells editors on the docs screens (and admins on the dashboard and the
 * plugins screen) that the docs run in parallel mode under the test base,
 * and how to switch to the real addresses.
 */
final class ParallelNotice implements Service {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Prints the notice.
	 */
	public function render(): void {
		if ( ! ParallelMode::active( $this->settings ) || ! current_user_can( 'edit_docs' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return;
		}
		$docs_screen = PostTypes::POST_TYPE === $screen->post_type || in_array( $screen->taxonomy, array( Taxonomies::CATEGORY, Taxonomies::TAG, Taxonomies::KB ), true );
		if ( ! $docs_screen && ! ( in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) && current_user_can( 'manage_options' ) ) ) {
			return;
		}

		$base = ParallelMode::base( $this->settings );
		$url  = home_url( '/' . $base . '/' );
		$text = ParallelMode::forced()
			/* translators: %s: test address of the docs. */
			? __( 'Flexium Docs runs in parallel (test) mode next to BetterDocs: the docs are at %s, not indexed, and BetterDocs keeps its addresses and content. After BetterDocs is removed, turn off parallel mode in Flexium Docs (test) → Settings to move the docs to the real addresses.', 'flexium-docs' )
			/* translators: %s: test address of the docs. */
			: __( 'Flexium Docs runs in parallel (test) mode: the docs are at %s and not indexed. Turn off parallel mode in Flexium Docs (test) → Settings to move them to the real addresses.', 'flexium-docs' );

		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			wp_kses(
				sprintf( esc_html( $text ), '<a href="' . esc_url( $url ) . '"><code>/' . esc_html( $base ) . '/</code></a>' ),
				array(
					'a'    => array( 'href' => true ),
					'code' => array(),
				)
			)
		);
	}
}
