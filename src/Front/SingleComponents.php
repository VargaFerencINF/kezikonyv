<?php
/**
 * Single doc components: TOC, reading time, print, related docs, feedback.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Front;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use WP_Post;
use WP_Query;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the single doc components into the template actions and holds their
 * data logic. Every component can be switched off per KB (KbSettings
 * `components`) or with `fx_docs_component_enabled`.
 *
 * Template actions used (templates/single.php, parts/header.php):
 * - fx_docs_header_after_meta: reading time + print button (10);
 * - fx_docs_single_rail: TOC (10), related docs (20);
 * - fx_docs_after_single_content: "Was this helpful?" vote (10), help form (20).
 */
final class SingleComponents implements Service {

	/**
	 * Bumped whenever docs, categories or tags change; part of the related
	 * docs cache key.
	 */
	public const CACHE_VERSION_OPTION = 'fx_docs_related_cache_version';

	/**
	 * Heading collector.
	 *
	 * @var Toc
	 */
	private Toc $toc;

	/**
	 * View data.
	 *
	 * @var View
	 */
	private View $view;

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Category tree.
	 *
	 * @var CategoryTree
	 */
	private CategoryTree $tree;

	/**
	 * Whether the cache version was already bumped in this request.
	 *
	 * @var bool
	 */
	private bool $bumped = false;

	/**
	 * Constructor.
	 *
	 * @param Toc          $toc       Heading collector.
	 * @param View         $view      View data.
	 * @param Relations    $relations Relations resolver.
	 * @param CategoryTree $tree      Category tree.
	 */
	public function __construct( Toc $toc, View $view, Relations $relations, CategoryTree $tree ) {
		$this->toc       = $toc;
		$this->view      = $view;
		$this->relations = $relations;
		$this->tree      = $tree;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'fx_docs_header_after_meta', array( $this, 'render_tools' ), 10 );
		add_action( 'fx_docs_single_rail', array( $this, 'render_toc' ), 10 );
		add_action( 'fx_docs_single_rail', array( $this, 'render_related' ), 20 );
		add_action( 'fx_docs_after_single_content', array( $this, 'render_helpful' ), 10 );
		add_action( 'fx_docs_after_single_content', array( $this, 'render_help_form' ), 20 );

		add_filter( 'the_content', array( $this, 'keep_inline_link_styles' ), 21 );

