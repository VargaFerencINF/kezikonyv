<?php
/**
 * WP-CLI: wp fx-docs link-audit
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Routing\Resolution;
use Flexium\Docs\Routing\Router;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Finds links to docs addresses in pages, posts, menus and widgets (and in
 * the docs themselves) and tells which ones are canonical, which redirect
 * (update them to skip the 301) and which lead nowhere. Read-only; no HTTP.
 */
final class LinkAuditCommand {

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
	 * Checks the links to docs addresses on this site.
	 *
	 * Looks at published posts of every public post type, custom menu links
	 * and text / HTML / block widgets. Relative links, links to this site and
	 * links to the --source hosts count as internal.
	 *
	 * ## OPTIONS
	 *
	 * [--source=<hosts>]
	 * : Comma-separated hosts that also count as this site (e.g. the old domain).
	 *
	 * [--all]
	 * : Also list the links that are already canonical.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs link-audit
	 *     wp fx-docs link-audit --source=flexium.hu --format=csv > links.csv
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Options.
	 */
	public function __invoke( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$hosts = array_filter( array_map( 'trim', explode( ',', (string) ( $assoc_args['source'] ?? '' ) ) ) );
		$hosts = array_merge( $hosts, array( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$rows  = array();
		$count = array(
			'ok'       => 0,
			'redirect' => 0,
			'404'      => 0,
		);

		foreach ( $this->sources() as $source => $text ) {
			foreach ( $this->links( $text ) as $url ) {
				$path = $this->internal_path( $url, $hosts );
				if ( null === $path ) {
					continue;
				}
				$resolution = $this->router->resolve_path( $path );
				if ( null === $resolution ) {
					continue;
				}
				if ( Resolution::REDIRECT === $resolution->type ) {
					$result = 'redirect';
					$target = $resolution->redirect;
				} elseif ( $resolution->is_page() ) {
					$result = 'ok';
					$target = '';
				} else {
					$result = '404';
					$target = $resolution->reason;
				}
				++$count[ $result ];
				if ( 'ok' !== $result || isset( $assoc_args['all'] ) ) {
					$rows[] = array(
						'source' => $source,
						'link'   => $url,
						'result' => $result,
						'target' => $target,
					);
				}
			}
		}

		$format = (string) ( $assoc_args['format'] ?? 'table' );
		if ( 'count' === $format ) {
			WP_CLI::line( (string) count( $rows ) );
			return;
		}
		if ( array() !== $rows ) {
			WP_CLI\Utils\format_items( $format, $rows, array( 'source', 'link', 'result', 'target' ) );
		}
		if ( 'table' === $format ) {
			$message = sprintf( '%d docs links: %d canonical, %d redirect, %d lead nowhere.', array_sum( $count ), $count['ok'], $count['redirect'], $count['404'] );
			if ( $count['redirect'] + $count['404'] > 0 ) {
				WP_CLI::warning( $message . ' Update the listed links.' );
			} else {
				WP_CLI::success( $message );
			}
		}
	}

	/**
	 * Texts to scan: source label => text.
	 *
	 * @return \Generator<string, string>
	 */
	private function sources(): \Generator {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$ids   = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( null !== $post ) {
				$label = ( PostTypes::POST_TYPE === $post->post_type ? 'doc' : $post->post_type ) . ' #' . $post->ID . ' ' . wp_trim_words( $post->post_title, 6, '…' );
				yield $label => (string) $post->post_content;
			}
		}

		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				if ( is_object( $item ) && 'custom' === $item->type ) {
					yield 'menu "' . $menu->name . '" #' . $item->ID . ' ' . $item->title => 'href="' . $item->url . '"';
				}
			}
		}

		foreach ( array( 'widget_text', 'widget_custom_html', 'widget_block' ) as $option ) {
			foreach ( (array) get_option( $option, array() ) as $key => $widget ) {
				if ( is_array( $widget ) ) {
					yield str_replace( 'widget_', '', $option ) . '-' . $key => implode( ' ', array_filter( $widget, 'is_string' ) );
				}
			}
		}
	}

	/**
	 * Link targets in a text (href attributes).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private function links( string $text ): array {
		if ( ! preg_match_all( '#href\s*=\s*(["\'])(.*?)\1#is', $text, $m ) ) {
			return array();
		}

		return array_values( array_unique( array_map( static fn( string $url ): string => html_entity_decode( trim( $url ), ENT_QUOTES ), $m[2] ) ) );
	}

	/**
	 * Path of an internal link (null for external or non-path links).
	 *
	 * @param string   $url   Link.
	 * @param string[] $hosts Hosts that count as this site.
	 */
	private function internal_path( string $url, array $hosts ): ?string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
			return null;
		}
		if ( isset( $parts['host'] ) ) {
			$host = strtolower( (string) $parts['host'] );
			$ok   = false;
			foreach ( $hosts as $allowed ) {
				$allowed = strtolower( (string) $allowed );
				$ok      = $ok || $host === $allowed || 'www.' . $allowed === $host || 'www.' . $host === $allowed;
			}
			if ( ! $ok ) {
				return null;
			}
		} elseif ( ! str_starts_with( (string) $parts['path'], '/' ) ) {
			return null;
		}

		return (string) $parts['path'];
	}
}
