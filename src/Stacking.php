<?php
/**
 * Which of the rules that match are applied.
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
 * The stacking strategies: every rule that matches, only the first in the
 * owner's order, only the largest or only the smallest.
 *
 * A plugin can stack in buckets -- fees and discounts separately, so a card
 * fee never stops a loyalty discount -- by naming each verdict's bucket.
 * Largest and smallest compare Verdict::total(), unsigned.
 *
 * @since 1.0.0
 */
final class Stacking {

	/**
	 * Apply every rule that matches.
	 *
	 * @since 1.0.0
	 */
	public const string ALL = 'all';

	/**
	 * Apply only the first rule in the list that matches.
	 *
	 * @since 1.0.0
	 */
	public const string FIRST = 'first';

	/**
	 * Apply only the largest rule that matches.
	 *
	 * @since 1.0.0
	 */
	public const string HIGHEST = 'highest';

	/**
	 * Apply only the smallest rule that matches.
	 *
	 * @since 1.0.0
	 */
	public const string LOWEST = 'lowest';

	/**
	 * The strategies.
	 *
	 * @since 1.0.0
	 */
	public const array STRATEGIES = [ self::ALL, self::FIRST, self::HIGHEST, self::LOWEST ];

	/**
	 * A stored strategy, or ALL for anything else.
	 *
	 * @param mixed $value A setting's value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function normalise( mixed $value ): string {
		return is_string( $value ) && in_array( $value, self::STRATEGIES, true ) ? $value : self::ALL;
	}

	/**
	 * The strategies as a setting's choices, in plain words.
	 *
	 * @param array<string, string> $labels Words to use instead, by strategy.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public static function options( array $labels = [] ): array {
		return array_merge(
			[
				self::ALL     => __( 'Apply every one', 'sugarcommerce' ),
				self::FIRST   => __( 'Apply only the first', 'sugarcommerce' ),
				self::HIGHEST => __( 'Apply only the largest', 'sugarcommerce' ),
				self::LOWEST  => __( 'Apply only the smallest', 'sugarcommerce' ),
			],
			array_intersect_key( $labels, array_flip( self::STRATEGIES ) )
		);
	}

	/**
	 * Keep the verdicts a strategy allows; the others become STACKED.
	 *
	 * @param Verdict[]     $verdicts Every rule's verdict, in the list's order.
	 * @param string        $strategy One of STRATEGIES.
	 * @param callable|null $bucket   `( Verdict ): string|int` -- the verdicts
	 *                                compared with one another; one bucket
	 *                                for all of them when left out.
	 *
	 * @return Verdict[] In the same order, with the same keys.
	 * @since 1.0.0
	 */
	public static function apply( array $verdicts, string $strategy, ?callable $bucket = null ): array {
		if ( ! in_array( $strategy, [ self::FIRST, self::HIGHEST, self::LOWEST ], true ) ) {
			return $verdicts;
		}

		$keep = [];

		foreach ( $verdicts as $index => $verdict ) {
			if ( ! $verdict->applied() ) {
				continue;
			}

			$key = null === $bucket ? '' : (string) $bucket( $verdict );

			if ( ! array_key_exists( $key, $keep ) ) {
				$keep[ $key ] = $index;

				continue;
			}

			$size = abs( $verdict->total() );
			$kept = abs( $verdicts[ $keep[ $key ] ]->total() );

			if ( ( self::HIGHEST === $strategy && $size > $kept ) || ( self::LOWEST === $strategy && $size < $kept ) ) {
				$keep[ $key ] = $index;
			}
		}

		$kept = array_flip( $keep );

		foreach ( $verdicts as $index => $verdict ) {
			if ( $verdict->applied() && ! isset( $kept[ $index ] ) ) {
				$verdicts[ $index ] = $verdict->with( Verdict::STACKED, [] );
			}
		}

		return $verdicts;
	}
}
