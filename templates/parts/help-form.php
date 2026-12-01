<?php
/**
 * "Need more help?" link and its dialog form (mockup: .feedback-form, the
 * BetterDocs help form markup). single.js opens the dialog; doc-extras.js
 * sends the form to POST flexium-docs/v1/help (the form's action, too).
 * The mockup CSS keeps the dialog hidden without JavaScript.
 *
 * Override: {theme}/flexium-docs/parts/help-form.php (keep ids, names and data-fx-docs-* hooks).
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
<div class="feedback-form" id="s07-segitseg" data-slot="feedback">
	<a class="feedback-form-link" href="#betterdocs-form-modal" aria-haspopup="dialog"><span class="feedback-form-icon" aria-hidden="true"><?php fx_docs_icon( 'life-buoy', 24 ); ?></span><span><?php esc_html_e( 'Need more help?', 'flexium-docs' ); ?></span><span class="fxa-help-go" aria-hidden="true"><?php fx_docs_icon( 'arrow-right', 18 ); ?></span></a>
	<div id="betterdocs-form-modal" class="betterdocs-modalwindow" role="dialog" aria-modal="true" aria-labelledby="fxa-form-t" hidden><div class="modal-inner"><div class="modal-content">
		<a href="#" class="close" role="button" aria-label="<?php esc_attr_e( 'Close', 'flexium-docs' ); ?>"><?php fx_docs_icon( 'close', 16 ); ?></a>
		<p class="feedback-form-title" id="fxa-form-t"><?php esc_html_e( 'How can we help you?', 'flexium-docs' ); ?></p>
		<div class="modal-content-inner"><div class="form-wrapper"><div class="response" role="status" aria-live="polite"></div>
			<form id="betterdocs-feedback-form" class="betterdocs-feedback-form" action="<?php echo esc_url( rest_url( 'flexium-docs/v1/help' ) ); ?>" method="post" data-fx-docs-help novalidate>
				<p><label for="message_name" class="form-name"><?php esc_html_e( 'Name:', 'flexium-docs' ); ?> <span aria-hidden="true">*</span><br><input type="text" id="message_name" name="name" value="" autocomplete="name" required maxlength="100"></label></p>
				<p><label for="message_email" class="form-email"><?php esc_html_e( 'Email:', 'flexium-docs' ); ?> <span aria-hidden="true">*</span><br><input type="email" id="message_email" name="email" value="" autocomplete="email" inputmode="email" required></label></p>
				<p><label for="message_text" class="form-message"><?php esc_html_e( 'Message:', 'flexium-docs' ); ?> <span aria-hidden="true">*</span><br><textarea id="message_text" name="message" required minlength="5" maxlength="5000"></textarea></label></p>
				<p class="betterdocs-feedback-form-website" aria-hidden="true" style="position:absolute !important;left:-10000px !important;width:1px;height:1px;overflow:hidden;"><label for="message_website"><?php esc_html_e( 'Leave this field empty', 'flexium-docs' ); ?> <input type="text" id="message_website" name="website" value="" tabindex="-1" autocomplete="off"></label></p>
				<div class="feedback-from-button">
					<input type="hidden" name="doc_id" value="<?php echo (int) $fx_docs_doc->ID; ?>">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( Flexium\Docs\Rest\FeedbackController::NONCE_ACTION ) ); ?>">
					<input type="submit" class="button" id="feedback_form_submit_btn" value="<?php esc_attr_e( 'Send', 'flexium-docs' ); ?>">
				</div>
			</form>
		</div></div>
	</div></div></div>
</div>
