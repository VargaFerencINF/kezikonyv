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

```php
$base = fx_docs_get_setting( 'docs_base' );                 // 'dokumentacio'
$kb   = fx_docs_get_kb_settings( 'kezikonyv' );
if ( $kb['components']['toc'] ) { /* ... */ }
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
