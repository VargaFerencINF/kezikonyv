<?php
/**
 * WP-CLI: wp fx-docs import-betterdocs, wp fx-docs import-redirects, wp fx-docs reset-content
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Import\ContentReset;
use Flexium\Docs\Import\Importer;
use Flexium\Docs\Import\Source;
use Flexium\Docs\Import\WxrReader;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Imports a BetterDocs export and builds the old → new URL checks.
 */
final class ImportCommand {

	/**
	 * Importer.
	 *
	 * @var Importer
	 */
	private Importer $importer;

	/**
	 * Constructor.
	 *
	 * @param Importer $importer Importer.
	 */
	public function __construct( Importer $importer ) {
		$this->importer = $importer;
	}

	/**
	 * Imports a BetterDocs export (.xml, or .zip with the .xml and a docs index CSV).
	 *
	 * Re-running it adds what is new (--mode=merge, default: existing
	 * categories, their order and the places of existing docs stay as built
	 * here) and updates the text of changed docs; docs edited on this site
	 * after their import are skipped unless --force.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Export file (.xml or .zip).
	 *
	 * [--docs-index=<csv>]
	 * : CSV with id, modified (or modified_gmt) and link columns (e.g.
	 * docs/discovery-data/docs-index.csv): real modification dates and old
	 * addresses.
	 *
	 * [--dry-run]
	 * : Only report what would happen.
	 *
	 * [--mode=<mode>]
	 * : merge: add new terms and docs, keep the structure built here; sync:
	 * the export also sets names, parents, order and doc categories again.
	 * ---
	 * default: merge
	 * options:
	 *   - merge
	 *   - sync
	 * ---
	 *
	 * [--force]
	 * : Also overwrite docs edited on this site after their import.
	 *
	 * [--media=<mode>]
	 * : Image addresses of the old site: keep them, or point them to this
	 * site's uploads when the file exists here (uploads copied first).
	 * ---
	 * default: keep
	 * options:
	 *   - keep
	 *   - local
	 * ---
	 *
	 * [--author=<login>]
	 * : Author of docs whose author login does not exist here (default: the
	 * first administrator).
	 *
	 * [--batch=<n>]
	 * : Docs per step.
	 * ---
	 * default: 25
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs import-betterdocs betterdocs.xml --docs-index=docs-index.csv --dry-run
	 *     wp fx-docs import-betterdocs betterdocs.xml --docs-index=docs-index.csv
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function import( array $args, array $assoc_args ): void {
		$dir = trailingslashit( get_temp_dir() ) . 'fx-docs-import-' . wp_generate_password( 8, false );
		// The extracted export is personal data: remove it when the command
		// ends, also after WP_CLI::error() (which exits, so no finally).
		register_shutdown_function( array( self::class, 'remove_dir' ), $dir );
		try {
			$source = Source::open( (string) $args[0], $dir, (string) ( $assoc_args['docs-index'] ?? '' ) );
			$reader = new WxrReader( $source->xml );
			$index  = $source->index();
		} catch ( \RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
			return;
		}

		$options = array(
			'mode'     => 'sync' === ( $assoc_args['mode'] ?? 'merge' ) ? 'sync' : 'merge',
			'force'    => isset( $assoc_args['force'] ),
			'media'    => 'local' === ( $assoc_args['media'] ?? 'keep' ) ? 'local' : 'keep',
			'modified' => $index['modified'],
			'links'    => $index['links'],
			'author'   => $this->author( (string) ( $assoc_args['author'] ?? '' ) ),
			'batch'    => max( 1, (int) ( $assoc_args['batch'] ?? Importer::BATCH ) ),
		);

		try {
			$plan = $this->importer->plan( $reader, $options );
		} catch ( \RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
			return;
		}
		$this->print_plan( $plan, $index );

		if ( isset( $assoc_args['dry-run'] ) ) {
			WP_CLI::success( 'Dry run: nothing was written.' );
			return;
		}

		$cursor = 'terms';
		$total  = array();
		$start  = microtime( true );
		while ( 'done' !== $cursor ) {
			$step = $this->importer->run( $reader, $options, $cursor );
			if ( is_wp_error( $step ) ) {
				WP_CLI::error( $step->get_error_message() );
				return;
			}
			foreach ( $step['stats'] as $key => $count ) {
				$total[ $key ] = ( $total[ $key ] ?? 0 ) + (int) $count;
			}
			WP_CLI::log( sprintf( '  %-10s → %s', $cursor, $step['cursor'] ) );
			$cursor = $step['cursor'];
		}

		ksort( $total );
		foreach ( $total as $key => $count ) {
			WP_CLI::log( sprintf( '  %-28s %d', $key, $count ) );
		}
		WP_CLI::success( sprintf( 'Import finished in %.1f s.', microtime( true ) - $start ) );
	}

	/**
	 * Removes all docs content of this plugin for a fresh import.
	 *
	 * Deletes every doc (all statuses, trash and revisions), category, tag
	 * and knowledge base of Flexium Docs with their settings (home page
	 * tabs, icons, order), the statistics, the search log and index and the
	 * import state. Kept: the plugin settings, the synonym dictionary, the
	 * media library and all BetterDocs data.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only count what would be removed.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs reset-content --dry-run
	 *     wp fx-docs reset-content --yes
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function reset( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$counts = ContentReset::counts();
		WP_CLI::line( sprintf( 'Docs: %d, categories: %d, tags: %d, knowledge bases: %d.', $counts['docs'], $counts['categories'], $counts['tags'], $counts['knowledge_bases'] ) );
		if ( isset( $assoc_args['dry-run'] ) ) {
			WP_CLI::success( 'Dry run: nothing was removed.' );
			return;
		}
		WP_CLI::confirm( 'Remove all of these for good (BetterDocs data is not touched)?', $assoc_args );
		$removed = ContentReset::run();
		WP_CLI::success( sprintf( 'Removed %d docs, %d categories, %d tags, %d knowledge bases, the statistics and the search index.', $removed['docs'], $removed['categories'], $removed['tags'], $removed['knowledge_bases'] ) );
	}

	/**
	 * Builds the old → new URL checks of an imported export for `wp fx-docs parity`.
	 *
	 * Reads an old-site URL inventory (docs/url-inventory.csv: url, path,
	 * type, object_id) and writes path, status, target rows: every old doc
	 * and category address must answer 200 (same address) or 301 to the new
	 * address of the imported object.
	 *
	 * ## OPTIONS
	 *
	 * --inventory=<csv>
	 * : Old-site URL inventory.
	 *
	 * --source=<url>
	 * : Base URL of the exported site (e.g. https://flexium.hu/).
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs import-redirects --inventory=docs/url-inventory.csv --source=https://flexium.hu/ > checks.csv
	 *     wp fx-docs parity --csv=checks.csv
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function redirects( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$file = (string) ( $assoc_args['inventory'] ?? '' );
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( 'Inventory CSV not found.' );
		}
		$source   = (string) $assoc_args['source'];
		$post_map = $this->importer->post_map( $source );
		$term_map = $this->importer->term_map( $source );

		$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$header = fgetcsv( $handle );
		$out    = fopen( 'php://stdout', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'path', 'status', 'target' ) );
		$missing = 0;
		while ( ( $row = fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$data = array_combine( $header, array_pad( $row, count( $header ), '' ) );
			$path = (string) $data['path'];
			$id   = (int) $data['object_id'];
			$new  = '';
			switch ( $data['type'] ) {
				case 'doc':
					$new = isset( $post_map[ $id ] ) ? (string) get_permalink( $post_map[ $id ] ) : '';
					break;
				case 'category':
				case 'kb_home':
				case 'kb_home_paged':
					$link = isset( $term_map[ $id ] ) ? get_term_link( $term_map[ $id ] ) : '';
					$new  = is_string( $link ) ? $link : '';
					break;
				case 'docs_root':
					$new = (string) get_post_type_archive_link( \Flexium\Docs\Content\PostTypes::POST_TYPE );
					break;
				default:
					continue 2;
			}
			if ( '' === $new ) {
				++$missing;
				continue;
			}
			$new_path = (string) wp_parse_url( $new, PHP_URL_PATH );
			fputcsv( $out, $new_path === $path ? array( $path, 200, '' ) : array( $path, 301, $new_path ) );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( $missing > 0 ) {
			WP_CLI::warning( sprintf( '%d inventory objects are not imported.', $missing ) );
		}
	}

	/**
	 * Prints the dry-run report.
	 *
	 * @param array<string, mixed> $plan  Report.
	 * @param array<string, mixed> $index Docs index.
	 */
	private function print_plan( array $plan, array $index ): void {
		WP_CLI::log( 'Source: ' . $plan['source'] . ' (mode: ' . ( $plan['mode'] ?? 'merge' ) . ')' );
		foreach ( (array) $plan['terms'] as $taxonomy => $counts ) {
			WP_CLI::log( sprintf( '  %-18s create %d, update %d, keep %d', $taxonomy, $counts['create'] ?? 0, $counts['update'] ?? 0, $counts['keep'] ?? 0 ) );
		}
		WP_CLI::log( sprintf( '  %-18s create %d, update %d, unchanged %d, conflict %d', 'docs', $plan['docs']['create'], $plan['docs']['update'], $plan['docs']['unchanged'], $plan['docs']['conflict'] ) );
		foreach ( (array) $plan['skipped'] as $type => $count ) {
			WP_CLI::log( sprintf( '  %-18s skipped %d (not imported)', $type, $count ) );
		}
		WP_CLI::log( sprintf( '  links to rewrite: %d, images in the docs: %d, dates from the docs index: %d', $plan['links'], $plan['images'], count( (array) $index['modified'] ) ) );
		WP_CLI::log( sprintf( '  category icons and header images found on this site: %d', (int) ( $plan['term_images'] ?? 0 ) ) );
		if ( 'local' === ( $plan['media_mode'] ?? '' ) ) {
			WP_CLI::log( sprintf( '  image addresses found in this site\'s uploads: %d', $plan['media'] ) );
		}
		foreach ( (array) $plan['warnings'] as $warning ) {
			WP_CLI::warning( $warning );
		}
	}

	/**
	 * Fallback author id.
	 *
	 * @param string $login Login ('' = first administrator).
	 */
	private function author( string $login ): int {
		if ( '' !== $login ) {
			$user = get_user_by( 'login', $login );
			if ( ! $user ) {
				WP_CLI::error( 'Unknown user: ' . $login );
			}
			return (int) $user->ID;
		}
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			)
		);

		return array() !== $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Removes the temporary folder of an extracted .zip export.
	 *
	 * @param string $dir Folder (inside the temp folder, fx-docs-import-*).
	 */
	public static function remove_dir( string $dir ): void {
		if ( ! str_starts_with( basename( $dir ), 'fx-docs-import-' ) || ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own temp folder.
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own temp folder.
	}
}
