<?php
/**
 * Something a rule does when it applies, with a size.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules;

/**
 * A charge, a commission, a reward: whatever a plugin's rule produces,
 * measured so a verdict can be totalled and the "largest" and "smallest"
 * stacking strategies can compare rules.
 *
 * @since 1.0.0
 */
interface Effect {

	/**
	 * How much it comes to, signed, in whatever unit the plugin counts in.
	 *
	 * @return int|float
	 * @since 1.0.0
	 */
	public function amount(): int|float;
}
