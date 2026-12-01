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
	}
}
