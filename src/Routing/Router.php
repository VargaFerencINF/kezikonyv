<?php
/**
 * Rewrite rule, request resolution and canonical redirects for docs URLs.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Routing;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Lifecycle;
use Flexium\Docs\Settings\Settings;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * One catch-all rule sends every request under the docs base to
 * `fx_docs_path`; resolve() decides what it is. This keeps the slug rules in
 * PHP (no rule-order conflicts between KB, category, doc and tag slugs).
 *
 * Resolution (segments after the base):
 *
 * - none                      → docs root
 * - {tag_base}/{tag}          → tag archive
 * - {kb}                      → KB home
 * - {kb}/{category}           → category archive (301 when the category
 *                               belongs to another KB)
 * - {kb}/{category}/{doc}     → doc (301 when KB or category is not the
 *                               canonical one)
 * - anything else             → 301 to the doc / category whose slug is the
 *                               last segment, or to a doc that had this slug
 *                               (_wp_old_slug); otherwise 404.
 *
 * The fallback also sends old BetterDocs-style URLs (full category chain,
 * missing KB) to the new canonical URL.
 */
final class Router implements Service {

	public const QUERY_VAR = 'fx_docs_path';

	/**
	 * Resolution of the current request (null when not a docs request).
	 *
	 * @var Resolution|null
	 */
	private ?Resolution $current = null;

	/**
	 * URL builder.
	 *
	 * @var Urls
	 */
	private Urls $urls;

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
	 * @param Urls      $urls      URL builder.
	 * @param Relations $relations Relations resolver.
	 * @param Settings  $settings  Settings.
	 */
	public function __construct( Urls $urls, Relations $relations, Settings $settings ) {
		$this->urls      = $urls;
		$this->relations = $relations;
		$this->settings  = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rules' ), 10 );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_filter( 'request', array( $this, 'filter_request' ) );
		add_action( 'template_redirect', array( $this, 'template_redirect' ), 0 );
		add_action( 'pre_get_posts', array( $this, 'pre_get_posts' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'on_settings_change' ), 10, 2 );

		// Docs URLs have no feeds: do not advertise feed links that would 404.
		foreach ( array( 'feed_links_extra_show_tax_feed', 'feed_links_extra_show_post_type_archive_feed', 'feed_links_extra_show_post_comments_feed' ) as $filter ) {
			add_filter( $filter, array( $this, 'hide_feed_link' ) );
		}
	}

	/**
	 * False on docs pages (feed links would point to URLs that 404).
	 *
	 * @param bool $show Whether to show the feed link.
	 */
	public function hide_feed_link( $show ): bool {
		return ( null !== $this->current && $this->current->is_page() ) ? false : (bool) $show;
	}

