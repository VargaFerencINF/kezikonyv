<?php
/**
 * JSON-LD of the docs pages.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Seo;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Builds one schema.org graph per page:
 * - every page: WebSite, Organization (publisher), BreadcrumbList;
 * - doc: WebPage + TechArticle (headline, dates, author / publisher =
 *   the Organization, section, keywords, word count, image);
 * - docs root, KB home, category, tag: CollectionPage with an ItemList of
 *   the categories / docs it lists.
 * Search results get no graph (noindex).
 */
final class Schema {

	/**
	 * Page context.
	 *
	 * @var Context
	 */
	private Context $context;

	/**
	 * Constructor.
	 *
	 * @param Context $context Page context.
	 */
	public function __construct( Context $context ) {
		$this->context = $context;
	}

	/**
	 * The graph of the current page (empty when it gets none).
	 *
	 * @return array<string, mixed>
	 */
	public function graph(): array {
		$type = $this->context->type();
		$url  = $this->context->url();
		if ( '' === $url || ! $this->context->indexable() || ! in_array( $type, array( 'root', 'kb', 'category', 'tag', 'single' ), true ) ) {
			return array();
		}

		$home   = trailingslashit( home_url( '/' ) );
		$locale = str_replace( '_', '-', get_locale() );
		$graph  = array(
			$this->organization( $home ),
			array(
				'@type'      => 'WebSite',
				'@id'        => $home . '#website',
				'url'        => $home,
				'name'       => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'publisher'  => array( '@id' => $home . '#organization' ),
				'inLanguage' => $locale,
			),
		);

		$crumbs = $this->breadcrumb_list( $url );
		if ( null !== $crumbs ) {
			$graph[] = $crumbs;
		}

		$page = array(
			'@type'      => 'single' === $type ? 'WebPage' : 'CollectionPage',
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => implode( ' ' . $this->context->separator() . ' ', $this->context->title_parts() ),
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => $locale,
		);
		if ( null !== $crumbs ) {
			$page['breadcrumb'] = array( '@id' => $crumbs['@id'] );
		}
		$description = $this->context->description();
		if ( '' !== $description ) {
			$page['description'] = $description;
		}

		$object = $this->context->object();
		if ( 'single' === $type && $object instanceof WP_Post ) {
			$page['datePublished'] = get_post_time( 'c', true, $object );
			$page['dateModified']  = get_post_modified_time( 'c', true, $object );
			$graph[]               = $page;
			$graph[]               = $this->article( $object, $url, $home, $locale, $description );
		} else {
			$items = $this->context->items();
			if ( array() !== $items ) {
				$page['mainEntity'] = array(
					'@type'           => 'ItemList',
					'numberOfItems'   => count( $items ),
					'itemListElement' => array_map(
						static fn( array $item, int $i ): array => array(
							'@type'    => 'ListItem',
							'position' => $i + 1,
							'name'     => $item['name'],
							'url'      => $item['url'],
						),
						$items,
						array_keys( $items )
					),
				);
			}
			if ( $object instanceof WP_Term && null !== $this->context->kb() && 'kb' !== $type ) {
				$kb_link = get_term_link( $this->context->kb() );
				if ( is_string( $kb_link ) ) {
					$page['isPartOf'] = array(
						array( '@id' => $home . '#website' ),
						array(
							'@type' => 'CollectionPage',
							'@id'   => $kb_link . '#webpage',
							'url'   => $kb_link,
							'name'  => $this->context->kb()->name,
						),
					);
				}
			}
			$graph[] = $page;
		}

		$graph = array(
			'@context' => 'https://schema.org',
			'@graph'   => self::plain( $graph ),
		);

		/**
		 * Filters the JSON-LD graph of a docs page (own output, no SEO plugin).
		 *
		 * @param array<string, mixed> $graph Graph with @context and @graph.
		 * @param string               $type  Page type.
		 */
		return (array) apply_filters( 'fx_docs_schema_graph', $graph, $type );
	}

