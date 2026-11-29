<?php
/**
 * WP-CLI: wp fx-docs status
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Compat\BetterDocsGuard;
use Flexium\Docs\Plugin;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the plugin mode. Available in standby too.
 */
final class StatusCommand {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin instance.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Shows version, mode (active/standby), standby reason, detected BetterDocs
	 * components and booted services.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs status
	 *     wp fx-docs status --format=json
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$status = array(
			'version'        => FX_DOCS_VERSION,
			'mode'           => $this->plugin->is_standby() ? 'standby' : 'active',
			'standby_reason' => $this->plugin->guard()->reason(),
			'betterdocs'     => implode( ',', BetterDocsGuard::detect_betterdocs() ),
			'force_standby'  => ( defined( 'FX_DOCS_FORCE_STANDBY' ) && FX_DOCS_FORCE_STANDBY ) ? 'yes' : 'no',
			'services'       => implode( ',', $this->plugin->service_ids() ),
		);

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::line( (string) wp_json_encode( $status ) );
			return;
		}

		$rows = array();
		foreach ( $status as $key => $value ) {
			$rows[] = array(
				'key'   => $key,
				'value' => '' === $value ? '-' : $value,
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'value' ) );
	}
}
