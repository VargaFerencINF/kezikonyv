<?php
/**
 * Runs the health check: on save, nightly and after an import.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Health;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Import\Importer;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * - Saving a doc checks that doc (not during an import step: the import
 *   schedules one full run when it finishes).
 * - WP-Cron runs the full check once a day (`fx_docs_health_daily`).
 */
final class Monitor implements Service {

	public const CRON_HOOK = 'fx_docs_health_daily';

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
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'save_post_' . PostTypes::POST_TYPE, array( $this, 'on_save' ), 99, 2 );
		add_action( self::CRON_HOOK, array( $this, 'run_all' ) );
		add_action( 'fx_docs_import_step', array( $this, 'after_import' ) );
		add_action( 'admin_init', array( $this, 'schedule' ) );
	}

	/**
	 * Checks a saved doc.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 */
	public function on_save( $post_id, $post ): void {
		if ( ! $post instanceof WP_Post || wp_is_post_revision( (int) $post_id ) || wp_is_post_autosave( (int) $post_id ) || Importer::running() || 'trash' === $post->post_status || 'auto-draft' === $post->post_status ) {
			return;
		}
		$this->checker->run( $post );
	}

	/**
	 * Full check (cron).
	 */
	public function run_all(): void {
		$this->checker->run_all();
	}

	/**
	 * After the last import step: one full check a minute later.
	 *
	 * @param string $cursor Step that ran.
	 */
	public function after_import( $cursor ): void {
		// WordPress drops a duplicate single event within ten minutes.
		if ( 'finalize' === $cursor ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_HOOK );
		}
	}

	/**
	 * Daily event (scheduled from the admin, at night).
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			$night = strtotime( 'tomorrow 03:17' );
			wp_schedule_event( false !== $night ? $night : time() + DAY_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}
}
