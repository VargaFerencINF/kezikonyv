<?php
/**
 * Search text normalization.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Lowercase + accent folding (á→a, é→e, í→i, ó/ö/ő→o, ú/ü/ű→u and the other
 * Latin letters), so "zárolás", "ZÁROLÁS" and "zarolas" are the same text.
 *
 * The fold() method keeps the length in characters (every character maps to exactly
 * one character, punctuation to a space), so positions found in folded text
 * are valid in the original: used for snippets and highlighting.
 */
final class Normalizer {

	/**
	 * Accented lowercase letters → base letter.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $map = null;

	/**
	 * One-to-one folded copy: lowercase, accents removed, every character
	 * that is not a letter or digit replaced by a space.
	 *
	 * @param string $text UTF-8 text.
	 */
	public static function fold( string $text ): string {
		if ( '' === $text ) {
			return '';
		}

		$map = self::map();
		$out = '';
		foreach ( mb_str_split( $text, 1, 'UTF-8' ) as $char ) {
			$lower = mb_strtolower( $char, 'UTF-8' );
			if ( 1 !== mb_strlen( $lower, 'UTF-8' ) ) {
				$lower = $char;
			}
			$lower = $map[ $lower ] ?? $lower;
			$out  .= preg_match( '/^[\p{L}\p{N}]$/u', $lower ) ? $lower : ' ';
		}

		return $out;
	}

	/**
	 * Folded text with whitespace collapsed (index and query form).
	 *
	 * @param string $text UTF-8 text.
	 */
	public static function normalize( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', self::fold( $text ) ) );
	}

	/**
	 * Search terms of a query: normalized, unique, at most 8. One-letter
	 * terms are dropped when longer ones exist.
	 *
	 * @param string $query Raw query.
	 * @return string[]
	 */
	public static function terms( string $query ): array {
		$normalized = self::normalize( $query );
		if ( '' === $normalized ) {
			return array();
		}

		$terms = array_values( array_unique( explode( ' ', $normalized ) ) );
		$long  = array_values( array_filter( $terms, static fn( string $t ): bool => mb_strlen( $t, 'UTF-8' ) > 1 ) );

		return array_slice( array() !== $long ? $long : $terms, 0, 8 );
	}

	/**
	 * Plain text of post content: block comments, shortcodes and markup
	 * removed, entities decoded, whitespace collapsed.
	 *
	 * @param string $content Raw post content.
	 */
	public static function plain_text( string $content ): string {
		$content = (string) preg_replace( '/<!--.*?-->/s', ' ', $content );
		$content = (string) preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $content );
		// Keep words of adjacent block elements apart.
		$content = (string) preg_replace( '/<\/?(p|div|li|h[1-6]|tr|td|th|br|figcaption|blockquote)\b[^>]*>/i', ' ', $content );
		$text    = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $content ) ), ENT_QUOTES, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Text of the headings (h1-h6) of post content.
	 *
	 * @param string $content Raw post content.
	 * @return string[]
	 */
	public static function headings( string $content ): array {
		if ( ! preg_match_all( '/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]>/is', $content, $matches ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map(
					static fn( string $html ): string => trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ),
					$matches[1]
				)
			)
		);
	}

	/**
	 * Character map of the folding.
	 *
	 * @return array<string, string>
	 */
	private static function map(): array {
		if ( null === self::$map ) {
			$groups    = array(
				'a' => 'áàâäãåāăą',
				'c' => 'çćčĉċ',
				'd' => 'ďđ',
				'e' => 'éèêëēĕėęě',
				'g' => 'ğĝġģ',
				'i' => 'íìîïīĭįı',
				'l' => 'ĺļľŀł',
				'n' => 'ñńņňŉ',
				'o' => 'óòôöõőøōŏ',
				'r' => 'ŕŗř',
				's' => 'śŝşšș',
				't' => 'ţťŧț',
				'u' => 'úùûüűūŭůų',
				'y' => 'ýÿŷ',
				'z' => 'źżž',
			);
			self::$map = array();
			foreach ( $groups as $base => $letters ) {
				foreach ( mb_str_split( $letters, 1, 'UTF-8' ) as $letter ) {
					self::$map[ $letter ] = $base;
				}
			}
		}

		return self::$map;
	}
}
