<?php
/**
 * SEO data of the current docs page.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Seo;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Front\View;
use Flexium\Docs\Search\Frontend;
use Flexium\Docs\Search\Normalizer;
use Flexium\Docs\Settings\Settings;
use Flexium\Docs\Templates\Loader;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * One place that answers "what is this page" for the head output, the
 * JSON-LD and the SEO plugin integrations: type, object, KB, title, URL,
 * description, breadcrumb trail and whether it may be indexed.
 */
final class Context {

	/**
	 * Template loader (page type).
	 *
	 * @var Loader
	 */
	private Loader $loader;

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
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Loader    $loader    Template loader.
	 * @param View      $view      View data.
	 * @param Relations $relations Relations resolver.
	 * @param Settings  $settings  Global settings.
	 */
	public function __construct( Loader $loader, View $view, Relations $relations, Settings $settings ) {
		$this->loader    = $loader;
		$this->view      = $view;
		$this->relations = $relations;
		$this->settings  = $settings;
	}

	/**
	 * Page type: root, kb, category, tag, single, search or '' (not a docs page).
	 */
	public function type(): string {
		return fx_docs_is_docs_context() ? $this->loader->page_type() : '';
	}

	/**
	 * The queried doc or term (null on the docs root).
	 *
	 * @return WP_Post|WP_Term|null
	 */
	public function object() {
		$object = get_queried_object();

		return $object instanceof WP_Post || $object instanceof WP_Term ? $object : null;
	}

	/**
	 * KB of the page (null on the docs root and tag pages).
	 */
	public function kb(): ?WP_Term {
		return $this->view->current_kb();
	}

	/**
	 * Name of the page itself (doc title, term name, "Documentation").
	 */
	public function name(): string {
		$object = $this->object();
		if ( $object instanceof WP_Post ) {
			return wp_strip_all_tags( get_the_title( $object ) );
		}
		if ( $object instanceof WP_Term ) {
			return $object->name;
		}

		return (string) get_post_type_object( PostTypes::POST_TYPE )->labels->name;
	}

	/**
	 * Canonical URL of the page ('' on search results).
	 */
	public function url(): string {
		$object = $this->object();
		switch ( $this->type() ) {
			case 'single':
				$url = (string) get_permalink( $object );
				break;
			case 'kb':
			case 'category':
			case 'tag':
				$link = get_term_link( $object );
				$url  = is_string( $link ) ? $link : '';
				break;
			case 'root':
				$url = (string) get_post_type_archive_link( PostTypes::POST_TYPE );
				break;
			default:
				$url = '';
		}

		/**
		 * Filters the canonical URL of a docs page.
		 *
		 * @param string $url  URL ('' = none).
		 * @param string $type Page type.
		 */
		return (string) apply_filters( 'fx_docs_seo_canonical', $url, $this->type() );
	}

	/**
	 * Meta description: the doc excerpt (or the start of its text), the
	 * term description, '' when there is nothing meaningful.
	 */
	public function description(): string {
		$object = $this->object();
		$type   = $this->type();
		$text   = '';
		if ( 'search' === $type ) {
			$text = '';
		} elseif ( $object instanceof WP_Post ) {
			$text = self::yoast_description( $object );
			if ( '' === $text ) {
				$text = '' !== trim( (string) $object->post_excerpt ) ? (string) $object->post_excerpt : self::lead( (string) $object->post_content );
			}
		} elseif ( $object instanceof WP_Term && '' !== trim( wp_strip_all_tags( (string) $object->description ) ) ) {
			$text = (string) $object->description;
		} else {
			// No description: "{name}: {first listed items}." is used.
			$names = array_column( $this->items(), 'name' );
			if ( array() !== $names ) {
				$text = $this->name() . ': ' . implode( ', ', array_slice( $names, 0, 8 ) ) . '.';
			}
		}

		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		if ( mb_strlen( $text ) > 160 ) {
			$cut  = mb_substr( $text, 0, 157 );
			$text = rtrim( mb_substr( $cut, 0, (int) mb_strrpos( $cut, ' ' ) ), ' ,.;:–-' ) . '…';
		}

		/**
		 * Filters the meta description of a docs page.
		 *
		 * @param string $text Description ('' = none).
		 * @param string $type Page type.
		 */
		return (string) apply_filters( 'fx_docs_seo_description', $text, $type );
	}

	/**
	 * Meta description saved by Yoast SEO for a doc (kept by the BetterDocs
	 * import; '' when none or when it uses Yoast variables).
	 *
	 * @param WP_Post $doc Doc.
	 */
	public static function yoast_description( WP_Post $doc ): string {
		$text = trim( (string) get_post_meta( $doc->ID, '_yoast_wpseo_metadesc', true ) );

		return str_contains( $text, '%%' ) ? '' : $text;
	}

	/**
	 * Whether a doc is marked noindex in Yoast SEO ("1"; kept by the import).
	 *
	 * @param int $doc_id Doc id.
	 */
	public static function yoast_noindex( int $doc_id ): bool {
		return '1' === (string) get_post_meta( $doc_id, '_yoast_wpseo_meta-robots-noindex', true );
	}

