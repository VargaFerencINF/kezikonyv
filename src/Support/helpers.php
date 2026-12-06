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
		|| is_singular( \Flexium\Docs\Content\PostTypes::POST_TYPE )
		|| is_post_type_archive( \Flexium\Docs\Content\PostTypes::POST_TYPE )
		|| is_tax( array( \Flexium\Docs\Content\Taxonomies::CATEGORY, \Flexium\Docs\Content\Taxonomies::TAG, \Flexium\Docs\Content\Taxonomies::KB ) );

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
 * Category icon: the icon-set icon as inline SVG (a size array gives the
 * width, default 24 px), else the image icon as an <img> tag ('' when the
 * category has no icon).
 *
 * @param int|WP_Term          $category doc_category term or id.
 * @param string|int[]         $size     Image size.
 * @param array<string, mixed> $attr     Extra attributes (class, alt, …).
 */
function fx_docs_get_category_icon( int|WP_Term $category, string|array $size = 'thumbnail', array $attr = array() ): string {
	$meta = fx_docs()->meta();
	$name = null !== $meta ? $meta->category_icon( $category instanceof WP_Term ? $category->term_id : $category ) : '';
	if ( '' !== $name ) {
		$px = is_array( $size ) ? (int) reset( $size ) : 24;
		return Flexium\Docs\Front\Icons::svg( $name, $px > 0 ? $px : 24 );
	}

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

/**
 * Prints the icon of a category tree node: the icon-set icon as inline SVG,
 * else the image icon or the default icon as <img> (View::category_icon()).
 *
 * @param array<string, mixed> $node      Tree node.
 * @param int                  $size      Width/height in px.
 * @param string               $css_class Class of the <svg> / <img>.
 * @param bool                 $svg       Default icon (no icon set) as inline SVG in the brand colour.
 */
function fx_docs_category_icon( array $node, int $size = 24, string $css_class = '', bool $svg = false ): void {
	$allowed        = Flexium\Docs\Front\Icons::allowed_html();
	$allowed['img'] = array(
		'class'   => true,
		'src'     => true,
		'alt'     => true,
		'width'   => true,
		'height'  => true,
		'loading' => true,
	);

	echo wp_kses( fx_docs_view()->category_icon( $node, $size, $css_class, $svg ), $allowed, array( 'http', 'https', 'data' ) );
}

/*
 * ----------------------------------------------------------------------
 * Search (Phase 7)
 * ----------------------------------------------------------------------
 */

/**
 * URL of the search results page: the KB home (that KB) or the docs root
 * (every KB) with `?fx_docs_s=`.
 *
 * @param string       $query Query ('' = the page with an empty form).
 * @param WP_Term|null $kb    KB scope.
 */
function fx_docs_search_url( string $query = '', ?WP_Term $kb = null ): string {
	$base = $kb instanceof WP_Term ? get_term_link( $kb ) : get_post_type_archive_link( \Flexium\Docs\Content\PostTypes::POST_TYPE );
	$base = is_string( $base ) ? $base : home_url( '/' );

	return add_query_arg( Flexium\Docs\Search\Frontend::QUERY_VAR, rawurlencode( $query ), $base );
}

/**
 * Searches the docs (see Flexium\Docs\Search\Engine::search()).
 *
 * @param string                  $query Query.
 * @param int|string|WP_Term|null $kb    KB (id, slug or term); null = every KB.
 * @param int                     $limit Max results.
 * @return array{query: string, normalized: string, terms: string[], kb: ?WP_Term, total: int, results: array<int, array<string, mixed>>}
 */
function fx_docs_search( string $query, int|string|WP_Term|null $kb = null, int $limit = 10 ): array {
	$engine = fx_docs()->search();
	if ( null !== $kb && ! $kb instanceof WP_Term ) {
		$kb = is_int( $kb ) ? get_term( $kb, \Flexium\Docs\Content\Taxonomies::KB ) : get_term_by( 'slug', (string) $kb, \Flexium\Docs\Content\Taxonomies::KB );
		$kb = $kb instanceof WP_Term ? $kb : null;
	}

	return null !== $engine ? $engine->search( $query, $kb, $limit ) : array(
		'query'      => $query,
		'normalized' => '',
		'terms'      => array(),
		'kb'         => null,
		'total'      => 0,
		'results'    => array(),
	);
}

/**
 * Counts a finished search in the search log (anonymous, per day).
 *
 * @param array<string, mixed> $result Result of fx_docs_search().
 */
function fx_docs_log_search( array $result ): bool {
	$log = fx_docs()->search_log();
	$kb  = $result['kb'] ?? null;

	return null !== $log && $log->record( (string) ( $result['normalized'] ?? '' ), $kb instanceof WP_Term ? (int) $kb->term_id : 0, (int) ( $result['total'] ?? 0 ) );
}
