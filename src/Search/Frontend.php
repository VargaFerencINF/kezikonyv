<?php
/**
 * Search results page wiring.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Search;

use Flexium\Docs\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * The results page (no-JS fallback and "all results" link) lives on the docs
 * root and the KB homes with `?fx_docs_s=`:
 * `/dokumentacio/{kb}/?fx_docs_s=zarolas` (that KB) and
 * `/dokumentacio/?fx_docs_s=zarolas` (every KB). It is noindex.
 */
final class Frontend implements Service {

	public const QUERY_VAR = 'fx_docs_s';

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'wp_robots', array( $this, 'robots' ) );
	}

	/**
	 * Results pages are not indexed.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public function robots( array $robots ): array {
		if ( self::is_search_page() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}

		return $robots;
	}

	/**
	 * Whether the request is a docs search results page.
	 */
	public static function is_search_page(): bool {
		return null !== self::query() && ( is_post_type_archive( \Flexium\Docs\Content\PostTypes::POST_TYPE ) || is_tax( \Flexium\Docs\Content\Taxonomies::KB ) );
	}

	/**
	 * The query of the results page (null when the parameter is absent).
	 */
	public static function query(): ?string {
		// Read-only search parameter of a GET page: no nonce. Read from the
		// request directly because the router replaces the parsed query vars.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) || ! is_string( $_GET[ self::QUERY_VAR ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return trim( mb_substr( sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) ), 0, 100, 'UTF-8' ) );
	}

	/**
	 * Search of the results page with the same protection as the REST
	 * route: per-visitor rate limit for the search, and the log only for
	 * people (no bots) within the per-visitor and site-wide log limits. The
	 * page is not cached by the page cache (query string), so every hit
	 * reaches the database.
	 *
	 * @param string        $query Query.
	 * @param \WP_Term|null $kb    Knowledge base (null: all).
	 * @return array<string, mixed> fx_docs_search() result, plus `limited` (bool).
	 */
	public static function page_search( string $query, ?\WP_Term $kb ): array {
		if ( '' !== trim( $query ) && null !== \Flexium\Docs\Support\Visitor::rate_limited( 'search', 300 ) ) {
			$result            = fx_docs_search( '', $kb, 50 );
			$result['limited'] = true;
			return $result;
		}

		$result            = fx_docs_search( $query, $kb, 50 );
		$result['limited'] = false;

		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' !== (string) $result['normalized'] && ! \Flexium\Docs\Analytics\ViewCounter::is_bot( $agent )
			&& null === ( \Flexium\Docs\Support\Visitor::rate_limited( 'search_log', 60 ) ?? \Flexium\Docs\Support\Visitor::global_limited( 'search_log', 3000 ) ) ) {
			fx_docs_log_search( $result );
		}

		return $result;
	}
}
