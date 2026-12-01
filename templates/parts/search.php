<?php
/**
 * Search bar (mockup: BetterDocs search trigger, here a real GET form).
 *
 * Until the docs search (phase 7) exists the form uses WordPress search
 * limited to docs (and to the KB when one is given).
 *
 * Override: {theme}/flexium-docs/parts/search.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { kb: ?WP_Term, placeholder: string }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_kb          = $args['kb'] ?? null;
$fx_docs_placeholder = (string) ( $args['placeholder'] ?? __( 'Search', 'flexium-docs' ) );
$fx_docs_id          = wp_unique_id( 'fx-docs-s-' );
?>
<div class="betterdocs-search-form-widget-wrapper">
	<div class="betterdocs-search-layout-1">
		<form class="search-bar" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" data-fx-docs-search>
			<label class="search-input-wrapper" for="<?php echo esc_attr( $fx_docs_id ); ?>">
				<?php fx_docs_icon( 'search', 22 ); ?>
				<span class="fx-docs-sr"><?php echo esc_html( $fx_docs_placeholder ); ?></span>
				<input class="search-input" id="<?php echo esc_attr( $fx_docs_id ); ?>" type="search" name="s" placeholder="<?php echo esc_attr( $fx_docs_placeholder ); ?>" autocomplete="off" value="<?php echo esc_attr( get_search_query() ); ?>">
			</label>
			<input type="hidden" name="post_type" value="docs">
			<?php if ( $fx_docs_kb instanceof WP_Term ) : ?>
				<input type="hidden" name="knowledge_base" value="<?php echo esc_attr( $fx_docs_kb->slug ); ?>">
			<?php endif; ?>
		</form>
	</div>
</div>
