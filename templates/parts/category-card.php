<?php
/**
 * Category card of the KB landing page (mockup: BetterDocs category grid
 * card): icon, title, doc count, docs, collapsible sub-categories and the
 * "Tovább" link.
 *
 * Override: {theme}/flexium-docs/parts/category-card.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args {
 *     node: array, limit: int, title_tag: string,
 *     show_icon, show_count, nested, show_docs: bool (default true; shortcodes)
 * }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view  = fx_docs_view();
$fx_docs_node  = $args['node'];
$fx_docs_limit = (int) ( $args['limit'] ?? 0 );
$fx_docs_tag   = in_array( $args['title_tag'] ?? 'h3', array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $args['title_tag'] : 'h3';
$fx_docs_ids   = $fx_docs_limit > 0 ? array_slice( $fx_docs_node['docs'], 0, $fx_docs_limit ) : $fx_docs_node['docs'];
$fx_docs_flags = array(
	'icon'   => (bool) ( $args['show_icon'] ?? true ),
	'count'  => (bool) ( $args['show_count'] ?? true ),
	'nested' => (bool) ( $args['nested'] ?? true ),
	'docs'   => (bool) ( $args['show_docs'] ?? true ),
);
if ( ! $fx_docs_flags['docs'] ) {
	$fx_docs_ids = array();
}
$fx_docs_url  = get_term_link( $fx_docs_node['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
$fx_docs_more = ( $fx_docs_limit > 0 && count( $fx_docs_node['docs'] ) > $fx_docs_limit ) || array() !== $fx_docs_node['children'] || ! ( $args['show_docs'] ?? true );
?>
<article class="betterdocs-single-category-wrapper category-grid default" data-id="<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>">
	<div class="betterdocs-single-category-inner">
		<div class="betterdocs-category-header">
			<div class="betterdocs-category-header-inner">
				<?php if ( $fx_docs_flags['icon'] ) : ?>
					<div class="betterdocs-category-icon"><img class="betterdocs-category-icon-img" src="<?php echo esc_url( $fx_docs_view->category_icon_src( $fx_docs_node ), array( 'http', 'https', 'data' ) ); ?>" alt="" width="24" height="24" loading="lazy"></div>
				<?php endif; ?>
				<<?php echo esc_attr( $fx_docs_tag ); ?> class="betterdocs-category-title"><?php echo esc_html( $fx_docs_node['name'] ); ?></<?php echo esc_attr( $fx_docs_tag ); ?>>
				<?php if ( $fx_docs_flags['count'] ) : ?>
					<div class="betterdocs-category-items-counts" data-count="<?php echo esc_attr( (string) $fx_docs_node['total'] ); ?>"><span><span class="fx-docs-sr"><?php esc_html_e( 'Docs:', 'flexium-docs' ); ?> </span><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span></div>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( array() !== $fx_docs_ids || ( $fx_docs_flags['nested'] && $fx_docs_flags['docs'] && array() !== $fx_docs_node['children'] ) ) : ?>
		<div class="betterdocs-body">
			<ul class="betterdocs-articles-list">
				<?php
				fx_docs_get_template_part(
					'card-items',
					array(
						'ids'      => $fx_docs_ids,
						'children' => $fx_docs_flags['nested'] && $fx_docs_flags['docs'] ? $fx_docs_node['children'] : array(),
					)
				);
				?>
			</ul>
		</div>
		<?php endif; ?>
		<?php if ( $fx_docs_more && is_string( $fx_docs_url ) ) : ?>
			<div class="betterdocs-footer">
				<a class="docs-cat-link-btn betterdocs-category-link-btn" href="<?php echo esc_url( $fx_docs_url ); ?>"><?php esc_html_e( 'More', 'flexium-docs' ); ?><span class="fx-docs-sr">: <?php echo esc_html( $fx_docs_node['name'] ); ?></span> <i aria-hidden="true"></i></a>
			</div>
		<?php endif; ?>
	</div>
</article>
