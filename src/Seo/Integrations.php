<?php
/**
 * Yoast SEO and Rank Math integration.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Seo;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * With an SEO plugin active, it keeps titles, descriptions, canonicals,
 * Open Graph and schema; Flexium Docs only feeds it through its filters:
 *
 * - robots: noindex,follow on search results and on category / tag
 *   archives when they are not indexed (settings);
 * - breadcrumbs (and so the plugin's BreadcrumbList): the docs trail
 *   Home › Docs › KB › categories › doc;
 * - schema: docs are TechArticle (Yoast);
 * - title variable: %%fx_docs_kb%% (Yoast) / %fx_docs_kb% (Rank Math) = the
 *   KB name, e.g. "%%title%% %%sep%% %%fx_docs_kb%% %%sep%% %%sitename%%";
 * - sitemaps: see Seo\Sitemaps.
 * Canonicals need nothing: both plugins read get_permalink() / get_term_link(),
 * which return the docs URLs.
 */
final class Integrations implements Service {

	/**
	 * Page context.
	 *
	 * @var Context
	 */
	private Context $context;

	/**
	 * JSON-LD builder.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * Constructor.
	 *
	 * @param Context $context Page context.
	 * @param Schema  $schema  JSON-LD builder.
	 */
	public function __construct( Context $context, Schema $schema ) {
		$this->context = $context;
		$this->schema  = $schema;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		// Yoast SEO.
		add_filter( 'wpseo_robots', array( $this, 'yoast_robots' ), 20 );
		add_filter( 'wpseo_breadcrumb_links', array( $this, 'yoast_breadcrumbs' ), 20 );
		add_filter( 'wpseo_schema_article_type', array( $this, 'yoast_article_type' ), 20, 2 );
		add_filter( 'wpseo_schema_article', array( $this, 'yoast_article' ), 20 );
		add_action( 'wpseo_register_extra_replacements', array( $this, 'yoast_variables' ) );
		add_filter( 'wpseo_title', array( $this, 'yoast_title' ), 20 );

		// Rank Math.
		add_filter( 'rank_math/frontend/robots', array( $this, 'rank_math_robots' ), 20 );
		add_filter( 'rank_math/frontend/breadcrumb/items', array( $this, 'rank_math_breadcrumbs' ), 20 );
		add_action( 'rank_math/vars/register_extra_replacements', array( $this, 'rank_math_variables' ) );
		add_filter( 'rank_math/frontend/title', array( $this, 'rank_math_title' ), 20 );
		add_filter( 'rank_math/json_ld', array( $this, 'rank_math_json_ld' ), 99, 2 );
	}

	/**
	 * Whether the current page is a docs page that must not be indexed.
	 */
	private function noindex(): bool {
		return '' !== $this->context->type() && ! $this->context->indexable();
	}

	/**
	 * Docs breadcrumb trail as label / url pairs (the current page gets its URL).
	 *
	 * @return array<int, array{text: string, url: string}>
	 */
	private function trail(): array {
		$url   = $this->context->url();
		$trail = array();
		foreach ( $this->context->breadcrumbs() as $crumb ) {
			$trail[] = array(
				'text' => wp_strip_all_tags( (string) $crumb['label'] ),
				'url'  => '' !== (string) $crumb['url'] ? (string) $crumb['url'] : ( ! empty( $crumb['current'] ) ? $url : '' ),
			);
		}

		return $trail;
	}

	/**
	 * The KB name of the current page ('' outside a KB).
	 */
	public function kb_name(): string {
		$kb = $this->context->kb();

		return null !== $kb ? $kb->name : '';
	}

	/*
	 * ------------------------------------------------------------------
	 * Yoast SEO
	 * ------------------------------------------------------------------
	 */

	/**
	 * Yoast robots string.
	 *
	 * @param string $robots "index, follow, max-snippet:…".
	 */
	public function yoast_robots( $robots ): string {
		if ( ! $this->noindex() ) {
			return (string) $robots;
		}

		$parts = array_filter( array_map( 'trim', explode( ',', (string) $robots ) ), static fn( string $p ): bool => ! in_array( $p, array( 'index', 'noindex', 'follow', 'nofollow' ), true ) );

		return implode( ', ', array_merge( array( 'noindex', 'follow' ), $parts ) );
	}

