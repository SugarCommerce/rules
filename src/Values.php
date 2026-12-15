<?php
/**
 * Reading stored and typed values back as what they mean.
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
 * What a rule's from_row() and the service's checks read a column with: a
 * table keeps strings and JSON, an import keeps whatever a spreadsheet
 * wrote, and a form keeps what was typed. No WordPress in here.
 *
 * @since 1.0.0
 */
final class Values {

	/**
	 * A list of ids from a JSON list, an array or a comma list: positive,
	 * each once, in the order given.
	 *
	 * @param mixed $value Stored or typed value.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public static function ids( mixed $value ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		$ids = array_filter( array_map( 'intval', $value ), static fn( int $id ): bool => $id > 0 );

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Condition groups that hold at least one condition, from JSON or an
	 * array, as sugarcommerce/conditions' builder saves them.
	 *
	 * @param mixed $value Stored value.
	 *
	 * @return array<int, array{rules: array}>
	 * @since 1.0.0
	 */
	public static function groups( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		$groups = [];

		foreach ( $value as $group ) {
			if ( is_array( $group ) && ! empty( $group['rules'] ) && is_array( $group['rules'] ) ) {
				$groups[] = [ 'rules' => array_values( array_filter( $group['rules'], 'is_array' ) ) ];
			}
		}

		return $groups;
	}

	/**
	 * A stored day, or null for none: `Y-m-d` from a day or a datetime;
	 * empty, junk and the zero date are none.
	 *
	 * @param mixed $value Stored value.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public static function day( mixed $value ): ?string {
		$day = is_string( $value ) ? substr( trim( $value ), 0, 10 ) : '';

		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) && '0000-00-00' !== $day ? $day : null;
	}

	/**
	 * A stored status: anything but Rule::INACTIVE is on.
	 *
	 * @param mixed $value Stored value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function status( mixed $value ): string {
		return Rule::INACTIVE === $value ? Rule::INACTIVE : Rule::ACTIVE;
	}

	/**
	 * One of a list, or null.
	 *
	 * @param mixed    $value   What was given.
	 * @param string[] $allowed The choices.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public static function choice( mixed $value, array $allowed ): ?string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return in_array( $value, $allowed, true ) ? $value : null;
	}

	/**
	 * A yes or no, as a form, an import or an API sends one.
	 *
	 * @param mixed $value What was given.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function flag( mixed $value ): bool {
		return in_array( is_string( $value ) ? strtolower( trim( $value ) ) : $value, [ true, 1, '1', 'yes', 'true', 'on' ], true );
	}
}
