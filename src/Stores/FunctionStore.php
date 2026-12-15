<?php
/**
 * Rules in a table behind the plugin's own functions.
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
 * A store over the public functions a plugin keeps for its table, the way
 * EDD keeps edd_get_adjustments() and the rest: for a function
 * prefix `my_plugin` and an item `fee_rule`, `my_plugin_get_fee_rules()`,
 * `my_plugin_add_fee_rule()`, `my_plugin_update_fee_rule()`,
 * `my_plugin_delete_fee_rule()` and `my_plugin_tables_installed()`. Their
 * filters run as they would for any other caller.
 *
 * @since 1.0.0
 */
final class FunctionStore implements Store {

	/**
	 * For a generated table.
	 *
	 * @param string $prefix The functions' prefix, such as `my_plugin`.
	 * @param string $item   The component's singular name: `fee_rule`.
	 * @param string $items  Its plural; the singular with an `s` when left out.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		private readonly string $prefix,
		private readonly string $item,
		private readonly string $items = '',
	) {}

	/**
	 * Whether the plugin's tables are installed.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function installed(): bool {
		$installed = $this->prefix . '_tables_installed';

		return ! function_exists( $installed ) || (bool) $installed();
	}

	/**
	 * Every row, in the owner's order.
	 *
	 * @param int $limit The most to read.
	 *
	 * @return array<int, object|array>
	 * @since 1.0.0
	 */
	public function rows( int $limit ): array {
		return (array) $this->call(
			'get_' . ( '' === $this->items ? $this->item . 's' : $this->items ),
			[
				'number'  => $limit,
				'orderby' => 'priority',
				'order'   => 'ASC',
			]
		);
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
		return (int) $this->call( 'add_' . $this->item, $data );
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
		return (bool) $this->call( 'update_' . $this->item, $id, $data );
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
		return (bool) $this->call( 'delete_' . $this->item, $id );
	}

	/**
	 * Call one of the generated functions.
	 *
	 * @param string $name      Its name after the prefix.
	 * @param mixed  ...$params Its arguments.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	private function call( string $name, mixed ...$params ): mixed {
		$function = $this->prefix . '_' . $name;

		if ( ! function_exists( $function ) ) {
			throw new \LogicException( sprintf( 'The rules store needs %s(), the plugin function over its table.', $function ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a developer's message, never printed as HTML.
		}

		return $function( ...$params );
	}
}
