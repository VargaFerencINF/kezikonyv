<?php
/**
 * PSR-4 autoloader for the Flexium\Docs namespace.
 *
 * The plugin never needs `composer install` on the server: Composer is only
 * used for development tools (PHPCS). This loader maps Flexium\Docs\Foo\Bar
 * to src/Foo/Bar.php.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal PSR-4 autoloader.
 */
final class Autoloader {

	private const PREFIX = __NAMESPACE__ . '\\';

	/**
	 * Base directory with trailing slash.
	 *
	 * @var string
	 */
	private static string $base_dir = '';

	/**
	 * Registers the autoloader once.
	 *
	 * @param string $base_dir Absolute path of src/ with trailing slash.
	 */
	public static function register( string $base_dir ): void {
		if ( '' !== self::$base_dir ) {
			return;
		}

		self::$base_dir = $base_dir;
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Loads a class of this plugin.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		if ( ! str_starts_with( $class_name, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$file     = self::$base_dir . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
