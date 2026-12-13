<?php
/**
 * Canonical URLs of docs, categories, knowledge bases and tags.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Routing;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\Settings;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * URL structure (decided 2026-11-30): knowledge base → category → doc.
 *
 *     /{base}/                         docs root (all KBs)
 *     /{base}/{kb}/                    KB home
 *     /{base}/{kb}/{category}/         category archive (sub-categories: own slug only)
 *     /{base}/{kb}/{category}/{doc}/   doc
 *     /{base}/{tag_base}/{tag}/        tag archive
 *
 * - KB of a category: own, else inherited from the parents, else the default
 *   (first) KB. KB of a doc: own KB term, else its URL category's, else default.
 * - Category of a doc: the frozen `_fx_docs_url_category`, else the first by
 *   name; docs without a category use the `uncategorized_segment` setting.
 *
 * Hooks into post_type_link / term_link / post_type_archive_link, so core
 * functions (get_permalink(), get_term_link(), …) return these URLs.
 */
final class Urls implements Service {

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Relations $relations Relations resolver.
	 * @param Settings  $settings  Settings.
	 */
	public function __construct( Relations $relations, Settings $settings ) {
		$this->relations = $relations;
		$this->settings  = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'post_type_link', array( $this, 'filter_post_link' ), 10, 4 );
		add_filter( 'term_link', array( $this, 'filter_term_link' ), 10, 3 );
		add_filter( 'post_type_archive_link', array( $this, 'filter_archive_link' ), 10, 2 );
	}

	/**
	 * Whether pretty permalinks are on (otherwise core's query-string links stay).
	 */
	public function pretty(): bool {
		return '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * URL base without slashes, e.g. 'dokumentacio'.
	 */
	public function base(): string {
		return \Flexium\Docs\Compat\ParallelMode::base( $this->settings );
	}

	/**
	 * Path of the docs root: '/dokumentacio/'.
	 */
	public function root_path(): string {
		return '/' . $this->base() . '/';
	}

	/**
	 * Path of a KB home.
	 *
	 * @param WP_Term $kb knowledge_base term.
	 */
	public function kb_path( WP_Term $kb ): string {
		return $this->root_path() . $kb->slug . '/';
	}

	/**
	 * Path of a category archive ('' when there is no KB at all).
	 *
	 * @param WP_Term $category doc_category term.
	 */
	public function category_path( WP_Term $category ): string {
		$kb = $this->relations->category_url_kb( $category );

		return null === $kb ? '' : $this->kb_path( $kb ) . $category->slug . '/';
	}

	/**
	 * Path of a doc ('' when there is no KB at all).
	 *
	 * @param WP_Post $doc Doc post.
	 */
	public function doc_path( WP_Post $doc ): string {
		$kb = $this->relations->doc_url_kb( $doc );
		if ( null === $kb ) {
			return '';
		}

		$category = $this->relations->doc_url_category( $doc );
		$segment  = null !== $category ? $category->slug : (string) $this->settings->get( 'uncategorized_segment', 'egyeb' );
		$slug     = '' !== $doc->post_name ? $doc->post_name : sanitize_title( $doc->post_title, (string) $doc->ID );

		return $this->kb_path( $kb ) . $segment . '/' . $slug . '/';
	}

	/**
	 * Path of a tag archive.
	 *
	 * @param WP_Term $tag doc_tag term.
	 */
	public function tag_path( WP_Term $tag ): string {
		return $this->root_path() . $this->settings->get( 'tag_base', 'cimke' ) . '/' . $tag->slug . '/';
	}

	/**
	 * Absolute URL of a path.
	 *
	 * @param string $path Path starting with '/'.
	 */
	public function url( string $path ): string {
		return home_url( user_trailingslashit( $path ) );
	}

	/**
	 * Doc permalinks.
	 *
	 * Unpublished docs keep core's link (?post_type=docs&p=ID), like core
	 * posts. For the editor's sample permalink ($leavename) the slug becomes
	 * the %postname% placeholder, so the slug stays editable.
	 *
	 * @param string  $link      Core link.
	 * @param WP_Post $post      Post.
	 * @param bool    $leavename Keep the slug placeholder.
	 * @param bool    $sample    Sample permalink for the editor.
	 */
	public function filter_post_link( $link, $post, $leavename = false, $sample = false ): string {
		if ( ! $post instanceof WP_Post || PostTypes::POST_TYPE !== $post->post_type || ! $this->pretty() ) {
			return (string) $link;
		}
		if ( ! $sample && in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft', 'future' ), true ) ) {
			return (string) $link;
		}

		$path = $this->doc_path( $post );
		if ( '' !== $path && $leavename ) {
			$path = substr( $path, 0, (int) strrpos( rtrim( $path, '/' ), '/' ) + 1 ) . '%postname%/';
		}

		/**
		 * Filters a doc's permalink.
		 *
		 * @param string  $url  Absolute URL ('' keeps core's link).
		 * @param WP_Post $post The doc.
		 */
		$url = (string) apply_filters( 'fx_docs_doc_url', '' === $path ? '' : $this->url( $path ), $post );

		return '' === $url ? (string) $link : $url;
	}

	/**
	 * Category, KB and tag links.
	 *
	 * @param string  $link     Core link.
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy.
	 */
	public function filter_term_link( $link, $term, $taxonomy ): string {
		if ( ! $this->pretty() || ! in_array( $taxonomy, array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG ), true ) ) {
			return (string) $link;
		}
		if ( ! $term instanceof WP_Term && is_object( $term ) && isset( $term->term_id ) ) {
			// Plain rows from plugins that query the terms table themselves
			// (Google XML Sitemaps) reach get_term_link() too.
			$term = get_term( (int) $term->term_id, (string) $taxonomy );
		}
		if ( ! $term instanceof WP_Term ) {
			return (string) $link;
		}

		$path = match ( $taxonomy ) {
			Taxonomies::KB       => $this->kb_path( $term ),
			Taxonomies::CATEGORY => $this->category_path( $term ),
			Taxonomies::TAG      => $this->tag_path( $term ),
			default              => null,
		};
		if ( null === $path ) {
			return (string) $link;
		}

		/**
		 * Filters a knowledge base, category or tag link.
		 *
		 * @param string  $url      Absolute URL ('' keeps core's link).
		 * @param WP_Term $term     The term.
		 * @param string  $taxonomy knowledge_base, doc_category or doc_tag.
		 */
		$url = (string) apply_filters( 'fx_docs_term_url', '' === $path ? '' : $this->url( $path ), $term, $taxonomy );

		return '' === $url ? (string) $link : $url;
	}

	/**
	 * Docs root link.
	 *
	 * @param string $link      Core link.
	 * @param string $post_type Post type.
	 */
	public function filter_archive_link( $link, $post_type ): string {
		if ( PostTypes::POST_TYPE !== $post_type || ! $this->pretty() ) {
			return (string) $link;
		}

		return $this->url( $this->root_path() );
	}
}
