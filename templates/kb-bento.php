<?php
/**
 * Knowledge base home, "bento" design (per-KB setting `layout` = bento; a
 * knowledge-base-type design in the style of the flexium.hu module pages):
 * a split hero with the search and a mosaic of the category icons, an index
 * panel with every category as a chip, then the categories as a bento grid
 * of cards that lead to the category pages (no docs listed in them), and the
 * popular and the recently updated docs at the end.
 *
 * Override: {theme}/flexium-docs/kb-bento.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view     = fx_docs_view();
$fx_docs_kb       = get_queried_object();
$fx_docs_settings = $fx_docs_view->kb_settings( $fx_docs_kb );
$fx_docs_groups   = $fx_docs_view->groups( $fx_docs_kb, true );
$fx_docs_headings = count( $fx_docs_groups ) > 1 || ( 1 === count( $fx_docs_groups ) && '' !== $fx_docs_groups[0]['label'] );
$fx_docs_limit    = (int) $fx_docs_settings['popular_limit'];

$fx_docs_view->prime( array() );
$fx_docs_popular = $fx_docs_limit > 0 ? $fx_docs_view->popular( $fx_docs_kb, min( $fx_docs_limit, 6 ) ) : array();
$fx_docs_recent  = $fx_docs_view->recent( $fx_docs_kb, 6 );
$fx_docs_desc    = wp_strip_all_tags( (string) $fx_docs_kb->description );
$fx_docs_nodes   = array_merge( ...array_values( array_map( static fn( array $g ): array => $g['nodes'], $fx_docs_groups ) ) );
// Mosaic: the category icons in full rows of 6 (at least 3 rows, at most 4),
// topped up with docs icons; the last row filled with the brand colour like on the site.
$fx_docs_tiles = array_slice( $fx_docs_nodes, 0, 24 );
$fx_docs_fill  = array( 'lucide:book-open-text', 'lucide:file-text', 'lucide:layers', 'lucide:circle-question-mark', 'lucide:life-buoy', 'lucide:list-checks', 'lucide:library', 'lucide:lightbulb', 'lucide:graduation-cap', 'lucide:compass', 'lucide:sparkles', 'lucide:workflow' );
$fx_docs_size  = min( 24, max( 18, (int) ceil( count( $fx_docs_tiles ) / 6 ) * 6 ) );
$fx_docs_more  = $fx_docs_size - count( $fx_docs_tiles );
for ( $fx_docs_i = 0; $fx_docs_i < $fx_docs_more; $fx_docs_i++ ) {
	$fx_docs_tiles[] = array( 'icon' => $fx_docs_fill[ $fx_docs_i % 12 ] );
}
$fx_docs_hi = $fx_docs_size - 6;

/*
 * Bento rhythm in a 3-column grid: the first card of each group spans two
 * columns (filled with the brand colour in the first group), long texts too;
 * a wide card that would not fit at the end of a row becomes narrow, and the
 * last card stretches over what is left of the last row.
 */
$fx_docs_spans = static function ( array $nodes ): array {
	$spans = array();
	$col   = 0;
	foreach ( $nodes as $i => $node ) {
		$term = get_term( (int) $node['id'] );
		$long = $term instanceof WP_Term && mb_strlen( wp_strip_all_tags( (string) $term->description ) ) > 190;
		$span = ( 0 === $i || $long ) && count( $nodes ) > 1 ? 2 : 1;
		if ( $col + $span > 3 ) {
			$span = 3 - $col;
		}
		$spans[ $i ] = $span;
		$col         = ( $col + $span ) % 3;
	}
	if ( $col > 0 && array() !== $spans ) {
		$last           = array_key_last( $spans );
		$spans[ $last ] = min( 3, $spans[ $last ] + 3 - $col );
	}

	return $spans;
};

