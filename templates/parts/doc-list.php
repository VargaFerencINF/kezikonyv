<?php
/**
 * List of docs as rows / cards (mockup: ul.fxc-docs).
 *
 * Override: {theme}/flexium-docs/parts/doc-list.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { ids: int[], one_column: bool }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view = fx_docs_view();
$fx_docs_docs = $fx_docs_view->docs( (array) ( $args['ids'] ?? array() ) );
if ( array() === $fx_docs_docs ) {
	return;
}
?>
<ul class="fxc-docs<?php echo ! empty( $args['one_column'] ) ? ' fxc-docs--one' : ''; ?>" data-slot="doc-list">
	<?php foreach ( $fx_docs_docs as $fx_docs_doc ) : ?>
		<li><a class="fxc-doc<?php echo $fx_docs_view->is_video( $fx_docs_doc ) ? ' fxc-doc--video' : ''; ?>" href="<?php echo esc_url( (string) get_permalink( $fx_docs_doc ) ); ?>"><span class="fxc-doc-ic" aria-hidden="true"></span><span class="fxc-doc-t"><?php echo esc_html( get_the_title( $fx_docs_doc ) ); ?></span></a></li>
	<?php endforeach; ?>
</ul>
