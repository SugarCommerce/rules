<?php
/**
 * The fields every rule has, read from the rule's own properties.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Traits;

use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Schedule;

/**
 * For a class implementing Rule with public properties named `id`, `name`,
 * `description`, `status`, `priority`, `date_start`, `date_end` and
 * `conditions`: everything the interface asks, so the class itself holds
 * only its own fields.
 *
 * @since 1.0.0
 */
trait CoreFields {

	/**
	 * The stored id.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Its name.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Its note.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Rule::ACTIVE or Rule::INACTIVE.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_status(): string {
		return $this->status;
	}

	/**
	 * Its place in the list.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function get_priority(): int {
		return $this->priority;
	}

	/**
	 * The first day it applies.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public function get_date_start(): ?string {
		return $this->date_start;
	}

	/**
	 * The last day it applies.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public function get_date_end(): ?string {
		return $this->date_end;
	}

	/**
	 * Its condition groups.
	 *
	 * @return array<int, array{rules: array}>
	 * @since 1.0.0
	 */
	public function get_conditions(): array {
		return $this->conditions;
	}

	/**
	 * Whether it is switched on.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function is_active(): bool {
		return Rule::ACTIVE === $this->status;
	}

	/**
	 * Whether it is switched on: what a list's switch reads.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function get_active(): bool {
		return $this->is_active();
	}

	/**
	 * Whether it has conditions.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_conditions(): bool {
		return [] !== $this->conditions;
	}

	/**
	 * Whether it applies on a day.
	 *
	 * Both ends count: a rule ending on the 31st applies all of the 31st.
	 *
	 * @param string $today `Y-m-d` on the site's calendar.
	 *
	 * @return string '', Schedule::SCHEDULED or Schedule::ENDED.
	 * @since 1.0.0
	 */
	public function when( string $today ): string {
		return Schedule::when( $this->date_start, $this->date_end, $today );
	}
}
