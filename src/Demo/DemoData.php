<?php
/**
 * Definition of the demo database (Phase 3b).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Demo;

defined( 'ABSPATH' ) || exit;

/**
 * A small, fixed data set: 2 knowledge bases, 10 categories (3 levels),
 * 11 docs (10 published + 1 draft) and 1 tag. Every doc is a test case for a
 * later phase; `expected_path` is its canonical URL in the KB / category /
 * doc structure (Routing\Urls). url_checks() adds the redirect and 404
 * cases; `wp fx-docs parity --demo` requests them over HTTP. The content is
 * placeholder text.
 */
final class DemoData {

	/**
	 * Files in assets/demo/ that become attachments.
	 *
	 * @return array<string, array{file: string, title: string, alt: string}>
	 */
	public static function attachments(): array {
		return array(
			'icon-panel'   => array(
				'file'  => 'icon-panel.svg',
				'title' => 'Demo ikon: panel',
				'alt'   => '',
			),
			'icon-reports' => array(
				'file'  => 'icon-reports.svg',
				'title' => 'Demo ikon: beszámolók',
				'alt'   => '',
			),
			'icon-finance' => array(
				'file'  => 'icon-finance.svg',
				'title' => 'Demo ikon: pénzügy',
				'alt'   => '',
			),
			'icon-modules' => array(
				'file'  => 'icon-modules.svg',
				'title' => 'Demo ikon: modulok',
				'alt'   => '',
			),
			'icon-grant'   => array(
				'file'  => 'icon-grant.svg',
				'title' => 'Demo ikon: pályázat',
				'alt'   => '',
			),
			'hero'         => array(
				'file'  => 'hero.svg',
				'title' => 'Demo fejléckép',
				'alt'   => '',
			),
			'diagram'      => array(
				'file'  => 'diagram.svg',
				'title' => 'Demo ábra: értékesítési folyamat',
				'alt'   => 'Az értékesítési folyamat lépései: ügyfél, ajánlat, megrendelés',
			),
		);
	}

	/**
	 * Knowledge bases (descriptions from the old site).
	 *
	 * @return array<string, array{name: string, description: string, order: int}>
	 */
	public static function knowledge_bases(): array {
		return array(
			'kezikonyv'  => array(
				'name'        => 'Kézikönyv',
				'description' => 'Ismerd meg a Flexium ERP kézikönyv tartalmát, és használj ki minden funkciót a rendszer hatékony kezeléséhez.',
				'order'       => 1,
			),
			'tudasbazis' => array(
				'name'        => 'Tudásbázis',
				'description' => 'Fedezd fel a Flexium ERP tudásbázis oldalát, ahol hasznos információkat találhatsz a rendszer jellemzőiről.',
				'order'       => 2,
			),
		);
	}

