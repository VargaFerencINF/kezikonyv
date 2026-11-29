<?php
/**
 * Contract for every service the plugin boots.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * A service registers its WordPress hooks in register(). Constructors must not
 * add hooks or touch the database, so services can be built and inspected
 * cheaply (for example in standby mode or in tests).
 */
interface Service {

	/**
	 * Adds the service's actions and filters.
	 */
	public function register(): void;
}
