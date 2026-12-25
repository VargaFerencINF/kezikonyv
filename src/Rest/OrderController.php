<?php
/**
 * REST endpoint of the ordering screen.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Rest;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\KbSettings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * POST flexium-docs/v1/order (cookie auth + wp_rest nonce):
 * {
 *   kbs:        [kb_id, …],                       // needs manage_knowledge_base_terms
 *   categories: { "<parent_id>": [term_id, …] },  // siblings in order, needs manage_doc_terms
 *   docs:       { "<category_id>": [post_id, …] } // docs of a category in order, needs manage_doc_terms
 *   groups:     { "<kb_id>:<group index>": [term_id, …] } // categories of a landing group, needs manage_knowledge_base_terms
 * }
 * A landing group only takes a new order of its own categories (same set).
 * Writes only `_fx_docs_order` (terms) and `_fx_docs_docs_order`
 * (categories); ids that do not belong where they are sent are ignored.
 * The category tree cache is flushed by the meta hooks.
 */
final class OrderController implements Service {

	/**
	 * Meta accessor.
	 *
	 * @var Meta
	 */
	private Meta $meta;

	/**
	 * Category tree.
	 *
	 * @var CategoryTree
	 */
	private CategoryTree $tree;

	/**
	 * Per-KB settings (landing groups).
	 *
	 * @var KbSettings
	 */
	private KbSettings $kb_settings;

	/**
	 * Constructor.
	 *
	 * @param Meta         $meta        Meta accessor.
	 * @param CategoryTree $tree        Category tree.
	 * @param KbSettings   $kb_settings Per-KB settings.
	 */
	public function __construct( Meta $meta, CategoryTree $tree, KbSettings $kb_settings ) {
		$this->meta        = $meta;
		$this->tree        = $tree;
		$this->kb_settings = $kb_settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Capability of the ordering screen.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to reorder categories and docs.
		 *
		 * @param string $capability Default manage_doc_terms (editors and admins).
		 */
		return (string) apply_filters( 'fx_docs_order_capability', 'manage_doc_terms' );
	}

	/**
	 * Registers the route.
	 */
	public function routes(): void {
		register_rest_route(
			FeedbackController::NAMESPACE,
			'/order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => static fn(): bool => current_user_can( self::capability() ),
				'args'                => array(
					'kbs'        => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'integer' ),
						'default' => array(),
					),
					'categories' => array(
						'type'    => 'object',
						'default' => array(),
					),
					'docs'       => array(
						'type'    => 'object',
						'default' => array(),
					),
					'groups'     => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Saves the order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		$saved = array(
			'kbs'        => 0,
			'categories' => 0,
			'docs'       => 0,
			'groups'     => 0,
		);

		$kbs = array_map( 'intval', (array) $request['kbs'] );
		if ( array() !== $kbs ) {
			if ( ! current_user_can( 'manage_knowledge_base_terms' ) ) {
				return new WP_Error( 'fx_docs_forbidden', __( 'You are not allowed to reorder knowledge bases.', 'flexium-docs' ), array( 'status' => 403 ) );
			}
			foreach ( array_values( $kbs ) as $position => $kb_id ) {
				$term = get_term( $kb_id, Taxonomies::KB );
				if ( $term instanceof WP_Term ) {
					$this->meta->set_term_order( $kb_id, $position + 1 );
					++$saved['kbs'];
				}
			}
		}

		foreach ( (array) $request['categories'] as $parent_id => $ids ) {
			foreach ( array_values( array_map( 'intval', (array) $ids ) ) as $position => $term_id ) {
				$term = get_term( $term_id, Taxonomies::CATEGORY );
				// A sub-category list only takes children of that parent; "0" holds top-level categories.
				if ( $term instanceof WP_Term && (int) $term->parent === (int) $parent_id ) {
					$this->meta->set_term_order( $term_id, $position + 1 );
					++$saved['categories'];
				}
			}
		}

		foreach ( (array) $request['docs'] as $category_id => $ids ) {
			$category = get_term( (int) $category_id, Taxonomies::CATEGORY );
			if ( ! $category instanceof WP_Term ) {
				continue;
			}
			$in_category = get_objects_in_term( (int) $category_id, Taxonomies::CATEGORY );
			$in_category = is_array( $in_category ) ? array_map( 'intval', $in_category ) : array();
			$ids         = array_values( array_intersect( array_map( 'intval', (array) $ids ), $in_category ) );
			$ids         = self::keep_unlisted( $this->meta->category_docs_order( (int) $category_id ), $ids, $in_category );
			$this->meta->set_category_docs_order( (int) $category_id, $ids );
			$saved['docs'] += count( $ids );
		}

		$groups = (array) $request['groups'];
		if ( array() !== $groups && ! current_user_can( 'manage_knowledge_base_terms' ) ) {
			return new WP_Error( 'fx_docs_forbidden', __( 'You are not allowed to reorder knowledge bases.', 'flexium-docs' ), array( 'status' => 403 ) );
		}
		foreach ( $groups as $key => $ids ) {
			list( $kb_id, $index ) = array_map( 'intval', array_pad( explode( ':', (string) $key ), 2, -1 ) );
			$settings              = $this->kb_settings->get( $kb_id );
			$stored                = (array) ( $settings['landing_groups'] ?? array() );
			$ids                   = array_values( array_map( 'intval', (array) $ids ) );
			if ( ! isset( $stored[ $index ] ) ) {
				continue;
			}
			$current = array_map( 'intval', (array) $stored[ $index ]['term_ids'] );
			// Only a new order of the same categories; others in the group (empty ones) keep their place at the end.
			if ( array() !== array_diff( $ids, $current ) ) {
				continue;
			}
			$stored[ $index ]['term_ids'] = array_values( array_merge( $ids, array_diff( $current, $ids ) ) );
			$this->kb_settings->update( $kb_id, array( 'landing_groups' => $stored ) );
			++$saved['groups'];
		}

		$this->tree->flush();

		/**
		 * Fires after the ordering screen saved.
		 *
		 * @param array{kbs: int, categories: int, docs: int, groups: int} $saved Counts.
		 */
		do_action( 'fx_docs_order_saved', $saved );

		return new WP_REST_Response( array( 'saved' => $saved ), 200 );
	}

	/**
	 * The Order screen lists published docs only: docs of the stored order
	 * that are not in the posted list (drafts, scheduled, private) keep
	 * their place relative to the doc they followed, instead of dropping out
	 * of the order and jumping to the top when they are published.
	 *
	 * @param int[] $stored      Stored order.
	 * @param int[] $posted      Posted order (published docs).
	 * @param int[] $in_category Docs of the category.
	 * @return int[]
	 */
	public static function keep_unlisted( array $stored, array $posted, array $in_category ): array {
		$stored = array_map( 'intval', $stored );
		$result = $posted;
		$prev   = 0;
		foreach ( $stored as $id ) {
			if ( in_array( $id, $posted, true ) ) {
				$prev = $id;
				continue;
			}
			if ( ! in_array( $id, $in_category, true ) || in_array( $id, $result, true ) ) {
				continue;
			}
			$at = 0 === $prev ? 0 : (int) array_search( $prev, $result, true ) + 1;
			array_splice( $result, $at, 0, array( $id ) );
			$prev = $id;
		}

		return array_values( $result );
	}
}
