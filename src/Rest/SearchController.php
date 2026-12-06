<?php
/**
 * REST endpoints of the docs search.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Rest;

use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Search\Engine;
use Flexium\Docs\Search\Log;
use Flexium\Docs\Search\Normalizer;
use Flexium\Docs\Support\Visitor;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Routes (namespace flexium-docs/v1):
 * - GET  /search?q=&kb=&limit=  → { query, kb, total, results[], more_url }
 *   Public and read-only (no nonce); rate limited; results cached by Engine.
 *   `kb` (slug or id) scopes the search; without it every KB is searched.
 * - POST /search/log { q, kb, nonce } → { logged }
 *   Counts a search the visitor finished (live search: result opened, Enter,
 *   or results read for a while). The results page logs on its own.
 */
final class SearchController implements Service {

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
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$common = array(
			'q'  => array(
				'type'      => 'string',
				'required'  => true,
				'maxLength' => 100,
			),
			'kb' => array(
				'type'    => 'string',
				'default' => '',
			),
		);

		register_rest_route(
			FeedbackController::NAMESPACE,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => '__return_true',
				'args'                => array_merge(
					$common,
					array(
						'limit' => array(
							'type'    => 'integer',
							'default' => 8,
							'minimum' => 1,
							'maximum' => 20,
						),
					)
				),
			)
		);

		register_rest_route(
			FeedbackController::NAMESPACE,
			'/search/log',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'log' ),
				'permission_callback' => array( Visitor::class, 'check_nonce' ),
				'args'                => $common,
			)
		);
	}

	/**
	 * GET /search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function search( WP_REST_Request $request ) {
		$kb = $this->kb( (string) $request['kb'] );
		if ( $kb instanceof WP_Error ) {
			return $kb;
		}

		$limited = Visitor::rate_limited( 'search', 300 );
		if ( null !== $limited ) {
			return $limited;
		}

		$result = $this->engine->search( (string) $request['q'], $kb, (int) $request['limit'] );

		$response = new WP_REST_Response(
			array(
				'query'    => $result['query'],
				'kb'       => null !== $kb ? $kb->slug : '',
				'total'    => $result['total'],
				'results'  => $result['results'],
				'more_url' => fx_docs_search_url( $result['query'], $kb ),
			),
			200
		);
		$response->header( 'Cache-Control', 'public, max-age=60' );

		return $response;
	}

	/**
	 * POST /search/log.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function log( WP_REST_Request $request ) {
		$kb = $this->kb( (string) $request['kb'] );
		if ( $kb instanceof WP_Error ) {
			return $kb;
		}

		$limited = Visitor::rate_limited( 'search_log', 60 ) ?? Visitor::global_limited( 'search_log', 3000 );
		if ( null !== $limited ) {
			return $limited;
		}

		// Result count from the (cached) search, not from the client.
		$result = $this->engine->search( (string) $request['q'], $kb, 1 );
		$logged = $this->log->record( Normalizer::normalize( (string) $request['q'] ), null !== $kb ? $kb->term_id : 0, $result['total'] );

		return new WP_REST_Response( array( 'logged' => $logged ), 200 );
	}

	/**
	 * KB from a slug or id ('' = all KBs).
	 *
	 * @param string $value Slug or id.
	 * @return WP_Term|WP_Error|null
	 */
	private function kb( string $value ) {
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}

		$term = ctype_digit( $value ) ? get_term( (int) $value, Taxonomies::KB ) : get_term_by( 'slug', sanitize_title( $value ), Taxonomies::KB );

		return $term instanceof WP_Term ? $term : new WP_Error( 'fx_docs_unknown_kb', __( 'Unknown knowledge base.', 'flexium-docs' ), array( 'status' => 400 ) );
	}
}
