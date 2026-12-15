<?php
/**
 * What happened to one rule, and why.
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
 * One rule's answer: applied, or the reason it was not, with what it did
 * and each of its conditions' answers. A test page lists these, an ability
 * hands them to an assistant, and the plugin acts on the applied ones.
 *
 * A plugin adds results of its own as plain strings -- "none of its
 * products are in the cart" -- returned from its apply callable.
 *
 * @since 1.0.0
 */
final class Verdict {

	/**
	 * It applies.
	 *
	 * @since 1.0.0
	 */
	public const string APPLIED = 'applied';

	/**
	 * Switched off.
	 *
	 * @since 1.0.0
	 */
	public const string INACTIVE = 'inactive';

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
	 * Its conditions do not match.
	 *
	 * @since 1.0.0
	 */
	public const string NOT_MATCHED = 'not_matched';

	/**
	 * It matched, and did nothing.
	 *
	 * @since 1.0.0
	 */
	public const string NOTHING = 'nothing';

	/**
	 * It matched, and the stacking strategy chose another rule.
	 *
	 * @since 1.0.0
	 */
	public const string STACKED = 'stacked';

	/**
	 * Build a verdict.
	 *
	 * @param Rule   $rule    The rule.
	 * @param string $result  One of the constants, or a plugin's own.
	 * @param array  $effects What it did, for APPLIED: Effect objects, or numbers.
	 * @param array  $checks  Its conditions: each `group`, `label` and `met` (true, false, null).
	 * @param bool   $capped  Its effects were cut short by a limit.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		public readonly Rule $rule,
		public readonly string $result,
		public readonly array $effects = [],
		public readonly array $checks = [],
		public readonly bool $capped = false,
	) {}

	/**
	 * Whether it applies.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function applied(): bool {
		return self::APPLIED === $this->result;
	}

	/**
	 * Everything it did, added up, signed.
	 *
	 * @return int|float
	 * @since 1.0.0
	 */
	public function total(): int|float {
		$total = 0;

		foreach ( $this->effects as $effect ) {
			if ( $effect instanceof Effect ) {
				$total += $effect->amount();
			} elseif ( is_int( $effect ) || is_float( $effect ) ) {
				$total += $effect;
			}
		}

		return $total;
	}

	/**
	 * The same verdict with another result.
	 *
	 * @param string $result  The result.
	 * @param array  $effects The effects that stand.
	 * @param bool   $capped  Cut short by a limit.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function with( string $result, array $effects, bool $capped = false ): self {
		return new self( $this->rule, $result, $effects, $this->checks, $capped );
	}
}
