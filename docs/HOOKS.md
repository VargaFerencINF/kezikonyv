# Hooks and public API

Every action, filter, helper function and constant of Flexium Docs, with an example. Keep this file complete: a hook that is not documented here does not exist for theme developers.

Conventions: hooks are prefixed `fx_docs_`; helpers are global functions prefixed `fx_docs_`; constants `FX_DOCS_`.

## Constants

| Constant | Where to set | Effect |
|---|---|---|
| `FX_DOCS_FORCE_STANDBY` | `wp-config.php` | `true` keeps the plugin in standby (registers nothing) even without BetterDocs. |
| `FX_DOCS_KEEP_DATA_ON_UNINSTALL` | `wp-config.php` | `true` makes uninstall keep all Flexium Docs data. |
| `FX_DOCS_VERSION`, `FX_DOCS_FILE`, `FX_DOCS_DIR`, `FX_DOCS_URL`, `FX_DOCS_MIN_PHP`, `FX_DOCS_MIN_WP` | defined by the plugin | read-only |

```php
// wp-config.php: keep Flexium Docs passive on a staging copy.
define( 'FX_DOCS_FORCE_STANDBY', true );
```

## Helper functions

| Function | Returns |
|---|---|
| `fx_docs()` | the `Flexium\Docs\Plugin` instance |
| `fx_docs_is_standby()` | `bool`: standby mode |
| `fx_docs_get_settings()` | `array`: global settings merged over defaults |
| `fx_docs_get_setting( $key, $fallback = null )` | one global setting |
| `fx_docs_get_kb_settings( $kb )` | `array`: settings of one KB (term id, slug or `WP_Term`) |
| `fx_docs_is_docs_context()` | `bool`: current request is a docs page: root, KB home, category, tag or doc (false in standby and on 404s; use from `template_redirect` on) |
| `fx_docs_get_knowledge_bases()` | `WP_Term[]`: KBs ordered by order meta, then name |
| `fx_docs_get_kb_for_category( $category, $inherit = false )` | `?WP_Term`: KB of a category. `false` = explicit only (URL logic); `true` = walk up the parents (display) |
| `fx_docs_get_doc_kb( $doc )` | `?WP_Term`: the doc's own KB term, else the KB of its URL category |
| `fx_docs_get_doc_url_category( $doc )` | `?WP_Term`: category whose chain builds the doc URL (frozen `_fx_docs_url_category`, else first by name, ties by term id) |
| `fx_docs_get_category_icon_id( $category )` | `int`: icon attachment id, 0 when none |
| `fx_docs_get_category_icon( $category, $size = 'thumbnail', $attr = [] )` | `string`: the icon-set icon as inline SVG (width from a size array, default 24 px), else the `<img>` of the image icon, `''` when none |
| `fx_docs_category_icon( $node, $size = 24, $css_class = '', $svg = false )` | prints the icon of a tree node: icon-set icon as inline SVG (brand colour via `currentColor`), else the image icon or the default icon as `<img>`; `$svg = true`: the default icon as SVG too (`View::category_icon()` returns the markup) |
| `fx_docs_get_kb_tree( $kb )` | `array`: cached category tree of a KB (node shape below) |
| `fx_docs_get_category_node( $category_id )` | `?array`: one node with children, docs and counts |

| `fx_docs_view()` | `?Flexium\Docs\Front\View`: template data builders |
| `fx_docs_get_template_part( $name, $args = [] )` | loads `parts/{$name}.php` (theme override first) with `$args` |
| `fx_docs_header()` / `fx_docs_footer()` | theme header / footer (classic or block theme) |
| `fx_docs_icon( $name, $size = 20 )` | prints a design icon (`Front\Icons::names()`) or an icon of the bundled icon set (`lucide:truck`, `Front\IconLibrary`) |
| `fx_docs_search( $query, $kb = null, $limit = 10 )` | `array{query, normalized, terms, kb, total, results}`: ranked search (KB id / slug / term, null = every KB); results have `id, title, title_html, url, kb, path, snippet` (HTML with `<mark>`) |
| `fx_docs_search_url( $query = '', $kb = null )` | results page URL: `/dokumentacio/{kb}/?fx_docs_s=` or `/dokumentacio/?fx_docs_s=` |
| `fx_docs_log_search( $result )` | counts a finished search (result of `fx_docs_search()`) in the anonymous search log |

The data model and template helpers return `null` / empty values in standby.

```php
// {theme}/flexium-docs/parts/doc-list.php can call the same helpers:
fx_docs_get_template_part( 'breadcrumbs', array( 'items' => fx_docs_view()->breadcrumbs() ) );
fx_docs_icon( 'folder', 20 );
fx_docs_icon( 'lucide:warehouse', 20 );                                   // icon set of the website (D4)
fx_docs_category_icon( fx_docs_get_category_node( 346 ), 24, 'my-icon', true ); // category icon, SVG or <img>
```

```php
$base = fx_docs_get_setting( 'docs_base' );                 // 'dokumentacio'
$kb   = fx_docs_get_kb_settings( 'kezikonyv' );
if ( $kb['components']['toc'] ) { /* ... */ }

foreach ( fx_docs_get_kb_tree( 'kezikonyv' ) as $node ) {
	printf( '%s (%d)', esc_html( $node['name'] ), $node['total'] );
	echo fx_docs_get_category_icon( $node['id'], 'thumbnail', array( 'class' => 'fx-docs__card-icon' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
}
```

### Tree node shape

```php
array(
	'id'       => 346,                          // fx_doc_category term id
	'slug'     => 'panel',
	'name'     => 'Panel általános működése',
	'parent'   => 0,
	'depth'    => 0,
	'kb'       => 375,                          // explicit KB term id, 0 = none
	'order'    => 30,
	'icon_id'  => 0,
	'count'    => 6,                            // published docs directly in the category
	'total'    => 7,                            // unique published docs in the subtree
	'docs'     => array( 22339, 22337 ),        // published doc ids in display order
	'children' => array( /* nodes */ ),
)
```

## Actions

### `fx_docs_loaded`
After all services are registered in **active** mode.
- `Plugin $plugin`

```php
add_action( 'fx_docs_loaded', function ( $plugin ) {
	// Safe place to use fx_docs()->service( '...' ).
} );
```

### `fx_docs_standby`
When the plugin boots in **standby** mode.
- `string $reason` `'forced'` (`FX_DOCS_FORCE_STANDBY`) or a custom value from `fx_docs_standby_reason`. Since 1.1.0 an active BetterDocs is no reason for standby (parallel mode instead).

