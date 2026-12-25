<?php
/**
 * BetterDocs export importer.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Import;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Search\Index;
use WP_Error;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Imports a BetterDocs export (WXR) into the docs post type and taxonomies,
 * in resumable steps (cursor): "terms" → "docs:{offset}" → "finalize" → "done".
 *
 * - Idempotent: every imported object stores its source id
 *   (`_fx_docs_import_id` = "{source host}:{old id}") and a hash of the
 *   source data; a re-import updates changed docs only and never creates
 *   duplicates. Objects without an import id are adopted by slug.
 * - Local edits win: a doc changed on this site after its import is
 *   skipped (conflict) unless `force` is set.
 * - Modes. `merge` (default, for repeated imports while the old site is
 *   still edited): new KBs, categories and docs are added, the structure
 *   built here is kept: existing terms keep name, slug, parent, order, KB
 *   and icon; existing docs get the new title / content of the source but
 *   keep their categories, tags, slug, status, order and URL category; new
 *   docs go to the end of their categories' doc order. `sync`: the source
 *   wins for the structure too (terms, doc terms and order are set again).
 *   Nothing is ever deleted.
 * - BetterDocs data is mapped 1:1: KB / category order, category KB,
 *   per-category doc order (old post ids remapped), `_wp_old_slug`,
 *   `_betterdocs_*`, Yoast SEO meta (primary term ids remapped), and our
 *   keys: `_fx_docs_order`, `_fx_docs_kb`, `_fx_docs_docs_order`,
 *   `_fx_docs_url_category` (the old URL rule: first category by name,
 *   then term id, or the category of the old URL when known),
 *   `_fx_docs_views` (BetterDocs views).
 * - Content: `[link_from_postid id=N]` links and absolute links to old doc,
 *   category and KB addresses are rewritten to the new addresses.
 * - The export has no modification dates: `modified` (old id → GMT date,
 *   from a docs-index CSV) sets them, else the publish date is used.
 * - Media is not in BetterDocs exports. `media` = keep (default) leaves
 *   image addresses of the source site as they are; `media` = local points
 *   source `/wp-content/uploads/…` addresses to this site's uploads when the
 *   file exists here (copy wp-content/uploads with the site first). Nothing
 *   is downloaded from the source site.
 *
 * Nothing outside the imported docs, their terms and our own keys is
 * written; demo content must be removed first.
 */
final class Importer {

	public const ID_META       = '_fx_docs_import_id';
	public const HASH_META     = '_fx_docs_import_hash';
	public const MODIFIED_META = '_fx_docs_import_modified';
	public const BATCH         = 25;

