<?php
/**
 * "Was this article helpful?" vote. Hidden until doc-extras.js runs (it needs
 * the REST API); after a "No" an optional message box opens.
 *
 * Override: {theme}/flexium-docs/parts/helpful.php (keep the data-fx-docs-* hooks).
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { doc: WP_Post }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_doc = $args['doc'] ?? null;
if ( ! $fx_docs_doc instanceof WP_Post ) {
	return;
}
?>
<section class="fxa-helpful" data-fx-docs-helpful data-doc="<?php echo (int) $fx_docs_doc->ID; ?>" aria-labelledby="fxa-helpful-t" hidden>
	<div class="fxa-helpful-row">
		<p class="fxa-helpful-q" id="fxa-helpful-t"><?php esc_html_e( 'Was this article helpful?', 'flexium-docs' ); ?></p>
		<div class="fxa-helpful-btns">
			<button type="button" class="fxa-helpful-btn" data-fx-docs-vote="yes" aria-pressed="false"><?php fx_docs_icon( 'thumbs-up', 18 ); ?><span><?php esc_html_e( 'Yes', 'flexium-docs' ); ?></span></button>
			<button type="button" class="fxa-helpful-btn" data-fx-docs-vote="no" aria-pressed="false"><?php fx_docs_icon( 'thumbs-down', 18 ); ?><span><?php esc_html_e( 'No', 'flexium-docs' ); ?></span></button>
		</div>
	</div>
	<form class="fxa-helpful-more" data-fx-docs-helpful-message hidden>
		<label for="fxa-helpful-msg"><?php esc_html_e( 'What was missing or unclear? (optional)', 'flexium-docs' ); ?></label>
		<textarea id="fxa-helpful-msg" name="message" maxlength="1000" rows="3"></textarea>
		<button type="submit" class="fxa-helpful-send"><?php esc_html_e( 'Send', 'flexium-docs' ); ?></button>
	</form>
	<p class="fxa-helpful-status" role="status" aria-live="polite"></p>
</section>
