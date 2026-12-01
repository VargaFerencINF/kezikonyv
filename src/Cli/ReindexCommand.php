<?php
/**
 * WP-CLI: wp fx-docs reindex
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Search\Index;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Rebuilds the search index ({prefix}fx_docs_search).
 */
final class ReindexCommand {

	/**
	 * Search index.
	 *
	 * @var Index
	 */
	private Index $index;

	/**
	 * Constructor.
	 *
	 * @param Index $index Search index.
	 */
	public function __construct( Index $index ) {
		$this->index = $index;
	}

	/**
	 * Rebuilds the search index of every published doc.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs reindex
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function __invoke( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$start = microtime( true );
		$count = $this->index->rebuild();

		WP_CLI::success( sprintf( 'Indexed %d docs in %.2f s.', $count, microtime( true ) - $start ) );
	}
}
