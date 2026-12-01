<?php
/**
 * Storage of "Was this helpful?" votes.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Rows in `{prefix}fx_docs_feedback` plus two counters per doc
 * (`_fx_docs_feedback_yes`, `_fx_docs_feedback_no`) for cheap listing.
 *
 * Personal data: no IP or user agent is stored, only a salted HMAC of them
 * (`visitor_hash`) to allow one vote per visitor and doc.
 */
final class Feedback {

	public const META_YES = '_fx_docs_feedback_yes';
	public const META_NO  = '_fx_docs_feedback_no';

	/**
	 * Whether the visitor already voted on the doc.
	 *
	 * @param int    $post_id      Doc id.
	 * @param string $visitor_hash Visitor hash.
	 */
	public function has_voted( int $post_id, string $visitor_hash ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, write path.
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d AND visitor_hash = %s LIMIT 1', Schema::table( 'feedback' ), $post_id, $visitor_hash ) );
	}

	/**
	 * Stores a vote and updates the doc counters.
	 *
	 * @param int    $post_id      Doc id.
	 * @param int    $kb_id        KB term id (0 when none).
	 * @param bool   $helpful      Vote.
	 * @param string $visitor_hash Visitor hash.
	 * @return int Row id (0 on failure).
	 */
	public function add_vote( int $post_id, int $kb_id, bool $helpful, string $visitor_hash ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		$ok = $wpdb->insert(
			Schema::table( 'feedback' ),
			array(
				'post_id'      => $post_id,
				'kb_id'        => $kb_id,
				'vote'         => $helpful ? 1 : 0,
				'visitor_hash' => $visitor_hash,
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);

		if ( false === $ok ) {
			return 0;
		}

		// Read before any other query overwrites it.
		$id = (int) $wpdb->insert_id;

		$key = $helpful ? self::META_YES : self::META_NO;
		update_post_meta( $post_id, $key, (int) get_post_meta( $post_id, $key, true ) + 1 );

		return $id;
	}

	/**
	 * Adds the optional message to a vote (once).
	 *
	 * @param int    $id      Row id.
	 * @param string $message Message.
	 * @return bool Whether the row was updated.
	 */
	public function add_message( int $id, string $message ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET message = %s WHERE id = %d AND message IS NULL', Schema::table( 'feedback' ), $message, $id ) );

		return 1 === (int) $updated;
	}

	/**
	 * One row.
	 *
	 * @param int $id Row id.
	 * @return array<string, mixed>|null
	 */
	public function get( int $id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'feedback' ), $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Vote counters of a doc.
	 *
	 * @param int $post_id Doc id.
	 * @return array{yes: int, no: int}
	 */
	public function counts( int $post_id ): array {
		return array(
			'yes' => (int) get_post_meta( $post_id, self::META_YES, true ),
			'no'  => (int) get_post_meta( $post_id, self::META_NO, true ),
		);
	}
}