	/**
	 * Categories, parents before children.
	 *
	 * `kb` null = no own knowledge base: inherited from the parent category.
	 *
	 * @return array<string, array{name: string, parent: string, kb: ?string, order: int, icon: ?string, glyph?: string, description: string, expected_path: string, case: string}>
	 */
	public static function categories(): array {
		return array(
			'panel'               => array(
				'name'          => 'Panel általános működése',
				'parent'        => '',
				'kb'            => 'kezikonyv',
				'order'         => 10,
				'icon'          => 'icon-panel',
				'description'   => 'A panelek felépítése, működési módjai és nyomtatása.',
				'expected_path' => '/dokumentacio/kezikonyv/panel/',
				'case'          => 'top-level category with icon',
			),
			'oktato-videok-panel' => array(
				'name'          => 'Oktató videók',
				'parent'        => 'panel',
				'kb'            => 'kezikonyv',
				'order'         => 1,
				'icon'          => null,
				'description'   => '',
				'expected_path' => '/dokumentacio/kezikonyv/oktato-videok-panel/',
				'case'          => 'sub-category: own slug only',
			),
			'beszamolok'          => array(
				'name'          => 'Beszámolók',
				'parent'        => '',
				'kb'            => 'kezikonyv',
				'order'         => 20,
				'icon'          => 'icon-reports',
				'glyph'         => 'lucide:chart-pie',
				'description'   => 'Beszámolók készítése, szűrése és nyomtatása.',
				'expected_path' => '/dokumentacio/kezikonyv/beszamolok/',
				'case'          => 'top-level category',
			),
			'penzugy'             => array(
				'name'          => 'Pénzügy',
				'parent'        => '',
				'kb'            => 'kezikonyv',
				'order'         => 30,
				'icon'          => 'icon-finance',
				'description'   => '',
				'expected_path' => '/dokumentacio/kezikonyv/penzugy/',
				'case'          => 'parent without direct docs (count comes from children)',
			),
			'bank'                => array(
				'name'          => 'Bank',
				'parent'        => 'penzugy',
				'kb'            => null,
				'order'         => 1,
				'icon'          => null,
				'description'   => '',
				'expected_path' => '/dokumentacio/kezikonyv/bank/',
				'case'          => 'sub-category without own KB: inherits the KB of its parent',
			),
			'kod-definiciok-bank' => array(
				'name'          => 'Kód-definíciók',
				'parent'        => 'bank',
				'kb'            => null,
				'order'         => 1,
				'icon'          => null,
				'description'   => '',
				'expected_path' => '/dokumentacio/kezikonyv/kod-definiciok-bank/',
				'case'          => '3rd level, KB inherited over two parents',
			),
			'penztar'             => array(
				'name'          => 'Pénztár',
				'parent'        => 'penzugy',
				'kb'            => 'kezikonyv',
				'order'         => 2,
				'icon'          => null,
				'description'   => '',
				'expected_path' => '/dokumentacio/kezikonyv/penztar/',
				'case'          => 'category slug equal to a doc slug',
			),
			'penztar-kodok'       => array(
				'name'          => 'Pénztár kódok',
				'parent'        => 'penztar',
				'kb'            => 'kezikonyv',
				'order'         => 1,
				'icon'          => null,
				'description'   => '',
				'expected_path' => '/dokumentacio/kezikonyv/penztar-kodok/',
				'case'          => '3rd level, own KB',
			),
			'altalanos-modulok'   => array(
				'name'          => 'Általános modulok',
				'parent'        => '',
				'kb'            => 'tudasbazis',
				'order'         => 10,
				'icon'          => 'icon-modules',
				'glyph'         => 'lucide:blocks',
				'description'   => 'Az ERP általános moduljainak áttekintése.',
				'expected_path' => '/dokumentacio/tudasbazis/altalanos-modulok/',
				'case'          => 'second KB',
			),
			'aktualis-palyazatok' => array(
				'name'          => 'Aktuális pályázatok',
				'parent'        => '',
				'kb'            => 'tudasbazis',
				'order'         => 20,
				'icon'          => 'icon-grant',
				'description'   => '',
				'expected_path' => '/dokumentacio/tudasbazis/aktualis-palyazatok/',
				'case'          => 'second KB, ungrouped on the landing page',
			),
		);
	}

