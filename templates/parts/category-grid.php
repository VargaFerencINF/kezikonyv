<?php
/**
 * Category cards grid outside the KB landing page ([fx_docs_category_grid]):
 * the landing page's card markup in a grid with a column count.
 *
 * Override: {theme}/flexium-docs/parts/category-grid.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args {
 *     nodes: array[], columns: int (1-4), limit: int, title_tag: string,
 *     show_icon: bool, show_count: bool, nested: bool, show_docs: bool
 * }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_nodes = (array) ( $args['nodes'] ?? array() );
if ( array() === $fx_docs_nodes ) {
	return;
}
$fx_docs_columns = max( 1, min( 4, (int) ( $args['columns'] ?? 3 ) ) );
?>
<div class="fx-docs-sc" data-slot="category-grid">
	<div class="betterdocs-category-grid-wrapper">
		<div class="betterdocs-category-grid-inner-wrapper betterdocs-category-grid grid layout-flex fx-docs-cols-<?php echo (int) $fx_docs_columns; ?>">
			<?php
			foreach ( $fx_docs_nodes as $fx_docs_node ) {
				fx_docs_get_template_part(
					'category-card',
					array(
						'node'       => $fx_docs_node,
						'limit'      => (int) ( $args['limit'] ?? 0 ),
						'title_tag'  => (string) ( $args['title_tag'] ?? 'h3' ),
						'show_icon'  => (bool) ( $args['show_icon'] ?? true ),
						'show_count' => (bool) ( $args['show_count'] ?? true ),
						'nested'     => (bool) ( $args['nested'] ?? true ),
						'show_docs'  => (bool) ( $args['show_docs'] ?? true ),
					)
				);
			}
			?>
		</div>
	</div>
</div>
