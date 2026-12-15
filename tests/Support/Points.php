<?php
/**
 * An effect for the tests.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Support;

use SugarCommerce\Rules\Effect;

/**
 * Some points.
 */
final class Points implements Effect {

	/**
	 * Build.
	 *
	 * @param int $points How many.
	 */
	public function __construct( public readonly int $points ) {}

	/**
	 * How many.
	 *
	 * @return int
	 */
	public function amount(): int {
		return $this->points;
	}
}
