<?php
/**
 * "Updated on" line of a doc (mockup: .fxa-meta).
 *
 * Override: {theme}/flexium-docs/parts/updated.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { doc: WP_Post }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_doc = $args['doc'] ?? null;
if ( ! $fx_docs_doc instanceof WP_Post || ! fx_docs_view()->component( 'last_updated', fx_docs_view()->current_kb() ) ) {
	return;
}
?>
<p class="fxa-meta update-date" data-slot="doc-updated"><span class="fxa-meta-ic" aria-hidden="true"><?php fx_docs_icon( 'calendar', 16 ); ?></span><span><?php esc_html_e( 'Updated on', 'flexium-docs' ); ?></span> <time datetime="<?php echo esc_attr( get_the_modified_date( 'Y-m-d', $fx_docs_doc ) ); ?>"><?php echo esc_html( get_the_modified_date( '', $fx_docs_doc ) ); ?></time></p>