	/**
	 * Yoast breadcrumbs → the docs trail.
	 *
	 * @param array<int, array<string, mixed>> $crumbs Yoast crumbs.
	 * @return array<int, array<string, mixed>>
	 */
	public function yoast_breadcrumbs( $crumbs ): array {
		if ( '' === $this->context->type() ) {
			return (array) $crumbs;
		}

		return $this->trail();
	}

	/**
	 * Docs are TechArticle in the Yoast graph.
	 *
	 * @param string|string[] $type      Article type.
	 * @param object|null     $indexable Yoast indexable.
	 * @return string|string[]
	 */
	public function yoast_article_type( $type, $indexable = null ) {
		$sub_type = is_object( $indexable ) && isset( $indexable->object_sub_type ) ? $indexable->object_sub_type : '';
		if ( PostTypes::POST_TYPE !== $sub_type ) {
			return $type;
		}

		/**
		 * Filters the schema type of docs in SEO plugin graphs.
		 *
		 * @param string $type Default TechArticle.
		 */
		return (string) apply_filters( 'fx_docs_schema_article_type', 'TechArticle' );
	}

	/**
	 * Archive-like docs pages whose plugin title is replaced: the plugins
	 * print "{term} Archives" there (and the KB archive title on the search
	 * page); ours is "{page} | {KB} | {site}".
	 *
	 * @param string $custom_title_key Term meta of the plugin's own title
	 *                                 ('' = none): a title set there wins.
	 */
	private function own_title( string $custom_title_key ): bool {
		$type = $this->context->type();
		if ( ! in_array( $type, array( 'root', 'kb', 'category', 'tag', 'search' ), true ) ) {
			return false;
		}
		$term = $this->context->object();
		if ( 'search' !== $type && $term instanceof \WP_Term && '' !== $custom_title_key ) {
			$custom = 'yoast' === $custom_title_key ? self::yoast_term_title( $term ) : (string) get_term_meta( $term->term_id, $custom_title_key, true );
			if ( '' !== trim( $custom ) ) {
				return false;
			}
		}

		/**
		 * Filters whether the docs title replaces the SEO plugin's title on a
		 * docs archive page (KB home, category, tag, docs root, search).
		 *
		 * @param bool   $replace Default true unless the term has its own SEO title.
		 * @param string $type    Page type.
		 */
		return (bool) apply_filters( 'fx_docs_seo_replace_plugin_title', true, $type );
	}

	/**
	 * Docs title as one string.
	 */
	private function docs_title(): string {
		return implode( ' ' . $this->context->separator() . ' ', $this->context->title_parts() );
	}

	/**
	 * Own Yoast title of a term ('' when none).
	 *
	 * @param \WP_Term $term Term.
	 */
	private static function yoast_term_title( \WP_Term $term ): string {
		if ( ! class_exists( '\\WPSEO_Taxonomy_Meta' ) ) {
			return '';
		}

		return (string) \WPSEO_Taxonomy_Meta::get_term_meta( $term, $term->taxonomy, 'title' );
	}

	/**
	 * Yoast title of the docs archive pages (default would be "{term} Archives").
	 *
	 * @param string $title Title.
	 */
	public function yoast_title( $title ): string {
		return $this->own_title( 'yoast' ) ? $this->docs_title() : (string) $title;
	}

	/**
	 * Rank Math title of the docs archive pages.
	 *
	 * @param string $title Title.
	 */
	public function rank_math_title( $title ): string {
		return $this->own_title( 'rank_math_title' ) ? $this->docs_title() : (string) $title;
	}

	/**
	 * Yoast article piece of a doc: the image fallback (first content image,
	 * then the KB header image) when Yoast found none.
	 *
	 * @param array<string, mixed> $data Article piece.
	 * @return array<string, mixed>
	 */
	public function yoast_article( $data ): array {
		$data = (array) $data;
		$doc  = $this->context->object();
		if ( 'single' !== $this->context->type() || ! $doc instanceof \WP_Post || ! empty( $data['image'] ) ) {
			return $data;
		}

		$image = $this->schema->doc_image( $doc );
		$image = '' !== $image ? $image : $this->schema->kb_image();
		if ( '' !== $image ) {
			$data['image'] = array(
				'@type' => 'ImageObject',
				'url'   => $image,
			);
		}

		return $data;
	}

