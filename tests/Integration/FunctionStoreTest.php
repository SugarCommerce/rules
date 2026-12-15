<?php
/**
 * The store over a generated table's functions.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Integration;

use SugarCommerce\Rules\Stores\FunctionStore;
use WP_UnitTestCase;

/**
 * FunctionStore, against stand-ins for what sugarcommerce/schema generates.
 */
final class FunctionStoreTest extends WP_UnitTestCase {

	/**
	 * What the stand-ins were asked.
	 *
	 * @var array
	 */
	public static array $calls = [];

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once dirname( __DIR__ ) . '/Support/store-functions.php';
	}

	public function test_each_call_is_the_generated_function(): void {
		self::$calls = [];

		$store = new FunctionStore( 'rules_store_test', 'prize' );

		$this->assertTrue( $store->installed() );
		$this->assertSame( [ [ 'id' => 1 ] ], $store->rows( 50 ) );
		$this->assertSame( 12, $store->add( [ 'name' => 'x' ] ) );
		$this->assertTrue( $store->update( 12, [ 'name' => 'y' ] ) );
		$this->assertFalse( $store->delete( 12 ) );

		$this->assertSame(
			[
				[ 'get_prizes', [ [ 'number' => 50, 'orderby' => 'priority', 'order' => 'ASC' ] ] ],
				[ 'add_prize', [ [ 'name' => 'x' ] ] ],
				[ 'update_prize', [ 12, [ 'name' => 'y' ] ] ],
				[ 'delete_prize', [ 12 ] ],
			],
			self::$calls
		);
	}

	public function test_a_plural_of_its_own_and_a_missing_function_says_so(): void {
		$this->assertSame( [], ( new FunctionStore( 'rules_store_test', 'prize', 'prizes_list' ) )->rows( 5 ) );
		$this->assertTrue( ( new FunctionStore( 'rules_store_nothing', 'prize' ) )->installed(), 'No installer: taken as installed.' );

		$this->expectException( \LogicException::class );
		( new FunctionStore( 'rules_store_nothing', 'prize' ) )->rows( 5 );
	}
}
