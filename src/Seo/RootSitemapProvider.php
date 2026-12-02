<?php
/**
 * Core sitemap provider of the docs root.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Seo;

use Flexium\Docs\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * /wp-sitemap-fxdocs-1.xml with the docs root (/dokumentacio/): the post type
 * archive is not part of the core posts sitemap.
 */
final class RootSitemapProvider extends \WP_Sitemaps_Provider {

	public const NAME = 'fxdocs';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->name        = self::NAME;
		$this->object_type = 'fxdocs';
	}

	/**
	 * URL list of a page.
	 *
	 * @param int    $page_num       Page.
	 * @param string $object_subtype Unused.
	 * @return array<int, array<string, string>>
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- core signature.
		$url = (string) get_post_type_archive_link( PostTypes::POST_TYPE );
		if ( 1 !== (int) $page_num || '' === $url ) {
			return array();
		}

		$entry  = array( 'loc' => $url );
		$latest = get_lastpostmodified( 'gmt', PostTypes::POST_TYPE );
		if ( $latest ) {
			$entry['lastmod'] = mysql2date( DATE_W3C, $latest, false );
		}

		return array( $entry );
	}

	/**
	 * Number of pages.
	 *
	 * @param string $object_subtype Unused.
	 */
	public function get_max_num_pages( $object_subtype = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- core signature.
		return 1;
	}
}
