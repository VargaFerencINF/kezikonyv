<?php
/**
 * Synonym dictionary of the docs search.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Search;

use Flexium\Docs\Content\Taxonomies;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Groups of equal search words ("számla, bizonylat, invoice"), global or per
 * knowledge base, two-way (every word finds the others) or one-way (the
 * first word also finds the others, not the other way round).
 *
 * - Stored in the option `fx_docs_synonyms` (list of groups: id, kb term id
 *   or 0, oneway, terms as typed); the last versions in
 *   `fx_docs_synonyms_history` (restore).
 * - Search: a query word matches a group word when it equals it or starts
 *   with it (Hungarian suffixes: "számlát" → "számla"; group words of 4+
 *   letters); the whole query matches multi-word group words. The engine
 *   then also accepts the other words of the group (`expand()`).
 * - Exchange format (Excel and AI): CSV with `id;kb;direction;terms`
 *   (kb = slug or `*`, direction `=` two-way / `>` one-way, terms separated
 *   by `|`); the AI package wraps it with a Hungarian task and context.
 */
final class Synonyms {

	public const OPTION = 'fx_docs_synonyms';

	public const HISTORY_OPTION = 'fx_docs_synonyms_history';

	public const HISTORY_SIZE = 5;

	/**
	 * Request memo of the groups.
	 *
	 * @var array<int, array{id: string, kb: int, oneway: bool, terms: string[]}>|null
	 */
	private static ?array $groups = null;

	/**
	 * All groups.
	 *
	 * @return array<int, array{id: string, kb: int, oneway: bool, terms: string[]}>
	 */
	public static function groups(): array {
		if ( null === self::$groups ) {
			self::$groups = self::clean( (array) get_option( self::OPTION, array() ) );
		}

		return self::$groups;
	}

	/**
	 * Version of the dictionary (part of the search cache key).
	 */
	public static function version(): string {
		return substr( md5( (string) wp_json_encode( self::groups() ) ), 0, 8 );
	}

	/**
	 * Saves the groups; the previous version goes to the history.
	 *
	 * @param array<int, array<string, mixed>> $groups Groups.
	 * @param string                           $note   History note (save, import, restore).
	 * @return int Number of groups saved.
	 */
	public static function save( array $groups, string $note = 'save' ): int {
		$clean = self::clean( $groups );
		$old   = self::groups();
		if ( $clean === $old ) {
			return count( $clean );
		}

		$history = (array) get_option( self::HISTORY_OPTION, array() );
		array_unshift(
			$history,
			array(
				'time'   => time(),
				'user'   => get_current_user_id(),
				'note'   => sanitize_key( $note ),
				'groups' => $old,
			)
		);
		update_option( self::HISTORY_OPTION, array_slice( $history, 0, self::HISTORY_SIZE ), false );
		update_option( self::OPTION, $clean, false );
		self::$groups = null;

		/**
		 * Fires after the synonym dictionary changed.
		 *
		 * @param array<int, array<string, mixed>> $groups New groups.
		 * @param string                           $note   save, import or restore.
		 */
		do_action( 'fx_docs_synonyms_saved', $clean, $note );

		return count( $clean );
	}

	/**
	 * Earlier versions (newest first).
	 *
	 * @return array<int, array{time: int, user: int, note: string, groups: array}>
	 */
	public static function history(): array {
		return array_values( array_filter( (array) get_option( self::HISTORY_OPTION, array() ), 'is_array' ) );
	}

	/**
	 * Restores an earlier version (the current one goes to the history).
	 *
	 * @param int $index History index.
	 */
	public static function restore( int $index ): bool {
		$history = self::history();
		if ( ! isset( $history[ $index ]['groups'] ) ) {
			return false;
		}
		self::save( (array) $history[ $index ]['groups'], 'restore' );

		return true;
	}

