<?php
/**
 * WP-CLI: wp fx-docs search
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Search\Engine;
use Flexium\Docs\Search\Log;
use WP_CLI;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Searches the docs like the front end does, or lists the search log.
 */
final class SearchCommand {

	/**
	 * Search engine.
	 *
	 * @var Engine
	 */
	private Engine $engine;

	/**
	 * Search log.
	 *
	 * @var Log
	 */
	private Log $log;

	/**
	 * Constructor.
	 *
	 * @param Engine $engine Search engine.
	 * @param Log    $log    Search log.
	 */
	public function __construct( Engine $engine, Log $log ) {
		$this->engine = $engine;
		$this->log    = $log;
	}

	/**
	 * Searches the docs (ranked like the live search; not logged).
	 *
	 * ## OPTIONS
	 *
	 * <query>
	 * : Search text.
	 *
	 * [--kb=<slug>]
	 * : Only this knowledge base. Default: every KB.
	 *
	 * [--limit=<n>]
	 * : Max results.
	 * ---
	 * default: 10
	 * ---
	 *
	 * [--format=<format>]
	 * : table, csv or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs search zarolas --kb=kezikonyv
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$kb = null;
		if ( ! empty( $assoc_args['kb'] ) ) {
			$kb = get_term_by( 'slug', (string) $assoc_args['kb'], \Flexium\Docs\Content\Taxonomies::KB );
			if ( ! $kb instanceof WP_Term ) {
				WP_CLI::error( 'Unknown knowledge base: ' . $assoc_args['kb'] );
			}
		}

		$start  = microtime( true );
		$result = $this->engine->search( (string) ( $args[0] ?? '' ), $kb, (int) ( $assoc_args['limit'] ?? 10 ) );
		$time   = microtime( true ) - $start;

		$rows = array();
		foreach ( $result['results'] as $rank => $item ) {
			$rows[] = array(
				'rank'  => $rank + 1,
				'id'    => $item['id'],
				'title' => $item['title'],
				'kb'    => $item['kb'],
				'path'  => implode( ' › ', (array) $item['path'] ),
			);
		}

		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'rank', 'id', 'title', 'kb', 'path' ) );
		if ( 'json' !== ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::log( sprintf( '%d of %d results for "%s" in %.1f ms.', count( $rows ), $result['total'], $result['normalized'], $time * 1000 ) );
		}
	}

	/**
	 * Lists the most frequent searches of the last days.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<n>]
	 * : Days back.
	 * ---
	 * default: 30
	 * ---
	 *
	 * [--zero-results]
	 * : Only searches without results.
	 *
	 * [--limit=<n>]
	 * : Rows.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : table, csv or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function log( array $args, array $assoc_args ): void {
		$rows = $this->log->top( (int) ( $assoc_args['days'] ?? 30 ), ! empty( $assoc_args['zero-results'] ), (int) ( $assoc_args['limit'] ?? 20 ) );

		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'query_norm', 'kb_id', 'searches', 'results' ) );
	}
}
