<?php
/**
 * Streaming reader of WordPress / BetterDocs WXR exports.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Import;

use RuntimeException;
use SimpleXMLElement;
use XMLReader;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a WXR 1.1 / 1.2 file (what BetterDocs → Export and Tools → Export
 * produce) with XMLReader, one node at a time, so large exports do not
 * load into memory at once. No network access, no entity expansion.
 *
 * Returns plain arrays:
 * - site():  ['base_url' => 'https://flexium.hu/', 'title' => …]
 * - terms(): [['id', 'taxonomy', 'slug', 'name', 'parent' (slug), 'description', 'meta' => [key => value]], …]
 * - items(): [['id', 'type', 'title', 'slug', 'content', 'excerpt', 'status', 'date', 'date_gmt',
 *              'menu_order', 'password', 'comment_status', 'author', 'link',
 *              'terms' => [taxonomy => [slug, …]], 'meta' => [key => [value, …]]], …]
 */
final class WxrReader {

	private const NS_WP      = 'http://wordpress.org/export/1.2/';
	private const NS_WP_11   = 'http://wordpress.org/export/1.1/';
	private const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';
	private const NS_EXCERPT = 'http://wordpress.org/export/1.2/excerpt/';

	/**
	 * BetterDocs names in the export => Flexium Docs names (own post type and
	 * taxonomies since 1.1.0). Applied to item types, term taxonomies, the
	 * terms of items and Yoast primary term keys.
	 */
	public const NAMES = array(
		'docs'           => \Flexium\Docs\Content\PostTypes::POST_TYPE,
		'doc_category'   => \Flexium\Docs\Content\Taxonomies::CATEGORY,
		'doc_tag'        => \Flexium\Docs\Content\Taxonomies::TAG,
		'knowledge_base' => \Flexium\Docs\Content\Taxonomies::KB,
	);

	/**
	 * File path.
	 *
	 * @var string
	 */
	private string $file;

	/**
	 * Parsed data (lazy).
	 *
	 * @var array{site: array<string, string>, terms: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>}|null
	 */
	private ?array $data = null;

	/**
	 * Constructor.
	 *
	 * @param string $file WXR file path.
	 */
	public function __construct( string $file ) {
		$this->file = $file;
	}

	/**
	 * Site data of the export.
	 *
	 * @return array<string, string>
	 */
	public function site(): array {
		return $this->parse()['site'];
	}

	/**
	 * Terms of the export.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function terms(): array {
		return $this->parse()['terms'];
	}

	/**
	 * Items (posts) of the export.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function items(): array {
		return $this->parse()['items'];
	}

	/**
	 * Parses the file once.
	 *
	 * @return array{site: array<string, string>, terms: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>}
	 * @throws RuntimeException On unreadable or invalid files.
	 */
	private function parse(): array {
		if ( null !== $this->data ) {
			return $this->data;
		}

		if ( ! is_readable( $this->file ) ) {
			throw new RuntimeException( 'The export file cannot be read.' );
		}

		$reader = new XMLReader();
		if ( ! $reader->open( $this->file, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE ) ) {
			throw new RuntimeException( 'The export file is not XML.' );
		}

		$data   = array(
			'site'  => array(
				'base_url' => '',
				'title'    => '',
				'version'  => '',
			),
			'terms' => array(),
			'items' => array(),
		);
		$rss    = false;
		$errors = libxml_use_internal_errors( true );

		while ( @$reader->read() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- libxml errors are collected and reported below.
			if ( XMLReader::ELEMENT !== $reader->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
				continue;
			}
			switch ( $reader->name ) {
				case 'rss':
					$rss = true;
					break;
				case 'wp:wxr_version':
					$data['site']['version'] = trim( (string) $reader->readString() );
					break;
				case 'wp:base_site_url':
					$data['site']['base_url'] = trim( (string) $reader->readString() );
					break;
				case 'title':
					if ( 2 === $reader->depth ) {
						$data['site']['title'] = trim( (string) $reader->readString() );
					}
					break;
				case 'wp:term':
				case 'wp:category':
				case 'wp:tag':
					$node = $this->node( $reader );
					if ( null !== $node ) {
						$data['terms'][] = $this->term( $node, $reader->name );
					}
					$reader->next();
					break;
				case 'item':
					$node = $this->node( $reader );
					if ( null !== $node ) {
						$data['items'][] = $this->item( $node );
					}
					$reader->next();
					break;
			}
		}
		$reader->close();

		$failure = libxml_get_last_error();
		libxml_clear_errors();
		libxml_use_internal_errors( $errors );

		if ( ! $rss || ( $failure && $failure->level >= LIBXML_ERR_FATAL ) ) {
			throw new RuntimeException( 'The file is not a valid WordPress export (WXR).' );
		}

		$this->data = self::rename( $data );

		return $this->data;
	}

