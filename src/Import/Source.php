<?php
/**
 * Import source files: a WXR export, optionally in a .zip with a docs index.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Import;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Accepts:
 * - a .xml WXR export (BetterDocs → Export, or Tools → Export of the docs);
 * - a .zip with one .xml export and optionally one .csv docs index
 *   (columns id, modified or modified_gmt, link: tools/discovery output,
 *   or `wp post list --post_type=docs --fields=ID,post_modified_gmt,url
 *   --format=csv` on the old site), which brings the modification dates
 *   and old addresses the export lacks.
 * ZIP entries are extracted under names chosen here (no paths from the
 * archive), only .xml and .csv, at most 64 MB each.
 */
final class Source {

	private const MAX_BYTES = 67108864;

	/**
	 * WXR file.
	 *
	 * @var string
	 */
	public string $xml = '';

	/**
	 * Docs index CSV ('' = none).
	 *
	 * @var string
	 */
	public string $csv = '';

	/**
	 * Opens a file (.xml, .zip). Extracted files go to $dir.
	 *
	 * @param string $file Path.
	 * @param string $dir  Work directory for .zip contents.
	 * @param string $csv  Separate docs index CSV ('' = none).
	 * @throws RuntimeException On unsupported or unreadable files.
	 */
	public static function open( string $file, string $dir, string $csv = '' ): self {
		$source = new self();
		if ( ! is_readable( $file ) ) {
			throw new RuntimeException( 'The import file cannot be read.' );
		}

		$head = (string) file_get_contents( $file, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file signature.
		if ( "PK\x03\x04" === $head ) {
			$source->extract( $file, $dir );
		} else {
			$source->xml = $file;
		}
		if ( '' !== $csv ) {
			$source->csv = $csv;
		}
		if ( '' === $source->xml ) {
			throw new RuntimeException( 'No WordPress export (.xml) found in the file.' );
		}

		return $source;
	}

	/**
	 * Extracts the .xml and .csv of a ZIP.
	 *
	 * @param string $file ZIP path.
	 * @param string $dir  Target directory.
	 * @throws RuntimeException When ZIP is not supported or invalid.
	 */
	private function extract( string $file, string $dir ): void {
		if ( ! class_exists( '\ZipArchive' ) ) {
			throw new RuntimeException( 'ZIP files are not supported on this server: upload the .xml export.' );
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file ) ) {
			throw new RuntimeException( 'The ZIP file cannot be opened.' );
		}
		wp_mkdir_p( $dir );

		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive property.
			$stat = $zip->statIndex( $i );
			$name = is_array( $stat ) ? (string) $stat['name'] : '';
			$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'xml', 'csv' ), true ) || (int) $stat['size'] > self::MAX_BYTES || str_starts_with( basename( $name ), '.' ) ) {
				continue;
			}
			if ( ( 'xml' === $ext && '' !== $this->xml ) || ( 'csv' === $ext && '' !== $this->csv ) ) {
				continue;
			}
			$target = trailingslashit( $dir ) . ( 'xml' === $ext ? 'export.xml' : 'docs-index.csv' );
			$stream = $zip->getStream( $name );
			if ( false === $stream ) {
				continue;
			}
			$out = fopen( $target, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the entry.
			stream_copy_to_stream( $stream, $out, self::MAX_BYTES );
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			if ( 'xml' === $ext ) {
				$this->xml = $target;
			} else {
				$this->csv = $target;
			}
		}
		$zip->close();
	}

	/**
	 * Docs index: old id => ['modified' => GMT date, 'link' => old URL].
	 *
	 * @return array{modified: array<int, string>, links: array<int, string>}
	 */
	public function index(): array {
		$out = array(
			'modified' => array(),
			'links'    => array(),
		);
		if ( '' === $this->csv || ! is_readable( $this->csv ) ) {
			return $out;
		}

		$handle = fopen( $this->csv, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- local CSV.
		$header = $handle ? fgetcsv( $handle ) : false;
		if ( ! is_array( $header ) ) {
			return $out;
		}
		$header = array_map( static fn( $h ) => strtolower( trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) ) ), $header );
		// `wp post list --fields=ID,post_modified_gmt,url --format=csv` on the old site works as is.
		$aliases = array(
			'post_modified_gmt' => 'modified_gmt',
			'post_modified'     => 'modified',
			'url'               => 'link',
			'permalink'         => 'link',
		);
		$header  = array_map( static fn( string $h ): string => in_array( $aliases[ $h ] ?? '', $header, true ) ? $h : ( $aliases[ $h ] ?? $h ), $header );
		while ( ( $row = fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$data = array_combine( $header, array_pad( array_slice( $row, 0, count( $header ) ), count( $header ), '' ) );
			$id   = (int) ( $data['id'] ?? 0 );
			if ( $id <= 0 ) {
				continue;
			}
			$gmt = '';
			if ( ! empty( $data['modified_gmt'] ) ) {
				$gmt = self::date( (string) $data['modified_gmt'] );
			} elseif ( ! empty( $data['modified'] ) ) {
				$local = self::date( (string) $data['modified'] );
				$gmt   = '' !== $local ? get_gmt_from_date( $local ) : '';
			}
			if ( '' !== $gmt ) {
				$out['modified'][ $id ] = $gmt;
			}
			if ( ! empty( $data['link'] ) ) {
				$out['links'][ $id ] = esc_url_raw( (string) $data['link'] );
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $out;
	}

	/**
	 * "2026-02-12T01:40:09" / "2026-02-12 01:40:09" → "Y-m-d H:i:s" ('' when invalid).
	 *
	 * @param string $value Date.
	 */
	private static function date( string $value ): string {
		$value = str_replace( 'T', ' ', trim( $value ) );

		return (bool) preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ? $value : '';
	}
}
