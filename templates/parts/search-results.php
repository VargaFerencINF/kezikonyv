<?php
/**
 * Result list of the search results page.
 *
 * Override: {theme}/flexium-docs/parts/search-results.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { result: array (Search\Engine::search()) }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_result = (array) ( $args['result'] ?? array() );
$fx_docs_kb     = $fx_docs_result['kb'] ?? null;
$fx_docs_items  = (array) ( $fx_docs_result['results'] ?? array() );
$fx_docs_norm   = (string) ( $fx_docs_result['normalized'] ?? '' );

if ( ! empty( $fx_docs_result['limited'] ) ) : ?>
	<p class="fx-docs-empty"><?php esc_html_e( 'Too many searches from your network in a short time. Please try again in a few minutes.', 'flexium-docs' ); ?></p>
	<?php
	return;
endif;

if ( mb_strlen( $fx_docs_norm ) < Flexium\Docs\Search\Engine::MIN_LENGTH ) :
	?>
	<p class="fx-docs-empty"><?php esc_html_e( 'Type at least 2 characters to search.', 'flexium-docs' ); ?></p>
	<?php
	return;
endif;
?>
<?php if ( array() === $fx_docs_items ) : ?>
	<div class="fx-docs-empty fx-docs-search-empty">
		<p><?php esc_html_e( 'No docs match your search. Try another word or a shorter form of it.', 'flexium-docs' ); ?></p>
	</div>
<?php else : ?>
	<ol class="fx-docs-results" data-slot="search-results">
		<?php foreach ( $fx_docs_items as $fx_docs_item ) : ?>
			<li class="fx-docs-result">
				<a class="fx-docs-result-a" href="<?php echo esc_url( (string) $fx_docs_item['url'] ); ?>">
					<span class="fx-docs-result-t"><?php echo wp_kses( (string) $fx_docs_item['title_html'], array( 'mark' => array() ) ); ?></span>
					<?php if ( ! empty( $fx_docs_item['path'] ) ) : ?>
						<span class="fx-docs-result-p"><?php echo esc_html( implode( ' › ', (array) $fx_docs_item['path'] ) ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== (string) $fx_docs_item['snippet'] ) : ?>
						<span class="fx-docs-result-s"><?php echo wp_kses( (string) $fx_docs_item['snippet'], array( 'mark' => array() ) ); ?></span>
					<?php endif; ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php if ( (int) $fx_docs_result['total'] > count( $fx_docs_items ) ) : ?>
		<p class="fx-docs-results-more">
			<?php
			/* translators: 1: shown results, 2: all results. */
			echo esc_html( sprintf( __( 'Showing the first %1$s of %2$s results. Refine your search to see the others.', 'flexium-docs' ), number_format_i18n( count( $fx_docs_items ) ), number_format_i18n( (int) $fx_docs_result['total'] ) ) );
			?>
		</p>
	<?php endif; ?>
<?php endif; ?>
<?php if ( $fx_docs_kb instanceof WP_Term && count( fx_docs_get_knowledge_bases() ) > 1 ) : ?>
	<p class="fx-docs-results-scope"><a href="<?php echo esc_url( fx_docs_search_url( (string) $fx_docs_result['query'] ) ); ?>"><?php esc_html_e( 'Search in every knowledge base', 'flexium-docs' ); ?></a></p>
<?php endif; ?>
