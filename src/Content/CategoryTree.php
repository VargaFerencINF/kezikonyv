<?php
/**
 * Cached category tree per knowledge base.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Content;

use Flexium\Docs\Contracts\Service;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the whole doc_category forest once, caches it in a transient (object
 * cache when available) and serves per-KB trees from it.
 *
 * Node shape (plain arrays, JSON-safe):
 *
 *     [
 *       'id' => 346, 'slug' => 'panel', 'name' => 'Panel általános működése',
 *       'parent' => 0, 'depth' => 0,
 *       'kb' => 375,            // explicit KB term id, 0 = none
 *       'order' => 30, 'icon_id' => 0,
 *       'icon' => 'lucide:truck', // icon-set icon, '' = none (wins over icon_id)
 *       'count' => 6,           // published docs directly in this category
 *       'total' => 7,           // unique published docs in the subtree
 *       'docs' => [ 22339, ... ], // published doc ids, in display order
 *       'children' => [ ...nodes ],
 *     ]
 *
 * Sibling order: order meta ASC, then name, then id.
 * Doc order: the category's saved order; docs missing from it come first,
 * by id ASC (BetterDocs Query::get_docs_order_by_terms()).
 *
 * KB trees contain the top-level categories whose explicit KB is that KB, with
 * all their descendants (descendants without own KB stay inside, as on the
 * old site's cards).
 */
final class CategoryTree implements Service {

	public const CACHE_KEY = 'fx_docs_category_forest';

	/**
	 * Request memo of the forest.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $forest = null;

	/**
	 * Meta accessor.
	 *
	 * @var Meta
	 */
	private Meta $meta;

	/**
	 * True while term counts change because of a doc that is not published.
	 *
	 * @var bool
	 */
	private bool $suppress = false;

	/**
	 * Constructor.
	 *
	 * @param Meta $meta Meta accessor.
	 */
	public function __construct( Meta $meta ) {
		$this->meta = $meta;
	}

