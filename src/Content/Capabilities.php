<?php
/**
 * Capabilities of the docs post type and taxonomies.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Same capability names and role defaults as BetterDocs 4.9.7
 * (includes/Core/Roles.php::defaults_capabilities()), so roles, editors and
 * any custom role plugin keep working when content moves over.
 *
 * The capabilities are granted on activation and on version upgrades. They
 * are not removed on uninstall: the names are shared with BetterDocs.
 */
final class Capabilities {

	/**
	 * Post type capabilities (capability_type doc/docs, map_meta_cap).
	 */
	public const DOCS_ALL = array(
		'edit_docs',
		'edit_others_docs',
		'edit_private_docs',
		'edit_published_docs',
		'read_private_docs',
		'publish_docs',
		'delete_docs',
		'delete_private_docs',
		'delete_published_docs',
		'delete_others_docs',
	);

	/**
	 * Category and tag term capabilities.
	 */
	public const DOC_TERMS = array( 'manage_doc_terms', 'edit_doc_terms', 'delete_doc_terms' );

	/**
	 * Knowledge base term capabilities.
	 */
	public const KB_TERMS = array( 'manage_knowledge_base_terms', 'edit_knowledge_base_terms', 'delete_knowledge_base_terms' );

	/**
	 * Role => capabilities granted by default.
	 *
	 * @return array<string, string[]>
	 */
	public static function defaults(): array {
		$full = array_merge( self::DOCS_ALL, self::DOC_TERMS, self::KB_TERMS );

		$defaults = array(
			'administrator' => $full,
			'editor'        => $full,
			'author'        => array( 'edit_docs', 'edit_published_docs', 'publish_docs', 'delete_docs', 'delete_published_docs' ),
			'contributor'   => array( 'edit_docs', 'delete_docs' ),
		);

		/**
		 * Filters the capabilities granted to roles on activation / upgrade.
		 *
		 * @param array<string, string[]> $defaults Role name => capabilities.
		 */
		return (array) apply_filters( 'fx_docs_default_capabilities', $defaults );
	}

	/**
	 * Adds missing capabilities to existing roles. Never removes any.
	 */
	public static function grant(): void {
		foreach ( self::defaults() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( (array) $caps as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Capability map of the docs post type.
	 *
	 * @return array<string, string>
	 */
	public static function post_type_caps(): array {
		return array(
			'create_posts' => 'edit_docs',
		);
	}

	/**
	 * Capability map of doc_category / doc_tag.
	 *
	 * @return array<string, string>
	 */
	public static function doc_term_caps(): array {
		return array(
			'manage_terms' => 'manage_doc_terms',
			'edit_terms'   => 'edit_doc_terms',
			'delete_terms' => 'delete_doc_terms',
			'assign_terms' => 'edit_docs',
		);
	}

	/**
	 * Capability map of knowledge_base.
	 *
	 * @return array<string, string>
	 */
	public static function kb_term_caps(): array {
		return array(
			'manage_terms' => 'manage_knowledge_base_terms',
			'edit_terms'   => 'edit_knowledge_base_terms',
			'delete_terms' => 'delete_knowledge_base_terms',
			'assign_terms' => 'edit_docs',
		);
	}
}