```php
add_action( 'fx_docs_standby', function ( $reason ) {
	error_log( "Flexium Docs standby: $reason" );
} );
```

### `fx_docs_upgraded`
After the stored plugin version changed (first install included).
- `string $from` previous version (`''` on first install)
- `string $to` current version

```php
add_action( 'fx_docs_upgraded', function ( $from, $to ) {
	// One-off migrations of theme data.
}, 10, 2 );
```

### Template actions
Structural points of the templates. Each receives the queried object where it makes sense.

| Action | Where | Args |
|---|---|---|
| `fx_docs_before_root` / `fx_docs_after_root` | docs root | — |
| `fx_docs_before_kb_home` / `fx_docs_after_kb_home` | KB home | `WP_Term $kb` |
| `fx_docs_before_category_content` / `fx_docs_after_category_content` | category main column | `WP_Term $category` |
| `fx_docs_before_single_content` | above the doc article | `WP_Post $doc` |
| `fx_docs_after_single_content` | below the footer row and prev/next (feedback, related: phase 6) | `WP_Post $doc` |
| `fx_docs_single_rail` | right rail of the doc page; Phase 6 hooks the TOC (10) and related docs (20) | `WP_Post $doc` |
| `fx_docs_header_after_meta` | doc header, after the "Updated on" line; Phase 6 hooks reading time + print button (10) | `array $args` of the header part |
| `fx_docs_header_before_title` | header, after the breadcrumbs | `array $args` of the header part |
| `fx_docs_enqueue_assets` | after the docs CSS/JS are enqueued | `string $page` root/kb/category/tag/single |

```php
add_action( 'fx_docs_single_rail', function ( $doc ) {
	echo '<div class="my-rail-box">…</div>';
} );
add_action( 'fx_docs_enqueue_assets', function ( $page ) {
	wp_enqueue_style( 'my-docs-tweaks', get_stylesheet_directory_uri() . '/docs.css', array( 'fx-docs' ) );
} );
```

### `fx_docs_feedback_vote`, `fx_docs_feedback_message`, `fx_docs_help_request_sent`
After a "Was this helpful?" vote is stored (`int $id, WP_Post $doc, bool $helpful`), after its optional message is stored (`int $id, string $message`), and after the help form e-mail was sent (`WP_Post $doc, array $mail`).

```php
add_action( 'fx_docs_feedback_vote', function ( $id, $doc, $helpful ) {
	if ( ! $helpful ) {
		error_log( 'Negative feedback on ' . get_permalink( $doc ) );
	}
}, 10, 3 );
```

The single doc components hang on the template actions (`Front\SingleComponents`); move or remove one with the usual `remove_action()`:

```php
add_action( 'fx_docs_loaded', function ( $plugin ) {
	$single = $plugin->service( 'single' );
	remove_action( 'fx_docs_single_rail', array( $single, 'render_related' ), 20 ); // no related docs box
	add_action( 'fx_docs_before_single_content', array( $single, 'render_helpful' ) ); // vote above the article
} );
```

### `fx_docs_search_reindexed`
After a full search index rebuild (`int $count`).

```php
add_action( 'fx_docs_search_reindexed', fn( $count ) => error_log( "Docs search: $count docs indexed" ) );
```

### `fx_docs_enqueue_embed_assets`
After the assets of an embedded component (shortcode outside the docs templates) were enqueued (`string $kind` = search / grid / list / popular / feedback).

```php
add_action( 'fx_docs_enqueue_embed_assets', function ( $kind ) {
	wp_enqueue_style( 'my-docs-embed', get_stylesheet_directory_uri() . '/docs-embed.css', array( 'fx-docs' ) );
} );
```

### `fx_docs_view_counted`, `fx_docs_order_saved`
After a doc view was counted (`int $post_id, int $kb_id`) and after the ordering screen saved (`array{kbs, categories, docs, groups} $saved` counts).

```php
add_action( 'fx_docs_order_saved', function () {
	wp_cache_flush_group( 'my-docs-menu' );
} );
```

### `fx_docs_tree_flushed`
After the cached category tree was invalidated (doc saved/deleted, terms or tree meta changed).

```php
add_action( 'fx_docs_tree_flushed', function () {
	delete_transient( 'my_theme_docs_menu' );
} );
```

### `fx_docs_demo_seeded`
After `wp fx-docs demo seed` created or updated the demo database.
- `array $ids` ids by type and slug: `attachments`, `knowledge_bases`, `categories`, `docs`

```php
add_action( 'fx_docs_demo_seeded', function ( $ids ) {
	update_term_meta( $ids['categories']['panel'], 'my_theme_color', '#1f5fa8' );
} );
```

### `fx_docs_demo_reset`
After the demo objects were removed.
- `array $counts` deleted objects by type

```php
add_action( 'fx_docs_demo_reset', function ( $counts ) {
	delete_option( 'my_theme_demo_extras' );
} );
```

### `fx_docs_deactivated`
When the plugin is deactivated.

```php
add_action( 'fx_docs_deactivated', function () {
	delete_transient( 'my_theme_docs_cache' );
} );
```

## Shortcodes

Usable on any page, post or widget; they render through the same template parts as the docs templates (theme overrides apply) inside `<div class="fx-docs fx-docs-embed fx-docs-embed--{kind}">`. Assets are enqueued in the head when the queried post contains the shortcode, otherwise while it renders. Boolean attributes accept `true / 1 / yes / on`.

| Shortcode | Attributes (default) | Part |
|---|---|---|
| `[fx_docs_search]` | `kb` (current KB on docs pages, else every KB), `placeholder` ("Keresés") | `search` (live search included) |
| `[fx_docs_category_grid]` | `kb` (current / default KB), `terms` (ids or slugs, in order; default: top-level categories), `columns` (3; a maximum: cards stay ≥ 220 px), `show_count` (true), `show_icon` (true), `nested` (true), `show_docs` (true), `limit` (KB setting `docs_per_card`), `title_tag` (h3), `orderby` (tree order; `name`, `slug`, `id`, `count`), `order` (asc) | `category-grid` → `category-card` |
| `[fx_docs_category_list]` | `kb`, `terms`, `show_count` (true), `nested` (true), `orderby`, `order` | `category-list` → `sidebar-tree` |
| `[fx_docs_popular]` | `kb` (current KB, else every KB), `limit` (5), `title` ("Népszerű dokumentumok") | `related` |
| `[fx_docs_feedback]` | `doc` (current doc), `vote` (true), `help` (true); empty on the doc's own page and when the KB component is off | `helpful`, `help-form` |