fx_docs_header();
?>
<div class="fx-docs fx-docs-home fx-docs-b fx-docs--bleed" id="fx-docs-home">
	<?php
	/** Fires at the start of the KB home. */
	do_action( 'fx_docs_before_kb_home', $fx_docs_kb );
	?>
	<section class="fx-b-hero" id="s01-hero" aria-labelledby="fx-b-h1">
		<div class="fx-b-in fx-b-hero-grid<?php echo count( $fx_docs_nodes ) < 3 ? ' fx-b-hero-grid--single' : ''; ?>">
			<div class="fx-b-hero-text">
				<p class="fx-b-eyebrow"><span aria-hidden="true"><?php fx_docs_icon( 'book', 16 ); ?></span><?php esc_html_e( 'Documentation', 'flexium-docs' ); ?></p>
				<h1 class="fx-b-h1" id="fx-b-h1"><?php echo esc_html( $fx_docs_kb->name ); ?></h1>
				<?php if ( '' !== $fx_docs_desc ) : ?>
					<p class="fx-b-lead"><?php echo esc_html( $fx_docs_desc ); ?></p>
				<?php endif; ?>
				<?php if ( $fx_docs_view->component( 'search', $fx_docs_kb ) ) : ?>
					<div class="fx-b-search"><div class="fx-docs-sc" data-slot="search"><?php fx_docs_get_template_part( 'search', array( 'kb' => $fx_docs_kb ) ); ?></div></div>
				<?php endif; ?>
				<?php if ( $fx_docs_headings && count( $fx_docs_groups ) > 1 ) : ?>
					<p class="fx-b-jump">
						<?php foreach ( $fx_docs_groups as $fx_docs_i => $fx_docs_group ) : ?>
							<a class="fx-b-btn<?php echo 0 === $fx_docs_i ? ' fx-b-btn--pri' : ''; ?>" href="#<?php echo esc_attr( $fx_docs_group['id'] ); ?>"><span class="fx-b-btn-ic" aria-hidden="true"><?php fx_docs_icon( (string) $fx_docs_group['icon'], 16 ); ?></span><?php echo esc_html( '' !== $fx_docs_group['label'] ? $fx_docs_group['label'] : __( 'Categories', 'flexium-docs' ) ); ?><span class="fx-b-btn-ar" aria-hidden="true"><?php fx_docs_icon( 'lucide:arrow-down', 15 ); ?></span></a>
						<?php endforeach; ?>
					</p>
				<?php endif; ?>
			</div>
			<?php if ( count( $fx_docs_nodes ) >= 3 ) : ?>
				<div class="fx-b-mosaic" aria-hidden="true">
					<span class="fx-b-plate"></span>
					<span class="fx-b-tiles">
						<?php foreach ( $fx_docs_tiles as $fx_docs_i => $fx_docs_node ) : ?>
							<span class="fx-b-tile<?php echo $fx_docs_i >= $fx_docs_hi ? ' fx-b-tile--hi' : ''; ?>"><?php fx_docs_category_icon( $fx_docs_node, 20, '', true ); ?></span>
						<?php endforeach; ?>
					</span>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( count( $fx_docs_nodes ) > 3 ) : ?>
		<section class="fx-b-index" aria-label="<?php esc_attr_e( 'Overview', 'flexium-docs' ); ?>">
			<div class="fx-b-in">
				<div class="fx-b-panel">
					<?php foreach ( $fx_docs_groups as $fx_docs_i => $fx_docs_group ) : ?>
						<div class="fx-b-row">
							<p class="fx-b-row-h"><span class="fx-b-row-ic<?php echo $fx_docs_i > 0 ? ' fx-b-row-ic--hi' : ''; ?>" aria-hidden="true"><?php fx_docs_icon( (string) $fx_docs_group['icon'], 18 ); ?></span><span><?php echo esc_html( '' !== $fx_docs_group['label'] ? $fx_docs_group['label'] : $fx_docs_kb->name ); ?></span></p>
							<ul class="fx-b-chips">
								<?php foreach ( $fx_docs_group['nodes'] as $fx_docs_node ) : ?>
									<li><a class="fx-b-chip" href="#fx-b-c-<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>"><?php fx_docs_category_icon( $fx_docs_node, 14, '', true ); ?><span><?php echo esc_html( $fx_docs_node['name'] ); ?></span></a></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<div class="fx-b-groups" id="s02-kategoriak">
		<?php foreach ( $fx_docs_groups as $fx_docs_gi => $fx_docs_group ) : ?>
			<section class="fx-b-grp<?php echo 1 === $fx_docs_gi % 2 ? ' fx-b-grp--tint' : ''; ?>" id="<?php echo esc_attr( $fx_docs_group['id'] ); ?>" aria-labelledby="<?php echo esc_attr( $fx_docs_group['id'] ); ?>-h">
				<div class="fx-b-in">
					<header class="fx-b-gh<?php echo $fx_docs_headings ? '' : ' fx-docs-sr'; ?>">
						<?php if ( $fx_docs_headings ) : ?>
							<span class="fx-b-gh-ic" aria-hidden="true"><?php fx_docs_icon( (string) $fx_docs_group['icon'], 22 ); ?></span>
						<?php endif; ?>
						<h2 class="fx-b-h2" id="<?php echo esc_attr( $fx_docs_group['id'] ); ?>-h"><?php echo esc_html( '' !== $fx_docs_group['label'] ? $fx_docs_group['label'] : __( 'Categories', 'flexium-docs' ) ); ?></h2>
					</header>
					<ul class="fx-b-grid">
						<?php
						$fx_docs_span = $fx_docs_spans( $fx_docs_group['nodes'] );
						foreach ( $fx_docs_group['nodes'] as $fx_docs_i => $fx_docs_node ) :
							$fx_docs_term  = get_term( (int) $fx_docs_node['id'] );
							$fx_docs_cdes  = $fx_docs_term instanceof WP_Term ? wp_strip_all_tags( (string) $fx_docs_term->description ) : '';
							$fx_docs_url   = get_term_link( (int) $fx_docs_node['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
							$fx_docs_wide  = $fx_docs_span[ $fx_docs_i ] > 1;
							$fx_docs_class = 'fx-b-card fx-b-card--s' . $fx_docs_span[ $fx_docs_i ] . ( 0 === $fx_docs_i && 0 === $fx_docs_gi && count( $fx_docs_group['nodes'] ) > 1 ? ' fx-b-card--hi' : '' );
							$fx_docs_subs  = count( $fx_docs_node['children'] );
							?>
							<li class="<?php echo esc_attr( $fx_docs_class ); ?>" id="fx-b-c-<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>" data-id="<?php echo esc_attr( (string) $fx_docs_node['id'] ); ?>">
								<a class="fx-b-link" href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>">
									<span class="fx-b-card-head">
										<span class="fx-b-ic" aria-hidden="true"><?php fx_docs_category_icon( $fx_docs_node, 22, '', true ); ?></span>
										<span class="fx-b-go" aria-hidden="true"><?php fx_docs_icon( 'lucide:arrow-up-right', 16 ); ?></span>
									</span>
									<h3 class="fx-b-t"><?php echo esc_html( $fx_docs_node['name'] ); ?></h3>
									<?php if ( '' !== $fx_docs_cdes ) : ?>
										<span class="fx-b-p"><?php echo esc_html( wp_trim_words( $fx_docs_cdes, $fx_docs_wide ? 48 : 26 ) ); ?></span>
									<?php elseif ( array() !== $fx_docs_node['docs'] ) : ?>
										<span class="fx-b-peek">
											<?php foreach ( $fx_docs_view->docs( array_slice( $fx_docs_node['docs'], 0, $fx_docs_wide ? 4 : 3 ) ) as $fx_docs_doc ) : ?>
												<span class="fx-b-peek-i"><?php echo esc_html( get_the_title( $fx_docs_doc ) ); ?></span>
											<?php endforeach; ?>
										</span>
									<?php endif; ?>
									<span class="fx-b-foot">
										<span class="fx-b-count">
											<?php
											/* translators: %s: number of docs. */
											echo esc_html( sprintf( _n( '%s doc', '%s docs', (int) $fx_docs_node['total'], 'flexium-docs' ), number_format_i18n( (int) $fx_docs_node['total'] ) ) );
											if ( $fx_docs_subs > 0 ) {
												/* translators: %s: number of sub-categories. */
												echo ' · ' . esc_html( sprintf( _n( '%s sub-category', '%s sub-categories', $fx_docs_subs, 'flexium-docs' ), number_format_i18n( $fx_docs_subs ) ) );
											}
											?>
										</span>
										<span class="fx-b-arr" aria-hidden="true"><?php fx_docs_icon( 'arrow-right', 15 ); ?></span>
									</span>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			</section>
		<?php endforeach; ?>
		<?php if ( array() === $fx_docs_groups ) : ?>
			<section class="fx-b-grp"><div class="fx-b-in"><p class="fx-docs-empty"><?php esc_html_e( 'This knowledge base has no categories yet.', 'flexium-docs' ); ?></p></div></section>
		<?php endif; ?>
	</div>

	<?php if ( array() !== $fx_docs_popular || array() !== $fx_docs_recent ) : ?>
		<section class="fx-b-extra" aria-label="<?php esc_attr_e( 'Docs', 'flexium-docs' ); ?>">
			<div class="fx-b-in fx-b-two">
				<?php
				foreach (
					array(
						array( 'popular-docs', 'files', __( 'Popular docs', 'flexium-docs' ), $fx_docs_popular ),
						array( 'recent-docs', 'calendar', __( 'Recently updated', 'flexium-docs' ), $fx_docs_recent ),
					) as $fx_docs_box
				) :
					if ( array() === $fx_docs_box[3] ) {
						continue;
					}
					?>
					<div class="fx-b-list" data-slot="<?php echo esc_attr( $fx_docs_box[0] ); ?>">
						<h2 class="fx-b-list-t" id="fx-b-<?php echo esc_attr( $fx_docs_box[0] ); ?>"><span class="fx-b-list-ic" aria-hidden="true"><?php fx_docs_icon( $fx_docs_box[1], 18 ); ?></span><?php echo esc_html( $fx_docs_box[2] ); ?></h2>
						<ol class="fx-b-list-ol" aria-labelledby="fx-b-<?php echo esc_attr( $fx_docs_box[0] ); ?>">
							<?php foreach ( $fx_docs_box[3] as $fx_docs_doc ) : ?>
								<li><a href="<?php echo esc_url( (string) get_permalink( $fx_docs_doc ) ); ?>"><span><?php echo esc_html( get_the_title( $fx_docs_doc ) ); ?></span><span class="fx-b-list-ar" aria-hidden="true"><?php fx_docs_icon( 'arrow-right', 15 ); ?></span></a></li>
							<?php endforeach; ?>
						</ol>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>
	<?php
	/** Fires at the end of the KB home. */
	do_action( 'fx_docs_after_kb_home', $fx_docs_kb );
	?>
</div>
<?php
fx_docs_footer();