	/**
	 * Taxonomies imported (others, e.g. BetterDocs FAQ categories, are skipped).
	 */
	private const TAXONOMIES = array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG );

	/**
	 * Copied meta that changes without an edit (view counter of the old site):
	 * not part of the change hash, so a fresh export does not make every doc
	 * look changed.
	 */
	private const VOLATILE_META = array( '_betterdocs_meta_views' );

	/**
	 * Copied meta that a merge import never overwrites when the doc already
	 * has it here (per-doc noindex switch of Docs → All docs).
	 */
	private const MERGE_KEEP_META = array( '_yoast_wpseo_meta-robots-noindex' );

	/**
	 * Post meta copied from the export (exact keys or patterns).
	 */
	private const META_COPY = array( '/^_betterdocs_/', '/^_yoast_wpseo_/', '/^flexium_/', '_wp_old_slug', '_wp_old_date', 'footnotes' );

	/**
	 * Whether an import step is running (other services skip per-save work).
	 *
	 * @var bool
	 */
	private static bool $running = false;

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
	 * Search index.
	 *
	 * @var Index
	 */
	private Index $index;

	/**
	 * Constructor.
	 *
	 * @param Meta         $meta  Meta accessor.
	 * @param CategoryTree $tree  Category tree.
	 * @param Index        $index Search index.
	 */
	public function __construct( Meta $meta, CategoryTree $tree, Index $index ) {
		$this->meta  = $meta;
		$this->tree  = $tree;
		$this->index = $index;
	}

	/*
	 * ------------------------------------------------------------------
	 * Dry run
	 * ------------------------------------------------------------------
	 */

	/**
	 * What an import would do, without writing anything.
	 *
	 * @param WxrReader            $reader  Export.
	 * @param array<string, mixed> $options Options (see run()).
	 * @return array<string, mixed> Report: source, counts per type and action, warnings.
	 */
	public function plan( WxrReader $reader, array $options = array() ): array {
		$options = $this->options( $options );
		$source  = self::source( $reader );
		$merge   = 'merge' === $options['mode'];
		$report  = array(
			'source'      => $source,
			'mode'        => (string) $options['mode'],
			'terms'       => array(),
			'docs'        => array(
				'create'    => 0,
				'update'    => 0,
				'unchanged' => 0,
				'conflict'  => 0,
			),
			'skipped'     => array(),
			'links'       => 0,
			'images'      => 0,
			'media'       => 0,
			'media_mode'  => (string) $options['media'],
			'term_images' => 0,
			'new_roots'   => 0,
			'warnings'    => array(),
		);

		if ( $this->has_demo() ) {
			$report['warnings'][] = __( 'The demo content is still on this site: remove it first (wp fx-docs demo reset).', 'flexium-docs' );
		}

		$term_map = $this->term_map( $source );
		foreach ( $reader->terms() as $term ) {
			if ( ! in_array( $term['taxonomy'], self::TAXONOMIES, true ) ) {
				$report['skipped'][ $term['taxonomy'] ] = ( $report['skipped'][ $term['taxonomy'] ] ?? 0 ) + 1;
				continue;
			}
			$exists = isset( $term_map[ $term['id'] ] ) || term_exists( $term['slug'], $term['taxonomy'] );
			$action = $exists ? ( $merge ? 'keep' : 'update' ) : 'create';
			$report['terms'][ $term['taxonomy'] ][ $action ] = ( $report['terms'][ $term['taxonomy'] ][ $action ] ?? 0 ) + 1;
			if ( ! $exists && Taxonomies::CATEGORY === $term['taxonomy'] && '' === $term['parent'] ) {
				++$report['new_roots'];
			}
		}

		$post_map = $this->post_map( $source );
		$host     = (string) wp_parse_url( $source, PHP_URL_HOST );
		foreach ( $reader->items() as $item ) {
			if ( PostTypes::POST_TYPE !== $item['type'] ) {
				$report['skipped'][ $item['type'] ] = ( $report['skipped'][ $item['type'] ] ?? 0 ) + 1;
				continue;
			}
			$existing = $this->find_doc( $item, $post_map );
			$state    = null === $existing ? 'create' : $this->doc_state( $existing, $this->hash( $item ), (bool) $options['force'], $this->legacy_hashes( $item, $options, $existing ) );
			++$report['docs'][ $state ];
			$report['links']  += preg_match_all( '/\[link_from_postid\b/', $item['content'] );
			$report['images'] += preg_match_all( '#<img[^>]+src=["\']https?://' . preg_quote( $host, '#' ) . '/wp-content/uploads/#i', $item['content'] );
		}

		$images  = 0;
		$missing = 0;
		foreach ( $reader->terms() as $term ) {
			foreach ( array( 'doc_category_image-id', 'knowledge_base_image-id' ) as $key ) {
				if ( ! empty( $term['meta'][ $key ] ) ) {
					++$images;
					$missing += 'attachment' === get_post_type( (int) $term['meta'][ $key ] ) ? 0 : 1;
				}
			}
		}
		$report['term_images'] = $images - $missing;
		if ( $missing > 0 ) {
			/* translators: %d: number of images. */
			$report['warnings'][] = sprintf( __( '%d category icons or knowledge base header images refer to media library items that are not on this site: set them on the category and knowledge base screens.', 'flexium-docs' ), $missing );
		}
		if ( 'local' === $options['media'] ) {
			$missing = 0;
			foreach ( $reader->items() as $item ) {
				if ( PostTypes::POST_TYPE === $item['type'] ) {
					$counts = array();
					self::rewrite_uploads( (string) $item['content'], $host, $counts );
					$missing         += (int) ( $counts['media_missing'] ?? 0 );
					$report['media'] += (int) ( $counts['media_local'] ?? 0 );
				}
			}
			if ( $missing > 0 ) {
				/* translators: %d: number of image addresses. */
				$report['warnings'][] = sprintf( __( '%d image addresses of the old site have no file in this site\'s uploads folder: they keep pointing to the old site.', 'flexium-docs' ), $missing );
			}
		}
		if ( array() === $options['modified'] ) {
			$report['warnings'][] = __( 'The export has no modification dates: the "Updated on" date of new docs will be their publish date, of updated docs the date of the import. Add a docs index CSV (id, modified) to keep the real dates.', 'flexium-docs' );
		}
		if ( $report['new_roots'] > 0 ) {
			/* translators: %d: number of categories. */
			$report['warnings'][] = sprintf( __( '%d new top-level categories: while a knowledge base has tabs, they only show up in the sidebar until you put them on a tab (Docs → Landing page).', 'flexium-docs' ), $report['new_roots'] );
		}
		if ( $report['docs']['conflict'] > 0 ) {
			/* translators: %d: number of docs. */
			$report['warnings'][] = sprintf( __( '%d docs were edited on this site after their import and will be skipped (use force to overwrite them).', 'flexium-docs' ), $report['docs']['conflict'] );
		}

		return $report;
	}

	/*
	 * ------------------------------------------------------------------
	 * Import
	 * ------------------------------------------------------------------
	 */

	/**
	 * Runs one step of the import.
	 *
	 * @param WxrReader            $reader  Export.
	 * @param array<string, mixed> $options Options: force (bool), media ('keep'|'local'),
	 *                                      modified (old id => GMT 'Y-m-d H:i:s'), links (old id => old URL),
	 *                                      author (fallback user id), batch (docs per step).
	 * @param string               $cursor  "terms" (start), "docs:{offset}", "finalize".
	 * @return array{cursor: string, stats: array<string, int>, messages: string[]}|WP_Error
	 */
	public function run( WxrReader $reader, array $options = array(), string $cursor = 'terms' ) {
		$options = $this->options( $options );
		$source  = self::source( $reader );
		$stats   = array();
		$notes   = array();

		if ( $this->has_demo() ) {
			return new WP_Error( 'fx_docs_import_demo', __( 'The demo content is still on this site: remove it first (wp fx-docs demo reset).', 'flexium-docs' ) );
		}

		$this->begin();
		try {
			if ( 'terms' === $cursor ) {
				$stats = $this->import_terms( $reader, $source, 'merge' === $options['mode'] );
				$next  = 'docs:0';
			} elseif ( str_starts_with( $cursor, 'docs:' ) ) {
				$offset = (int) substr( $cursor, 5 );
				$docs   = array_values( array_filter( $reader->items(), static fn( array $item ): bool => PostTypes::POST_TYPE === $item['type'] ) );
				$batch  = array_slice( $docs, $offset, (int) $options['batch'] );
				$stats  = $this->import_docs( $batch, $source, $options, $this->term_ids( $reader, $source ) );
				$next   = $offset + count( $batch ) < count( $docs ) ? 'docs:' . ( $offset + count( $batch ) ) : 'finalize';
			} elseif ( 'finalize' === $cursor ) {
				$stats = $this->finalize( $reader, $source, $options );
				$next  = 'done';
				update_option(
					'fx_docs_import_last',
					array(
						'source' => $source,
						'time'   => time(),
					),
					false
				);
			} else {
				return new WP_Error( 'fx_docs_import_cursor', __( 'Unknown import step.', 'flexium-docs' ) );
			}
		} finally {
			$this->end();
		}

		/**
		 * Fires after an import step.
		 *
		 * @param string               $cursor Step that ran.
		 * @param array<string, int>   $stats  Counts.
		 * @param array<string, mixed> $options Options.
		 */
		do_action( 'fx_docs_import_step', $cursor, $stats, $options );

		return array(
			'cursor'   => $next,
			'stats'    => $stats,
			'messages' => $notes,
		);
	}

	/**
	 * Knowledge bases, categories and tags.
	 *
	 * @param WxrReader $reader Export.
	 * @param string    $source Source URL.
	 * @param bool      $merge  Keep existing terms as they are.
	 * @return array<string, int>
	 */
	private function import_terms( WxrReader $reader, string $source, bool $merge ): array {
		$stats   = array();
		$created = array();
		$map     = $this->term_map( $source );
		$terms   = array_values( array_filter( $reader->terms(), static fn( array $t ): bool => in_array( $t['taxonomy'], self::TAXONOMIES, true ) ) );

		// KBs first (categories refer to them), then categories parents first.
		usort( $terms, static fn( array $a, array $b ): int => ( Taxonomies::KB === $a['taxonomy'] ? 0 : 1 ) <=> ( Taxonomies::KB === $b['taxonomy'] ? 0 : 1 ) );
		$pending = $terms;
		$slugs   = array();
		for ( $round = 0; $round < 20 && array() !== $pending; $round++ ) {
			$left = array();
			foreach ( $pending as $term ) {
				$parent_id = 0;
				if ( '' !== $term['parent'] ) {
					if ( ! isset( $slugs[ $term['taxonomy'] ][ $term['parent'] ] ) ) {
						$left[] = $term;
						continue;
					}
					$parent_id = $slugs[ $term['taxonomy'] ][ $term['parent'] ];
				}
				$id = $this->import_term( $term, $parent_id, $map, $source, $stats, $merge, $created );
				if ( $id > 0 ) {
					$slugs[ $term['taxonomy'] ][ $term['slug'] ] = $id;
				}
			}
			$pending = $left;
		}
		foreach ( $pending as $term ) {
			// Parent missing from the export: import as top level.
			$id = $this->import_term( $term, 0, $map, $source, $stats, $merge, $created );
			if ( $id > 0 ) {
				$slugs[ $term['taxonomy'] ][ $term['slug'] ] = $id;
			}
			$stats['missing_parent'] = ( $stats['missing_parent'] ?? 0 ) + 1;
		}

		// Category → KB (needs the KBs imported above).
		foreach ( $terms as $term ) {
			if ( Taxonomies::CATEGORY !== $term['taxonomy'] || ! isset( $slugs[ Taxonomies::CATEGORY ][ $term['slug'] ] ) ) {
				continue;
			}
			// Merge: the KB of an existing category stays as set here.
			if ( $merge && ! isset( $created[ (int) $slugs[ Taxonomies::CATEGORY ][ $term['slug'] ] ] ) ) {
				continue;
			}
			$raw = self::unserialize( (string) ( $term['meta']['doc_category_knowledge_base'] ?? '' ) );
			$raw = is_array( $raw ) ? array_map( 'strval', $raw ) : array();
			$kbs = array_values( array_filter( $raw, 'strlen' ) );
			$kb  = array() !== $kbs ? get_term_by( 'slug', sanitize_title( $kbs[0] ), Taxonomies::KB ) : null;
			$id  = (int) $slugs[ Taxonomies::CATEGORY ][ $term['slug'] ];
			// 0 = explicitly none: the category inherits its parent's KB.
			$this->meta->set_category_kb( $id, $kb instanceof WP_Term ? (int) $kb->term_id : 0 );
			update_term_meta( $id, 'doc_category_knowledge_base', $raw );
		}

		return $stats;
	}

	/**
	 * Creates or updates one term.
	 *
	 * @param array<string, mixed> $term      Source term.
	 * @param int                  $parent_id Parent term id.
	 * @param array<int, int>      $map       Old id => new id.
	 * @param string               $source    Source URL.
	 * @param array<string, int>   $stats     Counts (by reference).
	 * @param bool                 $merge     Keep an existing term as it is.
	 * @param array<int, bool>     $created   Ids of the terms created (by reference).
	 */
	private function import_term( array $term, int $parent_id, array $map, string $source, array &$stats, bool $merge = false, array &$created = array() ): int {
		$taxonomy = (string) $term['taxonomy'];
		$args     = array(
			'slug'        => sanitize_title( (string) $term['slug'] ),
			'description' => wp_kses_post( (string) $term['description'] ),
			'parent'      => $parent_id,
		);

		$existing = isset( $map[ $term['id'] ] ) ? get_term( $map[ $term['id'] ], $taxonomy ) : get_term_by( 'slug', $args['slug'], $taxonomy );
		if ( $merge && $existing instanceof WP_Term ) {
			// Structure built here wins: only remember where the term came from.
			if ( '' === (string) get_term_meta( $existing->term_id, self::ID_META, true ) ) {
				update_term_meta( $existing->term_id, self::ID_META, self::key( $source, (int) $term['id'] ) );
			}
			$stats[ $taxonomy . '_kept' ] = ( $stats[ $taxonomy . '_kept' ] ?? 0 ) + 1;

			return (int) $existing->term_id;
		}
		if ( $existing instanceof WP_Term ) {
			$result = wp_update_term( $existing->term_id, $taxonomy, array_merge( $args, array( 'name' => (string) $term['name'] ) ) );
			$key    = $taxonomy . '_updated';
		} else {
			$result = wp_insert_term( (string) $term['name'], $taxonomy, $args );
			$key    = $taxonomy . '_created';
		}
		if ( is_wp_error( $result ) ) {
			$stats['term_errors'] = ( $stats['term_errors'] ?? 0 ) + 1;
			return 0;
		}
		$id            = (int) $result['term_id'];
		$stats[ $key ] = ( $stats[ $key ] ?? 0 ) + 1;
		if ( ! $existing instanceof WP_Term ) {
			$created[ $id ] = true;
			if ( Taxonomies::CATEGORY === $taxonomy && 0 === $parent_id ) {
				$stats['new_roots'] = ( $stats['new_roots'] ?? 0 ) + 1;
			}
		}
		$new_in_merge = $merge && ! $existing instanceof WP_Term;

		update_term_meta( $id, self::ID_META, self::key( $source, (int) $term['id'] ) );

		$meta = (array) $term['meta'];
		if ( Taxonomies::KB === $taxonomy && isset( $meta['kb_order'] ) ) {
			$this->meta->set_term_order( $id, (int) $meta['kb_order'] );
			update_term_meta( $id, 'kb_order', (int) $meta['kb_order'] );
		}
		// Icons and KB header images: the export carries attachment ids of the
		// source site. On the same site (or a full copy) they exist: keep them,
		// unless an icon was set here since.
		if ( Taxonomies::CATEGORY === $taxonomy && ! empty( $meta['doc_category_image-id'] ) && 0 === $this->meta->category_icon_id( $id ) ) {
			$attachment = (int) $meta['doc_category_image-id'];
			if ( 'attachment' === get_post_type( $attachment ) ) {
				$this->meta->set_category_icon_id( $id, $attachment );
				$stats['icons'] = ( $stats['icons'] ?? 0 ) + 1;
			}
		}
		if ( Taxonomies::KB === $taxonomy && ! empty( $meta['knowledge_base_image-id'] ) ) {
			$attachment = (int) $meta['knowledge_base_image-id'];
			$kb_values  = fx_docs()->kb_settings()->get( $id );
			if ( 'attachment' === get_post_type( $attachment ) && empty( $kb_values['hero_image_id'] ) ) {
				fx_docs()->kb_settings()->update( $id, array( 'hero_image_id' => $attachment ) );
				$stats['kb_images'] = ( $stats['kb_images'] ?? 0 ) + 1;
			}
		}
		if ( Taxonomies::CATEGORY === $taxonomy && $new_in_merge ) {
			// Merge: a new category goes after its siblings built here.
			$this->meta->set_term_order( $id, $this->next_order( $taxonomy, $parent_id, $id ) );
		} elseif ( Taxonomies::CATEGORY === $taxonomy && isset( $meta['doc_category_order'] ) ) {
			$this->meta->set_term_order( $id, (int) $meta['doc_category_order'] );
			update_term_meta( $id, 'doc_category_order', (int) $meta['doc_category_order'] );
		}

		return $id;
	}

	/**
	 * Merges new docs into an order built here: each goes right after the
	 * doc it follows in the source order (first when nothing precedes it).
	 * Public for tests.
	 *
	 * @param int[] $current Order of this site.
	 * @param int[] $source  Order of the source (new ids).
	 * @param int[] $added   Docs to add (in $source, not in $current).
	 * @return int[]
	 */
	public static function insert_after_neighbours( array $current, array $source, array $added ): array {
		$order = array_values( $current );
		foreach ( $source as $position => $doc ) {
			if ( ! in_array( $doc, $added, true ) || in_array( $doc, $order, true ) ) {
				continue;
			}
			$at = 0;
			for ( $i = $position - 1; $i >= 0; $i-- ) {
				$found = array_search( $source[ $i ], $order, true );
				if ( false !== $found ) {
					$at = (int) $found + 1;
					break;
				}
			}
			array_splice( $order, $at, 0, array( $doc ) );
		}

		return $order;
	}

	/**
	 * Sets the KB, categories and tags of a doc from its source doc (tags
	 * missing here are created).
	 *
	 * @param int                               $id       Doc id.
	 * @param array<string, mixed>              $item     Source doc.
	 * @param array<string, array<string, int>> $term_ids Terms by export taxonomy and slug.
	 */
	private function assign_terms( int $id, array $item, array $term_ids ): void {
		foreach ( self::TAXONOMIES as $taxonomy ) {
			$ids = array();
			foreach ( (array) ( $item['terms'][ $taxonomy ] ?? array() ) as $slug ) {
				$term = isset( $term_ids[ $taxonomy ][ (string) $slug ] ) ? get_term( $term_ids[ $taxonomy ][ (string) $slug ], $taxonomy ) : null;
				$term = $term instanceof WP_Term ? $term : get_term_by( 'slug', sanitize_title( (string) $slug ), $taxonomy );
				if ( ! $term instanceof WP_Term && Taxonomies::TAG === $taxonomy ) {
					$new  = wp_insert_term( (string) $slug, $taxonomy );
					$term = is_array( $new ) ? get_term( (int) $new['term_id'], $taxonomy ) : null;
				}
				if ( $term instanceof WP_Term ) {
					$ids[] = (int) $term->term_id;
				}
			}
			wp_set_object_terms( $id, $ids, $taxonomy );
		}
	}

	/**
	 * Order value after the last sibling of a term.
	 *
	 * @param string $taxonomy  Taxonomy.
	 * @param int    $parent_id Parent id.
	 * @param int    $exclude   The term itself.
	 */
	private function next_order( string $taxonomy, int $parent_id, int $exclude ): int {
		$max      = 0;
		$siblings = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'parent'     => $parent_id,
				'hide_empty' => false,
				'exclude'    => array( $exclude ),
			)
		);
		foreach ( is_array( $siblings ) ? $siblings : array() as $sibling ) {
			if ( $sibling instanceof WP_Term ) {
				$max = max( $max, $this->meta->term_order( $sibling ) );
			}
		}

		return $max + 1;
	}

	/**
	 * Terms of this site by export taxonomy and slug: through the import id
	 * (a term renamed here is still found), else by slug.
	 *
	 * @param WxrReader $reader Export.
	 * @param string    $source Source URL.
	 * @return array<string, array<string, int>>
	 */
	private function term_ids( WxrReader $reader, string $source ): array {
		$map = $this->term_map( $source );
		$ids = array();
		foreach ( $reader->terms() as $term ) {
			if ( isset( $map[ (int) $term['id'] ] ) ) {
				$ids[ (string) $term['taxonomy'] ][ (string) $term['slug'] ] = $map[ (int) $term['id'] ];
			}
		}

		return $ids;
	}

	/**
	 * One batch of docs.
	 *
	 * @param array<int, array<string, mixed>>  $items   Source docs.
	 * @param string                            $source  Source URL.
	 * @param array<string, mixed>              $options Options.
	 * @param array<string, array<string, int>> $term_ids Terms by export taxonomy and slug (term_ids()).
	 * @return array<string, int>
	 */
	private function import_docs( array $items, string $source, array $options, array $term_ids = array() ): array {
		global $wpdb;

		$stats    = array(
			'docs_created'   => 0,
			'docs_updated'   => 0,
			'docs_unchanged' => 0,
			'docs_conflict'  => 0,
			'docs_failed'    => 0,
		);
		$post_map = $this->post_map( $source );
		$term_map = $this->term_map( $source );
		$merge    = 'merge' === $options['mode'];

		foreach ( $items as $item ) {
			$existing = $this->find_doc( $item, $post_map );
			$hash     = $this->hash( $item );
			if ( null !== $existing && PostTypes::POST_TYPE !== $existing->post_type ) {
				$existing = null; // Never touch anything but our own docs.
			}
			if ( null !== $existing ) {
				$state = $this->doc_state( $existing, $hash, (bool) $options['force'], $this->legacy_hashes( $item, $options, $existing ) );
				if ( 'unchanged' === $state ) {
					update_post_meta( $existing->ID, self::HASH_META, $hash ); // Moves an old hash to the current one.
				}
				if ( 'unchanged' === $state || 'conflict' === $state ) {
					// Sync: the source sets the place of an unchanged doc again.
					if ( 'unchanged' === $state && ! $merge ) {
						$this->assign_terms( $existing->ID, $item, $term_ids );
					}
					++$stats[ 'docs_' . $state ];
					continue;
				}
			}

			$status = in_array( $item['status'], array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ? $item['status'] : 'draft';
			$post   = array(
				'post_type'      => PostTypes::POST_TYPE,
				'post_title'     => (string) $item['title'],
				'post_name'      => sanitize_title( (string) $item['slug'] ),
				'post_content'   => (string) $item['content'],
				'post_excerpt'   => (string) $item['excerpt'],
				'post_status'    => $status,
				'post_date'      => (string) $item['date'],
				'post_date_gmt'  => (string) $item['date_gmt'],
				'menu_order'     => (int) $item['menu_order'],
				'comment_status' => 'open' === $item['comment_status'] ? 'open' : 'closed',
				'ping_status'    => 'closed',
				'post_password'  => (string) $item['password'],
				'post_author'    => $this->author( (string) $item['author'], (int) $options['author'] ),
			);
			if ( null !== $existing && $merge && $existing->post_title === $post['post_title'] && $existing->post_content === $post['post_content'] && $existing->post_excerpt === $post['post_excerpt'] ) {
				// Merge with the same text: no update, so the "Updated on" date stays.
				$result = $existing->ID;
			} elseif ( null !== $existing && $merge ) {
				// Merge: new text from the source; place, slug, status, order and author stay.
				$post   = array(
					'ID'           => $existing->ID,
					'post_title'   => $post['post_title'],
					'post_content' => $post['post_content'],
					'post_excerpt' => $post['post_excerpt'],
				);
				$result = wp_update_post( wp_slash( $post ), true );
			} elseif ( null !== $existing ) {
				$post['ID'] = $existing->ID;
				$result     = wp_update_post( wp_slash( $post ), true );
			} else {
				$result = wp_insert_post( wp_slash( $post ), true );
			}
			if ( is_wp_error( $result ) || 0 === (int) $result ) {
				++$stats['docs_failed'];
				continue;
			}
			$id = (int) $result;
			++$stats[ null !== $existing ? 'docs_updated' : 'docs_created' ];

			// Terms (merge: only for new docs; existing ones keep their place).
			if ( ! $merge || null === $existing ) {
				$this->assign_terms( $id, $item, $term_ids );
			}

			// Meta.
			$this->copy_meta( $id, (array) $item['meta'], $term_map, null !== $existing && $merge );
			update_post_meta( $id, self::ID_META, self::key( $source, (int) $item['id'] ) );
			update_post_meta( $id, self::HASH_META, $hash );
			$views = (int) max( array_map( 'intval', (array) ( $item['meta']['_betterdocs_meta_views'] ?? array( 0 ) ) ) );
			if ( $views > (int) get_post_meta( $id, '_fx_docs_views', true ) ) {
				update_post_meta( $id, '_fx_docs_views', $views );
			}

			// Modification date: from the docs index, else the publish date for
			// a new doc; an updated doc without index date keeps "now" (it did
			// change, the publish date would be too old).
			$modified = (string) ( $options['modified'][ (int) $item['id'] ] ?? '' );
			$modified = '' !== $modified || null !== $existing ? $modified : (string) $item['date_gmt'];
			if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $modified ) && '0000-00-00 00:00:00' !== $modified ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post() always sets "now".
				$wpdb->update(
					$wpdb->posts,
					array(
						'post_modified'     => get_date_from_gmt( $modified ),
						'post_modified_gmt' => $modified,
					),
					array( 'ID' => $id )
				);
				clean_post_cache( $id );
			}
			update_post_meta( $id, self::MODIFIED_META, (string) get_post_field( 'post_modified_gmt', $id, 'raw' ) );
		}

		return $stats;
	}

	/**
	 * After all docs: doc order per category, frozen URL categories,
	 * rewritten links, search index, caches.
	 *
	 * @param WxrReader            $reader  Export.
	 * @param string               $source  Source URL.
	 * @param array<string, mixed> $options Options.
	 * @return array<string, int>
	 */
	private function finalize( WxrReader $reader, string $source, array $options ): array {
		global $wpdb;

		$stats    = array(
			'doc_orders'     => 0,
			'url_categories' => 0,
			'links'          => 0,
			'links_missing'  => 0,
		);
		$post_map = $this->post_map( $source );
		$term_map = $this->term_map( $source );
		$merge    = 'merge' === $options['mode'];

		// Doc order per category (old post ids → new). Merge: an order built
		// here stays; docs missing from it are put after the doc they follow
		// in the source order.
		foreach ( $reader->terms() as $term ) {
			if ( Taxonomies::CATEGORY !== $term['taxonomy'] || ! isset( $term_map[ $term['id'] ], $term['meta']['_docs_order'] ) ) {
				continue;
			}
			$ids = array();
			foreach ( explode( ',', (string) $term['meta']['_docs_order'] ) as $old ) {
				if ( isset( $post_map[ (int) $old ] ) ) {
					$ids[] = $post_map[ (int) $old ];
				}
			}
			$current = $merge ? $this->meta->category_docs_order( $term_map[ $term['id'] ] ) : array();
			if ( array() !== $current ) {
				$category = $term_map[ $term['id'] ];
				$added    = array_values( array_filter( array_diff( $ids, $current ), static fn( int $doc ): bool => has_term( $category, Taxonomies::CATEGORY, $doc ) ) );
				if ( array() === $added ) {
					continue;
				}
				$ids = self::insert_after_neighbours( $current, $ids, $added );
			}
			$this->meta->set_category_docs_order( $term_map[ $term['id'] ], $ids );
			update_term_meta( $term_map[ $term['id'] ], '_docs_order', implode( ',', $ids ) );
			++$stats['doc_orders'];
		}

		// URL category of every imported doc: the old rule, or the old URL.
		$terms_by_slug = array();
		foreach ( $reader->terms() as $term ) {
			if ( Taxonomies::CATEGORY === $term['taxonomy'] ) {
				$terms_by_slug[ $term['slug'] ] = $term;
			}
		}
		$slug_map = array();
		foreach ( $reader->items() as $item ) {
			if ( PostTypes::POST_TYPE !== $item['type'] || ! isset( $post_map[ (int) $item['id'] ] ) ) {
				continue;
			}
			$new_id                    = $post_map[ (int) $item['id'] ];
			$slug_map[ $item['slug'] ] = $new_id;
			$categories                = array_values( array_filter( array_map( static fn( string $slug ) => $terms_by_slug[ $slug ] ?? null, (array) ( $item['terms'][ Taxonomies::CATEGORY ] ?? array() ) ) ) );
			$chosen                    = self::url_category( $categories, (string) ( $options['links'][ (int) $item['id'] ] ?? '' ) );
			// Merge: a URL category set before (import or by hand) stays.
			if ( $merge && $this->meta->doc_url_category_id( $new_id ) > 0 ) {
				continue;
			}
			if ( null !== $chosen && isset( $term_map[ $chosen['id'] ] ) ) {
				$this->meta->set_doc_url_category_id( $new_id, $term_map[ $chosen['id'] ] );
				++$stats['url_categories'];
			}
		}

		// Links in the content (needs every doc and its URL category).
		$this->tree->flush();
		$host = (string) wp_parse_url( $source, PHP_URL_HOST );
		foreach ( $post_map as $old => $new_id ) {
			$content = (string) get_post_field( 'post_content', $new_id, 'raw' );
			$updated = $this->rewrite_links( $content, $post_map, $slug_map, $term_map, $host, $stats );
			if ( 'local' === $options['media'] ) {
				$updated = self::rewrite_uploads( $updated, $host, $stats );
			}
			if ( $updated !== $content ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keeps the modification date.
				$wpdb->update( $wpdb->posts, array( 'post_content' => $updated ), array( 'ID' => $new_id ) );
				clean_post_cache( $new_id );
			}
		}

		$this->tree->flush();
		$this->index->rebuild();

		return $stats;
	}

	/*
	 * ------------------------------------------------------------------
	 * Content
	 * ------------------------------------------------------------------
	 */

	/**
	 * Rewrites `[link_from_postid id=N]` and links to old doc / category /
	 * KB addresses of the source site to the new addresses. Public for tests.
	 *
	 * @param string             $content  Content.
	 * @param array<int, int>    $post_map Old doc id => new id.
	 * @param array<string, int> $slug_map Old doc slug => new id.
	 * @param array<int, int>    $term_map Old term id => new id (unused for links; kept for filters).
	 * @param string             $host     Source host.
	 * @param array<string, int> $stats    Counts (by reference).
	 */
	public function rewrite_links( string $content, array $post_map, array $slug_map, array $term_map, string $host, array &$stats = array() ): string {
		// "https://[link_from_postid id=22309 withHttp=true]" or a bare shortcode.
		$content = (string) preg_replace_callback(
			'#(?:https?://)?\[link_from_postid\s+id=["\']?\s*(\d+)["\']?[^\]]*\]#i',
			static function ( array $m ) use ( $post_map, &$stats ): string {
				$old = (int) $m[1];
				if ( ! isset( $post_map[ $old ] ) ) {
					$stats['links_missing'] = ( $stats['links_missing'] ?? 0 ) + 1;
					return $m[0];
				}
				$stats['links'] = ( $stats['links'] ?? 0 ) + 1;
				return (string) get_permalink( $post_map[ $old ] );
			},
			$content
		);

		if ( '' === $host ) {
			return $content;
		}

		// Absolute links to old docs addresses (/dokumentacio/…, /docs/…).
		// The base must end there: `/dokumentacio-teszt/…` (a link already
		// rewritten by an earlier import in parallel mode) is not an old
		// address, and matching its `/dokumentacio` prefix produced
		// `/dokumentacio/-teszt/…` links on a repeated import.
		return (string) preg_replace_callback(
			'#https?://' . preg_quote( $host, '#' ) . '/(?:dokumentacio|docs)(?=[/"\'\s<>?\#]|$)(/[^"\'\s<>?\#]*)?#i',
			static function ( array $m ) use ( $slug_map, &$stats ): string {
				$segments = array_values( array_filter( explode( '/', (string) ( $m[1] ?? '' ) ), 'strlen' ) );
				if ( array() === $segments ) {
					return (string) get_post_type_archive_link( PostTypes::POST_TYPE );
				}
				$last = sanitize_title( (string) end( $segments ) );
				if ( isset( $slug_map[ $last ] ) ) {
					$stats['links'] = ( $stats['links'] ?? 0 ) + 1;
					return (string) get_permalink( $slug_map[ $last ] );
				}
				foreach ( array( Taxonomies::CATEGORY, Taxonomies::KB ) as $taxonomy ) {
					$term = get_term_by( 'slug', $last, $taxonomy );
					if ( $term instanceof WP_Term ) {
						$link = get_term_link( $term );
						if ( is_string( $link ) ) {
							$stats['links'] = ( $stats['links'] ?? 0 ) + 1;
							return $link;
						}
					}
				}
				return $m[0];
			},
			$content
		);
	}

	/**
	 * Points `https://{source host}/wp-content/uploads/…` addresses to this
	 * site's uploads when the file exists here. Public for tests.
	 *
	 * @param string             $content Content.
	 * @param string             $host    Source host.
	 * @param array<string, int> $stats   Counts media_local / media_missing (by reference).
	 */
	public static function rewrite_uploads( string $content, string $host, array &$stats = array() ): string {
		if ( '' === $host || false === stripos( $content, $host ) ) {
			return $content;
		}
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( (string) $uploads['basedir'] );
		$url     = trailingslashit( (string) $uploads['baseurl'] );

		return (string) preg_replace_callback(
			'#https?://' . preg_quote( $host, '#' ) . '/wp-content/uploads/([^"\'\s<>()?\#]+)#i',
			static function ( array $m ) use ( $base, $url, &$stats ): string {
				$path = rawurldecode( $m[1] );
				if ( str_contains( $path, '..' ) || ! is_file( $base . $path ) ) {
					$stats['media_missing'] = ( $stats['media_missing'] ?? 0 ) + 1;
					return $m[0];
				}
				$stats['media_local'] = ( $stats['media_local'] ?? 0 ) + 1;
				return $url . $m[1];
			},
			$content
		);
	}

	/**
	 * URL category by the old site's rule: the category of the old URL when
	 * known, else the first category by name (accent and case folded), then
	 * by term id. Public for tests.
	 *
	 * @param array<int, array<string, mixed>> $categories Source categories of the doc.
	 * @param string                           $old_url    Old doc URL ('' = unknown).
	 * @return array<string, mixed>|null
	 */
	public static function url_category( array $categories, string $old_url = '' ): ?array {
		if ( array() === $categories ) {
			return null;
		}

		if ( '' !== $old_url ) {
			$segments = array_values( array_filter( explode( '/', (string) wp_parse_url( $old_url, PHP_URL_PATH ) ), 'strlen' ) );
			$category = $segments[ count( $segments ) - 2 ] ?? '';
			foreach ( $categories as $term ) {
				if ( $term['slug'] === $category ) {
					return $term;
				}
			}
		}

		usort(
			$categories,
			static fn( array $a, array $b ): int => array( mb_strtolower( remove_accents( (string) $a['name'] ) ), (int) $a['id'] ) <=> array( mb_strtolower( remove_accents( (string) $b['name'] ) ), (int) $b['id'] )
		);

		return $categories[0];
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * Copies the whitelisted meta of a doc (Yoast primary term ids remapped).
	 *
	 * @param int                     $post_id  New doc id.
	 * @param array<string, string[]> $meta     Source meta.
	 * @param array<int, int>         $term_map Old term id => new id.
	 * @param bool                    $keep     Merge into an existing doc: keep the MERGE_KEEP_META set here.
	 */
	private function copy_meta( int $post_id, array $meta, array $term_map, bool $keep = false ): void {
		foreach ( $meta as $key => $values ) {
			if ( ! self::copied( (string) $key ) ) {
				continue;
			}
			if ( $keep && in_array( (string) $key, self::MERGE_KEEP_META, true ) && '' !== (string) get_post_meta( $post_id, (string) $key, true ) ) {
				continue;
			}
			delete_post_meta( $post_id, (string) $key );
			foreach ( (array) $values as $value ) {
				$value = self::unserialize( (string) $value );
				if ( str_starts_with( (string) $key, '_yoast_wpseo_primary_' ) ) {
					if ( ! isset( $term_map[ (int) $value ] ) ) {
						continue;
					}
					$value = $term_map[ (int) $value ];
				}
				add_post_meta( $post_id, (string) $key, is_string( $value ) ? wp_slash( $value ) : $value );
			}
		}
	}

	/**
	 * Whether a source meta key is copied.
	 *
	 * @param string $key Meta key.
	 */
	private static function copied( string $key ): bool {
		foreach ( self::META_COPY as $rule ) {
			if ( '/' === $rule[0] ? (bool) preg_match( $rule, $key ) : $rule === $key ) {
				/**
				 * Filters whether a meta key of the export is copied.
				 *
				 * @param bool   $copy Default true for the built-in list.
				 * @param string $key  Meta key.
				 */
				return (bool) apply_filters( 'fx_docs_import_copy_meta', true, $key );
			}
		}

		return (bool) apply_filters( 'fx_docs_import_copy_meta', false, $key );
	}

	/**
	 * Unserializes export values safely (no objects).
	 *
	 * @param string $value Raw value.
	 * @return mixed
	 */
	public static function unserialize( string $value ) {
		if ( ! is_serialized( $value ) ) {
			return $value;
		}
		$data = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- objects are not allowed.

		return false === $data && 'b:0;' !== trim( $value ) ? $value : $data;
	}

	/**
	 * Hash of the source data of a doc (detects changes on re-import).
	 *
	 * The modification date of the docs index is not part of it: a source that
	 * only got re-saved, or an import once with and once without the index,
	 * is not a change.
	 *
	 * @param array<string, mixed> $item            Source doc.
	 * @param string|null          $legacy_modified Date for the pre-1.8.3 hash (null: current hash).
	 * @param bool                 $volatile        Include the view counter (hashes stored before 1.8.9).
	 */
	private function hash( array $item, ?string $legacy_modified = null, bool $volatile = false ): string {
		$meta = array_filter( (array) $item['meta'], static fn( $key ): bool => self::copied( (string) $key ) && ( $volatile || ! in_array( (string) $key, self::VOLATILE_META, true ) ), ARRAY_FILTER_USE_KEY );
		ksort( $meta );
		$terms = (array) $item['terms'];
		ksort( $terms );
		$eol = static fn( string $text ): string => str_replace( array( "\r\n", "\r" ), "\n", $text );

		$data = array(
			$item['title'],
			$item['slug'],
			$eol( (string) $item['content'] ),
			$eol( (string) $item['excerpt'] ),
			$item['status'],
			$item['date_gmt'],
			$item['menu_order'],
			$item['password'],
			$terms,
			$meta,
		);
		if ( null !== $legacy_modified ) {
			// Hashes stored before 1.8.3 also covered the date of the docs
			// index, so importing once with and once without the index made
			// every doc look changed.
			$data[] = $legacy_modified;
		}

		return md5( (string) wp_json_encode( $data ) );
	}

	/**
	 * Pre-1.8.3 hashes of a source doc (they included the docs index date):
	 * with the date of this run, without any date, and with the date stored
	 * at the last import.
	 *
	 * @param array<string, mixed> $item     Source doc.
	 * @param array<string, mixed> $options  Options.
	 * @param WP_Post              $existing Existing doc.
	 * @return string[]
	 */
	private function legacy_hashes( array $item, array $options, WP_Post $existing ): array {
		$dates = array_unique(
			array(
				(string) ( $options['modified'][ (int) $item['id'] ] ?? '' ),
				'',
				(string) get_post_meta( $existing->ID, self::MODIFIED_META, true ),
			)
		);

		$hashes   = array_map( fn( string $date ): string => $this->hash( $item, $date, true ), $dates );
		$hashes[] = $this->hash( $item, null, true ); // 1.8.3 – 1.8.8: with the view counter.

		return $hashes;
	}

	/**
	 * State of an existing doc: update, unchanged or conflict.
	 *
	 * @param WP_Post  $doc   Existing doc.
	 * @param string   $hash  Source hash.
	 * @param bool     $force  Overwrite local edits.
	 * @param string[] $legacy Pre-1.8.3 hashes of the same source data.
	 */
	private function doc_state( WP_Post $doc, string $hash, bool $force, array $legacy = array() ): string {
		$stored = (string) get_post_meta( $doc->ID, self::HASH_META, true );
		if ( ! $force && $stored === $hash ) {
			return 'unchanged';
		}
		if ( ! $force && '' !== $stored && in_array( $stored, $legacy, true ) ) {
			return 'unchanged'; // Same source data under the pre-1.8.3 hash.
		}
		$imported = (string) get_post_meta( $doc->ID, self::MODIFIED_META, true );
		if ( ! $force && '' !== $imported && $imported !== $doc->post_modified_gmt ) {
			return 'conflict';
		}
		// A doc written here that only shares its slug with a source doc is
		// never overwritten silently: the plan lists it as a conflict.
		if ( ! $force && '' === $stored && '' === (string) get_post_meta( $doc->ID, self::ID_META, true ) ) {
			return 'conflict';
		}

		return 'update';
	}

	/**
	 * Existing doc of a source doc: by import id, else an un-imported doc with the same slug.
	 *
	 * @param array<string, mixed> $item     Source doc.
	 * @param array<int, int>      $post_map Old id => new id.
	 */
	private function find_doc( array $item, array $post_map ): ?WP_Post {
		if ( isset( $post_map[ (int) $item['id'] ] ) ) {
			$post = get_post( $post_map[ (int) $item['id'] ] );
			return $post instanceof WP_Post && PostTypes::POST_TYPE === $post->post_type ? $post : null;
		}
		$post = get_page_by_path( sanitize_title( (string) $item['slug'] ), OBJECT, PostTypes::POST_TYPE );

		return $post instanceof WP_Post && '' === (string) get_post_meta( $post->ID, self::ID_META, true ) ? $post : null;
	}

	/**
	 * Author by login, else the fallback user, else the current user, else
	 * the first administrator.
	 *
	 * @param string $login    Source login.
	 * @param int    $fallback Fallback user id.
	 */
	private function author( string $login, int $fallback ): int {
		$user = '' !== $login ? get_user_by( 'login', $login ) : false;
		if ( $user ) {
			return (int) $user->ID;
		}
		if ( $fallback > 0 ) {
			return $fallback;
		}
		if ( get_current_user_id() > 0 ) {
			return get_current_user_id();
		}
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			)
		);

		return array() !== $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Imported post of an old post id, from any source (newest first; 0 = none).
	 *
	 * @param int $old_id Post id on the old site.
	 */
	public static function post_for_old_id( int $old_id ): int {
		global $wpdb;
		if ( $old_id <= 0 ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- rare legacy lookups (old links, ?p=); callers cache per request.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value LIKE %s AND p.post_type = %s ORDER BY m.post_id DESC LIMIT 1",
				self::ID_META,
				'%:' . $wpdb->esc_like( (string) $old_id ),
				PostTypes::POST_TYPE
			)
		);
	}

	/**
	 * Old id => new id of imported terms of a source.
	 *
	 * @param string $source Source URL.
	 * @return array<int, int>
	 */
	public function term_map( string $source ): array {
		return $this->map( 'term', $source );
	}

	/**
	 * Old id => new id of imported docs of a source.
	 *
	 * @param string $source Source URL.
	 * @return array<int, int>
	 */
	public function post_map( string $source ): array {
		return $this->map( 'post', $source );
	}

	/**
	 * Map from our import id meta.
	 *
	 * @param string $type   post or term.
	 * @param string $source Source URL.
	 * @return array<int, int>
	 */
	private function map( string $type, string $source ): array {
		global $wpdb;

		$prefix = self::key( $source, 0 );
		$prefix = substr( $prefix, 0, -1 );
		// Only objects of our own post type / taxonomies: BetterDocs objects on
		// the same site are never matched, whatever meta they carry.
		if ( 'post' === $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- core tables; values prepared.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id AS id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value LIKE %s AND p.post_type = %s", self::ID_META, $wpdb->esc_like( $prefix ) . '%', PostTypes::POST_TYPE ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- core tables; values prepared.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.term_id AS id, m.meta_value FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = m.term_id WHERE m.meta_key = %s AND m.meta_value LIKE %s AND tt.taxonomy IN (%s, %s, %s)", self::ID_META, $wpdb->esc_like( $prefix ) . '%', Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG ), ARRAY_A );
		}

		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) substr( (string) $row['meta_value'], strlen( $prefix ) ) ] = (int) $row['id'];
		}

		return $map;
	}

	/**
	 * Import id value: "{host}:{old id}".
	 *
	 * @param string $source Source URL.
	 * @param int    $id     Old id.
	 */
	public static function key( string $source, int $id ): string {
		$host = (string) wp_parse_url( $source, PHP_URL_HOST );

		return ( '' !== $host ? $host : 'unknown' ) . ':' . $id;
	}

	/**
	 * Source URL of an export.
	 *
	 * @param WxrReader $reader Export.
	 */
	public static function source( WxrReader $reader ): string {
		$site = $reader->site();

		return (string) ( $site['base_url'] ?? '' );
	}

	/**
	 * Whether demo objects are on the site.
	 */
	private function has_demo(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one cheap check.
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT m.meta_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s LIMIT 1", '_fx_docs_demo', PostTypes::POST_TYPE ) );
	}

	/**
	 * Whether an import step is running in this request.
	 */
	public static function running(): bool {
		return self::$running;
	}

	/**
	 * Options with defaults.
	 *
	 * @param array<string, mixed> $options Options.
	 * @return array<string, mixed>
	 */
	private function options( array $options ): array {
		$options = array_merge(
			array(
				'mode'     => 'merge',
				'force'    => false,
				'media'    => 'keep',
				'modified' => array(),
				'links'    => array(),
				'author'   => 0,
				'batch'    => self::BATCH,
			),
			$options
		);

		$options['mode'] = 'sync' === $options['mode'] ? 'sync' : 'merge';

		return $options;
	}

	/**
	 * Import mode: no revisions, no kses (content is trusted admin input,
	 * like the WordPress importer), no search index per save.
	 */
	private function begin(): void {
		self::$running = true;
		add_filter( 'wp_revisions_to_keep', '__return_zero', 99 );
		kses_remove_filters();
		wp_defer_term_counting( true );
	}

	/**
	 * Back to normal.
	 */
	private function end(): void {
		self::$running = false;
		remove_filter( 'wp_revisions_to_keep', '__return_zero', 99 );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			kses_init_filters();
		}
		wp_defer_term_counting( false );
	}
}
