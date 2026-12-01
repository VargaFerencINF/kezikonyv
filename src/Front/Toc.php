<?php
/**
 * Heading ids and table of contents of docs.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Front;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * On a single doc, the_content gets stable, unique ids on the headings of
 * the KB's TOC levels (default h2-h4) and a copy-link anchor (mockup:
 * `.batterdocs-anchor`). The collected headings feed the TOC in the rail.
 *
 * Ids: an existing id is kept; otherwise the heading text, accents folded
 * ("Árvíztűrő" → "arvizturo"), deduplicated with -2, -3, …
 */
final class Toc implements Service {

	/**
	 * Headings collected per post id.
	 *
	 * @var array<int, array<int, array{id: string, text: string, level: int}>>
	 */
	private array $headings = array();

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'the_content', array( $this, 'filter_content' ), 20 );
	}

	/**
	 * Adds heading ids and anchors on the main doc's content.
	 *
	 * @param string $content Rendered content.
	 */
	public function filter_content( $content ): string {
		$post = get_post();
		if ( ! is_singular( PostTypes::POST_TYPE ) || ! in_the_loop() || ! is_main_query() || ! $post instanceof WP_Post || PostTypes::POST_TYPE !== $post->post_type ) {
			return (string) $content;
		}

		$kb       = fx_docs_get_doc_kb( $post );
		$settings = fx_docs_get_kb_settings( $kb ?? 0 );
		$levels   = array_map( 'intval', (array) $settings['toc_levels'] );

		return $this->process( (string) $content, $levels, (int) $post->ID, (string) get_permalink( $post ) );
	}

	/**
	 * Adds ids + anchors to the headings of the given levels and collects them.
	 * Public for tests.
	 *
	 * @param string $html    Content HTML.
	 * @param int[]  $levels  Heading levels, e.g. [2, 3, 4].
	 * @param int    $post_id Post id the headings belong to.
	 * @param string $url     Page URL (anchor copy text).
	 */
	public function process( string $html, array $levels, int $post_id, string $url = '' ): string {
		$this->headings[ $post_id ] = array();
		if ( array() === $levels ) {
			return $html;
		}

		// Ids already used in the content must not be reused.
		preg_match_all( '/\sid=["\']([^"\']+)["\']/i', $html, $existing );
		$used = array_fill_keys( $existing[1], true );

		$pattern = '/<h([' . implode( '', array_unique( $levels ) ) . '])(\s[^>]*)?>(.*?)<\/h\1>/is';

		return (string) preg_replace_callback(
			$pattern,
			function ( array $m ) use ( &$used, $post_id, $url ): string {
				$level = (int) $m[1];
				$attrs = $m[2] ?? '';
				$inner = $m[3];
				$text  = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES, 'UTF-8' ) ) );

				if ( '' === $text ) {
					return $m[0];
				}

				if ( preg_match( '/\sid=["\']([^"\']+)["\']/i', $attrs, $id_match ) ) {
					$id = $id_match[1];
				} else {
					$id    = self::unique_id( self::slugify( $text ), $used );
					$attrs = ' id="' . esc_attr( $id ) . '"' . $attrs;
				}
				$used[ $id ] = true;

				$this->headings[ $post_id ][] = array(
					'id'    => $id,
					'text'  => $text,
					'level' => $level,
				);

				$anchor = sprintf(
					' <a href="#%1$s" class="batterdocs-anchor" data-clipboard-text="%2$s" aria-label="%3$s">#</a>',
					esc_attr( $id ),
					esc_attr( $url . '#' . $id ),
					/* translators: %s: heading text. */
					esc_attr( sprintf( __( 'Link to this section: %s', 'flexium-docs' ), $text ) )
				);

				return '<h' . $level . $attrs . '>' . $inner . $anchor . '</h' . $level . '>';
			},
			$html
		);
	}

	/**
	 * Headings collected for a post (after its content was rendered).
	 *
	 * @param int $post_id Post id.
	 * @return array<int, array{id: string, text: string, level: int}>
	 */
	public function headings( int $post_id ): array {
		/**
		 * Filters the TOC entries of a doc.
		 *
		 * @param array<int, array{id: string, text: string, level: int}> $headings Headings.
		 * @param int                                                    $post_id  Doc id.
		 */
		return (array) apply_filters( 'fx_docs_toc_headings', $this->headings[ $post_id ] ?? array(), $post_id );
	}

	/**
	 * Hungarian-safe id from a heading text.
	 *
	 * @param string $text Heading text.
	 */
	public static function slugify( string $text ): string {
		$slug = sanitize_title( remove_accents( $text ) );
		$slug = (string) preg_replace( '/%[0-9a-f]{2}/i', '', $slug );
		$slug = trim( (string) preg_replace( '/-+/', '-', $slug ), '-' );

		return '' !== $slug ? $slug : 'szakasz';
	}

	/**
	 * First free id: base, base-2, base-3, …
	 *
	 * @param string              $base Base id.
	 * @param array<string, bool> $used Ids in use.
	 */
	private static function unique_id( string $base, array $used ): string {
		$id = $base;
		$n  = 2;
		while ( isset( $used[ $id ] ) ) {
			$id = $base . '-' . $n;
			++$n;
		}

		return $id;
	}
}
