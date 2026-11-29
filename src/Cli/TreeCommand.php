<?php
/**
 * WP-CLI: wp fx-docs tree
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Plugin;
use WP_CLI;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Dumps the cached category tree. The markdown format is the same as
 * docs/discovery-data/category-tree.md, so a site can be diffed against the
 * old site's snapshot (use --hide-ids when term ids differ).
 */
final class TreeCommand {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin instance.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Prints the category tree of one or all knowledge bases.
	 *
	 * ## OPTIONS
	 *
	 * [--kb=<slug>]
	 * : Only this knowledge base. Default: every KB plus the top-level
	 * categories without a KB.
	 *
	 * [--docs]
	 * : List the published docs of each category in display order.
	 *
	 * [--hide-ids]
	 * : Leave out term and post ids (for diffing two sites).
	 *
	 * [--format=<format>]
	 * : md (markdown list) or json (raw nodes).
	 * ---
	 * default: md
	 * options:
	 *   - md
	 *   - json
	 * ---
	 *
	 * [--fresh]
	 * : Rebuild the cache before printing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs tree --kb=kezikonyv
	 *     wp fx-docs tree --hide-ids > tree.md && diff tree.md docs/discovery-data/category-tree.md
	 *     wp fx-docs tree --kb=tudasbazis --docs
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$tree = $this->plugin->tree();
		if ( null === $tree ) {
			WP_CLI::error( 'Flexium Docs is in standby; no tree available.' );
		}

		if ( isset( $assoc_args['fresh'] ) ) {
			$tree->flush();
		}

		$only    = $assoc_args['kb'] ?? '';
		$with_id = ! isset( $assoc_args['hide-ids'] );
		$docs    = isset( $assoc_args['docs'] );
		$format  = $assoc_args['format'] ?? 'md';

		$sections = array();
		foreach ( fx_docs_get_knowledge_bases() as $kb ) {
			if ( '' === $only || $kb->slug === $only ) {
				$sections[] = array(
					'kb'    => $kb,
					'nodes' => $tree->kb_tree( $kb ),
				);
			}
		}
		if ( '' !== $only && array() === $sections ) {
			WP_CLI::error( "Unknown knowledge base: $only" );
		}
		if ( '' === $only ) {
			$sections[] = array(
				'kb'    => null,
				'nodes' => $tree->unassigned(),
			);
		}

		if ( 'json' === $format ) {
			$out = array();
			foreach ( $sections as $section ) {
				$out[] = array(
					'kb'    => $section['kb'] instanceof WP_Term ? $section['kb']->slug : null,
					'nodes' => $section['nodes'],
				);
			}
			WP_CLI::line( (string) wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		$lines = array( '# doc_category tree (snapshot)', '', 'Format: `id` slug - name (direct docs) [KB meta]. Order: doc_category_order ASC.', '' );
		foreach ( $sections as $section ) {
			$kb      = $section['kb'];
			$lines[] = $kb instanceof WP_Term
				? sprintf( '## %s (`%s`%s)', $kb->name, $kb->slug, $with_id ? ', id ' . $kb->term_id : '' )
				: '## Top-level categories without KB';
			$lines[] = '';
			$this->lines( $section['nodes'], $with_id, $docs, $lines );
			$lines[] = '';
		}

		WP_CLI::line( rtrim( implode( "\n", $lines ) ) );
	}

	/**
	 * Appends the markdown lines of a node list.
	 *
	 * @param array<int, array<string, mixed>> $nodes   Nodes.
	 * @param bool                             $with_id Print ids.
	 * @param bool                             $docs    Print docs.
	 * @param string[]                         $lines   Output buffer.
	 */
	private function lines( array $nodes, bool $with_id, bool $docs, array &$lines ): void {
		foreach ( $nodes as $node ) {
			$indent  = str_repeat( '  ', (int) $node['depth'] );
			$flag    = 0 === $node['kb'] ? ' **[no KB]**' : '';
			$lines[] = sprintf(
				'%s- %s%s - %s (%d)%s',
				$indent,
				$with_id ? '`' . $node['id'] . '` ' : '',
				$node['slug'],
				$node['name'],
				$node['count'],
				$flag
			);

			if ( $docs ) {
				foreach ( $node['docs'] as $doc_id ) {
					$lines[] = sprintf(
						'%s  · %s%s - %s',
						$indent,
						$with_id ? '`' . $doc_id . '` ' : '',
						get_post_field( 'post_name', $doc_id ),
						html_entity_decode( get_the_title( $doc_id ), ENT_QUOTES, 'UTF-8' )
					);
				}
			}

			$this->lines( $node['children'], $with_id, $docs, $lines );
		}
	}
}