	/**
	 * Docs. `categories` order is irrelevant: the URL category follows the
	 * name rule (first by name, ties by term id).
	 *
	 * @return array<string, array{title: string, categories: string[], kb: ?string, status: string, content: string, old_slugs: string[], expected_path: string, case: string}>
	 */
	public static function docs(): array {
		return array(
			'nyomtatas'                    => array(
				'title'         => 'Nyomtatás',
				'categories'    => array( 'panel' ),
				'kb'            => 'kezikonyv',
				'status'        => 'publish',
				'content'       => 'short',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/panel/nyomtatas/',
				'case'          => 'short doc',
			),
			'panelek-szerkezete'           => array(
				'title'         => 'Panelek szerkezete',
				'categories'    => array( 'oktato-videok-panel' ),
				'kb'            => 'kezikonyv',
				'status'        => 'publish',
				'content'       => 'video',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/oktato-videok-panel/panelek-szerkezete/',
				'case'          => 'video embed; doc in a sub-category',
			),
			'beszamolok-nyomtatasa'        => array(
				'title'         => 'Beszámolók nyomtatása',
				'categories'    => array( 'panel', 'beszamolok' ),
				'kb'            => 'kezikonyv',
				'status'        => 'publish',
				'content'       => 'short',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/beszamolok/beszamolok-nyomtatasa/',
				'case'          => 'two categories: URL uses "Beszámolók" (first by name), listed in both',
			),
			'altalanos-szuresi-feltetelek' => array(
				'title'         => 'Általános szűrési feltételek',
				'categories'    => array( 'beszamolok' ),
				'kb'            => 'kezikonyv',
				'status'        => 'publish',
				'content'       => 'long',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/',
				'case'          => 'long doc with many h2-h4 headings (TOC, duplicate and accented headings)',
			),
			'bankszamlak'                  => array(
				'title'         => 'Bankszámlák',
				'categories'    => array( 'bank' ),
				'kb'            => 'kezikonyv',
				'status'        => 'publish',
				'content'       => 'short',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/bank/bankszamlak/',
				'case'          => 'category without own KB (inherited)',
			),
			'banki-kodok'                  => array(
				'title'         => 'Banki kódok',
				'categories'    => array( 'kod-definiciok-bank' ),
				'kb'            => 'kezikonyv',
				'status'        => 'publish',
				'content'       => 'table',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/kod-definiciok-bank/banki-kodok/',
				'case'          => 'deepest category (3rd level); table',
			),
			'penztar'                      => array(
				'title'         => 'Pénztár',
				'categories'    => array( 'penztar-kodok' ),
				'kb'            => 'kezikonyv',
				'status'        => 'publish',
				'content'       => 'short',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/penztar-kodok/penztar/',
				'case'          => 'doc slug equal to a category slug',
			),
			'tetelsorok'                   => array(
				'title'         => 'Tételsorok',
				'categories'    => array(),
				'kb'            => null,
				'status'        => 'publish',
				'content'       => 'short',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/kezikonyv/egyeb/tetelsorok/',
				'case'          => 'no KB and no category: default KB + egyeb segment',
			),
			'crm-altalanosan'              => array(
				'title'         => 'CRM (ügyfélkapcsolat-kezelés) a Flexiumban',
				'categories'    => array( 'altalanos-modulok' ),
				'kb'            => 'tudasbazis',
				'status'        => 'publish',
				'content'       => 'image',
				'old_slugs'     => array( 'crm' ),
				'expected_path' => '/dokumentacio/tudasbazis/altalanos-modulok/crm-altalanosan/',
				'case'          => 'second KB; image; renamed slug (old /crm/ must 301 here)',
			),
			'palyazati-lehetosegek'        => array(
				'title'         => 'Pályázati lehetőségek',
				'categories'    => array( 'aktualis-palyazatok' ),
				'kb'            => 'tudasbazis',
				'status'        => 'publish',
				'content'       => 'short',
				'old_slugs'     => array(),
				'expected_path' => '/dokumentacio/tudasbazis/aktualis-palyazatok/palyazati-lehetosegek/',
				'case'          => 'second KB, short',
			),
			'keszletkezeles-vazlat'        => array(
				'title'         => 'Készletkezelés (vázlat)',
				'categories'    => array( 'panel' ),
				'kb'            => 'kezikonyv',
				'status'        => 'draft',
				'content'       => 'short',
				'old_slugs'     => array(),
				'expected_path' => '',
				'case'          => 'draft: must not appear anywhere on the front end',
			),
		);
	}

	/**
	 * Manual doc order inside categories (doc slugs).
	 *
	 * @return array<string, string[]>
	 */
	public static function doc_orders(): array {
		return array(
			'panel' => array( 'beszamolok-nyomtatasa', 'nyomtatas' ),
		);
	}

	/**
	 * Landing groups per KB (category slugs). Unlisted top-level categories
	 * end up in the ungrouped section.
	 *
	 * @return array<string, array<int, array{label: string, categories: string[]}>>
	 */
	public static function landing_groups(): array {
		return array(
			'kezikonyv' => array(
				array(
					'label'      => 'Rendszer',
					'icon'       => 'monitor-cog',
					'categories' => array( 'panel', 'beszamolok' ),
				),
				array(
					'label'      => 'Modulok',
					'icon'       => 'blocks',
					'categories' => array( 'penzugy' ),
				),
			),
		);
	}

	/**
	 * Doc tags: slug => name and doc slugs.
	 *
	 * @return array<string, array{name: string, docs: string[]}>
	 */
	public static function tags(): array {
		return array(
			'nyomtatas' => array(
				'name' => 'Nyomtatás',
				'docs' => array( 'nyomtatas', 'beszamolok-nyomtatasa' ),
			),
		);
	}

