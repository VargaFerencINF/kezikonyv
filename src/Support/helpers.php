<?php
/**
 * Public helper functions (global namespace, `fx_docs_` prefix).
 *
 * These are the stable API for themes and other plugins. Documented in
 * docs/HOOKS.md.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

use Flexium\Docs\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin instance.
 */
function fx_docs(): Plugin {
	return Plugin::instance();
}

/**
 * Whether Flexium Docs is in standby (BetterDocs active or forced).
 */
function fx_docs_is_standby(): bool {
	return fx_docs()->is_standby();
}

/**
 * All global settings, merged over defaults.
 *
 * @return array<string, mixed>
 */
function fx_docs_get_settings(): array {
	return fx_docs()->settings()->all();
}

/**
 * One global setting.
 *
 * @param string $key      Setting key, e.g. 'docs_base'.
 * @param mixed  $fallback Returned when the key is unknown.
 * @return mixed
 */
function fx_docs_get_setting( string $key, mixed $fallback = null ): mixed {
	return fx_docs()->settings()->get( $key, $fallback );
}

/**
 * Settings of one knowledge base, merged over defaults.
 *
 * @param int|string|WP_Term $kb KB term id, slug or object.
 * @return array<string, mixed>
 */
function fx_docs_get_kb_settings( int|string|WP_Term $kb ): array {
	return fx_docs()->kb_settings()->get( $kb );
}

/**
 * Whether the current request renders a Flexium Docs page (root, KB home,
 * category, tag, single doc, docs search). Front-end assets load only there.
 *
 * Always false in standby. Until the routing layer exists (Phase 4/5) it is
 * false unless a filter says otherwise.
 */
function fx_docs_is_docs_context(): bool {
	if ( fx_docs_is_standby() ) {
		return false;
	}

	/**
	 * Filters whether the current request is a docs page.
	 *
	 * @param bool $is_docs_context Detected value.
	 */
	return (bool) apply_filters( 'fx_docs_is_docs_context', false );
}