	/**
	 * Yoast title / description variable %%fx_docs_kb%%.
	 */
	public function yoast_variables(): void {
		if ( function_exists( 'wpseo_register_var_replacement' ) ) {
			wpseo_register_var_replacement( '%%fx_docs_kb%%', array( $this, 'kb_name' ), 'advanced', __( 'Knowledge base of the docs page (Flexium Docs).', 'flexium-docs' ) );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Rank Math
	 * ------------------------------------------------------------------
	 */

	/**
	 * Rank Math robots array.
	 *
	 * @param array<string, string> $robots Directives.
	 * @return array<string, string>
	 */
	public function rank_math_robots( $robots ): array {
		$robots = (array) $robots;
		if ( $this->noindex() ) {
			$robots['index']  = 'noindex';
			$robots['follow'] = 'follow';
		}

		return $robots;
	}

	/**
	 * Rank Math breadcrumbs ([ text, url ] pairs) → the docs trail.
	 *
	 * @param array<int, array<int, string>> $crumbs Crumbs.
	 * @return array<int, array<int, string>>
	 */
	public function rank_math_breadcrumbs( $crumbs ): array {
		if ( '' === $this->context->type() ) {
			return (array) $crumbs;
		}

		return array_map( static fn( array $c ): array => array( $c['text'], $c['url'] ), $this->trail() );
	}

	/**
	 * Rank Math graph: adds the docs BreadcrumbList and, on docs, the
	 * TechArticle when Rank Math has none (its default for custom post types).
	 *
	 * @param array<string, mixed> $data   Rank Math entities.
	 * @param mixed                $jsonld Rank Math JsonLD object.
	 * @return array<string, mixed>
	 */
	public function rank_math_json_ld( $data, $jsonld = null ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- filter signature.
		$data = (array) $data;
		if ( '' === $this->context->type() || ! $this->context->indexable() ) {
			return $data;
		}

		$types = array();
		foreach ( $data as $entity ) {
			$type  = is_array( $entity ) ? ( $entity['@type'] ?? '' ) : '';
			$types = array_merge( $types, (array) $type );
		}
		$has_article = array() !== array_filter( $types, static fn( $t ): bool => str_contains( (string) $t, 'Article' ) );

		$graph = $this->schema->graph();
		$home  = trailingslashit( home_url( '/' ) );
		// References to our Organization point to Rank Math's publisher when it has one.
		$publisher = isset( $data['publisher']['@id'] ) ? (string) $data['publisher']['@id'] : '';
		foreach ( (array) ( $graph['@graph'] ?? array() ) as $node ) {
			$type = (string) ( is_array( $node['@type'] ?? '' ) ? implode( ',', $node['@type'] ) : ( $node['@type'] ?? '' ) );
			$add  = false;
			if ( 'BreadcrumbList' === $type ) {
				$add = ! in_array( 'BreadcrumbList', $types, true );
			} elseif ( str_contains( $type, 'Article' ) ) {
				$add = ! $has_article;
			} elseif ( 'WebSite' === $type ) {
				$add = ! in_array( 'WebSite', $types, true );
				unset( $node['publisher'] );
			} elseif ( in_array( $type, array( 'WebPage', 'CollectionPage' ), true ) ) {
				$add = ! in_array( 'WebPage', $types, true ) && ! in_array( 'CollectionPage', $types, true );
			}
			if ( ! $add ) {
				continue;
			}
			foreach ( array( 'author', 'publisher' ) as $key ) {
				if ( isset( $node[ $key ]['@id'] ) && $home . '#organization' === $node[ $key ]['@id'] ) {
					$node[ $key ] = '' !== $publisher ? array( '@id' => $publisher ) : array(
						'@type' => 'Organization',
						'name'  => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
						'url'   => $home,
					);
				}
			}
			$data[ 'fx_docs_' . strtolower( str_replace( ',', '_', $type ) ) ] = $node;
		}

		return $data;
	}

	/**
	 * Rank Math variable %fx_docs_kb%.
	 */
	public function rank_math_variables(): void {
		if ( function_exists( 'rank_math_register_var_replacement' ) ) {
			rank_math_register_var_replacement(
				'fx_docs_kb',
				array(
					'name'        => __( 'Knowledge base', 'flexium-docs' ),
					'description' => __( 'Knowledge base of the docs page (Flexium Docs).', 'flexium-docs' ),
					'variable'    => 'fx_docs_kb',
					'example'     => __( 'Manual', 'flexium-docs' ),
				),
				array( $this, 'kb_name' )
			);
		}
	}
}
