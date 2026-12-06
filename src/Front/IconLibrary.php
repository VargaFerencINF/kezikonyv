<?php
/**
 * Bundled online icon set (Lucide, the set of flexium.hu; D4).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Front;

defined( 'ABSPATH' ) || exit;

/**
 * The Lucide icons (ISC licence) the site pages of flexium.hu use as inline
 * SVG, bundled so no page loads anything from outside:
 *
 * - `lib/icons/lucide/{first character}.php`: inner markup by icon name, read
 *   only for the icons a page shows (one small shard per first character);
 * - `assets/icons/lucide.json`: the admin icon picker (all icons, keywords,
 *   the icons used on flexium.hu first).
 *
 * Stored values carry the prefix (`lucide:truck`), so the template icon names
 * of Icons stay valid next to them. Rebuild with tools/build-icons.py.
 */
final class IconLibrary {

	public const PREFIX = 'lucide:';

	/**
	 * Loaded shards.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $shards = array();

	/**
	 * Whether a value names a library icon (`lucide:name`).
	 *
	 * @param string $value Stored icon value.
	 */
	public static function is_library( string $value ): bool {
		return str_starts_with( $value, self::PREFIX );
	}

	/**
	 * Inner SVG markup of a library icon ('' when unknown).
	 *
	 * @param string $value `lucide:name` or the bare name.
	 */
	public static function inner( string $value ): string {
		$name = self::is_library( $value ) ? substr( $value, strlen( self::PREFIX ) ) : $value;
		if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9-]*$/', $name ) ) {
			return '';
		}

		$key = $name[0];
		if ( ! isset( self::$shards[ $key ] ) ) {
			$file                 = FX_DOCS_DIR . 'lib/icons/lucide/' . $key . '.php';
			$data                 = is_readable( $file ) ? include $file : array();
			self::$shards[ $key ] = is_array( $data ) ? $data : array();
		}

		return (string) ( self::$shards[ $key ][ $name ] ?? '' );
	}

	/**
	 * Whether a library icon exists.
	 *
	 * @param string $value `lucide:name`.
	 */
	public static function exists( string $value ): bool {
		return self::is_library( $value ) && '' !== self::inner( $value );
	}

	/**
	 * Cleans a submitted icon value: a library icon or a template icon name
	 * of Icons, '' otherwise.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize( mixed $value ): string {
		$value = strtolower( trim( is_scalar( $value ) ? (string) $value : '' ) );
		$value = (string) preg_replace( '/[^a-z0-9:-]/', '', $value );

		if ( self::is_library( $value ) ) {
			return self::exists( $value ) ? $value : '';
		}

		return in_array( $value, Icons::names(), true ) ? $value : '';
	}

	/**
	 * URL of the picker data (admin only).
	 */
	public static function picker_url(): string {
		return add_query_arg( 'ver', FX_DOCS_VERSION, FX_DOCS_URL . 'assets/icons/lucide.json' );
	}
}
