<?php
/**
 * Docs → Settings admin page.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Compat\ParallelMode;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Seo\Head;
use Flexium\Docs\Settings\KbSettings;
use Flexium\Docs\Settings\Settings;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * One tab with the global settings and one tab per knowledge base
 * (components, card / TOC / reading time / related docs options). Landing
 * groups and the header image stay on the KB edit screen (linked).
 * Saved through admin-post.php with a nonce; capability `manage_options`
 * (filter `fx_docs_settings_capability`).
 */
final class SettingsPage implements Service {

	public const SLUG = 'fx-docs-settings';

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Per-KB settings.
	 *
	 * @var KbSettings
	 */
	private KbSettings $kb_settings;

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Constructor.
	 *
	 * @param Settings   $settings    Global settings.
	 * @param KbSettings $kb_settings Per-KB settings.
	 * @param Relations  $relations   Relations resolver.
	 */
	public function __construct( Settings $settings, KbSettings $kb_settings, Relations $relations ) {
		$this->settings    = $settings;
		$this->kb_settings = $kb_settings;
		$this->relations   = $relations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_fx_docs_save_settings', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Capability of the settings page.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed for Docs → Settings.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'fx_docs_settings_capability', 'manage_options' );
	}

	/**
	 * Adds the page under Docs.
	 */
	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::POST_TYPE,
			__( 'Docs settings', 'flexium-docs' ),
			__( 'Settings', 'flexium-docs' ),
			self::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Admin stylesheet on this page.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue( $hook ): void {
		if ( str_ends_with( (string) $hook, '_page_' . self::SLUG ) ) {
			wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
			wp_enqueue_media();
			wp_enqueue_script(
				'fx-docs-admin-image-field',
				FX_DOCS_URL . 'assets/js/admin-image-field.js',
				array( 'media-editor' ),
				FX_DOCS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Global fields: key => [section, label, type, description].
	 *
	 * @return array<string, array{section: string, label: string, type: string, help: string}>
	 */
	public function global_fields(): array {
		$plugin = Head::seo_plugin();
		$fields = array(
			'parallel_mode'         => array(
				'urls',
				__( 'Parallel (test) mode', 'flexium-docs' ),
				'bool',
				ParallelMode::forced()
					? __( 'BetterDocs is active, so this stays on: the docs run under the test base, are not indexed and do not touch the BetterDocs addresses. Turn it off after BetterDocs is removed.', 'flexium-docs' )
					: __( 'On: the docs run under the test base, are not indexed and leave the old addresses alone. Off: the docs take over the docs base (use it after BetterDocs is removed).', 'flexium-docs' ),
			),
			'parallel_base'         => array( 'urls', __( 'Test base', 'flexium-docs' ), 'slug', __( 'First URL segment in parallel mode: /dokumentacio-teszt/{kb}/{category}/{doc}/.', 'flexium-docs' ) ),
			'docs_base'             => array( 'urls', __( 'Docs base', 'flexium-docs' ), 'slug', __( 'First URL segment of every docs page: /dokumentacio/{kb}/{category}/{doc}/.', 'flexium-docs' ) ),
			'tag_base'              => array( 'urls', __( 'Tag base', 'flexium-docs' ), 'slug', __( 'Tag archives: /{docs base}/{tag base}/{tag}/. No knowledge base may use this slug.', 'flexium-docs' ) ),
			'uncategorized_segment' => array( 'urls', __( 'Segment of docs without category', 'flexium-docs' ), 'slug', __( 'Category segment of docs that have no category: /{docs base}/{kb}/{segment}/{doc}/.', 'flexium-docs' ) ),
			'content_width'         => array( 'display', __( 'Content width (px)', 'flexium-docs' ), 'number', __( 'Maximum width of the docs pages. Larger: less empty space on wide screens. 0 = the full width of the screen. The mockups use 1240.', 'flexium-docs' ) ),
			'header_cover'          => array( 'display', __( 'Full-width header image', 'flexium-docs' ), 'bool', __( 'Category and doc pages show the header image of the knowledge base across the whole header (off: a framed photo on the right).', 'flexium-docs' ) ),
			'load_font'             => array( 'display', __( 'Load the Inter font', 'flexium-docs' ), 'bool', __( 'Turn off when the theme already loads Inter.', 'flexium-docs' ) ),
			'pdf_logo_id'           => array( 'display', __( 'Logo of the PDF export', 'flexium-docs' ), 'image', __( 'In the header of every page of the downloaded PDF (PNG or JPG). Empty: the site logo of the theme, else the site name.', 'flexium-docs' ) ),
			'update_check'          => array( 'display', __( 'Updates from GitHub', 'flexium-docs' ), 'bool', __( 'New versions published on GitHub appear in Plugins and Dashboard → Updates and install with one click (or automatically, when auto-updates are on). Settings and content are kept.', 'flexium-docs' ) ),
			'blocks'                => array( 'display', __( 'Gutenberg blocks', 'flexium-docs' ), 'bool', __( 'Docs search and category grid blocks in the block editor.', 'flexium-docs' ) ),
			'betterdocs_shortcodes' => array( 'display', __( 'BetterDocs shortcodes', 'flexium-docs' ), 'bool', __( 'Render [betterdocs_…] shortcodes left in imported content with the docs components.', 'flexium-docs' ) ),
			'index_categories'      => array( 'seo', __( 'Index category pages', 'flexium-docs' ), 'bool', __( 'Off: category pages get noindex, follow and are left out of the sitemaps.', 'flexium-docs' ) ),
			'index_tags'            => array( 'seo', __( 'Index tag pages', 'flexium-docs' ), 'bool', __( 'Tag pages are short lists; off by default.', 'flexium-docs' ) ),
			'seo_output'            => array(
				'seo',
				__( 'Own SEO tags', 'flexium-docs' ),
				'bool',
				'' !== $plugin
					/* translators: %s: SEO plugin name. */
					? sprintf( __( '%s is active: it prints titles, descriptions and schema; this setting has no effect.', 'flexium-docs' ), 'yoast' === $plugin ? 'Yoast SEO' : 'Rank Math' )
					: __( 'Title, description, canonical, Open Graph and JSON-LD of the docs pages when no SEO plugin is active.', 'flexium-docs' ),
			),
			'title_separator'       => array( 'seo', __( 'Title separator', 'flexium-docs' ), 'text', __( 'Between the parts of the page title: Doc | Knowledge base | Site.', 'flexium-docs' ) ),
			'help_email'            => array( 'feedback', __( 'Help form recipient', 'flexium-docs' ), 'email', __( 'E-mail address of the "Need more help?" form. Empty: the site admin e-mail.', 'flexium-docs' ) ),
			'track_views'           => array( 'feedback', __( 'Count doc views', 'flexium-docs' ), 'bool', __( 'Anonymous daily view counts for the statistics and the popular docs.', 'flexium-docs' ) ),
			'track_editor_views'    => array( 'feedback', __( 'Count views of editors', 'flexium-docs' ), 'bool', __( 'Also count logged-in users who can edit docs.', 'flexium-docs' ) ),
		);

		$out = array();
		foreach ( $fields as $key => $field ) {
			$out[ $key ] = array(
				'section' => $field[0],
				'label'   => $field[1],
				'type'    => $field[2],
				'help'    => $field[3],
			);
		}

		/**
		 * Filters the fields of the global settings tab (add fields for keys
		 * added with fx_docs_settings_schema).
		 *
		 * @param array<string, array{section: string, label: string, type: string, help: string}> $out Fields.
		 */
		return (array) apply_filters( 'fx_docs_settings_fields', $out );
	}

	/**
	 * Labels of the per-KB components.
	 *
	 * @return array<string, string>
	 */
	public static function component_labels(): array {
		return array(
			'search'       => __( 'Search bar', 'flexium-docs' ),
			'breadcrumbs'  => __( 'Breadcrumbs', 'flexium-docs' ),
			'sidebar'      => __( 'Category sidebar', 'flexium-docs' ),
			'toc'          => __( 'Table of contents', 'flexium-docs' ),
			'reading_time' => __( 'Reading time', 'flexium-docs' ),
			'last_updated' => __( 'Last updated date', 'flexium-docs' ),
			'prev_next'    => __( 'Previous / next doc', 'flexium-docs' ),
			'print'        => __( 'Print button', 'flexium-docs' ),
			'pdf'          => __( 'PDF download', 'flexium-docs' ),
			'feedback'     => __( '"Was this article helpful?" vote', 'flexium-docs' ),
			'help_form'    => __( '"Need more help?" form', 'flexium-docs' ),
			'related'      => __( 'Related docs', 'flexium-docs' ),
		);
	}

	/**
	 * Current tab: 'general' or a KB term id.
	 */
	private function tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';

		return ctype_digit( $tab ) || 'general' === $tab ? $tab : 'general';
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'flexium-docs' ), 403 );
		}

