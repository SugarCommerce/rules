<?php
/**
 * A rule type for the tests: a prize of some points.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Support;

use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Traits\CoreFields;
use SugarCommerce\Rules\Values;

/**
 * The common fields, and one of its own: points.
 */
final class Prize implements Rule {

	use CoreFields;

	/**
	 * Build one.
	 *
	 * @param int         $id          Id.
	 * @param string      $name        Name.
	 * @param string      $description Note.
	 * @param string      $status      Status.
	 * @param int         $priority    Place.
	 * @param int         $points      Its own field.
	 * @param string      $tier        Its own choice: gold or silver.
	 * @param int[]       $products    Its own list.
	 * @param string|null $date_start  First day.
	 * @param string|null $date_end    Last day.
	 * @param array       $conditions  Groups.
	 */
	public function __construct(
		public readonly int $id = 0,
		public readonly string $name = '',
		public readonly string $description = '',
		public readonly string $status = self::ACTIVE,
		public readonly int $priority = 0,
		public readonly int $points = 0,
		public readonly string $tier = 'silver',
		public readonly array $products = [],
		public readonly ?string $date_start = null,
		public readonly ?string $date_end = null,
		public readonly array $conditions = [],
	) {}

	/**
	 * From a row.
	 *
	 * @param object|array $row The row.
	 *
	 * @return static
	 */
	public static function from_row( object|array $row ): static {
		$row = (array) $row;

		return new self(
			id: (int) ( $row['id'] ?? 0 ),
			name: (string) ( $row['name'] ?? '' ),
			description: (string) ( $row['description'] ?? '' ),
			status: Values::status( $row['status'] ?? '' ),
			priority: (int) ( $row['priority'] ?? 0 ),
			points: (int) ( $row['points'] ?? 0 ),
			tier: 'gold' === ( $row['tier'] ?? '' ) ? 'gold' : 'silver',
			products: Values::ids( $row['products'] ?? [] ),
			date_start: Values::day( $row['date_start'] ?? null ),
			date_end: Values::day( $row['date_end'] ?? null ),
			conditions: Values::groups( $row['conditions'] ?? [] ),
		);
	}

	/**
	 * As plain values.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return [
			'id'          => $this->id,
			'name'        => $this->name,
			'description' => $this->description,
			'status'      => $this->status,
			'priority'    => $this->priority,
			'points'      => $this->points,
			'tier'        => $this->tier,
			'products'    => $this->products,
			'date_start'  => $this->date_start,
			'date_end'    => $this->date_end,
			'conditions'  => $this->conditions,
		];
	}
}
