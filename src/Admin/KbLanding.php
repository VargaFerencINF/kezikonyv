<?php
/**
 * Knowledge base edit screen: header image and landing groups editor.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\KbSettings;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Header image of the KB home, and a summary of its tabs (landing groups)
 * with a link to the landing page editor (Admin\LandingEditor), where the
 * tabs and their categories are edited.
 */
final class KbLanding implements Service {

	private const NONCE_ACTION = 'fx_docs_kb_landing';
	private const NONCE_FIELD  = 'fx_docs_kb_landing_nonce';

	/**
	 * Per-KB settings.
	 *
	 * @var KbSettings
	 */
	private KbSettings $kb_settings;

	/**
	 * Category tree.
	 *
	 * @var CategoryTree
	 */
	private CategoryTree $tree;

	/**
	 * Constructor.
	 *
	 * @param KbSettings   $kb_settings Per-KB settings.
	 * @param CategoryTree $tree        Category tree.
	 */
	public function __construct( KbSettings $kb_settings, CategoryTree $tree ) {
		$this->kb_settings = $kb_settings;
		$this->tree        = $tree;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( Taxonomies::KB . '_edit_form_fields', array( $this, 'fields' ), 20 );
		add_action( 'edited_' . Taxonomies::KB, array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Scripts on the KB edit screen.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public function enqueue( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( null === $screen || Taxonomies::KB !== $screen->taxonomy || 'term.php' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
		wp_enqueue_script( 'fx-docs-admin-term-icon', FX_DOCS_URL . 'assets/js/admin-term-icon.js', array( 'media-editor' ), FX_DOCS_VERSION, array( 'strategy' => 'defer' ) );
		wp_localize_script(
			'fx-docs-admin-term-icon',
			'fxDocsTermIcon',
			array(
				'title'  => __( 'Choose header image', 'flexium-docs' ),
				'button' => __( 'Use as header image', 'flexium-docs' ),
			)
		);
	}

	/**
	 * Header image and landing groups rows on the "Edit Knowledge Base" form.
	 *
	 * @param WP_Term $term KB being edited.
	 */
	public function fields( WP_Term $term ): void {
		$settings = $this->kb_settings->get( $term );
		$image_id = (int) $settings['hero_image_id'];
		$preview  = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'medium' ) : '';

		?>
		<tr class="form-field fx-docs-term-field">
			<th scope="row"><?php esc_html_e( 'Header image', 'flexium-docs' ); ?></th>
			<td>
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
				<div class="fx-docs-icon-picker fx-docs-icon-picker--wide" data-fx-docs-icon-picker>
					<span class="fx-docs-icon-picker__preview" data-fx-docs-icon-preview>
						<?php if ( '' !== $preview ) : ?>
							<img src="<?php echo esc_url( $preview ); ?>" alt="">
						<?php endif; ?>
					</span>
					<input type="hidden" name="fx_docs_hero_image_id" value="<?php echo esc_attr( (string) $image_id ); ?>" data-fx-docs-icon-input>
					<button type="button" class="button" data-fx-docs-icon-choose><?php esc_html_e( 'Choose image', 'flexium-docs' ); ?></button>
					<button type="button" class="button-link button-link-delete" data-fx-docs-icon-remove <?php echo $image_id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove image', 'flexium-docs' ); ?></button>
					<p class="description"><?php esc_html_e( 'Photo of the landing page hero and of the category / doc page headers. Without an image a soft colour band is shown.', 'flexium-docs' ); ?></p>
				</div>
			</td>
		</tr>
		<tr class="form-field fx-docs-term-field">
			<th scope="row"><?php esc_html_e( 'Tabs of the home page', 'flexium-docs' ); ?></th>
			<td>
				<?php
				$labels = array_filter( array_map( static fn( $group ) => (string) $group['label'], (array) $settings['landing_groups'] ) );
				echo '<p>' . esc_html( array() !== $labels ? implode( ' · ', $labels ) : __( 'No tabs yet: every category is listed under "Categories".', 'flexium-docs' ) ) . '</p>';
				?>
				<p><a class="button" href="<?php echo esc_url( LandingEditor::url( (int) $term->term_id ) ); ?>"><?php esc_html_e( 'Edit tabs and categories', 'flexium-docs' ); ?></a></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Saves the header image (tabs: Docs → Landing page).
	 *
	 * @param int $term_id KB term id.
	 */
	public function save( int $term_id ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$values = array();
		if ( isset( $_POST['fx_docs_hero_image_id'] ) ) {
			$image                   = absint( wp_unslash( $_POST['fx_docs_hero_image_id'] ) );
			$values['hero_image_id'] = ( $image && 'attachment' === get_post_type( $image ) ) ? $image : 0;
		}
		if ( array() !== $values ) {
			$this->kb_settings->update( $term_id, $values );
		}
	}
}
