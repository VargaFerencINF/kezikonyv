<?php
/**
 * Doc ↔ category ↔ knowledge base resolution.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Content;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Rules (the doc/URL-category part follows the old site, DISCOVERY.md §5.3-5.4):
 *
 * - A doc's KB is its own `knowledge_base` term. Only when it has none, the KB
 *   of its URL category (walking up the parents) is used.
 * - A doc's URL category is the frozen `_fx_docs_url_category` when it is
 *   still one of the doc's categories; otherwise the first category by name
 *   (database collation, like BetterDocs' wp_get_object_terms default), ties
 *   broken by the lowest term id.
 * - A category's KB: explicit, or inherited from its parents (`$inherit`);
 *   URLs use the inherited KB, falling back to the default (first) KB.
 */
final class Relations {

	/**
	 * Meta accessor.
	 *
	 * @var Meta
	 */
	private Meta $meta;

	/**
	 * Constructor.
	 *
	 * @param Meta $meta Meta accessor.
	 */
	public function __construct( Meta $meta ) {
		$this->meta = $meta;
	}

	/**
	 * KB of a category.
	 *
	 * @param int|WP_Term $category doc_category term or id.
	 * @param bool        $inherit  Walk up the parents when the category has no explicit KB.
	 */
	public function category_kb( int|WP_Term $category, bool $inherit = false ): ?WP_Term {
		$term = $this->category( $category );
		$seen = array();

		while ( null !== $term && ! isset( $seen[ $term->term_id ] ) ) {
			$seen[ $term->term_id ] = true;

			$kb = $this->meta->category_kb( $term->term_id );
			if ( null !== $kb || ! $inherit || 0 === (int) $term->parent ) {
				return $kb;
			}

			$term = $this->category( (int) $term->parent );
		}

		return null;
	}

	/**
	 * Categories of a doc, ordered by name (DB collation) then term id.
	 *
	 * @param int $doc_id Doc post id.
	 * @return WP_Term[]
	 */
	public function doc_categories( int $doc_id ): array {
		// Term cache first (primed for lists of docs): no query for the
		// usual doc with zero or one category.
		$cached = get_the_terms( $doc_id, Taxonomies::CATEGORY );
		if ( ! is_array( $cached ) ) {
			return array();
		}
		if ( count( $cached ) < 2 ) {
			return array_values( $cached );
		}

		$terms = wp_get_object_terms(
			$doc_id,
			Taxonomies::CATEGORY,
			array(
				'orderby' => 'name',
				'order'   => 'ASC',
			)
		);

		if ( ! is_array( $terms ) ) {
			return array();
		}

		// Keep the DB's name order; inside a run of equal names (same name as the
		// collation sees it), order by term id like the old site did.
		$index = array();
		foreach ( array_values( $terms ) as $position => $term ) {
			$index[ $term->term_id ] = $position;
		}
		usort(
			$terms,
			static function ( WP_Term $a, WP_Term $b ) use ( $index ): int {
				if ( self::same_name( $a->name, $b->name ) ) {
					return $a->term_id <=> $b->term_id;
				}
				return $index[ $a->term_id ] <=> $index[ $b->term_id ];
			}
		);

		return $terms;
	}

	/**
	 * Category whose chain builds the doc URL, or null for uncategorized docs.
	 *
	 * @param int|WP_Post $doc Doc post or id.
	 */
	public function doc_url_category( int|WP_Post $doc ): ?WP_Term {
		$doc_id = $doc instanceof WP_Post ? $doc->ID : $doc;
		$frozen = $this->meta->doc_url_category_id( $doc_id );

		// Frozen URL category (every imported doc): no name ordering needed.
		$cached = get_the_terms( $doc_id, Taxonomies::CATEGORY );
		if ( $frozen > 0 && is_array( $cached ) ) {
			foreach ( $cached as $category ) {
				if ( $category->term_id === $frozen ) {
					return $category;
				}
			}
		}

		$categories = $this->doc_categories( $doc_id );

		if ( array() === $categories ) {
			return null;
		}

		/**
		 * Filters the URL category of a doc when none is frozen.
		 *
		 * @param WP_Term   $category   First category by name.
		 * @param WP_Term[] $categories All categories of the doc, ordered.
		 * @param int       $doc_id     Doc id.
		 */
		$chosen = apply_filters( 'fx_docs_doc_url_category', $categories[0], $categories, $doc_id );

		return $chosen instanceof WP_Term ? $chosen : $categories[0];
	}

