<?php
/**
 * Search bar (mockup: BetterDocs search trigger; here a real GET form).
 *
 * Submits to the results page of the KB (`/dokumentacio/{kb}/?fx_docs_s=`)
 * or of every KB on the docs root. assets/js/search.js turns it into a live
 * search combobox (results dropdown).
 *
 * Override: {theme}/flexium-docs/parts/search.php (keep the data-fx-docs-* hooks
 * and the input name).
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { kb: ?WP_Term, placeholder: string }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_kb          = ( $args['kb'] ?? null ) instanceof WP_Term ? $args['kb'] : null;
$fx_docs_placeholder = (string) ( $args['placeholder'] ?? __( 'Search', 'flexium-docs' ) );
$fx_docs_id          = wp_unique_id( 'fx-docs-s-' );
$fx_docs_action      = $fx_docs_kb instanceof WP_Term ? get_term_link( $fx_docs_kb ) : get_post_type_archive_link( \Flexium\Docs\Content\PostTypes::POST_TYPE );
?>
<div class="betterdocs-search-form-widget-wrapper">
	<div class="betterdocs-search-layout-1">
		<form class="search-bar" role="search" method="get" action="<?php echo esc_url( is_string( $fx_docs_action ) ? $fx_docs_action : home_url( '/' ) ); ?>" data-fx-docs-search data-kb="<?php echo esc_attr( $fx_docs_kb instanceof WP_Term ? $fx_docs_kb->slug : '' ); ?>">
			<label class="search-input-wrapper" for="<?php echo esc_attr( $fx_docs_id ); ?>">
				<?php fx_docs_icon( 'search', 22 ); ?>
				<span class="fx-docs-sr"><?php echo esc_html( $fx_docs_placeholder ); ?></span>
				<input class="search-input" id="<?php echo esc_attr( $fx_docs_id ); ?>" type="search" name="<?php echo esc_attr( Flexium\Docs\Search\Frontend::QUERY_VAR ); ?>" placeholder="<?php echo esc_attr( $fx_docs_placeholder ); ?>" autocomplete="off" spellcheck="false" maxlength="100" value="<?php echo esc_attr( (string) Flexium\Docs\Search\Frontend::query() ); ?>">
			</label>
		</form>
	</div>
</div>
