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
use Flexium\Docs\Front\Icons;
use Flexium\Docs\Settings\KbSettings;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Landing groups: ordered groups, each with a label, an icon and an ordered
 * list of the KB's top-level categories. Categories in no group show in a
 * last "Categories" group on the landing page and in the sidebar.
 *
 * The editor (assets/js/admin-landing-groups.js) keeps the groups in a
 * hidden JSON field; every control is a button or a select, so it works
 * with the keyboard. Saved through KbSettings (sanitized there).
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
		wp_enqueue_script( 'fx-docs-admin-landing-groups', FX_DOCS_URL . 'assets/js/admin-landing-groups.js', array(), FX_DOCS_VERSION, array( 'strategy' => 'defer' ) );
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

		$categories = array();
		foreach ( $this->tree->kb_tree( $term ) as $node ) {
			$categories[] = array(
				'id'   => $node['id'],
				'name' => $node['name'],
			);
		}

		$data = array(
			'groups'     => $settings['landing_groups'],
			'categories' => $categories,
			'icons'      => Icons::names(),
			'i18n'       => array(
				'group'       => __( 'Group', 'flexium-docs' ),
				'label'       => __( 'Group name', 'flexium-docs' ),
				'icon'        => __( 'Icon', 'flexium-docs' ),
				'noIcon'      => __( '— Default (folder) —', 'flexium-docs' ),
				'add'         => __( 'Add category…', 'flexium-docs' ),
				'addGroup'    => __( 'Add group', 'flexium-docs' ),
				'up'          => __( 'Move up', 'flexium-docs' ),
				'down'        => __( 'Move down', 'flexium-docs' ),
				'remove'      => __( 'Remove', 'flexium-docs' ),
				'removeGroup' => __( 'Remove group', 'flexium-docs' ),
				'empty'       => __( 'No categories in this group yet.', 'flexium-docs' ),
				'moved'       => __( 'Moved.', 'flexium-docs' ),
			),
		);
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
			<th scope="row"><?php esc_html_e( 'Landing groups', 'flexium-docs' ); ?></th>
			<td>
				<input type="hidden" name="fx_docs_landing_groups" value="<?php echo esc_attr( (string) wp_json_encode( $settings['landing_groups'] ) ); ?>" data-fx-docs-groups-input>
				<div class="fx-docs-groups" data-fx-docs-groups="<?php echo esc_attr( (string) wp_json_encode( $data ) ); ?>"></div>
				<p class="screen-reader-text" aria-live="polite" data-fx-docs-groups-live></p>
				<noscript><p><?php esc_html_e( 'The landing groups editor needs JavaScript.', 'flexium-docs' ); ?></p></noscript>
				<p class="description"><?php esc_html_e( 'Groups of the top-level categories on the knowledge base home page and in the sidebar, in this order. Categories in no group are listed last under "Categories".', 'flexium-docs' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Saves the header image and the landing groups.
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
		if ( isset( $_POST['fx_docs_landing_groups'] ) ) {
			// Sanitized field by field in KbSettings::sanitize() (labels, icons, term ids).
			$groups = json_decode( wp_unslash( $_POST['fx_docs_landing_groups'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( is_array( $groups ) ) {
				$allowed = wp_list_pluck( $this->tree->kb_tree( $term_id ), 'id' );
				foreach ( $groups as &$group ) {
					$group['term_ids'] = array_values( array_intersect( array_map( 'absint', (array) ( $group['term_ids'] ?? array() ) ), $allowed ) );
				}
				unset( $group );
				$values['landing_groups'] = $groups;
			}
		}

		if ( array() !== $values ) {
			$this->kb_settings->update( $term_id, $values );
		}
	}
}