		$tab  = $this->tab();
		$kbs  = $this->relations->knowledge_bases();
		$base = admin_url( 'edit.php?post_type=' . PostTypes::POST_TYPE . '&page=' . self::SLUG );
		$kb   = ctype_digit( $tab ) ? get_term( (int) $tab, KbSettings::TAXONOMY ) : null;
		if ( ctype_digit( $tab ) && ! $kb instanceof WP_Term ) {
			$tab = 'general';
		}
		?>
		<div class="wrap fx-docs-admin fx-docs-settings">
			<h1><?php esc_html_e( 'Docs settings', 'flexium-docs' ); ?></h1>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice after the redirect. ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'flexium-docs' ); ?></p></div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'flexium-docs' ); ?>">
				<a class="nav-tab<?php echo 'general' === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $base ); ?>"<?php echo 'general' === $tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'General', 'flexium-docs' ); ?></a>
				<?php foreach ( $kbs as $item ) : ?>
					<?php $active = (string) $item->term_id === $tab; ?>
					<a class="nav-tab<?php echo $active ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', $item->term_id, $base ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item->name ); ?></a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fx_docs_save_settings">
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
				<?php wp_nonce_field( 'fx_docs_save_settings' ); ?>
				<?php
				if ( $kb instanceof WP_Term ) {
					$this->render_kb( $kb );
				} else {
					$this->render_general();
				}
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * The global tab.
	 */
	private function render_general(): void {
		$values   = $this->settings->all();
		$sections = array(
			'urls'     => __( 'URLs', 'flexium-docs' ),
			'display'  => __( 'Display and content', 'flexium-docs' ),
			'seo'      => __( 'Search engines', 'flexium-docs' ),
			'feedback' => __( 'Feedback and statistics', 'flexium-docs' ),
		);
		$fields   = $this->global_fields();

		foreach ( $sections as $section => $title ) {
			echo '<h2>' . esc_html( $title ) . '</h2>';
			if ( 'urls' === $section ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Changing these changes the address of every docs page. Old addresses are not redirected: change them before the site goes live, or add redirects.', 'flexium-docs' ) . '</p></div>';
			}
			echo '<table class="form-table" role="presentation"><tbody>';
			foreach ( $fields as $key => $field ) {
				if ( $section === $field['section'] ) {
					$this->field_row( 'settings', $key, $field['label'], $field['type'], $values[ $key ] ?? '', $field['help'] );
				}
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * One KB tab.
	 *
	 * @param WP_Term $kb KB term.
	 */
	private function render_kb( WP_Term $kb ): void {
		$values = $this->kb_settings->get( $kb );
		$edit   = get_edit_term_link( $kb, KbSettings::TAXONOMY );
		?>
		<p>
			<?php esc_html_e( 'Landing page groups and the header image are set on the knowledge base screen.', 'flexium-docs' ); ?>
			<?php if ( is_string( $edit ) ) : ?>
				<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit landing groups and header image', 'flexium-docs' ); ?></a>
			<?php endif; ?>
		</p>
		<h2><?php esc_html_e( 'Components', 'flexium-docs' ); ?></h2>
		<fieldset class="fx-docs-components">
			<legend class="screen-reader-text"><?php esc_html_e( 'Components', 'flexium-docs' ); ?></legend>
			<?php foreach ( self::component_labels() as $key => $label ) : ?>
				<input type="hidden" name="kb[components][<?php echo esc_attr( $key ); ?>]" value="0">
				<label><input type="checkbox" name="kb[components][<?php echo esc_attr( $key ); ?>]" value="1"<?php checked( ! empty( $values['components'][ $key ] ) ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
		</fieldset>

		<h2><?php esc_html_e( 'Pages', 'flexium-docs' ); ?></h2>
		<table class="form-table" role="presentation"><tbody>
			<?php
			$this->field_row( 'kb', 'layout', __( 'Design of the home page', 'flexium-docs' ), 'layout', $values['layout'], __( 'Manual: tabs with category cards that list their docs; with side navigation: a sticky category menu and one card per category. Knowledge base: category rows that lead to the category pages, with the popular docs; with tiles: an icon mosaic and large category tiles. Also on Docs → Landing page.', 'flexium-docs' ) );
			$this->field_row( 'kb', 'popular_limit', __( 'Popular docs on the home page', 'flexium-docs' ), 'number', $values['popular_limit'], __( 'Knowledge base design: number of popular docs next to the categories; 0 hides the box.', 'flexium-docs' ) );
			$this->field_row( 'kb', 'docs_per_card', __( 'Docs per category card', 'flexium-docs' ), 'number', $values['docs_per_card'], __( '0 = all docs of the category (the old site showed all).', 'flexium-docs' ) );
			$this->field_row( 'kb', 'card_title_tag', __( 'Heading of the category cards', 'flexium-docs' ), 'heading', $values['card_title_tag'], __( 'Under the H2 of the landing groups: h3.', 'flexium-docs' ) );
			$this->field_row( 'kb', 'toc_levels', __( 'Table of contents levels', 'flexium-docs' ), 'levels', $values['toc_levels'], __( 'Headings that get an anchor and a TOC entry.', 'flexium-docs' ) );
			$this->field_row( 'kb', 'toc_min_headings', __( 'Minimum headings for a TOC', 'flexium-docs' ), 'number', $values['toc_min_headings'], __( 'Shorter docs show no table of contents.', 'flexium-docs' ) );
			$this->field_row( 'kb', 'reading_wpm', __( 'Reading speed (words per minute)', 'flexium-docs' ), 'number', $values['reading_wpm'], __( 'For the reading time; 50 to 1000.', 'flexium-docs' ) );
			$this->field_row( 'kb', 'related_limit', __( 'Related docs', 'flexium-docs' ), 'number', $values['related_limit'], __( 'Number of docs in the related docs box; 0 hides it.', 'flexium-docs' ) );
			?>
		</tbody></table>
		<?php
	}

	/**
	 * One form row.
	 *
	 * @param string $group Input name group: settings or kb.
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $type  slug, text, email, bool, number, heading, levels, layout, image.
	 * @param mixed  $value Current value.
	 * @param string $help  Description.
	 */
	private function field_row( string $group, string $key, string $label, string $type, mixed $value, string $help ): void {
		$id   = 'fx-docs-' . $group . '-' . $key;
		$name = $group . '[' . $key . ']';
		$desc = $id . '-desc';
		echo '<tr><th scope="row">';
		if ( ! in_array( $type, array( 'bool', 'levels' ), true ) ) {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo esc_html( $label );
		}
		echo '</th><td>';
		switch ( $type ) {
			case 'bool':
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
				echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" aria-describedby="' . esc_attr( $desc ) . '"' . checked( (bool) $value, true, false ) . '> ' . esc_html( $label ) . '</label>';
				break;
			case 'number':
				echo '<input type="number" class="small-text" min="0" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) (int) $value ) . '" aria-describedby="' . esc_attr( $desc ) . '">';
				break;
			case 'image':
				$url = (int) $value > 0 ? (string) wp_get_attachment_image_url( (int) $value, 'medium' ) : '';
				echo '<div class="fx-docs-image-field" data-fx-docs-image-field>';
				echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) (int) $value ) . '" data-fx-docs-image-input>';
				echo '<span class="fx-docs-image-preview" data-fx-docs-image-preview>' . ( '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="">' : '' ) . '</span> ';
				echo '<button type="button" class="button" data-fx-docs-image-choose data-title="' . esc_attr( $label ) . '" aria-describedby="' . esc_attr( $desc ) . '">' . esc_html__( 'Choose image', 'flexium-docs' ) . '</button> ';
				echo '<button type="button" class="button-link button-link-delete" data-fx-docs-image-remove' . ( (int) $value > 0 ? '' : ' hidden' ) . '>' . esc_html__( 'Remove image', 'flexium-docs' ) . '</button>';
				echo '</div>';
				break;
			case 'layout':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" aria-describedby="' . esc_attr( $desc ) . '">';
				foreach ( array(
					'manual'   => __( 'Manual', 'flexium-docs' ),
					'explorer' => __( 'Manual with side navigation', 'flexium-docs' ),
					'hub'      => __( 'Knowledge base', 'flexium-docs' ),
					'bento'    => __( 'Knowledge base with tiles', 'flexium-docs' ),
				) as $layout => $layout_label ) {
					echo '<option value="' . esc_attr( $layout ) . '"' . selected( $value, $layout, false ) . '>' . esc_html( $layout_label ) . '</option>';
				}
				echo '</select>';
				break;
			case 'heading':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" aria-describedby="' . esc_attr( $desc ) . '">';
				foreach ( array( 'h2', 'h3', 'h4' ) as $tag ) {
					echo '<option value="' . esc_attr( $tag ) . '"' . selected( $value, $tag, false ) . '>' . esc_html( strtoupper( $tag ) ) . '</option>';
				}
				echo '</select>';
				break;
			case 'levels':
				echo '<fieldset aria-describedby="' . esc_attr( $desc ) . '"><legend class="screen-reader-text">' . esc_html( $label ) . '</legend><input type="hidden" name="' . esc_attr( $name ) . '[]" value="">';
				foreach ( array( 2, 3, 4, 5, 6 ) as $level ) {
					echo '<label class="fx-docs-inline"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . (int) $level . '"' . checked( in_array( $level, (array) $value, true ), true, false ) . '> H' . (int) $level . '</label> ';
				}
				echo '</fieldset>';
				break;
			default:
				$input = 'email' === $type ? 'email' : 'text';
				$class = 'slug' === $type ? 'regular-text code' : ( 'text' === $type && 'title_separator' === $key ? 'small-text' : 'regular-text' );
				echo '<input type="' . esc_attr( $input ) . '" class="' . esc_attr( $class ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" aria-describedby="' . esc_attr( $desc ) . '">';
		}
		echo '<p class="description" id="' . esc_attr( $desc ) . '">' . esc_html( $help ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * Saves a tab (admin-post.php?action=fx_docs_save_settings).
	 */
	public function save(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'flexium-docs' ), 403 );
		}
		check_admin_referer( 'fx_docs_save_settings' );

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'general';

		if ( ctype_digit( $tab ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by KbSettings::sanitize().
			$values = isset( $_POST['kb'] ) && is_array( $_POST['kb'] ) ? wp_unslash( $_POST['kb'] ) : array();
			if ( isset( $values['toc_levels'] ) ) {
				$values['toc_levels'] = array_values( array_filter( (array) $values['toc_levels'], 'strlen' ) );
			}
			$allowed = array_flip( array( 'layout', 'popular_limit', 'components', 'docs_per_card', 'card_title_tag', 'toc_levels', 'toc_min_headings', 'reading_wpm', 'related_limit' ) );
			$this->kb_settings->update( (int) $tab, array_intersect_key( (array) $values, $allowed ) );
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Settings::sanitize().
			$values = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
			$values = array_intersect_key( (array) $values, $this->global_fields() );
			// While BetterDocs is active the parallel switch cannot be turned off.
			if ( ParallelMode::forced() ) {
				$values['parallel_mode'] = true;
			}
			if ( isset( $values['help_email'] ) && '' !== trim( (string) $values['help_email'] ) && ! is_email( (string) $values['help_email'] ) ) {
				unset( $values['help_email'] );
			}
			$this->settings->update( $values );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type' => PostTypes::POST_TYPE,
					'page'      => self::SLUG,
					'tab'       => 'general' === $tab ? false : $tab,
					'updated'   => 1,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}
}
