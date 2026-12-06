<?php
/**
 * WP-CLI: wp fx-docs health.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Health\Checker;
use WP_CLI;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Link and content check of every doc (same as Docs → Check → Check now).
 */
final class HealthCommand {

	/**
	 * Checker.
	 *
	 * @var Checker
	 */
	private Checker $checker;

	/**
	 * Constructor.
	 *
	 * @param Checker $checker Checker.
	 */
	public function __construct( Checker $checker ) {
		$this->checker = $checker;
	}

	/**
	 * Checks every doc and lists the findings.
	 *
	 * ## OPTIONS
	 *
	 * [--fix]
	 * : Also rewrite links to old or test addresses to the canonical address.
	 *
	 * [--severity=<severity>]
	 * : Only error, warning or notice.
	 *
	 * [--format=<format>]
	 * : table, csv, json or count.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs health --severity=error
	 *     wp fx-docs health --fix --format=csv > health.csv
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function __invoke( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$fixed = 0;
		if ( isset( $assoc_args['fix'] ) ) {
			foreach ( $this->checker->doc_ids() as $id ) {
				$doc = get_post( $id );
				if ( $doc instanceof WP_Post ) {
					$fixed += $this->checker->fix( $doc );
				}
			}
		}
		$totals   = $this->checker->run_all();
		$severity = (string) ( $assoc_args['severity'] ?? '' );
		$labels   = Checker::labels();
		$rows     = array();
		foreach ( $this->checker->doc_ids() as $id ) {
			foreach ( Checker::visible( (array) get_post_meta( $id, Checker::META, true ), $id ) as $finding ) {
				if ( '' !== $severity && $finding['severity'] !== $severity ) {
					continue;
				}
				$rows[] = array(
					'doc'      => $id,
					'title'    => get_the_title( $id ),
					'severity' => $finding['severity'],
					'problem'  => $labels[ $finding['code'] ][1] ?? $finding['code'],
					'detail'   => $finding['detail'],
				);
			}
		}

		$format = (string) ( $assoc_args['format'] ?? 'table' );
		if ( 'count' === $format ) {
			WP_CLI::line( (string) count( $rows ) );
			return;
		}
		if ( array() !== $rows ) {
			WP_CLI\Utils\format_items( $format, $rows, array( 'doc', 'title', 'severity', 'problem', 'detail' ) );
		}
		if ( 'table' === $format ) {
			if ( $fixed > 0 ) {
				WP_CLI::log( sprintf( '%d links rewritten to the canonical address.', $fixed ) );
			}
			WP_CLI::success( sprintf( '%d docs checked: %d errors, %d warnings, %d suggestions.', $totals['docs'], $totals['error'], $totals['warning'], $totals['notice'] ) );
		}
	}
}