	/**
	 * BetterDocs names → Flexium Docs names (see NAMES).
	 *
	 * @param array<string, mixed> $data Parsed data.
	 * @return array<string, mixed>
	 */
	private static function rename( array $data ): array {
		$map = self::NAMES;
		foreach ( $data['terms'] as $i => $term ) {
			$data['terms'][ $i ]['taxonomy'] = $map[ $term['taxonomy'] ] ?? $term['taxonomy'];
		}
		foreach ( $data['items'] as $i => $item ) {
			$data['items'][ $i ]['type'] = $map[ $item['type'] ] ?? $item['type'];
			$terms                       = array();
			foreach ( $item['terms'] as $taxonomy => $slugs ) {
				$terms[ $map[ $taxonomy ] ?? $taxonomy ] = $slugs;
			}
			$data['items'][ $i ]['terms'] = $terms;
			foreach ( $map as $old => $new ) {
				if ( isset( $item['meta'][ '_yoast_wpseo_primary_' . $old ] ) ) {
					$data['items'][ $i ]['meta'][ '_yoast_wpseo_primary_' . $new ] = $item['meta'][ '_yoast_wpseo_primary_' . $old ];
					unset( $data['items'][ $i ]['meta'][ '_yoast_wpseo_primary_' . $old ] );
				}
			}
		}

		return $data;
	}

	/**
	 * The current element as SimpleXML.
	 *
	 * @param XMLReader $reader Reader on an element.
	 */
	private function node( XMLReader $reader ): ?SimpleXMLElement {
		$dom = $reader->expand();
		if ( false === $dom ) {
			return null;
		}
		$doc = new \DOMDocument();
		$doc->appendChild( $doc->importNode( $dom, true ) );

		$xml = simplexml_import_dom( $doc );

		return $xml instanceof SimpleXMLElement ? $xml : null;
	}

	/**
	 * Children of a namespace (WXR 1.2, or 1.1 for old files).
	 *
	 * @param SimpleXMLElement $node Node.
	 */
	private function wp( SimpleXMLElement $node ): SimpleXMLElement {
		$wp = $node->children( self::NS_WP );

		return 0 === count( $wp ) ? $node->children( self::NS_WP_11 ) : $wp;
	}

	/**
	 * A term node.
	 *
	 * @param SimpleXMLElement $node Node.
	 * @param string           $tag  wp:term, wp:category or wp:tag.
	 * @return array<string, mixed>
	 */
	private function term( SimpleXMLElement $node, string $tag ): array {
		$wp   = $this->wp( $node );
		$meta = array();
		foreach ( $wp->termmeta as $row ) {
			$meta[ (string) $row->meta_key ] = (string) $row->meta_value;
		}

		$taxonomy = (string) $wp->term_taxonomy;
		if ( 'wp:category' === $tag ) {
			$taxonomy = 'category';
		} elseif ( 'wp:tag' === $tag ) {
			$taxonomy = 'post_tag';
		}

		return array(
			'id'          => (int) $wp->term_id,
			'taxonomy'    => $taxonomy,
			'slug'        => self::first( $wp, array( 'term_slug', 'category_nicename', 'tag_slug' ) ),
			'name'        => self::first( $wp, array( 'term_name', 'cat_name', 'tag_name' ) ),
			'parent'      => self::first( $wp, array( 'term_parent', 'category_parent' ) ),
			'description' => self::first( $wp, array( 'term_description', 'category_description', 'tag_description' ) ),
			'meta'        => $meta,
		);
	}

	/**
	 * First non-empty child text of the given names.
	 *
	 * @param SimpleXMLElement $node  Node.
	 * @param string[]         $names Child names.
	 */
	private static function first( SimpleXMLElement $node, array $names ): string {
		foreach ( $names as $name ) {
			$value = trim( (string) $node->{$name} );
			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * An item node.
	 *
	 * @param SimpleXMLElement $node Node.
	 * @return array<string, mixed>
	 */
	private function item( SimpleXMLElement $node ): array {
		$wp    = $this->wp( $node );
		$terms = array();
		foreach ( $node->category as $category ) {
			$domain = (string) $category['domain'];
			$slug   = (string) $category['nicename'];
			if ( '' !== $domain && '' !== $slug ) {
				$terms[ $domain ][] = $slug;
			}
		}

		$meta = array();
		foreach ( $wp->postmeta as $row ) {
			$meta[ (string) $row->meta_key ][] = (string) $row->meta_value;
		}

		return array(
			'id'             => (int) $wp->post_id,
			'type'           => (string) $wp->post_type,
			'title'          => (string) $node->title,
			'slug'           => (string) $wp->post_name,
			'content'        => (string) $node->children( self::NS_CONTENT )->encoded,
			'excerpt'        => (string) $node->children( self::NS_EXCERPT )->encoded,
			'status'         => (string) $wp->status,
			'date'           => (string) $wp->post_date,
			'date_gmt'       => (string) $wp->post_date_gmt,
			'menu_order'     => (int) $wp->menu_order,
			'password'       => (string) $wp->post_password,
			'comment_status' => (string) $wp->comment_status,
			'author'         => (string) $node->children( 'http://purl.org/dc/elements/1.1/' )->creator,
			'link'           => (string) $node->link,
			'terms'          => $terms,
			'meta'           => $meta,
		);
	}
}
