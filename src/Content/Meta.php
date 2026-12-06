<?php
/**
 * Term and post meta of the docs data model.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Content;

use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Front\IconLibrary;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the relations stored in meta.
 *
 * Decision (Phase 3, DISCOVERY.md §4.1): Flexium Docs **writes only its own
 * `_fx_docs_*` keys** and never modifies BetterDocs keys. Reads use our key
 * when it exists (metadata_exists, so an explicit 0 = "none" is respected) and
 * fall back to the BetterDocs key otherwise. Imported BetterDocs data works
 * right away; the first save in our admin copies the value into our key.
 *
 * | Relation                    | Our key (type)                          | BetterDocs fallback                              |
 * |-----------------------------|-----------------------------------------|--------------------------------------------------|
 * | category → KB               | `_fx_docs_kb` term meta (KB term id)    | `doc_category_knowledge_base` (array of KB slugs) |
 * | category order              | `_fx_docs_order` term meta (int)        | `doc_category_order`                             |
 * | category icon               | `_fx_docs_icon_id` term meta (att. id)  | `doc_category_image-id`                          |
 * | category icon (icon set)    | `_fx_docs_icon` term meta (`lucide:x`)  | none (wins over the image when set)              |
 * | doc order inside a category | `_fx_docs_docs_order` term meta (int[]) | `_docs_order` (comma separated ids)              |
 * | KB order                    | `_fx_docs_order` term meta (int)        | `kb_order`                                       |
 * | doc → URL category          | `_fx_docs_url_category` post meta (id)  | none (computed, see Relations)                   |
 *
 * One KB per category: the old site never had more than one (§4.1).
 */
final class Meta implements Service {

	public const CATEGORY_KB      = '_fx_docs_kb';
	public const ORDER            = '_fx_docs_order';
	public const ICON_ID          = '_fx_docs_icon_id';
	public const ICON             = '_fx_docs_icon';
	public const DOCS_ORDER       = '_fx_docs_docs_order';
	public const DOC_URL_CATEGORY = '_fx_docs_url_category';

	public const BD_CATEGORY_KB = 'doc_category_knowledge_base';
	public const BD_CAT_ORDER   = 'doc_category_order';
	public const BD_ICON_ID     = 'doc_category_image-id';
	public const BD_DOCS_ORDER  = '_docs_order';
	public const BD_KB_ORDER    = 'kb_order';

