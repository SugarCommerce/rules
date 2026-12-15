<?php
/**
 * What a rule is to the service, the engine and the screens.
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
 * A plugin's rule class: its own fields as typed, read-only properties, and
 * these -- the fields every rule has -- through Traits\CoreFields.
 *
 * Every rule has a name, a note, a status (on or off), a place in the
 * owner's order, an optional first and last day, and condition groups as
 * sugarcommerce/conditions saves them. What it does when it applies is the
 * plugin's: an amount, a rate, a reward, a message.
 *
 * @since 1.0.0
 */
interface Rule {

	/**
	 * Switched on.
	 *
	 * @since 1.0.0
	 */
	public const string ACTIVE = 'active';

	/**
	 * Switched off.
	 *
	 * @since 1.0.0
	 */
	public const string INACTIVE = 'inactive';

	/**
	 * A rule from a stored row, or from anything with the same fields.
	 *
	 * Called with an empty array for a blank rule: every field at its
	 * default, which is what a new rule starts from and what names the
	 * columns of the export.
	 *
	 * @param object|array $row A row, or the rule's own to_array().
	 *
	 * @return static
	 * @since 1.0.0
	 */
	public static function from_row( object|array $row ): static;

	/**
	 * Every field as plain values, by name: what the API hands out, the
	 * export writes and Ruleset::save() takes back.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public function to_array(): array;

	/**
	 * The stored id; 0 for a rule not saved.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function get_id(): int;

	/**
	 * Its name.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_name(): string;

	/**
	 * Its note.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_description(): string;

	/**
	 * ACTIVE or INACTIVE.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_status(): string;

	/**
	 * Its place in the list, the first being 0.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function get_priority(): int;

	/**
	 * The first day it applies, `Y-m-d`, or null for none.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public function get_date_start(): ?string;

	/**
	 * The last day it applies, `Y-m-d`, or null for none.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public function get_date_end(): ?string;

	/**
	 * Its condition groups, each holding at least one condition.
	 *
	 * @return array<int, array{rules: array}>
	 * @since 1.0.0
	 */
	public function get_conditions(): array;

	/**
	 * Whether it is switched on.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function is_active(): bool;

	/**
	 * Whether it is switched on: what a list's switch reads.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function get_active(): bool;

	/**
	 * Whether it has conditions, or applies every time.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_conditions(): bool;

	/**
	 * Whether it applies on a day: '' when it does, Schedule::SCHEDULED
	 * before it starts, Schedule::ENDED after it ends.
	 *
	 * @param string $today `Y-m-d` on the site's calendar.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function when( string $today ): string;
}
