<?php
/**
 * Flexium Docs - Phase 1 server-side discovery (READ-ONLY).
 *
 * Run with: wp eval-file server-discovery.php <out-dir>
 * Writes into <out-dir>:
 *   registered.json        docs CPT + taxonomies exactly as registered (rewrite args, caps, REST)
 *   betterdocs_settings.json  option betterdocs_settings, secrets redacted
 *   seo_options.json       Yoast titles/robots settings for docs objects (if Yoast is active)
 *   polylang.json          Polylang post type / taxonomy translation settings (if active)
 *   url-inventory-server.csv  get_permalink / get_term_link for every public doc, category, tag, KB
 *
 * Nothing is written to the database. No options, posts or terms are changed.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$out = isset( $args[0] ) ? rtrim( $args[0], '/' ) : '.';
if ( ! is_dir( $out ) ) {
	WP_CLI::error( "Output dir not found: $out" );
}

$put = static function ( $file, $data ) use ( $out ) {
	file_put_contents( "$out/$file", wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	WP_CLI::log( "wrote $file" );
};

// Redact anything that looks like a secret before it leaves the server.
$redact = static function ( $value ) use ( &$redact ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	foreach ( $value as $k => $v ) {
		if ( is_string( $k ) && preg_match( '/key|token|secret|licen[cs]e|password|pass|api|auth|otp/i', $k ) && is_scalar( $v ) && '' !== (string) $v ) {
			$value[ $k ] = '***REDACTED***';
		} else {
			$value[ $k ] = $redact( $v );
		}
	}
	return $value;
};

// 1. Registered objects.
$registered = array( 'post_types' => array(), 'taxonomies' => array() );
foreach ( array( 'docs', 'betterdocs_faq' ) as $pt ) {
	$obj = get_post_type_object( $pt );
	if ( $obj ) {
		$registered['post_types'][ $pt ] = array(
			'rewrite'         => $obj->rewrite,
			'has_archive'     => $obj->has_archive,
			'query_var'       => $obj->query_var,
			'public'          => $obj->public,
			'hierarchical'    => $obj->hierarchical,
			'capability_type' => $obj->capability_type,
			'map_meta_cap'    => $obj->map_meta_cap,
			'cap'             => (array) $obj->cap,
			'show_in_rest'    => $obj->show_in_rest,
			'rest_base'       => $obj->rest_base,
			'supports'        => get_all_post_type_supports( $pt ),
			'taxonomies'      => get_object_taxonomies( $pt ),
			'labels'          => (array) $obj->labels,
		);
	}
}
foreach ( array( 'doc_category', 'doc_tag', 'knowledge_base' ) as $tax ) {
	$obj = get_taxonomy( $tax );
	if ( $obj ) {
		$registered['taxonomies'][ $tax ] = array(
			'rewrite'      => $obj->rewrite,
			'query_var'    => $obj->query_var,
			'public'       => $obj->public,
			'hierarchical' => $obj->hierarchical,
			'object_type'  => $obj->object_type,
			'cap'          => (array) $obj->cap,
			'show_in_rest' => $obj->show_in_rest,
			'rest_base'    => $obj->rest_base,
			'labels'       => (array) $obj->labels,
		);
	}
}
global $wp_rewrite;
$registered['permalink_structure'] = get_option( 'permalink_structure' );
$registered['extra_permastructs']  = array_intersect_key(
	$wp_rewrite->extra_permastructs,
	array_flip( array( 'docs', 'doc_category', 'doc_tag', 'knowledge_base' ) )
);
$registered['versions'] = array(
	'wp'                  => get_bloginfo( 'version' ),
	'php'                 => PHP_VERSION,
	'betterdocs'          => defined( 'BETTERDOCS_VERSION' ) ? BETTERDOCS_VERSION : null,
	'betterdocs_pro'      => defined( 'BETTERDOCS_PRO_VERSION' ) ? BETTERDOCS_PRO_VERSION : null,
	'ext_object_cache'    => wp_using_ext_object_cache(),
	'object_cache_dropin' => file_exists( WP_CONTENT_DIR . '/object-cache.php' ),
	'advanced_cache'      => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
);
$put( 'registered.json', $registered );

// 2. BetterDocs settings (redacted).
$put( 'betterdocs_settings.json', $redact( get_option( 'betterdocs_settings' ) ) );

// 3. SEO plugin settings relevant to docs.
$wpseo_titles = get_option( 'wpseo_titles' );
if ( is_array( $wpseo_titles ) ) {
	$subset = array();
	foreach ( $wpseo_titles as $k => $v ) {
		if ( preg_match( '/docs|doc_category|doc_tag|knowledge_base|separator|breadcrumbs/', $k ) ) {
			$subset[ $k ] = $v;
		}
	}
	$put( 'seo_options.json', array( 'plugin' => 'yoast', 'wpseo_titles' => $subset ) );
}

// 4. Polylang: are docs / doc taxonomies translatable?
$pll = get_option( 'polylang' );
if ( is_array( $pll ) ) {
	$put( 'polylang.json', $redact( array_intersect_key( $pll, array_flip( array( 'default_lang', 'force_lang', 'hide_default', 'rewrite', 'post_types', 'taxonomies', 'media_support', 'browser', 'redirect_lang' ) ) ) ) );
}

// 5. URL inventory as BetterDocs generates it (no cookie => no last_knowledge_base override).
$fh = fopen( "$out/url-inventory-server.csv", 'w' );
fputcsv( $fh, array( 'type', 'id', 'slug', 'status', 'kb', 'url' ) );
fputcsv( $fh, array( 'docs_root', '', '', 'publish', '', get_post_type_archive_link( 'docs' ) ) );
foreach ( array( 'knowledge_base', 'doc_category', 'doc_tag' ) as $tax ) {
	$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) ) {
		continue;
	}
	foreach ( $terms as $t ) {
		$kb = 'doc_category' === $tax ? implode( ',', array_filter( (array) get_term_meta( $t->term_id, 'doc_category_knowledge_base', true ) ) ) : '';
		fputcsv( $fh, array( $tax, $t->term_id, $t->slug, 'publish', $kb, get_term_link( $t ) ) );
	}
}
$ids = get_posts( array( 'post_type' => 'docs', 'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ), 'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => false ) );
foreach ( $ids as $id ) {
	$kb = wp_get_object_terms( $id, 'knowledge_base', array( 'fields' => 'slugs' ) );
	fputcsv( $fh, array( 'doc', $id, get_post_field( 'post_name', $id ), get_post_status( $id ), is_wp_error( $kb ) ? '' : implode( ',', $kb ), get_permalink( $id ) ) );
}
fclose( $fh );
WP_CLI::log( 'wrote url-inventory-server.csv (' . count( $ids ) . ' docs)' );
WP_CLI::success( 'done' );
