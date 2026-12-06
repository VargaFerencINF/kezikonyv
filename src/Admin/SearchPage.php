<?php
/**
 * Docs → Search: searches without results (work list) and the synonym dictionary.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Analytics\Stats;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Search\Normalizer;
use Flexium\Docs\Search\Synonyms;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Two tabs for editors (capability of the statistics):
 *
 * - "No results" (D1): the searches that found nothing in a period, merged
 *   when only the word order differs, with what the search finds now, and
 *   actions: mark as handled (hidden until searched again), add as synonym,
 *   new doc with the query as title, open the search.
 * - "Synonyms" (D2): edit the groups, test a query, export the dictionary
 *   as CSV (Excel) or as a package for an AI assistant, import the answer
 *   with a preview of every change, restore one of the last versions.
 */
final class SearchPage implements Service {

	public const SLUG = 'fx-docs-search';

	public const HANDLED_OPTION = 'fx_docs_search_handled';

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Constructor.
	 *
	 * @param Relations $relations Relations resolver.
	 */
	public function __construct( Relations $relations ) {
		$this->relations = $relations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 12 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		foreach ( array( 'handled', 'syn_save', 'syn_export', 'syn_import', 'syn_apply', 'syn_restore' ) as $action ) {
			add_action( 'admin_post_fx_docs_' . $action, array( $this, 'action_' . $action ) );
		}
	}

	/**
	 * Adds the page under Docs.
	 */
	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::POST_TYPE,
			__( 'Search', 'flexium-docs' ),
			__( 'Search', 'flexium-docs' ),
			StatsPage::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Admin styles on this page.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue( $hook ): void {
		if ( str_ends_with( (string) $hook, '_page_' . self::SLUG ) ) {
			wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
		}
	}