	/**
	 * The catch-all rule.
	 */
	public function add_rules(): void {
		$base = preg_quote( $this->urls->base(), '#' );
		add_rewrite_rule( '^' . $base . '(?:/(.*?))?/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * Flushes the rules once after activation or a URL setting change.
	 */
	public function maybe_flush(): void {
		if ( get_option( Lifecycle::FLUSH_FLAG ) ) {
			delete_option( Lifecycle::FLUSH_FLAG );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Schedules a flush when the base or the tag base changes.
	 *
	 * @param mixed $old_value Old option value.
	 * @param mixed $value     New option value.
	 */
	public function on_settings_change( $old_value, $value ): void {
		$old = is_array( $old_value ) ? $old_value : array();
		$new = is_array( $value ) ? $value : array();
		foreach ( array( 'docs_base', 'tag_base' ) as $key ) {
			if ( ( $old[ $key ] ?? null ) !== ( $new[ $key ] ?? null ) ) {
				update_option( Lifecycle::FLUSH_FLAG, 1, false );
				return;
			}
		}
	}

	/**
	 * Registers the query var.
	 *
	 * @param string[] $vars Public query vars.
	 * @return string[]
	 */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Replaces the catch-all var with the resolved query vars.
	 *
	 * @param array<string, mixed> $query_vars Parsed query vars.
	 * @return array<string, mixed>
	 */
	public function filter_request( array $query_vars ): array {
		if ( ! array_key_exists( self::QUERY_VAR, $query_vars ) ) {
			return $query_vars;
		}

		$this->current = $this->resolve( (string) $query_vars[ self::QUERY_VAR ] );

		return $this->current->query_vars;
	}

	/**
	 * Performs redirects and sends the debug header.
	 */
	public function template_redirect(): void {
		if ( null === $this->current ) {
			return;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ! headers_sent() ) {
			header( 'X-FX-Docs-Route: ' . $this->current->type );
		}

		if ( Resolution::REDIRECT === $this->current->type ) {
			$target = $this->current->redirect;
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only re-appended to a URL we build; esc'd by add_query_arg/wp_safe_redirect.
			$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
			if ( '' !== $query ) {
				$target .= ( str_contains( $target, '?' ) ? '&' : '?' ) . $query;
			}

			/**
			 * Filters the status code of docs canonical redirects.
			 *
			 * @param int        $status     Default 301.
			 * @param Resolution $resolution The resolution.
			 */
			$status = (int) apply_filters( 'fx_docs_redirect_status', 301, $this->current );

			wp_safe_redirect( $target, $status, 'Flexium Docs' );
			exit;
		}
	}

	/**
	 * Category and tag archives list all their docs (no pagination).
	 *
	 * @param \WP_Query $query Query.
	 */
	public function pre_get_posts( $query ): void {
		if ( is_admin() || ! $query->is_main_query() || null === $this->current ) {
			return;
		}

		if ( in_array( $this->current->type, array( Resolution::CATEGORY, Resolution::TAG ), true ) ) {
			$query->set( 'posts_per_page', -1 );
			$query->set( 'no_found_rows', true );
		}
	}

	/**
	 * Resolution of the current request, if it is under the docs base.
	 */
	public function current(): ?Resolution {
		return $this->current;
	}

	/**
	 * Resolves a path below the docs base ('' = root; leading/trailing
	 * slashes are ignored). Public for the CLI and tests.
	 *
	 * @param string $path Path after the base, e.g. 'kezikonyv/panel/nyomtatas'.
	 */
	public function resolve( string $path ): Resolution {
		$segments = array_values( array_filter( explode( '/', strtolower( trim( $path, '/' ) ) ), 'strlen' ) );
		$count    = count( $segments );
		$tag_base = (string) $this->settings->get( 'tag_base', 'cimke' );

		$resolution = null;

		if ( 0 === $count ) {
			$resolution = new Resolution( Resolution::ROOT, array( 'post_type' => PostTypes::POST_TYPE ), '', null, 'docs root' );
		} elseif ( $segments[0] === $tag_base ) {
			$tag        = 2 === $count ? get_term_by( 'slug', $segments[1], Taxonomies::TAG ) : false;
			$resolution = $tag instanceof WP_Term
				? new Resolution( Resolution::TAG, array( Taxonomies::TAG => $tag->slug ), '', $tag, 'tag archive' )
				: $this->not_found( 'unknown tag' );
		} else {
			$kb = get_term_by( 'slug', $segments[0], Taxonomies::KB );
			$kb = $kb instanceof WP_Term ? $kb : null;

			if ( 1 === $count && null !== $kb ) {
				$resolution = new Resolution( Resolution::KB, array( Taxonomies::KB => $kb->slug ), '', $kb, 'knowledge base home' );
			} elseif ( 2 === $count && null !== $kb ) {
				$resolution = $this->resolve_category( $kb, $segments[1] );
			} elseif ( 3 === $count ) {
				$resolution = $this->resolve_doc( $segments );
			}
		}

		$resolution ??= $this->fallback( $segments );

		/**
		 * Filters the resolution of a docs path.
		 *
		 * @param Resolution $resolution Resolution.
		 * @param string[]   $segments   Path segments after the base.
		 */
		$filtered = apply_filters( 'fx_docs_resolve', $resolution, $segments );

		return $filtered instanceof Resolution ? $filtered : $resolution;
	}

	/**
	 * {kb}/{category}.
	 *
	 * @param WP_Term $kb   KB term from the URL.
	 * @param string  $slug Category slug.
	 */
	private function resolve_category( WP_Term $kb, string $slug ): ?Resolution {
		if ( $slug === (string) $this->settings->get( 'uncategorized_segment', 'egyeb' ) && ! get_term_by( 'slug', $slug, Taxonomies::CATEGORY ) ) {
			return $this->not_found( 'the uncategorized segment has no archive' );
		}

		$category = get_term_by( 'slug', $slug, Taxonomies::CATEGORY );
		if ( ! $category instanceof WP_Term ) {
			return null; // Maybe a doc without its category: fallback.
		}

		$canonical = $this->urls->category_path( $category );
		if ( $canonical === $this->urls->kb_path( $kb ) . $slug . '/' ) {
			return new Resolution( Resolution::CATEGORY, array( Taxonomies::CATEGORY => $category->slug ), '', $category, 'category archive' );
		}

		return $this->redirect( $canonical, $category, 'category belongs to another knowledge base' );
	}

	/**
	 * {kb}/{category}/{doc}.
	 *
	 * @param string[] $segments Three segments.
	 */
	private function resolve_doc( array $segments ): ?Resolution {
		$doc = $this->find_doc( $segments[2] );
		if ( null === $doc ) {
			return null;
		}

		$canonical = $this->urls->doc_path( $doc );
		if ( $canonical === $this->urls->root_path() . implode( '/', $segments ) . '/' ) {
			return new Resolution(
				Resolution::DOC,
				array(
					'post_type'          => PostTypes::POST_TYPE,
					PostTypes::POST_TYPE => $doc->post_name,
					'name'               => $doc->post_name,
				),
				'',
				$doc,
				'doc'
			);
		}

		return $this->redirect( $canonical, $doc, 'doc requested under a non-canonical knowledge base or category' );
	}

	/**
	 * Last segment as doc, category or old doc slug; else 404.
	 *
	 * @param string[] $segments Segments.
	 */
	private function fallback( array $segments ): Resolution {
		$last     = (string) end( $segments );
		$category = get_term_by( 'slug', $last, Taxonomies::CATEGORY );

		// "{kb or non-knowledgebase}/{slug}" is a category address on the old
		// site (category archives are flat, doc addresses carry a category),
		// so a category wins over a doc with the same slug there.
		if ( 2 === count( $segments ) && $category instanceof WP_Term ) {
			return $this->redirect( $this->urls->category_path( $category ), $category, 'category slug found under another path' );
		}

		$doc = $this->find_doc( $last );
		if ( null !== $doc ) {
			return $this->redirect( $this->urls->doc_path( $doc ), $doc, 'doc slug found under another path' );
		}

		if ( $category instanceof WP_Term ) {
			return $this->redirect( $this->urls->category_path( $category ), $category, 'category slug found under another path' );
		}

		$renamed = $this->find_doc_by_old_slug( $last );
		if ( null !== $renamed ) {
			return $this->redirect( $this->urls->doc_path( $renamed ), $renamed, 'old doc slug' );
		}

		return $this->not_found( 'nothing matches' );
	}

	/**
	 * A visible doc by slug: published, or private for users who may read it.
	 *
	 * @param string $slug Post name.
	 */
	private function find_doc( string $slug ): ?WP_Post {
		$statuses = current_user_can( 'read_private_docs' ) ? array( 'publish', 'private' ) : array( 'publish' );
		$posts    = get_posts(
			array(
				'post_type'        => PostTypes::POST_TYPE,
				'name'             => $slug,
				'post_status'      => $statuses,
				'numberposts'      => 1,
				'suppress_filters' => true,
			)
		);

		return $posts[0] ?? null;
	}

	/**
	 * A published doc that used this slug before (_wp_old_slug).
	 *
	 * @param string $slug Old post name.
	 */
	private function find_doc_by_old_slug( string $slug ): ?WP_Post {
		$posts = get_posts(
			array(
				'post_type'        => PostTypes::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'meta_key'         => '_wp_old_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only on unmatched docs URLs.
				'meta_value'       => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- only on unmatched docs URLs.
				'suppress_filters' => true,
			)
		);

		return $posts[0] ?? null;
	}

	/**
	 * Redirect resolution ('' path = cannot build a URL → 404).
	 *
	 * @param string          $path   Canonical path.
	 * @param WP_Post|WP_Term $target Target object.
	 * @param string          $reason Explanation.
	 */
	private function redirect( string $path, WP_Post|WP_Term $target, string $reason ): Resolution {
		if ( '' === $path ) {
			return $this->not_found( 'no canonical URL (no knowledge base exists)' );
		}

		return new Resolution( Resolution::REDIRECT, array( 'error' => '404' ), $this->urls->url( $path ), $target, $reason );
	}

	/**
	 * 404 resolution.
	 *
	 * @param string $reason Explanation.
	 */
	private function not_found( string $reason ): Resolution {
		return new Resolution( Resolution::NOT_FOUND, array( 'error' => '404' ), '', null, $reason );
	}
}
