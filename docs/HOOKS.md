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
| `fx_docs_is_docs_context()` | `bool`: current request is a docs page (false in standby; real detection from Phase 4/5) |
| `fx_docs_get_knowledge_bases()` | `WP_Term[]`: KBs ordered by order meta, then name |
| `fx_docs_get_kb_for_category( $category, $inherit = false )` | `?WP_Term`: KB of a category. `false` = explicit only (URL logic); `true` = walk up the parents (display) |
| `fx_docs_get_doc_kb( $doc )` | `?WP_Term`: the doc's own KB term, else the KB of its URL category |
| `fx_docs_get_doc_url_category( $doc )` | `?WP_Term`: category whose chain builds the doc URL (frozen `_fx_docs_url_category`, else first by name, ties by term id) |
| `fx_docs_get_category_icon_id( $category )` | `int`: icon attachment id, 0 when none |
| `fx_docs_get_category_icon( $category, $size = 'thumbnail', $attr = [] )` | `string`: `<img>` of the icon, `''` when none |
| `fx_docs_get_kb_tree( $kb )` | `array`: cached category tree of a KB (node shape below) |
| `fx_docs_get_category_node( $category_id )` | `?array`: one node with children, docs and counts |

The data model helpers return `null` / empty values in standby.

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
	'id'       => 346,                          // doc_category term id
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
- `string $reason` `'betterdocs'`, `'forced'` or a custom value from `fx_docs_standby_reason`.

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
Overrides the standby decision. Return `''` for active mode. **Tests only:** active mode next to BetterDocs makes both plugins register the same objects.
- `string $reason` `'forced'`, `'betterdocs'` or `''`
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
Arguments of the `docs` post type (same name, REST base and capabilities as BetterDocs).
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
- `string $taxonomy` `doc_category`, `doc_tag` or `knowledge_base`

```php
add_filter( 'fx_docs_taxonomy_args', function ( $args, $taxonomy ) {
	if ( 'doc_tag' === $taxonomy ) {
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

### `fx_docs_is_docs_context`
Whether the current request is a docs page (controls asset loading).
- `bool $is_docs_context`

```php
add_filter( 'fx_docs_is_docs_context', fn( $is ) => $is || is_page( 'tamogatas' ) );
```

## WP-CLI

| Command | Since | Purpose |
|---|---|---|
| `wp fx-docs status [--format=json]` | Phase 2 | version, mode, standby reason, detected BetterDocs, booted services |
| `wp fx-docs demo seed [--reset]` | Phase 3b | create / update the demo database (2 KBs, 10 categories, 11 docs); refuses when a demo slug is used by real content |
| `wp fx-docs demo reset [--yes]` | Phase 3b | delete every object marked `_fx_docs_demo` (nothing else) |
| `wp fx-docs demo urls [--format=table\|csv\|json]` | Phase 3b | expected old-site URL of every demo object + redirects (input of the Phase 4 checks) |
| `wp fx-docs tree [--kb=<slug>] [--docs] [--hide-ids] [--format=md\|json] [--fresh]` | Phase 3 | cached category tree; markdown matches `docs/discovery-data/category-tree.md` for diffing |

## Meta keys

Written only by Flexium Docs; BetterDocs keys are read as fallback, never written (see `src/Content/Meta.php`).

| Key | Object | Type | Fallback read |
|---|---|---|---|
| `_fx_docs_kb` | doc_category | KB term id (0 = explicitly none) | `doc_category_knowledge_base` |
| `_fx_docs_order` | doc_category, knowledge_base | int | `doc_category_order`, `kb_order` |
| `_fx_docs_icon_id` | doc_category | attachment id | `doc_category_image-id` |
| `_fx_docs_docs_order` | doc_category | int[] | `_docs_order` (CSV) |
| `_fx_docs_url_category` | docs | doc_category term id | none (rule) |
| `_fx_docs_kb_settings` | knowledge_base | array | none |
| `_fx_docs_demo` | docs, attachment, doc_category, knowledge_base | marker of demo objects | none |
