<?php
/**
 * WP-CLI: wp fx-docs demo seed|reset|urls
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Demo\Seeder;
use RuntimeException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the demo database: 2 knowledge bases, 10 categories, 11 docs and
 * 1 tag that cover the routing and template edge cases. Objects are marked with `_fx_docs_demo`;
 * nothing else is ever touched.
 */
final class DemoCommand {

	/**
	 * Seeder.
	 *
	 * @var Seeder
	 */
	private Seeder $seeder;

	/**
	 * Constructor.
	 *
	 * @param Seeder $seeder Seeder.
	 */
	public function __construct( Seeder $seeder ) {
		$this->seeder = $seeder;
	}

	/**
	 * Creates or updates the demo database (idempotent).
	 *
	 * Stops without writing anything when a demo slug (e.g. `kezikonyv`,
	 * `panel`) is already used by real content.
	 *
	 * ## OPTIONS
	 *
	 * [--reset]
	 * : Remove the existing demo objects first.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs demo seed
	 *     wp fx-docs demo seed --reset
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function seed( array $args, array $assoc_args ): void {
		if ( isset( $assoc_args['reset'] ) ) {
			$this->report( 'Removed', $this->seeder->reset() );
		}

		try {
			$counts = $this->seeder->seed();
		} catch ( RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
		}

		$this->report( 'Seeded', $counts );
		WP_CLI::success( 'Demo database ready. Expected URLs: wp fx-docs demo urls' );
	}

	/**
	 * Removes every demo object (docs, categories, knowledge bases, files).
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs demo reset --yes
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function reset( array $args, array $assoc_args ): void {
		WP_CLI::confirm( 'Delete all demo docs, categories, knowledge bases and demo files?', $assoc_args );
		$this->report( 'Removed', $this->seeder->reset() );
		WP_CLI::success( 'Demo database removed.' );
	}

	/**
	 * Lists the demo URL checks: canonical URLs (200), redirects (301) and
	 * missing pages (404). `wp fx-docs parity --demo` requests them.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs demo urls
	 *     wp fx-docs demo urls --format=csv > demo-urls.csv
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function urls( array $args, array $assoc_args ): void {
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', Seeder::expected_urls(), array( 'type', 'slug', 'path', 'status', 'target', 'case' ) );
	}

	/**
	 * Prints counts.
	 *
	 * @param string             $verb   Prefix.
	 * @param array<string, int> $counts Counts by type.
	 */
	private function report( string $verb, array $counts ): void {
		$parts = array();
		foreach ( $counts as $type => $count ) {
			$parts[] = "$count " . str_replace( '_', ' ', $type );
		}
		WP_CLI::log( $verb . ': ' . implode( ', ', $parts ) . '.' );
	}
}
