<?php
/**
 * Which rules apply, and why the others do not.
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
 * Runs every rule against one thing -- a cart, an order, a referral -- with
 * no WordPress in it: the conditions are judged and the effects worked out
 * by callables the plugin hands in, so the steps can be tested on their own.
 *
 * 1. Each rule, top of the list first: switched off, not started, ended,
 *    its conditions not met -- or the plugin's apply callable says what it
 *    does (its effects), or why it does nothing here (a result of its own).
 * 2. Stacking, among the rules that apply (Stacking::apply()).
 *
 * What comes after -- a discount held to what the order comes to, a
 * commission to the sale -- is the plugin's, on the verdicts returned.
 *
 * @since 1.0.0
 */
final class Evaluator {

	/**
	 * Every rule's verdict.
	 *
	 * @param Rule[]        $rules    The rules, in the owner's order.
	 * @param string        $today    `Y-m-d`: the day being judged, for the schedule.
	 * @param callable      $judge    `( Rule ): array{0: bool, 1: array}` -- whether its
	 *                                conditions are met, and each condition's check.
	 *                                Only asked about a rule with conditions that could
	 *                                otherwise apply (see Ruleset::judge()).
	 * @param callable      $apply    `( Rule ): array|string` -- its effects (an empty
	 *                                list for none), or a result of the plugin's own
	 *                                saying why it does nothing.
	 * @param string        $stacking One of Stacking::STRATEGIES.
	 * @param callable|null $bucket   `( Verdict ): string|int` -- stack within each
	 *                                bucket separately (Stacking::apply()).
	 *
	 * @return Verdict[] One a rule, in the rules' order.
	 * @since 1.0.0
	 */
	public static function evaluate( array $rules, string $today, callable $judge, callable $apply, string $stacking = Stacking::ALL, ?callable $bucket = null ): array {
		$verdicts = [];

		foreach ( $rules as $rule ) {
			$verdicts[] = self::verdict( $rule, $today, $judge, $apply );
		}

		return Stacking::apply( $verdicts, $stacking, $bucket );
	}

	/**
	 * One rule on its own.
	 *
	 * @param Rule     $rule  The rule.
	 * @param string   $today `Y-m-d`.
	 * @param callable $judge Judges its conditions.
	 * @param callable $apply Works out its effects.
	 *
	 * @return Verdict
	 * @since 1.0.0
	 */
	public static function verdict( Rule $rule, string $today, callable $judge, callable $apply ): Verdict {
		if ( ! $rule->is_active() ) {
			return new Verdict( $rule, Verdict::INACTIVE );
		}

		$when = $rule->when( $today );

		if ( '' !== $when ) {
			return new Verdict( $rule, Schedule::ENDED === $when ? Verdict::ENDED : Verdict::SCHEDULED );
		}

		$checks = [];

		if ( $rule->has_conditions() ) {
			[ $met, $checks ] = $judge( $rule );

			if ( ! $met ) {
				return new Verdict( $rule, Verdict::NOT_MATCHED, [], $checks );
			}
		}

		$effects = $apply( $rule );

		if ( is_string( $effects ) ) {
			return new Verdict( $rule, $effects, [], $checks );
		}

		return new Verdict( $rule, [] === $effects ? Verdict::NOTHING : Verdict::APPLIED, array_values( $effects ), $checks );
	}
}