	/**
	 * Decodes HTML entities in every string of the graph: JSON-LD is plain
	 * text, while term names (stored as `Pénzügy &amp; Bank`) and titles
	 * (`&#8222;idézet&#8221;` after wptexturize) carry HTML entities.
	 *
	 * @param array<mixed> $data Graph part.
	 * @return array<mixed>
	 */
	public static function plain( array $data ): array {
		array_walk_recursive(
			$data,
			static function ( &$value ): void {
				if ( is_string( $value ) ) {
					$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
		);

		return $data;
	}

	/**
	 * TechArticle of a doc.
	 *
	 * @param WP_Post $doc         Doc.
	 * @param string  $url         Doc URL.
	 * @param string  $home        Home URL.
	 * @param string  $locale      Language tag.
	 * @param string  $description Description.
	 * @return array<string, mixed>
	 */
	private function article( WP_Post $doc, string $url, string $home, string $locale, string $description ): array {
		$headline = wp_strip_all_tags( get_the_title( $doc ) );
		$article  = array(
			'@type'            => 'TechArticle',
			'@id'              => $url . '#article',
			'headline'         => mb_strlen( $headline ) > 110 ? mb_substr( $headline, 0, 109 ) . '…' : $headline,
			'url'              => $url,
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'isPartOf'         => array( '@id' => $url . '#webpage' ),
			'datePublished'    => get_post_time( 'c', true, $doc ),
			'dateModified'     => get_post_modified_time( 'c', true, $doc ),
			'author'           => array( '@id' => $home . '#organization' ),
			'publisher'        => array( '@id' => $home . '#organization' ),
			'inLanguage'       => $locale,
			'wordCount'        => \Flexium\Docs\Front\SingleComponents::word_count( (string) $doc->post_content ),
		);
		if ( '' !== $description ) {
			$article['description'] = $description;
		}

		$category = fx_docs_get_doc_url_category( $doc );
		if ( $category instanceof WP_Term ) {
			$article['articleSection'] = $category->name;
		}
		$tags = get_the_terms( $doc->ID, \Flexium\Docs\Content\Taxonomies::TAG );
		if ( is_array( $tags ) && array() !== $tags ) {
			$article['keywords'] = implode( ', ', wp_list_pluck( $tags, 'name' ) );
		}

		$image = $this->doc_image( $doc );
		if ( '' === $image ) {
			$image = $this->kb_image();
		}
		if ( '' !== $image ) {
			$article['image'] = $image;
		}

		return $article;
	}

	/**
	 * Organization (publisher and author of the docs).
	 *
	 * @param string $home Home URL.
	 * @return array<string, mixed>
	 */
	private function organization( string $home ): array {
		$org  = array(
			'@type' => 'Organization',
			'@id'   => $home . '#organization',
			'name'  => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'   => $home,
		);
		$logo = '';
		if ( has_custom_logo() ) {
			$logo = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
		}
		if ( '' === $logo ) {
			$logo = (string) get_site_icon_url( 512 );
		}
		if ( '' !== $logo ) {
			$org['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $logo,
			);
		}

		/**
		 * Filters the Organization of the docs JSON-LD (name, url, logo, sameAs …).
		 *
		 * @param array<string, mixed> $org Organization.
		 */
		return (array) apply_filters( 'fx_docs_schema_organization', $org );
	}

	/**
	 * BreadcrumbList from the page's trail.
	 *
	 * @param string $url Page URL.
	 * @return array<string, mixed>|null
	 */
	private function breadcrumb_list( string $url ): ?array {
		$items = array();
		foreach ( $this->context->breadcrumbs() as $i => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => wp_strip_all_tags( (string) $crumb['label'] ),
			);
			$link = '' !== (string) $crumb['url'] ? (string) $crumb['url'] : ( ! empty( $crumb['current'] ) ? $url : '' );
			if ( '' !== $link ) {
				$item['item'] = $link;
			}
			$items[] = $item;
		}

		return count( $items ) > 1 ? array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => $items,
		) : null;
	}

	/**
	 * Featured image, else the first content image ('' when none).
	 *
	 * @param WP_Post $doc Doc.
	 */
	public function doc_image( WP_Post $doc ): string {
		$thumb = get_the_post_thumbnail_url( $doc, 'full' );
		if ( is_string( $thumb ) && '' !== $thumb ) {
			return $thumb;
		}

		if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', (string) $doc->post_content, $m ) ) {
			return esc_url_raw( html_entity_decode( $m[1], ENT_QUOTES ) );
		}

		return '';
	}

	/**
	 * Header image of the page's KB ('' when none): Open Graph and article
	 * image fallback.
	 */
	public function kb_image(): string {
		$kb = $this->context->kb();
		$id = $kb instanceof WP_Term ? (int) ( fx_docs_get_kb_settings( $kb )['hero_image_id'] ?? 0 ) : 0;

		return $id > 0 ? (string) wp_get_attachment_image_url( $id, 'full' ) : '';
	}
}
