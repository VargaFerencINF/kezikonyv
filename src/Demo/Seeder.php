<?php
/**
 * Creates and removes the demo database (Phase 3b).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Demo;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Settings\KbSettings;
use RuntimeException;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Every object the seeder creates carries the `_fx_docs_demo` meta. The seeder
 * only updates or deletes objects with that marker; when a demo slug is taken
 * by a real (unmarked) object it stops before writing anything.
 *
 * Demo data uses our own `_fx_docs_*` keys (the BetterDocs fallback is covered
 * by the smoke test fixture).
 */
final class Seeder {

	public const MARKER = '_fx_docs_demo';

	/**
	 * Meta accessor.
	 *
	 * @var Meta
	 */
	private Meta $meta;

	/**
	 * Per-KB settings store.
	 *
	 * @var KbSettings
	 */
	private KbSettings $kb_settings;

	/**
	 * Category tree (flushed after seeding).
	 *
	 * @var CategoryTree
	 */
	private CategoryTree $tree;

	/**
	 * Constructor.
	 *
	 * @param Meta         $meta        Meta accessor.
	 * @param KbSettings   $kb_settings Per-KB settings.
	 * @param CategoryTree $tree        Category tree.
	 */
	public function __construct( Meta $meta, KbSettings $kb_settings, CategoryTree $tree ) {
		$this->meta        = $meta;
		$this->kb_settings = $kb_settings;
		$this->tree        = $tree;
	}

	/**
	 * Slugs of the demo data that are taken by objects without the marker.
	 *
	 * @return string[] Human-readable conflicts, empty when seeding is safe.
	 */
	public function conflicts(): array {
		$conflicts = array();

		foreach ( array_keys( DemoData::knowledge_bases() ) as $slug ) {
			$term = get_term_by( 'slug', $slug, Taxonomies::KB );
			if ( $term instanceof WP_Term && ! $this->is_demo_term( $term->term_id ) ) {
				$conflicts[] = Taxonomies::KB . ": $slug";
			}
		}
		foreach ( array_keys( DemoData::categories() ) as $slug ) {
			$term = get_term_by( 'slug', $slug, Taxonomies::CATEGORY );
			if ( $term instanceof WP_Term && ! $this->is_demo_term( $term->term_id ) ) {
				$conflicts[] = Taxonomies::CATEGORY . ": $slug";
			}
		}
		foreach ( array_keys( DemoData::tags() ) as $slug ) {
			$term = get_term_by( 'slug', $slug, Taxonomies::TAG );
			if ( $term instanceof WP_Term && ! $this->is_demo_term( $term->term_id ) ) {
				$conflicts[] = Taxonomies::TAG . ": $slug";
			}
		}
		foreach ( array_keys( DemoData::docs() ) as $slug ) {
			$post = $this->find_doc( $slug );
			if ( null !== $post && ! $this->is_demo_post( $post->ID ) ) {
				$conflicts[] = "docs: $slug";
			}
		}

		return $conflicts;
	}

	/**
	 * Creates or updates the demo data. Idempotent.
	 *
	 * @return array{attachments: int, knowledge_bases: int, categories: int, docs: int, tags: int}
	 * @throws RuntimeException When a demo slug is used by a non-demo object.
	 */
	public function seed(): array {
		$conflicts = $this->conflicts();
		if ( array() !== $conflicts ) {
			throw new RuntimeException( esc_html( 'Demo slugs are already used by real content, nothing was written: ' . implode( ', ', $conflicts ) ) );
		}

		$attachments = $this->seed_attachments();
		$kbs         = $this->seed_knowledge_bases();
		$categories  = $this->seed_categories( $kbs, $attachments );
		$docs        = $this->seed_docs( $kbs, $categories, $attachments );

		$tags = array();
		foreach ( DemoData::tags() as $tag_slug => $tag ) {
			$tags[ $tag_slug ] = $this->upsert_term( Taxonomies::TAG, $tag_slug, $tag['name'], '', 0 );
			foreach ( $tag['docs'] as $doc_slug ) {
				wp_set_object_terms( $docs[ $doc_slug ], array( $tags[ $tag_slug ] ), Taxonomies::TAG, true );
			}
		}

		foreach ( DemoData::doc_orders() as $cat_slug => $doc_slugs ) {
			$ids = array_map( static fn( string $slug ): int => $docs[ $slug ], $doc_slugs );
			$this->meta->set_category_docs_order( $categories[ $cat_slug ], $ids );
		}

		foreach ( DemoData::landing_groups() as $kb_slug => $groups ) {
			$value = array();
			foreach ( $groups as $group ) {
				$value[] = array(
					'label'    => $group['label'],
					'icon'     => $group['icon'] ?? '',
					'term_ids' => array_map( static fn( string $slug ): int => $categories[ $slug ], $group['categories'] ),
				);
			}
			$this->kb_settings->update( $kbs[ $kb_slug ], array( 'landing_groups' => $value ) );
		}

		// Both KBs use the demo header image (hero, category / doc headers).
		foreach ( $kbs as $kb_id ) {
			$this->kb_settings->update( $kb_id, array( 'hero_image_id' => $attachments['hero'] ) );
		}

		$this->tree->flush();

		/**
		 * Fires after the demo database was created or updated.
		 *
		 * @param array<string, array<string, int>> $ids Ids by type and slug/key.
		 */
		do_action(
			'fx_docs_demo_seeded',
			array(
				'attachments'     => $attachments,
				'knowledge_bases' => $kbs,
				'categories'      => $categories,
				'docs'            => $docs,
				'tags'            => $tags,
			)
		);

		return array(
			'attachments'     => count( $attachments ),
			'knowledge_bases' => count( $kbs ),
			'categories'      => count( $categories ),
			'docs'            => count( $docs ),
			'tags'            => count( $tags ),
		);
	}