	/**
	 * Every URL check of the demo: canonical pages (200), redirects (301 with
	 * target) and missing pages (404).
	 *
	 * @return array<int, array{type: string, slug: string, path: string, status: int, target: string, case: string}>
	 */
	public static function url_checks(): array {
		$rows = array();
		$add  = static function ( string $type, string $slug, string $path, int $status, string $target, string $note ) use ( &$rows ): void {
			$rows[] = array(
				'type'   => $type,
				'slug'   => $slug,
				'path'   => $path,
				'status' => $status,
				'target' => $target,
				'case'   => $note,
			);
		};

		foreach ( self::other_urls() as $row ) {
			$add( $row['type'], '', $row['path'], 200, '', $row['case'] );
		}
		foreach ( self::categories() as $slug => $category ) {
			$add( 'category', $slug, $category['expected_path'], 200, '', $category['case'] );
		}
		foreach ( self::docs() as $slug => $doc ) {
			if ( '' !== $doc['expected_path'] ) {
				$add( 'doc', $slug, $doc['expected_path'], 200, '', $doc['case'] );
			}
		}
		foreach ( array_keys( self::tags() ) as $slug ) {
			$add( 'tag', $slug, '/dokumentacio/cimke/' . $slug . '/', 200, '', 'tag archive' );
		}

		$redirects = array(
			array( '/dokumentacio/kezikonyv/panel/beszamolok-nyomtatasa/', '/dokumentacio/kezikonyv/beszamolok/beszamolok-nyomtatasa/', 'doc under its other (non-URL) category' ),
			array( '/dokumentacio/tudasbazis/panel/nyomtatas/', '/dokumentacio/kezikonyv/panel/nyomtatas/', 'doc under the wrong knowledge base' ),
			array( '/dokumentacio/kezikonyv/nyomtatas/', '/dokumentacio/kezikonyv/panel/nyomtatas/', 'doc without its category segment' ),
			array( '/dokumentacio/nyomtatas/', '/dokumentacio/kezikonyv/panel/nyomtatas/', 'doc directly under the base' ),
			array( '/dokumentacio/kezikonyv/penzugy/bank/bankszamlak/', '/dokumentacio/kezikonyv/bank/bankszamlak/', 'old BetterDocs-style URL with the full category chain' ),
			array( '/dokumentacio/tudasbazis/panel/', '/dokumentacio/kezikonyv/panel/', 'category under the wrong knowledge base' ),
			array( '/dokumentacio/panel/', '/dokumentacio/kezikonyv/panel/', 'category without its knowledge base' ),
			array( '/dokumentacio/tudasbazis/altalanos-modulok/crm/', '/dokumentacio/tudasbazis/altalanos-modulok/crm-altalanosan/', 'renamed doc (old slug)' ),
			array( '/dokumentacio/kezikonyv/panel/nyomtatas', '/dokumentacio/kezikonyv/panel/nyomtatas/', 'missing trailing slash (WordPress canonical redirect)' ),
			array( '/dokumentacio/kezikonyv/page/2/', '/dokumentacio/kezikonyv/', 'old KB home pagination' ),
			array( '/dokumentacio/kezikonyv/panel/page/2/', '/dokumentacio/kezikonyv/panel/', 'old category pagination (archives list every doc)' ),
			array( '/dokumentacio/kezikonyv/panel/nyomtatas/2/', '/dokumentacio/kezikonyv/panel/nyomtatas/', 'numeric page suffix of a doc' ),
			array( '/dokumentacio/feed/', '/dokumentacio/', 'old docs feed' ),
			array( '/docs/kezikonyv/panel/nyomtatas/', '/dokumentacio/kezikonyv/panel/nyomtatas/', 'old /docs/ base' ),
			array( '/docs/nyomtatas/', '/dokumentacio/kezikonyv/panel/nyomtatas/', 'old /docs/ base, doc slug only' ),
		);
		foreach ( $redirects as $r ) {
			$add( 'redirect', '', $r[0], 301, $r[1], $r[2] );
		}

		$missing = array(
			array( '/dokumentacio/kezikonyv/nincs-ilyen/', 'unknown category' ),
			array( '/dokumentacio/kezikonyv/panel/nincs-ilyen/', 'unknown doc' ),
			array( '/dokumentacio/nincs-ilyen-kb/', 'unknown knowledge base' ),
			array( '/dokumentacio/kezikonyv/panel/keszletkezeles-vazlat/', 'draft doc is not public' ),
			array( '/dokumentacio/kezikonyv/egyeb/', 'the fallback category segment has no archive' ),
			array( '/dokumentacio/cimke/', 'tag base without a tag' ),
			array( '/docs/nincs-ilyen/', 'old /docs/ base, unknown address' ),
		);
		foreach ( $missing as $m ) {
			$add( 'not_found', '', $m[0], 404, '', $m[1] );
		}

		return $rows;
	}

