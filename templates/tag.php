<?php
/**
 * Tag archive: header and the tagged docs (category page components).
 *
 * Override: {theme}/flexium-docs/tag.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_tag = get_queried_object();
$fx_docs_ids = array();
while ( have_posts() ) {
	the_post();
	$fx_docs_ids[] = get_the_ID();
}
wp_reset_postdata();

fx_docs_header();
?>
<div class="fx-docs fx-docs-cat fx-docs--bleed" id="fx-docs-cat">
	<?php
	fx_docs_get_template_part(
		'header',
		array(
			'title'       => $fx_docs_tag->name,
			'icon'        => 'files',
			'count'       => count( $fx_docs_ids ),
			'description' => term_description( $fx_docs_tag ),
			'kb'          => null,
			'image'       => '',
		)
	);
	?>
	<div class="fxc-layout" id="s02-tartalom">
		<div class="fxd-in fxc-grid fxc-grid--wide">
			<div class="fxc-main" id="s04-dokumentumok">
				<?php if ( array() !== $fx_docs_ids ) : ?>
					<div class="fxc-direct"><?php fx_docs_get_template_part( 'doc-list', array( 'ids' => $fx_docs_ids ) ); ?></div>
				<?php else : ?>
					<p class="fx-docs-empty"><?php esc_html_e( 'No docs with this tag.', 'flexium-docs' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>
<?php
fx_docs_footer();
