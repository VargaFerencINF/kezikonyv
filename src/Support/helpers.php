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
 * category, tag or single doc). Front-end assets load only there.
 *
 * Always false in standby. Use after the main query ran (template_redirect
 * or later).
 */
function fx_docs_is_docs_context(): bool {
	if ( fx_docs_is_standby() ) {
		return false;
	}

	$router     = fx_docs()->router();
	$resolution = null !== $router ? $router->current() : null;
	$is_docs    = ( null !== $resolution && $resolution->is_page() && ! is_404() )
		|| is_singular( 'docs' )
		|| is_post_type_archive( 'docs' )
		|| is_tax( array( 'doc_category', 'doc_tag', 'knowledge_base' ) );

	/**
	 * Filters whether the current request is a docs page.
	 *
	 * @param bool $is_docs_context Detected value.
	 */
	return (bool) apply_filters( 'fx_docs_is_docs_context', $is_docs );
}

/*
 * ----------------------------------------------------------------------
 * Data model (Phase 3). All return null / empty values in standby.
 * ----------------------------------------------------------------------
 */

/**
 * Knowledge bases, ordered (order meta, then name).
 *
 * @return WP_Term[]
 */
function fx_docs_get_knowledge_bases(): array {
	$relations = fx_docs()->relations();

	return null !== $relations ? $relations->knowledge_bases() : array();
}

/**
 * Knowledge base of a category.
 *
 * @param int|WP_Term $category doc_category term or id.
 * @param bool        $inherit  Use the parent's KB when the category has none.
 *                              False matches the URL logic (no KB → non-knowledgebase).
 */
function fx_docs_get_kb_for_category( int|WP_Term $category, bool $inherit = false ): ?WP_Term {
	$relations = fx_docs()->relations();

	return null !== $relations ? $relations->category_kb( $category, $inherit ) : null;
}

/**
 * Knowledge base of a doc: own KB term, else the KB of its URL category.
 *
 * @param int|WP_Post $doc Doc post or id.
 */
function fx_docs_get_doc_kb( int|WP_Post $doc ): ?WP_Term {
	$relations = fx_docs()->relations();

	return null !== $relations ? $relations->doc_kb( $doc ) : null;
}

/**
 * Category whose chain builds the doc URL (frozen, else first by name).
 *
 * @param int|WP_Post $doc Doc post or id.
 */
function fx_docs_get_doc_url_category( int|WP_Post $doc ): ?WP_Term {
	$relations = fx_docs()->relations();

	return null !== $relations ? $relations->doc_url_category( $doc ) : null;
}

/**
 * Attachment id of a category icon, 0 when none.
 *
 * @param int|WP_Term $category doc_category term or id.
 */
function fx_docs_get_category_icon_id( int|WP_Term $category ): int {
	$meta = fx_docs()->meta();

	return null !== $meta ? $meta->category_icon_id( $category instanceof WP_Term ? $category->term_id : $category ) : 0;
}

/**
 * Category icon as an <img> tag ('' when the category has no icon).
 *
 * @param int|WP_Term          $category doc_category term or id.
 * @param string|int[]         $size     Image size.
 * @param array<string, mixed> $attr     Extra attributes (class, alt, …).
 */
function fx_docs_get_category_icon( int|WP_Term $category, string|array $size = 'thumbnail', array $attr = array() ): string {
	$icon_id = fx_docs_get_category_icon_id( $category );
	if ( 0 === $icon_id ) {
		return '';
	}

	$attr = array_merge(
		array(
			'alt'     => '',
			'loading' => 'lazy',
		),
		$attr
	);

	return (string) wp_get_attachment_image( $icon_id, $size, false, $attr );
}

/**
 * Category tree of one knowledge base (cached). Node shape: see
 * Flexium\Docs\Content\CategoryTree.
 *
 * @param int|string|WP_Term $kb KB term, id or slug.
 * @return array<int, array<string, mixed>>
 */
function fx_docs_get_kb_tree( int|string|WP_Term $kb ): array {
	$tree = fx_docs()->tree();

	return null !== $tree ? $tree->kb_tree( $kb ) : array();
}

/**
 * One category node (with children, docs and counts) from the cached tree.
 *
 * @param int $category_id doc_category term id.
 * @return array<string, mixed>|null
 */
function fx_docs_get_category_node( int $category_id ): ?array {
	$tree = fx_docs()->tree();

	return null !== $tree ? $tree->node( $category_id ) : null;
}

/*
 * ----------------------------------------------------------------------
 * Templates (Phase 5)
 * ----------------------------------------------------------------------
 */

/**
 * View data builder of the templates (null in standby).
 */
function fx_docs_view(): ?Flexium\Docs\Front\View {
	return fx_docs()->view();
}

/**
 * Loads a template part (theme override first): parts/{$name}.php.
 * The part receives $args.
 *
 * @param string               $name Part name, e.g. 'breadcrumbs'.
 * @param array<string, mixed> $args Arguments for the part.
 */
function fx_docs_get_template_part( string $name, array $args = array() ): void {
	$file = Flexium\Docs\Templates\Loader::locate( 'parts/' . $name . '.php' );

	/**
	 * Filters the arguments of a template part.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param string               $name Part name.
	 */
	$args = (array) apply_filters( 'fx_docs_template_part_args', $args, $name );

	if ( '' !== $file ) {
		load_template( $file, false, $args );
	}
}

/**
 * Prints the theme header (classic or block theme).
 */
function fx_docs_header(): void {
	Flexium\Docs\Templates\Theme::header();
}

/**
 * Prints the theme footer (classic or block theme).
 */
function fx_docs_footer(): void {
	Flexium\Docs\Templates\Theme::footer();
}

/**
 * Prints an icon of the template icon set (decorative SVG).
 *
 * @param string $name Icon name (Flexium\Docs\Front\Icons::names()).
 * @param int    $size Size in px.
 */
function fx_docs_icon( string $name, int $size = 20 ): void {
	echo wp_kses( Flexium\Docs\Front\Icons::svg( $name, $size ), Flexium\Docs\Front\Icons::allowed_html() );
}
