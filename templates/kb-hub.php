<?php
/**
 * Knowledge base home, "hub" design (per-KB setting `layout` = hub; the
 * Tudásbázis of the old site): the clean hero with the search, then the
 * categories as a list of large rows that lead to their category pages
 * (no docs listed in them), grouped by the landing groups, and the popular
 * docs next to them.
 *
 * Override: {theme}/flexium-docs/kb-hub.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view     = fx_docs_view();
$fx_docs_kb       = get_queried_object();
$fx_docs_settings = $fx_docs_view->kb_settings( $fx_docs_kb );
$fx_docs_groups   = $fx_docs_view->groups( $fx_docs_kb, true );
$fx_docs_limit    = (int) $fx_docs_settings['popular_limit'];
$fx_docs_popular  = $fx_docs_limit > 0 ? $fx_docs_view->popular( $fx_docs_kb, $fx_docs_limit ) : array();
$fx_docs_headings = count( $fx_docs_groups ) > 1 || ( 1 === count( $fx_docs_groups ) && '' !== $fx_docs_groups[0]['label'] );

// Category terms (descriptions) and docs in a few queries.
$fx_docs_view->prime( array() );

fx_docs_header();
?>
<div class="fx-docs fx-docs-home fx-docs-hub fx-docs--bleed" id="fx-docs-home">
	<?php
	/** Fires at the start of the KB home. */
	do_action( 'fx_docs_before_kb_home', $fx_docs_kb );

	fx_docs_get_template_part(
		'hero',
		array(
			'title' => $fx_docs_kb->name,
			'kb'    => $fx_docs_kb,
			'image' => $fx_docs_view->header_image( $fx_docs_kb ),
		)
	);
	?>
	<section class="fx-hub<?php echo array() === $fx_docs_popular ? ' fx-hub--single' : ''; ?>" id="s02-kategoriak" aria-labelledby="fx-hub-h">
		<div class="fxd-in fx-hub-grid">
			<div class="fx-hub-main">
				<h2 class="fx-docs-sr" id="fx-hub-h"><?php esc_html_e( 'Categories', 'flexium-docs' ); ?></h2>
				<?php foreach ( $fx_docs_groups as $fx_docs_group ) : ?>
					<div class="fx-hub-group" id="<?php echo esc_attr( $fx_docs_group['id'] ); ?>">
						<?php if ( $fx_docs_headings && '' !== $fx_docs_group['label'] ) : ?>
							<h2 class="fx-hub-gt"><span class="fx-hub-gt-ic" aria-hidden="true"><?php fx_docs_icon( (string) $fx_docs_group['icon'], 20 ); ?></span><?php echo esc_html( $fx_docs_group['label'] ); ?></h2>
						<?php endif; ?>
						<ul class="fx-hub-list">
							<?php
							foreach ( $fx_docs_group['nodes'] as $fx_docs_node ) :
								$fx_docs_term = get_term( (int) $fx_docs_node['id'] );
								$fx_docs_desc = $fx_docs_term instanceof WP_Term ? wp_trim_words( wp_strip_all_tags( (string) $fx_docs_term->description ), 22 ) : '';
								$fx_docs_url  = get_term_link( (int) $fx_docs_node['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
								?>
								<li>
									<a class="fx-hub-cat" href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>" data-id="<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>">
										<span class="fx-hub-ic" aria-hidden="true"><img src="<?php echo esc_url( $fx_docs_view->category_icon_src( $fx_docs_node ), array( 'http', 'https', 'data' ) ); ?>" alt="" width="48" height="48" loading="lazy"></span>
										<span class="fx-hub-body">
											<h3 class="fx-hub-title"><?php echo esc_html( $fx_docs_node['name'] ); ?></h3>
											<?php if ( '' !== $fx_docs_desc ) : ?>
												<span class="fx-hub-desc"><?php echo esc_html( $fx_docs_desc ); ?></span>
											<?php endif; ?>
										</span>
										<span class="fx-hub-count"><span class="fx-docs-sr"><?php esc_html_e( 'Docs:', 'flexium-docs' ); ?> </span><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span>
										<span class="fx-hub-arrow" aria-hidden="true"></span>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
				<?php if ( array() === $fx_docs_groups ) : ?>
					<p class="fx-docs-empty"><?php esc_html_e( 'This knowledge base has no categories yet.', 'flexium-docs' ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( array() !== $fx_docs_popular ) : ?>
				<aside class="fx-hub-side" aria-labelledby="fx-hub-pop-h">
					<div class="fx-hub-pop" data-slot="popular-docs">
						<h2 class="fx-hub-pop-t" id="fx-hub-pop-h"><span class="fx-hub-gt-ic" aria-hidden="true"><?php fx_docs_icon( 'files', 18 ); ?></span><?php esc_html_e( 'Popular docs', 'flexium-docs' ); ?></h2>
						<ol class="fx-hub-pop-list">
							<?php foreach ( $fx_docs_view->docs( wp_list_pluck( $fx_docs_popular, 'ID' ) ) as $fx_docs_doc ) : ?>
								<li><a href="<?php echo esc_url( (string) get_permalink( $fx_docs_doc ) ); ?>"><?php echo esc_html( get_the_title( $fx_docs_doc ) ); ?></a></li>
							<?php endforeach; ?>
						</ol>
					</div>
				</aside>
			<?php endif; ?>
		</div>
	</section>
	<?php
	/** Fires at the end of the KB home. */
	do_action( 'fx_docs_after_kb_home', $fx_docs_kb );
	?>
</div>
<?php
fx_docs_footer();
