<?php
/**
 * Gutenberg blocks.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Blocks;

use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Front\Shortcodes;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Two dynamic blocks (no build step; editor script in assets/js/blocks.js):
 * - flexium-docs/search        = [fx_docs_search]
 * - flexium-docs/category-grid = [fx_docs_category_grid]
 * They render through the shortcodes, so markup, assets and templates are
 * the same. The editor shows a server-side preview with the docs CSS.
 * Off with the `blocks` setting (existing blocks then render nothing).
 */
final class Blocks implements Service {

	/**
	 * Native shortcodes.
	 *
	 * @var Shortcodes
	 */
	private Shortcodes $shortcodes;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Shortcodes $shortcodes Native shortcodes.
	 * @param Settings   $settings   Global settings.
	 */
	public function __construct( Shortcodes $shortcodes, Settings $settings ) {
		$this->shortcodes = $shortcodes;
		$this->settings   = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Whether the blocks are on.
	 */
	public function enabled(): bool {
		return (bool) $this->settings->get( 'blocks', true );
	}

	/**
	 * Registers the editor assets and both blocks.
	 */
	public function register_blocks(): void {
		if ( ! $this->enabled() || ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'fx-docs-blocks-editor',
			FX_DOCS_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'wp-data', 'wp-core-data' ),
			FX_DOCS_VERSION,
			true
		);
		wp_set_script_translations( 'fx-docs-blocks-editor', 'flexium-docs', FX_DOCS_DIR . 'languages' );
		wp_add_inline_script( 'fx-docs-blocks-editor', 'window.fxDocsBlocks=' . wp_json_encode( array( 'kbTaxonomy' => \Flexium\Docs\Content\Taxonomies::KB ) ) . ';', 'before' );

		$deps = array();
		if ( $this->settings->get( 'load_font', true ) ) {
			wp_register_style( 'fx-docs-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts URL is versioned by its query.
			$deps[] = 'fx-docs-font';
		}
		wp_register_style( 'fx-docs-blocks-editor', FX_DOCS_URL . 'assets/css/fx-docs.css', $deps, FX_DOCS_VERSION );

		register_block_type(
			FX_DOCS_DIR . 'blocks/search',
			array( 'render_callback' => array( $this, 'render_search' ) )
		);
		register_block_type(
			FX_DOCS_DIR . 'blocks/category-grid',
			array( 'render_callback' => array( $this, 'render_category_grid' ) )
		);
	}

	/**
	 * Search block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_search( $attributes ): string {
		$attributes = (array) $attributes;

		return $this->wrap(
			$this->shortcodes->search(
				array(
					'kb'          => (string) ( $attributes['kb'] ?? '' ),
					'placeholder' => (string) ( $attributes['placeholder'] ?? '' ),
				)
			)
		);
	}

	/**
	 * Category grid block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_category_grid( $attributes ): string {
		$attributes = (array) $attributes;
		$bool       = static fn( string $key ): string => ! isset( $attributes[ $key ] ) || ! empty( $attributes[ $key ] ) ? 'true' : 'false';
		$limit      = (int) ( $attributes['limit'] ?? 0 );

		return $this->wrap(
			$this->shortcodes->category_grid(
				array(
					'kb'         => (string) ( $attributes['kb'] ?? '' ),
					'terms'      => (string) ( $attributes['terms'] ?? '' ),
					'columns'    => (string) max( 1, min( 4, (int) ( $attributes['columns'] ?? 3 ) ) ),
					'show_count' => $bool( 'showCount' ),
					'show_icon'  => $bool( 'showIcon' ),
					'nested'     => $bool( 'nested' ),
					'show_docs'  => $bool( 'showDocs' ),
					'limit'      => $limit > 0 ? (string) $limit : '',
					'title_tag'  => (string) ( $attributes['titleTag'] ?? 'h3' ),
				)
			)
		);
	}

	/**
	 * Block wrapper (alignment, custom class) around the component.
	 *
	 * @param string $html Component HTML.
	 */
	private function wrap( string $html ): string {
		if ( '' === $html ) {
			return '';
		}

		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}
}
