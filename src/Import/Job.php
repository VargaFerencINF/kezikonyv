<?php
/**
 * The import uploaded on Docs → Import, between its steps.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Import;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are printed (Docs → Import, WP-CLI).

/**
 * One pending import at a time (option `fx_docs_import_job`): the uploaded
 * export (and docs index) in `wp-content/uploads/fx-docs-import/{token}/`
 * under random names (directory listing off, deny rules for Apache / IIS),
 * the chosen options and the user. Removed after the import, on cancel and
 * after a day.
 */
final class Job {

	public const OPTION = 'fx_docs_import_job';

	private const DIR     = 'fx-docs-import';
	private const MAX_AGE = DAY_IN_SECONDS;

	/**
	 * Job data, null when none.
	 *
	 * @return array{token: string, xml: string, csv: string, name: string, created: int, user: int, options: array<string, mixed>}|null
	 */
	public static function current(): ?array {
		$job = get_option( self::OPTION );
		if ( ! is_array( $job ) || empty( $job['token'] ) || empty( $job['xml'] ) ) {
			return null;
		}
		if ( (int) ( $job['created'] ?? 0 ) < time() - self::MAX_AGE || ! is_readable( (string) $job['xml'] ) ) {
			self::delete();
			return null;
		}

		return $job;
	}

	/**
	 * Stores an uploaded export (and optional docs index CSV).
	 *
	 * @param array<string, mixed>      $file    $_FILES entry of the export (.xml / .zip).
	 * @param array<string, mixed>|null $csv     $_FILES entry of the docs index (.csv) or null.
	 * @param array<string, mixed>      $options Import options (mode, media, author).
	 * @throws RuntimeException On invalid uploads.
	 */
	public static function create( array $file, ?array $csv, array $options ): void {
		self::delete();

		$export = self::check( $file, array( 'xml', 'zip' ) );
		$index  = null !== $csv && UPLOAD_ERR_NO_FILE !== (int) ( $csv['error'] ?? UPLOAD_ERR_NO_FILE ) ? self::check( $csv, array( 'csv' ) ) : '';

		$token = strtolower( wp_generate_password( 24, false ) );
		$dir   = self::base() . $token;
		if ( ! wp_mkdir_p( $dir ) ) {
			throw new RuntimeException( __( 'The upload folder cannot be written.', 'flexium-docs' ) );
		}

		$target = $dir . '/upload.' . $export;
		if ( ! self::move( (string) $file['tmp_name'], $target ) ) {
			self::remove( $dir );
			throw new RuntimeException( __( 'The uploaded file cannot be saved.', 'flexium-docs' ) );
		}
		$csv_path = '';
		if ( '' !== $index ) {
			$csv_path = $dir . '/upload-index.csv';
			if ( ! self::move( (string) $csv['tmp_name'], $csv_path ) ) {
				self::remove( $dir );
				throw new RuntimeException( __( 'The uploaded file cannot be saved.', 'flexium-docs' ) );
			}
		}

		try {
			$source = Source::open( $target, $dir, $csv_path );
			( new WxrReader( $source->xml ) )->site();
		} catch ( RuntimeException $e ) {
			self::remove( $dir );
			throw $e;
		}

		update_option(
			self::OPTION,
			array(
				'token'   => $token,
				'xml'     => $source->xml,
				'csv'     => $source->csv,
				'name'    => sanitize_file_name( (string) $file['name'] ),
				'created' => time(),
				'user'    => get_current_user_id(),
				'options' => array(
					'mode'   => 'sync' === ( $options['mode'] ?? '' ) ? 'sync' : 'merge',
					'media'  => 'local' === ( $options['media'] ?? '' ) ? 'local' : 'keep',
					'author' => absint( $options['author'] ?? 0 ),
				),
			),
			false
		);
	}

	/**
	 * Reader and importer options of the current job.
	 *
	 * @param bool $force Overwrite local edits.
	 * @return array{reader: WxrReader, options: array<string, mixed>, index: array<string, mixed>}|null
	 */
	public static function load( bool $force = false ): ?array {
		$job = self::current();
		if ( null === $job ) {
			return null;
		}
		$source      = new Source();
		$source->xml = (string) $job['xml'];
		$source->csv = (string) $job['csv'];
		$index       = $source->index();

		return array(
			'reader'  => new WxrReader( $source->xml ),
			'index'   => $index,
			'options' => array(
				'mode'     => (string) ( $job['options']['mode'] ?? 'merge' ),
				'force'    => $force,
				'media'    => (string) ( $job['options']['media'] ?? 'keep' ),
				'author'   => (int) ( $job['options']['author'] ?? 0 ),
				'modified' => $index['modified'],
				'links'    => $index['links'],
			),
		);
	}

	/**
	 * Removes the job and its files.
	 */
	public static function delete(): void {
		$job = get_option( self::OPTION );
		delete_option( self::OPTION );
		if ( is_array( $job ) && ! empty( $job['token'] ) && preg_match( '/^[a-z0-9]+$/', (string) $job['token'] ) ) {
			self::remove( self::base() . $job['token'] );
		}
	}

	/**
	 * Base folder with deny rules (trailing slash).
	 */
	private static function base(): string {
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( (string) $uploads['basedir'] ) . self::DIR . '/';
		if ( wp_mkdir_p( $base ) ) {
			$files = array(
				'index.php'  => "<?php\n// Silence is golden.\n",
				'.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
				'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			);
			foreach ( $files as $name => $content ) {
				if ( ! file_exists( $base . $name ) ) {
					file_put_contents( $base . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protection files of our own folder.
				}
			}
		}

		return $base;
	}

	/**
	 * Validates an upload; returns its extension.
	 *
	 * @param array<string, mixed> $file    $_FILES entry.
	 * @param string[]             $allowed Extensions.
	 * @throws RuntimeException On errors.
	 */
	private static function check( array $file, array $allowed ): string {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			throw new RuntimeException( __( 'The file is larger than the upload limit of the server: put it in a .zip, or use the WP-CLI command.', 'flexium-docs' ) );
		}
		if ( UPLOAD_ERR_OK !== $error || empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			throw new RuntimeException( __( 'No file was uploaded.', 'flexium-docs' ) );
		}
		$ext = strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, $allowed, true ) ) {
			/* translators: %s: allowed extensions. */
			throw new RuntimeException( sprintf( __( 'Allowed file types: %s.', 'flexium-docs' ), implode( ', ', $allowed ) ) );
		}

		return $ext;
	}

	/**
	 * Moves an uploaded file (non-public permissions).
	 *
	 * @param string $from Temporary file.
	 * @param string $to   Target.
	 */
	private static function move( string $from, string $to ): bool {
		if ( ! @move_uploaded_file( $from, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- failure is reported to the user.
			return false;
		}
		chmod( $to, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- private upload.

		return true;
	}

	/**
	 * Removes a job folder (only inside the base folder).
	 *
	 * @param string $dir Folder.
	 */
	private static function remove( string $dir ): void {
		$base = self::base();
		if ( ! str_starts_with( $dir, $base ) || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( trailingslashit( $dir ) . '*' ) as $file ) {
			if ( is_file( (string) $file ) ) {
				wp_delete_file( (string) $file );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own empty folder.
	}
}
