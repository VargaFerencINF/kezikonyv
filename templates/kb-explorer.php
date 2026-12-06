<?php
/**
 * Knowledge base home, "explorer" design (per-KB setting `layout` =
 * explorer; a manual-type design in the style of the flexium.hu service
 * pages): a split hero (title, description, search, the recently updated
 * docs), then a sticky side navigation with the category icons and one card
 * per top-level category with its docs and sub-categories. The side
 * navigation follows the scrolling (assets/js/kb-explorer.js).
 *
 * Override: {theme}/flexium-docs/kb-explorer.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view     = fx_docs_view();
$fx_docs_kb       = get_queried_object();
$fx_docs_settings = $fx_docs_view->kb_settings( $fx_docs_kb );
$fx_docs_groups   = $fx_docs_view->groups( $fx_docs_kb, true );
$fx_docs_limit    = (int) $fx_docs_settings['docs_per_card'];
$fx_docs_headings = count( $fx_docs_groups ) > 1 || ( 1 === count( $fx_docs_groups ) && '' !== $fx_docs_groups[0]['label'] );
$fx_docs_cat_tag  = $fx_docs_headings ? 'h3' : 'h2';
$fx_docs_sub_tag  = $fx_docs_headings ? 'h4' : 'h3';

// Every doc of the KB with its terms and meta in a few queries.
$fx_docs_view->prime( array() );
$fx_docs_recent = $fx_docs_view->recent( $fx_docs_kb, 5 );
$fx_docs_total  = count( $fx_docs_view->kb_doc_ids( $fx_docs_kb ) );
$fx_docs_cats   = array_sum( array_map( static fn( array $g ): int => count( $g['nodes'] ), $fx_docs_groups ) );
$fx_docs_desc   = wp_strip_all_tags( (string) $fx_docs_kb->description );

/**
 * Doc rows of a list (helper of this template).
 *
 * @param int[] $ids   Doc ids.
 * @param int   $limit Max rows, 0 = all.
 */
$fx_docs_rows = static function ( array $ids, int $limit ) use ( $fx_docs_view ): void {
	$ids = $limit > 0 ? array_slice( $ids, 0, $limit ) : $ids;
	foreach ( $fx_docs_view->docs( $ids ) as $fx_docs_doc ) {
		printf(
			'<li><a class="fx-x-doc%1$s" href="%2$s"><span class="fx-x-doc-ic" aria-hidden="true">%3$s</span><span class="fx-x-doc-t">%4$s</span></a></li>',
			$fx_docs_view->is_video( $fx_docs_doc ) ? ' fx-x-doc--video' : '',
			esc_url( (string) get_permalink( $fx_docs_doc ) ),
			wp_kses( \Flexium\Docs\Front\Icons::svg( $fx_docs_view->is_video( $fx_docs_doc ) ? 'circle-play' : 'file-text', 18 ), \Flexium\Docs\Front\Icons::allowed_html() ),
			esc_html( get_the_title( $fx_docs_doc ) )
		);
	}
};

