<?php
/**
 * Docs search: matching, ranking and result data.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Search;

use Flexium\Docs\Content\Relations;
use Flexium\Docs\Data\Schema;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Every term must occur (infix) in the title, headings or body of a doc.
 * Ranking (highest first): exact title > title starts with the query >
 * query as a phrase in the title > terms in the title (word starts count
 * more) > headings > body. Ties: shorter title, then alphabetical.
 *
 * Results are cached in transients keyed by the index version, so any doc
 * change invalidates them.
 */
final class Engine {

	public const MIN_LENGTH = 2;

	/**
	 * Index.
	 *
	 * @var Index
	 */
	private Index $index;

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Constructor.
	 *
	 * @param Index     $index     Search index.
	 * @param Relations $relations Relations resolver.
	 */
	public function __construct( Index $index, Relations $relations ) {
		$this->index     = $index;
		$this->relations = $relations;
	}

	/**
	 * Searches the docs.
	 *
	 * @param string       $query Raw query.
	 * @param WP_Term|null $kb    KB scope; null = all knowledge bases.
	 * @param int          $limit Max results (1-100).
	 * @return array{query: string, normalized: string, terms: string[], kb: ?WP_Term, total: int, results: array<int, array<string, mixed>>}
	 */
	public function search( string $query, ?WP_Term $kb = null, int $limit = 10 ): array {
		$query      = trim( mb_substr( $query, 0, 100, 'UTF-8' ) );
		$normalized = Normalizer::normalize( $query );
		$terms      = Normalizer::terms( $query );
		$limit      = max( 1, min( 100, $limit ) );

		$result = array(
			'query'      => $query,
			'normalized' => $normalized,
			'terms'      => $terms,
			'kb'         => $kb,
			'total'      => 0,
			'results'    => array(),
		);

		if ( mb_strlen( $normalized, 'UTF-8' ) < self::MIN_LENGTH || array() === $terms ) {
			return $result;
		}

		$this->index->flush_pending();
		if ( get_option( Index::REBUILD_FLAG ) && 0 === $this->index->count() ) {
			$this->index->rebuild();
		}

		$kb_id = null !== $kb ? (int) $kb->term_id : 0;
		$key   = 'fx_docs_search_' . md5( $normalized . '|' . $kb_id . '|' . $limit . '|' . $this->index->version() . '|' . get_locale() );
		$hit   = get_transient( $key );

		if ( is_array( $hit ) && isset( $hit['ids'], $hit['total'] ) ) {
			$ids   = array_map( 'intval', (array) $hit['ids'] );
			$total = (int) $hit['total'];
		} else {
			list( $ids, $total ) = $this->query( $normalized, $terms, $kb_id, $limit );

			/**
			 * Filters how long search results are cached (seconds; 0 = off).
			 *
			 * @param int $ttl Default 10 minutes.
			 */
			$ttl = (int) apply_filters( 'fx_docs_search_cache_ttl', 10 * MINUTE_IN_SECONDS );
			if ( $ttl > 0 ) {
				set_transient(
					$key,
					array(
						'ids'   => $ids,
						'total' => $total,
					),
					$ttl
				);
			}
		}

		/**
		 * Filters the ranked doc ids of a search.
		 *
		 * @param int[]        $ids   Doc ids, best first.
		 * @param string       $query Normalized query.
		 * @param WP_Term|null $kb    KB scope.
		 */
		$ids = array_map( 'intval', (array) apply_filters( 'fx_docs_search_results', $ids, $normalized, $kb ) );

		_prime_post_caches( $ids, false, false );
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
				$result['results'][] = $this->item( $post, $terms );
			}
		}
		$result['total'] = max( $total, count( $result['results'] ) );

		return $result;
	}

	/**
	 * Result data of one doc.
	 *
	 * @param WP_Post  $post  Doc.
	 * @param string[] $terms Normalized terms.
	 * @return array<string, mixed>
	 */
	public function item( WP_Post $post, array $terms ): array {
		$title    = wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
		$kb       = $this->relations->doc_url_kb( $post );
		$category = $this->relations->doc_url_category( $post );
		$path     = array();
		if ( null !== $kb ) {
			$path[] = $kb->name;
		}
		foreach ( null !== $category ? $this->relations->category_chain( $category ) : array() as $term ) {
			$path[] = $term->name;
		}

		$item = array(
			'id'         => (int) $post->ID,
			'title'      => $title,
			'title_html' => Highlighter::highlight( $title, $terms ),
			'url'        => (string) get_permalink( $post ),
			'kb'         => null !== $kb ? $kb->slug : '',
			'path'       => $path,
			'snippet'    => Highlighter::snippet( Normalizer::plain_text( (string) $post->post_content ), $terms ),
		);

		/**
		 * Filters one search result.
		 *
		 * @param array<string, mixed> $item  Result: id, title, title_html, url, kb, path, snippet (HTML).
		 * @param WP_Post              $post  Doc.
		 * @param string[]             $terms Normalized terms.
		 */
		return (array) apply_filters( 'fx_docs_search_item', $item, $post, $terms );
	}

	/**
	 * Ranked ids and total from the index table.
	 *
	 * @param string   $normalized Normalized query.
	 * @param string[] $terms      Terms.
	 * @param int      $kb_id      KB id (0 = all).
	 * @param int      $limit      Max ids.
	 * @return array{0: int[], 1: int}
	 */
	private function query( string $normalized, array $terms, int $kb_id, int $limit ): array {
		global $wpdb;

		$table = Schema::table( 'search' );
		$like  = static fn( string $text ): string => '%' . $wpdb->esc_like( $text ) . '%';
		$start = static fn( string $text ): string => $wpdb->esc_like( $text ) . '%';
		$word  = static fn( string $text ): string => '% ' . $wpdb->esc_like( $text ) . '%';

		$score = array();
		$args  = array();

		// Whole query.
		$score[] = 'CASE WHEN title_norm = %s THEN 1000 ELSE 0 END';
		$args[]  = $normalized;
		$score[] = 'CASE WHEN title_norm LIKE %s THEN 300 ELSE 0 END';
		$args[]  = $start( $normalized );
		$score[] = 'CASE WHEN title_norm LIKE %s THEN 120 ELSE 0 END';
		$args[]  = $like( $normalized );
		$score[] = 'CASE WHEN headings_norm LIKE %s THEN 40 ELSE 0 END';
		$args[]  = $like( $normalized );
		$score[] = 'CASE WHEN content_norm LIKE %s THEN 15 ELSE 0 END';
		$args[]  = $like( $normalized );

		// Each term.
		$where = array();
		$wargs = array();
		foreach ( $terms as $term ) {
			$score[] = 'CASE WHEN title_norm LIKE %s THEN 40 ELSE 0 END';
			$args[]  = $like( $term );
			$score[] = 'CASE WHEN title_norm LIKE %s OR title_norm LIKE %s THEN 20 ELSE 0 END';
			$args[]  = $start( $term );
			$args[]  = $word( $term );
			$score[] = 'CASE WHEN headings_norm LIKE %s THEN 12 ELSE 0 END';
			$args[]  = $like( $term );
			$score[] = 'CASE WHEN content_norm LIKE %s THEN 4 ELSE 0 END';
			$args[]  = $like( $term );

			$where[] = '( title_norm LIKE %s OR headings_norm LIKE %s OR content_norm LIKE %s )';
			array_push( $wargs, $like( $term ), $like( $term ), $like( $term ) );
		}

		if ( $kb_id > 0 ) {
			$where[] = 'kb_id = %d';
			$wargs[] = $kb_id;
		}

		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- placeholders built above, values prepared; own table; cached by the caller.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", array_merge( array( $table ), $wargs ) ) );
		if ( 0 === $total ) {
			return array( array(), 0 );
		}

		$score_sql = implode( ' + ', $score );
		$ids       = $wpdb->get_col( $wpdb->prepare( "SELECT post_id, ({$score_sql}) AS score FROM %i WHERE {$where_sql} ORDER BY score DESC, LENGTH(title_norm) ASC, title_norm ASC LIMIT %d", array_merge( $args, array( $table ), $wargs, array( $limit ) ) ) );
		// phpcs:enable

		return array( array_map( 'intval', (array) $ids ), $total );
	}
}
