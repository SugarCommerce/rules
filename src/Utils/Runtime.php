<?php
/**
 * This library's runtime names.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Utils;

/**
 * Handles named for the build this copy was bundled into, so two plugins
 * bundling it do not share a stylesheet handle.
 *
 * @since 1.0.0
 */
final class Runtime extends \SugarCommerce\Plugin\Runtime {

	/**
	 * The library's own name, unprefixed.
	 *
	 * @since 1.0.0
	 */
	protected const string LIBRARY = 'sugarcommerce_rules';

	/**
	 * SugarCommerce\Rules\Utils.
	 *
	 * @since 1.0.0
	 */
	protected const int OWN_SEGMENTS = 3;
}