	/**
	 * Valid groups: 2+ different words, known KB, a stable id.
	 *
	 * @param array<int, mixed> $groups Raw groups.
	 * @return array<int, array{id: string, kb: int, oneway: bool, terms: string[]}>
	 */
	public static function clean( array $groups ): array {
		$clean = array();
		$ids   = array();
		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$terms = self::split_terms( $group['terms'] ?? array() );
			if ( count( $terms ) < 2 ) {
				continue;
			}
			$kb = (int) ( $group['kb'] ?? 0 );
			if ( $kb > 0 && ! get_term( $kb, Taxonomies::KB ) instanceof WP_Term ) {
				$kb = 0;
			}
			$id = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $group['id'] ?? '' ) ) );
			if ( '' === $id || isset( $ids[ $id ] ) ) {
				$id = strtolower( wp_generate_password( 6, false ) );
			}
			$ids[ $id ] = true;
			$clean[]    = array(
				'id'     => substr( $id, 0, 12 ),
				'kb'     => $kb,
				'oneway' => ! empty( $group['oneway'] ),
				'terms'  => $terms,
			);
		}

		return $clean;
	}

	/**
	 * Words of a group from a list or a "a, b | c" string: trimmed, unique
	 * by their normalized form, at most 20.
	 *
	 * @param mixed $terms Terms.
	 * @return string[]
	 */
	public static function split_terms( mixed $terms ): array {
		$list = is_array( $terms ) ? $terms : preg_split( '/[|,;\n]+/u', (string) $terms );
		$out  = array();
		$seen = array();
		foreach ( (array) $list as $term ) {
			// No leading = + - @ (a spreadsheet would run the cell as a formula).
			$term = ltrim( trim( sanitize_text_field( (string) $term ) ), "=+-@\t\r " );
			$norm = Normalizer::normalize( $term );
			if ( '' === $norm || isset( $seen[ $norm ] ) || mb_strlen( $norm, 'UTF-8' ) < 2 ) {
				continue;
			}
			$seen[ $norm ] = true;
			$out[]         = mb_substr( $term, 0, 80, 'UTF-8' );
		}

		return array_slice( $out, 0, 20 );
	}

	/**
	 * Alternatives of a query: for the whole query (phrases) and per word.
	 * When a query word matches words of several groups, only the closest
	 * (longest) group word counts: "termékdíj" uses its own group, not the
	 * group of "termék" + suffix.
	 *
	 * @param string $normalized Normalized query.
	 * @param int    $kb_id      KB scope (0 = all).
	 * @return array{phrases: string[], terms: array<string, string[]>}
	 */
	public static function expand( string $normalized, int $kb_id ): array {
		$phrases = array();
		$terms   = array();
		$found   = array();
		$words   = array_values( array_unique( array_filter( explode( ' ', $normalized ) ) ) );

		foreach ( self::groups() as $group ) {
			if ( $group['kb'] > 0 && $kb_id > 0 && $group['kb'] !== $kb_id ) {
				continue;
			}
			$norms   = array_map( array( Normalizer::class, 'normalize' ), $group['terms'] );
			$sources = $group['oneway'] ? array( $norms[0] ) : $norms;

			foreach ( $sources as $source ) {
				$others = array_values( array_diff( $norms, array( $source ) ) );
				if ( str_contains( $source, ' ' ) ) {
					if ( $normalized === $source || str_starts_with( $normalized, $source ) ) {
						$phrases = array_merge( $phrases, $others );
					}
					continue;
				}
				foreach ( $words as $word ) {
					if ( self::matches( $word, $source ) ) {
						// "számlát" also looks for the base form "számla" itself.
						$found[ $word ][ mb_strlen( $source, 'UTF-8' ) ][] = array_merge( $word === $source ? array() : array( $source ), $others );
					}
				}
			}
		}

		// Only the closest group word counts for a query word: "termékdíj" is
		// a word of its own group, so the group of "termék" (shorter, matched
		// as base + suffix) does not widen it.
		foreach ( $found as $word => $by_length ) {
			krsort( $by_length );
			$terms[ $word ] = array_values( array_unique( array_merge( ...reset( $by_length ) ) ) );
		}

		/**
		 * Filters the synonym alternatives of a search.
		 *
		 * @param array{phrases: string[], terms: array<string, string[]>} $expansion Alternatives.
		 * @param string                                                     $normalized Normalized query.
		 * @param int                                                        $kb_id      KB scope.
		 */
		return (array) apply_filters(
			'fx_docs_search_synonyms',
			array(
				'phrases' => array_values( array_unique( $phrases ) ),
				'terms'   => $terms,
			),
			$normalized,
			$kb_id
		);
	}

	/**
	 * Whether a query word matches a group word (equal, or the group word of
	 * 4+ letters plus a suffix of at most 4 letters).
	 *
	 * @param string $word   Normalized query word.
	 * @param string $source Normalized group word.
	 */
	public static function matches( string $word, string $source ): bool {
		if ( $word === $source ) {
			return true;
		}
		$length = mb_strlen( $source, 'UTF-8' );

		return $length >= 4 && str_starts_with( $word, $source ) && mb_strlen( $word, 'UTF-8' ) - $length <= 4;
	}

	/*
	 * ------------------------------------------------------------------
	 * Exchange format
	 * ------------------------------------------------------------------
	 */

	/**
	 * The dictionary as CSV (UTF-8 with BOM, `;` separated: opens in Excel).
	 *
	 * @param array<int, array<string, mixed>>|null $groups Groups (default: the saved ones).
	 * @param bool                                  $bom    Start with a byte order mark.
	 */
	public static function to_csv( ?array $groups = null, bool $bom = true ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory buffer.
		fputcsv( $handle, array( 'id', 'kb', 'direction', 'terms' ), ';' );
		foreach ( $groups ?? self::groups() as $group ) {
			fputcsv( $handle, array( $group['id'], self::kb_slug( (int) $group['kb'] ), $group['oneway'] ? '>' : '=', implode( ' | ', $group['terms'] ) ), ';' );
		}
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return ( $bom ? "\xEF\xBB\xBF" : '' ) . $csv;
	}

	/**
	 * The package for an AI assistant: task (Hungarian), context of the
	 * knowledge bases and the dictionary in the CSV format.
	 *
	 * @param array<string, mixed> $context categories (string[]), docs (string[]), missing (array of query, searches).
	 */
	public static function ai_package( array $context ): string {
		$lines   = array();
		$lines[] = '# Flexium Docs – keresési szinonimaszótár (AI-csomag)';
		$lines[] = '';
		$lines[] = '## Feladat';
		$lines[] = '';
		$lines[] = 'Egy ERP-rendszer (Flexium) magyar nyelvű dokumentációjának keresőjéhez tartozó szinonimaszótárt kell bővíteni. A felhasználók gyakran más szavakkal keresnek, mint amit a dokumentumok használnak (pl. „számla” helyett „bizonylat”, „termék” helyett „cikk”, angol szakszavak, rövidítések, elírások, köznyelvi kifejezések).';
		$lines[] = '';
		$lines[] = 'Szabályok:';
		$lines[] = '- A választ PONTOSAN a lenti CSV formátumban add vissza, egyetlen ```csv blokkban, a fejléccel együtt. Más szöveg nem kell.';
		$lines[] = '- A meglévő sorokat az `id` oszloppal együtt tartsd meg; bővítheted a szavaikat, de ne töröld őket.';
		$lines[] = '- Új csoportnál az `id` oszlop maradjon üres.';
		$lines[] = '- `kb`: `*` = minden tudásbázis, vagy a tudásbázis azonosítója (lásd lent).';
		$lines[] = '- `direction`: `=` ha a szavak kölcsönösen helyettesítik egymást; `>` ha csak az első szó keresése adja a többit is (pl. rövidítés → teljes név).';
		$lines[] = '- `terms`: a csoport szavai `|` jellel elválasztva, kisbetűvel, alapalakban (ragok nélkül). Egy csoportban 2–10 szó legyen.';
		$lines[] = '- Csak olyan szavakat adj meg, amelyek a lenti kategóriák, dokumentumcímek vagy a találat nélküli keresések alapján valóban hasznosak. Ne találj ki funkciókat.';
		$lines[] = '';
		$lines[] = '## Kontextus';
		$lines[] = '';
		$lines[] = '### Tudásbázisok';
		foreach ( (array) ( $context['kbs'] ?? array() ) as $slug => $name ) {
			$lines[] = '- `' . $slug . '`: ' . $name;
		}
		$lines[] = '';
		$lines[] = '### Kategóriák';
		foreach ( (array) ( $context['categories'] ?? array() ) as $name ) {
			$lines[] = '- ' . $name;
		}
		$lines[] = '';
		$lines[] = '### Dokumentumcímek';
		foreach ( (array) ( $context['docs'] ?? array() ) as $title ) {
			$lines[] = '- ' . $title;
		}
		$lines[] = '';
		$lines[] = '### Keresések, amelyekre nem volt találat (utolsó 90 nap)';
		$missing = (array) ( $context['missing'] ?? array() );
		if ( array() === $missing ) {
			$lines[] = '- (nincs adat)';
		}
		foreach ( $missing as $row ) {
			$lines[] = '- ' . $row['query'] . ' (' . (int) $row['searches'] . '×)';
		}
		$lines[] = '';
		$lines[] = '## A jelenlegi szótár';
		$lines[] = '';
		$lines[] = '```csv';
		$lines[] = rtrim( self::to_csv( null, false ) );
		$lines[] = '```';

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Groups from a CSV / AI answer. Takes the ```csv block when there is
	 * one, skips `#` lines, detects `;`, `,` or tab, accepts the header in
	 * any column order.
	 *
	 * @param string $text Uploaded or pasted text.
	 * @return array{groups: array<int, array<string, mixed>>, errors: string[]}
	 */
	public static function parse( string $text ): array {
		$text = str_replace( "\xEF\xBB\xBF", '', $text );
		if ( preg_match( '/```(?:csv)?\s*\n(.*?)```/su', $text, $m ) ) {
			$text = $m[1];
		}
		$lines = array_values(
			array_filter(
				preg_split( '/\R/u', $text ),
				static fn( string $line ): bool => '' !== trim( $line ) && ! str_starts_with( ltrim( $line ), '#' )
			)
		);

		$groups = array();
		$errors = array();
		if ( array() === $lines ) {
			return array(
				'groups' => array(),
				'errors' => array( __( 'The file has no rows.', 'flexium-docs' ) ),
			);
		}

		$delimiter = ';';
		foreach ( array( ';', "\t", ',' ) as $candidate ) {
			if ( str_contains( $lines[0], $candidate ) ) {
				$delimiter = $candidate;
				break;
			}
		}
		$head = array_map( static fn( $cell ): string => strtolower( trim( (string) $cell ) ), str_getcsv( $lines[0], $delimiter ) );
		$cols = array_flip( $head );
		if ( ! isset( $cols['terms'] ) ) {
			return array(
				'groups' => array(),
				'errors' => array( __( 'The header row (id;kb;direction;terms) is missing.', 'flexium-docs' ) ),
			);
		}

		foreach ( array_slice( $lines, 1 ) as $number => $line ) {
			$cells = str_getcsv( $line, $delimiter );
			$terms = self::split_terms( str_replace( ',', '|', (string) ( $cells[ $cols['terms'] ] ?? '' ) ) );
			$kb    = trim( (string) ( isset( $cols['kb'] ) ? ( $cells[ $cols['kb'] ] ?? '*' ) : '*' ) );
			$kb_id = in_array( $kb, array( '', '*' ), true ) ? 0 : self::kb_id( $kb );
			$row   = $number + 2;
			if ( count( $terms ) < 2 ) {
				/* translators: %d: row number. */
				$errors[] = sprintf( __( 'Row %d: a group needs at least two different words.', 'flexium-docs' ), $row );
				continue;
			}
			if ( null === $kb_id ) {
				/* translators: 1: row number, 2: knowledge base. */
				$errors[] = sprintf( __( 'Row %1$d: unknown knowledge base "%2$s".', 'flexium-docs' ), $row, $kb );
				continue;
			}
			$groups[] = array(
				'id'     => preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( isset( $cols['id'] ) ? ( $cells[ $cols['id'] ] ?? '' ) : '' ) ) ),
				'kb'     => $kb_id,
				'oneway' => '>' === trim( (string) ( isset( $cols['direction'] ) ? ( $cells[ $cols['direction'] ] ?? '=' ) : '=' ) ),
				'terms'  => $terms,
			);
		}

		return array(
			'groups' => $groups,
			'errors' => $errors,
		);
	}

	/**
	 * Changes an import would make.
	 *
	 * @param array<int, array<string, mixed>> $incoming Parsed groups.
	 * @param bool                             $replace  Also remove the groups missing from the file.
	 * @return array{add: array, change: array, remove: array, same: int, collisions: string[]}
	 */
	public static function diff( array $incoming, bool $replace = false ): array {
		$current = array();
		foreach ( self::groups() as $group ) {
			$current[ $group['id'] ] = $group;
		}
		$out  = array(
			'add'        => array(),
			'change'     => array(),
			'remove'     => array(),
			'same'       => 0,
			'collisions' => array(),
		);
		$seen = array();
		foreach ( $incoming as $group ) {
			$id = (string) $group['id'];
			if ( '' !== $id && isset( $current[ $id ] ) ) {
				$seen[ $id ] = true;
				$old         = $current[ $id ];
				if ( $old['kb'] === $group['kb'] && $old['oneway'] === $group['oneway'] && $old['terms'] === $group['terms'] ) {
					++$out['same'];
				} else {
					$out['change'][] = array(
						'old' => $old,
						'new' => $group,
					);
				}
				continue;
			}
			$out['add'][] = $group;
		}
		if ( $replace ) {
			foreach ( $current as $id => $group ) {
				if ( ! isset( $seen[ $id ] ) ) {
					$out['remove'][] = $group;
				}
			}
		}

		// Words that would be in two groups of the same scope.
		$owner   = array();
		$changed = array();
		foreach ( $out['change'] as $pair ) {
			$changed[ $pair['old']['id'] ] = true;
		}
		$after = array_merge( array_map( static fn( array $c ): array => $c['new'], $out['change'] ), $out['add'] );
		foreach ( $current as $id => $group ) {
			if ( ! isset( $changed[ $id ] ) && ( isset( $seen[ $id ] ) || ! $replace ) ) {
				$after[] = $group;
			}
		}
		foreach ( $after as $i => $group ) {
			foreach ( $group['terms'] as $term ) {
				$key = (int) $group['kb'] . '|' . Normalizer::normalize( $term );
				if ( isset( $owner[ $key ] ) && $owner[ $key ] !== $i ) {
					$out['collisions'][] = $term;
				}
				$owner[ $key ] = $i;
			}
		}
		$out['collisions'] = array_values( array_unique( $out['collisions'] ) );

		return $out;
	}

	/**
	 * Applies the chosen changes of a diff.
	 *
	 * @param array<string, mixed> $diff   Result of diff().
	 * @param string[]             $chosen Keys "add:N", "change:N", "remove:N".
	 * @return int Number of groups after the import.
	 */
	public static function apply( array $diff, array $chosen ): int {
		$chosen = array_flip( $chosen );
		$groups = array();
		$remove = array();
		$change = array();
		foreach ( (array) $diff['remove'] as $i => $group ) {
			if ( isset( $chosen[ 'remove:' . $i ] ) ) {
				$remove[ $group['id'] ] = true;
			}
		}
		foreach ( (array) $diff['change'] as $i => $pair ) {
			if ( isset( $chosen[ 'change:' . $i ] ) ) {
				$change[ $pair['old']['id'] ] = array_merge( $pair['new'], array( 'id' => $pair['old']['id'] ) );
			}
		}
		foreach ( self::groups() as $group ) {
			if ( isset( $remove[ $group['id'] ] ) ) {
				continue;
			}
			$groups[] = $change[ $group['id'] ] ?? $group;
		}
		foreach ( (array) $diff['add'] as $i => $group ) {
			if ( isset( $chosen[ 'add:' . $i ] ) ) {
				$groups[] = array_merge( $group, array( 'id' => '' ) );
			}
		}

		return self::save( $groups, 'import' );
	}

	/**
	 * KB slug of an id (`*` for 0 or unknown).
	 *
	 * @param int $kb_id KB id.
	 */
	public static function kb_slug( int $kb_id ): string {
		$term = $kb_id > 0 ? get_term( $kb_id, Taxonomies::KB ) : null;

		return $term instanceof WP_Term ? $term->slug : '*';
	}

	/**
	 * KB id of a slug, name or id (null = unknown).
	 *
	 * @param string $kb Slug, name or id.
	 */
	public static function kb_id( string $kb ): ?int {
		$term = ctype_digit( $kb ) ? get_term( (int) $kb, Taxonomies::KB ) : get_term_by( 'slug', sanitize_title( $kb ), Taxonomies::KB );
		if ( ! $term instanceof WP_Term ) {
			$term = get_term_by( 'name', $kb, Taxonomies::KB );
		}

		return $term instanceof WP_Term ? (int) $term->term_id : null;
	}

	/**
	 * Forgets the request memo (tests).
	 */
	public static function reset(): void {
		self::$groups = null;
	}
}