		add_action( 'fx_docs_tree_flushed', array( $this, 'bump_cache_version' ) );
		add_action( 'set_object_terms', array( $this, 'on_set_object_terms' ), 10, 4 );
		add_action( 'clean_term_cache', array( $this, 'on_clean_term_cache' ), 10, 2 );
	}

	/**
	 * Links styled in the content itself (button-like links with an inline
	 * colour, imported from the old site) keep that style: the doc CSS of
	 * the mockups sets the link colour and underline with !important, which
	 * beats inline styles (white text on a purple button became invisible).
	 * The inline color / text-decoration declarations of <a> get !important.
	 *
	 * @param string $content Rendered content.
	 */
	public function keep_inline_link_styles( $content ): string {
		$content = (string) $content;
		if ( ! is_singular( PostTypes::POST_TYPE ) || false === stripos( $content, 'style=' ) ) {
			return $content;
		}

		return self::important_link_styles( $content );
	}

	/**
	 * Adds !important to color / text-decoration in inline styles of links.
	 * Public for tests.
	 *
	 * @param string $html HTML.
	 */
	public static function important_link_styles( string $html ): string {
		return (string) preg_replace_callback(
			'#<a\b[^>]*>#i',
			static function ( array $tag ): string {
				return (string) preg_replace_callback(
					'#(\bstyle\s*=\s*)(["\'])(.*?)\2#is',
					static function ( array $attr ): string {
						$css = (string) preg_replace( '#(?<![-\w])(color|text-decoration)\s*:\s*([^;!]+?)\s*(;|$)#i', '$1: $2 !important$3', $attr[3] );
						return $attr[1] . $attr[2] . $css . $attr[2];
					},
					$tag[0]
				);
			},
			$html
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------
	 */

	/**
	 * Reading time and print button under the doc title.
	 *
	 * @param array<string, mixed> $args Header part arguments.
	 */
	public function render_tools( $args ): void {
		$doc = is_array( $args ) ? ( $args['updated'] ?? null ) : null;
		if ( ! $doc instanceof WP_Post || PostTypes::POST_TYPE !== $doc->post_type ) {
			return;
		}

		$kb      = $this->view->current_kb();
		$reading = $this->view->component( 'reading_time', $kb ) ? $this->reading_time( $doc, $kb ) : 0;
		$print   = $this->view->component( 'print', $kb );
		$pdf     = $this->view->component( 'pdf', $kb ) && \Flexium\Docs\Pdf\Exporter::available() ? \Flexium\Docs\Pdf\Exporter::url( $doc ) : '';

		if ( 0 === $reading && ! $print && '' === $pdf ) {
			return;
		}

		fx_docs_get_template_part(
			'doc-tools',
			array(
				'doc'     => $doc,
				'minutes' => $reading,
				'print'   => $print,
				'pdf'     => $pdf,
			)
		);
	}

	/**
	 * Table of contents in the rail.
	 *
	 * @param WP_Post $doc Current doc.
	 */
	public function render_toc( $doc ): void {
		if ( ! $doc instanceof WP_Post ) {
			return;
		}

		$kb = $this->view->current_kb();
		if ( ! $this->view->component( 'toc', $kb ) ) {
			return;
		}

		$headings = $this->toc->headings( $doc->ID );
		$settings = $this->view->kb_settings( $kb );
		if ( array() === $headings || count( $headings ) < max( 1, (int) $settings['toc_min_headings'] ) ) {
			return;
		}

		fx_docs_get_template_part(
			'toc',
			array(
				'headings' => $headings,
				'min'      => (int) min( array_column( $headings, 'level' ) ),
			)
		);
	}

	/**
	 * Related docs box in the rail (mockup: the popular docs box).
	 *
	 * @param WP_Post $doc Current doc.
	 */
	public function render_related( $doc ): void {
		if ( ! $doc instanceof WP_Post ) {
			return;
		}

		$kb = $this->view->current_kb();
		if ( ! $this->view->component( 'related', $kb ) ) {
			return;
		}

		$docs = $this->related( $doc, $kb );
		if ( array() === $docs ) {
			return;
		}

		fx_docs_get_template_part(
			'related',
			array(
				'docs'  => $docs,
				/**
				 * Filters the title of the related docs box.
				 *
				 * @param string  $title Box title.
				 * @param WP_Post $doc   Current doc.
				 */
				'title' => (string) apply_filters( 'fx_docs_related_title', __( 'Related docs', 'flexium-docs' ), $doc ),
			)
		);
	}

	/**
	 * "Was this helpful?" vote.
	 *
	 * @param WP_Post $doc Current doc.
	 */
	public function render_helpful( $doc ): void {
		if ( $doc instanceof WP_Post && $this->view->component( 'feedback', $this->view->current_kb() ) ) {
			fx_docs_get_template_part( 'helpful', array( 'doc' => $doc ) );
		}
	}

	/**
	 * "Need more help?" link + dialog form.
	 *
	 * @param WP_Post $doc Current doc.
	 */
	public function render_help_form( $doc ): void {
		if ( $doc instanceof WP_Post && $this->view->component( 'help_form', $this->view->current_kb() ) ) {
			fx_docs_get_template_part( 'help-form', array( 'doc' => $doc ) );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Data
	 * ------------------------------------------------------------------
	 */

	/**
	 * Estimated reading time in minutes (at least 1).
	 *
	 * @param WP_Post      $doc Doc.
	 * @param WP_Term|null $kb  KB (reading speed setting).
	 */
	public function reading_time( WP_Post $doc, ?WP_Term $kb = null ): int {
		$settings = $this->view->kb_settings( $kb );
		$wpm      = max( 50, (int) $settings['reading_wpm'] );
		$words    = self::word_count( (string) $doc->post_content );
		$minutes  = max( 1, (int) ceil( $words / $wpm ) );

		/**
		 * Filters the reading time of a doc.
		 *
		 * @param int     $minutes Minutes (>= 1).
		 * @param int     $words   Word count.
		 * @param WP_Post $doc     Doc.
		 */
		return max( 1, (int) apply_filters( 'fx_docs_reading_time', $minutes, $words, $doc ) );
	}

	/**
	 * UTF-8 aware word count of post content (markup, block comments and
	 * shortcodes removed).
	 *
	 * @param string $content Raw post content.
	 */
	public static function word_count( string $content ): int {
		$text = wp_strip_all_tags( strip_shortcodes( (string) preg_replace( '/<!--.*?-->/s', '', $content ) ) );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

		return (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', $text );
	}

	/**
	 * Related docs of a doc, in the same KB: docs sharing the most tags
	 * first, then the other docs of its URL category (sidebar order).
	 * Cached in a transient per doc; any doc, category or tag change
	 * invalidates all entries.
	 *
	 * @param WP_Post      $doc Doc.
	 * @param WP_Term|null $kb  Doc KB.
	 * @return WP_Post[]
	 */
	public function related( WP_Post $doc, ?WP_Term $kb = null ): array {
		$settings = $this->view->kb_settings( $kb );
		$limit    = (int) $settings['related_limit'];
		if ( $limit < 1 ) {
			return array();
		}

		$key = 'fx_docs_related_' . $doc->ID . '_' . $limit . '_' . $this->cache_version();
		$ids = get_transient( $key );

		if ( ! is_array( $ids ) ) {
			$ids = $this->compute_related( $doc, $limit );
			set_transient( $key, $ids, DAY_IN_SECONDS );
		}

		/**
		 * Filters the related doc ids of a doc.
		 *
		 * @param int[]   $ids Doc ids, best match first.
		 * @param WP_Post $doc Current doc.
		 */
		$ids = array_map( 'intval', (array) apply_filters( 'fx_docs_related_doc_ids', $ids, $doc ) );

		return $this->view->docs( array_slice( $ids, 0, $limit ) );
	}

	/**
	 * Uncached related docs computation.
	 *
	 * @param WP_Post $doc   Doc.
	 * @param int     $limit Max ids.
	 * @return int[]
	 */
	private function compute_related( WP_Post $doc, int $limit ): array {
		$kb     = $this->relations->doc_url_kb( $doc );
		$kb_id  = null !== $kb ? $kb->term_id : 0;
		$scores = array();

		$tags = wp_get_object_terms( $doc->ID, Taxonomies::TAG, array( 'fields' => 'ids' ) );
		if ( is_array( $tags ) && array() !== $tags ) {
			$query = new WP_Query(
				array(
					'post_type'              => PostTypes::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => 100,
					'post__not_in'           => array( $doc->ID ),
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'orderby'                => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
					'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small result set, cached.
						array(
							'taxonomy' => Taxonomies::TAG,
							'terms'    => array_map( 'intval', $tags ),
						),
					),
				)
			);

			$position = 0;
			foreach ( $query->posts as $id ) {
				$id = (int) $id;
				if ( $kb_id > 0 && ( $this->relations->doc_url_kb( $id )?->term_id ?? 0 ) !== $kb_id ) {
					continue;
				}
				$shared        = wp_get_object_terms( $id, Taxonomies::TAG, array( 'fields' => 'ids' ) );
				$scores[ $id ] = array( is_array( $shared ) ? count( array_intersect( $shared, $tags ) ) : 0, $position++ );
			}

			uasort(
				$scores,
				static fn( array $a, array $b ): int => array( $b[0], $a[1] ) <=> array( $a[0], $b[1] )
			);
		}

		$ids = array_keys( $scores );

		$category = $this->relations->doc_url_category( $doc );
		$node     = null !== $category ? $this->tree->node( $category->term_id ) : null;
		foreach ( null !== $node ? $node['docs'] : array() as $id ) {
			if ( count( $ids ) >= $limit ) {
				break;
			}
			if ( (int) $id !== $doc->ID && ! in_array( (int) $id, $ids, true ) ) {
				$ids[] = (int) $id;
			}
		}

		return array_slice( array_map( 'intval', $ids ), 0, $limit );
	}

	/*
	 * ------------------------------------------------------------------
	 * Cache invalidation
	 * ------------------------------------------------------------------
	 */

	/**
	 * Current related-docs cache version.
	 */
	private function cache_version(): string {
		// A later change in this request must bump again.
		$this->bumped = false;

		$version = (string) get_option( self::CACHE_VERSION_OPTION, '' );
		if ( '' === $version ) {
			$version = '1';
			add_option( self::CACHE_VERSION_OPTION, $version, '', true );
		}

		return $version;
	}

	/**
	 * Invalidates every cached related-docs list (old transients expire).
	 */
	public function bump_cache_version(): void {
		if ( $this->bumped ) {
			return;
		}
		$this->bumped = true;
		update_option( self::CACHE_VERSION_OPTION, (string) ( (int) get_option( self::CACHE_VERSION_OPTION, 1 ) + 1 ), true );
	}

	/**
	 * Tag assignments changed.
	 *
	 * @param int    $object_id Object id.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy ids.
	 * @param string $taxonomy  Taxonomy.
	 */
	public function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( Taxonomies::TAG === $taxonomy ) {
			$this->bump_cache_version();
		}
	}

	/**
	 * Tag terms changed.
	 *
	 * @param int[]  $ids      Term ids.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_clean_term_cache( $ids, $taxonomy ): void {
		if ( Taxonomies::TAG === $taxonomy ) {
			$this->bump_cache_version();
		}
	}
}
