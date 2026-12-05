<?php
/**
 * Registers doc_category, doc_tag and knowledge_base.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Content;

use Flexium\Docs\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Same names, REST bases, hierarchy and capabilities as BetterDocs + Pro
 * (DISCOVERY.md §2). All three are hierarchical, as on the old site.
 * Rewrite rules come from the routing layer (Phase 4).
 */
final class Taxonomies implements Service {

	public const CATEGORY = 'fx_doc_category';
	public const TAG      = 'fx_doc_tag';
	public const KB       = 'fx_knowledge_base';

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_taxonomies' ), 4 );
	}

	/**
	 * Registers the taxonomies. Runs before the post type (priority 4 vs 5),
	 * like core does for its own objects.
	 */
	public function register_taxonomies(): void {
		$common = array(
			'public'             => true,
			'publicly_queryable' => true,
			'hierarchical'       => true,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_admin_column'  => true,
			'show_in_rest'       => true,
			'show_tagcloud'      => false,
			'rewrite'            => false,
		);

		$taxonomies = array(
			self::KB       => array_merge(
				$common,
				array(
					'labels'       => array(
						'name'              => _x( 'Knowledge Bases', 'taxonomy general name', 'flexium-docs' ),
						'singular_name'     => _x( 'Knowledge Base', 'taxonomy singular name', 'flexium-docs' ),
						'menu_name'         => __( 'Knowledge Bases', 'flexium-docs' ),
						'all_items'         => __( 'All Knowledge Bases', 'flexium-docs' ),
						'edit_item'         => __( 'Edit Knowledge Base', 'flexium-docs' ),
						'view_item'         => __( 'View Knowledge Base', 'flexium-docs' ),
						'update_item'       => __( 'Update Knowledge Base', 'flexium-docs' ),
						'add_new_item'      => __( 'Add New Knowledge Base', 'flexium-docs' ),
						'new_item_name'     => __( 'New Knowledge Base Name', 'flexium-docs' ),
						'search_items'      => __( 'Search Knowledge Bases', 'flexium-docs' ),
						'not_found'         => __( 'No knowledge bases found.', 'flexium-docs' ),
						'parent_item'       => __( 'Parent Knowledge Base', 'flexium-docs' ),
						'parent_item_colon' => __( 'Parent Knowledge Base:', 'flexium-docs' ),
						'back_to_items'     => __( '&larr; Go to Knowledge Bases', 'flexium-docs' ),
					),
					'rest_base'    => self::KB,
					'query_var'    => self::KB,
					'capabilities' => Capabilities::kb_term_caps(),
				)
			),
			self::CATEGORY => array_merge(
				$common,
				array(
					'labels'       => array(
						'name'              => _x( 'Doc Categories', 'taxonomy general name', 'flexium-docs' ),
						'singular_name'     => _x( 'Doc Category', 'taxonomy singular name', 'flexium-docs' ),
						'menu_name'         => __( 'Categories', 'flexium-docs' ),
						'all_items'         => __( 'All Categories', 'flexium-docs' ),
						'edit_item'         => __( 'Edit Category', 'flexium-docs' ),
						'view_item'         => __( 'View Category', 'flexium-docs' ),
						'update_item'       => __( 'Update Category', 'flexium-docs' ),
						'add_new_item'      => __( 'Add New Category', 'flexium-docs' ),
						'new_item_name'     => __( 'New Category Name', 'flexium-docs' ),
						'search_items'      => __( 'Search Categories', 'flexium-docs' ),
						'not_found'         => __( 'No categories found.', 'flexium-docs' ),
						'parent_item'       => __( 'Parent Category', 'flexium-docs' ),
						'parent_item_colon' => __( 'Parent Category:', 'flexium-docs' ),
						'back_to_items'     => __( '&larr; Go to Categories', 'flexium-docs' ),
					),
					'rest_base'    => self::CATEGORY,
					'query_var'    => self::CATEGORY,
					'capabilities' => Capabilities::doc_term_caps(),
				)
			),
			self::TAG      => array_merge(
				$common,
				array(
					'labels'                => array(
						'name'          => _x( 'Doc Tags', 'taxonomy general name', 'flexium-docs' ),
						'singular_name' => _x( 'Doc Tag', 'taxonomy singular name', 'flexium-docs' ),
						'menu_name'     => __( 'Tags', 'flexium-docs' ),
						'all_items'     => __( 'All Tags', 'flexium-docs' ),
						'edit_item'     => __( 'Edit Tag', 'flexium-docs' ),
						'view_item'     => __( 'View Tag', 'flexium-docs' ),
						'update_item'   => __( 'Update Tag', 'flexium-docs' ),
						'add_new_item'  => __( 'Add New Tag', 'flexium-docs' ),
						'new_item_name' => __( 'New Tag Name', 'flexium-docs' ),
						'search_items'  => __( 'Search Tags', 'flexium-docs' ),
						'not_found'     => __( 'No tags found.', 'flexium-docs' ),
						'back_to_items' => __( '&larr; Go to Tags', 'flexium-docs' ),
					),
					'rest_base'             => self::TAG,
					'query_var'             => self::TAG,
					'capabilities'          => Capabilities::doc_term_caps(),
					'update_count_callback' => '_update_post_term_count',
				)
			),
		);

		foreach ( $taxonomies as $taxonomy => $args ) {
			/**
			 * Filters the arguments of one docs taxonomy.
			 *
			 * @param array<string, mixed> $args     register_taxonomy() arguments.
			 * @param string               $taxonomy doc_category, doc_tag or knowledge_base.
			 */
			register_taxonomy( $taxonomy, array( PostTypes::POST_TYPE ), (array) apply_filters( 'fx_docs_taxonomy_args', $args, $taxonomy ) );
		}
	}
}
