<?php
/**
 * Type-based sanitizing shared by the settings stores.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Coerces raw input to a declared type.
 */
final class Sanitizer {

	/**
	 * Sanitizes one value.
	 *
	 * @param string $type  slug|bool|int|string|array|heading_tag|int_list.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	public static function by_type( string $type, mixed $value ): mixed {
		return match ( $type ) {
			'slug'        => sanitize_title( is_scalar( $value ) ? (string) $value : '' ),
			'bool'        => self::to_bool( $value ),
			'int'         => is_numeric( $value ) ? (int) $value : 0,
			'heading_tag' => self::heading_tag( $value ),
			'int_list'    => self::int_list( $value ),
			'array'       => is_array( $value ) ? $value : array(),
			default       => sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ),
		};
	}

	/**
	 * Accepts true/false, 1/0, "1"/"0", "yes"/"no", "on"/"off", "true"/"false".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function to_bool( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( strtolower( trim( (string) ( is_scalar( $value ) ? $value : '' ) ) ), array( '1', 'yes', 'on', 'true' ), true );
	}

	/**
	 * Heading tag h1-h6, default h2.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function heading_tag( mixed $value ): string {
		$tag = strtolower( is_scalar( $value ) ? (string) $value : '' );

		return in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $tag : 'h2';
	}

	/**
	 * List of unique positive integers, order kept.
	 *
	 * @param mixed $value Array or comma separated string.
	 * @return int[]
	 */
	public static function int_list( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$ints = array_map( 'absint', $value );

		return array_values( array_unique( array_filter( $ints ) ) );
	}
}