	/**
	 * URL of a tab.
	 *
	 * @param string               $tab  missing or synonyms.
	 * @param array<string, mixed> $args Extra query args.
	 */
	public static function url( string $tab = 'missing', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => PostTypes::POST_TYPE,
					'page'      => self::SLUG,
					'tab'       => $tab,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Stops the request unless the user may use the page.
	 */
	private function guard(): void {
		if ( ! current_user_can( StatsPage::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'flexium-docs' ), 403 );
		}
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch only.
		$tab = isset( $_GET['tab'] ) && 'synonyms' === $_GET['tab'] ? 'synonyms' : 'missing';
		?>
		<div class="wrap fx-docs-admin fx-docs-searchpage">
			<h1><?php esc_html_e( 'Search', 'flexium-docs' ); ?></h1>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Search', 'flexium-docs' ); ?>">
				<a class="nav-tab<?php echo 'missing' === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( 'missing' ) ); ?>"<?php echo 'missing' === $tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'No results', 'flexium-docs' ); ?></a>
				<a class="nav-tab<?php echo 'synonyms' === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( 'synonyms' ) ); ?>"<?php echo 'synonyms' === $tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Synonyms', 'flexium-docs' ); ?></a>
			</nav>
			<?php
			$this->notices();
			if ( 'synonyms' === $tab ) {
				$this->render_synonyms();
			} else {
				$this->render_missing();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Result notices after an action.
	 */
	private function notices(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$num  = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		// phpcs:enable
		$messages = array(
			/* translators: %d: number of groups. */
			'saved'    => sprintf( __( 'Synonyms saved: %d groups.', 'flexium-docs' ), $num ),
			/* translators: %d: number of groups. */
			'imported' => sprintf( __( 'Import applied: %d groups.', 'flexium-docs' ), $num ),
			'restored' => __( 'Earlier version restored.', 'flexium-docs' ),
			'handled'  => __( 'Marked as handled. It comes back when somebody searches it again.', 'flexium-docs' ),
			'reopened' => __( 'Back on the list.', 'flexium-docs' ),
			'empty'    => __( 'Nothing to import: choose a file or paste the text.', 'flexium-docs' ),
		);
		if ( isset( $messages[ $done ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'empty' === $done ? 'warning' : 'success', esc_html( $messages[ $done ] ) );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * No results (D1)
	 * ------------------------------------------------------------------
	 */

	/**
	 * Handled queries: "kb|query" => day marked (Y-m-d).
	 *
	 * @return array<string, string>
	 */
	public static function handled(): array {
		return array_filter( (array) get_option( self::HANDLED_OPTION, array() ), 'is_string' );
	}

	/**
	 * Rows of the work list (handled ones left out unless searched again).
	 *
	 * @param int  $days         Days back.
	 * @param int  $kb_id        KB (0 = all).
	 * @param bool $show_handled Also the handled ones.
	 * @return array<int, array<string, mixed>>
	 */
	public static function missing_rows( int $days, int $kb_id, bool $show_handled = false ): array {
		$stats   = new Stats( gmdate( 'Y-m-d', time() - ( max( 1, $days ) - 1 ) * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ), $kb_id );
		$handled = self::handled();
		$rows    = array();
		foreach ( $stats->missing( 200 ) as $row ) {
			$key            = $row['kb_id'] . '|' . $row['query'];
			$row['handled'] = $handled[ $key ] ?? '';
			if ( '' !== $row['handled'] && $row['last'] <= $row['handled'] && ! $show_handled ) {
				continue;
			}
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * The "No results" tab.
	 */
	private function render_missing(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$days = isset( $_GET['days'] ) ? max( 1, min( 365, absint( $_GET['days'] ) ) ) : 90;
		$kb   = isset( $_GET['kb'] ) ? absint( $_GET['kb'] ) : 0;
		$all  = ! empty( $_GET['handled'] );
		// phpcs:enable
		$rows = self::missing_rows( $days, $kb, $all );
		$kbs  = $this->relations->knowledge_bases();
		?>
		<p class="description"><?php esc_html_e( 'What visitors searched for and did not find. Write a doc for it, add the word to an existing doc, or add it as a synonym of a word the docs use.', 'flexium-docs' ); ?></p>
		<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="fx-docs-stats-filter">
			<input type="hidden" name="post_type" value="<?php echo esc_attr( PostTypes::POST_TYPE ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="hidden" name="tab" value="missing">
			<label><?php esc_html_e( 'Period', 'flexium-docs' ); ?>
				<select name="days">
					<?php foreach ( array( 7, 30, 90, 365 ) as $option ) : ?>
						<?php /* translators: %d: number of days. */ ?>
						<option value="<?php echo (int) $option; ?>"<?php selected( $days, $option ); ?>><?php echo esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $option, 'flexium-docs' ), $option ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'Knowledge base', 'flexium-docs' ); ?>
				<select name="kb">
					<option value="0"><?php esc_html_e( 'All', 'flexium-docs' ); ?></option>
					<?php foreach ( $kbs as $term ) : ?>
						<option value="<?php echo (int) $term->term_id; ?>"<?php selected( $kb, $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><input type="checkbox" name="handled" value="1"<?php checked( $all ); ?>> <?php esc_html_e( 'Show handled ones too', 'flexium-docs' ); ?></label>
			<?php submit_button( __( 'Filter', 'flexium-docs' ), 'secondary', '', false ); ?>
		</form>
		<?php if ( array() === $rows ) : ?>
			<p class="fx-docs-stats-empty"><?php esc_html_e( 'No searches without results in this period.', 'flexium-docs' ); ?></p>
			<?php
			return;
		endif;
		?>
		<table class="widefat striped fx-docs-missing">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Search', 'flexium-docs' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Knowledge base', 'flexium-docs' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Times', 'flexium-docs' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last searched', 'flexium-docs' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Now', 'flexium-docs' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actions', 'flexium-docs' ); ?></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$term  = $row['kb_id'] > 0 ? get_term( $row['kb_id'], Taxonomies::KB ) : null;
					$term  = $term instanceof WP_Term ? $term : null;
					$found = (int) ( fx_docs_search( $row['query'], null !== $term ? $term->slug : '', 1 )['total'] ?? 0 );
					$new   = add_query_arg(
						array(
							'post_type'  => PostTypes::POST_TYPE,
							'post_title' => rawurlencode( $row['query'] ),
						),
						admin_url( 'post-new.php' )
					);
					?>
					<tr>
						<td><code><?php echo esc_html( $row['query'] ); ?></code>
							<?php if ( array() !== $row['variants'] ) : ?>
								<br><span class="description"><?php echo esc_html( __( 'Also:', 'flexium-docs' ) . ' ' . implode( ', ', $row['variants'] ) ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $row['handled'] ) : ?>
								<br><span class="fx-docs-badge"><?php esc_html_e( 'Handled', 'flexium-docs' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( null !== $term ? $term->name : __( 'All', 'flexium-docs' ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['searches'] ) ); ?></td>
						<td><?php echo esc_html( mysql2date( (string) get_option( 'date_format' ), $row['last'] ) ); ?></td>
						<td>
							<?php if ( $found > 0 ) : ?>
								<?php /* translators: %d: number of docs. */ ?>
								<a href="<?php echo esc_url( fx_docs_search_url( $row['query'], $term ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( sprintf( _n( 'Finds %d doc', 'Finds %d docs', $found, 'flexium-docs' ), $found ) ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'Still nothing', 'flexium-docs' ); ?>
							<?php endif; ?>
						</td>
						<td class="fx-docs-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'fx_docs_handled' ); ?>
								<input type="hidden" name="action" value="fx_docs_handled">
								<input type="hidden" name="key" value="<?php echo esc_attr( $row['kb_id'] . '|' . $row['query'] ); ?>">
								<input type="hidden" name="undo" value="<?php echo '' !== $row['handled'] ? '1' : '0'; ?>">
								<button type="submit" class="button button-small"><?php echo '' !== $row['handled'] ? esc_html__( 'Back to the list', 'flexium-docs' ) : esc_html__( 'Handled', 'flexium-docs' ); ?><span class="screen-reader-text">: <?php echo esc_html( $row['query'] ); ?></span></button>
							</form>
							<a class="button button-small" href="<?php echo esc_url( self::url( 'synonyms', array( 'add' => $row['query'] ) ) . '#fx-syn-new' ); ?>"><?php esc_html_e( 'Add as synonym', 'flexium-docs' ); ?></a>
							<a class="button button-small" href="<?php echo esc_url( $new ); ?>"><?php esc_html_e( 'New doc', 'flexium-docs' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Marks a query as handled, or puts it back.
	 */
	public function action_handled(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_handled' );
		$key     = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$undo    = ! empty( $_POST['undo'] );
		$handled = self::handled();
		if ( $undo ) {
			unset( $handled[ $key ] );
		} elseif ( '' !== $key ) {
			$handled[ $key ] = gmdate( 'Y-m-d' );
		}
		update_option( self::HANDLED_OPTION, array_slice( $handled, -2000, null, true ), false );
		wp_safe_redirect( self::url( 'missing', array( 'done' => $undo ? 'reopened' : 'handled' ) ) );
		exit;
	}

	/*
	 * ------------------------------------------------------------------
	 * Synonyms (D2)
	 * ------------------------------------------------------------------
	 */

	/**
	 * The "Synonyms" tab.
	 */
	private function render_synonyms(): void {
		$kbs    = $this->relations->knowledge_bases();
		$groups = Synonyms::groups();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only.
		$add     = isset( $_GET['add'] ) ? sanitize_text_field( wp_unslash( $_GET['add'] ) ) : '';
		$test    = isset( $_GET['test'] ) ? sanitize_text_field( wp_unslash( $_GET['test'] ) ) : '';
		$test_kb = isset( $_GET['test_kb'] ) ? absint( $_GET['test_kb'] ) : 0;
		// phpcs:enable
		$preview = get_transient( 'fx_docs_syn_import_' . get_current_user_id() );

		if ( is_array( $preview ) ) {
			$this->render_preview( $preview );
		}
		?>
		<p class="description"><?php esc_html_e( 'Words that should find each other in the docs search, e.g. "számla, bizonylat". A word with a suffix is found too ("számlát" finds "számla" and its synonyms). One-way: only the first word also finds the others (e.g. an abbreviation → the full name).', 'flexium-docs' ); ?></p>

		<section class="fxl-panel">
			<h2><?php esc_html_e( 'Test', 'flexium-docs' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="fx-docs-stats-filter">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( PostTypes::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="hidden" name="tab" value="synonyms">
				<label><?php esc_html_e( 'Search', 'flexium-docs' ); ?> <input type="search" name="test" value="<?php echo esc_attr( $test ); ?>"></label>
				<label><?php esc_html_e( 'Knowledge base', 'flexium-docs' ); ?>
					<select name="test_kb">
						<option value="0"><?php esc_html_e( 'All', 'flexium-docs' ); ?></option>
						<?php foreach ( $kbs as $term ) : ?>
							<option value="<?php echo (int) $term->term_id; ?>"<?php selected( $test_kb, $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<?php submit_button( __( 'Test', 'flexium-docs' ), 'secondary', '', false ); ?>
			</form>
			<?php
			if ( '' !== $test ) :
				$expansion = Synonyms::expand( Normalizer::normalize( $test ), $test_kb );
				$words     = array();
				foreach ( $expansion['terms'] as $word => $others ) {
					$words[] = $word . ' → ' . implode( ', ', $others );
				}
				$kb_term = $test_kb > 0 ? get_term( $test_kb, Taxonomies::KB ) : null;
				$found   = fx_docs_search( $test, $kb_term instanceof WP_Term ? $kb_term->slug : '', 5 );
				?>
				<p><strong><?php esc_html_e( 'Also searched:', 'flexium-docs' ); ?></strong> <?php echo esc_html( array() !== $words || array() !== $expansion['phrases'] ? implode( '; ', array_merge( $words, $expansion['phrases'] ) ) : __( 'nothing (no synonym matches)', 'flexium-docs' ) ); ?></p>
				<?php /* translators: %d: number of docs. */ ?>
				<p><strong><?php echo esc_html( sprintf( _n( '%d doc found', '%d docs found', (int) $found['total'], 'flexium-docs' ), (int) $found['total'] ) ); ?></strong></p>
				<ol>
					<?php foreach ( (array) $found['results'] as $item ) : ?>
						<li><a href="<?php echo esc_url( (string) $item['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $item['title'] ); ?></a></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fxl-panel fx-syn-form">
			<?php wp_nonce_field( 'fx_docs_syn_save' ); ?>
			<input type="hidden" name="action" value="fx_docs_syn_save">
			<h2>
				<?php
				/* translators: %d: number of groups. */
				echo esc_html( sprintf( __( 'Dictionary (%d groups)', 'flexium-docs' ), count( $groups ) ) );
				?>
			</h2>
			<table class="widefat striped fx-syn-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Words (separated by commas)', 'flexium-docs' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Knowledge base', 'flexium-docs' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Direction', 'flexium-docs' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Delete', 'flexium-docs' ); ?></th>
				</tr></thead>
				<tbody>
					<?php
					$rows = $groups;
					for ( $i = 0; $i < 3; $i++ ) {
						$rows[] = array(
							'id'     => '',
							'kb'     => 0,
							'oneway' => false,
							'terms'  => 0 === $i && '' !== $add ? array( $add ) : array(),
						);
					}
					foreach ( $rows as $i => $group ) :
						$first_new = count( $groups ) === $i;
						?>
						<tr<?php echo $first_new ? ' id="fx-syn-new"' : ''; ?>>
							<td>
								<input type="hidden" name="groups[<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr( (string) $group['id'] ); ?>">
								<label class="screen-reader-text" for="fx-syn-<?php echo (int) $i; ?>"><?php esc_html_e( 'Words (separated by commas)', 'flexium-docs' ); ?></label>
								<input type="text" class="large-text" id="fx-syn-<?php echo (int) $i; ?>" name="groups[<?php echo (int) $i; ?>][terms]" value="<?php echo esc_attr( implode( ', ', (array) $group['terms'] ) ); ?>"<?php echo '' === $group['id'] ? ' placeholder="' . esc_attr__( 'e.g. számla, bizonylat, invoice', 'flexium-docs' ) . '"' : ''; ?><?php echo $first_new && '' !== $add ? ' autofocus' : ''; ?>>
							</td>
							<td>
								<select name="groups[<?php echo (int) $i; ?>][kb]" aria-label="<?php esc_attr_e( 'Knowledge base', 'flexium-docs' ); ?>">
									<option value="0"><?php esc_html_e( 'All', 'flexium-docs' ); ?></option>
									<?php foreach ( $kbs as $term ) : ?>
										<option value="<?php echo (int) $term->term_id; ?>"<?php selected( (int) $group['kb'], $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<select name="groups[<?php echo (int) $i; ?>][oneway]" aria-label="<?php esc_attr_e( 'Direction', 'flexium-docs' ); ?>">
									<option value="0"<?php selected( ! $group['oneway'] ); ?>><?php esc_html_e( 'Two-way', 'flexium-docs' ); ?></option>
									<option value="1"<?php selected( (bool) $group['oneway'] ); ?>><?php esc_html_e( 'One-way (first word → the others)', 'flexium-docs' ); ?></option>
								</select>
							</td>
							<td>
								<?php if ( '' !== $group['id'] ) : ?>
									<label><input type="checkbox" name="groups[<?php echo (int) $i; ?>][delete]" value="1"> <span class="screen-reader-text"><?php esc_html_e( 'Delete', 'flexium-docs' ); ?></span></label>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Three empty rows for new groups; save and more appear.', 'flexium-docs' ); ?></p>
			<?php submit_button( __( 'Save synonyms', 'flexium-docs' ) ); ?>
		</form>

		<section class="fxl-panel">
			<h2><?php esc_html_e( 'Export and import', 'flexium-docs' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Extend the dictionary with an AI assistant: download the AI package (task, categories, doc titles, searches without results and the dictionary), give it to the assistant, then import its answer here. Every change is shown before it is applied. The CSV opens in Excel too.', 'flexium-docs' ); ?></p>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fx_docs_syn_export&format=ai' ), 'fx_docs_syn_export' ) ); ?>"><?php esc_html_e( 'Download AI package (.txt)', 'flexium-docs' ); ?></a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fx_docs_syn_export&format=csv' ), 'fx_docs_syn_export' ) ); ?>"><?php esc_html_e( 'Download dictionary (.csv)', 'flexium-docs' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<?php wp_nonce_field( 'fx_docs_syn_import' ); ?>
				<input type="hidden" name="action" value="fx_docs_syn_import">
				<p><label for="fx-syn-file"><?php esc_html_e( 'File (.csv or .txt)', 'flexium-docs' ); ?></label><br><input type="file" id="fx-syn-file" name="file" accept=".csv,.txt,.md"></p>
				<p><label for="fx-syn-text"><?php esc_html_e( 'Or paste the answer of the AI assistant', 'flexium-docs' ); ?></label><br><textarea id="fx-syn-text" name="text" rows="6" class="large-text code"></textarea></p>
				<p><label><input type="checkbox" name="replace" value="1"> <?php esc_html_e( 'Also delete the groups that are missing from the file', 'flexium-docs' ); ?></label></p>
				<?php submit_button( __( 'Check the import', 'flexium-docs' ), 'secondary' ); ?>
			</form>
		</section>

		<?php $history = Synonyms::history(); ?>
		<?php if ( array() !== $history ) : ?>
			<section class="fxl-panel">
				<h2><?php esc_html_e( 'Earlier versions', 'flexium-docs' ); ?></h2>
				<ul>
					<?php foreach ( $history as $index => $version ) : ?>
						<?php $user = get_userdata( (int) $version['user'] ); ?>
						<li>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fx-docs-inline">
								<?php wp_nonce_field( 'fx_docs_syn_restore' ); ?>
								<input type="hidden" name="action" value="fx_docs_syn_restore">
								<input type="hidden" name="index" value="<?php echo (int) $index; ?>">
								<?php
								/* translators: 1: date, 2: user, 3: number of groups. */
								echo esc_html( sprintf( __( 'Before the change of %1$s by %2$s: %3$d groups', 'flexium-docs' ), wp_date( (string) get_option( 'date_format' ) . ' H:i', (int) $version['time'] ), $user ? $user->display_name : '–', count( (array) $version['groups'] ) ) );
								?>
								<button type="submit" class="button button-small"><?php esc_html_e( 'Restore', 'flexium-docs' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>
		<?php
	}

	/**
	 * Preview of an import with a checkbox per change.
	 *
	 * @param array<string, mixed> $preview Stored diff and parse errors.
	 */
	private function render_preview( array $preview ): void {
		$diff   = (array) $preview['diff'];
		$errors = (array) $preview['errors'];
		$label  = static fn( array $group ): string => implode( ', ', (array) $group['terms'] ) . ' (' . ( $group['oneway'] ? '→' : '=' ) . ', ' . Synonyms::kb_slug( (int) $group['kb'] ) . ')';
		$total  = count( $diff['add'] ) + count( $diff['change'] ) + count( $diff['remove'] );
		?>
		<section class="fxl-panel fx-syn-preview" aria-labelledby="fx-syn-preview-h">
			<h2 id="fx-syn-preview-h"><?php esc_html_e( 'Import preview', 'flexium-docs' ); ?></h2>
			<?php
			/* translators: 1: new, 2: changed, 3: deleted, 4: unchanged groups. */
			echo '<p>' . esc_html( sprintf( __( 'New: %1$d, changed: %2$d, deleted: %3$d, unchanged: %4$d.', 'flexium-docs' ), count( $diff['add'] ), count( $diff['change'] ), count( $diff['remove'] ), (int) $diff['same'] ) ) . '</p>';
			?>
			<?php foreach ( $errors as $error ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( (string) $error ); ?></p></div>
			<?php endforeach; ?>
			<?php if ( array() !== $diff['collisions'] ) : ?>
				<?php /* translators: %s: words. */ ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( sprintf( __( 'These words would be in more than one group (both groups apply): %s', 'flexium-docs' ), implode( ', ', $diff['collisions'] ) ) ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'fx_docs_syn_apply' ); ?>
				<input type="hidden" name="action" value="fx_docs_syn_apply">
				<?php if ( $total > 0 ) : ?>
					<ul class="fx-syn-changes">
						<?php foreach ( $diff['add'] as $i => $group ) : ?>
							<li><label><input type="checkbox" name="chosen[]" value="add:<?php echo (int) $i; ?>" checked> <span class="fx-docs-badge fx-docs-badge--add"><?php esc_html_e( 'New', 'flexium-docs' ); ?></span> <?php echo esc_html( $label( $group ) ); ?></label></li>
						<?php endforeach; ?>
						<?php foreach ( $diff['change'] as $i => $pair ) : ?>
							<li><label><input type="checkbox" name="chosen[]" value="change:<?php echo (int) $i; ?>" checked> <span class="fx-docs-badge"><?php esc_html_e( 'Changed', 'flexium-docs' ); ?></span> <del><?php echo esc_html( $label( $pair['old'] ) ); ?></del> → <?php echo esc_html( $label( $pair['new'] ) ); ?></label></li>
						<?php endforeach; ?>
						<?php foreach ( $diff['remove'] as $i => $group ) : ?>
							<li><label><input type="checkbox" name="chosen[]" value="remove:<?php echo (int) $i; ?>" checked> <span class="fx-docs-badge fx-docs-badge--remove"><?php esc_html_e( 'Deleted', 'flexium-docs' ); ?></span> <?php echo esc_html( $label( $group ) ); ?></label></li>
						<?php endforeach; ?>
					</ul>
					<?php submit_button( __( 'Apply the selected changes', 'flexium-docs' ), 'primary', 'apply', false ); ?>
				<?php else : ?>
					<p><?php esc_html_e( 'The file brings no change.', 'flexium-docs' ); ?></p>
				<?php endif; ?>
				<?php submit_button( __( 'Cancel', 'flexium-docs' ), 'secondary', 'cancel', false ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * Saves the edited groups.
	 */
	public function action_syn_save(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_syn_save' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Synonyms::clean().
		$rows   = isset( $_POST['groups'] ) && is_array( $_POST['groups'] ) ? wp_unslash( $_POST['groups'] ) : array();
		$groups = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['delete'] ) ) {
				continue;
			}
			$groups[] = array(
				'id'     => (string) ( $row['id'] ?? '' ),
				'kb'     => absint( $row['kb'] ?? 0 ),
				'oneway' => ! empty( $row['oneway'] ),
				'terms'  => (string) ( $row['terms'] ?? '' ),
			);
		}
		$count = Synonyms::save( $groups );
		wp_safe_redirect(
			self::url(
				'synonyms',
				array(
					'done' => 'saved',
					'n'    => $count,
				)
			)
		);
		exit;
	}

	/**
	 * Downloads the dictionary (CSV) or the AI package (TXT).
	 */
	public function action_syn_export(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_syn_export' );
		$format = isset( $_GET['format'] ) && 'ai' === $_GET['format'] ? 'ai' : 'csv';
		$date   = gmdate( 'Y-m-d' );
		if ( 'ai' === $format ) {
			$body = Synonyms::ai_package( $this->ai_context() );
			$name = 'flexium-docs-szinonimak-ai-' . $date . '.txt';
			$type = 'text/plain';
		} else {
			$body = Synonyms::to_csv();
			$name = 'flexium-docs-szinonimak-' . $date . '.csv';
			$type = 'text/csv';
		}
		nocache_headers();
		header( 'Content-Type: ' . $type . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- file download.
		exit;
	}

	/**
	 * Context of the AI package: KBs, categories, doc titles, searches without results.
	 *
	 * @return array<string, mixed>
	 */
	private function ai_context(): array {
		$kbs = array();
		foreach ( $this->relations->knowledge_bases() as $term ) {
			$kbs[ $term->slug ] = $term->name;
		}
		$categories = get_terms(
			array(
				'taxonomy'   => Taxonomies::CATEGORY,
				'hide_empty' => false,
				'fields'     => 'names',
			)
		);
		$docs       = get_posts(
			array(
				'post_type'      => PostTypes::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 2000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- titles only, admin download.
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$missing    = array_slice( self::missing_rows( 90, 0, true ), 0, 150 );

		return array(
			'kbs'        => $kbs,
			'categories' => is_array( $categories ) ? array_values( array_unique( $categories ) ) : array(),
			'docs'       => array_map( static fn( int $id ): string => wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ), array_map( 'intval', $docs ) ),
			'missing'    => $missing,
		);
	}

	/**
	 * Reads an upload or pasted text and stores the preview.
	 */
	public function action_syn_import(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_syn_import' );
		$text = isset( $_POST['text'] ) ? (string) wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed and sanitized by Synonyms::parse().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- tmp file path of an upload.
		$file = isset( $_FILES['file']['tmp_name'] ) && is_uploaded_file( (string) $_FILES['file']['tmp_name'] ) ? (string) $_FILES['file']['tmp_name'] : '';
		if ( '' !== $file && filesize( $file ) <= MB_IN_BYTES ) {
			$text = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload.
		}
		if ( '' === trim( $text ) ) {
			wp_safe_redirect( self::url( 'synonyms', array( 'done' => 'empty' ) ) );
			exit;
		}
		$parsed = Synonyms::parse( $text );
		set_transient(
			'fx_docs_syn_import_' . get_current_user_id(),
			array(
				'diff'   => Synonyms::diff( $parsed['groups'], ! empty( $_POST['replace'] ) ),
				'errors' => $parsed['errors'],
			),
			HOUR_IN_SECONDS
		);
		wp_safe_redirect( self::url( 'synonyms' ) . '#fx-syn-preview-h' );
		exit;
	}

	/**
	 * Applies the chosen changes of the preview (or cancels it).
	 */
	public function action_syn_apply(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_syn_apply' );
		$key     = 'fx_docs_syn_import_' . get_current_user_id();
		$preview = get_transient( $key );
		delete_transient( $key );
		if ( isset( $_POST['cancel'] ) || ! is_array( $preview ) ) {
			wp_safe_redirect( self::url( 'synonyms' ) );
			exit;
		}
		$chosen = isset( $_POST['chosen'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['chosen'] ) ) : array();
		$count  = Synonyms::apply( (array) $preview['diff'], $chosen );
		wp_safe_redirect(
			self::url(
				'synonyms',
				array(
					'done' => 'imported',
					'n'    => $count,
				)
			)
		);
		exit;
	}

	/**
	 * Restores an earlier version.
	 */
	public function action_syn_restore(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_syn_restore' );
		Synonyms::restore( isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0 );
		wp_safe_redirect( self::url( 'synonyms', array( 'done' => 'restored' ) ) );
		exit;
	}
}