	/**
	 * Pages that exist without a doc or category behind them.
	 *
	 * @return array<int, array{type: string, path: string, case: string}>
	 */
	public static function other_urls(): array {
		return array(
			array(
				'type' => 'docs_root',
				'path' => '/dokumentacio/',
				'case' => 'docs root: list of KBs',
			),
			array(
				'type' => 'kb_home',
				'path' => '/dokumentacio/kezikonyv/',
				'case' => 'KB home with landing groups',
			),
			array(
				'type' => 'kb_home',
				'path' => '/dokumentacio/tudasbazis/',
				'case' => 'KB home without landing groups',
			),
		);
	}

	/**
	 * Block markup of a content template. `{{image:key}}` placeholders are
	 * replaced by the seeder with the attachment.
	 *
	 * @param string $template short|long|video|table|image.
	 * @param string $title    Doc title (used in the text).
	 */
	public static function content( string $template, string $title ): string {
		$intro = self::p( sprintf( 'Ez a „%s” demo dokumentum. A tartalom helykitöltő szöveg, a sablonok és a komponensek teszteléséhez készült.', $title ) );

		switch ( $template ) {
			case 'long':
				return $intro
					. self::h( 2, 'Áttekintés' )
					. self::p( 'A szűrési feltételekkel a beszámolók eredményhalmaza szűkíthető. A feltételek menthetők és később újra betölthetők.' )
					. self::h( 3, 'Mire jó a szűrés?' )
					. self::p( 'Gyorsabb keresés, kevesebb adat, áttekinthetőbb nyomtatás.' )
					. self::ul( array( 'Időszak szerinti szűrés', 'Partner szerinti szűrés', 'Raktár szerinti szűrés' ) )
					. self::h( 2, 'Feltételek megadása' )
					. self::p( 'A feltételeket a beszámoló fejlécében, a Szűrés gombra kattintva adhatjuk meg.' )
					. self::h( 3, 'Dátum mezők' )
					. self::p( 'A dátum mezőkben relatív értékek is használhatók, például „aktuális hónap”.' )
					. self::h( 4, 'Relatív dátumok' )
					. self::p( 'A relatív dátumot a rendszer a beszámoló futtatásakor számolja ki.' )
					. self::h( 3, 'Szöveges mezők' )
					. self::p( 'A szöveges mezőkben a * karakter tetszőleges szövegrészt helyettesít.' )
					. self::h( 3, 'Példa' )
					. self::p( 'Első példa: az összes 2026-os kimenő számla.' )
					. self::h( 2, 'Mentett szűrések' )
					. self::p( 'A gyakran használt feltételek névvel menthetők.' )
					. self::h( 3, 'Példa' )
					. self::p( 'Második példa: ugyanaz a heading szöveg, eltérő azonosítóval a tartalomjegyzékben.' )
					. self::h( 4, 'Árvíztűrő tükörfúrógép' )
					. self::p( 'Ékezetes címsor a magyar slugify teszteléséhez.' )
					. self::h( 2, 'Gyakori kérdések' )
					. self::p( 'Miért üres a beszámoló? Ellenőrizzük, hogy a szűrési feltételek nem zárják-e ki az összes sort.' )
					. self::h( 2, 'Kapcsolódó beállítások' )
					. self::p( 'A szűrések alapértékei a felhasználói beállításokban módosíthatók.' );

			case 'video':
				return $intro
					. self::h( 2, 'Videó' )
					. self::embed( 'https://www.youtube.com/watch?v=aqz-KE-bpKQ' )
					. self::p( 'A videó a panelek felépítését mutatja be. (Demo videó: Big Buck Bunny, CC BY 3.0.)' );

			case 'table':
				return $intro
					. self::h( 2, 'Kódok' )
					. self::table(
						array( 'Kód', 'Megnevezés', 'Megjegyzés' ),
						array(
							array( 'B01', 'Átutalás', 'Alapértelmezett' ),
							array( 'B02', 'Csoportos beszedés', '' ),
							array( 'B03', 'Bankkártyás fizetés', 'Online felületen' ),
						)
					)
					. self::p( 'A kódok a Pénzügy modul kód-definíciói között szerkeszthetők. Zárolt kód nem választható: a zárolás a kód adatlapján oldható fel.' );

			case 'image':
				return $intro
					. self::h( 2, 'A folyamat' )
					. self::p( 'Az alábbi ábra az értékesítési folyamat fő lépéseit mutatja.' )
					. '{{image:diagram}}'
					. self::h( 2, 'Főbb funkciók' )
					. self::ul( array( 'Ügyféladatok egy helyen', 'Ajánlatok és megrendelések követése', 'Feladatok és emlékeztetők', 'Partnerek zárolása (ZÁROLÁS jelzés a partnerlistában)' ) );

			case 'short':
			default:
				return $intro
					. self::h( 2, 'Használat' )
					. self::p( 'Nyissuk meg a modult, válasszuk ki a kívánt műveletet, majd mentsük a változásokat.' );
		}
	}

