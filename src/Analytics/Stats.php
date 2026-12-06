<?php
/**
 * Reports of the analytics dashboard.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Analytics;

use Flexium\Docs\Data\Schema;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Every report is one grouped query on an own table (views, feedback,
 * search log) for a date range and an optional KB; the docs of a report
 * are primed in one go (posts, terms, meta), so a report costs a fixed
 * number of queries whatever its length.
 */
final class Stats {

	/**
	 * First day (Y-m-d, UTC).
	 *
	 * @var string
	 */
	private string $from;

	/**
	 * Last day (Y-m-d, UTC).
	 *
	 * @var string
	 */
	private string $to;

	/**
	 * KB id (0 = every KB).
	 *
	 * @var int
	 */
	private int $kb_id;

	/**
	 * Constructor.
	 *
	 * @param string $from  First day (Y-m-d).
	 * @param string $to    Last day (Y-m-d).
	 * @param int    $kb_id KB id, 0 = all.
	 */
	public function __construct( string $from, string $to, int $kb_id = 0 ) {
		$this->from  = self::date( $from, gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ) );
		$this->to    = self::date( $to, gmdate( 'Y-m-d' ) );
		$this->kb_id = max( 0, $kb_id );
		if ( $this->from > $this->to ) {
			list( $this->from, $this->to ) = array( $this->to, $this->from );
		}
	}

	/**
	 * Valid Y-m-d or the fallback.
	 *
	 * @param string $value    Date.
	 * @param string $fallback Fallback.
	 */
	public static function date( string $value, string $fallback ): string {
		$value = trim( $value );
		$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) );

		return false !== $date && $date->format( 'Y-m-d' ) === $value ? $value : $fallback;
	}

	/**
	 * Range and filter.
	 *
	 * @return array{from: string, to: string, kb: int}
	 */
	public function range(): array {
		return array(
			'from' => $this->from,
			'to'   => $this->to,
			'kb'   => $this->kb_id,
		);
	}

	/**
	 * Totals: views, votes, helpful %, searches, zero-result searches.
	 *
	 * @return array{views: int, votes: int, yes: int, helpful: ?int, messages: int, searches: int, zero: int}
	 */
	public function summary(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables, admin report.
		$views = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(views),0) FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d)', Schema::table( 'views' ), $this->from, $this->to, $this->kb_id, $this->kb_id ) );
		$votes = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS votes, COALESCE(SUM(vote),0) AS yes, COALESCE(SUM(CASE WHEN message IS NOT NULL AND message <> '' THEN 1 ELSE 0 END),0) AS messages FROM %i WHERE created_at BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d)", Schema::table( 'feedback' ), $this->from . ' 00:00:00', $this->to . ' 23:59:59', $this->kb_id, $this->kb_id ), ARRAY_A );
		$log   = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(searches),0) AS searches, COALESCE(SUM(CASE WHEN results = 0 THEN searches ELSE 0 END),0) AS zero FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d)', Schema::table( 'search_log' ), $this->from, $this->to, $this->kb_id, $this->kb_id ), ARRAY_A );
		// phpcs:enable

		$total = (int) ( $votes['votes'] ?? 0 );
		$yes   = (int) ( $votes['yes'] ?? 0 );

		return array(
			'views'    => $views,
			'votes'    => $total,
			'yes'      => $yes,
			'helpful'  => $total > 0 ? (int) round( 100 * $yes / $total ) : null,
			'messages' => (int) ( $votes['messages'] ?? 0 ),
			'searches' => (int) ( $log['searches'] ?? 0 ),
			'zero'     => (int) ( $log['zero'] ?? 0 ),
		);
	}

	/**
	 * Docs by views in the range, with their votes in the range.
	 *
	 * @param int $limit Rows.
	 * @return array<int, array{post: WP_Post, views: int, votes: int, yes: int, helpful: ?int}>
	 */
	public function top_docs( int $limit = 50 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin report.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, SUM(views) AS views FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d) GROUP BY post_id ORDER BY views DESC, post_id ASC LIMIT %d', Schema::table( 'views' ), $this->from, $this->to, $this->kb_id, $this->kb_id, $limit ), ARRAY_A );

		$views = array_map( 'intval', array_column( $rows, 'views', 'post_id' ) );
		$votes = $this->votes_by_doc( array_keys( $views ) );
		$out   = array();
		foreach ( $this->posts( array_keys( $views ) ) as $id => $post ) {
			$vote  = $votes[ $id ] ?? array(
				'votes' => 0,
				'yes'   => 0,
			);
			$out[] = array(
				'post'    => $post,
				'views'   => $views[ $id ] ?? 0,
				'votes'   => $vote['votes'],
				'yes'     => $vote['yes'],
				'helpful' => $vote['votes'] > 0 ? (int) round( 100 * $vote['yes'] / $vote['votes'] ) : null,
			);
		}

		return $out;
	}

	/**
	 * Docs with "not helpful" votes in the range, worst first (most "no"
	 * votes, then lowest helpful %).
	 *
	 * @param int $limit Rows.
	 * @return array<int, array{post: WP_Post, votes: int, yes: int, no: int, helpful: int, messages: int}>
	 */
	public function feedback_docs( int $limit = 50 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin report.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, COUNT(*) AS votes, SUM(vote) AS yes, SUM(CASE WHEN message IS NOT NULL AND message <> '' THEN 1 ELSE 0 END) AS messages FROM %i WHERE created_at BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d) GROUP BY post_id ORDER BY (COUNT(*) - SUM(vote)) DESC, (SUM(vote) * 1.0 / COUNT(*)) ASC, post_id ASC LIMIT %d", Schema::table( 'feedback' ), $this->from . ' 00:00:00', $this->to . ' 23:59:59', $this->kb_id, $this->kb_id, $limit ), ARRAY_A );

		$posts = $this->posts( array_column( $rows, 'post_id' ) );
		$out   = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['post_id'];
			if ( ! isset( $posts[ $id ] ) ) {
				continue;
			}
			$votes = (int) $row['votes'];
			$yes   = (int) $row['yes'];
			$out[] = array(
				'post'     => $posts[ $id ],
				'votes'    => $votes,
				'yes'      => $yes,
				'no'       => $votes - $yes,
				'helpful'  => (int) round( 100 * $yes / max( 1, $votes ) ),
				'messages' => (int) $row['messages'],
			);
		}

		return $out;
	}

	/**
	 * Vote messages in the range, newest first.
	 *
	 * @param int $limit Rows.
	 * @return array<int, array{post: WP_Post, vote: bool, message: string, date: string}>
	 */
	public function messages( int $limit = 50 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin report.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, vote, message, created_at FROM %i WHERE message IS NOT NULL AND message <> '' AND created_at BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d) ORDER BY created_at DESC, id DESC LIMIT %d", Schema::table( 'feedback' ), $this->from . ' 00:00:00', $this->to . ' 23:59:59', $this->kb_id, $this->kb_id, $limit ), ARRAY_A );
		$posts = $this->posts( array_column( $rows, 'post_id' ) );
		$out   = array();
		foreach ( $rows as $row ) {
			if ( isset( $posts[ (int) $row['post_id'] ] ) ) {
				$out[] = array(
					'post'    => $posts[ (int) $row['post_id'] ],
					'vote'    => 1 === (int) $row['vote'],
					'message' => (string) $row['message'],
					'date'    => (string) $row['created_at'],
				);
			}
		}

		return $out;
	}

	/**
	 * Searches in the range by frequency.
	 *
	 * @param bool $zero_only Only searches without results.
	 * @param int  $limit     Rows.
	 * @return array<int, array{query: string, kb_id: int, searches: int, results: int}>
	 */
	public function searches( bool $zero_only = false, int $limit = 50 ): array {
		global $wpdb;

		$zero = $zero_only ? 1 : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin report.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT query_norm, kb_id, SUM(searches) AS searches, MIN(results) AS results FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d) AND (%d = 0 OR results = 0) GROUP BY query_norm, kb_id ORDER BY searches DESC, query_norm ASC LIMIT %d', Schema::table( 'search_log' ), $this->from, $this->to, $this->kb_id, $this->kb_id, $zero, $limit ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'query'    => (string) $row['query_norm'],
				'kb_id'    => (int) $row['kb_id'],
				'searches' => (int) $row['searches'],
				'results'  => (int) $row['results'],
			),
			$rows
		);
	}

	/**
	 * Work list of the searches that never found anything in the range
	 * (D1): near-identical queries (same words in another order) merged into
	 * one row, most searched first.
	 *
	 * @param int $limit Rows.
	 * @return array<int, array{query: string, variants: string[], kb_id: int, searches: int, first: string, last: string}>
	 */
	public function missing( int $limit = 200 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin report.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT query_norm, kb_id, SUM(searches) AS searches, MIN(day) AS first, MAX(day) AS last FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d) GROUP BY query_norm, kb_id HAVING MAX(results) = 0 ORDER BY searches DESC, query_norm ASC LIMIT %d', Schema::table( 'search_log' ), $this->from, $this->to, $this->kb_id, $this->kb_id, 2000 ), ARRAY_A );

		$groups = array();
		foreach ( $rows as $row ) {
			$words = explode( ' ', (string) $row['query_norm'] );
			sort( $words );
			$key = (int) $row['kb_id'] . '|' . implode( ' ', $words );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'query'    => (string) $row['query_norm'],
					'variants' => array(),
					'kb_id'    => (int) $row['kb_id'],
					'searches' => 0,
					'first'    => (string) $row['first'],
					'last'     => (string) $row['last'],
				);
			} elseif ( $groups[ $key ]['query'] !== $row['query_norm'] ) {
				$groups[ $key ]['variants'][] = (string) $row['query_norm'];
			}
			$groups[ $key ]['searches'] += (int) $row['searches'];
			$groups[ $key ]['first']     = min( $groups[ $key ]['first'], (string) $row['first'] );
			$groups[ $key ]['last']      = max( $groups[ $key ]['last'], (string) $row['last'] );
		}

		$groups = array_values( $groups );
		usort( $groups, static fn( array $a, array $b ): int => array( $b['searches'], $a['query'] ) <=> array( $a['searches'], $b['query'] ) );

		return array_slice( $groups, 0, $limit );
	}

	/**
	 * Daily views in the range (for the chart), every day present.
	 *
	 * @return array<string, int> Y-m-d => views.
	 */
	public function daily_views(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin report.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(views) AS views FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR kb_id = %d) GROUP BY day', Schema::table( 'views' ), $this->from, $this->to, $this->kb_id, $this->kb_id ), ARRAY_A );
		$map  = array_column( $rows, 'views', 'day' );

		$days = array();
		$last = strtotime( $this->to . ' UTC' );
		for ( $t = strtotime( $this->from . ' UTC' ); $t <= $last; $t += DAY_IN_SECONDS ) {
			$day          = gmdate( 'Y-m-d', $t );
			$days[ $day ] = (int) ( $map[ $day ] ?? 0 );
		}

		return $days;
	}

	/**
	 * Votes per doc for a set of docs in the range (one query).
	 *
	 * @param int[] $ids Doc ids.
	 * @return array<int, array{votes: int, yes: int}>
	 */
	private function votes_by_doc( array $ids ): array {
		global $wpdb;
		if ( array() === $ids ) {
			return array();
		}

		$in = implode( ',', array_map( 'intval', $ids ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; $in is a list of integers.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, COUNT(*) AS votes, SUM(vote) AS yes FROM %i WHERE post_id IN ({$in}) AND created_at BETWEEN %s AND %s GROUP BY post_id", Schema::table( 'feedback' ), $this->from . ' 00:00:00', $this->to . ' 23:59:59' ), ARRAY_A );

		$out = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['post_id'] ] = array(
				'votes' => (int) $row['votes'],
				'yes'   => (int) $row['yes'],
			);
		}

		return $out;
	}

	/**
	 * Docs by id with posts, terms and meta primed in a few queries.
	 *
	 * @param array<int, int|string> $ids Ids in order.
	 * @return array<int, WP_Post> id => post (missing ones left out).
	 */
	private function posts( array $ids ): array {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, true, true );

		$out = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof WP_Post ) {
				$out[ $id ] = $post;
			}
		}

		return $out;
	}
}
