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
	<div class="fx-docs fx-docs-doc fx-docs--bleed" id="fx-docs-doc" data-fx-docs-video-label="<?php /* translators: %s: video title. */ echo esc_attr__( 'Play video: %s', 'flexium-docs' ); ?>" data-fx-docs-video-default="<?php esc_attr_e( 'Play video', 'flexium-docs' ); ?>">
		<?php
		// Print only (assets/css/fx-docs-print.css): site logo / name and the KB above the title.
		$fx_docs_logo = (int) get_theme_mod( 'custom_logo' );
		$fx_docs_logo = $fx_docs_logo ? (string) wp_get_attachment_image_url( $fx_docs_logo, 'medium' ) : '';
		?>
		<div class="fx-docs-print-brand" aria-hidden="true">
			<?php if ( '' !== $fx_docs_logo ) : ?>
				<img class="fx-docs-print-logo no-lazy skip-lazy" data-no-lazy="1" src="<?php echo esc_url( $fx_docs_logo ); ?>" alt="">
			<?php else : ?>
				<span class="fx-docs-print-site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
			<?php endif; ?>
			<span class="fx-docs-print-kb"><?php echo esc_html( null !== $fx_docs_kb ? $fx_docs_kb->name : '' ); ?></span>
		</div>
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
		<div class="fx-docs-print-foot" aria-hidden="true">
			<?php
			/* translators: 1: page address, 2: date. */
			echo esc_html( sprintf( __( 'Source: %1$s · Printed: %2$s', 'flexium-docs' ), (string) get_permalink(), wp_date( (string) get_option( 'date_format' ) ) ) );
			?>
		</div>
		<dialog class="fxa-lb" aria-label="<?php esc_attr_e( 'Image', 'flexium-docs' ); ?>"><button class="fxc-close" type="button" aria-label="<?php esc_attr_e( 'Close', 'flexium-docs' ); ?>"><?php fx_docs_icon( 'close', 20 ); ?></button></dialog>
	</div>
	<?php
endwhile;

fx_docs_footer();