fx_docs_header();
?>
<div class="fx-docs fx-docs-home fx-docs-x fx-docs--bleed" id="fx-docs-home">
	<?php
	/** Fires at the start of the KB home. */
	do_action( 'fx_docs_before_kb_home', $fx_docs_kb );
	?>
	<section class="fx-x-hero" id="s01-hero" aria-labelledby="fx-x-h1">
		<div class="fx-x-in fx-x-hero-grid<?php echo array() === $fx_docs_recent ? ' fx-x-hero-grid--single' : ''; ?>">
			<div class="fx-x-hero-text">
				<p class="fx-x-eyebrow"><span class="fx-x-eyebrow-ic" aria-hidden="true"><?php fx_docs_icon( 'book', 16 ); ?></span><?php esc_html_e( 'Documentation', 'flexium-docs' ); ?></p>
				<h1 class="fx-x-h1" id="fx-x-h1"><?php echo esc_html( $fx_docs_kb->name ); ?></h1>
				<?php if ( '' !== $fx_docs_desc ) : ?>
					<p class="fx-x-lead"><?php echo esc_html( $fx_docs_desc ); ?></p>
				<?php endif; ?>
				<?php if ( $fx_docs_view->component( 'search', $fx_docs_kb ) ) : ?>
					<div class="fx-x-search"><div class="fx-docs-sc" data-slot="search"><?php fx_docs_get_template_part( 'search', array( 'kb' => $fx_docs_kb ) ); ?></div></div>
				<?php endif; ?>
				<ul class="fx-x-stats">
					<?php /* translators: %s: number of categories. */ ?>
					<li><?php echo esc_html( sprintf( _n( '%s category', '%s categories', $fx_docs_cats, 'flexium-docs' ), number_format_i18n( $fx_docs_cats ) ) ); ?></li>
					<?php /* translators: %s: number of docs. */ ?>
					<li><?php echo esc_html( sprintf( _n( '%s doc', '%s docs', $fx_docs_total, 'flexium-docs' ), number_format_i18n( $fx_docs_total ) ) ); ?></li>
				</ul>
			</div>
			<?php if ( array() !== $fx_docs_recent ) : ?>
				<aside class="fx-x-recent" aria-labelledby="fx-x-recent-h">
					<h2 class="fx-x-side-t" id="fx-x-recent-h"><span class="fx-x-side-ic" aria-hidden="true"><?php fx_docs_icon( 'calendar', 18 ); ?></span><?php esc_html_e( 'Recently updated', 'flexium-docs' ); ?></h2>
					<ol class="fx-x-recent-list">
						<?php foreach ( $fx_docs_recent as $fx_docs_doc ) : ?>
							<li><a href="<?php echo esc_url( (string) get_permalink( $fx_docs_doc ) ); ?>"><span class="fx-x-recent-t"><?php echo esc_html( get_the_title( $fx_docs_doc ) ); ?></span><time datetime="<?php echo esc_attr( get_the_modified_date( 'Y-m-d', $fx_docs_doc ) ); ?>"><?php echo esc_html( get_the_modified_date( '', $fx_docs_doc ) ); ?></time></a></li>
						<?php endforeach; ?>
					</ol>
				</aside>
			<?php endif; ?>
		</div>
	</section>

	<section class="fx-x-body" id="s02-kategoriak" aria-label="<?php esc_attr_e( 'Categories', 'flexium-docs' ); ?>">
		<div class="fx-x-in fx-x-grid">
			<?php if ( $fx_docs_cats > 1 ) : ?>
				<nav class="fx-x-nav" aria-label="<?php esc_attr_e( 'Categories of the knowledge base', 'flexium-docs' ); ?>" data-fx-docs-explorer-nav>
					<?php foreach ( $fx_docs_groups as $fx_docs_group ) : ?>
						<?php if ( $fx_docs_headings && '' !== $fx_docs_group['label'] ) : ?>
							<p class="fx-x-nav-g"><?php echo esc_html( $fx_docs_group['label'] ); ?></p>
						<?php endif; ?>
						<ul class="fx-x-nav-list">
							<?php foreach ( $fx_docs_group['nodes'] as $fx_docs_node ) : ?>
								<li><a class="fx-x-nav-a" href="#fx-x-c-<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>"><span class="fx-x-nav-ic" aria-hidden="true"><?php fx_docs_category_icon( $fx_docs_node, 18, '', true ); ?></span><span class="fx-x-nav-t"><?php echo esc_html( $fx_docs_node['name'] ); ?></span><span class="fx-x-nav-n"><span class="fx-docs-sr"><?php esc_html_e( 'Docs:', 'flexium-docs' ); ?> </span><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
			<div class="fx-x-main">
				<?php foreach ( $fx_docs_groups as $fx_docs_group ) : ?>
					<div class="fx-x-group" id="<?php echo esc_attr( $fx_docs_group['id'] ); ?>">
						<?php if ( $fx_docs_headings && '' !== $fx_docs_group['label'] ) : ?>
							<h2 class="fx-x-gt"><span class="fx-x-gt-ic" aria-hidden="true"><?php fx_docs_icon( (string) $fx_docs_group['icon'], 20 ); ?></span><?php echo esc_html( $fx_docs_group['label'] ); ?></h2>
						<?php endif; ?>
						<?php
						foreach ( $fx_docs_group['nodes'] as $fx_docs_node ) :
							$fx_docs_term = get_term( (int) $fx_docs_node['id'] );
							$fx_docs_cdes = $fx_docs_term instanceof WP_Term ? wp_trim_words( wp_strip_all_tags( (string) $fx_docs_term->description ), 40 ) : '';
							$fx_docs_url  = get_term_link( (int) $fx_docs_node['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
							$fx_docs_url  = is_string( $fx_docs_url ) ? $fx_docs_url : '';
							$fx_docs_hid  = 'fx-x-c-' . $fx_docs_node['id'] . '-h';
							?>
							<section class="fx-x-cat" id="fx-x-c-<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>" aria-labelledby="<?php echo esc_attr( $fx_docs_hid ); ?>" data-id="<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>">
								<header class="fx-x-cat-head">
									<span class="fx-x-cat-ic" aria-hidden="true"><?php fx_docs_category_icon( $fx_docs_node, 24, '', true ); ?></span>
									<div class="fx-x-cat-hd">
										<<?php echo tag_escape( $fx_docs_cat_tag ); ?> class="fx-x-cat-t" id="<?php echo esc_attr( $fx_docs_hid ); ?>"><a href="<?php echo esc_url( $fx_docs_url ); ?>"><?php echo esc_html( $fx_docs_node['name'] ); ?></a></<?php echo tag_escape( $fx_docs_cat_tag ); ?>>
										<?php if ( '' !== $fx_docs_cdes ) : ?>
											<p class="fx-x-cat-d"><?php echo esc_html( $fx_docs_cdes ); ?></p>
										<?php endif; ?>
									</div>
									<?php /* translators: %s: number of docs. */ ?>
									<span class="fx-x-pill"><?php echo esc_html( sprintf( _n( '%s doc', '%s docs', (int) $fx_docs_node['total'], 'flexium-docs' ), number_format_i18n( (int) $fx_docs_node['total'] ) ) ); ?></span>
								</header>
								<?php if ( array() !== $fx_docs_node['docs'] ) : ?>
									<ul class="fx-x-docs" data-slot="doc-list"><?php $fx_docs_rows( $fx_docs_node['docs'], $fx_docs_limit ); ?></ul>
								<?php elseif ( 0 === (int) $fx_docs_node['total'] ) : ?>
									<p class="fx-x-empty"><?php esc_html_e( 'No docs in this category yet.', 'flexium-docs' ); ?></p>
								<?php endif; ?>
								<?php if ( array() !== $fx_docs_node['children'] ) : ?>
									<div class="fx-x-subs">
										<?php
										foreach ( $fx_docs_node['children'] as $fx_docs_child ) :
											$fx_docs_curl = get_term_link( (int) $fx_docs_child['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
											?>
											<div class="fx-x-sub">
												<<?php echo tag_escape( $fx_docs_sub_tag ); ?> class="fx-x-sub-t"><a href="<?php echo esc_url( is_string( $fx_docs_curl ) ? $fx_docs_curl : '' ); ?>"><span class="fx-x-sub-ic" aria-hidden="true"><?php fx_docs_icon( 'folder', 16 ); ?></span><span><?php echo esc_html( $fx_docs_child['name'] ); ?></span></a><span class="fx-x-sub-n"><?php echo esc_html( number_format_i18n( (int) $fx_docs_child['total'] ) ); ?></span></<?php echo tag_escape( $fx_docs_sub_tag ); ?>>
												<?php if ( array() !== $fx_docs_child['docs'] ) : ?>
													<ul class="fx-x-docs fx-x-docs--sub"><?php $fx_docs_rows( $fx_docs_child['docs'], $fx_docs_limit > 0 ? min( $fx_docs_limit, 4 ) : 4 ); ?></ul>
												<?php elseif ( array() !== $fx_docs_child['children'] ) : ?>
													<ul class="fx-x-docs fx-x-docs--sub">
														<?php
														foreach ( array_slice( $fx_docs_child['children'], 0, 4 ) as $fx_docs_grand ) :
															$fx_docs_gurl = get_term_link( (int) $fx_docs_grand['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
															?>
															<li><a class="fx-x-doc" href="<?php echo esc_url( is_string( $fx_docs_gurl ) ? $fx_docs_gurl : '' ); ?>"><span class="fx-x-doc-ic" aria-hidden="true"><?php fx_docs_icon( 'folder', 18 ); ?></span><span class="fx-x-doc-t"><?php echo esc_html( $fx_docs_grand['name'] ); ?></span></a></li>
														<?php endforeach; ?>
													</ul>
												<?php endif; ?>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
								<?php if ( '' !== $fx_docs_url ) : ?>
									<p class="fx-x-more"><a href="<?php echo esc_url( $fx_docs_url ); ?>"><?php esc_html_e( 'Open the category', 'flexium-docs' ); ?><span class="fx-docs-sr">: <?php echo esc_html( $fx_docs_node['name'] ); ?></span><span class="fx-x-more-ic" aria-hidden="true"><?php fx_docs_icon( 'arrow-right', 16 ); ?></span></a></p>
								<?php endif; ?>
							</section>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
				<?php if ( array() === $fx_docs_groups ) : ?>
					<p class="fx-docs-empty"><?php esc_html_e( 'This knowledge base has no categories yet.', 'flexium-docs' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	</section>
	<?php
	/** Fires at the end of the KB home. */
	do_action( 'fx_docs_after_kb_home', $fx_docs_kb );
	?>
</div>
<?php
fx_docs_footer();
