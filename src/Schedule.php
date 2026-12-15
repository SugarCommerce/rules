<?php
/**
 * A rule's first and last day.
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
 * Whether a rule runs on a day. Days are `Y-m-d` on the site's calendar
 * (sugarcommerce/dates' Calendar), so they compare as strings and a rule
 * ending on the 31st still runs all of the 31st wherever the site is.
 *
 * @since 1.0.0
 */
final class Schedule {

	/**
	 * Its first day is still to come.
	 *
	 * @since 1.0.0
	 */
	public const string SCHEDULED = 'scheduled';

	/**
	 * Its last day has passed.
	 *
	 * @since 1.0.0
	 */
	public const string ENDED = 'ended';

	/**
	 * Whether a rule with these days runs today.
	 *
	 * @param string|null $start The first day, or null for none.
	 * @param string|null $end   The last day, or null for none.
	 * @param string      $today Today, `Y-m-d`.
	 *
	 * @return string '' when it runs; SCHEDULED or ENDED.
	 * @since 1.0.0
	 */
	public static function when( ?string $start, ?string $end, string $today ): string {
		if ( null !== $start && $today < $start ) {
			return self::SCHEDULED;
		}

		if ( null !== $end && $today > $end ) {
			return self::ENDED;
		}

		return '';
	}
}