	/**
	 * Invalidation hooks.
	 */
	public function register(): void {
		add_action( 'save_post_' . PostTypes::POST_TYPE, array( $this, 'on_save_post' ), 10, 2 );
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
		add_action( 'clean_post_cache', array( $this, 'on_clean_post_cache' ), 10, 2 );
		add_action( 'set_object_terms', array( $this, 'on_set_object_terms' ), 10, 4 );
		add_action( 'add_term_relationship', array( $this, 'on_relationship' ), 10, 3 );
		add_action( 'delete_term_relationships', array( $this, 'on_relationship' ), 10, 3 );
		add_action( 'clean_term_cache', array( $this, 'on_clean_term_cache' ), 10, 2 );
		add_action( 'edited_term_taxonomy', array( $this, 'on_edited_term_taxonomy' ), 10, 2 );
		foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_term_meta' ), 10, 3 );
		}
	}

	/**
	 * Drops the cached forest.
	 */
	public function flush(): void {
		$this->forest = null;
		delete_transient( self::CACHE_KEY );

		/**
		 * Fires after the cached category tree was invalidated.
		 */
		do_action( 'fx_docs_tree_flushed' );
	}

	/**
	 * The tree (and the public pages) hold published docs only: saving a
	 * draft, an auto-draft ("Add new") or an autosave changes nothing there,
	 * so it must not flush the tree and purge the page cache.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function public_change( $post ): bool {
		if ( ! $post instanceof \WP_Post || PostTypes::POST_TYPE !== $post->post_type ) {
			return false;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return false;
		}

		return 'publish' === $post->post_status;
	}

	/**
	 * Flush when a published doc is saved.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public function on_save_post( $post_id, $post ): void {
		if ( self::public_change( $post ) ) {
			$this->flush();
		}
	}

	/**
	 * Flush when a doc enters or leaves the published state (publish,
	 * unpublish, trash, untrash, schedule fired).
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function on_transition( $new_status, $old_status, $post ): void {
		if ( $post instanceof \WP_Post && PostTypes::POST_TYPE === $post->post_type && $new_status !== $old_status && ( 'publish' === $new_status || 'publish' === $old_status ) ) {
			$this->flush();
		}
	}

	/**
	 * Flush when the cache of a published doc is cleaned (save, delete,
	 * direct content updates).
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public function on_clean_post_cache( $post_id, $post ): void {
		if ( self::public_change( $post ) ) {
			$this->flush();
		}
	}

	/**
	 * Flush when doc terms change.
	 *
	 * @param int    $object_id Object id.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy ids.
	 * @param string $taxonomy  Taxonomy.
	 */
	public function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		$suppressed     = $this->suppress;
		$this->suppress = false;
		if ( ! $suppressed && in_array( $taxonomy, array( Taxonomies::CATEGORY, Taxonomies::KB ), true ) && 'publish' === get_post_status( (int) $object_id ) ) {
			$this->flush();
		}
	}

	/**
	 * Term relationships of a doc that is not published change (draft,
	 * auto-draft): the term count updates that follow (edited_term_taxonomy,
	 * clean_term_cache) change nothing public, so they are skipped until
	 * set_object_terms.
	 *
	 * @param int       $object_id Object id.
	 * @param int|int[] $tt_ids    Term taxonomy id(s).
	 * @param string    $taxonomy  Taxonomy.
	 */
	public function on_relationship( $object_id, $tt_ids, $taxonomy ): void {
		if ( in_array( $taxonomy, array( Taxonomies::CATEGORY, Taxonomies::KB ), true ) && 'publish' !== get_post_status( (int) $object_id ) ) {
			$this->suppress = true;
		}
	}

	/**
	 * Flush when category / KB terms change.
	 *
	 * @param int[]  $ids      Term ids.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_clean_term_cache( $ids, $taxonomy ): void {
		if ( ! $this->suppress && in_array( $taxonomy, array( Taxonomies::CATEGORY, Taxonomies::KB ), true ) ) {
			$this->flush();
		}
	}

	/**
	 * Flush when term counts change.
	 *
	 * @param int    $tt_id    Term taxonomy id.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_edited_term_taxonomy( $tt_id, $taxonomy ): void {
		$this->on_clean_term_cache( array(), (string) $taxonomy );
	}

	/**
	 * Flush when a tree-relevant term meta key changes.
	 *
	 * @param int|int[] $meta_id   Meta id(s).
	 * @param int       $object_id Term id.
	 * @param string    $meta_key  Meta key.
	 */
	public function on_term_meta( $meta_id, $object_id, $meta_key ): void {
		if ( in_array( $meta_key, Meta::TREE_KEYS, true ) ) {
			$this->flush();
		}
	}

	/**
	 * The whole forest: top-level nodes of every KB and the unassigned ones.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function forest(): array {
		if ( null !== $this->forest ) {
			return $this->forest;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			$this->forest = $cached;
			return $cached;
		}

		$this->forest = $this->build();
		set_transient( self::CACHE_KEY, $this->forest, DAY_IN_SECONDS );

		return $this->forest;
	}

	/**
	 * Tree of one KB.
	 *
	 * @param int|string|WP_Term $kb KB term, id or slug.
	 * @return array<int, array<string, mixed>>
	 */
	public function kb_tree( int|string|WP_Term $kb ): array {
		$kb_term = $this->kb( $kb );
		if ( null === $kb_term ) {
			return array();
		}

		return array_values(
			array_filter(
				$this->forest(),
				static fn( array $node ): bool => $node['kb'] === $kb_term->term_id
			)
		);
	}

	/**
	 * Top-level categories without a (valid) KB.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function unassigned(): array {
		$kb_ids = array_map( static fn( WP_Term $kb ): int => $kb->term_id, $this->knowledge_bases() );

		return array_values(
			array_filter(
				$this->forest(),
				static fn( array $node ): bool => ! in_array( $node['kb'], $kb_ids, true )
			)
		);
	}

	/**
	 * One node (any depth) by term id, or null.
	 *
	 * @param int $category_id doc_category term id.
	 * @return array<string, mixed>|null
	 */
	public function node( int $category_id ): ?array {
		$stack = $this->forest();
		while ( array() !== $stack ) {
			$node = array_shift( $stack );
			if ( $node['id'] === $category_id ) {
				return $node;
			}
			array_push( $stack, ...$node['children'] );
		}

		return null;
	}

	/**
	 * Builds the forest from the database.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function build(): array {
		$terms = get_terms(
			array(
				'taxonomy'               => Taxonomies::CATEGORY,
				'hide_empty'             => false,
				'update_term_meta_cache' => true,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}

		$docs_by_cat = $this->published_docs_by_category();

		$nodes    = array();
		$children = array();
		$known    = array_flip( array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ) );
		foreach ( $terms as $term ) {
			$kb                      = $this->meta->category_kb( $term->term_id );
			$nodes[ $term->term_id ] = array(
				'id'       => $term->term_id,
				'slug'     => $term->slug,
				'name'     => $term->name,
				'parent'   => (int) $term->parent,
				'depth'    => 0,
				'kb'       => null !== $kb ? $kb->term_id : 0,
				'order'    => $this->meta->term_order( $term ),
				'icon_id'  => $this->meta->category_icon_id( $term->term_id ),
				'icon'     => $this->meta->category_icon( $term->term_id ),
				'count'    => count( $docs_by_cat[ $term->term_id ] ?? array() ),
				'total'    => 0,
				'docs'     => $this->ordered_docs( $term->term_id, $docs_by_cat[ $term->term_id ] ?? array() ),
				'children' => array(),
			);
			// A missing parent makes the category a root instead of hiding it.
			$parent                = isset( $known[ (int) $term->parent ] ) ? (int) $term->parent : 0;
			$children[ $parent ][] = $term->term_id;
		}

		$sort = static function ( array &$ids ) use ( &$nodes ): void {
			usort(
				$ids,
				static fn( int $a, int $b ): int => array( $nodes[ $a ]['order'], $nodes[ $a ]['name'], $a ) <=> array( $nodes[ $b ]['order'], $nodes[ $b ]['name'], $b )
			);
		};

		// Depth-first assembly; guards against parent loops.
		$assemble = function ( int $id, int $depth, array $path ) use ( &$assemble, &$nodes, &$children, $sort, $docs_by_cat ): array {
			$node          = $nodes[ $id ];
			$node['depth'] = $depth;
			$ids           = $children[ $id ] ?? array();
			$sort( $ids );

			$unique = array_fill_keys( $docs_by_cat[ $id ] ?? array(), true );
			foreach ( $ids as $child_id ) {
				if ( isset( $path[ $child_id ] ) ) {
					continue;
				}
				$child              = $assemble( $child_id, $depth + 1, $path + array( $child_id => true ) );
				$node['children'][] = $child;
				$unique            += $child['_unique'];
				unset( $node['children'][ count( $node['children'] ) - 1 ]['_unique'] );
			}

			$node['total']   = count( $unique );
			$node['_unique'] = $unique;

			return $node;
		};

		$roots = $children[0] ?? array();
		$sort( $roots );

		$forest = array();
		foreach ( $roots as $root_id ) {
			$root = $assemble( $root_id, 0, array( $root_id => true ) );
			unset( $root['_unique'] );
			$forest[] = $root;
		}

		/**
		 * Filters the freshly built category forest before it is cached.
		 *
		 * @param array<int, array<string, mixed>> $forest Top-level nodes.
		 */
		return (array) apply_filters( 'fx_docs_category_forest', $forest );
	}

	/**
	 * Published doc ids per category id (one query).
	 *
	 * @return array<int, int[]>
	 */
	private function published_docs_by_category(): array {
		$doc_ids = get_posts(
			array(
				'post_type'        => PostTypes::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		if ( array() === $doc_ids ) {
			return array();
		}

		$relations = wp_get_object_terms(
			$doc_ids,
			Taxonomies::CATEGORY,
			array( 'fields' => 'all_with_object_id' )
		);

		$map = array();
		foreach ( is_array( $relations ) ? $relations : array() as $term ) {
			$map[ (int) $term->term_id ][] = (int) $term->object_id;
		}
		foreach ( $map as &$ids ) {
			sort( $ids );
		}

		return $map;
	}

	/**
	 * Display order of the docs in one category.
	 *
	 * @param int   $category_id doc_category term id.
	 * @param int[] $doc_ids     Published doc ids in the category, id ASC.
	 * @return int[]
	 */
	private function ordered_docs( int $category_id, array $doc_ids ): array {
		$saved    = array_values( array_intersect( $this->meta->category_docs_order( $category_id ), $doc_ids ) );
		$unlisted = array_values( array_diff( $doc_ids, $saved ) );

		return array_merge( $unlisted, $saved );
	}

	/**
	 * Knowledge bases (unordered is fine here).
	 *
	 * @return WP_Term[]
	 */
	private function knowledge_bases(): array {
		$kbs = get_terms(
			array(
				'taxonomy'   => Taxonomies::KB,
				'hide_empty' => false,
			)
		);

		return is_array( $kbs ) ? $kbs : array();
	}

	/**
	 * Resolves a KB term.
	 *
	 * @param int|string|WP_Term $kb Term, id or slug.
	 */
	private function kb( int|string|WP_Term $kb ): ?WP_Term {
		if ( $kb instanceof WP_Term ) {
			return Taxonomies::KB === $kb->taxonomy ? $kb : null;
		}
		$term = is_int( $kb ) || ctype_digit( $kb ) ? get_term( (int) $kb, Taxonomies::KB ) : get_term_by( 'slug', $kb, Taxonomies::KB );

		return $term instanceof WP_Term ? $term : null;
	}
}
