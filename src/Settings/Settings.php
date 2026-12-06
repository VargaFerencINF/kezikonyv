<?php
/**
 * Global settings stored in the `fx_docs_settings` option.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide settings. Per knowledge base settings live in KbSettings.
 *
 * Reading never writes. Unknown keys are dropped on save, known keys are
 * sanitized by the type declared in the schema.
 */
final class Settings {

	public const OPTION = 'fx_docs_settings';

	/**
	 * Request cache of the merged settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Clears the request cache whenever the option changes (any code path).
	 */
	public function __construct() {
		$flush = function (): void {
			$this->cache = null;
		};
		add_action( 'add_option_' . self::OPTION, $flush );
		add_action( 'update_option_' . self::OPTION, $flush );
		add_action( 'delete_option_' . self::OPTION, $flush );
	}

	/**
	 * Setting definitions: key => [type, default].
	 *
	 * The URL keys are consumed by the routing layer (Phase 4). Changing one
	 * flushes the rewrite rules on the next request.
	 *
	 * Types: slug, bool, int, string, array.
	 *
	 * @return array<string, array{type: string, default: mixed}>
	 */
	public function schema(): array {
		$schema = array(
			// URL base: /dokumentacio/{kb}/{category}/{doc}/ (docs/ARCHITECTURE.md, Routing).
			'docs_base'             => array(
				'type'    => 'slug',
				'default' => 'dokumentacio',
			),
			// Parallel (test) mode next to BetterDocs: docs under parallel_base, noindex
			// (Compat\ParallelMode; always on while BetterDocs is active).
			'parallel_mode'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			'parallel_base'         => array(
				'type'    => 'slug',
				'default' => 'dokumentacio-teszt',
			),
			// Category segment of docs without a category: /dokumentacio/{kb}/egyeb/{doc}/.
			'uncategorized_segment' => array(
				'type'    => 'slug',
				'default' => 'egyeb',
			),
			// Tag archives: /dokumentacio/cimke/{tag}/. Reserved: no KB may use this slug.
			'tag_base'              => array(
				'type'    => 'slug',
				'default' => 'cimke',
			),
			// Max width of the docs content in px (design: 1240; 0 = full width).
			'content_width'         => array(
				'type'    => 'int',
				'default' => 1440,
			),
			// Category / doc pages: the header image as a full-width cover (off: the framed photo of the mockups).
			'header_cover'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Logo in the header of the PDF export (attachment id; 0 = the theme logo, else the site name).
			'pdf_logo_id'           => array(
				'type'    => 'int',
				'default' => 0,
			),
			// Offer new versions from the GitHub releases in Plugins / Dashboard → Updates (Update\GitHubUpdater).
			'update_check'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Load the Inter font (Google Fonts) on docs pages; off when the theme loads it.
			'load_font'             => array(
				'type'    => 'bool',
				'default' => true,
			),
			// SEO (Phase 10). Category archives in search engines (robots + sitemaps).
			'index_categories'      => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Tag archives in search engines (thin lists: off by default).
			'index_tags'            => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Own title / meta / canonical / Open Graph / JSON-LD output when no SEO plugin (Yoast, Rank Math) is active.
			'seo_output'            => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Separator of the docs page titles: "{doc} | {KB} | {site}".
			'title_separator'       => array(
				'type'    => 'string',
				'default' => '|',
			),
			// Analytics (Phase 11): count doc views (beacon after the page loaded, bots filtered).
			'track_views'           => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Count views of logged-in users who can edit docs (editors checking their work).
			'track_editor_views'    => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Gutenberg blocks (search, category grid).
			'blocks'                => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Render BetterDocs shortcodes left in imported content through ours (Compat\BetterDocsShortcodes).
			'betterdocs_shortcodes' => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Recipient of the doc page help form ('' = the site admin e-mail).
			'help_email'            => array(
				'type'    => 'string',
				'default' => '',
			),
		);

		/**
		 * Filters the global settings schema. Add keys as
		 * `$schema['my_key'] = [ 'type' => 'bool', 'default' => false ]`.
		 *
		 * @param array<string, array{type: string, default: mixed}> $schema Settings schema.
		 */
		return (array) apply_filters( 'fx_docs_settings_schema', $schema );
	}

	/**
	 * Default values derived from the schema.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return array_map(
			static fn( array $field ) => $field['default'] ?? null,
			$this->schema()
		);
	}

	/**
	 * Stored values merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored = get_option( self::OPTION, array() );
			$merged = array_merge( $this->defaults(), is_array( $stored ) ? array_intersect_key( $stored, $this->schema() ) : array() );

			/**
			 * Filters the effective global settings (read side only).
			 *
			 * @param array<string, mixed> $settings Settings merged over defaults.
			 */
			$this->cache = (array) apply_filters( 'fx_docs_settings', $merged );
		}

		return $this->cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Returned when the key is unknown.
	 * @return mixed
	 */
	public function get( string $key, mixed $fallback = null ): mixed {
		return $this->all()[ $key ] ?? $fallback;
	}

	/**
	 * Sanitizes and stores values. Keys not passed keep their stored value.
	 *
	 * Capability checks and nonces are the caller's job (settings page, REST).
	 *
	 * @param array<string, mixed> $values New values.
	 * @return bool Whether the option changed.
	 */
	public function update( array $values ): bool {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? array_intersect_key( $stored, $this->schema() ) : array();

		$new = array_merge( $stored, $this->sanitize( $values ) );

		$this->cache = null;

		if ( false === get_option( self::OPTION, false ) ) {
			return add_option( self::OPTION, $new, '', true );
		}

		return update_option( self::OPTION, $new, true );
	}

	/**
	 * Keeps known keys only and coerces each value to its schema type.
	 *
	 * @param array<string, mixed> $values Raw values.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $values ): array {
		$clean = array();

		foreach ( $this->schema() as $key => $field ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}

			$value = Sanitizer::by_type( (string) ( $field['type'] ?? 'string' ), $values[ $key ] );

			// An empty URL segment would break routing: keep the default.
			if ( 'slug' === ( $field['type'] ?? '' ) && '' === $value ) {
				$value = $field['default'];
			}

			$clean[ $key ] = $value;
		}

		return $clean;
	}
}
