<?php
/**
 * The test rule type's service.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Support;

use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\Rules\Ruleset;
use SugarCommerce\Rules\Store;
use SugarCommerce\Rules\Stores\MemoryStore;
use SugarCommerce\Rules\Values;
use WP_Error;

/**
 * Prizes, in memory, built from a small condition set.
 */
final class Prizes extends Ruleset {

	public const int LIMIT = 5;

	public const string SET = 'rules_test_prizes';

	/**
	 * The store, made fresh by reset().
	 *
	 * @var MemoryStore|null
	 */
	public static ?MemoryStore $store = null;

	/**
	 * A fresh, empty store.
	 *
	 * @return MemoryStore
	 */
	public static function reset(): MemoryStore {
		self::$store = new MemoryStore();
		self::flush();

		return self::$store;
	}

	/**
	 * The store.
	 *
	 * @return Store
	 */
	protected static function store(): Store {
		return self::$store ??= new MemoryStore();
	}

	/**
	 * The rule class.
	 *
	 * @return string
	 */
	protected static function rule_class(): string {
		return Prize::class;
	}

	/**
	 * Error codes' prefix.
	 *
	 * @return string
	 */
	protected static function prefix(): string {
		return 'prizes';
	}

	/**
	 * Its own fields.
	 *
	 * @param array    $merged The fields.
	 * @param WP_Error $errors Refusals.
	 *
	 * @return array
	 */
	protected static function fields( array $merged, WP_Error $errors ): array {
		$points = (int) ( $merged['points'] ?? 0 );

		if ( $points <= 0 ) {
			$errors->add( 'points', 'Give it some points.' );
		}

		return [
			'points'   => $points,
			'tier'     => (string) ( $merged['tier'] ?? '' ),
			'products' => Values::ids( $merged['products'] ?? [] ),
		];
	}

	/**
	 * Its choice: gold or silver.
	 *
	 * @param array $merged The fields.
	 *
	 * @return bool
	 */
	protected static function choices_valid( array $merged ): bool {
		return null !== Values::choice( $merged['tier'] ?? '', [ 'gold', 'silver' ] );
	}

	/**
	 * Its list column.
	 *
	 * @return string[]
	 */
	protected static function lists(): array {
		return [ 'products' ];
	}

	/**
	 * The condition set.
	 *
	 * @return string
	 */
	public static function condition_set(): string {
		return self::SET;
	}

	/**
	 * Register the set: a total, and a weekday.
	 *
	 * @return void
	 */
	public static function register_conditions(): void {
		if ( null !== Registry::get_set( self::SET ) ) {
			return;
		}

		Conditions::register(
			self::SET,
			[
				'post_type'  => false,
				'conditions' => [
					'total'   => [
						'label'         => 'Total',
						'type'          => 'number',
						'compare_value' => static fn( array $args ) => $args['total'] ?? null,
						'required_args' => [ 'total' ],
					],
					'country' => [
						'label'         => 'Country',
						'group'         => 'Shipping address',
						'type'          => 'text',
						'compare_value' => static fn( array $args ) => $args['country'] ?? null,
						'required_args' => [ 'country' ],
					],
					'billing_country' => [
						'label'         => 'Country',
						'group'         => 'Billing address',
						'type'          => 'text',
						'compare_value' => static fn( array $args ) => $args['billing_country'] ?? null,
						'required_args' => [ 'billing_country' ],
					],
				],
			]
		);
	}

	/**
	 * Its own words.
	 *
	 * @return array<string, string>
	 */
	protected static function own_words(): array {
		return [
			'name_required' => 'Name the prize.',
			'always'        => 'Every order',
		];
	}
}
