<?php
/**
 * Putting a plugin's own fields among the common ones.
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
 * A rule's fields read the same way everywhere -- the name, note and status
 * first, the plugin's own, then the dates and the conditions -- in the
 * abilities' input and anywhere else a plugin lists them.
 *
 * @since 1.0.0
 */
final class Layout {

	/**
	 * The plugin's entries between a head and a tail. An entry named like
	 * one of the head's or the tail's changes that one where it stands,
	 * its keys over the default's.
	 *
	 * @param array<string, array> $head The common entries that come first.
	 * @param array<string, array> $own  The plugin's.
	 * @param array<string, array> $tail The common entries that come last.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function around( array $head, array $own, array $tail ): array {
		return array_merge( self::over( $head, $own ), array_diff_key( $own, $head, $tail ), self::over( $tail, $own ) );
	}

	/**
	 * Common entries, each with the plugin's keys for it over its own.
	 *
	 * @param array<string, array> $common The common entries.
	 * @param array<string, array> $own    The plugin's.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	private static function over( array $common, array $own ): array {
		foreach ( $common as $key => $entry ) {
			if ( isset( $own[ $key ] ) ) {
				$common[ $key ] = array_merge( $entry, (array) $own[ $key ] );
			}
		}

		return $common;
	}
}
