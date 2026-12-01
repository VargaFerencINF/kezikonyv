<?php
/**
 * Table of contents in the right rail (mockup: nav.fxa-toc). Folds into a
 * toggle box above the article on narrow screens (single.js).
 *
 * Override: {theme}/flexium-docs/parts/toc.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args {
 *     headings: array<int, array{id: string, text: string, level: int}>,
 *     min: int Highest level present (indent base)
 * }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_title = __( 'Table of contents', 'flexium-docs' );
$fx_docs_min   = (int) ( $args['min'] ?? 2 );
?>
<nav class="fxa-toc betterdocs-toc" id="s05-tartalomjegyzek" aria-label="<?php echo esc_attr( $fx_docs_title ); ?>" data-slot="toc">
	<button class="fxa-toc-tg" type="button" aria-expanded="true" aria-controls="fxa-toc-list"><span class="fxa-rail-ic" aria-hidden="true"><?php fx_docs_icon( 'list', 16 ); ?></span><span><?php echo esc_html( $fx_docs_title ); ?></span><span class="fxc-chev" aria-hidden="true"></span></button>
	<span class="toc-title"><span class="fxa-rail-ic" aria-hidden="true"><?php fx_docs_icon( 'list', 16 ); ?></span><span><?php echo esc_html( $fx_docs_title ); ?></span></span>
	<ul class="toc-list betterdocs-hierarchial-toc" id="fxa-toc-list">
		<?php foreach ( (array) ( $args['headings'] ?? array() ) as $fx_docs_heading ) : ?>
			<?php $fx_docs_depth = max( 0, (int) $fx_docs_heading['level'] - $fx_docs_min ); ?>
			<li class="betterdocs-toc-heading-level-<?php echo (int) $fx_docs_heading['level']; ?> fx-docs-toc-depth-<?php echo (int) $fx_docs_depth; ?>"><a href="#<?php echo esc_attr( rawurlencode( (string) $fx_docs_heading['id'] ) ); ?>"><?php echo esc_html( (string) $fx_docs_heading['text'] ); ?></a></li>
		<?php endforeach; ?>
	</ul>
</nav>
