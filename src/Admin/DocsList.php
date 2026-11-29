<?php
/**
 * Docs list table: knowledge base and category filters.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * The KB and category columns come from `show_admin_column`. This adds the
 * filter dropdowns above the list. Filtering uses the taxonomies' public
 * query vars, so no query modification is needed.
 */
final class DocsList implements Service {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'restrict_manage_posts', array( $this, 'filters' ), 10, 2 );
		add_filter( 'request', array( $this, 'drop_empty_filters' ) );
	}

	/**
	 * The "All …" options submit 0; drop them so WordPress does not look
	 * for a term with the slug "0".
	 *
	 * @param array<string, mixed> $query_vars Request query vars.
	 * @return array<string, mixed>
	 */
	public function drop_empty_filters( array $query_vars ): array {
		if ( ! is_admin() ) {
			return $query_vars;
		}

		foreach ( array( Taxonomies::KB, Taxonomies::CATEGORY ) as $taxonomy ) {
			if ( isset( $query_vars[ $taxonomy ] ) && in_array( (string) $query_vars[ $taxonomy ], array( '0', '' ), true ) ) {
				unset( $query_vars[ $taxonomy ] );
			}
		}

		return $query_vars;
	}

	/**
	 * Prints the dropdowns.
	 *
	 * @param string $post_type Current post type.
	 * @param string $which     'top' or 'bottom'.
	 */
	public function filters( $post_type, $which = 'top' ): void {
		if ( PostTypes::POST_TYPE !== $post_type || 'top' !== $which ) {
			return;
		}

		$this->dropdown( Taxonomies::KB, __( 'All knowledge bases', 'flexium-docs' ), __( 'Filter by knowledge base', 'flexium-docs' ) );
		$this->dropdown( Taxonomies::CATEGORY, __( 'All categories', 'flexium-docs' ), __( 'Filter by category', 'flexium-docs' ) );
	}

	/**
	 * One taxonomy dropdown, value = term slug (the taxonomy query var).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $all      "All" option label.
	 * @param string $label    Screen reader label.
	 */
	private function dropdown( string $taxonomy, string $all, string $label ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$selected = isset( $_GET[ $taxonomy ] ) ? sanitize_title( wp_unslash( $_GET[ $taxonomy ] ) ) : '';
		$id       = 'fx-docs-filter-' . $taxonomy;

		printf( '<label class="screen-reader-text" for="%1$s">%2$s</label>', esc_attr( $id ), esc_html( $label ) );
		wp_dropdown_categories(
			array(
				'taxonomy'        => $taxonomy,
				'name'            => $taxonomy,
				'id'              => $id,
				'value_field'     => 'slug',
				'selected'        => $selected,
				'show_option_all' => $all,
				'hide_empty'      => false,
				'hierarchical'    => true,
				'show_count'      => true,
				'orderby'         => 'name',
				'hide_if_empty'   => true,
			)
		);
	}
}
