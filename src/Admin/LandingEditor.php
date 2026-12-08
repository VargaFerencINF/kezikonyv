<?php
/**
 * Docs → Landing page: editor of the KB home (tabs, categories, header image).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Front\IconLibrary;
use Flexium\Docs\Front\Icons;
use Flexium\Docs\Rest\FeedbackController;
use Flexium\Docs\Rest\LandingController;
use Flexium\Docs\Settings\KbSettings;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * One screen per knowledge base that mirrors its home page: the header image,
 * then the tabs (landing groups) in order, each with its category cards.
 * Editors add, rename, re-icon, reorder and remove tabs, create categories
 * straight into a tab and move cards between tabs and inside them (drag
 * handle, up / down buttons, a "tab" select, Alt + arrow keys). One "Save"
 * sends everything (REST, `wp_rest` nonce). The board is built by
 * assets/js/admin-landing.js from the JSON below; without JavaScript the
 * page explains that it needs it.
 */
final class LandingEditor implements Service {

	public const SLUG = 'fx-docs-landing';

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
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Constructor.
	 *
	 * @param KbSettings   $kb_settings Per-KB settings.
	 * @param CategoryTree $tree        Category tree.
	 * @param Relations    $relations   Relations resolver.
	 */
	public function __construct( KbSettings $kb_settings, CategoryTree $tree, Relations $relations ) {
		$this->kb_settings = $kb_settings;
		$this->tree        = $tree;
		$this->relations   = $relations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the page under Docs.
	 */
	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::POST_TYPE,
			__( 'Landing page', 'flexium-docs' ),
			__( 'Landing page', 'flexium-docs' ),
			LandingController::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * URL of the editor of a KB.
	 *
	 * @param int $kb_id KB term id (0 = first KB).
	 */
	public static function url( int $kb_id = 0 ): string {
		$args = array(
			'post_type' => PostTypes::POST_TYPE,
			'page'      => self::SLUG,
		);
		if ( $kb_id > 0 ) {
			$args['kb'] = $kb_id;
		}

		return add_query_arg( $args, admin_url( 'edit.php' ) );
	}

	/**
	 * The KB being edited.
	 */
	private function current_kb(): ?WP_Term {
		$kbs = $this->relations->knowledge_bases();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- KB switch only.
		$id   = isset( $_GET['kb'] ) ? absint( $_GET['kb'] ) : 0;
		$term = $id ? get_term( $id, Taxonomies::KB ) : ( $kbs[0] ?? null );

		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Scripts and styles on this page.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue( $hook ): void {
		if ( ! str_ends_with( (string) $hook, '_page_' . self::SLUG ) ) {
			return;
		}
		$kb = $this->current_kb();

		wp_enqueue_media();
		IconPicker::enqueue();
		wp_enqueue_script(
			'fx-docs-admin-landing',
			FX_DOCS_URL . 'assets/js/admin-landing.js',
			array( 'media-editor', IconPicker::HANDLE ),
			FX_DOCS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'fx-docs-admin-landing', 'window.fxDocsLanding=' . wp_json_encode( null !== $kb ? $this->data( $kb ) : array() ) . ';', 'before' );
	}

	/**
	 * Board data of a KB.
	 *
	 * @param WP_Term $kb KB.
	 * @return array<string, mixed>
	 */
	private function data( WP_Term $kb ): array {
		$settings   = $this->kb_settings->get( $kb );
		$categories = array();
		$roots      = array();
		foreach ( $this->tree->kb_tree( $kb ) as $node ) {
			$roots[]                            = (int) $node['id'];
			$categories[ (string) $node['id'] ] = LandingController::category_data( (int) $node['id'] );
		}

		$groups = array();
		$used   = array();
		$glyphs = array();
		foreach ( (array) $settings['landing_groups'] as $group ) {
			$ids = array_values( array_intersect( array_map( 'intval', (array) $group['term_ids'] ), $roots ) );
			if ( IconLibrary::is_library( (string) $group['icon'] ) ) {
				$glyphs[ (string) $group['icon'] ] = Icons::svg( (string) $group['icon'], 18 );
			}
			$used     = array_merge( $used, $ids );
			$groups[] = array(
				'label' => (string) $group['label'],
				'icon'  => (string) $group['icon'],
				'ids'   => $ids,
			);
		}

		$icons = array();
		foreach ( Icons::names() as $name ) {
			$icons[] = array(
				'name' => $name,
				'svg'  => Icons::svg( $name, 18 ),
			);
		}

		$image = (int) $settings['hero_image_id'];
		$link  = get_term_link( $kb );

		return array(
			'rest'       => array(
				'save'     => esc_url_raw( rest_url( FeedbackController::NAMESPACE . '/landing/' . $kb->term_id ) ),
				'category' => esc_url_raw( rest_url( FeedbackController::NAMESPACE . '/landing/' . $kb->term_id . '/category' ) ),
			),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'canCreate'  => current_user_can( (string) get_taxonomy( Taxonomies::CATEGORY )->cap->edit_terms ),
			'kb'         => array(
				'id'   => $kb->term_id,
				'name' => wp_specialchars_decode( $kb->name, ENT_QUOTES ),
				'view' => is_string( $link ) ? $link : '',
			),
			'hero'       => array(
				'id'  => $image,
				'url' => $image ? (string) wp_get_attachment_image_url( $image, 'medium' ) : '',
			),
			'layout'     => (string) $settings['layout'],
			'groups'     => $groups,
			'unassigned' => array_values( array_diff( $roots, $used ) ),
			'categories' => (object) $categories,
			'icons'      => $icons,
			'glyphs'     => (object) $glyphs,
			'i18n'       => self::strings(),
		);
	}

	/**
	 * UI strings of the board.
	 *
	 * @return array<string, string>
	 */
	private static function strings(): array {
		return array(
			'design'          => __( 'Design of the home page', 'flexium-docs' ),
			'designManual'    => __( 'Manual', 'flexium-docs' ),
			'designManualD'   => __( 'Tabs; each category is a card that lists its docs (like the Kézikönyv).', 'flexium-docs' ),
			'designHub'       => __( 'Knowledge base', 'flexium-docs' ),
			'designHubD'      => __( 'A list of large category rows that lead to the category pages, with the popular docs next to them (like the Tudásbázis). Tabs become headings above the rows.', 'flexium-docs' ),
			'designExplorer'  => __( 'Manual with side navigation', 'flexium-docs' ),
			'designExplorerD' => __( 'A sticky side navigation with the category icons and one card per category with its docs and sub-categories, in the style of the service pages of the website. Tabs become headings.', 'flexium-docs' ),
			'designBento'     => __( 'Knowledge base with tiles', 'flexium-docs' ),
			'designBentoD'    => __( 'A hero with a mosaic of the category icons, an overview with every category, then large category tiles that lead to the category pages, in the style of the module pages of the website.', 'flexium-docs' ),
			'designManualT'   => __( 'Manual-type designs (docs listed on the home page)', 'flexium-docs' ),
			'designHubT'      => __( 'Knowledge-base-type designs (categories lead to their pages)', 'flexium-docs' ),
			'hero'            => __( 'Header image', 'flexium-docs' ),
			'heroHelp'        => __( 'Photo behind the search box of the knowledge base home (also in the header of the category and doc pages). Without an image a soft colour band is shown.', 'flexium-docs' ),
			'choose'          => __( 'Choose image', 'flexium-docs' ),
			'remove'          => __( 'Remove image', 'flexium-docs' ),
			'mediaTitle'      => __( 'Choose header image', 'flexium-docs' ),
			'mediaButton'     => __( 'Use as header image', 'flexium-docs' ),
			'tabs'            => __( 'Tabs and categories', 'flexium-docs' ),
			'tabsHelp'        => __( 'The tabs are the buttons under the header of the home page; each tab shows its categories as cards, in this order. Drag a card or a tab by its handle, or use the buttons.', 'flexium-docs' ),
			'tab'             => __( 'Tab', 'flexium-docs' ),
			'tabName'         => __( 'Tab name', 'flexium-docs' ),
			'icon'            => __( 'Icon', 'flexium-docs' ),
			'tabIcon'         => __( 'Icon of the tab', 'flexium-docs' ),
			'catIcon'         => __( 'Icon of the category', 'flexium-docs' ),
			'defaultIcon2'    => __( 'Default icon', 'flexium-docs' ),
			'ownImage'        => __( 'Back to the image icon', 'flexium-docs' ),
			/* translators: %s: category name. */
			'changeIcon'      => __( 'Change the icon: %s', 'flexium-docs' ),
			'newTab'          => __( 'Add tab', 'flexium-docs' ),
			'newTabName'      => __( 'New tab', 'flexium-docs' ),
			'deleteTab'       => __( 'Delete tab', 'flexium-docs' ),
			/* translators: %s: tab name. */
			'deleteConfirm'   => __( 'Delete the tab "%s"? Its categories stay and move to "Without tab".', 'flexium-docs' ),
			'emptyTab'        => __( 'No categories yet: the tab stays hidden on the home page until it has one.', 'flexium-docs' ),
			'unassigned'      => __( 'Without tab', 'flexium-docs' ),
			'unassignedHelp'  => __( 'Not shown on the home page while the knowledge base has tabs (the sidebar still lists them). Without any tab, every category is shown.', 'flexium-docs' ),
			'up'              => __( 'Move up', 'flexium-docs' ),
			'down'            => __( 'Move down', 'flexium-docs' ),
			'drag'            => __( 'Drag to move', 'flexium-docs' ),
			'moveTo'          => __( 'Tab of the category', 'flexium-docs' ),
			'docs'            => __( 'docs', 'flexium-docs' ),
			'edit'            => __( 'Edit category', 'flexium-docs' ),
			'newCategory'     => __( 'New category name', 'flexium-docs' ),
			'addCategory'     => __( 'Add category', 'flexium-docs' ),
			'creating'        => __( 'Creating the category…', 'flexium-docs' ),
			/* translators: %s: category name. */
			'created'         => __( 'Category "%s" created. Save to keep its place.', 'flexium-docs' ),
			'createError'     => __( 'The category could not be created:', 'flexium-docs' ),
			/* translators: 1: item name, 2: position, 3: number of items, 4: list name. */
			'moved'           => __( '%1$s: position %2$d of %3$d in %4$s.', 'flexium-docs' ),
			'save'            => __( 'Save', 'flexium-docs' ),
			'saving'          => __( 'Saving…', 'flexium-docs' ),
			'saved'           => __( 'Saved. The home page shows the new layout.', 'flexium-docs' ),
			'saveError'       => __( 'Could not save:', 'flexium-docs' ),
			'nameMissing'     => __( 'Every tab needs a name.', 'flexium-docs' ),
			'unsaved'         => __( 'You have unsaved changes.', 'flexium-docs' ),
			'preview'         => __( 'View the home page', 'flexium-docs' ),
			'defaultIcon'     => __( 'folder (default)', 'flexium-docs' ),
		);
	}

	/**
	 * Renders the page shell.
	 */
	public function render(): void {
		if ( ! current_user_can( LandingController::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit the landing page.', 'flexium-docs' ), 403 );
		}
		$kbs = $this->relations->knowledge_bases();
		$kb  = $this->current_kb();
		?>
		<div class="wrap fx-docs-admin fx-docs-landing">
			<h1><?php esc_html_e( 'Landing page', 'flexium-docs' ); ?></h1>
			<?php if ( count( $kbs ) > 1 ) : ?>
				<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Knowledge bases', 'flexium-docs' ); ?>">
					<?php foreach ( $kbs as $item ) : ?>
						<?php $active = $kb instanceof WP_Term && $item->term_id === $kb->term_id; ?>
						<a class="nav-tab<?php echo $active ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( (int) $item->term_id ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item->name ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
			<?php if ( ! $kb instanceof WP_Term ) : ?>
				<p><?php esc_html_e( 'Create a knowledge base first.', 'flexium-docs' ); ?></p>
			<?php else : ?>
				<div class="fx-landing" data-fx-docs-landing></div>
				<noscript><p><?php esc_html_e( 'The landing page editor needs JavaScript.', 'flexium-docs' ); ?></p></noscript>
			<?php endif; ?>
		</div>
		<?php
	}
}
