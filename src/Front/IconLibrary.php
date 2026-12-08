<?php
/**
 * Bundled icon sets (D4: Lucide, the set of flexium.hu; Tabler; own icons).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Front;

defined( 'ABSPATH' ) || exit;

/**
 * The bundled icon sets, inline SVG on the Lucide grid (24px, stroke 2), so
 * no page loads anything from outside:
 *
 * - `flexium:` own icons for the topics of flexium.hu (Ft, invoices, stock);
 * - `lucide:`  Lucide (ISC), the set the site pages of flexium.hu use;
 * - `tabler:`  Tabler Icons outline (MIT), more business and ERP icons.
 *
 * Files: `lib/icons/{set}/{first character}.php` holds the inner markup by
 * icon name, read only for the icons a page shows (one small shard per first
 * character); `assets/icons/icons.json` is the admin icon picker (all icons,
 * keywords, the icons used on flexium.hu first).
 *
 * Stored values carry the set as prefix (`lucide:truck`), so the template
 * icon names of Icons stay valid next to them. Rebuild with
 * tools/build-icons.py.
 */
final class IconLibrary {

	public const PREFIX = 'lucide:';

	/**
	 * The icon sets (prefix without the colon).
	 *
	 * @var string[]
	 */
	public const SETS = array( 'flexium', 'lucide', 'tabler' );

	/**
	 * Loaded shards by set and first character.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $shards = array();

	/**
	 * Splits a library value into set and name (null when it is none).
	 *
	 * @param string $value `set:name`.
	 * @return array{0: string, 1: string}|null
	 */
	private static function parts( string $value ): ?array {
		$pos = strpos( $value, ':' );
		if ( false === $pos ) {
			return null;
		}
		$set  = substr( $value, 0, $pos );
		$name = substr( $value, $pos + 1 );
		if ( ! in_array( $set, self::SETS, true ) || 1 !== preg_match( '/^[a-z0-9][a-z0-9-]*$/', $name ) ) {
			return null;
		}

		return array( $set, $name );
	}

	/**
	 * Whether a value names a library icon (`set:name`).
	 *
	 * @param string $value Stored icon value.
	 */
	public static function is_library( string $value ): bool {
		return null !== self::parts( $value );
	}

	/**
	 * Inner SVG markup of a library icon ('' when unknown).
	 *
	 * @param string $value `set:name` (a bare name means Lucide).
	 */
	public static function inner( string $value ): string {
		$parts = self::parts( str_contains( $value, ':' ) ? $value : self::PREFIX . $value );
		if ( null === $parts ) {
			return '';
		}

		list( $set, $name ) = $parts;
		$key                = $set . '/' . $name[0];
		if ( ! isset( self::$shards[ $key ] ) ) {
			$file                 = FX_DOCS_DIR . 'lib/icons/' . $key . '.php';
			$data                 = is_readable( $file ) ? include $file : array();
			self::$shards[ $key ] = is_array( $data ) ? $data : array();
		}

		return (string) ( self::$shards[ $key ][ $name ] ?? '' );
	}

	/**
	 * Whether a library icon exists.
	 *
	 * @param string $value `set:name`.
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
		return add_query_arg( 'ver', FX_DOCS_VERSION, FX_DOCS_URL . 'assets/icons/icons.json' );
	}
}
