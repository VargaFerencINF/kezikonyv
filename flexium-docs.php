<?php
/**
 * Plugin Name:       Flexium Docs
 * Plugin URI:        https://flexium.hu/dokumentacio/
 * Description:       Multi knowledge base documentation for Flexium ERP: categories, docs, search and BetterDocs-identical URLs.
 * Version:           1.6.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            TTC-Soft Kft.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flexium-docs
 * Domain Path:       /languages
 *
 * @package Flexium\Docs
 */

// This file must stay parseable by old PHP versions so the requirements notice
// can be shown instead of a fatal error: no namespaces, typed code or arrow
// functions here. Everything modern lives in src/ and is loaded after the check.

defined( 'ABSPATH' ) || exit;

define( 'FX_DOCS_VERSION', '1.6.1' );
define( 'FX_DOCS_FILE', __FILE__ );
define( 'FX_DOCS_DIR', plugin_dir_path( __FILE__ ) );
define( 'FX_DOCS_URL', plugin_dir_url( __FILE__ ) );
define( 'FX_DOCS_MIN_PHP', '8.1' );
define( 'FX_DOCS_MIN_WP', '6.4' );

/**
 * Whether PHP and WordPress versions are supported. No translation calls, so it
 * is safe to run while the plugin file loads (before `init`).
 *
 * @return bool
 */
function fx_docs_requirements_met() {
	return version_compare( PHP_VERSION, FX_DOCS_MIN_PHP, '>=' )
		&& version_compare( get_bloginfo( 'version' ), FX_DOCS_MIN_WP, '>=' );
}

/**
 * Returns the list of unmet requirements as translated messages (empty when all
 * are met). Call it only from `init` or later (admin notices, activation).
 *
 * @return string[]
 */
function fx_docs_requirement_errors() {
	$errors = array();

	if ( version_compare( PHP_VERSION, FX_DOCS_MIN_PHP, '<' ) ) {
		/* translators: 1: required PHP version, 2: current PHP version. */
		$errors[] = sprintf( __( 'Flexium Docs requires PHP %1$s or newer. This server runs PHP %2$s.', 'flexium-docs' ), FX_DOCS_MIN_PHP, PHP_VERSION );
	}

	if ( version_compare( get_bloginfo( 'version' ), FX_DOCS_MIN_WP, '<' ) ) {
		/* translators: 1: required WordPress version, 2: current WordPress version. */
		$errors[] = sprintf( __( 'Flexium Docs requires WordPress %1$s or newer. This site runs WordPress %2$s.', 'flexium-docs' ), FX_DOCS_MIN_WP, get_bloginfo( 'version' ) );
	}

	return $errors;
}

/**
 * Prints the requirements notice for users who can manage plugins.
 *
 * @return void
 */
function fx_docs_requirements_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	foreach ( fx_docs_requirement_errors() as $fx_docs_error ) {
		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'Flexium Docs is not running.', 'flexium-docs' ),
			esc_html( $fx_docs_error )
		);
	}
}

/**
 * Blocks activation when requirements are not met.
 *
 * @return void
 */
function fx_docs_activation_check() {
	if ( fx_docs_requirements_met() ) {
		return;
	}

	$errors = fx_docs_requirement_errors();

	if ( $errors ) {
		deactivate_plugins( plugin_basename( FX_DOCS_FILE ) );
		wp_die(
			esc_html( implode( ' ', $errors ) ),
			esc_html__( 'Flexium Docs cannot be activated', 'flexium-docs' ),
			array( 'back_link' => true )
		);
	}
}

register_activation_hook( __FILE__, 'fx_docs_activation_check' );

if ( ! fx_docs_requirements_met() ) {
	add_action( 'admin_notices', 'fx_docs_requirements_notice' );
	return;
}

require_once FX_DOCS_DIR . 'src/Autoloader.php';
\Flexium\Docs\Autoloader::register( FX_DOCS_DIR . 'src/' );
require_once FX_DOCS_DIR . 'src/Support/helpers.php';

register_activation_hook( __FILE__, array( \Flexium\Docs\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Flexium\Docs\Lifecycle::class, 'deactivate' ) );

\Flexium\Docs\Plugin::instance()->init();
