<?php
/**
 * Uninstall: removes Flexium Docs' own data only.
 *
 * Deleted: options and transients named fx_docs_*, user meta _fx_docs_*,
 * cache meta of the docs (health findings, view counters), the demo objects
 * and the plugin's own tables {prefix}fx_docs_* (statistics, search index).
 *
 * Never deleted: the content (`fx_doc` posts, `fx_doc_category` /
 * `fx_doc_tag` / `fx_knowledge_base` terms) and the meta that holds its
 * structure (KB of categories, order, icons, home page tabs, URL category,
 * import markers), so deleting and uploading the plugin again keeps the
 * docs exactly as they were. BetterDocs data is never touched.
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

	// Demo objects (created by `wp fx-docs demo seed`, marked _fx_docs_demo)
	// are our own data: remove them before the marker meta is deleted below,
	// otherwise they would stay behind as unmarked "real" content.
	fx_docs_uninstall_demo();

	// Uploads of an unfinished Docs → Import (uploads/fx-docs-import/{token}/).
	$fx_docs_uploads = wp_get_upload_dir();
	$fx_docs_dir     = trailingslashit( $fx_docs_uploads['basedir'] ) . 'fx-docs-import';
	if ( is_dir( $fx_docs_dir ) ) {
		// No GLOB_BRACE: it is missing on some PHP builds (musl / Alpine).
		$fx_docs_files = array_merge( (array) glob( $fx_docs_dir . '/*/*' ), (array) glob( $fx_docs_dir . '/*/.[!.]*' ), (array) glob( $fx_docs_dir . '/[!.]*' ), (array) glob( $fx_docs_dir . '/.[!.]*' ) );
		foreach ( $fx_docs_files as $fx_docs_file ) {
			if ( is_file( $fx_docs_file ) ) {
				wp_delete_file( $fx_docs_file );
			}
		}
		foreach ( (array) glob( $fx_docs_dir . '/*', GLOB_ONLYDIR ) as $fx_docs_sub ) {
			rmdir( $fx_docs_sub ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
		}
		rmdir( $fx_docs_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
	}

	// Stored PDF exports (uploads/fx-docs-pdf/, with the mPDF temp folder).
	$fx_docs_pdf_dir = trailingslashit( $fx_docs_uploads['basedir'] ) . 'fx-docs-pdf';
	if ( is_dir( $fx_docs_pdf_dir ) ) {
		$fx_docs_items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fx_docs_pdf_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $fx_docs_items as $fx_docs_item ) {
			if ( $fx_docs_item->isDir() ) {
				rmdir( $fx_docs_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
			} else {
				wp_delete_file( $fx_docs_item->getPathname() );
			}
		}
		rmdir( $fx_docs_pdf_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
	}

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
	delete_site_transient( 'fx_docs_update_release' );

	// Meta keys with our prefix, through the meta API so caches are cleared.
	// The docs, categories and knowledge bases themselves stay (they are the
	// editors' content), so the meta that holds their structure stays with
	// them: the KB of a category, order, icons, tabs of the home page, frozen
	// URL category, import markers. Otherwise a reinstall (delete + upload)
	// would bring the content back with a broken structure. Only caches and
	// per-user data go.
	$fx_docs_cache_keys = array( '_fx_docs_health', '_fx_docs_health_time', '_fx_docs_views' );
	foreach ( $fx_docs_cache_keys as $key ) {
		delete_metadata( 'post', 0, $key, '', true );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off uninstall lookup of our own meta keys.
	$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_fx_docs_' ) . '%' ) );
	foreach ( $keys as $key ) {
		delete_metadata( 'user', 0, $key, '', true );
	}

	// Own tables (created by later phases; IF EXISTS keeps this safe now).
	foreach ( array( 'fx_docs_feedback', 'fx_docs_search', 'fx_docs_search_log', 'fx_docs_views' ) as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- dropping our own tables on uninstall.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
	}
}

/**
 * Deletes the demo docs, attachments and terms (only objects with the
 * _fx_docs_demo marker; real content is never touched).
 *
 * @return void
 */
function fx_docs_uninstall_demo() {
	$fx_docs_post_ids = get_posts(
		array(
			'post_type'        => array( 'fx_doc', 'attachment' ),
			'post_status'      => 'any',
			'numberposts'      => -1,
			'fields'           => 'ids',
			'meta_key'         => '_fx_docs_demo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off uninstall.
			'suppress_filters' => true,
		)
	);
	foreach ( $fx_docs_post_ids as $fx_docs_post_id ) {
		if ( 'attachment' === get_post_type( $fx_docs_post_id ) ) {
			wp_delete_attachment( $fx_docs_post_id, true );
		} else {
			wp_delete_post( $fx_docs_post_id, true );
		}
	}

	// The plugin is not loaded during uninstall: register the taxonomies
	// minimally so the term API accepts them.
	foreach ( array( 'fx_doc_category', 'fx_knowledge_base', 'fx_doc_tag' ) as $fx_docs_taxonomy ) {
		if ( ! taxonomy_exists( $fx_docs_taxonomy ) ) {
			register_taxonomy(
				$fx_docs_taxonomy,
				'fx_doc',
				array(
					'hierarchical' => true,
					'public'       => false,
					'rewrite'      => false,
				)
			);
		}

		$fx_docs_terms = get_terms(
			array(
				'taxonomy'   => $fx_docs_taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => '_fx_docs_demo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off uninstall.
				'orderby'    => 'term_id',
				'order'      => 'DESC',
			)
		);
		if ( is_array( $fx_docs_terms ) ) {
			foreach ( $fx_docs_terms as $fx_docs_term_id ) {
				wp_delete_term( (int) $fx_docs_term_id, $fx_docs_taxonomy );
			}
		}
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
