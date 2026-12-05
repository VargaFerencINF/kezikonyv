<?php
/**
 * XML sitemaps of the docs.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Seo;

use Flexium\Docs\Compat\ParallelMode;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Core sitemaps (wp-sitemap.xml) already use our permalinks for docs, KB
 * homes, categories and tags. This service:
 * - drops category / tag sitemaps when those archives are noindex
 *   (settings `index_categories`, `index_tags`), so the sitemap lists only
 *   indexable canonical URLs;
 * - adds the docs root (/dokumentacio/), which core does not list;
 * - leaves out docs marked noindex in Yoast SEO (imported per-doc setting);
 * - does the same exclusions for Yoast SEO and Rank Math sitemaps.
 */
final class Sitemaps implements Service {

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'core_taxonomies' ) );
		add_filter( 'wp_sitemaps_post_types', array( $this, 'core_post_types' ) );
		add_filter( 'wpseo_sitemap_exclude_post_type', array( $this, 'exclude_post_type' ), 10, 2 );
		add_filter( 'rank_math/sitemap/exclude_post_type', array( $this, 'exclude_post_type' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( $this, 'core_term_args' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'core_post_args' ), 10, 2 );
		add_filter( 'wpseo_sitemap_exclude_empty_terms', array( $this, 'yoast_keep_empty' ), 10, 2 );
		add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', array( $this, 'empty_category_ids' ) );
		add_action( 'wp_sitemaps_init', array( $this, 'add_root_provider' ) );
		add_filter( 'wpseo_sitemap_exclude_taxonomy', array( $this, 'exclude_taxonomy' ), 10, 2 );
		add_filter( 'rank_math/sitemap/exclude_taxonomy', array( $this, 'exclude_taxonomy' ), 10, 2 );
	}

	/**
	 * Taxonomies left out of the sitemaps.
	 *
	 * @return string[]
	 */
	public function excluded_taxonomies(): array {
		if ( ParallelMode::active( $this->settings ) ) {
			return array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG );
		}
		$excluded = array();
		if ( ! $this->settings->get( 'index_categories', true ) ) {
			$excluded[] = Taxonomies::CATEGORY;
		}
		if ( ! $this->settings->get( 'index_tags', false ) ) {
			$excluded[] = Taxonomies::TAG;
		}

		/**
		 * Filters the docs taxonomies left out of the XML sitemaps.
		 *
		 * @param string[] $excluded Taxonomy names.
		 */
		return (array) apply_filters( 'fx_docs_sitemap_excluded_taxonomies', $excluded );
	}

	/**
	 * Whether the docs are left out of every sitemap (parallel mode).
	 */
	public function docs_excluded(): bool {
		return ParallelMode::active( $this->settings );
	}

	/**
	 * Core: no docs sitemap in parallel mode.
	 *
	 * @param array<string, mixed> $post_types Post type objects.
	 * @return array<string, mixed>
	 */
	public function core_post_types( $post_types ): array {
		$post_types = (array) $post_types;
		if ( $this->docs_excluded() ) {
			unset( $post_types[ PostTypes::POST_TYPE ] );
		}

		return $post_types;
	}

	/**
	 * Yoast / Rank Math: no docs sitemap in parallel mode.
	 *
	 * @param bool   $exclude   Excluded.
	 * @param string $post_type Post type.
	 */
	public function exclude_post_type( $exclude, $post_type = '' ): bool {
		return (bool) $exclude || ( PostTypes::POST_TYPE === (string) $post_type && $this->docs_excluded() );
	}

	/**
	 * Core: remove the excluded taxonomies.
	 *
	 * @param array<string, \WP_Taxonomy> $taxonomies Taxonomies in the sitemap.
	 * @return array<string, \WP_Taxonomy>
	 */
	public function core_taxonomies( array $taxonomies ): array {
		return array_diff_key( $taxonomies, array_flip( $this->excluded_taxonomies() ) );
	}

	/**
	 * Categories whose whole subtree has no published doc (their page shows
	 * an empty state): left out of the sitemaps. Categories with docs only in
	 * sub-categories stay in (core and Yoast would drop them as "empty").
	 *
	 * @return int[]
	 */
	public function empty_category_ids(): array {
		$tree = fx_docs()->tree();
		if ( null === $tree ) {
			return array();
		}

		$empty = array();
		$walk  = static function ( array $nodes ) use ( &$walk, &$empty ): void {
			foreach ( $nodes as $node ) {
				if ( 0 === (int) $node['total'] ) {
					$empty[] = (int) $node['id'];
				}
				$walk( (array) $node['children'] );
			}
		};
		$walk( $tree->forest() );

		return $empty;
	}

	/**
	 * Core: categories by subtree, not by direct doc count.
	 *
	 * @param array<string, mixed> $args     get_terms() arguments.
	 * @param string               $taxonomy Taxonomy.
	 * @return array<string, mixed>
	 */
	public function core_term_args( $args, $taxonomy ): array {
		if ( Taxonomies::CATEGORY === $taxonomy ) {
			$args['hide_empty'] = false;
			$args['exclude']    = $this->empty_category_ids();
		}

		return (array) $args;
	}

	/**
	 * Core: docs marked noindex (Yoast meta) are not listed.
	 *
	 * @param array<string, mixed> $args      WP_Query arguments.
	 * @param string               $post_type Post type.
	 * @return array<string, mixed>
	 */
	public function core_post_args( $args, $post_type ): array {
		$args = (array) $args;
		if ( PostTypes::POST_TYPE === $post_type ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- sitemap pages are cached by crawlers; one LEFT JOIN.
			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => '_yoast_wpseo_meta-robots-noindex',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_yoast_wpseo_meta-robots-noindex',
					'value'   => '1',
					'compare' => '!=',
				),
			);
		}

		return $args;
	}

	/**
	 * Yoast: keep categories without direct docs (empty ones are excluded by id).
	 *
	 * @param bool         $exclude    Exclude empty terms.
	 * @param array|string $taxonomies Taxonomies of the sitemap.
	 */
	public function yoast_keep_empty( $exclude, $taxonomies = array() ): bool {
		return in_array( Taxonomies::CATEGORY, (array) $taxonomies, true ) ? false : (bool) $exclude;
	}

	/**
	 * Core: sitemap with the docs root.
	 *
	 * @param \WP_Sitemaps $sitemaps Sitemaps object.
	 */
	public function add_root_provider( $sitemaps ): void {
		if ( $sitemaps instanceof \WP_Sitemaps && ! $this->docs_excluded() ) {
			$sitemaps->registry->add_provider( RootSitemapProvider::NAME, new RootSitemapProvider() );
		}
	}

	/**
	 * Yoast / Rank Math: exclude a taxonomy sitemap.
	 *
	 * @param bool   $exclude  Excluded.
	 * @param string $taxonomy Taxonomy.
	 */
	public function exclude_taxonomy( $exclude, $taxonomy = '' ): bool {
		return (bool) $exclude || in_array( (string) $taxonomy, $this->excluded_taxonomies(), true );
	}
}
