<?php
/**
 * Doc view counter.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Analytics;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Data\Schema;
use Flexium\Docs\Rest\FeedbackController;
use Flexium\Docs\Settings\Settings;
use Flexium\Docs\Support\Visitor;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Counts doc views with a beacon sent by doc-extras.js after the page has
 * loaded (works behind page caches, skips most bots that do not run
 * scripts). The script sends one beacon per doc and browser tab session.
 *
 * POST flexium-docs/v1/view { doc_id } → { counted }
 * - no nonce: cached pages would carry expired ones; the route only adds 1
 *   to a counter, validates the doc and is rate limited per visitor;
 * - bot user agents are ignored; logged-in editors are not counted unless
 *   `track_editor_views` is on (decided in the browser: the beacon carries
 *   no REST nonce, so the server sees every request as anonymous).
 *
 * Storage: `{prefix}fx_docs_views` (doc, day, KB, views) for date ranges and
 * the `_fx_docs_views` total per doc (popular docs).
 */
final class ViewCounter implements Service {

	public const META_TOTAL = '_fx_docs_views';

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Relations $relations Relations resolver.
	 * @param Settings  $settings  Global settings.
	 */
	public function __construct( Relations $relations, Settings $settings ) {
		$this->relations = $relations;
		$this->settings  = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'fx_docs_doc_script_config', array( $this, 'script_config' ) );
	}

	/**
	 * Registers the route.
	 */
	public function routes(): void {
		register_rest_route(
			FeedbackController::NAMESPACE,
			'/view',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'view' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'doc_id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
			)
		);
	}

	/**
	 * Tells doc-extras.js which doc to count (nothing when counting is off
	 * or the visitor is an editor and editor views are not counted).
	 *
	 * @param array<string, mixed> $config Script config.
	 * @return array<string, mixed>
	 */
	public function script_config( $config ): array {
		$config = (array) $config;
		$doc    = get_queried_object();
		if ( $doc instanceof WP_Post && PostTypes::POST_TYPE === $doc->post_type && $this->enabled() && $this->count_current_user() ) {
			$config['viewDoc'] = (int) $doc->ID;
		}

		return $config;
	}

	/**
	 * Whether views are counted at all (setting `track_views`).
	 */
	public function enabled(): bool {
		return (bool) $this->settings->get( 'track_views', true );
	}

	/**
	 * Whether the current (page) user's views count.
	 */
	public function count_current_user(): bool {
		$count = ! current_user_can( 'edit_docs' ) || (bool) $this->settings->get( 'track_editor_views', false );

		/**
		 * Filters whether views of the current user are counted.
		 *
		 * @param bool $count Default: not for users who can edit docs (setting `track_editor_views`).
		 */
		return (bool) apply_filters( 'fx_docs_count_view', $count );
	}

	/**
	 * POST /view.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function view( WP_REST_Request $request ) {
		$doc = get_post( (int) $request['doc_id'] );
		if ( ! $this->enabled() || ! $doc instanceof WP_Post || PostTypes::POST_TYPE !== $doc->post_type || 'publish' !== $doc->post_status ) {
			return new WP_REST_Response( array( 'counted' => false ), 200 );
		}

		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( self::is_bot( $agent ) ) {
			return new WP_REST_Response( array( 'counted' => false ), 200 );
		}

		$limited = Visitor::rate_limited( 'view', 120 );
		if ( null !== $limited ) {
			return $limited;
		}

		$kb = $this->relations->doc_url_kb( $doc );
		$this->record( (int) $doc->ID, null !== $kb ? (int) $kb->term_id : 0 );

		return new WP_REST_Response( array( 'counted' => true ), 200 );
	}

	/**
	 * Adds one view of a doc today.
	 *
	 * @param int $post_id Doc id.
	 * @param int $kb_id   KB id.
	 */
	public function record( int $post_id, int $kb_id ): void {
		global $wpdb;

		$table = Schema::table( 'views' );
		$day   = gmdate( 'Y-m-d' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, write path.
		$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET views = views + 1, kb_id = %d WHERE post_id = %d AND day = %s', $table, $kb_id, $post_id, $day ) );
		if ( ! $updated ) {
			$wpdb->insert(
				$table,
				array(
					'post_id' => $post_id,
					'day'     => $day,
					'kb_id'   => $kb_id,
					'views'   => 1,
				),
				array( '%d', '%s', '%d', '%d' )
			);
		}
		// phpcs:enable

		update_post_meta( $post_id, self::META_TOTAL, (int) get_post_meta( $post_id, self::META_TOTAL, true ) + 1 );

		/**
		 * Fires after a doc view was counted.
		 *
		 * @param int $post_id Doc id.
		 * @param int $kb_id   KB id.
		 */
		do_action( 'fx_docs_view_counted', $post_id, $kb_id );
	}

	/**
	 * Whether a user agent looks like a bot (empty ones do).
	 *
	 * @param string $agent User agent.
	 */
	public static function is_bot( string $agent ): bool {
		$bot = '' === trim( $agent ) || (bool) preg_match( '/bot\b|bot\/|crawl|spider|slurp|mediapartners|preview|facebookexternalhit|headless|lighthouse|pagespeed|pingdom|uptime|monitor|curl|wget|python|java\/|httpclient|okhttp|go-http|axios|phantomjs|bingpreview/i', $agent );

		/**
		 * Filters whether a request comes from a bot (not counted).
		 *
		 * @param bool   $bot   Detected.
		 * @param string $agent User agent.
		 */
		return (bool) apply_filters( 'fx_docs_is_bot', $bot, $agent );
	}
}