```text
[fx_docs_search kb="kezikonyv" placeholder="Keresés a kézikönyvben"]
[fx_docs_category_grid kb="kezikonyv" terms="penzugy,panel" columns="2" limit="5" nested="false"]
[fx_docs_popular kb="tudasbazis" limit="8"]
```

**BetterDocs aliases** (`Compat\BetterDocsShortcodes`, setting `betterdocs_shortcodes`, default on; skipped when the tag is taken by other code): `betterdocs_search_form` → search (`placeholder`), `betterdocs_category_grid` → grid (`terms`, `column`, `show_count`, `show_icon`, `nested_subcategory`, `posts_per_page` (-1 = all), `kb_slug` + `multiple_knowledge_base`, `title_tag`, `orderby`, `order`), `betterdocs_category_box` → grid without doc lists, `betterdocs_category_list` → list, `betterdocs_popular_articles` → popular (`post_per_page` / `posts_per_page`, `title`), `betterdocs_feedback_form` → help form only. Layout / styling attributes (`masonry`, `heading`, `disable_customizer_style`, …) are accepted and ignored; any other attribute is logged once per request when `WP_DEBUG` is on.

## Filters

### `fx_docs_services`
Services registered in active mode.
- `array<string, Service> $services` keyed by id
- `Plugin $plugin`

```php
add_filter( 'fx_docs_services', function ( $services ) {
	$services['my_extension'] = new My_Docs_Extension(); // implements Flexium\Docs\Contracts\Service
	return $services;
} );
```

### `fx_docs_standby_reason`
Overrides the standby decision. Return `''` for active mode, any other string for standby.
- `string $reason` `'forced'` or `''`
- `string[] $detected` detected components (`betterdocs`, `betterdocs-pro`)

```php
add_filter( 'fx_docs_standby_reason', fn( $reason ) => getenv( 'FX_DOCS_TEST' ) ? '' : $reason );
```

### `fx_docs_cutover_guide_url`
URL linked from the standby notice.
- `string $url` default `…/flexium-docs/docs/CUTOVER.md`

```php
add_filter( 'fx_docs_cutover_guide_url', fn() => 'https://intranet.example/fx-docs-cutover' );
```

