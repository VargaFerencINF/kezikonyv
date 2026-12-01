<?php
/**
 * Search results page (no-JS fallback of the live search and its "all
 * results" link): `/dokumentacio/{kb}/?fx_docs_s=` searches that KB,
 * `/dokumentacio/?fx_docs_s=` every KB. noindex.
 *
 * Override: {theme}/flexium-docs/search.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view   = fx_docs_view();
$fx_docs_kb     = $fx_docs_view->current_kb();
$fx_docs_query  = (string) Flexium\Docs\Search\Frontend::query();
$fx_docs_result = fx_docs_search( $fx_docs_query, $fx_docs_kb, 50 );

if ( '' !== $fx_docs_result['normalized'] ) {
	fx_docs_log_search( $fx_docs_result );
}

fx_docs_header();

if ( '' === $fx_docs_result['normalized'] || mb_strlen( $fx_docs_result['normalized'] ) < Flexium\Docs\Search\Engine::MIN_LENGTH ) {
	$fx_docs_title = __( 'Search', 'flexium-docs' );
} else {
	/* translators: %s: search query. */
	$fx_docs_title = sprintf( __( 'Results for “%s”', 'flexium-docs' ), $fx_docs_query );
}
?>
<div class="fx-docs fx-docs-cat fx-docs-search fx-docs--bleed" id="fx-docs-search">
	<?php
	fx_docs_get_template_part(
		'header',
		array(
			'title'       => $fx_docs_title,
			'icon'        => 'search',
			'count'       => '' !== $fx_docs_result['normalized'] ? (int) $fx_docs_result['total'] : null,
			'description' => '',
			'kb'          => $fx_docs_kb,
			'image'       => '',
		)
	);
	?>
	<div class="fxc-layout" id="s02-tartalom">
		<div class="fxd-in fxc-grid fxc-grid--wide">
			<div class="fxc-main" id="s04-talalatok">
				<?php fx_docs_get_template_part( 'search-results', array( 'result' => $fx_docs_result ) ); ?>
			</div>
		</div>
	</div>
</div>
<?php
fx_docs_footer();
