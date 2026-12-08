<?php
/**
 * REST: the landing page editor (Docs → Landing page).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Rest;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Front\IconLibrary;
use Flexium\Docs\Front\Icons;
use Flexium\Docs\Settings\KbSettings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * POST /flexium-docs/v1/landing/{kb}: icon-set icons of categories
 * (`category_icons`: { term id: 'lucide:name' | '' }), tabs (landing groups: label, icon,
 * ordered top-level categories), header image and design (`layout`) of a
 * KB home, in one request. Capability: managing KB terms (editors and admins by default).
 *
 * POST /flexium-docs/v1/landing/{kb}/category: creates a top-level category
 * in the KB (name, optional description). Capability: editing doc terms.
 */
final class LandingController implements Service {

	/**
	 * Per-KB settings.
	 *
	 * @var KbSettings
	 */
	private KbSettings $kb_settings;

	/**
	 * Category tree.
	 *
	 * @var CategoryTree
	 */
	private CategoryTree $tree;

	/**
	 * Meta accessor.
	 *
	 * @var Meta
	 */
	private Meta $meta;

	/**
	 * Constructor.
	 *
	 * @param KbSettings   $kb_settings Per-KB settings.
	 * @param CategoryTree $tree        Category tree.
	 * @param Meta         $meta        Meta accessor.
	 */
	public function __construct( KbSettings $kb_settings, CategoryTree $tree, Meta $meta ) {
		$this->kb_settings = $kb_settings;
		$this->tree        = $tree;
		$this->meta        = $meta;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Capability of the landing editor (tabs, order, header image).
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed for the landing page editor.
		 *
		 * @param string $capability Default 'manage_knowledge_base_terms' (editors and admins).
		 */
		return (string) apply_filters( 'fx_docs_landing_capability', 'manage_knowledge_base_terms' );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		register_rest_route(
			FeedbackController::NAMESPACE,
			'/landing/(?P<kb>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => static fn(): bool => current_user_can( self::capability() ),
				'args'                => array(
					'groups'         => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array(
							'type'       => 'object',
							'properties' => array(
								'label'    => array( 'type' => 'string' ),
								'icon'     => array( 'type' => 'string' ),
								'term_ids' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'integer' ),
								),
							),
						),
					),
					'hero_image_id'  => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
					'layout'         => array(
						'type' => 'string',
						'enum' => KbSettings::LAYOUTS,
					),
					'category_icons' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'string' ),
					),
				),
			)
		);
		register_rest_route(
			FeedbackController::NAMESPACE,
			'/landing/(?P<kb>\d+)/category',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_category' ),
				'permission_callback' => static fn(): bool => current_user_can( (string) get_taxonomy( Taxonomies::CATEGORY )->cap->edit_terms ) && current_user_can( self::capability() ),
				'args'                => array(
					'name'        => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
						'maxLength' => 200,
					),
					'description' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Saves the tabs and the header image.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		$kb = $this->kb( (int) $request['kb'] );
		if ( null === $kb ) {
			return new WP_Error( 'fx_docs_landing_kb', __( 'Unknown knowledge base.', 'flexium-docs' ), array( 'status' => 404 ) );
		}

		// Only the KB's own top-level categories; the rest is ignored.
		$allowed = array_map( 'intval', wp_list_pluck( $this->tree->kb_tree( $kb ), 'id' ) );
		$groups  = array();
		foreach ( (array) $request['groups'] as $group ) {
			$group    = (array) $group;
			$groups[] = array(
				'label'    => (string) ( $group['label'] ?? '' ),
				'icon'     => (string) ( $group['icon'] ?? '' ),
				'term_ids' => array_values( array_intersect( array_map( 'intval', (array) ( $group['term_ids'] ?? array() ) ), $allowed ) ),
			);
		}
		$values = array( 'landing_groups' => $groups );
		if ( null !== $request['hero_image_id'] ) {
			$image                   = (int) $request['hero_image_id'];
			$values['hero_image_id'] = ( $image > 0 && 'attachment' === get_post_type( $image ) ) ? $image : 0;
		}
		if ( null !== $request['layout'] ) {
			$values['layout'] = (string) $request['layout'];
		}
		$this->kb_settings->update( $kb, $values );

		// Icon-set icons of the KB's categories ('' = back to the image icon).
		if ( is_array( $request['category_icons'] ) && current_user_can( (string) get_taxonomy( Taxonomies::CATEGORY )->cap->edit_terms ) ) {
			foreach ( $request['category_icons'] as $term_id => $icon ) {
				if ( in_array( (int) $term_id, $allowed, true ) && current_user_can( 'edit_term', (int) $term_id ) ) {
					$this->meta->set_category_icon( (int) $term_id, IconLibrary::sanitize( (string) $icon ) );
				}
			}
			$this->tree->flush();
		}

		/**
		 * Fires after the landing page editor saved a KB home.
		 *
		 * @param WP_Term              $kb     KB.
		 * @param array<string, mixed> $values Saved values.
		 */
		do_action( 'fx_docs_landing_saved', $kb, $values );

		$saved = $this->kb_settings->get( $kb );

		return new WP_REST_Response(
			array(
				'groups'        => $saved['landing_groups'],
				'hero_image_id' => (int) $saved['hero_image_id'],
				'layout'        => (string) $saved['layout'],
			)
		);
	}

	/**
	 * Creates a top-level category in the KB.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_category( WP_REST_Request $request ) {
		$kb = $this->kb( (int) $request['kb'] );
		if ( null === $kb ) {
			return new WP_Error( 'fx_docs_landing_kb', __( 'Unknown knowledge base.', 'flexium-docs' ), array( 'status' => 404 ) );
		}
		$name = sanitize_text_field( (string) $request['name'] );
		if ( '' === $name ) {
			return new WP_Error( 'fx_docs_landing_name', __( 'The category needs a name.', 'flexium-docs' ), array( 'status' => 400 ) );
		}

		$result = wp_insert_term( $name, Taxonomies::CATEGORY, array( 'description' => wp_kses_post( (string) $request['description'] ) ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		$id = (int) $result['term_id'];
		$this->meta->set_category_kb( $id, $kb->term_id );
		$this->tree->flush();

		return new WP_REST_Response( self::category_data( $id ), 201 );
	}

	/**
	 * Editor data of one category.
	 *
	 * @param int $term_id Category id.
	 * @return array<string, mixed>
	 */
	public static function category_data( int $term_id ): array {
		$term  = get_term( $term_id, Taxonomies::CATEGORY );
		$node  = fx_docs()->tree()->node( $term_id );
		$icon  = (int) ( $node['icon_id'] ?? 0 );
		$glyph = (string) ( $node['icon'] ?? '' );
		$edit  = $term instanceof WP_Term ? get_edit_term_link( $term, Taxonomies::CATEGORY ) : '';

		return array(
			'id'       => $term_id,
			// Plain text for the editor script (term names are stored with `&amp;`).
			'name'     => $term instanceof WP_Term ? wp_specialchars_decode( $term->name, ENT_QUOTES ) : '',
			'count'    => (int) ( $node['total'] ?? 0 ),
			'icon'     => $icon ? (string) wp_get_attachment_image_url( $icon, 'thumbnail' ) : '',
			'glyph'    => $glyph,
			'glyphSvg' => '' !== $glyph ? Icons::svg( $glyph, 20 ) : '',
			'edit'     => is_string( $edit ) ? $edit : '',
		);
	}

	/**
	 * A KB term by id.
	 *
	 * @param int $id Term id.
	 */
	private function kb( int $id ): ?WP_Term {
		$term = get_term( $id, Taxonomies::KB );

		return $term instanceof WP_Term ? $term : null;
	}
}
