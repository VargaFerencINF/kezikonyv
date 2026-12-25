<?php
/**
 * Own PDF export of a doc (D5).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Pdf;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property names.

/**
 * `{doc URL}?fx_docs_pdf=1` downloads a designed A4 PDF of the doc, built
 * with the bundled mPDF (lib/vendor, fonts in assets/fonts/pdf):
 *
 * - every page: logo (setting `pdf_logo_id`, else the theme logo, else the
 *   site name) and the knowledge base in the header, the doc address and
 *   the page number in the footer;
 * - first page: category path, title, updated date, reading time and the
 *   list of sections (also as PDF bookmarks);
 * - content: the doc's own text with print typography; "Name: text" lists
 *   as field tables; images from the uploads folder at full quality;
 *   YouTube / Vimeo videos as a card with the thumbnail, the title, the
 *   link and a QR code; a closing box with the online address and its QR.
 *
 * Published docs are cached under uploads/fx-docs-pdf/{id}-{hash}.pdf (the
 * hash covers the modification date, the plugin version and the logo) and
 * removed when the doc changes. Unpublished docs (editors) are built on
 * the fly and not stored.
 */
final class Exporter implements Service {

	public const QUERY_VAR = 'fx_docs_pdf';

	public const DIR = 'fx-docs-pdf';

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 1 );
		add_action( 'save_post_' . PostTypes::POST_TYPE, array( $this, 'purge' ) );
		add_action( 'before_delete_post', array( $this, 'purge' ) );
	}

	/**
	 * Whether the PDF library can run here.
	 */
	public static function available(): bool {
		return class_exists( '\\Mpdf\\Mpdf' ) || is_readable( FX_DOCS_DIR . 'lib/vendor/autoload.php' );
	}

	/**
	 * Download URL of a doc's PDF.
	 *
	 * @param WP_Post $doc Doc.
	 */
	public static function url( WP_Post $doc ): string {
		return add_query_arg( self::QUERY_VAR, '1', (string) get_permalink( $doc ) );
	}

	/**
	 * Serves the PDF on `?fx_docs_pdf=1` of a doc page.
	 */
	public function maybe_serve(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public download link.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) || ! is_singular( PostTypes::POST_TYPE ) ) {
			return;
		}
		$doc = get_queried_object();
		if ( ! $doc instanceof WP_Post || ! fx_docs_view()->component( 'pdf', fx_docs_view()->current_kb() ) || ! self::available() ) {
			return;
		}
		if ( 'publish' !== $doc->post_status && ! current_user_can( 'read_post', $doc->ID ) ) {
			return;
		}
		if ( '' !== $doc->post_password && post_password_required( $doc ) ) {
			return;
		}

		$file = $this->file( $doc );
		if ( null === $file ) {
			wp_die( esc_html__( 'The PDF could not be created. Please use the print button instead.', 'flexium-docs' ), '', array( 'response' => 500 ) );
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $doc->post_name ?: 'dokumentum' ) . '.pdf"' ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- file name fallback.
		$size = filesize( $file );
		if ( false !== $size ) {
			header( 'Content-Length: ' . (string) $size );
		}
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- stream the generated file.
		if ( 'publish' !== $doc->post_status ) {
			wp_delete_file( $file );
		}
		exit;
	}

	/**
	 * The PDF file of a doc (built when missing); null on failure.
	 *
	 * @param WP_Post $doc Doc.
	 */
	public function file( WP_Post $doc ): ?string {
		$dir = self::dir();
		if ( '' === $dir ) {
			return null;
		}
		$logo = $this->logo();
		$hash = substr( md5( $doc->post_modified_gmt . '|' . FX_DOCS_VERSION . '|' . $logo['key'] . '|' . get_locale() . '|' . (string) get_permalink( $doc ) ), 0, 12 );
		$file = $dir . $doc->ID . '-' . ( 'publish' === $doc->post_status ? $hash : 'preview-' . wp_generate_password( 8, false ) ) . '.pdf';
		if ( 'publish' === $doc->post_status && is_readable( $file ) ) {
			return $file;
		}

		// Building costs the weak server a lot: visitors who are not logged in
		// may start a few builds per 10 minutes (cached PDFs are not counted).
		if ( ! is_user_logged_in() && null !== \Flexium\Docs\Support\Visitor::rate_limited( 'pdf', 10 ) ) {
			return null;
		}

		$this->purge( $doc->ID );
		// Built under a temporary name and moved into place: a second request
		// for the same doc never streams a half-written file.
		$tmp = $file . '.part-' . wp_generate_password( 6, false );
		wp_raise_memory_limit( 'image' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled on the host.
		}
		try {
			$this->build( $doc, $tmp );
			if ( ! is_readable( $tmp ) || ! rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- own folder, atomic move.
				do_action( 'fx_docs_pdf_failed', new \RuntimeException( 'The PDF file could not be stored.' ), $doc );
				if ( is_file( $tmp ) ) {
					wp_delete_file( $tmp );
				}
				return null;
			}
		} catch ( \Throwable $e ) {
			if ( is_file( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			/**
			 * Fires when a PDF could not be built.
			 *
			 * @param \Throwable $e   Error.
			 * @param WP_Post    $doc Doc.
			 */
			do_action( 'fx_docs_pdf_failed', $e, $doc );
			return null;
		}

		return is_readable( $file ) ? $file : null;
	}

	/**
	 * Removes the stored PDFs of a doc.
	 *
	 * @param int $post_id Doc id.
	 */
	public function purge( $post_id ): void {
		$dir = self::dir( false );
		if ( '' === $dir ) {
			return;
		}
		foreach ( (array) glob( $dir . (int) $post_id . '-*.pdf' ) as $file ) {
			wp_delete_file( (string) $file );
		}
	}

	/**
	 * Storage folder (created with an index file); '' when not writable.
	 *
	 * @param bool $create Create it when missing.
	 */
	public static function dir( bool $create = true ): string {
		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( (string) $uploads['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) ) {
			if ( ! $create || ! wp_mkdir_p( $dir . 'tmp' ) ) {
				return '';
			}
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own folder.
		}

		return wp_is_writable( $dir ) ? $dir : '';
	}

	/**
	 * Logo of the header: local file or URL, plus a cache key.
	 *
	 * @return array{src: string, key: string}
	 */
	private function logo(): array {
		$id = (int) $this->settings->get( 'pdf_logo_id', 0 );
		if ( $id <= 0 ) {
			$id = (int) get_theme_mod( 'custom_logo' );
		}
		$src = '';
		if ( $id > 0 ) {
			$file = (string) get_attached_file( $id );
			$src  = '' !== $file && is_readable( $file ) ? $file : (string) wp_get_attachment_url( $id );
		}

		/**
		 * Filters the logo of the PDF header (local path or URL; '' = site name).
		 *
		 * @param string $src Logo.
		 */
		$src = (string) apply_filters( 'fx_docs_pdf_logo', $src );

		return array(
			'src' => $src,
			'key' => md5( $src ),
		);
	}

	/**
	 * Builds the PDF file.
	 *
	 * @param WP_Post $doc  Doc.
	 * @param string  $file Target file.
	 * @throws \RuntimeException When mPDF is missing.
	 */
	private function build( WP_Post $doc, string $file ): void {
		if ( ! class_exists( '\\Mpdf\\Mpdf' ) ) {
			require_once FX_DOCS_DIR . 'lib/vendor/autoload.php';
		}
		if ( ! class_exists( '\\Mpdf\\Mpdf' ) ) {
			throw new \RuntimeException( 'mPDF is not available.' );
		}

		$fonts = FX_DOCS_DIR . 'assets/fonts/pdf';
		$mpdf  = new \Mpdf\Mpdf(
			array(
				'mode'                => 'utf-8',
				'format'              => 'A4',
				'margin_left'         => 18,
				'margin_right'        => 18,
				'margin_top'          => 30,
				'margin_bottom'       => 22,
				'margin_header'       => 10,
				'margin_footer'       => 9,
				'tempDir'             => self::dir() . 'tmp',
				'fontDir'             => array( $fonts ),
				'fontdata'            => array(
					'inter'          => array(
						'R'  => 'Inter-Regular.ttf',
						'B'  => 'Inter-Bold.ttf',
						'I'  => 'Inter-Italic.ttf',
						'BI' => 'Inter-BoldItalic.ttf',
					),
					'intersemi'      => array(
						'R' => 'Inter-SemiBold.ttf',
					),
					'dejavusans'     => array(
						'R'  => 'DejaVuSans.ttf',
						'B'  => 'DejaVuSans-Bold.ttf',
						'I'  => 'DejaVuSans-Oblique.ttf',
						'BI' => 'DejaVuSans-BoldOblique.ttf',
					),
					'dejavusansmono' => array(
						'R' => 'DejaVuSansMono.ttf',
						'B' => 'DejaVuSansMono-Bold.ttf',
					),
				),
				'default_font'        => 'inter',
				'useSubstitutions'    => true,
				'backupSubsFont'      => array( 'dejavusans' ),
				'backupSIPFont'       => '',
				'showImageErrors'     => false,
				'curlTimeout'         => 8,
				'curlUserAgent'       => 'Flexium-Docs/' . FX_DOCS_VERSION,
				'autoLangToFont'      => false,
				'autoScriptToLang'    => false,
				'setAutoTopMargin'    => false,
				'defaultPageNumStyle' => '1',
			)
		);

		$relations = \fx_docs()->relations();
		$kb        = null !== $relations ? $relations->doc_url_kb( $doc ) : null;
		$title     = wp_specialchars_decode( get_the_title( $doc ), ENT_QUOTES );
		$url       = (string) get_permalink( $doc );
		$logo      = $this->logo();
		$brand     = '' !== $logo['src']
			? '<img src="' . esc_attr( $logo['src'] ) . '" style="height:9mm;width:auto">'
			: '<span class="brand">' . esc_html( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</span>';
		$kb_name   = null !== $kb ? $kb->name : '';
		$content   = $this->content( $doc );
		$sections  = $content['sections'];

		$mpdf->SetTitle( $title );
		$mpdf->SetAuthor( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		$mpdf->SetCreator( 'Flexium Docs ' . FX_DOCS_VERSION );
		$mpdf->SetHTMLHeader( '<table class="hd"><tr><td class="hd-l">' . $brand . '</td><td class="hd-r">' . esc_html( mb_strtoupper( $kb_name, 'UTF-8' ) ) . '</td></tr></table>' );
		$mpdf->SetHTMLFooter( '<table class="ft"><tr><td class="ft-l">' . esc_html( $url ) . '</td><td class="ft-r">{PAGENO} / {nbpg}</td></tr></table>' );

		$mpdf->WriteHTML( self::css(), \Mpdf\HTMLParserMode::HEADER_CSS );

		// Title block: KB › category chain, title, date, reading time.
		$path     = null !== $kb ? array( $kb->name ) : array();
		$category = null !== $relations ? $relations->doc_url_category( $doc ) : null;
		foreach ( null !== $category ? $relations->category_chain( $category ) : array() as $term ) {
			$path[] = $term->name;
		}
		$components = \fx_docs()->service( 'single' );
		$minutes    = $components instanceof \Flexium\Docs\Front\SingleComponents ? $components->reading_time( $doc, $kb ) : 1;
		/* translators: %s: date. */
		$meta = array( sprintf( __( 'Updated on %s', 'flexium-docs' ), get_the_modified_date( '', $doc ) ) );
		/* translators: %s: minutes. */
		$meta[] = sprintf( _n( '%s min read', '%s min read', $minutes, 'flexium-docs' ), number_format_i18n( $minutes ) );

		$head  = '<div class="title-block">';
		$head .= array() !== $path ? '<div class="path">' . esc_html( implode( '  ›  ', $path ) ) . '</div>' : '';
		$head .= '<h1>' . esc_html( $title ) . '</h1>';
		$head .= '<div class="meta">' . esc_html( implode( '   ·   ', $meta ) ) . '</div>';
		$head .= '</div>';
		if ( count( $sections ) >= 3 ) {
			$head .= '<div class="sections"><div class="sections-t">' . esc_html__( 'Contents', 'flexium-docs' ) . '</div><ol>';
			foreach ( $sections as $section ) {
				$head .= '<li>' . esc_html( $section ) . '</li>';
			}
			$head .= '</ol></div>';
		}
		$mpdf->WriteHTML( $head, \Mpdf\HTMLParserMode::HTML_BODY );
		$mpdf->WriteHTML( '<div class="body">' . $content['html'] . '</div>', \Mpdf\HTMLParserMode::HTML_BODY );

		// Closing box: online version with QR.
		$end  = '<table class="online"><tr><td class="online-t"><div class="online-h">' . esc_html__( 'Online version', 'flexium-docs' ) . '</div>';
		$end .= '<div>' . esc_html__( 'The latest version of this doc, with videos and search:', 'flexium-docs' ) . '</div>';
		$end .= '<div class="online-u"><a href="' . esc_attr( $url ) . '" style="color:#4b1d68">' . esc_html( $url ) . '</a></div>';
		/* translators: %s: date. */
		$end .= '<div class="online-d">' . esc_html( sprintf( __( 'Exported on %s', 'flexium-docs' ), wp_date( (string) get_option( 'date_format' ) ) ) ) . '</div></td>';
		$end .= '<td class="online-q"><barcode code="' . esc_attr( $url ) . '" type="QR" size="0.7" error="M" disableborder="1" /></td></tr></table>';
		$mpdf->WriteHTML( $end, \Mpdf\HTMLParserMode::HTML_BODY );

		/**
		 * Fires before the PDF of a doc is written (add pages, change metadata).
		 *
		 * @param \Mpdf\Mpdf $mpdf mPDF instance.
		 * @param WP_Post    $doc  Doc.
		 */
		do_action( 'fx_docs_pdf_before_output', $mpdf, $doc );

		$mpdf->Output( $file, \Mpdf\Output\Destination::FILE );
	}

	/**
	 * The doc content prepared for mPDF, and its section titles.
	 *
	 * @param WP_Post $doc Doc.
	 * @return array{html: string, sections: string[]}
	 */
	public function content( WP_Post $doc ): array {
		$previous        = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $doc; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- content filters read the current post.
		setup_postdata( $doc );
		$html = (string) apply_filters( 'the_content', $doc->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		wp_reset_postdata();
		$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restore.

		$dom = new DOMDocument( '1.0', 'UTF-8' );
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><html><body><div id="fx-pdf-root">' . $html . '</div></body></html>', LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		$xpath = new DOMXPath( $dom );
		$root  = $dom->getElementById( 'fx-pdf-root' );
		if ( ! $root instanceof DOMElement ) {
			return array(
				'html'     => $html,
				'sections' => array(),
			);
		}

		// Interactive leftovers; inline CSS that loads something (url(), @import).
		foreach ( iterator_to_array( $xpath->query( './/script|.//style|.//noscript|.//button|.//form|.//input|.//select|.//textarea', $root ) ) as $node ) {
			$node->parentNode?->removeChild( $node );
		}
		foreach ( iterator_to_array( $xpath->query( './/*[@style or @background]', $root ) ) as $node ) {
			if ( $node instanceof DOMElement ) {
				$node->removeAttribute( 'background' );
				if ( preg_match( '/url\s*\(|@import|expression\s*\(/i', (string) $node->getAttribute( 'style' ) ) ) {
					$node->removeAttribute( 'style' );
				}
			}
		}
		foreach ( iterator_to_array( $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " batterdocs-anchor ") or contains(concat(" ", normalize-space(@class), " "), " wp-block-spacer ")]', $root ) ) as $node ) {
			$node->parentNode?->removeChild( $node );
		}

		$this->videos( $dom, $xpath, $root );
		// After the video cards: anything else that would make the PDF engine
		// load an outside resource (frames, objects, media, external SVG,
		// stylesheet links) goes; only our own checked image files remain.
		// mPDF's own tags are dropped too: some of them load files themselves
		// (watermarkimage, page headers / footers with images).
		$mpdf_tags = array( 'watermarkimage', 'watermarktext', 'annotation', 'htmlpageheader', 'htmlpagefooter', 'sethtmlpageheader', 'sethtmlpagefooter', 'pageheader', 'pagefooter', 'setpageheader', 'setpagefooter', 'columns', 'columnbreak', 'tocpagebreak', 'tocentry', 'indexentry', 'indexinsert', 'dottab', 'meter', 'progress', 'textcircle', 'pagebreak', 'formfeed', 'newpage', 'bookmark' );
		foreach ( iterator_to_array( $xpath->query( './/' . implode( '|.//', $mpdf_tags ), $root ) ) as $node ) {
			$node->parentNode?->removeChild( $node );
		}
		foreach ( iterator_to_array( $xpath->query( './/iframe|.//frame|.//object|.//embed|.//link|.//meta|.//base|.//svg|.//video|.//audio|.//source|.//track', $root ) ) as $node ) {
			$node->parentNode?->removeChild( $node );
		}
		$this->images( $xpath, $root );
		self::fields( $dom, $xpath, $root );

		// Links: absolute, in-page anchors left as text.
		foreach ( iterator_to_array( $xpath->query( './/a[@href]', $root ) ) as $link ) {
			$href = (string) $link->getAttribute( 'href' );
			if ( str_starts_with( $href, '#' ) ) {
				$link->removeAttribute( 'href' );
			} elseif ( str_starts_with( $href, '/' ) && ! str_starts_with( $href, '//' ) ) {
				$link->setAttribute( 'href', home_url( $href ) );
			}
		}

		// Section titles and PDF bookmarks.
		$sections = array();
		foreach ( iterator_to_array( $xpath->query( './/h2|.//h3', $root ) ) as $heading ) {
			$text = trim( preg_replace( '/\s+/u', ' ', (string) $heading->textContent ) );
			if ( '' === $text ) {
				continue;
			}
			if ( 'h2' === strtolower( $heading->nodeName ) ) {
				$sections[] = $text;
			}
			$mark = $dom->createElement( 'bookmark' );
			$mark->setAttribute( 'content', $text );
			$mark->setAttribute( 'level', 'h2' === strtolower( $heading->nodeName ) ? '0' : '1' );
			$heading->insertBefore( $mark, $heading->firstChild );
		}

		$out = '';
		foreach ( $root->childNodes as $child ) {
			$out .= $dom->saveHTML( $child );
		}

		/**
		 * Filters the HTML of a doc for its PDF.
		 *
		 * @param string  $out Prepared HTML.
		 * @param WP_Post $doc Doc.
		 */
		return array(
			'html'     => (string) apply_filters( 'fx_docs_pdf_content', $out, $doc ),
			'sections' => $sections,
		);
	}

	/**
	 * YouTube / Vimeo embeds → card with thumbnail, title, link and QR code.
	 *
	 * @param DOMDocument $dom   Document.
	 * @param DOMXPath    $xpath XPath.
	 * @param DOMElement  $root  Content root.
	 */
	private function videos( DOMDocument $dom, DOMXPath $xpath, DOMElement $root ): void {
		$nodes = iterator_to_array( $xpath->query( './/figure[contains(@class,"wp-block-embed")]|.//iframe', $root ) );
		foreach ( $nodes as $node ) {
			if ( ! $node->parentNode ) {
				continue;
			}
			$iframe = 'iframe' === strtolower( $node->nodeName ) ? $node : ( $xpath->query( './/iframe', $node )->item( 0 ) );
			$src    = $iframe instanceof DOMElement ? (string) $iframe->getAttribute( 'src' ) : trim( (string) $node->textContent );
			$title  = $iframe instanceof DOMElement ? (string) $iframe->getAttribute( 'title' ) : '';
			$video  = self::video( $src );
			if ( null === $video ) {
				if ( 'iframe' === strtolower( $node->nodeName ) ) {
					$node->parentNode->removeChild( $node );
				}
				continue;
			}
			// An iframe inside a figure is handled with its figure.
			if ( 'iframe' === strtolower( $node->nodeName ) && $node->parentNode instanceof DOMElement && $xpath->query( 'ancestor::figure[contains(@class,"wp-block-embed")]', $node )->length > 0 ) {
				continue;
			}
			$caption = $xpath->query( './/figcaption', $node )->item( 0 );
			$label   = '' !== $title ? $title : ( null !== $caption ? trim( (string) $caption->textContent ) : __( 'Video', 'flexium-docs' ) );
			$thumb   = '' !== $video['thumb'] ? self::cache_remote( $video['thumb'] ) : '';

			$html  = '<table class="video"><tr>';
			$html .= '<td class="video-img">' . ( '' !== $thumb ? '<img src="' . esc_attr( $thumb ) . '" data-fx-local="1" style="width:52mm;margin:0;border:0">' : '<div class="video-ph">▶</div>' ) . '</td>';
			$html .= '<td class="video-t"><div class="video-k">▶ ' . esc_html( $video['service'] ) . '</div><div class="video-h">' . esc_html( $label ) . '</div>';
			$html .= '<div class="video-u"><a href="' . esc_attr( $video['url'] ) . '" style="color:#4b1d68">' . esc_html( $video['url'] ) . '</a></div>';
			$html .= '<div class="video-n">' . esc_html__( 'Scan the code or open the link to watch the video.', 'flexium-docs' ) . '</div></td>';
			$html .= '<td class="video-q"><barcode code="' . esc_attr( $video['url'] ) . '" type="QR" size="0.55" error="M" disableborder="1" /></td>';
			$html .= '</tr></table>';

			$node->parentNode->replaceChild( self::fragment( $dom, $html ), $node );
		}
	}

	/**
	 * Video data of an embed / watch URL (null when not a known video).
	 *
	 * @param string $src URL.
	 * @return array{service: string, url: string, thumb: string}|null
	 */
	public static function video( string $src ): ?array {
		if ( preg_match( '#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:embed/|watch\?(?:.*&)?v=|shorts/))([\w-]{11})#', $src, $m ) ) {
			return array(
				'service' => 'YouTube',
				'url'     => 'https://www.youtube.com/watch?v=' . $m[1],
				'thumb'   => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg',
			);
		}
		if ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#', $src, $m ) ) {
			return array(
				'service' => 'Vimeo',
				'url'     => 'https://vimeo.com/' . $m[1],
				'thumb'   => '',
			);
		}

		return null;
	}

	/**
	 * Images: local files instead of URLs, no responsive attributes.
	 *
	 * @param DOMXPath   $xpath XPath.
	 * @param DOMElement $root  Content root.
	 */
	private function images( DOMXPath $xpath, DOMElement $root ): void {
		$uploads = wp_get_upload_dir();
		foreach ( iterator_to_array( $xpath->query( './/img', $root ) ) as $img ) {
			// Video thumbnails: already local files.
			if ( $img->hasAttribute( 'data-fx-local' ) ) {
				$img->removeAttribute( 'data-fx-local' );
				continue;
			}
			foreach ( array( 'srcset', 'sizes', 'loading', 'decoding', 'width', 'height', 'style' ) as $attr ) {
				$img->removeAttribute( $attr );
			}
			$src  = (string) $img->getAttribute( 'src' );
			$file = \Flexium\Docs\Health\Checker::upload_file( $src, $uploads );
			if ( null !== $file && is_readable( $file ) && self::local_image( $file ) ) {
				$img->setAttribute( 'src', $file );
				continue;
			}
			if ( str_starts_with( $src, '/' ) && ! str_starts_with( $src, '//' ) ) {
				$src = home_url( $src );
			}

			/**
			 * Filters whether an image that is not in this site's uploads
			 * folder is downloaded into the PDF (false: it is left out).
			 *
			 * @param bool   $fetch Default true.
			 * @param string $src   Image URL.
			 */
			$local = null === $file && apply_filters( 'fx_docs_pdf_remote_images', true, $src ) ? self::cache_remote( $src ) : '';
			if ( '' === $local ) {
				$img->parentNode?->removeChild( $img );
				continue;
			}
			// A checked local copy: the PDF engine never fetches a URL itself.
			$img->setAttribute( 'src', $local );
		}
	}

	/**
	 * "Name: description" paragraphs (2+ in a row) and lists (half of the
	 * items or more) → field tables, like the doc page script does.
	 *
	 * @param DOMDocument $dom   Document.
	 * @param DOMXPath    $xpath XPath.
	 * @param DOMElement  $root  Content root.
	 */
	public static function fields( DOMDocument $dom, DOMXPath $xpath, DOMElement $root ): void {
		$label = static function ( DOMNode $el ): ?DOMElement {
			$n = $el->firstChild;
			while ( null !== $n && XML_TEXT_NODE === $n->nodeType && '' === trim( (string) $n->textContent ) ) {
				$n = $n->nextSibling;
			}
			if ( ! $n instanceof DOMElement || ! in_array( strtolower( $n->nodeName ), array( 'strong', 'b' ), true ) ) {
				return null;
			}
			if ( preg_match( '/:\s*$/u', (string) $n->textContent ) ) {
				return $n;
			}
			$next = $n->nextSibling;

			return null !== $next && XML_TEXT_NODE === $next->nodeType && preg_match( '/^\s*:/u', (string) $next->textContent ) ? $n : null;
		};
		$row   = static function ( DOMElement $el, DOMElement $strong ) use ( $dom ): DOMElement {
			$tr = $dom->createElement( 'tr' );
			$th = $dom->createElement( 'td' );
			$th->setAttribute( 'class', 'f-l' );
			$td = $dom->createElement( 'td' );
			$td->setAttribute( 'class', 'f-d' );
			$th->appendChild( $dom->createTextNode( rtrim( trim( (string) $strong->textContent ), ':' ) ) );
			$el->removeChild( $strong );
			$first = $el->firstChild;
			if ( null !== $first && XML_TEXT_NODE === $first->nodeType ) {
				$first->nodeValue = (string) preg_replace( '/^\s*:?\s*/u', '', (string) $first->nodeValue );
			}
			while ( null !== $el->firstChild ) {
				$td->appendChild( $el->firstChild );
			}
			$tr->appendChild( $th );
			$tr->appendChild( $td );

			return $tr;
		};
		$text  = static function ( DOMElement $el ) use ( $dom ): DOMElement {
			$tr = $dom->createElement( 'tr' );
			$td = $dom->createElement( 'td' );
			$td->setAttribute( 'colspan', '2' );
			$td->setAttribute( 'class', 'f-t' );
			while ( null !== $el->firstChild ) {
				$td->appendChild( $el->firstChild );
			}
			$tr->appendChild( $td );

			return $tr;
		};

		foreach ( iterator_to_array( $xpath->query( './/ul', $root ) ) as $ul ) {
			$items  = array();
			$labels = 0;
			foreach ( $ul->childNodes as $child ) {
				if ( $child instanceof DOMElement && 'li' === strtolower( $child->nodeName ) ) {
					$items[] = $child;
					$labels += null !== $label( $child ) ? 1 : 0;
				}
			}
			if ( 0 === $labels || $labels * 2 < count( $items ) ) {
				continue;
			}
			$table = $dom->createElement( 'table' );
			$table->setAttribute( 'class', 'fields' );
			foreach ( $items as $li ) {
				$strong = $label( $li );
				$table->appendChild( null !== $strong ? $row( $li, $strong ) : $text( $li ) );
			}
			$ul->parentNode?->replaceChild( $table, $ul );
		}

		$run   = array();
		$flush = static function () use ( &$run, $dom, $row, $label ): void {
			if ( count( $run ) > 1 ) {
				$table = $dom->createElement( 'table' );
				$table->setAttribute( 'class', 'fields' );
				$run[0]->parentNode->insertBefore( $table, $run[0] );
				foreach ( $run as $p ) {
					$table->appendChild( $row( $p, $label( $p ) ) );
					$p->parentNode->removeChild( $p );
				}
			}
			$run = array();
		};
		foreach ( iterator_to_array( $root->childNodes ) as $child ) {
			if ( $child instanceof DOMElement && 'p' === strtolower( $child->nodeName ) && null !== $label( $child ) ) {
				$run[] = $child;
			} elseif ( ! ( XML_TEXT_NODE === $child->nodeType && '' === trim( (string) $child->textContent ) ) ) {
				$flush();
			}
		}
		$flush();
	}

	/**
	 * Whether a file of the uploads folder may go into the PDF: a raster image,
	 * or an SVG that loads nothing from outside.
	 *
	 * @param string $file Path.
	 */
	private static function local_image( string $file ): bool {
		if ( 'svg' === strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
			$svg = (string) file_get_contents( $file, false, null, 0, 2 * MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.

			return str_contains( $svg, '<svg' ) && ! preg_match( '/(?:href|src)\s*=\s*["\']\s*(?!#|data:)|url\(\s*["\']?\s*(?!#|data:)|<!ENTITY|<\?xml-stylesheet/i', $svg );
		}

		return false !== @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not an image: false.
	}

	/**
	 * Local copy of a remote image (video thumbnails, images of other
	 * sites), '' on failure. Only http(s), through wp_safe_remote_get()
	 * (no local or private network addresses), at most 8 MB, and only real
	 * JPEG / PNG / GIF / WebP files are kept.
	 *
	 * @param string $url Image URL.
	 */
	private static function cache_remote( string $url ): string {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$dir    = self::dir();
		if ( '' === $dir || ! in_array( $scheme, array( 'http', 'https' ), true ) || ! wp_http_validate_url( $url ) ) {
			return '';
		}
		$base = $dir . 'tmp/' . md5( $url );
		foreach ( array( 'jpg', 'png', 'gif', 'webp' ) as $ext ) {
			if ( is_readable( $base . '.' . $ext ) && filesize( $base . '.' . $ext ) > 0 ) {
				return $base . '.' . $ext;
			}
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 6,
				'redirection'         => 2,
				'limit_response_size' => 8 * MB_IN_BYTES,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$body = (string) wp_remote_retrieve_body( $response );
		$info = '' !== $body ? @getimagesizefromstring( $body ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not an image: false.
		$exts = array(
			IMAGETYPE_JPEG => 'jpg',
			IMAGETYPE_PNG  => 'png',
			IMAGETYPE_GIF  => 'gif',
			IMAGETYPE_WEBP => 'webp',
		);
		if ( ! is_array( $info ) || ! isset( $exts[ $info[2] ] ) ) {
			return '';
		}
		$file = $base . '.' . $exts[ $info[2] ];
		file_put_contents( $file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own cache folder.

		return $file;
	}

	/**
	 * Nodes of an HTML snippet, imported into a document.
	 *
	 * @param DOMDocument $dom  Target document.
	 * @param string      $html Snippet.
	 */
	private static function fragment( DOMDocument $dom, string $html ): \DOMDocumentFragment {
		$tmp = new DOMDocument( '1.0', 'UTF-8' );
		libxml_use_internal_errors( true );
		$tmp->loadHTML( '<?xml encoding="utf-8"?><html><body><div id="fx-pdf-snippet">' . $html . '</div></body></html>', LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		$fragment = $dom->createDocumentFragment();
		$wrapper  = $tmp->getElementById( 'fx-pdf-snippet' );
		if ( $wrapper instanceof DOMElement ) {
			foreach ( iterator_to_array( $wrapper->childNodes ) as $child ) {
				$fragment->appendChild( $dom->importNode( $child, true ) );
			}
		}

		return $fragment;
	}

	/**
	 * Stylesheet of the PDF (mPDF CSS subset).
	 */
	public static function css(): string {
		$brand = '#6b2d90';
		$dark  = '#4b1d68';
		$ink   = '#1d1726';
		$sub   = '#6f677c';
		$line  = '#e4dcec';
		$tint  = '#f7f2fa';

		$css = "
		body{font-family:inter;font-size:10.2pt;line-height:1.55;color:{$ink}}
		.hd{width:100%;border-bottom:0.5mm solid {$brand};padding-bottom:2.5mm}
		.hd td{vertical-align:middle}
		.hd-r{text-align:right;font-family:intersemi;font-size:8pt;letter-spacing:1pt;color:{$brand}}
		.brand{font-size:13pt;font-weight:bold;color:{$dark}}
		.ft{width:100%;border-top:0.2mm solid {$line};padding-top:2mm;font-size:7.5pt;color:{$sub}}
		.ft-r{text-align:right;white-space:nowrap}
		.title-block{margin:0 0 6mm;padding:6mm 7mm;background-color:{$tint};border-left:1.6mm solid {$brand}}
		.path{font-family:intersemi;font-size:8.5pt;color:{$brand};margin-bottom:2mm}
		h1{font-size:22pt;line-height:1.15;font-weight:bold;color:#140a22;margin:0 0 2.5mm}
		.meta{font-size:8.8pt;color:{$sub}}
		.sections{margin:0 0 7mm;padding:4mm 6mm;border:0.3mm solid {$line}}
		.sections-t{font-family:intersemi;font-size:8.5pt;letter-spacing:0.8pt;text-transform:uppercase;color:{$sub};margin-bottom:1.5mm}
		.sections ol{margin:0;padding-left:5mm}
		.sections li{font-size:9.5pt;margin:0 0 0.8mm}
		.body h2{font-size:15pt;color:{$dark};margin:7mm 0 2.5mm;padding-bottom:1.5mm;border-bottom:0.3mm solid {$line};page-break-after:avoid}
		.body h3{font-size:12.5pt;color:{$dark};margin:5mm 0 2mm;page-break-after:avoid}
		.body h4,.body h5,.body h6{font-size:11pt;color:{$dark};margin:4mm 0 1.5mm}
		.body p{margin:0 0 3mm}
		.body ul,.body ol{margin:0 0 3mm;padding-left:6mm}
		.body li{margin:0 0 1.2mm}
		.body a{color:{$dark};text-decoration:underline}
		.body img{max-width:100%;margin:2mm 0 3mm;border:0.3mm solid {$line}}
		.body figure{margin:0 0 4mm}
		.body figcaption{font-size:8.5pt;color:{$sub};margin-top:1mm}
		.body table{border-collapse:collapse;width:100%;margin:2mm 0 4mm;font-size:9.4pt}
		.body th,.body td{border:0.25mm solid #ddd3e6;padding:1.8mm 2.4mm;vertical-align:top}
		.body th{background-color:#f4eef8;font-weight:bold;color:#2a1838}
		.body table.fields td{border:0;border-bottom:0.25mm solid #ece5f2;padding:2.2mm 3mm}
		.body table.fields{border:0.3mm solid #ddd3e6}
		.body table.fields td.f-l{width:32%;font-weight:bold;color:#2a1838;background-color:#fbf8fd}
		.body blockquote{margin:3mm 0;padding:2mm 4mm;border-left:1mm solid {$brand};background-color:{$tint}}
		.body pre,.body code{font-family:dejavusansmono;font-size:8.6pt;background-color:#f6f3f8}
		.body pre{padding:3mm;border:0.3mm solid {$line}}
		.body hr{color:{$line};height:0.3mm;margin:5mm 0}
		.video{width:100%;margin:3mm 0 5mm;border:0.3mm solid {$line};background-color:{$tint};page-break-inside:avoid}
		.video td{border:0;vertical-align:middle;padding:3mm}
		.video-img{width:55mm}
		.video-img img{width:55mm;margin:0;border:0}
		.video-ph{width:55mm;height:31mm;background-color:#2a1838;color:#fff;font-size:22pt;text-align:center;line-height:31mm}
		.video-k{font-family:intersemi;font-size:8pt;color:{$brand};letter-spacing:0.6pt}
		.video-h{font-weight:bold;font-size:10.5pt;margin:1mm 0 1.5mm}
		.video-u{font-size:8.5pt}
		.video-n{font-size:8pt;color:{$sub};margin-top:1.5mm}
		.video-q{width:24mm;text-align:right}
		.online{width:100%;margin-top:9mm;border-top:0.5mm solid {$brand};page-break-inside:avoid}
		.online td{vertical-align:middle;padding-top:4mm;font-family:inter;font-size:9pt;color:{$ink}}
		.online a{color:{$dark}}
		.video td{font-family:inter}
		.video a{color:{$dark}}
		.online-h{font-family:intersemi;font-size:9pt;letter-spacing:0.8pt;text-transform:uppercase;color:{$brand};margin-bottom:1mm}
		.online-u{font-size:9pt;margin:1mm 0}
		.online-d{font-size:8pt;color:{$sub}}
		.online-q{width:30mm;text-align:right}
		";

		/**
		 * Filters the stylesheet of the PDF export (mPDF CSS).
		 *
		 * @param string $css CSS.
		 */
		return (string) apply_filters( 'fx_docs_pdf_css', $css );
	}
}
