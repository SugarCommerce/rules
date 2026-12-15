<?php
/**
 * Reading stored values.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Schedule;
use SugarCommerce\Rules\Tests\Support\Prize;
use SugarCommerce\Rules\Values;

/**
 * Values, Schedule and the core fields.
 */
final class ValuesTest extends TestCase {

	public function test_ids_come_from_json_arrays_and_comma_lists(): void {
		$this->assertSame( [ 3, 4 ], Values::ids( '[3,"4",0,3]' ) );
		$this->assertSame( [ 5, 6 ], Values::ids( '5, 6' ) );
		$this->assertSame( [ 7 ], Values::ids( [ '7', -1, 'x' ] ) );
		$this->assertSame( [], Values::ids( null ) );
	}

	public function test_groups_keep_only_groups_with_conditions(): void {
		$json = '[{"rules":[{"condition":"total"},"junk"]},{"rules":[]},"x"]';

		$this->assertSame( [ [ 'rules' => [ [ 'condition' => 'total' ] ] ] ], Values::groups( $json ) );
		$this->assertSame( [], Values::groups( 'not json' ) );
	}

	public function test_a_day_is_read_from_a_datetime_and_the_zero_date_is_none(): void {
		$this->assertSame( '2026-12-01', Values::day( '2026-12-01 00:00:00' ) );
		$this->assertNull( Values::day( '0000-00-00' ) );
		$this->assertNull( Values::day( '' ) );
		$this->assertNull( Values::day( 20261201 ) );
	}

	public function test_status_choice_and_flag(): void {
		$this->assertSame( Rule::ACTIVE, Values::status( 'whatever' ) );
		$this->assertSame( Rule::INACTIVE, Values::status( 'inactive' ) );
		$this->assertSame( 'b', Values::choice( 'b', [ 'a', 'b' ] ) );
		$this->assertNull( Values::choice( [ 'b' ], [ 'a', 'b' ] ) );

		foreach ( [ true, 1, '1', 'yes', ' TRUE ', 'on' ] as $yes ) {
			$this->assertTrue( Values::flag( $yes ), var_export( $yes, true ) );
		}

		foreach ( [ false, 0, '0', 'no', '', null, 2 ] as $no ) {
			$this->assertFalse( Values::flag( $no ), var_export( $no, true ) );
		}
	}

	public function test_both_ends_of_a_schedule_count(): void {
		$this->assertSame( Schedule::SCHEDULED, Schedule::when( '2026-12-10', '2026-12-20', '2026-12-09' ) );
		$this->assertSame( '', Schedule::when( '2026-12-10', '2026-12-20', '2026-12-10' ) );
		$this->assertSame( '', Schedule::when( '2026-12-10', '2026-12-20', '2026-12-20' ) );
		$this->assertSame( Schedule::ENDED, Schedule::when( '2026-12-10', '2026-12-20', '2026-12-21' ) );
		$this->assertSame( '', Schedule::when( null, null, '1999-01-01' ) );
	}

	public function test_the_core_fields_read_the_rules_own_properties(): void {
		$rule = Prize::from_row(
			(object) [
				'id'         => '7',
				'name'       => 'Gold',
				'status'     => 'inactive',
				'priority'   => '3',
				'date_end'   => '2027-01-31',
				'conditions' => '[{"rules":[{"condition":"total"}]}]',
			]
		);

		$this->assertSame( [ 7, 'Gold', Rule::INACTIVE, 3 ], [ $rule->get_id(), $rule->get_name(), $rule->get_status(), $rule->get_priority() ] );
		$this->assertFalse( $rule->is_active() );
		$this->assertFalse( $rule->get_active() );
		$this->assertTrue( $rule->has_conditions() );
		$this->assertNull( $rule->get_date_start() );
		$this->assertSame( '2027-01-31', $rule->get_date_end() );
		$this->assertSame( Schedule::ENDED, $rule->when( '2027-02-01' ) );
		$this->assertEquals( $rule, Prize::from_row( $rule->to_array() ) );
	}
}
