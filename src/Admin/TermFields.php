<?php
/**
 * Extra fields and list columns for doc categories and knowledge bases.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Front\IconLibrary;
use Flexium\Docs\Front\Icons;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Category screens (doc_category): knowledge base selector, order, icon (icon set or Media Library) on the
 * add and edit screens; KB / icon / order columns in the list.
 * knowledge_base: order field and column.
 *
 * Saving writes our `_fx_docs_*` keys only (see Content\Meta).
 */
final class TermFields implements Service {

	private const NONCE_ACTION = 'fx_docs_term_fields';
	private const NONCE_FIELD  = 'fx_docs_term_nonce';

	/**
	 * Meta accessor.
	 *
	 * @var Meta
	 */
	private Meta $meta;

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Constructor.
	 *
	 * @param Meta      $meta      Meta accessor.
	 * @param Relations $relations Relations resolver.
	 */
	public function __construct( Meta $meta, Relations $relations ) {
		$this->meta      = $meta;
		$this->relations = $relations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$cat = Taxonomies::CATEGORY;
		$kb  = Taxonomies::KB;

		add_action( "{$cat}_add_form_fields", array( $this, 'category_add_fields' ) );
		add_action( "{$cat}_edit_form_fields", array( $this, 'category_edit_fields' ) );
		add_action( "created_{$cat}", array( $this, 'save_category' ) );
		add_action( "edited_{$cat}", array( $this, 'save_category' ) );
		add_filter( "manage_edit-{$cat}_columns", array( $this, 'category_columns' ) );
		add_filter( "manage_{$cat}_custom_column", array( $this, 'category_column_content' ), 10, 3 );

		add_action( "{$kb}_add_form_fields", array( $this, 'kb_add_fields' ) );
		add_action( "{$kb}_edit_form_fields", array( $this, 'kb_edit_fields' ) );
		add_action( "created_{$kb}", array( $this, 'save_kb' ) );
		add_action( "edited_{$kb}", array( $this, 'save_kb' ) );
		add_filter( "manage_edit-{$kb}_columns", array( $this, 'kb_columns' ) );
		add_filter( "manage_{$kb}_custom_column", array( $this, 'kb_column_content' ), 10, 3 );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Media Library + icon picker script on the category screens only.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public function enqueue( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( null === $screen || Taxonomies::CATEGORY !== $screen->taxonomy || ! in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}

		wp_enqueue_media();
		IconPicker::enqueue();
		wp_enqueue_script( 'fx-docs-admin-term-icon', FX_DOCS_URL . 'assets/js/admin-term-icon.js', array( 'media-editor', IconPicker::HANDLE ), FX_DOCS_VERSION, array( 'strategy' => 'defer' ) );
		wp_localize_script(
			'fx-docs-admin-term-icon',
			'fxDocsTermIcon',
			array(
				'title'     => __( 'Choose category icon', 'flexium-docs' ),
				'button'    => __( 'Use as icon', 'flexium-docs' ),
				'iconTitle' => __( 'Category icon', 'flexium-docs' ),
			)
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * doc_category
	 * ------------------------------------------------------------------
	 */

	/**
	 * Fields on the "Add New Category" form.
	 */
	public function category_add_fields(): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<div class="form-field fx-docs-term-field">
			<label for="fx-docs-kb"><?php esc_html_e( 'Knowledge base', 'flexium-docs' ); ?></label>
			<?php $this->kb_select( 0 ); ?>
			<p class="description"><?php esc_html_e( 'Top-level categories appear in this knowledge base. It also decides the archive URL; without a knowledge base the URL uses the non-knowledgebase segment.', 'flexium-docs' ); ?></p>
		</div>
		<div class="form-field fx-docs-term-field">
			<label for="fx-docs-order"><?php esc_html_e( 'Order', 'flexium-docs' ); ?></label>
			<input type="number" name="fx_docs_order" id="fx-docs-order" value="0" step="1">
			<p class="description"><?php esc_html_e( 'Lower numbers come first.', 'flexium-docs' ); ?></p>
		</div>
		<div class="form-field fx-docs-term-field">
			<span class="fx-docs-term-field__label"><?php esc_html_e( 'Icon', 'flexium-docs' ); ?></span>
			<?php $this->icon_picker( 0, '' ); ?>
		</div>
		<?php
	}

	/**
	 * Fields on the "Edit Category" form.
	 *
	 * @param WP_Term $term Category being edited.
	 */
	public function category_edit_fields( WP_Term $term ): void {
		$kb        = $this->meta->category_kb( $term->term_id );
		$inherited = null === $kb ? $this->relations->category_kb( $term, true ) : null;
		?>
		<tr class="form-field fx-docs-term-field">
			<th scope="row"><label for="fx-docs-kb"><?php esc_html_e( 'Knowledge base', 'flexium-docs' ); ?></label></th>
			<td>
				<?php
				wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
				$this->kb_select( null !== $kb ? $kb->term_id : 0 );
				?>
				<p class="description">
					<?php esc_html_e( 'Top-level categories appear in this knowledge base. It also decides the archive URL; without a knowledge base the URL uses the non-knowledgebase segment.', 'flexium-docs' ); ?>
					<?php if ( null !== $inherited ) : ?>
						<br>
						<?php
						/* translators: %s: knowledge base name. */
						printf( esc_html__( 'Shown under the parent category in: %s.', 'flexium-docs' ), esc_html( $inherited->name ) );
						?>
					<?php endif; ?>
				</p>
			</td>
		</tr>
		<tr class="form-field fx-docs-term-field">
			<th scope="row"><label for="fx-docs-order"><?php esc_html_e( 'Order', 'flexium-docs' ); ?></label></th>
			<td>
				<input type="number" name="fx_docs_order" id="fx-docs-order" value="<?php echo esc_attr( (string) $this->meta->term_order( $term ) ); ?>" step="1">
				<p class="description"><?php esc_html_e( 'Lower numbers come first.', 'flexium-docs' ); ?></p>
			</td>
		</tr>
		<tr class="form-field fx-docs-term-field">
			<th scope="row"><?php esc_html_e( 'Icon', 'flexium-docs' ); ?></th>
			<td><?php $this->icon_picker( $this->meta->category_icon_id( $term->term_id ), $this->meta->category_icon( $term->term_id ) ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Saves the category fields (add and edit).
	 *
	 * @param int $term_id Term id.
	 */
	public function save_category( int $term_id ): void {
		if ( ! $this->can_save( $term_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in can_save().
		if ( isset( $_POST['fx_docs_kb'] ) ) {
			$this->meta->set_category_kb( $term_id, absint( wp_unslash( $_POST['fx_docs_kb'] ) ) );
		}
		if ( isset( $_POST['fx_docs_order'] ) ) {
			$this->meta->set_term_order( $term_id, (int) sanitize_text_field( wp_unslash( $_POST['fx_docs_order'] ) ) );
		}
		// The icon-set icon wins: choosing it clears the image (Meta::set_category_icon()).
		$glyph = isset( $_POST['fx_docs_icon'] ) ? IconLibrary::sanitize( sanitize_text_field( wp_unslash( $_POST['fx_docs_icon'] ) ) ) : null;
		if ( null !== $glyph && IconLibrary::is_library( $glyph ) ) {
			$this->meta->set_category_icon( $term_id, $glyph );
		} else {
			if ( null !== $glyph ) {
				$this->meta->set_category_icon( $term_id, '' );
			}
			if ( isset( $_POST['fx_docs_icon_id'] ) ) {
				$this->meta->set_category_icon_id( $term_id, absint( wp_unslash( $_POST['fx_docs_icon_id'] ) ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Adds KB, icon and order columns after the name.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function category_columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'name' === $key ) {
				$out['fx_docs_icon'] = '<span class="screen-reader-text">' . esc_html__( 'Icon', 'flexium-docs' ) . '</span>';
			}
			$out[ $key ] = $label;
			if ( 'name' === $key ) {
				$out['fx_docs_kb']    = esc_html__( 'Knowledge base', 'flexium-docs' );
				$out['fx_docs_order'] = esc_html__( 'Order', 'flexium-docs' );
			}
		}

		return $out;
	}

	/**
	 * Category column content.
	 *
	 * @param string $content Existing content.
	 * @param string $column  Column key.
	 * @param int    $term_id Term id.
	 */
	public function category_column_content( $content, $column, $term_id ): string {
		$term_id = (int) $term_id;

		switch ( $column ) {
			case 'fx_docs_kb':
				$kb = $this->meta->category_kb( $term_id );
				if ( null !== $kb ) {
					return esc_html( $kb->name );
				}
				$inherited = $this->relations->category_kb( $term_id, true );
				if ( null !== $inherited ) {
					/* translators: %s: knowledge base name. */
					return '<span class="fx-docs-muted">' . esc_html( sprintf( __( 'via parent: %s', 'flexium-docs' ), $inherited->name ) ) . '</span>';
				}
				return '<span class="fx-docs-muted">' . esc_html__( 'none', 'flexium-docs' ) . '</span>';

			case 'fx_docs_order':
				$term = get_term( $term_id );
				return $term instanceof WP_Term ? esc_html( (string) $this->meta->term_order( $term ) ) : '';

			case 'fx_docs_icon':
				$glyph = $this->meta->category_icon( $term_id );
				if ( '' !== $glyph ) {
					return '<span class="fx-docs-term-icon fx-docs-term-icon--svg">' . wp_kses( Icons::svg( $glyph, 22 ), Icons::allowed_html() ) . '</span>';
				}
				$icon_id = $this->meta->category_icon_id( $term_id );
				return $icon_id ? (string) wp_get_attachment_image(
					$icon_id,
					array( 32, 32 ),
					false,
					array(
						'class' => 'fx-docs-term-icon',
						'alt'   => '',
					)
				) : '';
		}

		return (string) $content;
	}

	/*
	 * ------------------------------------------------------------------
	 * knowledge_base
	 * ------------------------------------------------------------------
	 */

	/**
	 * Order field on the "Add New Knowledge Base" form.
	 */
	public function kb_add_fields(): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<div class="form-field fx-docs-term-field">
			<label for="fx-docs-order"><?php esc_html_e( 'Order', 'flexium-docs' ); ?></label>
			<input type="number" name="fx_docs_order" id="fx-docs-order" value="0" step="1">
			<p class="description"><?php esc_html_e( 'Order of the knowledge bases on the docs root page. Lower numbers come first.', 'flexium-docs' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Order field on the "Edit Knowledge Base" form.
	 *
	 * @param WP_Term $term KB being edited.
	 */
	public function kb_edit_fields( WP_Term $term ): void {
		?>
		<tr class="form-field fx-docs-term-field">
			<th scope="row"><label for="fx-docs-order"><?php esc_html_e( 'Order', 'flexium-docs' ); ?></label></th>
			<td>
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
				<input type="number" name="fx_docs_order" id="fx-docs-order" value="<?php echo esc_attr( (string) $this->meta->term_order( $term ) ); ?>" step="1">
				<p class="description"><?php esc_html_e( 'Order of the knowledge bases on the docs root page. Lower numbers come first.', 'flexium-docs' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Saves the KB order.
	 *
	 * @param int $term_id Term id.
	 */
	public function save_kb( int $term_id ): void {
		if ( ! $this->can_save( $term_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in can_save().
		if ( isset( $_POST['fx_docs_order'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in can_save().
			$this->meta->set_term_order( $term_id, (int) sanitize_text_field( wp_unslash( $_POST['fx_docs_order'] ) ) );
		}
	}

	/**
	 * Adds the order column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function kb_columns( array $columns ): array {
		$columns['fx_docs_order'] = esc_html__( 'Order', 'flexium-docs' );

		return $columns;
	}

	/**
	 * KB column content.
	 *
	 * @param string $content Existing content.
	 * @param string $column  Column key.
	 * @param int    $term_id Term id.
	 */
	public function kb_column_content( $content, $column, $term_id ): string {
		if ( 'fx_docs_order' !== $column ) {
			return (string) $content;
		}
		$term = get_term( (int) $term_id, Taxonomies::KB );

		return $term instanceof WP_Term ? esc_html( (string) $this->meta->term_order( $term ) ) : '';
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * Nonce + capability check for a term save request.
	 *
	 * @param int $term_id Term id.
	 */
	private function can_save( int $term_id ): bool {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return false;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );

		return false !== wp_verify_nonce( $nonce, self::NONCE_ACTION ) && current_user_can( 'edit_term', $term_id );
	}

	/**
	 * Knowledge base <select>.
	 *
	 * @param int $selected Selected KB term id, 0 = none.
	 */
	private function kb_select( int $selected ): void {
		?>
		<select name="fx_docs_kb" id="fx-docs-kb">
			<option value="0" <?php selected( 0, $selected ); ?>><?php esc_html_e( '— No knowledge base —', 'flexium-docs' ); ?></option>
			<?php foreach ( $this->relations->knowledge_bases() as $kb ) : ?>
				<option value="<?php echo esc_attr( (string) $kb->term_id ); ?>" <?php selected( $kb->term_id, $selected ); ?>><?php echo esc_html( $kb->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Icon picker: preview, hidden icon-set value and attachment id, buttons
	 * for the icon set, the Media Library and removing.
	 * Behaviour in assets/js/admin-term-icon.js (data-fx-docs-* hooks).
	 *
	 * @param int    $icon_id Attachment id, 0 = none.
	 * @param string $glyph   Icon-set icon (`lucide:name`), '' = none.
	 */
	private function icon_picker( int $icon_id, string $glyph ): void {
		$preview = $icon_id ? wp_get_attachment_image_url( $icon_id, 'thumbnail' ) : '';
		$has     = '' !== $glyph || $icon_id;
		?>
		<div class="fx-docs-icon-picker" data-fx-docs-icon-picker>
			<span class="fx-docs-icon-picker__preview<?php echo '' !== $glyph ? ' fx-docs-icon-picker__preview--svg' : ''; ?>" data-fx-docs-icon-preview>
				<?php if ( '' !== $glyph ) : ?>
					<?php echo wp_kses( Icons::svg( $glyph, 28 ), Icons::allowed_html() ); ?>
				<?php elseif ( $preview ) : ?>
					<img src="<?php echo esc_url( $preview ); ?>" alt="">
				<?php endif; ?>
			</span>
			<input type="hidden" name="fx_docs_icon" value="<?php echo esc_attr( $glyph ); ?>" data-fx-docs-icon-glyph>
			<input type="hidden" name="fx_docs_icon_id" value="<?php echo esc_attr( (string) $icon_id ); ?>" data-fx-docs-icon-input>
			<button type="button" class="button button-primary" data-fx-docs-icon-library><?php esc_html_e( 'Choose from the icon set', 'flexium-docs' ); ?></button>
			<button type="button" class="button" data-fx-docs-icon-choose><?php esc_html_e( 'Upload image', 'flexium-docs' ); ?></button>
			<button type="button" class="button-link button-link-delete" data-fx-docs-icon-remove <?php echo $has ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove icon', 'flexium-docs' ); ?></button>
			<p class="description"><?php esc_html_e( 'An icon of the icon set of the website (it takes the brand colour), or an own image (SVG or PNG). Without an icon the default icon is used.', 'flexium-docs' ); ?></p>
		</div>
		<?php
	}
}
