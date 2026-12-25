<?php
/**
 * Data for the front-end templates.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Front;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Search\Frontend;
use Flexium\Docs\Settings\KbSettings;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Builds plain arrays for the templates, so template files (and theme
 * overrides) contain markup only. Every builder is filterable
 * (`fx_docs_view_{name}`).
 */
final class View {

	/**
	 * Category tree.
	 *
	 * @var CategoryTree
	 */
	private CategoryTree $tree;

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Per-KB settings.
	 *
	 * @var KbSettings
	 */
	private KbSettings $kb_settings;

	/**
	 * Whether the docs of the current KB are loaded (prime()).
	 *
	 * @var bool
	 */
	private bool $primed_kb = false;

	/**
	 * Constructor.
	 *
	 * @param CategoryTree $tree        Category tree.
	 * @param Relations    $relations   Relations resolver.
	 * @param KbSettings   $kb_settings Per-KB settings.
	 */
	public function __construct( CategoryTree $tree, Relations $relations, KbSettings $kb_settings ) {
		$this->tree        = $tree;
		$this->relations   = $relations;
		$this->kb_settings = $kb_settings;
	}

	/*
	 * ------------------------------------------------------------------
	 * Context
	 * ------------------------------------------------------------------
	 */

	/**
	 * The KB of the current request (KB home, category, doc), or null.
	 */
	public function current_kb(): ?WP_Term {
		$object = get_queried_object();

		if ( $object instanceof WP_Term && Taxonomies::KB === $object->taxonomy ) {
			return $object;
		}
		if ( $object instanceof WP_Term && Taxonomies::CATEGORY === $object->taxonomy ) {
			return $this->relations->category_url_kb( $object );
		}
		if ( $object instanceof WP_Post && PostTypes::POST_TYPE === $object->post_type ) {
			return $this->relations->doc_url_kb( $object );
		}

		return null;
	}

	/**
	 * Settings of a KB (defaults when null).
	 *
	 * @param WP_Term|null $kb KB term.
	 * @return array<string, mixed>
	 */
	public function kb_settings( ?WP_Term $kb ): array {
		return $this->kb_settings->get( $kb ?? 0 );
	}

	/**
	 * Whether a single-doc / archive component is on for a KB.
	 *
	 * @param string       $component Component key (KbSettings::COMPONENTS).
	 * @param WP_Term|null $kb        KB term.
	 */
	public function component( string $component, ?WP_Term $kb ): bool {
		$settings = $this->kb_settings( $kb );

		/**
		 * Filters whether a template component renders.
		 *
		 * @param bool         $enabled   From the KB settings.
		 * @param string       $component Component key.
		 * @param WP_Term|null $kb        KB term.
		 */
		return (bool) apply_filters( 'fx_docs_component_enabled', ! empty( $settings['components'][ $component ] ), $component, $kb );
	}

	/**
	 * Header image URL of a KB ('' when none).
	 *
	 * @param WP_Term|null $kb KB term.
	 */
	public function header_image( ?WP_Term $kb ): string {
		$id  = (int) ( $this->kb_settings( $kb )['hero_image_id'] ?? 0 );
		$url = $id ? (string) wp_get_attachment_image_url( $id, 'full' ) : '';

		/**
		 * Filters the KB header image (hero photo, header folder photo).
		 *
		 * @param string       $url Image URL ('' = no image).
		 * @param WP_Term|null $kb  KB term.
		 */
		return (string) apply_filters( 'fx_docs_header_image', $url, $kb );
	}

	/*
	 * ------------------------------------------------------------------
	 * Breadcrumbs
	 * ------------------------------------------------------------------
	 */