	/**
	 * Deletes every object with the demo marker (and nothing else).
	 *
	 * @return array{docs: int, categories: int, knowledge_bases: int, tags: int, attachments: int}
	 */
	public function reset(): array {
		$counts = array(
			'docs'            => 0,
			'categories'      => 0,
			'knowledge_bases' => 0,
			'tags'            => 0,
			'attachments'     => 0,
		);

		foreach ( $this->demo_post_ids( PostTypes::POST_TYPE ) as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				++$counts['docs'];
			}
		}
		foreach ( $this->demo_post_ids( 'attachment' ) as $id ) {
			if ( wp_delete_attachment( $id, true ) ) {
				++$counts['attachments'];
			}
		}
		foreach ( array(
			Taxonomies::CATEGORY => 'categories',
			Taxonomies::KB       => 'knowledge_bases',
			Taxonomies::TAG      => 'tags',
		) as $taxonomy => $key ) {
			// Children first, so no orphan is re-parented on the way.
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'meta_key'   => self::MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small demo set, admin/CLI only.
				)
			);
			$terms = is_array( $terms ) ? $terms : array();
			usort( $terms, static fn( WP_Term $a, WP_Term $b ): int => count( get_ancestors( $b->term_id, $taxonomy, 'taxonomy' ) ) <=> count( get_ancestors( $a->term_id, $taxonomy, 'taxonomy' ) ) );
			foreach ( $terms as $term ) {
				if ( true === wp_delete_term( $term->term_id, $taxonomy ) ) {
					++$counts[ $key ];
				}
			}
		}

		$this->tree->flush();

		/**
		 * Fires after the demo database was removed.
		 *
		 * @param array<string, int> $counts Deleted objects by type.
		 */
		do_action( 'fx_docs_demo_reset', $counts );

		return $counts;
	}

	/**
	 * URL checks of the demo (canonical 200s, redirects, 404s).
	 *
	 * @return array<int, array{type: string, slug: string, path: string, status: int, target: string, case: string}>
	 */
	public static function expected_urls(): array {
		return DemoData::url_checks();
	}

	/*
	 * ------------------------------------------------------------------
	 * Steps
	 * ------------------------------------------------------------------
	 */

	/**
	 * Copies the demo files into uploads and registers them as attachments.
	 *
	 * @return array<string, int> Key => attachment id.
	 * @throws RuntimeException When the uploads folder is not writable.
	 */
	private function seed_attachments(): array {
		$ids     = array();
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			throw new RuntimeException( esc_html( 'Uploads folder not available: ' . $uploads['error'] ) );
		}

		foreach ( DemoData::attachments() as $key => $item ) {
			$existing = $this->demo_post_ids( 'attachment', $key );
			if ( array() !== $existing ) {
				$ids[ $key ] = $existing[0];
				continue;
			}

			$name   = 'fx-docs-demo-' . $item['file'];
			$target = trailingslashit( $uploads['path'] ) . wp_unique_filename( $uploads['path'], $name );
			if ( ! copy( FX_DOCS_DIR . 'assets/demo/' . $item['file'], $target ) ) {
				throw new RuntimeException( esc_html( "Could not copy {$item['file']} to uploads." ) );
			}

			$id = wp_insert_attachment(
				array(
					'post_title'     => $item['title'],
					'post_mime_type' => 'image/svg+xml',
					'post_status'    => 'inherit',
					'guid'           => trailingslashit( $uploads['url'] ) . basename( $target ),
				),
				$target,
				0,
				true
			);
			if ( is_wp_error( $id ) ) {
				throw new RuntimeException( esc_html( $id->get_error_message() ) );
			}

			// SVGs get no generated metadata; store the intrinsic size so
			// wp_get_attachment_image() prints width/height.
			$size = $this->svg_size( $target );
			wp_update_attachment_metadata(
				$id,
				array(
					'width'  => $size[0],
					'height' => $size[1],
					'file'   => _wp_relative_upload_path( $target ),
				)
			);
			update_post_meta( $id, '_wp_attachment_image_alt', $item['alt'] );
			update_post_meta( $id, self::MARKER, $key );
			$ids[ $key ] = $id;
		}

		return $ids;
	}

	/**
	 * Creates / updates the KB terms.
	 *
	 * @return array<string, int> Slug => term id.
	 */
	private function seed_knowledge_bases(): array {
		$ids = array();
		foreach ( DemoData::knowledge_bases() as $slug => $kb ) {
			$id = $this->upsert_term( Taxonomies::KB, $slug, $kb['name'], $kb['description'], 0 );
			$this->meta->set_term_order( $id, $kb['order'] );
			$ids[ $slug ] = $id;
		}

		return $ids;
	}

	/**
	 * Creates / updates the categories (parents first).
	 *
	 * @param array<string, int> $kbs         KB ids by slug.
	 * @param array<string, int> $attachments Attachment ids by key.
	 * @return array<string, int> Slug => term id.
	 */
	private function seed_categories( array $kbs, array $attachments ): array {
		$ids = array();
		foreach ( DemoData::categories() as $slug => $category ) {
			$parent       = '' === $category['parent'] ? 0 : $ids[ $category['parent'] ];
			$id           = $this->upsert_term( Taxonomies::CATEGORY, $slug, $category['name'], $category['description'], $parent );
			$ids[ $slug ] = $id;

			$this->meta->set_category_kb( $id, null === $category['kb'] ? 0 : $kbs[ $category['kb'] ] );
			$this->meta->set_term_order( $id, $category['order'] );
			$this->meta->set_category_icon_id( $id, null === $category['icon'] ? 0 : $attachments[ $category['icon'] ] );
			// Icon-set icon (D4): wins over the image and clears it.
			$this->meta->set_category_icon( $id, (string) ( $category['glyph'] ?? '' ) );
		}

		return $ids;
	}

	/**
	 * Creates / updates the docs and their terms.
	 *
	 * @param array<string, int> $kbs         KB ids by slug.
	 * @param array<string, int> $categories  Category ids by slug.
	 * @param array<string, int> $attachments Attachment ids by key.
	 * @return array<string, int> Slug => post id.
	 * @throws RuntimeException On insert errors.
	 */
	private function seed_docs( array $kbs, array $categories, array $attachments ): array {
		$ids     = array();
		$authors = get_users(
			array(
				'role__in' => array( 'administrator', 'editor' ),
				'number'   => 1,
				'fields'   => 'ID',
			)
		);
		$author  = (int) ( $authors[0] ?? 0 );

		foreach ( DemoData::docs() as $slug => $doc ) {
			$content = $this->render_placeholders( DemoData::content( $doc['content'], $doc['title'] ), $attachments );
			$postarr = array(
				'post_type'    => PostTypes::POST_TYPE,
				'post_name'    => $slug,
				'post_title'   => $doc['title'],
				'post_content' => $content,
				'post_status'  => $doc['status'],
				'post_author'  => $author,
				'meta_input'   => array( self::MARKER => '1' ),
			);

			$existing = $this->find_doc( $slug );
			if ( null !== $existing ) {
				$postarr['ID'] = $existing->ID;
			}

			$id = wp_insert_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $id ) ) {
				throw new RuntimeException( esc_html( "Doc $slug: " . $id->get_error_message() ) );
			}

			wp_set_object_terms( $id, array_map( static fn( string $s ): int => $categories[ $s ], $doc['categories'] ), Taxonomies::CATEGORY );
			wp_set_object_terms( $id, null === $doc['kb'] ? array() : array( $kbs[ $doc['kb'] ] ), Taxonomies::KB );

			delete_post_meta( $id, '_wp_old_slug' );
			foreach ( $doc['old_slugs'] as $old ) {
				add_post_meta( $id, '_wp_old_slug', $old );
			}

			$ids[ $slug ] = $id;
		}

		return $ids;
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * Inserts or updates a demo term.
	 *
	 * @param string $taxonomy    Taxonomy.
	 * @param string $slug        Slug.
	 * @param string $name        Name.
	 * @param string $description Description.
	 * @param int    $parent_id   Parent term id.
	 * @return int Term id.
	 * @throws RuntimeException On insert/update errors.
	 */
	private function upsert_term( string $taxonomy, string $slug, string $name, string $description, int $parent_id ): int {
		$args = array(
			'slug'        => $slug,
			'description' => $description,
			'parent'      => $parent_id,
		);

		$existing = get_term_by( 'slug', $slug, $taxonomy );
		$result   = $existing instanceof WP_Term
			? wp_update_term( $existing->term_id, $taxonomy, array_merge( $args, array( 'name' => $name ) ) )
			: wp_insert_term( $name, $taxonomy, $args );

		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( esc_html( "$taxonomy $slug: " . $result->get_error_message() ) );
		}

		$id = (int) $result['term_id'];
		update_term_meta( $id, self::MARKER, '1' );

		return $id;
	}

	/**
	 * Replaces {{image:key}} with an image block.
	 *
	 * @param string             $content     Block markup.
	 * @param array<string, int> $attachments Attachment ids by key.
	 */
	private function render_placeholders( string $content, array $attachments ): string {
		return (string) preg_replace_callback(
			'/\{\{image:([a-z0-9-]+)\}\}/',
			static function ( array $m ) use ( $attachments ): string {
				$id = $attachments[ $m[1] ] ?? 0;
				if ( 0 === $id ) {
					return '';
				}
				return DemoData::image_block( $id, (string) wp_get_attachment_url( $id ), (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			},
			$content
		);
	}

	/**
	 * A doc by slug in any status, or null.
	 *
	 * @param string $slug Post name.
	 */
	private function find_doc( string $slug ): ?WP_Post {
		$posts = get_posts(
			array(
				'post_type'        => PostTypes::POST_TYPE,
				'name'             => $slug,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'numberposts'      => 1,
				'suppress_filters' => true,
			)
		);

		return $posts[0] ?? null;
	}

	/**
	 * Ids of demo-marked posts of a type (optionally with a given marker value).
	 *
	 * @param string $post_type Post type.
	 * @param string $value     Marker value, '' = any.
	 * @return int[]
	 */
	private function demo_post_ids( string $post_type, string $value = '' ): array {
		$meta_query = array(
			array(
				'key'     => self::MARKER,
				'compare' => 'EXISTS',
			),
		);
		if ( '' !== $value ) {
			$meta_query = array(
				array(
					'key'   => self::MARKER,
					'value' => $value,
				),
			);
		}

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => $post_type,
					'post_status'      => 'any',
					'numberposts'      => -1,
					'fields'           => 'ids',
					'meta_query'       => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small demo set, admin/CLI only.
					'suppress_filters' => true,
				)
			)
		);
	}

	/**
	 * Whether a term carries the demo marker.
	 *
	 * @param int $term_id Term id.
	 */
	private function is_demo_term( int $term_id ): bool {
		return '' !== (string) get_term_meta( $term_id, self::MARKER, true );
	}

	/**
	 * Whether a post carries the demo marker.
	 *
	 * @param int $post_id Post id.
	 */
	private function is_demo_post( int $post_id ): bool {
		return '' !== (string) get_post_meta( $post_id, self::MARKER, true );
	}

	/**
	 * Width/height from an SVG's attributes (fallback 64×64).
	 *
	 * @param string $file Absolute path.
	 * @return int[]
	 */
	private function svg_size( string $file ): array {
		$head = (string) file_get_contents( $file, false, null, 0, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file we just copied.
		$w    = preg_match( '/\swidth="(\d+)"/', $head, $mw ) ? (int) $mw[1] : 64;
		$h    = preg_match( '/\sheight="(\d+)"/', $head, $mh ) ? (int) $mh[1] : 64;

		return array( $w, $h );
	}
}
