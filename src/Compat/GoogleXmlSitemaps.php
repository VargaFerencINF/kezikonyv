<?php
/**
 * Google XML Sitemaps (google-sitemap-generator) integration.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Compat;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Seo\Sitemaps;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The global `/sitemap.xml` of flexium.hu is made by Google XML Sitemaps; the
 * BetterDocs docs, categories and knowledge bases are listed there as their
 * own sub-sitemaps because they are ticked in its settings. This puts the
 * docs of this plugin there the same way, without anything to tick:
 *
 * - live mode: the docs (`fx_doc-sitemap.xml`), the knowledge base homes
 *   (`fx_knowledge_base-sitemap.xml`) and, when indexable, the categories
 *   and tags are added to the enabled post types / taxonomies (read-time
 *   filter on its option `sm_options`, nothing is written); the docs root
 *   and the categories whose docs are only in sub-categories (Google XML
 *   Sitemaps lists only terms with direct posts) go into its misc sitemap;
 * - docs marked noindex in Yoast SEO and noindexed taxonomies are left out
 *   (on every build: the ids it stores in `sm_b_exclude` are dropped again);
 * - parallel (test) mode: nothing of the docs is listed, even if ticked;
 * - its sitemaps are purged from the page cache with the docs URLs.
 *
 * Every hook is inert while Google XML Sitemaps is not active.
 */