	/**
	 * Breadcrumb trail: Home › Docs › KB › category chain › doc. The last item
	 * is the current page (no URL for docs, aria-current link for archives,
	 * as in the mockups).
	 *
	 * @return array<int, array{label: string, url: string, current: bool}>
	 */
	public function breadcrumbs(): array {
		$items = array(
			$this->crumb( __( 'Home', 'flexium-docs' ), home_url( '/' ) ),
			$this->crumb( (string) get_post_type_object( PostTypes::POST_TYPE )->labels->name, (string) get_post_type_archive_link( PostTypes::POST_TYPE ) ),
		);

		$object = get_queried_object();
		$kb     = $this->current_kb();

		if ( null !== $kb ) {
			$items[] = $this->crumb( $kb->name, self::term_url( $kb ) );
		}

		$chain = array();
		if ( $object instanceof WP_Term && Taxonomies::CATEGORY === $object->taxonomy ) {
			$chain = $this->relations->category_chain( $object );
		} elseif ( $object instanceof WP_Post ) {
			$category = $this->relations->doc_url_category( $object );
			$chain    = null !== $category ? $this->relations->category_chain( $category ) : array();
		}
		foreach ( $chain as $term ) {
			$items[] = $this->crumb( $term->name, self::term_url( $term ) );
		}

		if ( $object instanceof WP_Term && Taxonomies::TAG === $object->taxonomy ) {
			$items[] = $this->crumb( $object->name, self::term_url( $object ) );
		}
		if ( $object instanceof WP_Post ) {
			$items[] = $this->crumb( get_the_title( $object ), '' );
		}

		if ( is_post_type_archive( PostTypes::POST_TYPE ) ) {
			$items = array_slice( $items, 0, 2 );
		}

		// Search results page: "Search" after the root / KB.
		if ( Frontend::is_search_page() ) {
			$items[] = $this->crumb( __( 'Search', 'flexium-docs' ), (string) remove_query_arg( 'paged', (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- escaped on output.
		}

		$last                      = count( $items ) - 1;
		$items[ $last ]['current'] = true;

		/**
		 * Filters the breadcrumb trail.
		 *
		 * @param array<int, array{label: string, url: string, current: bool}> $items Trail.
		 */
		return (array) apply_filters( 'fx_docs_view_breadcrumbs', $items );
	}

	/**
	 * One breadcrumb item.
	 *
	 * @param string $label Label.
	 * @param string $url   URL.
	 * @return array{label: string, url: string, current: bool}
	 */
	private function crumb( string $label, string $url ): array {
		return array(
			'label'   => $label,
			'url'     => $url,
			'current' => false,
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Landing groups, sidebar
	 * ------------------------------------------------------------------
	 */

	/**
	 * Top-level categories of a KB in landing groups. Categories that are in
	 * no group form a last group with the label "Categories" (or the only
	 * group, without a label, when the KB has no groups at all). On the home
	 * page ($landing) of a KB with groups, categories in no group are left out.
	 *
	 * @param WP_Term $kb      KB term.
	 * @param bool    $landing For the KB home page.
	 * @return array<int, array{id: string, label: string, icon: string, nodes: array<int, array<string, mixed>>}>
	 */
	public function groups( WP_Term $kb, bool $landing = false ): array {
		$roots = array();
		foreach ( $this->tree->kb_tree( $kb ) as $node ) {
			$roots[ $node['id'] ] = $node;
		}

		$groups = array();
		$used   = array();
		foreach ( (array) ( $this->kb_settings( $kb )['landing_groups'] ?? array() ) as $i => $group ) {
			$nodes = array();
			foreach ( (array) $group['term_ids'] as $term_id ) {
				if ( isset( $roots[ $term_id ] ) ) {
					$nodes[]          = $roots[ $term_id ];
					$used[ $term_id ] = true;
				}
			}
			if ( array() !== $nodes ) {
				$groups[] = array(
					'id'    => 'fxd-g-' . ( $i + 1 ) . '-' . sanitize_title( $group['label'] ),
					'label' => (string) $group['label'],
					'icon'  => '' !== (string) ( $group['icon'] ?? '' ) ? (string) $group['icon'] : 'folder',
					'nodes' => $nodes,
				);
			}
		}

		$rest = array_values( array_diff_key( $roots, $used ) );
		// Home page with tabs: categories without a tab are not shown there
		// (the sidebar keeps them, so every doc stays reachable).
		if ( $landing && array() !== $groups ) {
			$rest = array();
		}
		if ( array() !== $rest ) {
			$groups[] = array(
				'id'    => 'fxd-g-rest',
				'label' => array() === $groups ? '' : __( 'Categories', 'flexium-docs' ),
				'icon'  => 'folder',
				'nodes' => $rest,
			);
		}

		/**
		 * Filters the landing groups of a KB (also used by the sidebar).
		 *
		 * @param array<int, array<string, mixed>> $groups  Groups.
		 * @param WP_Term                          $kb      KB term.
		 * @param bool                             $landing For the KB home page.
		 */
		return (array) apply_filters( 'fx_docs_view_groups', $groups, $kb, $landing );
	}

	/**
	 * Sidebar data: the KB's groups, with the top-level category that holds
	 * the current page marked `current`.
	 *
	 * @param WP_Term $kb          KB term.
	 * @param int     $category_id Current category (archive or the doc's URL category), 0 = none.
	 * @param int     $doc_id      Current doc, 0 = none.
	 * @return array{groups: array<int, array<string, mixed>>, current_root: int, current_category: int, current_doc: int}
	 */
	public function sidebar( WP_Term $kb, int $category_id = 0, int $doc_id = 0 ): array {
		$this->prime( array() );
		$root_id = 0;
		if ( $category_id ) {
			$chain   = $this->relations->category_chain( $category_id );
			$root_id = array() !== $chain ? $chain[0]->term_id : 0;
		}

		return array(
			'groups'           => $this->groups( $kb ),
			'current_root'     => $root_id,
			'current_category' => $category_id,
			'current_doc'      => $doc_id,
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Docs
	 * ------------------------------------------------------------------
	 */

	/**
	 * Published docs by id, primed in one query.
	 *
	 * @param int[] $ids Doc ids.
	 * @return WP_Post[]
	 */
	public function docs( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}

		$this->prime( $ids );

		return array_values(
			array_filter(
				array_map( 'get_post', $ids ),
				static fn( $post ): bool => $post instanceof WP_Post && 'publish' === $post->post_status
			)
		);
	}

	/**
	 * Loads docs with their terms (KB, categories) and meta (URL category)
	 * in three queries: every permalink of a list needs them. The first
	 * call of a request loads every doc of the current KB at once (cards,
	 * sidebar tree and lists then cost no queries); later calls only what
	 * is still missing.
	 *
	 * @param int[] $ids Doc ids.
	 */
	public function prime( array $ids ): void {
		if ( ! $this->primed_kb ) {
			$this->primed_kb = true;
			$kb              = $this->current_kb();
			if ( null !== $kb ) {
				$terms = array();
				$walk  = static function ( array $nodes ) use ( &$walk, &$terms ): void {
					foreach ( $nodes as $node ) {
						$terms[] = (int) $node['id'];
						$walk( $node['children'] );
					}
				};
				$walk( $this->tree->kb_tree( $kb ) );
				foreach ( $this->tree->kb_tree( $kb ) as $node ) {
					$ids = array_merge( $ids, $this->subtree_doc_ids( $node ) );
				}
				$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
				// Category terms with their meta (links, icons, KB).
				$terms[] = $kb->term_id;
				_prime_term_caches( $terms, false );
				update_termmeta_cache( $terms );
			}
		}
		if ( array() === $ids ) {
			return;
		}

		_prime_post_caches( $ids, false, false );
		update_object_term_cache( $ids, PostTypes::POST_TYPE );
		update_postmeta_cache( $ids );
	}

	/**
	 * Whether a doc is a video doc (its content embeds a video): gets the
	 * video icon in lists.
	 *
	 * @param WP_Post $doc Doc.
	 */
	public function is_video( WP_Post $doc ): bool {
		$content = (string) $doc->post_content;
		// Block editor: an embed block of YouTube / Vimeo. Classic editor: the
		// link alone on its line (oEmbed), an [embed] shortcode or an iframe.
		$video = ( str_contains( $content, 'wp:embed' ) && ( str_contains( $content, 'youtube' ) || str_contains( $content, 'vimeo' ) ) )
			|| 1 === preg_match( '~(?:^|\n|<p>)\s*https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch|shorts|embed)|youtu\.be/|vimeo\.com/)\S*\s*(?:</p>|\r?\n|$)~i', $content )
			|| 1 === preg_match( '~\[embed[^\]]*\][^\[]*(?:youtube\.com|youtu\.be|vimeo\.com)|<iframe[^>]+(?:youtube(?:-nocookie)?\.com|vimeo\.com)~i', $content );

		/**
		 * Filters whether a doc counts as a video doc.
		 *
		 * @param bool    $video Detected.
		 * @param WP_Post $doc   Doc.
		 */
		return (bool) apply_filters( 'fx_docs_is_video_doc', $video || str_contains( $content, '<video' ), $doc );
	}

	/**
	 * Previous / next doc in the doc's URL category (sidebar order).
	 *
	 * @param WP_Post $doc Doc.
	 * @return array{prev: ?WP_Post, next: ?WP_Post}
	 */
	public function adjacent( WP_Post $doc ): array {
		$category = $this->relations->doc_url_category( $doc );
		$node     = null !== $category ? $this->tree->node( $category->term_id ) : null;
		$ids      = null !== $node ? $node['docs'] : array();
		$pos      = array_search( $doc->ID, $ids, true );

		$result = array(
			'prev' => null,
			'next' => null,
		);
		if ( false !== $pos ) {
			$result['prev'] = $pos > 0 ? get_post( $ids[ $pos - 1 ] ) : null;
			$result['next'] = isset( $ids[ $pos + 1 ] ) ? get_post( $ids[ $pos + 1 ] ) : null;
		}

		/**
		 * Filters the previous / next doc.
		 *
		 * @param array{prev: ?WP_Post, next: ?WP_Post} $result Adjacent docs.
		 * @param WP_Post                               $doc    Current doc.
		 */
		return (array) apply_filters( 'fx_docs_view_adjacent', $result, $doc );
	}

	/**
	 * Share links of a URL.
	 *
	 * @param string $url   Page URL.
	 * @param string $title Page title.
	 * @return array<int, array{label: string, icon: string, url: string}>
	 */
	public function share_links( string $url, string $title ): array {
		$u     = rawurlencode( $url );
		$links = array(
			array(
				'label' => 'Facebook',
				'icon'  => 'facebook',
				'url'   => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
			),
			array(
				'label' => 'X',
				'icon'  => 'x',
				'url'   => 'https://twitter.com/intent/tweet?url=' . $u . '&text=' . rawurlencode( $title ),
			),
			array(
				'label' => 'LinkedIn',
				'icon'  => 'linkedin',
				'url'   => 'https://www.linkedin.com/shareArticle?mini=true&url=' . $u,
			),
		);

		/**
		 * Filters the share links of a doc.
		 *
		 * @param array<int, array{label: string, icon: string, url: string}> $links Links.
		 * @param string                                                      $url   Page URL.
		 */
		return (array) apply_filters( 'fx_docs_view_share_links', $links, $url );
	}

	/**
	 * The category tree node of a term (with children, docs, counts).
	 *
	 * @param int $category_id doc_category term id.
	 * @return array<string, mixed>|null
	 */
	public function node( int $category_id ): ?array {
		return $this->tree->node( $category_id );
	}

	/**
	 * Unique published docs of a node and its descendants, in tree order.
	 *
	 * @param array<string, mixed> $node Tree node.
	 * @return int[]
	 */
	public function subtree_doc_ids( array $node ): array {
		$ids = $node['docs'];
		foreach ( $node['children'] as $child ) {
			$ids = array_merge( $ids, $this->subtree_doc_ids( $child ) );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Unique published doc ids of a KB (every top-level category subtree).
	 *
	 * @param WP_Term $kb KB term.
	 * @return int[]
	 */
	public function kb_doc_ids( WP_Term $kb ): array {
		$ids = array();
		foreach ( $this->tree->kb_tree( $kb ) as $node ) {
			$ids = array_merge( $ids, $this->subtree_doc_ids( $node ) );
		}

		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Most recently updated docs of a KB (KB home designs explorer / bento).
	 *
	 * @param WP_Term $kb    KB term.
	 * @param int     $limit Max docs.
	 * @return WP_Post[]
	 */
	public function recent( WP_Term $kb, int $limit = 5 ): array {
		$docs = $this->docs( $this->kb_doc_ids( $kb ) );
		usort(
			$docs,
			static function ( WP_Post $a, WP_Post $b ): int {
				$by = strcmp( $b->post_modified_gmt, $a->post_modified_gmt );
				return 0 !== $by ? $by : $a->ID <=> $b->ID;
			}
		);

		return array_slice( $docs, 0, max( 0, $limit ) );
	}

	/**
	 * Category icon <img> src: the term's icon, else the default line icon.
	 *
	 * @param array<string, mixed> $node Tree node.
	 */
	public function category_icon_src( array $node ): string {
		$url = ! empty( $node['icon_id'] ) ? (string) wp_get_attachment_image_url( (int) $node['icon_id'], 'thumbnail' ) : '';

		return '' !== $url ? $url : Icons::data_uri( 'folder' );
	}

	/**
	 * Category icon markup: the icon-set icon as inline SVG (stroke =
	 * currentColor, so CSS colours it), else the image icon or the default
	 * line icon as <img>. Escaped; print it with fx_docs_category_icon().
	 *
	 * @param array<string, mixed> $node      Tree node.
	 * @param int                  $size      Width/height in px.
	 * @param string               $css_class Class of the <svg> / <img>.
	 * @param bool                 $svg       Default icon as inline SVG (brand colour) instead of an <img>.
	 */
	public function category_icon( array $node, int $size = 24, string $css_class = '', bool $svg = false ): string {
		$icon = (string) ( $node['icon'] ?? '' );
		if ( '' === $icon && $svg && '' === ( ! empty( $node['icon_id'] ) ? (string) wp_get_attachment_image_url( (int) $node['icon_id'], 'thumbnail' ) : '' ) ) {
			$icon = 'folder';
		}
		$css_class = trim( $css_class . ' fx-docs-cat-ic' );
		if ( '' !== $icon ) {
			$markup = Icons::svg( $icon, $size );
			if ( '' !== $markup ) {
				return (string) preg_replace( '/^<svg /', '<svg class="' . esc_attr( $css_class . ' fx-docs-cat-ic--svg' ) . '" ', $markup );
			}
		}

		return sprintf(
			'<img class="%1$s" src="%2$s" alt="" width="%3$d" height="%3$d" loading="lazy">',
			esc_attr( $css_class ),
			esc_url( $this->category_icon_src( $node ), array( 'http', 'https', 'data' ) ),
			$size
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Embeds (shortcodes, Phase 8)
	 * ------------------------------------------------------------------
	 */

	/**
	 * Tree nodes for a shortcode: the listed categories (ids or slugs, in
	 * the given order), or the top-level categories of the KB in landing
	 * page order (landing groups one after the other).
	 *
	 * @param WP_Term|null $kb    KB (null: the default KB).
	 * @param string       $terms Comma-separated term ids or slugs ('' = all top-level).
	 * @return array<int, array<string, mixed>>
	 */
	public function nodes( ?WP_Term $kb, string $terms = '' ): array {
		$list = array_filter( array_map( 'trim', explode( ',', $terms ) ), 'strlen' );
		if ( array() === $list ) {
			$kb = $kb ?? $this->relations->default_kb();
			if ( null === $kb ) {
				return array();
			}

			// Same order as the landing page: its groups one after the other.
			$nodes = array();
			foreach ( $this->groups( $kb ) as $group ) {
				$nodes = array_merge( $nodes, (array) $group['nodes'] );
			}

			return $nodes;
		}

		$nodes = array();
		foreach ( $list as $item ) {
			$term = ctype_digit( $item ) ? get_term( (int) $item, Taxonomies::CATEGORY ) : get_term_by( 'slug', sanitize_title( $item ), Taxonomies::CATEGORY );
			$node = $term instanceof WP_Term ? $this->tree->node( $term->term_id ) : null;
			if ( null !== $node ) {
				$nodes[] = $node;
			}
		}

		return $nodes;
	}

	/**
	 * Popular docs: most viewed (`_fx_docs_views`, written by the analytics
	 * of phase 11), then most "helpful" votes, then most recently updated.
	 * Cached for an hour and invalidated by any doc change.
	 *
	 * @param WP_Term|null $kb      KB (null = every KB).
	 * @param int          $limit   Max docs.
	 * @param int          $exclude Doc id to leave out (the current doc).
	 * @return WP_Post[]
	 */
	public function popular( ?WP_Term $kb, int $limit = 5, int $exclude = 0 ): array {
		$limit = max( 1, min( 50, $limit ) );
		$key   = 'fx_docs_popular_' . ( null !== $kb ? $kb->term_id : 0 ) . '_' . ( $limit + 1 ) . '_' . get_option( \Flexium\Docs\Search\Index::VERSION_OPTION, '1' );
		$ids   = get_transient( $key );

		if ( ! is_array( $ids ) ) {
			$all = get_posts(
				array(
					'post_type'        => PostTypes::POST_TYPE,
					'post_status'      => 'publish',
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => true,
				)
			);
			update_meta_cache( 'post', $all );
			update_object_term_cache( $all, PostTypes::POST_TYPE );

			$scores = array();
			foreach ( $all as $id ) {
				$id = (int) $id;
				if ( null !== $kb && ( $this->relations->doc_url_kb( $id )?->term_id ?? 0 ) !== $kb->term_id ) {
					continue;
				}
				$scores[ $id ] = array(
					(int) get_post_meta( $id, '_fx_docs_views', true ),
					(int) get_post_meta( $id, '_fx_docs_feedback_yes', true ),
					(string) get_post_field( 'post_modified_gmt', $id ),
				);
			}
			uasort( $scores, static fn( array $a, array $b ): int => $b <=> $a );

			// One extra, so the current doc can be left out.
			$ids = array_slice( array_keys( $scores ), 0, $limit + 1 );
			set_transient( $key, $ids, HOUR_IN_SECONDS );
		}

		$ids = array_values( array_diff( array_map( 'intval', $ids ), array( $exclude ) ) );

		/**
		 * Filters the popular doc ids.
		 *
		 * @param int[]        $ids   Doc ids, most popular first.
		 * @param WP_Term|null $kb    KB scope.
		 * @param int          $limit Max docs.
		 */
		$ids = array_map( 'intval', (array) apply_filters( 'fx_docs_popular_doc_ids', $ids, $kb, $limit ) );

		return $this->docs( array_slice( $ids, 0, $limit ) );
	}

	/**
	 * Term link, '' on error (a WP_Error cannot be cast to a string).
	 *
	 * @param WP_Term $term Term.
	 */
	private static function term_url( WP_Term $term ): string {
		$url = get_term_link( $term );

		return is_string( $url ) ? $url : '';
	}
}
