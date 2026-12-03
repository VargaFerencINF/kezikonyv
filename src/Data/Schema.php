<?php
/**
 * Own database tables.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Tables of Flexium Docs ({prefix}fx_docs_*). Created / updated with dbDelta
 * on activation and version upgrades; dropped only by uninstall.php.
 */
final class Schema {

	/**
	 * Table name with prefix.
	 *
	 * @param string $name Short name, e.g. 'feedback'.
	 */
	public static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . 'fx_docs_' . $name;
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$feedback = self::table( 'feedback' );

		// One row per vote. visitor_hash = HMAC of IP + user agent (no raw IP).
		dbDelta(
			"CREATE TABLE {$feedback} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			kb_id bigint(20) unsigned NOT NULL DEFAULT 0,
			vote tinyint(1) NOT NULL,
			message text NULL,
			visitor_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY visitor_post (visitor_hash, post_id),
			KEY created_at (created_at)
			) {$charset};"
		);

		$search = self::table( 'search' );

		// One row per published doc: normalized (lowercase, accents folded)
		// title, headings and body text. Matched with LIKE (infix: Hungarian
		// compounds such as "bankszamla" match "szamla").
		dbDelta(
			"CREATE TABLE {$search} (
			post_id bigint(20) unsigned NOT NULL,
			kb_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title_norm text NOT NULL,
			headings_norm text NOT NULL,
			content_norm longtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (post_id),
			KEY kb_id (kb_id)
			) {$charset};"
		);

		$views = self::table( 'views' );

		// Doc views per day (bots and repeated views of the same browser tab
		// session are not counted; no visitor data).
		dbDelta(
			"CREATE TABLE {$views} (
			post_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			kb_id bigint(20) unsigned NOT NULL DEFAULT 0,
			views int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (post_id, day),
			KEY day (day),
			KEY kb_day (kb_id, day)
			) {$charset};"
		);

		$log = self::table( 'search_log' );

		// Searches per day, KB and normalized query (no personal data).
		dbDelta(
			"CREATE TABLE {$log} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			kb_id bigint(20) unsigned NOT NULL DEFAULT 0,
			query_norm varchar(190) NOT NULL,
			searches int(10) unsigned NOT NULL DEFAULT 0,
			results int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY day_kb_query (day, kb_id, query_norm),
			KEY query_norm (query_norm)
			) {$charset};"
		);
	}
}