	/**
	 * Lead text of a doc: its paragraphs (not headings, lists or tables)
	 * until about 160 characters, else its plain text.
	 *
	 * @param string $content Raw post content.
	 */
	public static function lead( string $content ): string {
		$lead = '';
		if ( preg_match_all( '/<p\b[^>]*>(.*?)<\/p>/is', $content, $m ) ) {
			foreach ( $m[1] as $paragraph ) {
				$paragraph = trim( html_entity_decode( wp_strip_all_tags( $paragraph ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' === $paragraph ) {
					continue;
				}
				$lead .= ( '' !== $lead ? ' ' : '' ) . $paragraph;
				if ( mb_strlen( $lead ) >= 160 ) {
					break;
				}
			}
		}

		return '' !== $lead ? $lead : Normalizer::plain_text( $content );
	}

	/**
	 * Title parts: page, KB, site (search: "Search: …").
	 *
	 * @return array<string, string>
	 */
	public function title_parts(): array {
		$type  = $this->type();
		$kb    = $this->kb();
		$parts = array();

		if ( 'search' === $type ) {
			$query          = (string) Frontend::query();
			$parts['title'] = '' !== $query
				/* translators: %s: search query. */
				? sprintf( __( 'Search: %s', 'flexium-docs' ), $query )
				: __( 'Search', 'flexium-docs' );
		} else {
			$parts['title'] = $this->name();
		}

		if ( null !== $kb && 'kb' !== $type ) {
			$parts['kb'] = $kb->name;
		} elseif ( 'kb' === $type || 'root' === $type ) {
			$parts['kb'] = 'root' === $type ? '' : (string) get_post_type_object( PostTypes::POST_TYPE )->labels->name;
		}
		$parts['site'] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		/**
		 * Filters the title parts of a docs page ("{title} | {kb} | {site}").
		 *
		 * @param array<string, string> $parts Parts; empty ones are dropped.
		 * @param string                $type  Page type.
		 */
		return array_filter( (array) apply_filters( 'fx_docs_seo_title_parts', $parts, $type ), static fn( $part ): bool => '' !== trim( (string) $part ) );
	}

	/**
	 * Separator of the title parts (setting `title_separator`).
	 */
	public function separator(): string {
		$separator = trim( (string) $this->settings->get( 'title_separator', '|' ) );

		return '' !== $separator ? $separator : '|';
	}

	/**
	 * Whether search engines may index the page: categories and tags per
	 * setting, search results never, docs unless marked noindex in Yoast SEO
	 * (the per-doc setting of the old site, kept by the import).
	 */
	public function indexable(): bool {
		$type   = $this->type();
		$object = $this->object();
		$map    = array(
			'single'   => ! ( $object instanceof WP_Post && self::yoast_noindex( $object->ID ) ),
			'category' => (bool) $this->settings->get( 'index_categories', true ),
			'tag'      => (bool) $this->settings->get( 'index_tags', false ),
			'search'   => false,
		);

		/**
		 * Filters whether a docs page may be indexed.
		 *
		 * @param bool                 $index  Default per page type.
		 * @param string               $type   Page type.
		 * @param WP_Post|WP_Term|null $object Queried object.
		 */
		// Parallel (test) mode: a copy of the live docs, never indexed.
		$default = \Flexium\Docs\Compat\ParallelMode::active( $this->settings ) ? false : ( $map[ $type ] ?? true );

		return (bool) apply_filters( 'fx_docs_seo_indexable', $default, $type, $object );
	}

	/**
	 * Breadcrumb trail (label, url, current), as printed on the page.
	 *
	 * @return array<int, array{label: string, url: string, current: bool}>
	 */
	public function breadcrumbs(): array {
		return $this->view->breadcrumbs();
	}

	/**
	 * Docs of a category subtree / KB / tag page for the CollectionPage item list.
	 *
	 * @return array<int, array{name: string, url: string}>
	 */
	public function items(): array {
		$object = $this->object();
		$items  = array();
		switch ( $this->type() ) {
			case 'category':
				$node = $object instanceof WP_Term ? $this->view->node( $object->term_id ) : null;
				foreach ( $this->view->docs( null !== $node ? $this->view->subtree_doc_ids( $node ) : array() ) as $doc ) {
					$items[] = array(
						'name' => wp_strip_all_tags( get_the_title( $doc ) ),
						'url'  => (string) get_permalink( $doc ),
					);
				}
				break;
			case 'kb':
				$this->view->prime( array() );
				foreach ( $this->view->nodes( $object instanceof WP_Term ? $object : null ) as $node ) {
					$link    = get_term_link( (int) $node['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
					$items[] = array(
						'name' => (string) $node['name'],
						'url'  => is_string( $link ) ? $link : '',
					);
				}
				break;
			case 'root':
				foreach ( $this->relations->knowledge_bases() as $kb ) {
					$link    = get_term_link( $kb );
					$items[] = array(
						'name' => $kb->name,
						'url'  => is_string( $link ) ? $link : '',
					);
				}
				break;
			case 'tag':
				foreach ( (array) $GLOBALS['wp_query']->posts as $doc ) {
					$items[] = array(
						'name' => wp_strip_all_tags( get_the_title( $doc ) ),
						'url'  => (string) get_permalink( $doc ),
					);
				}
				break;
		}

		return array_slice( $items, 0, 100 );
	}
}
