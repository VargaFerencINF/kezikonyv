<?php
/**
 * Docs → Order admin page.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Front\View;
use Flexium\Docs\Rest\FeedbackController;
use Flexium\Docs\Rest\OrderController;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Ordering screen of one knowledge base: the order of the KBs, of the
 * categories on each level and of the docs inside each category. Items are
 * moved with the pointer (drag handle) or the keyboard (up / down buttons,
 * Alt + arrow keys) inside their own list; nothing changes parent, so no
 * URL changes. Saved in one request (REST, nonce) by assets/js/admin-order.js.
 */
final class OrderPage implements Service {

	public const SLUG = 'fx-docs-order';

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
	 * View data (landing groups).
	 *
	 * @var View
	 */
	private View $view;

	/**
	 * Constructor.
	 *
	 * @param CategoryTree $tree      Category tree.
	 * @param Relations    $relations Relations resolver.
	 * @param View         $view      View data.
	 */
	public function __construct( CategoryTree $tree, Relations $relations, View $view ) {
		$this->tree      = $tree;
		$this->relations = $relations;
		$this->view      = $view;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the page under Docs.
	 */
	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::POST_TYPE,
			__( 'Order of categories and docs', 'flexium-docs' ),
			__( 'Order', 'flexium-docs' ),
			OrderController::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Script and styles on this page.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue( $hook ): void {
		if ( ! str_ends_with( (string) $hook, '_page_' . self::SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
		wp_enqueue_script(
			'fx-docs-admin-order',
			FX_DOCS_URL . 'assets/js/admin-order.js',
			array(),
			FX_DOCS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'fx-docs-admin-order',
			'window.fxDocsOrder=' . wp_json_encode(
				array(
					'rest'  => esc_url_raw( rest_url( FeedbackController::NAMESPACE . '/order' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'i18n'  => array(
						/* translators: 1: item name, 2: position, 3: number of items. */
						'moved'   => __( '%1$s moved to position %2$d of %3$d.', 'flexium-docs' ),
						/* translators: %s: item name. */
						'first'   => __( '%s is already the first in its list.', 'flexium-docs' ),
						/* translators: %s: item name. */
						'last'    => __( '%s is already the last in its list.', 'flexium-docs' ),
						'saving'  => __( 'Saving…', 'flexium-docs' ),
						'saved'   => __( 'Order saved.', 'flexium-docs' ),
						'error'   => __( 'The order could not be saved.', 'flexium-docs' ),
						'unsaved' => __( 'You have unsaved changes.', 'flexium-docs' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( OrderController::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to reorder docs.', 'flexium-docs' ), 403 );
		}

		$kbs = $this->relations->knowledge_bases();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- KB switch only.
		$kb_id = isset( $_GET['kb'] ) ? absint( $_GET['kb'] ) : ( array() !== $kbs ? $kbs[0]->term_id : 0 );
		$kb    = $kb_id ? get_term( $kb_id, \Flexium\Docs\Content\Taxonomies::KB ) : null;
		$base  = admin_url( 'edit.php?post_type=' . PostTypes::POST_TYPE . '&page=' . self::SLUG );
		?>
		<div class="wrap fx-docs-admin fx-docs-order" data-fx-docs-order>
			<h1><?php esc_html_e( 'Order of categories and docs', 'flexium-docs' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Drag an item by its handle, or use its up / down buttons (Alt + arrow keys also work on a focused item). Items move inside their own list; the order is used on the landing page, the category pages, the sidebar and the previous / next links. Moving does not change any address.', 'flexium-docs' ); ?></p>

			<?php if ( count( $kbs ) > 1 && current_user_can( 'manage_knowledge_base_terms' ) ) : ?>
				<h2><?php esc_html_e( 'Knowledge bases', 'flexium-docs' ); ?></h2>
				<ol class="fx-docs-sortable" data-fx-docs-sortable="kbs" aria-label="<?php esc_attr_e( 'Knowledge bases', 'flexium-docs' ); ?>">
					<?php foreach ( $kbs as $item ) : ?>
						<?php $this->item( (int) $item->term_id, $item->name, 'kb' ); ?>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>

			<?php if ( count( $kbs ) > 1 ) : ?>
				<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Knowledge bases', 'flexium-docs' ); ?>">
					<?php foreach ( $kbs as $item ) : ?>
						<?php $active = $kb instanceof WP_Term && $item->term_id === $kb->term_id; ?>
						<a class="nav-tab<?php echo $active ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'kb', $item->term_id, $base ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item->name ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php if ( $kb instanceof WP_Term ) : ?>
				<?php $nodes = $this->tree->kb_tree( $kb ); ?>
				<h2><?php echo esc_html( sprintf( /* translators: %s: knowledge base name. */ __( 'Categories and docs of %s', 'flexium-docs' ), $kb->name ) ); ?></h2>
				<?php if ( array() === $nodes ) : ?>
					<p><?php esc_html_e( 'This knowledge base has no categories yet.', 'flexium-docs' ); ?></p>
				<?php else : ?>
					<?php
					$this->prime( $nodes );
					$groups = $this->view->groups( $kb );
					?>
					<?php if ( 1 === count( $groups ) && '' === $groups[0]['label'] ) : ?>
						<ol class="fx-docs-sortable fx-docs-order-tree" data-fx-docs-sortable="categories" data-parent="<?php echo (int) $nodes[0]['parent']; ?>" aria-label="<?php esc_attr_e( 'Top-level categories', 'flexium-docs' ); ?>">
							<?php $this->categories( $nodes ); ?>
						</ol>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'The landing page shows the top-level categories in groups: their order inside each group is saved to the group (the tabs themselves are edited on Docs → Landing page).', 'flexium-docs' ); ?></p>
						<?php foreach ( $groups as $group ) : ?>
							<?php
							$label = '' !== $group['label'] ? $group['label'] : __( 'Categories', 'flexium-docs' );
							$index = preg_match( '/^fxd-g-(\d+)-/', (string) $group['id'], $m ) ? (int) $m[1] - 1 : -1;
							?>
							<h3 class="fx-docs-order-group"><?php echo esc_html( $label ); ?></h3>
							<?php if ( $index >= 0 ) : ?>
								<ol class="fx-docs-sortable fx-docs-order-tree" data-fx-docs-sortable="group" data-kb="<?php echo (int) $kb->term_id; ?>" data-group="<?php echo (int) $index; ?>" aria-label="<?php echo esc_attr( $label ); ?>">
							<?php else : ?>
								<ol class="fx-docs-sortable fx-docs-order-tree" data-fx-docs-sortable="categories" data-parent="0" aria-label="<?php echo esc_attr( $label ); ?>">
							<?php endif; ?>
								<?php $this->categories( $group['nodes'] ); ?>
							</ol>
						<?php endforeach; ?>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>

			<div class="fx-docs-order-bar">
				<button type="button" class="button button-primary" data-fx-docs-order-save disabled><?php esc_html_e( 'Save order', 'flexium-docs' ); ?></button>
				<span class="fx-docs-order-status" role="status" aria-live="polite"></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Category items, recursively (docs and sub-categories inside).
	 *
	 * @param array<int, array<string, mixed>> $nodes Sibling nodes.
	 */
	private function categories( array $nodes ): void {
		foreach ( $nodes as $node ) {
			$this->item( (int) $node['id'], (string) $node['name'], 'category', (int) $node['total'] );
			if ( array() !== $node['docs'] ) {
				printf(
					'<ol class="fx-docs-sortable fx-docs-order-docs" data-fx-docs-sortable="docs" data-category="%1$d" aria-label="%2$s">',
					(int) $node['id'],
					/* translators: %s: category name. */
					esc_attr( sprintf( __( 'Docs of %s', 'flexium-docs' ), $node['name'] ) )
				);
				foreach ( $node['docs'] as $doc_id ) {
					$this->item( (int) $doc_id, get_the_title( (int) $doc_id ), 'doc' );
					echo '</li>';
				}
				echo '</ol>';
			}
			if ( array() !== $node['children'] ) {
				printf(
					'<ol class="fx-docs-sortable" data-fx-docs-sortable="categories" data-parent="%1$d" aria-label="%2$s">',
					(int) $node['id'],
					/* translators: %s: category name. */
					esc_attr( sprintf( __( 'Sub-categories of %s', 'flexium-docs' ), $node['name'] ) )
				);
				$this->categories( $node['children'] );
				echo '</ol>';
			}
			echo '</li>';
		}
	}

	/**
	 * Opening tag and row of an item (the caller closes the li).
	 *
	 * @param int    $id    Term or post id.
	 * @param string $name  Label.
	 * @param string $kind  kb, category or doc.
	 * @param int    $count Doc count (categories).
	 */
	private function item( int $id, string $name, string $kind, int $count = -1 ): void {
		$icons = array(
			'kb'       => 'dashicons-book',
			'category' => 'dashicons-category',
			'doc'      => 'dashicons-media-document',
		);
		?>
		<li class="fx-docs-order-item fx-docs-order-item--<?php echo esc_attr( $kind ); ?>" data-id="<?php echo (int) $id; ?>" data-name="<?php echo esc_attr( $name ); ?>">
			<div class="fx-docs-order-row">
				<span class="fx-docs-order-handle" aria-hidden="true" title="<?php esc_attr_e( 'Drag', 'flexium-docs' ); ?>"><span class="dashicons dashicons-move"></span></span>
				<span class="dashicons <?php echo esc_attr( $icons[ $kind ] ); ?>" aria-hidden="true"></span>
				<span class="fx-docs-order-name"><?php echo esc_html( $name ); ?></span>
				<?php if ( $count >= 0 ) : ?>
					<span class="fx-docs-order-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
				<?php endif; ?>
				<span class="fx-docs-order-buttons">
					<button type="button" class="button button-small" data-fx-docs-move="-1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: item name. */ __( 'Move %s up', 'flexium-docs' ), $name ) ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
					<button type="button" class="button button-small" data-fx-docs-move="1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: item name. */ __( 'Move %s down', 'flexium-docs' ), $name ) ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
				</span>
			</div>
		<?php
	}

	/**
	 * Primes the posts of the tree (one query for the titles).
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 */
	private function prime( array $nodes ): void {
		$ids  = array();
		$walk = static function ( array $nodes ) use ( &$walk, &$ids ): void {
			foreach ( $nodes as $node ) {
				$ids = array_merge( $ids, (array) $node['docs'] );
				$walk( (array) $node['children'] );
			}
		};
		$walk( $nodes );
		if ( array() !== $ids ) {
			_prime_post_caches( array_unique( array_map( 'intval', $ids ) ), false, false );
		}
	}
}
