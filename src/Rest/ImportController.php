<?php
/**
 * REST: steps of the import started on Docs → Import.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Rest;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Import\Importer;
use Flexium\Docs\Import\Job;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /flexium-docs/v1/import/step {cursor, force}: runs one step of the
 * uploaded import (Import\Job) and returns the next cursor, the counts and
 * the progress. The last step removes the uploaded files. One step at a
 * time (lock); administrators only (`manage_options`).
 */
final class ImportController implements Service {

	private const LOCK = 'fx_docs_import_lock';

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
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public function routes(): void {
		register_rest_route(
			FeedbackController::NAMESPACE,
			'/import/step',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'step' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'cursor' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^(terms|docs:[0-9]+|finalize)$',
					),
					'force'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Runs one step.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function step( WP_REST_Request $request ) {
		if ( get_transient( self::LOCK ) ) {
			return new WP_Error( 'fx_docs_import_busy', __( 'Another import step is running. Wait a minute and try again.', 'flexium-docs' ), array( 'status' => 409 ) );
		}
		try {
			$job = Job::load( (bool) $request['force'] );
		} catch ( RuntimeException $e ) {
			$job = null;
		}
		if ( null === $job ) {
			return new WP_Error( 'fx_docs_import_none', __( 'There is no uploaded import. Upload the export again.', 'flexium-docs' ), array( 'status' => 404 ) );
		}

		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long import step.
		}
		try {
			$cursor = (string) $request['cursor'];
			$result = $this->importer->run( $job['reader'], $job['options'], $cursor );
			$total  = count( array_filter( $job['reader']->items(), static fn( array $item ): bool => PostTypes::POST_TYPE === $item['type'] ) );
		} catch ( RuntimeException $e ) {
			$result = new WP_Error( 'fx_docs_import_failed', $e->getMessage() );
		} finally {
			delete_transient( self::LOCK );
		}
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		$next = (string) $result['cursor'];
		if ( 'done' === $next ) {
			Job::delete();
		}
		$done = 'done' === $next || 'finalize' === $next ? $total : ( str_starts_with( $next, 'docs:' ) ? (int) substr( $next, 5 ) : 0 );

		return new WP_REST_Response(
			array(
				'cursor' => $next,
				'stats'  => $result['stats'],
				'done'   => $done,
				'total'  => $total,
			)
		);
	}
}
