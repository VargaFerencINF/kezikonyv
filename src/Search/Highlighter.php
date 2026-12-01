<?php
/**
 * Snippets and highlighting of search results.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Works on the original text with positions found in Normalizer::fold()
 * (same length in characters), so "zarolas" highlights "zárolás". Output is
 * escaped HTML with <mark> around the matches.
 */
final class Highlighter {

	/**
	 * Escaped text with the terms wrapped in <mark>.
	 *
	 * @param string   $text  Original text.
	 * @param string[] $terms Normalized terms.
	 */
	public static function highlight( string $text, array $terms ): string {
		$ranges = self::ranges( Normalizer::fold( $text ), $terms );
		$out    = '';
		$pos    = 0;

		foreach ( $ranges as list( $start, $end ) ) {
			$out .= esc_html( mb_substr( $text, $pos, $start - $pos, 'UTF-8' ) );
			$out .= '<mark>' . esc_html( mb_substr( $text, $start, $end - $start, 'UTF-8' ) ) . '</mark>';
			$pos  = $end;
		}

		return $out . esc_html( mb_substr( $text, $pos, null, 'UTF-8' ) );
	}

	/**
	 * Highlighted excerpt around the first match (start of the text when
	 * nothing matches).
	 *
	 * @param string   $text   Plain text.
	 * @param string[] $terms  Normalized terms.
	 * @param int      $length Excerpt length in characters.
	 */
	public static function snippet( string $text, array $terms, int $length = 160 ): string {
		$total = mb_strlen( $text, 'UTF-8' );
		if ( 0 === $total ) {
			return '';
		}

		$ranges = self::ranges( Normalizer::fold( $text ), $terms );
		$first  = array() !== $ranges ? $ranges[0][0] : 0;
		$start  = max( 0, $first - (int) floor( $length / 3 ) );
		$start  = min( $start, max( 0, $total - $length ) );

		// Start and end on word boundaries.
		if ( $start > 0 ) {
			$space = mb_strpos( $text, ' ', $start, 'UTF-8' );
			$start = ( false !== $space && $space < $first ) ? $space + 1 : $start;
		}
		$excerpt = mb_substr( $text, $start, $length, 'UTF-8' );
		$cut     = $start + mb_strlen( $excerpt, 'UTF-8' ) < $total;
		if ( $cut ) {
			$space   = mb_strrpos( $excerpt, ' ', 0, 'UTF-8' );
			$excerpt = false !== $space && $space > $length / 2 ? mb_substr( $excerpt, 0, $space, 'UTF-8' ) : $excerpt;
		}

		return ( $start > 0 ? '… ' : '' ) . self::highlight( $excerpt, $terms ) . ( $cut ? ' …' : '' );
	}

	/**
	 * Merged [start, end) character ranges of the terms in folded text.
	 *
	 * @param string   $folded Folded text.
	 * @param string[] $terms  Normalized terms.
	 * @return array<int, array{0: int, 1: int}>
	 */
	private static function ranges( string $folded, array $terms ): array {
		$ranges = array();
		foreach ( $terms as $term ) {
			$len = mb_strlen( (string) $term, 'UTF-8' );
			if ( 0 === $len ) {
				continue;
			}
			$offset = 0;
			while ( false !== ( $found = mb_strpos( $folded, (string) $term, $offset, 'UTF-8' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				$ranges[] = array( $found, $found + $len );
				$offset   = $found + $len;
				if ( count( $ranges ) > 200 ) {
					break 2;
				}
			}
		}

		usort( $ranges, static fn( array $a, array $b ): int => $a[0] <=> $b[0] );

		$merged = array();
		foreach ( $ranges as $range ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $range[0] <= $merged[ $last ][1] ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $range[1] );
			} else {
				$merged[] = $range;
			}
		}

		return $merged;
	}
}
