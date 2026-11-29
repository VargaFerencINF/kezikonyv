<?php
/**
 * Uninstall: removes Flexium Docs' own data only.
 *
 * Deleted: options and transients named fx_docs_*, post/term/user meta keys
 * _fx_docs_*, and the plugin's own tables {prefix}fx_docs_*.
 *
 * Never deleted: `docs` posts, `doc_category` / `doc_tag` / `knowledge_base`
 * terms and any BetterDocs key (betterdocs_*, doc_category_*, _docs_order, ...).
 * Those objects are shared with BetterDocs and must survive a rollback.
 *
 * Keep everything by defining FX_DOCS_KEEP_DATA_ON_UNINSTALL as true.
 *
 * @package Flexium\Docs
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( defined( 'FX_DOCS_KEEP_DATA_ON_UNINSTALL' ) && FX_DOCS_KEEP_DATA_ON_UNINSTALL ) {
	return;
}

/**
 * Removes the plugin data of the current site.
 *
 * @return void
 */
function fx_docs_uninstall_site() {
	global $wpdb;

	// Options and transients with our prefix.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off uninstall lookup of our own option names.
	$options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'fx_docs_' ) . '%',
			$wpdb->esc_like( '_transient_fx_docs_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_fx_docs_' ) . '%'
		)
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Meta keys with our prefix, through the meta API so caches are cleared.
	$meta_tables = array(
		'post' => $wpdb->postmeta,
		'term' => $wpdb->termmeta,
		'user' => $wpdb->usermeta,
	);
	foreach ( $meta_tables as $meta_type => $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name, our own meta keys.
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$table} WHERE meta_key LIKE %s", $wpdb->esc_like( '_fx_docs_' ) . '%' ) );
		foreach ( $keys as $key ) {
			delete_metadata( $meta_type, 0, $key, '', true );
		}
	}

	// Own tables (created by later phases; IF EXISTS keeps this safe now).
	foreach ( array( 'fx_docs_feedback', 'fx_docs_search', 'fx_docs_search_log', 'fx_docs_views' ) as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- dropping our own tables on uninstall.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
	}
}

if ( is_multisite() ) {
	$fx_docs_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $fx_docs_site_ids as $fx_docs_site_id ) {
		switch_to_blog( $fx_docs_site_id );
		fx_docs_uninstall_site();
		restore_current_blog();
	}
} else {
	fx_docs_uninstall_site();
}