	/**
	 * Paragraph block.
	 *
	 * @param string $text Text.
	 */
	private static function p( string $text ): string {
		return "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->\n\n";
	}

	/**
	 * Heading block.
	 *
	 * @param int    $level 2-4.
	 * @param string $text  Text.
	 */
	private static function h( int $level, string $text ): string {
		$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';

		return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">" . esc_html( $text ) . "</h{$level}>\n<!-- /wp:heading -->\n\n";
	}

	/**
	 * Unordered list block.
	 *
	 * @param string[] $items Items.
	 */
	private static function ul( array $items ): string {
		$lis = '';
		foreach ( $items as $item ) {
			$lis .= "<!-- wp:list-item -->\n<li>" . esc_html( $item ) . "</li>\n<!-- /wp:list-item -->\n";
		}

		return "<!-- wp:list -->\n<ul class=\"wp-block-list\">{$lis}</ul>\n<!-- /wp:list -->\n\n";
	}

	/**
	 * Table block.
	 *
	 * @param string[]   $head Header cells.
	 * @param string[][] $rows Rows.
	 */
	private static function table( array $head, array $rows ): string {
		$th = implode( '', array_map( static fn( $c ) => '<th>' . esc_html( $c ) . '</th>', $head ) );
		$tb = '';
		foreach ( $rows as $row ) {
			$tb .= '<tr>' . implode( '', array_map( static fn( $c ) => '<td>' . esc_html( $c ) . '</td>', $row ) ) . '</tr>';
		}

		return "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table><thead><tr>{$th}</tr></thead><tbody>{$tb}</tbody></table></figure>\n<!-- /wp:table -->\n\n";
	}

	/**
	 * YouTube embed block.
	 *
	 * @param string $url Video URL.
	 */
	private static function embed( string $url ): string {
		$url = esc_url( $url );

		return '<!-- wp:embed {"url":"' . $url . '","type":"video","providerNameSlug":"youtube","responsive":true,"className":"wp-embed-aspect-16-9 wp-has-aspect-ratio"} -->' . "\n"
			. '<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube wp-embed-aspect-16-9 wp-has-aspect-ratio"><div class="wp-block-embed__wrapper">' . "\n" . $url . "\n</div></figure>\n<!-- /wp:embed -->\n\n";
	}

	/**
	 * Image block for an attachment.
	 *
	 * @param int    $id  Attachment id.
	 * @param string $url File URL.
	 * @param string $alt Alt text.
	 */
	public static function image_block( int $id, string $url, string $alt ): string {
		return '<!-- wp:image {"id":' . $id . ',"sizeSlug":"full","linkDestination":"none"} -->' . "\n"
			. '<figure class="wp-block-image size-full"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $id . '"/></figure>' . "\n<!-- /wp:image -->\n\n";
	}
}