	/**
	 * KB of a doc: its own KB term (lowest KB order first), else the KB of its
	 * URL category (inherited from parents).
	 *
	 * @param int|WP_Post $doc Doc post or id.
	 */
	public function doc_kb( int|WP_Post $doc ): ?WP_Term {
		$doc_id = $doc instanceof WP_Post ? $doc->ID : $doc;
		$kbs    = get_the_terms( $doc_id, Taxonomies::KB );

		if ( is_array( $kbs ) && array() !== $kbs ) {
			usort(
				$kbs,
				fn( WP_Term $a, WP_Term $b ): int => array( $this->meta->term_order( $a ), $a->term_id ) <=> array( $this->meta->term_order( $b ), $b->term_id )
			);
			return $kbs[0];
		}

		$category = $this->doc_url_category( $doc_id );

		return null !== $category ? $this->category_kb( $category, true ) : null;
	}

	/**
	 * Ancestor chain of a category, root first, the category itself last.
	 *
	 * @param int|WP_Term $category doc_category term or id.
	 * @return WP_Term[]
	 */
	public function category_chain( int|WP_Term $category ): array {
		$chain = array();
		$term  = $this->category( $category );

		while ( null !== $term && ! isset( $chain[ $term->term_id ] ) ) {
			$chain[ $term->term_id ] = $term;
			$term                    = $term->parent ? $this->category( (int) $term->parent ) : null;
		}

		return array_reverse( array_values( $chain ) );
	}

	/**
	 * Knowledge bases ordered by their order meta, then name.
	 *
	 * @return WP_Term[]
	 */
	public function knowledge_bases(): array {
		$kbs = get_terms(
			array(
				'taxonomy'   => Taxonomies::KB,
				'hide_empty' => false,
			)
		);

		if ( ! is_array( $kbs ) ) {
			return array();
		}

		usort(
			$kbs,
			fn( WP_Term $a, WP_Term $b ): int => array( $this->meta->term_order( $a ), $a->name, $a->term_id ) <=> array( $this->meta->term_order( $b ), $b->name, $b->term_id )
		);

		return $kbs;
	}

	/**
	 * The first knowledge base (lowest order). URL fallback for objects that
	 * have no KB of their own, so every URL keeps the KB / category / doc shape.
	 */
	public function default_kb(): ?WP_Term {
		return $this->knowledge_bases()[0] ?? null;
	}

	/**
	 * KB used in a category's URL: own, else inherited from the parents, else
	 * the default KB.
	 *
	 * @param int|WP_Term $category doc_category term or id.
	 */
	public function category_url_kb( int|WP_Term $category ): ?WP_Term {
		return $this->category_kb( $category, true ) ?? $this->default_kb();
	}

	/**
	 * KB used in a doc's URL: doc_kb(), else the default KB.
	 *
	 * @param int|WP_Post $doc Doc post or id.
	 */
	public function doc_url_kb( int|WP_Post $doc ): ?WP_Term {
		return $this->doc_kb( $doc ) ?? $this->default_kb();
	}

	/**
	 * Equal names as a case- and accent-insensitive collation sees them.
	 *
	 * @param string $a Name.
	 * @param string $b Name.
	 */
	private static function same_name( string $a, string $b ): bool {
		return mb_strtolower( remove_accents( $a ) ) === mb_strtolower( remove_accents( $b ) );
	}

	/**
	 * A doc_category term by id or object.
	 *
	 * @param int|WP_Term $category Term or id.
	 */
	private function category( int|WP_Term $category ): ?WP_Term {
		if ( $category instanceof WP_Term ) {
			return Taxonomies::CATEGORY === $category->taxonomy ? $category : null;
		}

		$term = get_term( $category, Taxonomies::CATEGORY );

		return $term instanceof WP_Term ? $term : null;
	}
}
