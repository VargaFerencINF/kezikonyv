<?php
/**
 * Category archive (mockup: flexium-kezikonyv-kategoria-v1.html): header,
 * sidebar, the category's own docs and its sub-categories as folders.
 *
 * Override: {theme}/flexium-docs/category.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view     = fx_docs_view();
$fx_docs_category = get_queried_object();
$fx_docs_kb       = $fx_docs_view->current_kb();
$fx_docs_node     = $fx_docs_view->node( $fx_docs_category->term_id );

fx_docs_header();
?>
<div class="fx-docs fx-docs-cat fx-docs--bleed" id="fx-docs-cat">
	<?php
	fx_docs_get_template_part(
		'header',
		array(
			'title'       => $fx_docs_category->name,
			'icon'        => 'folder-open',
			'count'       => null !== $fx_docs_node ? (int) $fx_docs_node['total'] : 0,
			'description' => term_description( $fx_docs_category ),
			'kb'          => $fx_docs_kb,
			'image'       => $fx_docs_view->header_image( $fx_docs_kb ),
		)
	);
	?>
	<div class="fxc-layout" id="s02-tartalom">
		<div class="fxd-in fxc-grid">
			<?php
			if ( null !== $fx_docs_kb && $fx_docs_view->component( 'sidebar', $fx_docs_kb ) ) {
				fx_docs_get_template_part(
					'sidebar',
					array(
						'kb'      => $fx_docs_kb,
						'mode'    => 'category',
						'sidebar' => $fx_docs_view->sidebar( $fx_docs_kb, $fx_docs_category->term_id ),
					)
				);
			}
			?>
			<div class="fxc-main" id="s04-dokumentumok">
				<?php
				/** Fires before the docs of a category archive. */
				do_action( 'fx_docs_before_category_content', $fx_docs_category );

				if ( null !== $fx_docs_node && array() !== $fx_docs_node['docs'] ) :
					?>
					<div class="fxc-direct"><?php fx_docs_get_template_part( 'doc-list', array( 'ids' => $fx_docs_node['docs'] ) ); ?></div>
					<?php
				endif;

				foreach ( null !== $fx_docs_node ? $fx_docs_node['children'] : array() as $fx_docs_i => $fx_docs_child ) {
					fx_docs_get_template_part(
						'subcategory',
						array(
							'node'  => $fx_docs_child,
							'level' => 0,
							'index' => $fx_docs_i,
						)
					);
				}

				if ( null === $fx_docs_node || 0 === (int) $fx_docs_node['total'] ) :
					?>
					<p class="fx-docs-empty"><?php esc_html_e( 'This category has no docs yet.', 'flexium-docs' ); ?></p>
					<?php
				endif;

				/** Fires after the docs of a category archive. */
				do_action( 'fx_docs_after_category_content', $fx_docs_category );
				?>
			</div>
		</div>
	</div>
	<?php if ( null !== $fx_docs_kb && $fx_docs_view->component( 'sidebar', $fx_docs_kb ) ) : ?>
		<button class="fxc-fab" type="button" aria-label="<?php echo esc_attr( $fx_docs_kb->name ); ?>" aria-controls="s03-kategoriak" aria-expanded="false"><?php fx_docs_icon( 'sidebar', 22 ); ?></button>
		<div class="fxc-scrim" hidden></div>
	<?php endif; ?>
</div>
<?php
fx_docs_footer();
