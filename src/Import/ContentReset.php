<?php
/**
 * Fresh start: removes all docs content of this plugin.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Import;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes every doc (all statuses, trash and revisions included), every
 * category, tag and knowledge base of this plugin with their settings (home
 * page tabs, icons, order), the statistics, the search log and index, and
 * the import state, so the next BetterDocs import starts from nothing
 * (Docs → Import "Start over", `wp fx-docs reset-content`).
 *
 * Kept: the plugin settings, the synonym dictionary, the media library and
 * anything of BetterDocs (only our post type and taxonomies are queried).
 */
final class ContentReset {

	/**
	 * Own tables emptied by the reset.
	 */
	private const TABLES = array( 'fx_docs_views', 'fx_docs_feedback', 'fx_docs_search_log', 'fx_docs_search' );

	/**
	 * Options of the import and the statistics (the settings stay).
	 */
	private const OPTIONS = array( 'fx_docs_import_last', 'fx_docs_search_handled', 'fx_docs_health_last' );

	/**
	 * What a reset would remove.
	 *
	 * @return array{docs: int, categories: int, tags: int, knowledge_bases: int}
	 */
	public static function counts(): array {
		return array(
			'docs'            => count( self::doc_ids() ),
			'categories'      => count( self::term_ids( Taxonomies::CATEGORY ) ),
			'tags'            => count( self::term_ids( Taxonomies::TAG ) ),
			'knowledge_bases' => count( self::term_ids( Taxonomies::KB ) ),
		);
	}

	/**
	 * Removes the content.
	 *
	 * @return array{docs: int, categories: int, tags: int, knowledge_bases: int}
	 */
	public static function run(): array {
		global $wpdb;

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a few hundred deletions.
		}
		wp_defer_term_counting( true );

		$removed = array(
			'docs'            => 0,
			'categories'      => 0,
			'tags'            => 0,
			'knowledge_bases' => 0,
		);
		foreach ( self::doc_ids() as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				++$removed['docs'];
			}
		}
		$taxonomies = array(
			'categories'      => Taxonomies::CATEGORY,
			'tags'            => Taxonomies::TAG,
			'knowledge_bases' => Taxonomies::KB,
		);
		foreach ( $taxonomies as $key => $taxonomy ) {
			// Children first, so no category is moved up to a parent that goes next.
			foreach ( array_reverse( self::term_ids( $taxonomy ) ) as $term_id ) {
				if ( true === wp_delete_term( $term_id, $taxonomy ) ) {
					++$removed[ $key ];
				}
			}
		}
		wp_defer_term_counting( false );

		foreach ( self::TABLES as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own tables; DELETE works on MySQL and SQLite.
			$wpdb->query( "DELETE FROM {$wpdb->prefix}{$table}" );
		}
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		Job::delete();

		fx_docs()->tree()->flush();
		$page_cache = fx_docs()->service( 'page_cache' );
		if ( $page_cache instanceof \Flexium\Docs\Compat\PageCache ) {
			$page_cache->purge();
		}

		/**
		 * Fires after Docs → Import "Start over" removed the docs content.
		 *
		 * @param array<string, int> $removed Removed docs, categories, tags, knowledge bases.
		 */
		do_action( 'fx_docs_content_reset', $removed );

		return $removed;
	}

	/**
	 * Every doc of this plugin, any status.
	 *
	 * @return int[]
	 */
	private static function doc_ids(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- every status incl. trash and auto-draft; own post type only.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID", PostTypes::POST_TYPE ) ) );
	}

	/**
	 * Every term of one of our taxonomies, parents before children.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function term_ids( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'id=>parent',
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$ordered = array();
		$add     = static function ( int $parent_id ) use ( &$add, &$ordered, $terms ): void {
			foreach ( $terms as $id => $term_parent ) {
				if ( (int) $term_parent === $parent_id && ! in_array( (int) $id, $ordered, true ) ) {
					$ordered[] = (int) $id;
					$add( (int) $id );
				}
			}
		};
		$add( 0 );
		// Terms whose parent is missing.
		foreach ( array_keys( $terms ) as $id ) {
			if ( ! in_array( (int) $id, $ordered, true ) ) {
				$ordered[] = (int) $id;
			}
		}

		return $ordered;
	}
}
