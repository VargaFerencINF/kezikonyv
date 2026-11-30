<?php
/**
 * Result of resolving a docs URL.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Routing;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * What a path under the docs base points to.
 */
final class Resolution {

	public const ROOT      = 'root';
	public const KB        = 'kb';
	public const CATEGORY  = 'category';
	public const DOC       = 'doc';
	public const TAG       = 'tag';
	public const REDIRECT  = 'redirect';
	public const NOT_FOUND = 'not_found';

	/**
	 * Constructor.
	 *
	 * @param string               $type       One of the constants.
	 * @param array<string, mixed> $query_vars Query vars for the main query.
	 * @param string               $redirect   Absolute target URL for REDIRECT.
	 * @param WP_Post|WP_Term|null $target     Resolved object, if any.
	 * @param string               $reason     Short explanation (debugging, CLI).
	 */
	public function __construct(
		public readonly string $type,
		public readonly array $query_vars = array(),
		public readonly string $redirect = '',
		public readonly WP_Post|WP_Term|null $target = null,
		public readonly string $reason = ''
	) {}

	/**
	 * Whether the path renders a docs page (root, KB, category, doc, tag).
	 */
	public function is_page(): bool {
		return in_array( $this->type, array( self::ROOT, self::KB, self::CATEGORY, self::DOC, self::TAG ), true );
	}
}
