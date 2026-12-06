<?php
/**
 * Per knowledge base settings stored as term meta `_fx_docs_kb_settings`.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Settings;

use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Each `knowledge_base` term carries one array of settings, so the KBs stay
 * fully independent (landing groups, components, limits).
 */
final class KbSettings {

	public const META_KEY = '_fx_docs_kb_settings';
	public const TAXONOMY = \Flexium\Docs\Content\Taxonomies::KB;

	/**
	 * Components that can be switched on/off per KB (single doc + archives).
	 */
	public const COMPONENTS = array(
		'search',
		'breadcrumbs',
		'sidebar',
		'toc',
		'reading_time',
		'last_updated',
		'prev_next',
		'print',
		'pdf',
		'feedback',
		'help_form',
		'related',
	);

	/**
	 * Designs of the KB home: `manual` = tabs with category cards listing
	 * their docs (Kézikönyv), `hub` = a list of categories linking to their
	 * pages and the popular docs (Tudásbázis).
	 */
	public const LAYOUTS = array( 'manual', 'hub', 'explorer', 'bento' );

	/**
	 * Setting definitions: key => [type, default]. Consumers: Phase 5 (landing,
	 * cards), Phase 6 (single doc components).
	 *
	 * @return array<string, array{type: string, default: mixed}>
	 */
	public function schema(): array {
		$schema = array(
			// Design of the KB home (self::LAYOUTS).
			'layout'           => array(
				'type'    => 'layout',
				'default' => 'manual',
			),
			// Hub design: number of popular docs next to the category list (0 hides the box).
			'popular_limit'    => array(
				'type'    => 'int',
				'default' => 8,
			),
			// Ordered landing groups, each with a label and ordered top-level category ids.
			'landing_groups'   => array(
				'type'    => 'landing_groups',
				'default' => array(),
			),
			// Max docs listed per category card; 0 = all (current site shows all).
			'docs_per_card'    => array(
				'type'    => 'int',
				'default' => 0,
			),
			// Heading tag of category card titles (design: h3 under the group H2).
			'card_title_tag'   => array(
				'type'    => 'heading_tag',
				'default' => 'h3',
			),
			// Header image of the KB pages (hero photo, category/doc header folder photo); 0 = none.
			'hero_image_id'    => array(
				'type'    => 'int',
				'default' => 0,
			),
			// Heading levels collected into the TOC.
			'toc_levels'       => array(
				'type'    => 'int_list',
				'default' => array( 2, 3, 4 ),
			),
			// Hide the TOC when the doc has fewer headings than this.
			'toc_min_headings' => array(
				'type'    => 'int',
				'default' => 2,
			),
			// Reading speed for the reading time estimate.
			'reading_wpm'      => array(
				'type'    => 'int',
				'default' => 200,
			),
			// Max related docs in the doc page rail.
			'related_limit'    => array(
				'type'    => 'int',
				'default' => 6,
			),
			// Component switches, all on by default.
			'components'       => array(
				'type'    => 'components',
				'default' => array_fill_keys( self::COMPONENTS, true ),
			),
		);

		/**
		 * Filters the per-KB settings schema.
		 *
		 * @param array<string, array{type: string, default: mixed}> $schema Settings schema.
		 */
		return (array) apply_filters( 'fx_docs_kb_settings_schema', $schema );
	}

	/**
	 * Default values derived from the schema.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return array_map(
			static fn( array $field ) => $field['default'] ?? null,
			$this->schema()
		);
	}

	/**
	 * Resolves a KB term from an id, slug or term object.
	 *
	 * Works also when the `knowledge_base` taxonomy is registered by someone
	 * else (BetterDocs Pro in standby) or not registered at all.
	 *
	 * @param int|string|WP_Term $kb Term id, slug or object.
	 */
	public function resolve( int|string|WP_Term $kb ): ?WP_Term {
		if ( $kb instanceof WP_Term ) {
			$term = $kb;
		} elseif ( is_int( $kb ) || ctype_digit( $kb ) ) {
			$term = WP_Term::get_instance( (int) $kb );
		} else {
			$term = taxonomy_exists( self::TAXONOMY ) ? get_term_by( 'slug', $kb, self::TAXONOMY ) : false;
		}

		return ( $term instanceof WP_Term && self::TAXONOMY === $term->taxonomy ) ? $term : null;
	}

