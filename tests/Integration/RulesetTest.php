<?php
/**
 * The service, against a store in memory.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Tests\Support\Prize;
use SugarCommerce\Rules\Tests\Support\Prizes;
use SugarCommerce\Rules\Verdict;
use WP_UnitTestCase;

/**
 * Ruleset.
 */
final class RulesetTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		Prizes::reset();
	}

	/**
	 * Save a prize, failing the test if it is refused.
	 *
	 * @param array $fields Fields.
	 *
	 * @return int
	 */
	private function add( array $fields = [] ): int {
		$id = Prizes::save( array_merge( [ 'name' => 'Prize', 'points' => 10 ], $fields ) );

		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );

		return $id;
	}

	/**
	 * One condition, as the builder saves it.
	 *
	 * @param string $condition Its id.
	 * @param string $operator  Its operator.
	 * @param mixed  $value     Its value.
	 *
	 * @return array
	 */
	private function when( string $condition, string $operator, $value ): array {
		return [
			[
				'rules' => [
					[
						'condition' => $condition,
						'operator'  => $operator,
						'value'     => $value,
					],
				],
			],
		];
	}

	public function test_a_rule_is_saved_cleaned_and_read_back(): void {
		$id   = $this->add(
			[
				'name'        => '  <b>Gold</b> prize ',
				'description' => 'For <strong>big</strong> orders<script>x</script>',
				'tier'        => 'gold',
				'products'    => '4,5',
				'date_start'  => '2026-12-01',
				'date_end'    => '',
				'conditions'  => $this->when( 'total', '>=', 100 ),
				'ignored'     => 'not a field',
			]
		);
		$rule = Prizes::get( $id );

		$this->assertInstanceOf( Prize::class, $rule );
		$this->assertSame( 'Gold prize', $rule->name );
		$this->assertSame( 'For <strong>big</strong> orders', $rule->description );
		$this->assertSame( [ 'gold', [ 4, 5 ] ], [ $rule->tier, $rule->products ] );
		$this->assertSame( '2026-12-01', $rule->date_start );
		$this->assertNull( $rule->date_end );
		$this->assertSame( 'total', $rule->conditions[0]['rules'][0]['condition'] );
		$this->assertSame( 0, $rule->priority );
	}

	public function test_a_bad_rule_is_refused_naming_the_first_field(): void {
		$cases = [
			[ [ 'name' => '' ], 'name', 'Name the prize.' ],
			[ [ 'points' => 0 ], 'points', 'Give it some points.' ],
			[ [ 'date_start' => '2027-02-30' ], 'date_start', '' ],
			[ [ 'date_start' => '2027-02-01', 'date_end' => '2027-01-01' ], 'date_end', '' ],
			[ [ 'conditions' => $this->when( 'no_such', 'any', [ 1 ] ) ], 'conditions', 'The conditions were not saved. Group 1: There is no condition called "no_such". It may belong to an add-on that is switched off.' ],
			[ [ 'conditions' => $this->when( 'total', 'roughly', 5 ) ], 'conditions', 'The conditions were not saved. Group 1: "Total" cannot be compared with "roughly".' ],
			[ [ 'conditions' => $this->when( 'total', '>=', 'lots' ) ], 'conditions', 'The conditions were not saved. Group 1: "Total" needs a value it can compare.' ],
			[ [ 'status' => 'paused' ], 'status', '' ],
			[ [ 'tier' => 'bronze' ], 'status', '' ],
			[ [ 'name' => '', 'points' => 0, 'tier' => 'bronze' ], 'name', '' ],
		];

		foreach ( $cases as [ $fields, $field, $message ] ) {
			$saved = Prizes::save( array_merge( [ 'name' => 'Prize', 'points' => 10 ], $fields ) );

			$this->assertWPError( $saved, wp_json_encode( $fields ) );
			$this->assertSame( 'prizes_invalid', $saved->get_error_code() );
			$this->assertSame( $field, $saved->get_error_data()['field'], wp_json_encode( $fields ) );
			$this->assertSame( 400, $saved->get_error_data()['status'] );

			if ( '' !== $message ) {
				$this->assertSame( $message, $saved->get_error_message() );
			}
		}

		$this->assertSame( [], Prizes::all() );
	}

	/**
	 * Conditions in a shape that is not the builder's: each looks like
	 * "total is at least 100" to whoever sent it, and holds no group.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function conditions_of_another_shape(): array {
		$one = [
			'condition' => 'total',
			'operator'  => '>=',
			'value'     => 100,
		];

		return [
			'a flat list'                => [ [ $one ] ],
			'groups as plain lists'      => [ [ [ $one ] ] ],
			'one group, not in a list'   => [ [ 'rules' => [ $one ] ] ],
			'rules that are not a list'  => [ [ [ 'rules' => 'total >= 100' ] ] ],
			'one rule, not in a list'    => [ [ [ 'rules' => $one ] ] ],
			'other names for the fields' => [ [ [ 'rules' => [ [ 'field' => 'total', 'op' => '>=', 'value' => 100 ] ] ] ] ],
			'a good group beside a bad'  => [ [ [ 'rules' => [ $one ] ], $one ] ],
			'words'                      => [ 'total >= 100' ],
			'JSON of a flat list'        => [ (string) wp_json_encode( [ $one ] ) ],
		];
	}

	/**
	 * Refused: none is a rule that applies to every sale.
	 *
	 * @param mixed $conditions What was sent.
	 */
	#[DataProvider( 'conditions_of_another_shape' )]
	public function test_conditions_of_another_shape_are_refused_not_read_as_none( mixed $conditions ): void {
		$saved = Prizes::save( [ 'name' => 'Prize', 'points' => 10, 'conditions' => $conditions ] );

		$this->assertWPError( $saved, 'Read as none, the rule would apply to every sale.' );
		$this->assertSame( 'prizes_invalid', $saved->get_error_code() );
		$this->assertSame( 'conditions', $saved->get_error_data()['field'] );
		$this->assertSame( 400, $saved->get_error_data()['status'] );
		$this->assertSame( [], Prizes::all() );

		$id = $this->add( [ 'conditions' => $this->when( 'total', '>=', 100 ) ] );

		$this->assertWPError( Prizes::save( [ 'conditions' => $conditions ], $id ), 'Nor on a change.' );
		$this->assertCount( 1, Prizes::get( $id )->conditions );
	}

	public function test_no_conditions_are_still_none(): void {
		foreach ( [ null, '', ' ', [], '[]', [ [] ], [ [ 'rules' => [] ] ], [ 'g1' => [ 'rules' => [ 'r1' => [ 'condition' => '' ] ] ] ] ] as $none ) {
			$id = $this->add( [ 'conditions' => $none ] );

			$this->assertSame( [], Prizes::get( $id )->conditions, (string) wp_json_encode( $none ) );
			Prizes::reset();
		}
	}

	public function test_an_update_writes_only_what_changed(): void {
		$id    = $this->add( [ 'tier' => 'gold', 'products' => [ 1 ] ] );
		$store = Prizes::$store;

		$this->assertSame( $id, Prizes::save( [ 'name' => 'Renamed' ], $id ) );
		$this->assertSame( $id, Prizes::save( [ 'name' => 'Renamed', 'products' => '1' ], $id ), 'Nothing new is not a failure.' );

		$rule = Prizes::get( $id );

		$this->assertSame( [ 'Renamed', 'gold', [ 1 ] ], [ $rule->name, $rule->tier, $rule->products ] );
		$this->assertSame( 'prizes_not_found', Prizes::save( [ 'name' => 'x' ], 999 )->get_error_code() );
		$this->assertSame( 404, Prizes::save( [ 'name' => 'x' ], 999 )->get_error_data()['status'] );
		$this->assertNotNull( $store );
	}

	public function test_every_rule_is_one_read_a_request(): void {
		$this->add();
		$this->add();
		Prizes::flush();

		$reads = Prizes::$store->reads;

		Prizes::all();
		Prizes::active();
		Prizes::get( 1 );
		Prizes::find( [ 'search' => 'x' ] );
		Prizes::export();

		$this->assertSame( $reads + 1, Prizes::$store->reads );
	}

	public function test_there_can_be_only_so_many(): void {
		for ( $i = 0; $i < Prizes::LIMIT; $i++ ) {
			$this->add();
		}

		$this->assertSame( 'prizes_too_many', Prizes::save( [ 'name' => 'One more', 'points' => 1 ] )->get_error_code() );
	}

	public function test_new_rules_go_last_copies_sit_under_and_reorder_puts_them_in_order(): void {
		$a = $this->add( [ 'name' => 'A' ] );
		$b = $this->add( [ 'name' => 'B' ] );
		$c = $this->add( [ 'name' => 'C' ] );

		$ids = static fn(): array => array_map( static fn( Rule $r ): int => $r->get_id(), Prizes::all() );

		$this->assertSame( [ $a, $b, $c ], $ids() );

		$copy = Prizes::duplicate( $a );

		$this->assertSame( [ $a, $copy, $b, $c ], $ids() );
		$this->assertSame( 'A (copy)', Prizes::get( $copy )->name );
		$this->assertFalse( Prizes::get( $copy )->is_active() );

		$this->assertTrue( Prizes::reorder( [ $c, 999, $a ] ) );
		$this->assertSame( [ $c, $a, $copy, $b ], $ids(), 'Unknown ids are ignored, the rest keep their order after.' );
		$this->assertSame( [ 0, 1, 2, 3 ], array_map( static fn( Rule $r ): int => $r->get_priority(), Prizes::all() ) );
	}

	public function test_a_rule_is_switched_and_removed(): void {
		$id = $this->add();

		$this->assertTrue( Prizes::set_status( $id, Rule::INACTIVE ) );
		$this->assertSame( [], Prizes::active() );
		$this->assertSame( 'prizes_invalid_status', Prizes::set_status( $id, 'paused' )->get_error_code() );
		$this->assertTrue( Prizes::delete( $id ) );
		$this->assertNull( Prizes::get( $id ) );
		$this->assertWPError( Prizes::delete( $id ) );
		$this->assertWPError( Prizes::duplicate( $id ) );
	}

	public function test_find_narrows_by_status_and_words(): void {
		$this->add( [ 'name' => 'Big spender' ] );
		$this->add( [ 'name' => 'Loyalty', 'description' => 'For returning customers', 'status' => 'inactive' ] );

		$this->assertCount( 1, Prizes::find( [ 'status' => 'inactive' ] ) );
		$this->assertSame( 'Loyalty', Prizes::find( [ 'search' => 'RETURNING' ] )[0]->name );
		$this->assertCount( 2, Prizes::find() );
	}

	public function test_the_export_reads_back_through_the_import(): void {
		$id = $this->add(
			[
				'name'       => '=HYPERLINK("x")',
				'products'   => [ 3, 4 ],
				'conditions' => $this->when( 'total', '>=', 3 ),
			]
		);

		$rows    = Prizes::export( true );
		$columns = array_shift( $rows );
		$row     = array_combine( $columns, $rows[0] );

		$this->assertSame( Prizes::columns(), $columns );
		$this->assertSame( (string) $id, $row['id'] );
		$this->assertSame( "'=HYPERLINK(\"x\")", $row['name'], 'Guarded for a spreadsheet.' );
		$this->assertSame( '[3,4]', $row['products'] );

		$this->assertSame( 'updated', Prizes::import( $row ) );

		$row['id']       = '';
		$row['products'] = '7, 8';
		$this->assertSame( 'created', Prizes::import( $row ) );

		$rules = Prizes::all();

		$this->assertCount( 2, $rules );
		$this->assertSame( '=HYPERLINK("x")', $rules[1]->name );
		$this->assertSame( [ 7, 8 ], $rules[1]->products );
		$this->assertSame( $rules[0]->conditions, $rules[1]->conditions );
		$this->assertWPError( Prizes::import( [ 'name' => '' ] ) );
	}

	public function test_conditions_are_judged_each_with_its_answer(): void {
		$rule = Prizes::get(
			$this->add(
				[
					'conditions' => [
						[ 'rules' => [ [ 'condition' => 'total', 'operator' => '>=', 'value' => 100 ] ] ],
						[ 'rules' => [ [ 'condition' => 'country', 'operator' => '==', 'value' => 'GB' ] ] ],
					],
				]
			)
		);

		[ $met, $checks ] = Prizes::judge( $rule, [ 'total' => 150 ] );

		$this->assertTrue( $met );
		$this->assertSame( [ 1, 'Total', true ], [ $checks[0]['group'], $checks[0]['label'], $checks[0]['met'] ] );
		$this->assertSame( 2, $checks[1]['group'] );
		$this->assertNull( $checks[1]['met'], 'Nothing to read yet: not known.' );

		$this->assertFalse( Prizes::judge( $rule, [ 'total' => 50 ] )[0] );
		$this->assertSame( [ true, [] ], Prizes::judge( Prizes::blank(), [] ) );
	}

	public function test_rules_and_verdicts_in_words(): void {
		$always  = Prizes::get( $this->add() );
		$guarded = Prizes::get( $this->add( [ 'conditions' => $this->when( 'total', '>=', 1 ), 'date_start' => '2999-01-01' ] ) );

		$this->assertSame( 'Every order', Prizes::describe_conditions( $always ), 'The rule type\'s own word.' );
		$this->assertSame( 'Total', Prizes::describe_conditions( $guarded ) );

		$addressed = Prizes::get( $this->add( [ 'conditions' => $this->when( 'country', '==', 'GB' ) ] ) );

		$this->assertSame( 'Shipping Address: Country', Prizes::describe_conditions( $addressed ), 'Two conditions share the label.' );
		$this->assertSame( 'Shipping Address: Country', Prizes::judge( $addressed, [] )[1][0]['label'] );
		$this->assertSame( 'Always', Prizes::describe_dates( $always ) );
		$this->assertStringStartsWith( 'From ', Prizes::describe_dates( $guarded ) );
		$this->assertSame( 'Active', Prizes::describe_state( $always ) );
		$this->assertSame( 'Scheduled', Prizes::describe_state( $guarded ) );

		$this->assertSame( 'Applied: it has no conditions, so it always applies.', Prizes::reason( new Verdict( $always, Verdict::APPLIED ) ) );
		$this->assertSame( 'Applied: its conditions match.', Prizes::reason( new Verdict( $guarded, Verdict::APPLIED ) ) );
		$this->assertSame( 'Applied, and held back to its limit.', Prizes::reason( new Verdict( $guarded, Verdict::APPLIED, [], [], true ) ) );
		$this->assertSame( 'Not applied: it is switched off.', Prizes::reason( new Verdict( $always, Verdict::INACTIVE ) ) );
		$this->assertSame( '', Prizes::reason( new Verdict( $always, 'a_result_of_its_own' ) ) );
	}

	/**
	 * The regression: a group whose only condition could not be kept was
	 * dropped, the rule saved with no conditions, and a rule with no
	 * conditions applies every time. The save is refused instead -- through
	 * save() and through an imported row -- and what was stored stays.
	 */
	public function test_a_condition_that_cannot_be_kept_refuses_the_save(): void {
		$id = $this->add( [ 'conditions' => $this->when( 'total', '>=', 100 ) ] );

		$groups = array_merge( $this->when( 'country', '==', 'GB' ), $this->when( 'total', 'roughly', 5 ) );

		$this->assertSame( 'prizes_invalid', Prizes::save( [ 'conditions' => $groups ], $id )->get_error_code() );
		$this->assertWPError( Prizes::save( [ 'name' => 'New', 'points' => 1, 'conditions' => $this->when( 'total', 'roughly', 5 ) ] ) );
		$this->assertCount( 1, Prizes::all() );
		$this->assertSame( '>=', Prizes::get( $id )->conditions[0]['rules'][0]['operator'] );

		$row = array_combine( Prizes::columns(), Prizes::export()[1] );

		$row['conditions'] = (string) wp_json_encode( $groups );
		$refused           = Prizes::import( $row );

		$this->assertWPError( $refused );
		$this->assertStringContainsString( 'Group 2', $refused->get_error_message() );

		$row['id']         = '';
		$row['conditions'] = '{not json';
		$refused           = Prizes::import( $row );

		$this->assertWPError( $refused );
		$this->assertSame( 'conditions', $refused->get_error_data()['field'] );
		$this->assertCount( 1, Prizes::all() );
		$this->assertTrue( Prizes::get( $id )->has_conditions() );

		// Empty rows from the builder are no conditions, and no refusal.
		$blank = [ [ 'rules' => [ [ 'condition' => '' ] ] ] ];
		$this->assertSame( $id, Prizes::save( [ 'conditions' => array_merge( $blank, $this->when( 'total', '>=', 50 ) ) ], $id ) );
		$this->assertCount( 1, Prizes::get( $id )->conditions );
	}

	/**
	 * A stored condition the set no longer offers -- an add-on's, after the
	 * add-on is switched off -- makes its group not match.
	 */
	public function test_a_stored_condition_the_set_lacks_does_not_match(): void {
		$rule = Prize::from_row(
			[
				'name'       => 'Stored',
				'status'     => Rule::ACTIVE,
				'conditions' => [
					[
						'rules' => [
							[ 'condition' => 'total', 'operator' => '>=', 'value' => 10 ],
							[ 'condition' => 'booking_type', 'operator' => '==', 'value' => 'class' ],
						],
					],
				],
			]
		);

		[ $met, $checks ] = Prizes::judge( $rule, [ 'total' => 150 ] );

		$this->assertFalse( $met );
		$this->assertFalse( $checks[1]['met'] );
	}
}
