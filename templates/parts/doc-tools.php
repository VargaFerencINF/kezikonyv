<?php
/**
 * Reading time, print button and PDF download under the doc title.
 *
 * Override: {theme}/flexium-docs/parts/doc-tools.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { doc: WP_Post, minutes: int (0 = hidden), print: bool, pdf: string (download URL, '' = hidden) }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_minutes = (int) ( $args['minutes'] ?? 0 );
?>
<div class="fxa-tools" data-slot="doc-tools">
	<?php if ( $fx_docs_minutes > 0 ) : ?>
		<p class="fxa-meta fxa-reading" data-slot="reading-time"><span class="fxa-meta-ic" aria-hidden="true"><?php fx_docs_icon( 'clock', 16 ); ?></span><span><?php /* translators: %s: reading time in minutes. */ echo esc_html( sprintf( _n( '%s min read', '%s min read', $fx_docs_minutes, 'flexium-docs' ), number_format_i18n( $fx_docs_minutes ) ) ); ?></span></p>
	<?php endif; ?>
	<?php if ( ! empty( $args['print'] ) ) : ?>
		<button type="button" class="fxa-print" data-fx-docs-print hidden><span class="fxa-meta-ic" aria-hidden="true"><?php fx_docs_icon( 'printer', 16 ); ?></span><span><?php esc_html_e( 'Print', 'flexium-docs' ); ?></span></button>
	<?php endif; ?>
	<?php if ( ! empty( $args['pdf'] ) ) : ?>
		<a class="fxa-print fxa-pdf" href="<?php echo esc_url( (string) $args['pdf'] ); ?>" rel="nofollow" data-fx-docs-pdf><span class="fxa-meta-ic" aria-hidden="true"><?php fx_docs_icon( 'download', 16 ); ?></span><span><?php esc_html_e( 'PDF', 'flexium-docs' ); ?></span><span class="fx-docs-sr"> <?php esc_html_e( 'download', 'flexium-docs' ); ?></span></a>
	<?php endif; ?>
</div>
