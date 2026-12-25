<?php
/**
 * Registers the `docs` post type.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Content;

use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * `docs` with the same name, REST base, capabilities and supports as
 * BetterDocs (DISCOVERY.md §2). Permalinks come from the routing layer
 * (Routing\Urls, Routing\Router).
 */
final class PostTypes implements Service {

	public const POST_TYPE = 'fx_doc';

	/**
	 * Settings (docs base for has_archive).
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
		add_action( 'init', array( $this, 'register_post_type' ), 5 );
		add_filter( 'post_updated_messages', array( $this, 'updated_messages' ) );
		add_filter( 'bulk_post_updated_messages', array( $this, 'bulk_messages' ), 10, 2 );
	}

	/**
	 * Registers the post type.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'Docs', 'post type general name', 'flexium-docs' ),
			'singular_name'         => _x( 'Doc', 'post type singular name', 'flexium-docs' ),
			'menu_name'             => \Flexium\Docs\Compat\ParallelMode::active( $this->settings ) ? _x( 'Flexium Docs (test)', 'admin menu', 'flexium-docs' ) : _x( 'Docs', 'admin menu', 'flexium-docs' ),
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
			// URLs come from Routing\Router (one catch-all rule) and Routing\Urls.
			// has_archive only marks the docs root as the post type archive.
			'has_archive'         => \Flexium\Docs\Compat\ParallelMode::base( $this->settings ),
			'rewrite'             => false,
		);

		/**
		 * Filters the `docs` post type arguments.
		 *
		 * @param array<string, mixed> $args register_post_type() arguments.
		 */
		register_post_type( self::POST_TYPE, (array) apply_filters( 'fx_docs_post_type_args', $args ) );
	}

	/**
	 * Notices after saving a doc in the classic editor ("Doc updated."
	 * instead of WordPress's "Post updated.").
	 *
	 * @param array<string, array<int, string|false>> $messages Messages by post type.
	 * @return array<string, array<int, string|false>>
	 */
	public function updated_messages( array $messages ): array {
		$messages[ self::POST_TYPE ] = array(
			0  => '',
			1  => __( 'Doc updated.', 'flexium-docs' ),
			2  => __( 'Custom field updated.', 'flexium-docs' ),
			3  => __( 'Custom field deleted.', 'flexium-docs' ),
			4  => __( 'Doc updated.', 'flexium-docs' ),
			5  => false,
			6  => __( 'Doc published.', 'flexium-docs' ),
			7  => __( 'Doc saved.', 'flexium-docs' ),
			8  => __( 'Doc submitted.', 'flexium-docs' ),
			9  => __( 'Doc scheduled.', 'flexium-docs' ),
			10 => __( 'Doc draft updated.', 'flexium-docs' ),
		);

		return $messages;
	}

	/**
	 * Notices of the docs list after bulk actions ("1 doc moved to the Trash.").
	 *
	 * @param array<string, array<string, string>> $messages Messages by post type.
	 * @param array<string, int>                   $counts   Counts by action.
	 * @return array<string, array<string, string>>
	 */
	public function bulk_messages( array $messages, array $counts ): array {
		// Counts first: the string extractor (wp i18n make-pot) skips _n()
		// calls with a cast expression as the number.
		$n = array();
		foreach ( array( 'updated', 'locked', 'deleted', 'trashed', 'untrashed' ) as $what ) {
			$n[ $what ] = isset( $counts[ $what ] ) ? (int) $counts[ $what ] : 0;
		}
		$messages[ self::POST_TYPE ] = array(
			/* translators: %s: number of docs. */
			'updated'   => _n( '%s doc updated.', '%s docs updated.', $n['updated'], 'flexium-docs' ),
			/* translators: %s: number of docs. */
			'locked'    => _n( '%s doc not updated, somebody is editing it.', '%s docs not updated, somebody is editing them.', $n['locked'], 'flexium-docs' ),
			/* translators: %s: number of docs. */
			'deleted'   => _n( '%s doc permanently deleted.', '%s docs permanently deleted.', $n['deleted'], 'flexium-docs' ),
			/* translators: %s: number of docs. */
			'trashed'   => _n( '%s doc moved to the Trash.', '%s docs moved to the Trash.', $n['trashed'], 'flexium-docs' ),
			/* translators: %s: number of docs. */
			'untrashed' => _n( '%s doc restored from the Trash.', '%s docs restored from the Trash.', $n['untrashed'], 'flexium-docs' ),
		);

		return $messages;
	}
}
