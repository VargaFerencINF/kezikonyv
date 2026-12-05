<?php
/**
 * Category list ([fx_docs_category_list]): categories with their doc count
 * and, when nested, their sub-categories as links (the sidebar's markup).
 *
 * Override: {theme}/flexium-docs/parts/category-list.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { nodes: array[], show_count: bool, nested: bool, label: string }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_nodes = (array) ( $args['nodes'] ?? array() );
if ( array() === $fx_docs_nodes ) {
	return;
}
$fx_docs_sidebar = array(
	'groups'           => array(),
	'current_root'     => 0,
	'current_category' => 0,
	'current_doc'      => 0,
);
?>
<nav class="fxc-nav fx-docs-catlist" aria-label="<?php echo esc_attr( (string) ( $args['label'] ?? '' ) ); ?>" data-slot="category-list">
	<ul class="fxc-cats">
		<?php foreach ( $fx_docs_nodes as $fx_docs_node ) : ?>
			<?php $fx_docs_url = get_term_link( (int) $fx_docs_node['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY ); ?>
			<li class="fxc-cat">
				<div class="fxc-cat-row">
					<a class="fxc-cat-a" href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>"><?php echo esc_html( $fx_docs_node['name'] ); ?></a>
					<?php if ( ! empty( $args['show_count'] ) ) : ?>
						<span class="fxc-pill"><span class="fx-docs-sr"><?php esc_html_e( 'Docs:', 'flexium-docs' ); ?> </span><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( ! empty( $args['nested'] ) && array() !== $fx_docs_node['children'] ) : ?>
					<ul class="fxc-tree">
						<?php
						fx_docs_get_template_part(
							'sidebar-tree',
							array(
								'node'    => array_merge( $fx_docs_node, array( 'docs' => array() ) ),
								'mode'    => 'category',
								'sidebar' => $fx_docs_sidebar,
							)
						);
						?>
					</ul>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
