<?php
/**
 * URL category selector on the doc edit screen.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Contracts\Service;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Side meta box "URL category": for a doc in several categories, which one
 * builds its address (/{kb}/{category chain}/{doc}/). "Automatic" = the
 * first by name, like the old site. Saved as `_fx_docs_url_category`; works
 * in the block and the classic editor. The old address redirects to the new
 * one (the router sends docs requested under another category to their
 * canonical URL).
 */
final class UrlCategoryBox implements Service {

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
		add_action( 'add_meta_boxes_' . PostTypes::POST_TYPE, array( $this, 'add' ) );
		add_action( 'save_post_' . PostTypes::POST_TYPE, array( $this, 'save' ), 20, 2 );
	}

	/**
	 * Adds the box.
	 */
	public function add(): void {
		add_meta_box( 'fx-docs-url-category', __( 'URL category', 'flexium-docs' ), array( $this, 'render' ), PostTypes::POST_TYPE, 'side', 'default' );
	}

	/**
	 * Renders the box.
	 *
	 * @param WP_Post $post Doc.
	 */
	public function render( WP_Post $post ): void {
		$categories = $this->relations->doc_categories( $post->ID );
		$frozen     = $this->meta->doc_url_category_id( $post->ID );
		$current    = $this->relations->doc_url_category( $post );
		wp_nonce_field( 'fx_docs_url_category', 'fx_docs_url_category_nonce' );

		if ( count( $categories ) < 2 ) {
			echo '<p class="description">' . esc_html__( 'The doc has one category or none; it builds the address. With more categories you can choose which one does.', 'flexium-docs' ) . '</p>';
			echo '<input type="hidden" name="fx_docs_url_category" value="' . (int) $frozen . '">';
		} else {
			echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'URL category', 'flexium-docs' ) . '</legend>';
			printf(
				'<p><label><input type="radio" name="fx_docs_url_category" value="0"%1$s> %2$s</label></p>',
				checked( 0 === $frozen || ! in_array( $frozen, wp_list_pluck( $categories, 'term_id' ), true ), true, false ),
				/* translators: %s: category name. */
				esc_html( sprintf( __( 'Automatic (first by name: %s)', 'flexium-docs' ), $categories[0]->name ) )
			);
			foreach ( $categories as $category ) {
				$chain = implode( ' › ', wp_list_pluck( $this->relations->category_chain( $category ), 'name' ) );
				printf(
					'<p><label><input type="radio" name="fx_docs_url_category" value="%1$d"%2$s> %3$s</label></p>',
					(int) $category->term_id,
					checked( $frozen, $category->term_id, false ),
					esc_html( $chain )
				);
			}
			echo '</fieldset>';
		}

		if ( 'publish' === $post->post_status && null !== $current ) {
			echo '<p class="description">' . esc_html__( 'Current address:', 'flexium-docs' ) . '<br><code>' . esc_html( (string) wp_make_link_relative( (string) get_permalink( $post ) ) ) . '</code></p>';
		}
		echo '<p class="description">' . esc_html__( 'After a change the old address redirects to the new one.', 'flexium-docs' ) . '</p>';
	}

	/**
	 * Saves the choice.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 */
	public function save( $post_id, $post ): void {
		if ( ! isset( $_POST['fx_docs_url_category_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fx_docs_url_category_nonce'] ) ), 'fx_docs_url_category' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( (int) $post_id ) || ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}

		$choice = isset( $_POST['fx_docs_url_category'] ) ? absint( $_POST['fx_docs_url_category'] ) : 0;
		$ids    = wp_list_pluck( $this->relations->doc_categories( (int) $post_id ), 'term_id' );
		$this->meta->set_doc_url_category_id( (int) $post_id, in_array( $choice, $ids, true ) ? $choice : 0 );
		clean_post_cache( (int) $post_id );
	}
}
