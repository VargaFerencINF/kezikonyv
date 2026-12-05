<?php
/**
 * Docs root (/dokumentacio/): hero with search over every KB and one card
 * per knowledge base. Built from the landing page components (the mockups
 * have no separate root page).
 *
 * Override: {theme}/flexium-docs/archive-docs-root.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view  = fx_docs_view();
$fx_docs_kbs   = fx_docs_get_knowledge_bases();
$fx_docs_image = $fx_docs_view->header_image( $fx_docs_kbs[0] ?? null );

fx_docs_header();
?>
<div class="fx-docs fx-docs-home fx-docs--bleed" id="fx-docs-home">
	<?php
	/** Fires at the start of the docs root. */
	do_action( 'fx_docs_before_root' );

	fx_docs_get_template_part(
		'hero',
		array(
			'title' => (string) get_post_type_object( \Flexium\Docs\Content\PostTypes::POST_TYPE )->labels->name,
			'kb'    => null,
			'image' => $fx_docs_image,
		)
	);
	?>
	<section class="fxd-sec fxd-sec--first fxd-sec--last" id="fxd-kbs" aria-labelledby="fxd-kbs-h">
		<div class="fxd-in">
			<div class="fxd-folder fxd-folder--a fxd-folder--t0">
				<div class="fxd-tab"><span class="fxd-tab-ic" aria-hidden="true"><?php fx_docs_icon( 'book', 22 ); ?></span><h2 class="fxd-h2" id="fxd-kbs-h"><?php esc_html_e( 'Knowledge bases', 'flexium-docs' ); ?></h2></div>
				<div class="fxd-folder-body">
					<div class="betterdocs-category-grid-wrapper">
						<div class="betterdocs-category-grid-inner-wrapper betterdocs-category-grid grid layout-flex">
							<?php foreach ( $fx_docs_kbs as $fx_docs_kb ) : ?>
								<?php $fx_docs_url = get_term_link( $fx_docs_kb ); ?>
								<article class="betterdocs-single-category-wrapper category-grid default" data-id="<?php echo esc_attr( (string) $fx_docs_kb->term_id ); ?>">
									<div class="betterdocs-single-category-inner">
										<div class="betterdocs-category-header">
											<div class="betterdocs-category-header-inner">
												<div class="betterdocs-category-icon"><img class="betterdocs-category-icon-img" src="<?php echo esc_url( Flexium\Docs\Front\Icons::data_uri( 'book' ), array( 'data' ) ); ?>" alt="" width="24" height="24"></div>
												<h3 class="betterdocs-category-title"><a href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>"><?php echo esc_html( $fx_docs_kb->name ); ?></a></h3>
												<div class="betterdocs-category-items-counts" data-count="<?php echo esc_attr( (string) $fx_docs_kb->count ); ?>"><span><span class="fx-docs-sr"><?php esc_html_e( 'Docs:', 'flexium-docs' ); ?> </span><?php echo esc_html( number_format_i18n( (int) $fx_docs_kb->count ) ); ?></span></div>
											</div>
										</div>
										<?php if ( '' !== $fx_docs_kb->description ) : ?>
											<div class="betterdocs-body"><p class="fx-docs-kb-desc"><?php echo esc_html( $fx_docs_kb->description ); ?></p></div>
										<?php endif; ?>
									</div>
								</article>
							<?php endforeach; ?>
						</div>
					</div>
					<?php if ( array() === $fx_docs_kbs ) : ?>
						<p class="fx-docs-empty"><?php esc_html_e( 'There are no knowledge bases yet.', 'flexium-docs' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</section>
	<?php
	/** Fires at the end of the docs root. */
	do_action( 'fx_docs_after_root' );
	?>
</div>
<?php
fx_docs_footer();
