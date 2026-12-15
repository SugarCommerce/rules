<?php
/**
 * Rules kept in memory.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Stores;

use SugarCommerce\Rules\Store;

/**
 * A store with no table: rows in an array for the length of the request.
 * For a plugin's tests and for trying a rule type out before its table
 * exists. It counts its reads, so a test can hold the service to one.
 *
 * @since 1.0.0
 */
final class MemoryStore implements Store {

	/**
	 * The rows, by id.
	 *
	 * @since 1.0.0
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * The next id.
	 *
	 * @since 1.0.0
	 */
	private int $next = 1;

	/**
	 * How many times every row was read.
	 *
	 * @since 1.0.0
	 */
	public int $reads = 0;

	/**
	 * Always there.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function installed(): bool {
		return true;
	}

	/**
	 * Every row, by priority and then id.
	 *
	 * @param int $limit The most to read.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.0.0
	 */
	public function rows( int $limit ): array {
		++$this->reads;

		$rows = array_values( $this->rows );

		usort( $rows, static fn( array $a, array $b ): int => [ (int) ( $a['priority'] ?? 0 ), $a['id'] ] <=> [ (int) ( $b['priority'] ?? 0 ), $b['id'] ] );

		return array_slice( $rows, 0, max( 0, $limit ) );
	}

	/**
	 * Add a row.
	 *
	 * @param array<string, mixed> $data Its columns.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function add( array $data ): int {
		$id = $this->next++;

		$this->rows[ $id ] = [ 'id' => $id ] + $data;

		return $id;
	}

	/**
	 * Change a row.
	 *
	 * @param int                  $id   The row.
	 * @param array<string, mixed> $data The columns to change.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function update( int $id, array $data ): bool {
		if ( ! isset( $this->rows[ $id ] ) ) {
			return false;
		}

		$this->rows[ $id ] = array_merge( $this->rows[ $id ], $data, [ 'id' => $id ] );

		return true;
	}

	/**
	 * Remove a row.
	 *
	 * @param int $id The row.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function delete( int $id ): bool {
		if ( ! isset( $this->rows[ $id ] ) ) {
			return false;
		}

		unset( $this->rows[ $id ] );

		return true;
	}
}
