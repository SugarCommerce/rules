<?php
/**
 * A rule's conditions, judged one by one.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules;

use SugarCommerce\Conditions\Matcher;
use SugarCommerce\Conditions\Registry;

/**
 * Whether condition groups match, on sugarcommerce/conditions, with each
 * condition's own answer for a test page: met, not met, or not known yet.
 *
 * Met only when a group has every condition known and holding: one the
 * arguments cannot answer yet -- a guest's email before it is typed -- is
 * never taken as a yes.
 *
 * @since 1.0.0
 */
final class Judge {

	/**
	 * Judge groups against what a condition can read.
	 *
	 * @param string $set    The condition set the groups were built from.
	 * @param array  $groups The groups, as the builder saves them.
	 * @param array  $args   What the conditions read (`compare_value`'s arguments).
	 *
	 * @return array{0: bool, 1: array<int, array{group: int, label: string, met: bool|null}>}
	 * @since 1.0.0
	 */
	public static function groups( string $set, array $groups, array $args ): array {
		$matcher = new Matcher( $set, $args );
		$checks  = [];

		foreach ( array_values( $groups ) as $index => $group ) {
			foreach ( (array) ( $group['rules'] ?? [] ) as $condition ) {
				$id     = (string) ( $condition['condition'] ?? '' );
				$config = Registry::get_condition( $set, $id );

				$checks[] = [
					'group' => $index + 1,
					'label' => (string) ( $config['label'] ?? $id ),
					'met'   => $matcher->judge( [ $condition ] ),
				];
			}
		}

		return [ true === $matcher->verdict( $groups ), $checks ];
	}
}
