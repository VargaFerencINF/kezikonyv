<?php
/**
 * Registers the `docs` post type.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Content;

use Flexium\Docs\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * `docs` with the same name, REST base, capabilities and supports as
 * BetterDocs (DISCOVERY.md §2). Permalinks are added by the routing layer
 * (Phase 4); until then docs resolve through the `docs` query var.
 */
final class PostTypes implements Service {

	public const POST_TYPE = 'docs';

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 5 );
	}

	/**
	 * Registers the post type.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'Docs', 'post type general name', 'flexium-docs' ),
			'singular_name'         => _x( 'Doc', 'post type singular name', 'flexium-docs' ),
			'menu_name'             => _x( 'Docs', 'admin menu', 'flexium-docs' ),
			'name_admin_bar'        => _x( 'Doc', 'add new on admin bar', 'flexium-docs' ),
			'add_new'               => __( 'Add New', 'flexium-docs' ),
			'add_new_item'          => __( 'Add New Doc', 'flexium-docs' ),
			'new_item'              => __( 'New Doc', 'flexium-docs' ),
			'edit_item'             => __( 'Edit Doc', 'flexium-docs' ),
			'view_item'             => __( 'View Doc', 'flexium-docs' ),
			'view_items'            => __( 'View Docs', 'flexium-docs' ),
			'all_items'             => __( 'All Docs', 'flexium-docs' ),
			'search_items'          => __( 'Search Docs', 'flexium-docs' ),
			'not_found'             => __( 'No docs found.', 'flexium-docs' ),
			'not_found_in_trash'    => __( 'No docs found in Trash.', 'flexium-docs' ),
			'archives'              => __( 'Doc Archives', 'flexium-docs' ),
			'attributes'            => __( 'Doc Attributes', 'flexium-docs' ),
			'insert_into_item'      => __( 'Insert into doc', 'flexium-docs' ),
			'uploaded_to_this_item' => __( 'Uploaded to this doc', 'flexium-docs' ),
			'filter_items_list'     => __( 'Filter docs list', 'flexium-docs' ),
			'items_list_navigation' => __( 'Docs list navigation', 'flexium-docs' ),
			'items_list'            => __( 'Docs list', 'flexium-docs' ),
			'item_published'        => __( 'Doc published.', 'flexium-docs' ),
			'item_updated'          => __( 'Doc updated.', 'flexium-docs' ),
		);

		$args = array(
			'labels'              => $labels,
			'description'         => __( 'Documentation articles of the knowledge bases.', 'flexium-docs' ),
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_admin_bar'   => true,
			'menu_position'       => 25,
			'menu_icon'           => 'dashicons-book-alt',
			'query_var'           => self::POST_TYPE,
			'capability_type'     => array( 'doc', 'docs' ),
			'map_meta_cap'        => true,
			'capabilities'        => Capabilities::post_type_caps(),
			'hierarchical'        => false,
			'show_in_rest'        => true,
			'rest_base'           => self::POST_TYPE,
			'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'revisions', 'custom-fields', 'comments' ),
			'taxonomies'          => array( Taxonomies::CATEGORY, Taxonomies::TAG, Taxonomies::KB ),
			// Set by the routing layer (Phase 4).
			'has_archive'         => false,
			'rewrite'             => false,
		);

		/**
		 * Filters the `docs` post type arguments.
		 *
		 * @param array<string, mixed> $args register_post_type() arguments.
		 */
		register_post_type( self::POST_TYPE, (array) apply_filters( 'fx_docs_post_type_args', $args ) );
	}
}