final class GoogleXmlSitemaps implements Service {

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Sitemap rules of the docs (exclusions shared with core / Yoast).
	 *
	 * @var Sitemaps
	 */
	private Sitemaps $sitemaps;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings.
	 * @param Sitemaps $sitemaps Sitemap rules.
	 */
	public function __construct( Settings $settings, Sitemaps $sitemaps ) {
		$this->settings = $settings;
		$this->sitemaps = $sitemaps;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'option_sm_options', array( $this, 'options' ) );
		add_filter( 'sm_sitemap_exclude_post_types', array( $this, 'exclude_post_types' ) );
		add_filter( 'sm_sitemap_exclude_taxonomy', array( $this, 'exclude_taxonomies' ) );
		add_filter( 'sm_exclude_from_sitemap_by_post_ids', array( $this, 'exclude_post_ids' ) );
		add_filter( 'sm_exclude_from_sitemap_by_term_ids', array( $this, 'exclude_term_ids' ) );
		add_action( 'sm_buildmap', array( $this, 'add_urls' ) );
		add_filter( 'fx_docs_purge_urls', array( $this, 'purge_urls' ) );
	}

	/**
	 * Whether Google XML Sitemaps is loaded.
	 */
	public static function active(): bool {
		return class_exists( 'GoogleSitemapGenerator' );
	}

	/**
	 * The docs taxonomies to list (live mode, indexable ones).
	 *
	 * @return string[]
	 */
	public function taxonomies(): array {
		if ( $this->sitemaps->docs_excluded() ) {
			return array();
		}

		return array_values( array_diff( array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG ), $this->sitemaps->excluded_taxonomies() ) );
	}

	/**
	 * Read-time options of Google XML Sitemaps: our post type and
	 * taxonomies enabled in live mode, removed in parallel mode.
	 *
	 * @param mixed $options Stored `sm_options`.
	 * @return mixed
	 */
	public function options( $options ) {
		if ( ! is_array( $options ) ) {
			return $options;
		}
		$ours  = array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG );
		$types = array_values( array_diff( array_filter( (array) ( $options['sm_in_customtypes'] ?? array() ) ), array( PostTypes::POST_TYPE ) ) );
		$tax   = array_values( array_diff( array_filter( (array) ( $options['sm_in_tax'] ?? array() ) ), $ours ) );
		if ( ! $this->sitemaps->docs_excluded() ) {
			$types[] = PostTypes::POST_TYPE;
			$tax     = array_merge( $tax, $this->taxonomies() );
		}
		$options['sm_in_customtypes'] = $types;
		$options['sm_in_tax']         = $tax;
		// Google XML Sitemaps saves the ids returned by the exclude filter
		// into its own list (`sm_b_exclude`): a doc whose noindex is removed
		// later would stay out for good. Docs are left out by
		// exclude_post_ids() on every build instead.
		if ( ! empty( $options['sm_b_exclude'] ) && is_array( $options['sm_b_exclude'] ) ) {
			$options['sm_b_exclude'] = array_values( array_diff( array_map( 'intval', $options['sm_b_exclude'] ), self::doc_ids() ) );
		}

		return $options;
	}

	/**
	 * Parallel mode: the docs post type is never listed.
	 *
	 * @param mixed $exclude Post types to leave out.
	 * @return array<int, string>
	 */
	public function exclude_post_types( $exclude ): array {
		$exclude = is_array( $exclude ) ? $exclude : array();
		if ( $this->sitemaps->docs_excluded() ) {
			$exclude[] = PostTypes::POST_TYPE;
		}

		return $exclude;
	}

	/**
	 * Noindexed docs taxonomies (all of them in parallel mode) are never listed.
	 *
	 * @param mixed $exclude Taxonomies to leave out.
	 * @return array<int, string>
	 */
	public function exclude_taxonomies( $exclude ): array {
		$exclude = is_array( $exclude ) ? $exclude : array();

		return array_values( array_unique( array_merge( $exclude, $this->sitemaps->excluded_taxonomies() ) ) );
	}

	/**
	 * Docs marked noindex in Yoast SEO.
	 *
	 * @param mixed $exclude Post ids to leave out.
	 * @return array<int, int>
	 */
	public function exclude_post_ids( $exclude ): array {
		global $wpdb;

		$exclude = is_array( $exclude ) ? $exclude : array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sitemap builds only; one indexed meta lookup.
		$noindex = $wpdb->get_col( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND pm.meta_key = '_yoast_wpseo_meta-robots-noindex' AND pm.meta_value = '1'", PostTypes::POST_TYPE ) );

		return array_values( array_unique( array_merge( $exclude, array_map( 'intval', $noindex ) ) ) );
	}

	/**
	 * Categories whose whole subtree has no published doc.
	 *
	 * @param mixed $exclude Term ids to leave out.
	 * @return array<int, int>
	 */
	public function exclude_term_ids( $exclude ): array {
		$exclude = is_array( $exclude ) ? $exclude : array();

		return array_values( array_unique( array_merge( $exclude, $this->sitemaps->empty_category_ids() ) ) );
	}

	/**
	 * Misc sitemap: the docs root and the categories with docs only in
	 * sub-categories (no direct docs: Google XML Sitemaps skips them).
	 */
	public function add_urls(): void {
		if ( ! self::active() || $this->sitemaps->docs_excluded() ) {
			return;
		}
		$generator = \GoogleSitemapGenerator::get_instance();
		if ( ! is_object( $generator ) || ! method_exists( $generator, 'add_url' ) ) {
			return;
		}
		$last = self::last_modified();

		$root = get_post_type_archive_link( PostTypes::POST_TYPE );
		if ( is_string( $root ) && '' !== $root ) {
			$generator->add_url( $root, $last, 'weekly', 0.6 );
		}

		if ( ! in_array( Taxonomies::CATEGORY, $this->taxonomies(), true ) ) {
			return;
		}
		$tree = fx_docs()->tree();
		if ( null === $tree ) {
			return;
		}
		$walk = static function ( array $nodes ) use ( &$walk, $generator, $last ): void {
			foreach ( $nodes as $node ) {
				if ( 0 === (int) $node['count'] && (int) $node['total'] > 0 ) {
					$link = get_term_link( (int) $node['id'], Taxonomies::CATEGORY );
					if ( is_string( $link ) ) {
						$generator->add_url( $link, $last, 'weekly', 0.3 );
					}
				}
				$walk( (array) $node['children'] );
			}
		};
		$walk( $tree->forest() );
	}

	/**
	 * The sitemaps of Google XML Sitemaps that list docs, purged from the
	 * page cache with the docs URLs (W3 Total Cache caches them as feeds).
	 *
	 * @param mixed $urls URLs to purge.
	 * @return array<int, string>
	 */
	public function purge_urls( $urls ): array {
		$urls = is_array( $urls ) ? $urls : array();
		if ( ! self::active() ) {
			return $urls;
		}
		$options = get_option( 'sm_options' );
		$name    = is_array( $options ) && ! empty( $options['sm_b_sitemap_name'] ) ? sanitize_file_name( (string) $options['sm_b_sitemap_name'] ) : 'sitemap';
		$urls[]  = home_url( '/' . $name . '.xml' );
		$urls[]  = home_url( '/' . $name . '-misc.xml' );
		foreach ( array_merge( array( PostTypes::POST_TYPE ), $this->taxonomies() ) as $type ) {
			$urls[] = home_url( '/' . $type . '-' . $name . '.xml' );
		}

		return $urls;
	}

	/**
	 * Ids of all docs (cached per request).
	 *
	 * @return int[]
	 */
	private static function doc_ids(): array {
		global $wpdb;
		static $ids = null;

		if ( null === $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sitemap option reads only; one id list per request.
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", PostTypes::POST_TYPE ) ) );
		}

		return $ids;
	}

	/**
	 * Unix time of the last change of a published doc.
	 */
	private static function last_modified(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sitemap builds only.
		$gmt = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", PostTypes::POST_TYPE ) );

		return '' !== $gmt ? (int) strtotime( $gmt . ' UTC' ) : time();
	}
}
