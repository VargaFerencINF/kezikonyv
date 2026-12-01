<?php
/**
 * Search log: searches per day, KB and normalized query.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Search;

use Flexium\Docs\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregated, anonymous: `{prefix}fx_docs_search_log` holds one row per day,
 * KB and normalized query with the number of searches and the last result
 * count. No IP, user, cookie or raw query is stored. Read by the admin
 * analytics (phase 11); zero-result queries show missing content.
 */
final class Log {

	/**
	 * Counts a search.
	 *
	 * @param string $normalized Normalized query.
	 * @param int    $kb_id      KB id (0 = all).
	 * @param int    $results    Result count.
	 * @return bool Whether it was recorded.
	 */
	public function record( string $normalized, int $kb_id, int $results ): bool {
		global $wpdb;

		$normalized = mb_substr( trim( $normalized ), 0, 190, 'UTF-8' );

		/**
		 * Filters whether a search is logged.
		 *
		 * @param bool   $log        Default true for queries of 2+ characters.
		 * @param string $normalized Normalized query.
		 * @param int    $kb_id      KB id (0 = all).
		 */
		if ( ! apply_filters( 'fx_docs_search_log_enabled', mb_strlen( $normalized, 'UTF-8' ) >= Engine::MIN_LENGTH, $normalized, $kb_id ) ) {
			return false;
		}

		$table = Schema::table( 'search_log' );
		$day   = gmdate( 'Y-m-d' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, write path.
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE day = %s AND kb_id = %d AND query_norm = %s', $table, $day, $kb_id, $normalized ) );
		if ( $id > 0 ) {
			$done = false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET searches = searches + 1, results = %d WHERE id = %d', $table, $results, $id ) );
		} else {
			$done = false !== $wpdb->insert(
				$table,
				array(
					'day'        => $day,
					'kb_id'      => $kb_id,
					'query_norm' => $normalized,
					'searches'   => 1,
					'results'    => $results,
				),
				array( '%s', '%d', '%s', '%d', '%d' )
			);
		}
		// phpcs:enable

		return $done;
	}

	/**
	 * Top queries of the last days (for reports).
	 *
	 * @param int  $days         Days back.
	 * @param bool $zero_results Only queries without results.
	 * @param int  $limit        Rows.
	 * @return array<int, array{query_norm: string, kb_id: int, searches: int, results: int}>
	 */
	public function top( int $days = 30, bool $zero_results = false, int $limit = 20 ): array {
		global $wpdb;

		$since = gmdate( 'Y-m-d', time() - max( 1, $days ) * DAY_IN_SECONDS );
		$zero  = $zero_results ? ' AND results = 0' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; $zero is a constant fragment.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT query_norm, kb_id, SUM(searches) AS searches, MIN(results) AS results FROM %i WHERE day >= %s{$zero} GROUP BY query_norm, kb_id ORDER BY searches DESC, query_norm ASC LIMIT %d", Schema::table( 'search_log' ), $since, $limit ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'query_norm' => (string) $row['query_norm'],
				'kb_id'      => (int) $row['kb_id'],
				'searches'   => (int) $row['searches'],
				'results'    => (int) $row['results'],
			),
			(array) $rows
		);
	}
}
