<?php
/**
 * Where a plugin keeps its rules.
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
 * The plugin's own table, behind five calls. The service reads every rule
 * in one call a request and writes one row at a time; nothing here knows a
 * column the plugin added.
 *
 * Stores\FunctionStore maps these onto the functions sugarcommerce/schema
 * generates for a table; Stores\MemoryStore keeps rules in memory, for a
 * test or a prototype.
 *
 * @since 1.0.0
 */
interface Store {

	/**
	 * Whether the table is there to read.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function installed(): bool;

	/**
	 * Every row, `priority` ascending, at most $limit of them.
	 *
	 * @param int $limit The most to read.
	 *
	 * @return array<int, object|array>
	 * @since 1.0.0
	 */
	public function rows( int $limit ): array;

	/**
	 * Add a row.
	 *
	 * @param array<string, mixed> $data Its columns.
	 *
	 * @return int The new id; 0 when it was not added.
	 * @since 1.0.0
	 */
	public function add( array $data ): int;

	/**
	 * Change a row.
	 *
	 * @param int                  $id   The row.
	 * @param array<string, mixed> $data The columns to change.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function update( int $id, array $data ): bool;

	/**
	 * Remove a row.
	 *
	 * @param int $id The row.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function delete( int $id ): bool;
}
