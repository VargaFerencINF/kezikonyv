<?php
/**
 * WP-CLI: wp fx-docs parity
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Demo\DemoData;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Requests URLs over HTTP (no redirect following) and compares status code
 * and redirect target with the expectation.
 */
final class ParityCommand {

	/**
	 * Checks a list of URLs against expected status codes and redirect targets.
	 *
	 * Input is either the demo list (--demo) or a CSV with a `path` column and
	 * optional `status` (default 200) and `target` (expected Location path)
	 * columns. Every request goes to --base-url (default: home URL).
	 *
	 * ## OPTIONS
	 *
	 * [--demo]
	 * : Use the expected URLs of the demo database.
	 *
	 * [--csv=<file>]
	 * : CSV file with path[,status,target] columns.
	 *
	 * [--base-url=<url>]
	 * : Where to send the requests. Default: home_url().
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
	 * [--failures-only]
	 * : Only print failing rows.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs parity --demo
	 *     wp fx-docs parity --csv=urls.csv --base-url=https://beta.flexium.hu
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$rows = isset( $assoc_args['csv'] ) ? $this->read_csv( $assoc_args['csv'] ) : ( isset( $assoc_args['demo'] ) ? DemoData::url_checks() : array() );
		if ( array() === $rows ) {
			WP_CLI::error( 'Nothing to check: pass --demo or --csv=<file>.' );
		}

		$base   = untrailingslashit( $assoc_args['base-url'] ?? home_url() );
		$out    = array();
		$failed = 0;

		foreach ( $rows as $row ) {
			$response = wp_remote_get(
				$base . $row['path'],
				array(
					'redirection' => 0,
					'timeout'     => 20,
					'sslverify'   => false,
					'headers'     => array( 'User-Agent' => 'flexium-docs-parity/1.0' ),
				)
			);

			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$location = is_wp_error( $response ) ? $response->get_error_message() : (string) wp_remote_retrieve_header( $response, 'location' );
			$route    = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'x-fx-docs-route' );
			$got_path = '' === $location ? '' : (string) wp_parse_url( $location, PHP_URL_PATH );

			$expected_status = (int) ( $row['status'] ?? 200 );
			$expected_target = (string) ( $row['target'] ?? '' );
			$ok              = $status === $expected_status && ( '' === $expected_target || $got_path === $expected_target );
			if ( ! $ok ) {
				++$failed;
			}

			if ( $ok && isset( $assoc_args['failures-only'] ) ) {
				continue;
			}

			$out[] = array(
				'result'   => $ok ? 'ok' : 'FAIL',
				'path'     => $row['path'],
				'expected' => $expected_status . ( '' !== $expected_target ? ' → ' . $expected_target : '' ),
				'got'      => $status . ( '' !== $got_path ? ' → ' . $got_path : '' ),
				'route'    => $route,
				'case'     => (string) ( $row['case'] ?? '' ),
			);
		}

		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $out, array( 'result', 'path', 'expected', 'got', 'route', 'case' ) );

		$total = count( $rows );
		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( '%d of %d URLs failed.', $failed, $total ) );
		}
		WP_CLI::success( sprintf( 'All %d URLs as expected.', $total ) );
	}

	/**
	 * Reads path[,status,target] rows.
	 *
	 * @param string $file CSV path.
	 * @return array<int, array<string, string>>
	 */
	private function read_csv( string $file ): array {
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( "Cannot read $file" );
		}

		$rows   = array();
		$handle = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- local CLI input file.
		$header = fgetcsv( $handle );
		while ( false !== $handle && ( $data = fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$row = array_combine( array_slice( (array) $header, 0, count( $data ) ), $data );
			if ( ! empty( $row['path'] ) ) {
				$rows[] = $row;
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- local CLI input file.

		return $rows;
	}
}
