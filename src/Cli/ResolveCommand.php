<?php
/**
 * WP-CLI: wp fx-docs resolve <path>
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Routing\Router;
use WP_CLI;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Shows how the router resolves a path (no HTTP request).
 */
final class ResolveCommand {

	/**
	 * Router.
	 *
	 * @var Router
	 */
	private Router $router;

	/**
	 * Constructor.
	 *
	 * @param Router $router Router.
	 */
	public function __construct( Router $router ) {
		$this->router = $router;
	}

	/**
	 * Resolves a docs URL path.
	 *
	 * ## OPTIONS
	 *
	 * <path>
	 * : Full path (/dokumentacio/kezikonyv/panel/nyomtatas/) or the part after the base.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs resolve /dokumentacio/kezikonyv/panel/nyomtatas/
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function __invoke( array $args ): void {
		$path = '/' . trim( (string) ( wp_parse_url( $args[0], PHP_URL_PATH ) ?? '' ), '/' ) . '/';
		$base = '/' . fx_docs_get_setting( 'docs_base' ) . '/';

		if ( ! str_starts_with( $path, $base ) && rtrim( $path, '/' ) . '/' !== $base ) {
			WP_CLI::error( "Not under the docs base $base" );
		}

		$resolution = $this->router->resolve( (string) substr( $path, strlen( $base ) ) );
		$target     = $resolution->target;
		$label      = '';
		if ( $target instanceof WP_Post ) {
			$label = 'doc #' . $target->ID . ' ' . $target->post_name;
		} elseif ( $target instanceof WP_Term ) {
			$label = $target->taxonomy . ' #' . $target->term_id . ' ' . $target->slug;
		}

		WP_CLI\Utils\format_items(
			'table',
			array(
				array(
					'type'       => $resolution->type,
					'target'     => $label,
					'redirect'   => $resolution->redirect,
					'query_vars' => (string) wp_json_encode( $resolution->query_vars ),
					'reason'     => $resolution->reason,
				),
			),
			array( 'type', 'target', 'redirect', 'query_vars', 'reason' )
		);
	}
}
