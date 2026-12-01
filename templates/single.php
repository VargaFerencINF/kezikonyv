<?php
/**
 * Single doc (mockup: flexium-kezikonyv-cikk-v1.html): header, sidebar,
 * article, footer row, previous / next, right rail (table of contents and
 * popular docs come in phase 6 through fx_docs_single_rail).
 *
 * Override: {theme}/flexium-docs/single.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view = fx_docs_view();

fx_docs_header();

while ( have_posts() ) :
	the_post();
	$fx_docs_doc      = get_post();
	$fx_docs_kb       = $fx_docs_view->current_kb();
	$fx_docs_category = fx_docs_get_doc_url_category( $fx_docs_doc );
	?>
	<div class="fx-docs fx-docs-doc fx-docs--bleed" id="fx-docs-doc">
		<?php
		fx_docs_get_template_part(
			'header',
			array(
				'title'    => get_the_title(),
				'icon'     => 'file-text',
				'updated'  => $fx_docs_doc,
				'kb'       => $fx_docs_kb,
				'image'    => $fx_docs_view->header_image( $fx_docs_kb ),
				'title_id' => 'fxa-title',
			)
		);
		?>
		<div class="fxa-layout" id="s02-tartalom">
			<div class="fxd-in fxa-grid">
				<?php
				if ( null !== $fx_docs_kb && $fx_docs_view->component( 'sidebar', $fx_docs_kb ) ) {
					fx_docs_get_template_part(
						'sidebar',
						array(
							'kb'      => $fx_docs_kb,
							'mode'    => 'single',
							'sidebar' => $fx_docs_view->sidebar( $fx_docs_kb, null !== $fx_docs_category ? $fx_docs_category->term_id : 0, $fx_docs_doc->ID ),
						)
					);
				}
				?>
				<div class="fxa-main" id="s04-cikk">
					<?php
					/** Fires before the doc article. */
					do_action( 'fx_docs_before_single_content', $fx_docs_doc );
					?>
					<article class="fxa-article" aria-labelledby="fxa-title">
						<div class="fxa-body" data-slot="doc-content"><?php the_content(); ?></div>
					</article>
					<div class="fxa-after">
						<div class="fxa-foot">
							<?php
							fx_docs_get_template_part( 'updated', array( 'doc' => $fx_docs_doc ) );
							fx_docs_get_template_part( 'share', array( 'links' => $fx_docs_view->share_links( (string) get_permalink(), get_the_title() ) ) );
							?>
						</div>
						<?php
						if ( $fx_docs_view->component( 'prev_next', $fx_docs_kb ) ) {
							fx_docs_get_template_part( 'doc-nav', $fx_docs_view->adjacent( $fx_docs_doc ) );
						}

						/** Fires after the doc footer row (feedback, related docs: phase 6). */
						do_action( 'fx_docs_after_single_content', $fx_docs_doc );
						?>
					</div>
				</div>
				<div class="fxa-rail">
					<?php
					/** Fires in the right rail (table of contents, popular docs: phase 6). */
					do_action( 'fx_docs_single_rail', $fx_docs_doc );
					?>
				</div>
			</div>
		</div>
		<?php if ( null !== $fx_docs_kb && $fx_docs_view->component( 'sidebar', $fx_docs_kb ) ) : ?>
			<button class="fxc-fab" type="button" aria-label="<?php echo esc_attr( $fx_docs_kb->name ); ?>" aria-controls="s03-kategoriak" aria-expanded="false"><?php fx_docs_icon( 'sidebar', 22 ); ?></button>
			<div class="fxc-scrim" hidden></div>
		<?php endif; ?>
		<dialog class="fxa-lb" aria-label="<?php esc_attr_e( 'Image', 'flexium-docs' ); ?>"><button class="fxc-close" type="button" aria-label="<?php esc_attr_e( 'Close', 'flexium-docs' ); ?>"><?php fx_docs_icon( 'close', 20 ); ?></button><img src="data:," alt=""></dialog>
	</div>
	<?php
endwhile;

fx_docs_footer();