### `fx_docs_post_type_args`
Arguments of the `fx_doc` post type (own name since 1.1.0, so it runs next to BetterDocs' `docs`; the capabilities `edit_docs` … are shared with BetterDocs).
- `array $args`

```php
add_filter( 'fx_docs_post_type_args', function ( $args ) {
	$args['menu_position'] = 5;
	return $args;
} );
```

### `fx_docs_taxonomy_args`
Arguments of one docs taxonomy.
- `array $args`
- `string $taxonomy` `fx_doc_category`, `fx_doc_tag` or `fx_knowledge_base` (`Content\Taxonomies::CATEGORY`, `TAG`, `KB`)

```php
add_filter( 'fx_docs_taxonomy_args', function ( $args, $taxonomy ) {
	if ( \Flexium\Docs\Content\Taxonomies::TAG === $taxonomy ) {
		$args['show_admin_column'] = false;
	}
	return $args;
}, 10, 2 );
```

### `fx_docs_default_capabilities`
Capabilities granted to roles on activation and upgrades (adds only, never removes).
- `array<string, string[]> $defaults` role => capabilities

```php
add_filter( 'fx_docs_default_capabilities', function ( $defaults ) {
	$defaults['shop_manager'] = array( 'edit_docs', 'edit_published_docs', 'publish_docs' );
	return $defaults;
} );
```

### `fx_docs_doc_url_category`
URL category of a doc when none is frozen in `_fx_docs_url_category`. Changing it changes the doc URL: keep URL parity in mind.
- `WP_Term $category` first category by name (ties by term id)
- `WP_Term[] $categories` all categories of the doc, in that order
- `int $doc_id`

```php
add_filter( 'fx_docs_doc_url_category', function ( $category, $categories, $doc_id ) {
	return $category; // e.g. prefer a category of the doc's own KB
}, 10, 3 );
```

### `fx_docs_category_forest`
The freshly built category forest, before it is cached.
- `array $forest` top-level nodes (all KBs and unassigned)

```php
add_filter( 'fx_docs_category_forest', function ( $forest ) {
	return array_values( array_filter( $forest, fn( $node ) => 'archiv' !== $node['slug'] ) );
} );
```

### `fx_docs_doc_url`
A doc's permalink (KB / category / doc structure).
- `string $url` absolute URL (`''` keeps core's link)
- `WP_Post $post`

```php
add_filter( 'fx_docs_doc_url', function ( $url, $post ) {
	return $url; // e.g. add a tracking parameter
}, 10, 2 );
```

### `fx_docs_term_url`
Link of a knowledge base, category or tag.
- `string $url` absolute URL (`''` keeps core's link)
- `WP_Term $term`
- `string $taxonomy` `fx_knowledge_base`, `fx_doc_category` or `fx_doc_tag`

```php
add_filter( 'fx_docs_term_url', function ( $url, $term, $taxonomy ) {
	return $url;
}, 10, 3 );
```

### `fx_docs_resolve`
How a path under the docs base is resolved (router). Return a `Flexium\Docs\Routing\Resolution`.
- `Resolution $resolution` type: root, kb, category, doc, tag, redirect or not_found
- `string[] $segments` path segments after the base

```php
use Flexium\Docs\Routing\Resolution;

add_filter( 'fx_docs_resolve', function ( $resolution, $segments ) {
	if ( array( 'regi-utmutato' ) === $segments ) {
		return new Resolution( Resolution::REDIRECT, array( 'error' => '404' ), home_url( '/dokumentacio/kezikonyv/' ) );
	}
	return $resolution;
}, 10, 2 );
```

### `fx_docs_redirect_status`
Status code of the router's canonical redirects.
- `int $status` default 301
- `Resolution $resolution`

```php
add_filter( 'fx_docs_redirect_status', fn() => 302 ); // while testing
```

### `fx_docs_landing_capability`
Capability of the landing page editor (Docs → Landing page) and its REST routes (Phase 14). Creating a category also needs the category taxonomy's `edit_terms` capability.
- `string $capability` default `manage_knowledge_base_terms` (editors and admins)

```php
add_filter( 'fx_docs_landing_capability', fn() => 'manage_options' ); // admins only
```

### `fx_docs_landing_saved`
Action after the landing page editor saved a KB home (tabs and header image).
- `WP_Term $kb`
- `array $values` `landing_groups`, `hero_image_id`

```php
add_action( 'fx_docs_landing_saved', function ( $kb ) {
	wp_cache_delete( 'my_menu_' . $kb->term_id );
} );
```

### `fx_docs_parallel_mode`
Whether the docs run in parallel (test) mode (Phase 13): under `parallel_base`, noindex, out of the sitemaps, no old-base or `?p=` redirects. Default: the `parallel_mode` setting, always true while BetterDocs is active.
- `bool $active`

```php
add_filter( 'fx_docs_parallel_mode', fn( $active ) => $active || 'staging' === wp_get_environment_type() );
```

### `fx_docs_base_changed`
Action after the docs base in use changed (parallel mode turned off, or the docs base setting changed) and the links in the docs content were moved to the new base.
- `string $old` previous base, e.g. `dokumentacio-teszt`
- `string $new` new base, e.g. `dokumentacio`
- `int[] $ids` docs whose content was updated

```php
add_action( 'fx_docs_base_changed', function ( $old, $new ) {
	error_log( "Docs moved from /$old/ to /$new/" );
}, 10, 2 );
```

### `fx_docs_doc_fixed`
Action after Docs → Check (or `wp fx-docs health --fix`) rewrote the redirecting links and relative image addresses of a doc. The content is updated without a save (the modification date stays), so `Compat\PageCache` purges the doc's page on it.
- `int $doc_id` doc id
- `int $count` links and image addresses rewritten

```php
add_action( 'fx_docs_doc_fixed', function ( $doc_id, $count ) {
	error_log( "Doc $doc_id: $count links fixed" );
}, 10, 2 );
```

### `fx_docs_index_changed`
Action after docs were kept out of search engines or let in again from the docs list (row action or bulk action of `Admin\IndexStatus`). `Compat\PageCache` purges the docs pages and sitemaps on it.
- `int[] $ids` changed docs
- `bool $exclude` true: kept out (Yoast noindex "1"); false: let in (Yoast "2")

```php
add_action( 'fx_docs_index_changed', function ( $ids, $exclude ) {
	error_log( count( $ids ) . ( $exclude ? ' docs kept out' : ' docs let in' ) );
}, 10, 2 );
```

### `fx_docs_legacy_bases`
Old docs bases whose addresses redirect (301) to the same address under the current base (Phase 12). A published page at the old address keeps it. Flush the rewrite rules after changing it.
- `string[] $bases` default `array( 'docs', {parallel_base} )`: the old `/docs/` base and, once parallel mode is off, the test base. Empty in parallel mode (the old addresses belong to BetterDocs).

```php
add_filter( 'fx_docs_legacy_bases', fn( $bases ) => array_merge( $bases, array( 'tudastar' ) ) );
```

### `fx_docs_template_path`
Path of a template or part (after the theme lookup).
- `string $path` absolute path (`''` = not found)
- `string $file` relative file, e.g. `single.php`, `parts/sidebar.php`

```php
add_filter( 'fx_docs_template_path', function ( $path, $file ) {
	return 'single.php' === $file ? __DIR__ . '/docs-single.php' : $path;
}, 10, 2 );
```

### `fx_docs_template_part_args`
Arguments of a template part.
- `array $args`
- `string $name` part name

```php
add_filter( 'fx_docs_template_part_args', function ( $args, $name ) {
	if ( 'category-card' === $name ) {
		$args['limit'] = 5;
	}
	return $args;
}, 10, 2 );
```

### `fx_docs_component_enabled`
Whether a component renders (default: the KB's `components` setting).
- `bool $enabled`
- `string $component` search, breadcrumbs, sidebar, toc, reading_time, last_updated, prev_next, print, feedback, related
- `WP_Term|null $kb`

```php
add_filter( 'fx_docs_component_enabled', fn( $on, $component ) => 'search' === $component ? false : $on, 10, 2 );
```

### `fx_docs_header_image`
Header image URL of a KB (hero photo, header folder photo).
- `string $url` (`''` = no image)
- `WP_Term|null $kb`

```php
add_filter( 'fx_docs_header_image', fn( $url ) => $url ?: get_stylesheet_directory_uri() . '/img/docs.webp' );
```

### `fx_docs_view_breadcrumbs`, `fx_docs_view_groups`, `fx_docs_view_adjacent`, `fx_docs_view_share_links`
Data of the templates (`Front\View`): breadcrumb items (`label`, `url`, `current`), landing groups (`id`, `label`, `icon`, `nodes`; args `$groups, WP_Term $kb, bool $landing`: on the KB home (`$landing` true) categories without a tab are left out while the KB has tabs; the sidebar gets them in a last group "Categories"), previous/next doc (`prev`, `next`; args `$result, WP_Post $doc`), share links (`label`, `icon`, `url`; args `$links, string $url`).

```php
add_filter( 'fx_docs_view_breadcrumbs', function ( $items ) {
	array_shift( $items ); // no "Kezdőlap"
	return $items;
} );
add_filter( 'fx_docs_view_share_links', '__return_empty_array' ); // no share links
```

### `fx_docs_is_video_doc`
Whether a doc gets the video icon in lists (default: contains a YouTube / Vimeo embed or `<video>`).
- `bool $video`
- `WP_Post $doc`

```php
add_filter( 'fx_docs_is_video_doc', fn( $video, $doc ) => $video || has_term( 'video', \Flexium\Docs\Content\Taxonomies::TAG, $doc ), 10, 2 );
```

### `fx_docs_icons`
The template icons (`name => [viewBox, stroke-width, inner SVG]`). Tab and category icons can also come from the bundled Lucide set of flexium.hu (`lucide:name`, D4): those are not filtered here; they are read from `lib/icons/lucide/*.php` (`Front\IconLibrary`, rebuilt with `tools/build-icons.py`). `IconLibrary::sanitize()` accepts both kinds.

```php
add_filter( 'fx_docs_icons', function ( $icons ) {
	$icons['star'] = array( '0 0 24 24', '2', '<path d="M12 2l3 7 7 .6-5.3 4.7L18 22l-6-3.6L6 22l1.3-7.7L2 9.6 9 9z"/>' );
	return $icons;
} );
```

### `fx_docs_toc_headings`
TOC entries of a doc (`array{id, text, level}[] $headings, int $post_id`), collected by `Front\Toc` while `the_content` runs on the main doc (ids added to `h{toc_levels}`, Hungarian-safe, deduplicated; existing ids kept).

```php
add_filter( 'fx_docs_toc_headings', function ( $headings ) {
	return array_filter( $headings, fn( $h ) => 'Gyakori kérdések' !== $h['text'] );
} );
```

### `fx_docs_reading_time`
Minutes (`int $minutes, int $words, WP_Post $doc`); default `ceil( words / reading_wpm )`, at least 1.

```php
add_filter( 'fx_docs_reading_time', fn( $minutes, $words ) => $words < 100 ? 1 : $minutes, 10, 2 );
```

### `fx_docs_related_doc_ids`, `fx_docs_related_title`
Related doc ids, best match first (`int[] $ids, WP_Post $doc`; cached ids: docs sharing the most tags in the same KB, then the URL category's docs), and the box title (`string $title, WP_Post $doc`; default "Kapcsolódó dokumentumok").

```php
add_filter( 'fx_docs_related_title', fn() => 'Népszerű dokumentumok' );
add_filter( 'fx_docs_related_doc_ids', function ( $ids, $doc ) {
	return array_merge( array( 123 ), array_diff( $ids, array( 123 ) ) ); // pin a doc
}, 10, 2 );
```

### `fx_docs_search_indexable`, `fx_docs_search_index_fields`
Whether a doc is indexed (`bool $searchable, WP_Post $post`; default: published, no password) and its texts before normalization (`array{title, headings, content} $fields, WP_Post $post`; headings include the tag names). Run `wp fx-docs reindex` after changing them.

```php
add_filter( 'fx_docs_search_index_fields', function ( $fields, $post ) {
	if ( 'bankszamlak' === $post->post_name ) {
		$fields['headings'] .= ' folyószámla számlaszám'; // synonyms
	}
	return $fields;
}, 10, 2 );
```

### `fx_docs_search_results`, `fx_docs_search_item`
Ranked doc ids of a search (`int[] $ids, string $normalized_query, ?WP_Term $kb`) and one result (`array $item, WP_Post $post, string[] $terms`; keys `id, title, title_html, url, kb, path, snippet`).

```php
add_filter( 'fx_docs_search_item', function ( $item, $post ) {
	$item['updated'] = get_the_modified_date( 'Y.m.d.', $post );
	return $item;
}, 10, 2 );
```

### `fx_docs_search_cache_ttl`, `fx_docs_search_log_enabled`, `fx_docs_search_script_config`
Search result cache lifetime in seconds (default 600; the cache key includes the index version, so edits show up at once; 0 = off); whether a finished search is logged (`bool $log, string $normalized, int $kb_id`); config of `assets/js/search.js` (`window.fxDocsSearch`: `rest`, `nonce`, `minChars`, `limit`, `i18n`).

```php
add_filter( 'fx_docs_search_log_enabled', fn( $log, $q ) => $log && ! preg_match( '/^\d+$/', $q ), 10, 2 ); // skip number-only queries
add_filter( 'fx_docs_search_script_config', function ( $config ) {
	$config['limit'] = 5;
	return $config;
} );
```

### `fx_docs_feedback_require_nonce`
Whether the public routes (vote, message, help form, search log) require the nonce (`bool $require, WP_REST_Request $request`). Default true. Since 1.7.0 the page HTML carries no nonce (page caches such as W3 Total Cache may keep a page for days): the scripts fetch one from `GET /flexium-docs/v1/token` (never cached, `no-store`, `DONOTCACHEPAGE`) on first use and once more after a `fx_docs_bad_nonce` answer, so there is no need to turn the check off for cached pages.

```php
add_filter( 'fx_docs_feedback_require_nonce', '__return_false' );
```

### `fx_docs_rate_limit`
Requests per IP address per 10 minutes of a public route (`int $limit, string $action` = `vote` 30 / `message` 10 / `help` 5 / `search` 300 / `search_log` 60 / `view` 120 / `token` 120); 0 turns the limit off. Since 1.7.0 the limit counts per IP (a changed user agent does not reset it).

```php
add_filter( 'fx_docs_rate_limit', fn( $limit, $action ) => 'help' === $action ? 2 : $limit, 10, 2 );
```

### `fx_docs_global_rate_limit`
Site-wide requests per hour of a public route, over all visitors together (`int $limit, string $action` = `help` 40 / `message` 200 / `vote` 3000 / `search_log` 3000); 0 turns it off. Protects the mailbox and the tables against floods from many addresses.

```php
add_filter( 'fx_docs_global_rate_limit', fn( $limit, $action ) => 'help' === $action ? 100 : $limit, 10, 2 );
```

### `fx_docs_purge_urls`, `fx_docs_purge_cache`
After a docs change (doc, category, order, landing page, settings) `Compat\PageCache` purges every docs URL from the page cache once at the end of the request (at most once a minute; later changes by one cron event `fx_docs_purge_cache_later`): W3 Total Cache (`w3tc_flush_url`), WP Super Cache, WP Rocket, LiteSpeed Cache. `fx_docs_purge_urls` filters the URL list (`string[]`; return `[]` to turn the purge off); the action `fx_docs_purge_cache` fires with the URLs (an empty list = the whole cache, after a change of the docs base) for other caches or a CDN.

```php
add_action( 'fx_docs_purge_cache', function ( $urls ) {
	my_cdn_purge( $urls ); // e.g. Cloudflare API
} );
```

### `fx_docs_visitor_ip`
IP used for the visitor hash (vote dedupe, rate limits); default `REMOTE_ADDR`. Only the salted HMAC of IP + user agent is stored.

```php
// Behind a trusted reverse proxy.
add_filter( 'fx_docs_visitor_ip', fn( $ip ) => $_SERVER['HTTP_X_REAL_IP'] ?? $ip );
```

### `fx_docs_help_recipient`, `fx_docs_help_mail`
Recipient of the "Need more help?" form (`string $email, WP_Post $doc`; default the `help_email` setting, else the site admin e-mail) and the whole `wp_mail()` argument array (`array{to, subject, message, headers} $mail, WP_Post $doc, array{name, email, message} $data`).

```php
add_filter( 'fx_docs_help_recipient', fn( $to, $doc ) => 'tudasbazis' === fx_docs_get_doc_kb( $doc )?->slug ? 'sales@example.com' : $to, 10, 2 );
```

### `fx_docs_doc_script_config`
Config of `assets/js/doc-extras.js` (`window.fxDocsConfig`: `rest`, `i18n` strings; since 1.7.0 no `nonce`, the script fetches it from `/token`).

```php
add_filter( 'fx_docs_doc_script_config', function ( $config ) {
	$config['i18n']['thanks'] = 'Köszi!';
	return $config;
} );
```

### `fx_docs_shortcode_html`
HTML of a docs shortcode inside its wrapper (`string $html, string $kind` = search / grid / list / popular, `array $args` of the template part).

```php
add_filter( 'fx_docs_shortcode_html', function ( $html, $kind ) {
	return 'grid' === $kind ? '<p class="my-intro">Válassz témát:</p>' . $html : $html;
}, 10, 2 );
```

### `fx_docs_popular_doc_ids`
Popular doc ids (`int[] $ids, ?WP_Term $kb, int $limit`). Default order: `_fx_docs_views` (phase 11 analytics), then "helpful" yes votes, then last modified; cached for an hour.

```php
add_filter( 'fx_docs_popular_doc_ids', fn( $ids ) => array_merge( array( 123 ), array_diff( $ids, array( 123 ) ) ) );
```

### `fx_docs_betterdocs_shortcode_atts`
Native attributes a BetterDocs shortcode is rendered with (`array $native, string $tag, array $betterdocs_atts`).

```php
add_filter( 'fx_docs_betterdocs_shortcode_atts', function ( $native, $tag ) {
	if ( 'betterdocs_category_grid' === $tag ) {
		$native['columns'] = '2';
	}
	return $native;
}, 10, 2 );
```

### `fx_docs_seo_title_parts`, `fx_docs_seo_description`, `fx_docs_seo_canonical`, `fx_docs_seo_indexable`
SEO data of a docs page (`Seo\Context`), second argument the page type (root, kb, category, tag, single, search):
title parts (`array{title, kb, site}`, joined with the `title_separator` setting; also the search results title with an SEO plugin), meta description (doc excerpt or its first paragraphs, term description, else "{name}: {listed items}."), canonical URL, whether the page may be indexed (categories / tags per setting, search never; third argument the queried object).

```php
add_filter( 'fx_docs_seo_title_parts', function ( $parts, $type ) {
	$parts['site'] = 'Flexium ERP';
	return $parts;
}, 10, 2 );
add_filter( 'fx_docs_seo_indexable', fn( $index, $type, $object ) => 'category' === $type && $object && 0 === $object->count ? false : $index, 10, 3 );
```

### `fx_docs_seo_output`, `fx_docs_seo_open_graph`
Whether Flexium Docs prints its own title parts, description, archive canonical, Open Graph and JSON-LD (`bool $enabled` = setting `seo_output` and no SEO plugin, `string $plugin` = yoast / rankmath / ''), and the Open Graph tags (`array $tags` property => content, `string $type`).

```php
add_filter( 'fx_docs_seo_open_graph', function ( $tags ) {
	$tags['og:image'] = $tags['og:image'] ?? get_stylesheet_directory_uri() . '/og-docs.png';
	return $tags;
} );
```

### `fx_docs_seo_replace_plugin_title`
With Yoast SEO or Rank Math active, the KB home, category, tag, docs root and search pages get the docs title ("{page} | {KB} | {site}", KB home "{KB} | {site}") instead of the plugin's archive title ("{term} Archives"). Not when the term has its own SEO title in the plugin.
- `bool $replace` default true
- `string $type` root, kb, category, tag or search

```php
// Keep Yoast's own title template on category pages.
add_filter( 'fx_docs_seo_replace_plugin_title', function ( $replace, $type ) {
	return 'category' === $type ? false : $replace;
}, 10, 2 );
```

### `fx_docs_search_synonyms`, `fx_docs_synonyms_saved`
Synonym dictionary of the search (`Search\Synonyms`, Docs → Search → Synonyms). The filter gets the alternatives of a query (`array{phrases: string[], terms: array<string, string[]>}`, normalized words), the normalized query and the KB id; the action fires after the dictionary changed (`array $groups`, `string $note` = save, import or restore).

```php
// Always let "ÁFA" also find "adó".
add_filter( 'fx_docs_search_synonyms', function ( $expansion, $query ) {
	if ( str_contains( $query, 'afa' ) ) {
		$expansion['terms']['afa'][] = 'ado';
	}
	return $expansion;
}, 10, 2 );
```

### `fx_docs_health_findings`, `fx_docs_health_hosts`
Link and content check (`Health\Checker`, Docs → Check). The filter changes the findings of a doc (`array $findings` of code, severity error / warning / notice, detail, optional fix; `WP_Post $doc`); the hosts filter lists the hosts whose links count as this site (old domains).

```php
add_filter( 'fx_docs_health_hosts', function ( $hosts ) {
	$hosts[] = 'regi.flexium.hu';
	return $hosts;
} );
// No "image without alt" suggestions.
add_filter( 'fx_docs_health_findings', fn( $findings ) => array_values( array_filter( $findings, fn( $f ) => 'image_alt' !== $f['code'] ) ) );
```

### `fx_docs_pdf_logo`, `fx_docs_pdf_css`, `fx_docs_pdf_content`, `fx_docs_pdf_remote_images`, `fx_docs_pdf_before_output`, `fx_docs_pdf_failed`
Own PDF export (`Pdf\Exporter`, `{doc URL}?fx_docs_pdf=1`, component `pdf`). Logo of the header (`string` local path or URL, '' = site name; default the setting `pdf_logo_id`, else the theme logo), the mPDF stylesheet (`string $css`), the prepared HTML of the doc (`string $html, WP_Post $doc`), whether an image outside this site's uploads is downloaded (`bool $fetch, string $src`; false leaves it out), the mPDF instance before the file is written (`\Mpdf\Mpdf $mpdf, WP_Post $doc`), and the error when a PDF could not be built (`\Throwable $e, WP_Post $doc`).

```php
add_filter( 'fx_docs_pdf_css', fn( $css ) => $css . ' h1{color:#6b2d90}' );
add_action( 'fx_docs_pdf_before_output', function ( $mpdf ) {
	$mpdf->SetWatermarkText( 'BELSŐ' );
	$mpdf->showWatermarkText = true;
} );
add_action( 'fx_docs_pdf_failed', fn( $e ) => error_log( 'Flexium Docs PDF: ' . $e->getMessage() ) );
```

### `fx_docs_update_check`, `fx_docs_update_repository`
Plugin updates from GitHub releases (`Update\GitHubUpdater`): whether new versions are looked up (`bool`, setting `update_check`, default on) and the repository read (`string` "owner/name", default `VargaFerencINF/kezikonyv`; its latest release must carry a `flexium-docs-{version}.zip` asset).

```php
add_filter( 'fx_docs_update_check', '__return_false' ); // updates by hand only
```

### `fx_docs_schema_graph`, `fx_docs_schema_organization`, `fx_docs_schema_article_type`
JSON-LD of the own output (`array $graph` with `@context` and `@graph`, `string $type`), the Organization used as publisher and author (`array $org`), and the article type given to SEO plugins for docs (default `TechArticle`).

```php
add_filter( 'fx_docs_schema_organization', function ( $org ) {
	$org['name']   = 'TTC-Soft Kft.';
	$org['sameAs'] = array( 'https://www.linkedin.com/company/…' );
	return $org;
} );
```

### `fx_docs_sitemap_excluded_taxonomies`
Docs taxonomies left out of the XML sitemaps (core, Yoast, Rank Math); default the tag taxonomy unless `index_tags`, the category taxonomy unless `index_categories`; all three in parallel mode. Categories whose whole subtree has no doc are always left out; categories with docs only in sub-categories stay in.

```php
add_filter( 'fx_docs_sitemap_excluded_taxonomies', fn( $taxonomies ) => array_merge( $taxonomies, array( \Flexium\Docs\Content\Taxonomies::KB ) ) );
```

### `fx_docs_settings_capability`, `fx_docs_order_capability`, `fx_docs_stats_capability`
Capabilities of Docs → Settings (default `manage_options`), Docs → Order and its REST route (default `manage_doc_terms`: editors and admins; reordering knowledge bases and landing groups also needs `manage_knowledge_base_terms`), Docs → Statistics and its CSV export (default `edit_others_docs`: editors and admins).

```php
add_filter( 'fx_docs_stats_capability', fn() => 'manage_options' ); // statistics for admins only
```

### `fx_docs_settings_fields`
Fields of the General settings tab (`array $fields` key => `section`, `label`, `type` slug/text/email/bool, `help`). Add a row for a key you added with `fx_docs_settings_schema`.

```php
add_filter( 'fx_docs_settings_fields', function ( $fields ) {
	$fields['my_flag'] = array( 'section' => 'display', 'label' => 'My flag', 'type' => 'bool', 'help' => '' );
	return $fields;
} );
```

### `fx_docs_count_view`, `fx_docs_is_bot`
Whether the views of the current (page) user are counted (`bool $count`, default: not for users who can edit docs unless `track_editor_views`), and whether a user agent is a bot (`bool $bot, string $agent`).

```php
add_filter( 'fx_docs_is_bot', fn( $bot, $agent ) => $bot || str_contains( $agent, 'MyMonitor' ), 10, 2 );
```

### `fx_docs_settings_schema`
Global settings definitions: `key => [ 'type' => …, 'default' => … ]`. Types: `slug`, `bool`, `int`, `string`, `array`, `heading_tag`, `int_list`.

```php
add_filter( 'fx_docs_settings_schema', function ( $schema ) {
	$schema['show_beta_badge'] = array( 'type' => 'bool', 'default' => false );
	return $schema;
} );
```

### `fx_docs_settings`
Effective global settings (read side only; nothing is saved).
- `array $settings`

```php
add_filter( 'fx_docs_settings', function ( $settings ) {
	$settings['docs_base'] = 'dokumentacio'; // pin in code
	return $settings;
} );
```

### `fx_docs_kb_settings_schema`
Per-KB settings definitions. Extra types: `landing_groups`, `components`.

```php
add_filter( 'fx_docs_kb_settings_schema', function ( $schema ) {
	$schema['hero_subtitle'] = array( 'type' => 'string', 'default' => '' );
	return $schema;
} );
```

### `fx_docs_kb_settings`
Effective settings of one KB (read side only).
- `array $settings`
- `WP_Term|null $term`

```php
add_filter( 'fx_docs_kb_settings', function ( $settings, $term ) {
	if ( $term && 'tudasbazis' === $term->slug ) {
		$settings['components']['print'] = false;
	}
	return $settings;
}, 10, 2 );
```

### `fx_docs_import_copy_meta`

Filter (Phase 11b). Whether a post meta key of a BetterDocs export is copied to the imported doc. Default: true for `_betterdocs_*`, `_yoast_wpseo_*`, `flexium_*`, `_wp_old_slug`, `_wp_old_date`, `footnotes`; false for everything else (`_edit_lock`, `_elementor_*`, `iawp_total_views`, …). Changing it also changes the change hash (docs are updated once).

```php
add_filter( 'fx_docs_import_copy_meta', fn( $copy, $key ) => $copy || 'iawp_total_views' === $key, 10, 2 );
```

### `fx_docs_import_step`

Action (Phase 11b). After every import step (`terms`, `docs:{offset}`, `finalize`), with the step's counts and the options.

```php
add_action( 'fx_docs_import_step', function ( $cursor, $stats ) {
	if ( 'finalize' === $cursor ) {
		error_log( 'Docs import finished: ' . wp_json_encode( $stats ) );
	}
}, 10, 2 );
```

### `fx_docs_link_from_postid`

Filter (Phase 11b). Address a leftover `[link_from_postid id=N]` link points to (`Compat\LinkFromPostId`; '#' when the old id is unknown).

```php
add_filter( 'fx_docs_link_from_postid', fn( $url, $old_id ) => '#' === $url ? home_url( '/dokumentacio/' ) : $url, 10, 2 );
```

### `fx_docs_is_docs_context`
Whether the current request is a docs page (controls asset loading).
- `bool $is_docs_context`

```php
add_filter( 'fx_docs_is_docs_context', fn( $is ) => $is || is_page( 'tamogatas' ) );
```

## WP-CLI

| Command | Since | Purpose |
|---|---|---|
| `wp fx-docs status [--format=json]` | Phase 2 | version, mode (standby only with `FX_DOCS_FORCE_STANDBY`), detected BetterDocs, booted services |
| `wp fx-docs demo seed [--reset]` | Phase 3b | create / update the demo database (2 KBs, 10 categories, 11 docs); refuses when a demo slug is used by real content |
| `wp fx-docs demo reset [--yes]` | Phase 3b | delete every object marked `_fx_docs_demo` (nothing else) |
| `wp fx-docs demo urls [--format=table\|csv\|json]` | Phase 3b | the demo's URL checks: canonical 200s, 301s (with target), 404s |
| `wp fx-docs resolve <path>` | Phase 4 | how the router resolves a path (type, target, redirect, query vars) |
| `wp fx-docs parity [--demo\|--csv=<file>] [--base-url=<url>] [--failures-only]` | Phase 4 | HTTP check of status codes and redirect targets; CSV columns `path[,status,target]` |
| `wp fx-docs reindex` | Phase 7 | rebuild the search index (also runs after every plugin upgrade) |
| `wp fx-docs search <query> [--kb=<slug>] [--limit=<n>] [--format=table\|csv\|json]` | Phase 7 | rank like the live search, with timing (not logged) |
| `wp fx-docs search-log [--days=30] [--zero-results] [--limit=20] [--format=…]` | Phase 7 | most frequent searches; `--zero-results` lists missing content |
| `wp fx-docs tree [--kb=<slug>] [--docs] [--hide-ids] [--format=md\|json] [--fresh]` | Phase 3 | cached category tree; markdown matches `docs/discovery-data/category-tree.md` for diffing |
| `wp fx-docs import-betterdocs <file> [--docs-index=<csv>] [--dry-run] [--force] [--media=keep\|local] [--author=<login>] [--batch=25]` | Phase 11b | import a BetterDocs export (`.xml`, or `.zip` with the `.xml` and the docs index); repeatable; `--force` overwrites docs edited here since their import |
| `wp fx-docs import-redirects --inventory=<csv> --source=<url>` | Phase 11b | old → new URL checks of an imported export (`path,status,target`, KB pagination included) for `wp fx-docs parity --csv` |
| `wp fx-docs preflight [--launch] [--format=table\|json\|csv]` | Phase 12 | launch checklist (pass / warn / fail with the fixing command); exit code 1 on failures; `--launch` also fails on "search engines discouraged" and HTTP |
| `wp fx-docs link-audit [--source=<hosts>] [--all] [--format=table\|csv\|json\|count]` | Phase 12 | links to docs addresses in posts, menus and widgets that redirect or lead nowhere |

## REST API

Namespace `flexium-docs/v1` (`Rest\FeedbackController`). Public routes for anonymous visitors: each checks the page nonce (`fx_docs_feedback`, sent as `nonce`), that the doc is published and the component is on for its KB, and a per-visitor rate limit.

| Route | Body | Response |
|---|---|---|
| `POST /feedback` | `doc_id`, `vote` (`yes`/`no`) | 201 `{id, token, counts}`; 409 already voted; 403 nonce/component off; 404 doc; 429 |
| `POST /feedback/{id}/message` | `token` (from the vote), `message` (≤ 1000) | 200 `{saved}`; 403 wrong token; 409 message already sent |
| `POST /help` | `doc_id`, `name`, `email`, `message`, `website` (honeypot) | 200 `{sent, message}`; 400 `{data.fields}`; 500 mail failed |
| `POST /view` | `doc_id` (no nonce: cached pages; rate limited, bots ignored) | 200 `{counted}` |
| `POST /order` | `kbs[]`, `categories{parent: ids}`, `docs{category: ids}`, `groups{"kb:index": ids}`; cookie auth + `wp_rest` nonce, capability `manage_doc_terms` | 200 `{saved}`; 401 / 403 |
| `GET /search` | `q` (≤ 100), `kb` (slug or id, empty = every KB), `limit` (1–20, default 8); no nonce (read-only) | 200 `{query, kb, total, results[], more_url}` (`Cache-Control: public, max-age=60`); 400 unknown KB; 429 |
| `POST /search/log` | `q`, `kb` | 200 `{logged}`; the result count is computed on the server |
| `POST /landing/{kb}` | `groups[]` (`label`, `icon`, `term_ids[]`), `hero_image_id`; cookie auth + `wp_rest` nonce, capability `fx_docs_landing_capability` | 200 `{groups, hero_image_id}` (only the KB's own top-level categories kept, unnamed tabs dropped); 404 unknown KB |
| `POST /landing/{kb}/category` | `name`, `description`; also needs the category `edit_terms` capability | 201 `{id, name, count, icon, edit}` (top-level category of the KB); 400 empty name |
| `POST /import/step` | `cursor` (`terms`, `docs:N`, `finalize`), `force`; cookie auth + `wp_rest` nonce, `manage_options`; needs an upload on Docs → Import | 200 `{cursor, stats, done, total}` (cursor `done`: files removed); 404 no upload; 409 another step running; 400 import error |

## Gutenberg blocks

`flexium-docs/search` (attributes `kb`, `placeholder`) and `flexium-docs/category-grid` (`kb`, `terms`, `columns`, `showCount`, `showIcon`, `nested`, `showDocs`, `limit` (0 = KB setting), `titleTag`): dynamic blocks rendered through the shortcodes (`Blocks\Blocks`, metadata in `blocks/*/block.json`, editor UI in `assets/js/blocks.js`, no build step). Alignment wide / full. Setting `blocks` turns them off.

```html
<!-- wp:flexium-docs/category-grid {"kb":"kezikonyv","columns":2,"showDocs":false,"align":"wide"} /-->
```

## Meta keys

Written only by Flexium Docs; BetterDocs keys are read as fallback, never written (see `src/Content/Meta.php`).

| Key | Object | Type | Fallback read |
|---|---|---|---|
| `_fx_docs_kb` | fx_doc_category | KB term id (0 = explicitly none) | `doc_category_knowledge_base` |
| `_fx_docs_order` | fx_doc_category, fx_knowledge_base | int | `doc_category_order`, `kb_order` |
| `_fx_docs_icon_id` | fx_doc_category | attachment id | `doc_category_image-id` |
| `_fx_docs_docs_order` | fx_doc_category | int[] | `_docs_order` (CSV) |
| `_fx_docs_url_category` | fx_doc | fx_doc_category term id | none (rule) |
| `_fx_docs_kb_settings` | fx_knowledge_base | array | none |
| `_fx_docs_views` | docs | total view count (`Analytics\ViewCounter`; daily counts in `{prefix}fx_docs_views`); read by the popular docs | none (the import copies `_betterdocs_meta_views`) |
| `_fx_docs_feedback_yes`, `_fx_docs_feedback_no` | docs | vote counters (details in `{prefix}fx_docs_feedback`) | none (BetterDocs reactions are not in the export) |
| `_fx_docs_import_id` | fx_doc, fx_doc_category, fx_doc_tag, fx_knowledge_base | `{source host}:{old id}` of an imported object | none |
| `_fx_docs_import_hash` | docs | md5 of the source data at the last import (change detection) | none |
| `_fx_docs_import_modified` | docs | `post_modified_gmt` right after the import (local edit detection) | none |
| `_fx_docs_demo` | fx_doc, attachment, fx_doc_category, fx_knowledge_base | marker of demo objects | none |

### `fx_docs_content_reset` (action, 1.8.4)

Fires after Docs → Import "Start over" / `wp fx-docs reset-content` removed the docs content.

- `$removed` (array): counts of removed `docs`, `categories`, `tags`, `knowledge_bases`.

```php
add_action( 'fx_docs_content_reset', static function ( array $removed ): void {
	error_log( sprintf( 'Docs content reset: %d docs removed.', $removed['docs'] ) );
} );
```
