<?php
/**
 * Activation, deactivation and upgrade routines.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs;

use Flexium\Docs\Content\Capabilities;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lifecycle hooks. None of them touches BetterDocs data.
 */
final class Lifecycle {

	public const VERSION_OPTION = 'fx_docs_version';

	/**
	 * Set on activation and URL setting changes; Routing\Router flushes the
	 * rewrite rules on the next active-mode request and deletes it. Never
	 * flushed in standby.
	 */
	public const FLUSH_FLAG = 'fx_docs_flush_rewrite_rules';

	/**
	 * Activation: store the settings option (autoloaded) and request a flush.
	 */
	public static function activate(): void {
		add_option( Settings::OPTION, array(), '', true );
		update_option( self::FLUSH_FLAG, 1, false );
		self::maybe_upgrade();
	}

	/**
	 * Deactivation: nothing to clean up yet. Data stays until uninstall.
	 */
	public static function deactivate(): void {
		delete_option( self::FLUSH_FLAG );
		// Our catch-all rule is still registered in this request: drop the
		// stored rules so WordPress rebuilds them without it on the next load.
		delete_option( 'rewrite_rules' );
		wp_clear_scheduled_hook( \Flexium\Docs\Health\Monitor::CRON_HOOK );
		wp_clear_scheduled_hook( \Flexium\Docs\Compat\PageCache::CRON_HOOK );
		wp_clear_scheduled_hook( \Flexium\Docs\Search\Index::CRON_HOOK );

		/**
		 * Fires when Flexium Docs is deactivated.
		 */
		do_action( 'fx_docs_deactivated' );
	}

	/**
	 * Runs version migrations once per version change.
	 */
	public static function maybe_upgrade(): void {
		$from = (string) get_option( self::VERSION_OPTION, '' );

		if ( FX_DOCS_VERSION === $from ) {
			return;
		}

		// Migrations go here, guarded by version_compare( $from, 'x.y.z', '<' ).

		// Roles may have been reset or added since the last version: top up the
		// doc capabilities (adds only, never removes).
		Capabilities::grant();

		// Own tables (dbDelta: creates or updates, never drops).
		Data\Schema::install();

		// Rewrite rules may have changed (e.g. old docs bases): rebuild them.
		update_option( self::FLUSH_FLAG, 1, false );

		// The index format may have changed: rebuild it (Search\Index::maybe_rebuild()).
		update_option( Search\Index::REBUILD_FLAG, 1, false );

		// Templates, scripts or the tree node shape may have changed: drop the
		// cached tree and purge the docs pages from the page cache once the
		// services are up (Compat\PageCache picks the flag up).
		delete_transient( Content\CategoryTree::CACHE_KEY );
		update_option( Compat\PageCache::PENDING_OPTION, 1, false );

		update_option( self::VERSION_OPTION, FX_DOCS_VERSION, true );

		/**
		 * Fires after the stored plugin version changed.
		 *
		 * @param string $from Previous version ('' on first install).
		 * @param string $to   Current version.
		 */
		do_action( 'fx_docs_upgraded', $from, FX_DOCS_VERSION );
	}
}
