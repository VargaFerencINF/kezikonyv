<?php
/**
 * `?p={old id}` addresses of imported docs.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Compat;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Import\Importer;

defined( 'ABSPATH' ) || exit;

/**
 * The old site answered `/?p={id}` and `/?post_type=docs&p={id}` with a 301
 * to the doc. Imported docs get new ids, so such an address 404s here:
 * when it does, the old id is looked up in `_fx_docs_import_id` and the
 * request is redirected (301) to the imported doc. An id that belongs to
 * another post on this site is left to WordPress.
 */
final class OldPostIds implements Service {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'redirect' ), 1 );
	}

	/**
	 * Redirects 404s with an old doc id.
	 */
	public function redirect(): void {
		if ( ! is_404() || ParallelMode::active( fx_docs()->settings() ) ) {
			return;
		}
		$old_id = (int) get_query_var( 'p' );
		if ( $old_id <= 0 ) {
			return;
		}
		$post_id = Importer::post_for_old_id( $old_id );
		if ( $post_id <= 0 || PostTypes::POST_TYPE !== get_post_type( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}

		wp_safe_redirect( (string) get_permalink( $post_id ), 301, 'Flexium Docs' );
		exit;
	}
}