	/**
	 * Stored values merged over the defaults. Unknown KB → defaults.
	 *
	 * @param int|string|WP_Term $kb Term id, slug or object.
	 * @return array<string, mixed>
	 */
	public function get( int|string|WP_Term $kb ): array {
		$term     = $this->resolve( $kb );
		$defaults = $this->defaults();
		$stored   = $term ? get_term_meta( $term->term_id, self::META_KEY, true ) : array();
		$stored   = is_array( $stored ) ? array_intersect_key( $stored, $defaults ) : array();
		$settings = array_merge( $defaults, $stored );

		// Components merge key by key, so new components default to on.
		$settings['components'] = array_merge(
			(array) ( $defaults['components'] ?? array() ),
			(array) ( $stored['components'] ?? array() )
		);

		/**
		 * Filters the effective settings of one knowledge base (read side only).
		 *
		 * @param array<string, mixed> $settings Settings merged over defaults.
		 * @param WP_Term|null         $term     The KB term, null if not found.
		 */
		return (array) apply_filters( 'fx_docs_kb_settings', $settings, $term );
	}

	/**
	 * Sanitizes and stores values for one KB. Keys not passed keep their value.
	 *
	 * Capability checks and nonces are the caller's job.
	 *
	 * @param int|string|WP_Term   $kb     Term id, slug or object.
	 * @param array<string, mixed> $values New values.
	 * @return bool False when the KB does not exist or nothing changed.
	 */
	public function update( int|string|WP_Term $kb, array $values ): bool {
		$term = $this->resolve( $kb );

		if ( null === $term ) {
			return false;
		}

		$stored = get_term_meta( $term->term_id, self::META_KEY, true );
		$stored = is_array( $stored ) ? array_intersect_key( $stored, $this->schema() ) : array();

		$result = update_term_meta( $term->term_id, self::META_KEY, array_merge( $stored, $this->sanitize( $values ) ) );

		return false !== $result && ! is_wp_error( $result );
	}

	/**
	 * Keeps known keys only and coerces each value to its schema type.
	 *
	 * @param array<string, mixed> $values Raw values.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $values ): array {
		$clean = array();

		foreach ( $this->schema() as $key => $field ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}

			$type          = (string) ( $field['type'] ?? 'string' );
			$clean[ $key ] = match ( $type ) {
				'landing_groups' => $this->sanitize_landing_groups( $values[ $key ] ),
				'components'     => $this->sanitize_components( $values[ $key ] ),
				'layout'         => in_array( $values[ $key ], self::LAYOUTS, true ) ? (string) $values[ $key ] : 'manual',
				default          => Sanitizer::by_type( $type, $values[ $key ] ),
			};
		}

		if ( isset( $clean['toc_levels'] ) ) {
			$clean['toc_levels'] = array_values( array_filter( $clean['toc_levels'], static fn( int $level ): bool => $level >= 2 && $level <= 6 ) );
		}

		foreach ( array( 'docs_per_card', 'toc_min_headings' ) as $non_negative ) {
			if ( isset( $clean[ $non_negative ] ) ) {
				$clean[ $non_negative ] = max( 0, $clean[ $non_negative ] );
			}
		}

		if ( isset( $clean['popular_limit'] ) ) {
			$clean['popular_limit'] = min( 30, max( 0, $clean['popular_limit'] ) );
		}

		if ( isset( $clean['related_limit'] ) ) {
			$clean['related_limit'] = min( 20, max( 0, $clean['related_limit'] ) );
		}

		if ( isset( $clean['reading_wpm'] ) ) {
			$clean['reading_wpm'] = min( 1000, max( 50, $clean['reading_wpm'] ) );
		}

		return $clean;
	}

	/**
	 * Landing groups: list of ['label' => string, 'icon' => string, 'term_ids' => int[]]
	 * (icon: a Front\Icons name, `lucide:name` or ''); a term
	 * id may appear in one group only (first wins), empty labels are dropped.
	 *
	 * @param mixed $groups Raw value.
	 * @return array<int, array{label: string, icon: string, term_ids: int[]}>
	 */
	private function sanitize_landing_groups( mixed $groups ): array {
		if ( ! is_array( $groups ) ) {
			return array();
		}

		$clean = array();
		$seen  = array();

		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			$label = sanitize_text_field( (string) ( $group['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}

			$ids     = array_values( array_diff( Sanitizer::int_list( $group['term_ids'] ?? array() ), $seen ) );
			$seen    = array_merge( $seen, $ids );
			$clean[] = array(
				'label'    => $label,
				// A template icon name or an icon of the icon set (`lucide:name`).
				'icon'     => \Flexium\Docs\Front\IconLibrary::sanitize( $group['icon'] ?? '' ),
				'term_ids' => $ids,
			);
		}

		return $clean;
	}

	/**
	 * Component switches: known components only, values as bool.
	 *
	 * @param mixed $components Raw value.
	 * @return array<string, bool>
	 */
	private function sanitize_components( mixed $components ): array {
		if ( ! is_array( $components ) ) {
			return array();
		}

		$clean = array();
		foreach ( self::COMPONENTS as $component ) {
			if ( array_key_exists( $component, $components ) ) {
				$clean[ $component ] = Sanitizer::to_bool( $components[ $component ] );
			}
		}

		return $clean;
	}
}