	/**
	 * Meta keys that affect the category tree (ours and BetterDocs').
	 */
	public const TREE_KEYS = array(
		self::CATEGORY_KB,
		self::ORDER,
		self::ICON_ID,
		self::ICON,
		self::DOCS_ORDER,
		self::BD_CATEGORY_KB,
		self::BD_CAT_ORDER,
		self::BD_ICON_ID,
		self::BD_DOCS_ORDER,
		self::BD_KB_ORDER,
	);

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ), 6 );
	}

	/**
	 * Registers our keys (types, sanitizing, REST visibility for editors).
	 */
	public function register_meta(): void {
		$term_auth = static fn( $allowed, $meta_key, $term_id ): bool => current_user_can( 'edit_term', (int) $term_id );
		$post_auth = static fn( $allowed, $meta_key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id );

		$int = array(
			'type'              => 'integer',
			'single'            => true,
			'sanitize_callback' => 'absint',
			'show_in_rest'      => true,
			'auth_callback'     => $term_auth,
		);

		register_term_meta( Taxonomies::CATEGORY, self::CATEGORY_KB, $int );
		register_term_meta( Taxonomies::CATEGORY, self::ICON_ID, $int );
		register_term_meta(
			Taxonomies::CATEGORY,
			self::ICON,
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => array( IconLibrary::class, 'sanitize' ),
				'show_in_rest'      => true,
				'auth_callback'     => $term_auth,
			)
		);
		// Not the native intval(): sanitize_meta passes 4 arguments, which PHP 8
		// rejects for internal functions (ArgumentCountError).
		$signed = array_merge( $int, array( 'sanitize_callback' => static fn( $value ): int => (int) $value ) );
		register_term_meta( Taxonomies::CATEGORY, self::ORDER, $signed );
		register_term_meta( Taxonomies::KB, self::ORDER, $signed );
		register_term_meta(
			Taxonomies::CATEGORY,
			self::DOCS_ORDER,
			array(
				'type'              => 'array',
				'single'            => true,
				'sanitize_callback' => array( self::class, 'sanitize_id_list' ),
				'auth_callback'     => $term_auth,
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			)
		);
		register_post_meta(
			PostTypes::POST_TYPE,
			self::DOC_URL_CATEGORY,
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'auth_callback'     => $post_auth,
			)
		);
	}

	/**
	 * Positive unique integers, order kept. Accepts arrays or CSV strings.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public static function sanitize_id_list( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		return is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ) : array();
	}

	/*
	 * ------------------------------------------------------------------
	 * Category → KB
	 * ------------------------------------------------------------------
	 */

	/**
	 * Explicit KB of a category (no inheritance), or null.
	 *
	 * @param int $category_id doc_category term id.
	 */
	public function category_kb( int $category_id ): ?WP_Term {
		if ( metadata_exists( 'term', $category_id, self::CATEGORY_KB ) ) {
			return $this->kb_term( (int) get_term_meta( $category_id, self::CATEGORY_KB, true ) );
		}

		$slugs = get_term_meta( $category_id, self::BD_CATEGORY_KB, true );
		foreach ( (array) $slugs as $slug ) {
			if ( is_string( $slug ) && '' !== $slug ) {
				$term = get_term_by( 'slug', $slug, Taxonomies::KB );
				if ( $term instanceof WP_Term ) {
					return $term;
				}
			}
		}

		return null;
	}

	/**
	 * Sets (or clears with 0) the KB of a category. Writes our key only.
	 *
	 * @param int $category_id doc_category term id.
	 * @param int $kb_id       knowledge_base term id, 0 = no KB.
	 */
	public function set_category_kb( int $category_id, int $kb_id ): void {
		$kb_id = null !== $this->kb_term( $kb_id ) ? $kb_id : 0;
		update_term_meta( $category_id, self::CATEGORY_KB, $kb_id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Order
	 * ------------------------------------------------------------------
	 */

	/**
	 * Manual order of a category or KB term (ASC). 0 when unset.
	 *
	 * @param WP_Term $term doc_category or knowledge_base term.
	 */
	public function term_order( WP_Term $term ): int {
		if ( metadata_exists( 'term', $term->term_id, self::ORDER ) ) {
			return (int) get_term_meta( $term->term_id, self::ORDER, true );
		}

		$fallback = Taxonomies::KB === $term->taxonomy ? self::BD_KB_ORDER : self::BD_CAT_ORDER;

		return (int) get_term_meta( $term->term_id, $fallback, true );
	}

	/**
	 * Sets the manual order of a category or KB term.
	 *
	 * @param int $term_id Term id.
	 * @param int $order   Order value.
	 */
	public function set_term_order( int $term_id, int $order ): void {
		update_term_meta( $term_id, self::ORDER, $order );
	}

	/**
	 * Saved order of docs inside a category (may contain ids that are no
	 * longer in the category; CategoryTree filters them).
	 *
	 * @param int $category_id doc_category term id.
	 * @return int[]
	 */
	public function category_docs_order( int $category_id ): array {
		if ( metadata_exists( 'term', $category_id, self::DOCS_ORDER ) ) {
			return self::sanitize_id_list( get_term_meta( $category_id, self::DOCS_ORDER, true ) );
		}

		return self::sanitize_id_list( (string) get_term_meta( $category_id, self::BD_DOCS_ORDER, true ) );
	}

	/**
	 * Sets the order of docs inside a category.
	 *
	 * @param int   $category_id doc_category term id.
	 * @param int[] $doc_ids     Doc ids in order.
	 */
	public function set_category_docs_order( int $category_id, array $doc_ids ): void {
		update_term_meta( $category_id, self::DOCS_ORDER, self::sanitize_id_list( $doc_ids ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Icon
	 * ------------------------------------------------------------------
	 */

	/**
	 * Attachment id of the category icon, 0 when none.
	 *
	 * @param int $category_id doc_category term id.
	 */
	public function category_icon_id( int $category_id ): int {
		$key = metadata_exists( 'term', $category_id, self::ICON_ID ) ? self::ICON_ID : self::BD_ICON_ID;
		$id  = absint( get_term_meta( $category_id, $key, true ) );

		return ( $id && 'attachment' === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * Sets (or clears with 0) the category icon.
	 *
	 * @param int $category_id   doc_category term id.
	 * @param int $attachment_id Attachment id, 0 = none.
	 */
	public function set_category_icon_id( int $category_id, int $attachment_id ): void {
		$attachment_id = ( $attachment_id && 'attachment' === get_post_type( $attachment_id ) ) ? $attachment_id : 0;
		update_term_meta( $category_id, self::ICON_ID, $attachment_id );
	}

	/**
	 * Icon of the category from the icon set (`lucide:truck`), '' when none.
	 * It wins over the image icon (category_icon_id()).
	 *
	 * @param int $category_id doc_category term id.
	 */
	public function category_icon( int $category_id ): string {
		$value = (string) get_term_meta( $category_id, self::ICON, true );

		return IconLibrary::exists( $value ) ? $value : '';
	}

	/**
	 * Sets (or clears with '') the icon-set icon of a category. Choosing one
	 * also clears the image icon, so the two never compete.
	 *
	 * @param int    $category_id doc_category term id.
	 * @param string $icon        `lucide:name` or ''.
	 */
	public function set_category_icon( int $category_id, string $icon ): void {
		$icon = IconLibrary::exists( $icon ) ? $icon : '';
		if ( '' === $icon ) {
			delete_term_meta( $category_id, self::ICON );
			return;
		}
		update_term_meta( $category_id, self::ICON, $icon );
		update_term_meta( $category_id, self::ICON_ID, 0 );
	}

	/*
	 * ------------------------------------------------------------------
	 * Doc → URL category
	 * ------------------------------------------------------------------
	 */

	/**
	 * Stored URL category of a doc, 0 when unset.
	 *
	 * @param int $doc_id Doc post id.
	 */
	public function doc_url_category_id( int $doc_id ): int {
		return absint( get_post_meta( $doc_id, self::DOC_URL_CATEGORY, true ) );
	}

	/**
	 * Freezes the URL category of a doc.
	 *
	 * @param int $doc_id      Doc post id.
	 * @param int $category_id doc_category term id, 0 removes the freeze.
	 */
	public function set_doc_url_category_id( int $doc_id, int $category_id ): void {
		if ( 0 === $category_id ) {
			delete_post_meta( $doc_id, self::DOC_URL_CATEGORY );
			return;
		}
		update_post_meta( $doc_id, self::DOC_URL_CATEGORY, $category_id );
	}

	/**
	 * A knowledge_base term by id, or null.
	 *
	 * @param int $kb_id Term id.
	 */
	private function kb_term( int $kb_id ): ?WP_Term {
		if ( $kb_id <= 0 ) {
			return null;
		}
		$term = get_term( $kb_id, Taxonomies::KB );

		return $term instanceof WP_Term ? $term : null;
	}
}
