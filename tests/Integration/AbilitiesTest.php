<?php
/**
 * The abilities, run as WordPress would run them.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Integration;

use SugarCommerce\Rules\Abilities;
use SugarCommerce\Rules\Tests\Support\Prizes;
use WP_UnitTestCase;

/**
 * Abilities.
 */
final class AbilitiesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		Prizes::reset();
	}

	/**
	 * The definitions, the plugin's points among the common fields.
	 *
	 * @return array<string, array>
	 */
	private function definitions(): array {
		return Abilities::rules(
			Prizes::class,
			[
				'schema'   => [
					'points'      => [ 'type' => 'integer' ],
					'description' => [ 'description' => 'A note shown with the prize.' ],
				],
				'required' => [ 'points' ],
				'list'     => static fn(): array => [ 'stacking' => 'all' ],
				'words'    => [
					'missing'    => 'There is no prize with that id.',
					'list-rules' => [ 'label' => 'List prizes' ],
				],
			]
		) + Abilities::conditions( Prizes::class );
	}

	/**
	 * Run one.
	 *
	 * @param string $name  The ability.
	 * @param array  $input Its input.
	 *
	 * @return mixed
	 */
	private function run_ability( string $name, array $input = [] ) {
		return call_user_func( $this->definitions()[ $name ]['execute'], $input );
	}

	public function test_every_rule_type_has_the_same_abilities(): void {
		$definitions = $this->definitions();

		$this->assertSame(
			[ 'list-rules', 'get-rule', 'create-rule', 'update-rule', 'set-rule-status', 'duplicate-rule', 'reorder-rules', 'delete-rule', 'list-conditions', 'search-condition-values' ],
			array_keys( $definitions )
		);
		$this->assertSame( 'List prizes', $definitions['list-rules']['label'] );
		$this->assertNotSame( '', $definitions['list-rules']['description'], 'Its description is the default.' );
		$this->assertSame( [ 'label', 'description', 'kind' ], array_slice( array_keys( $definitions['get-rule'] ), 0, 3 ) );
		$this->assertSame( [ 'name', 'points' ], $definitions['create-rule']['required'] );
		$this->assertSame( 'destroy', $definitions['delete-rule']['kind'] );
	}

	public function test_the_input_has_the_plugins_fields_between_the_common_ones(): void {
		$input = $this->definitions()['update-rule']['input'];

		$this->assertSame( [ 'id', 'name', 'description', 'status', 'points', 'date_start', 'date_end', 'conditions' ], array_keys( $input ) );
		$this->assertSame( [ 'type' => 'string', 'description' => 'A note shown with the prize.' ], $input['description'] );
		$this->assertSame( [ 'string', 'null' ], $input['date_end']['type'] );
	}

	public function test_a_rule_goes_round_every_ability(): void {
		$created = $this->run_ability( 'create-rule', [ 'name' => 'Gold', 'points' => 5 ] );

		$this->assertSame( 'Gold', $created['name'] );
		$this->assertSame( 'Gold', $created['summary']['name'] );
		$this->assertSame( 1, $created['summary']['position'] );

		$id = $created['id'];

		$this->assertSame( 9, $this->run_ability( 'update-rule', [ 'id' => $id, 'points' => 9 ] )['points'] );
		$this->assertSame( 'inactive', $this->run_ability( 'set-rule-status', [ 'id' => $id, 'status' => 'inactive' ] )['status'] );

		$copy = $this->run_ability( 'duplicate-rule', [ 'id' => $id ] );

		$this->assertSame( 'Gold (copy)', $copy['name'] );
		$this->assertSame( [ 'order' => [ $copy['id'], $id ] ], $this->run_ability( 'reorder-rules', [ 'ids' => [ $copy['id'] ] ] ) );

		$list = $this->run_ability( 'list-rules', [ 'status' => 'inactive' ] );

		$this->assertSame( [ 'stacking', 'total', 'rules' ], array_keys( $list ) );
		$this->assertSame( 2, $list['total'] );
		$this->assertSame( 'Off', $list['rules'][0]['state'] );

		$this->assertSame( [ 'deleted' => true, 'id' => $id ], $this->run_ability( 'delete-rule', [ 'id' => $id ] ) );

		$missing = $this->run_ability( 'get-rule', [ 'id' => $id ] );

		$this->assertSame( 'prizes_not_found', $missing->get_error_code() );
		$this->assertSame( 'There is no prize with that id.', $missing->get_error_message() );
		$this->assertSame( 'prizes_invalid', $this->run_ability( 'create-rule', [ 'name' => 'No points' ] )->get_error_code() );
	}

	public function test_a_condition_that_cannot_be_kept_is_refused(): void {
		$refused = $this->run_ability(
			'create-rule',
			[
				'name'       => 'Gold',
				'points'     => 5,
				'conditions' => [ [ 'rules' => [ [ 'condition' => 'total', 'operator' => 'roughly', 'value' => 5 ] ] ] ],
			]
		);

		$this->assertWPError( $refused );
		$this->assertSame( 400, $refused->get_error_data()['status'] );
		$this->assertSame( 'conditions', $refused->get_error_data()['field'] );
		$this->assertStringContainsString( '"Total" cannot be compared with "roughly"', $refused->get_error_message() );
		$this->assertSame( [], Prizes::all() );
	}

	public function test_list_conditions_reads_the_set(): void {
		$conditions = $this->run_ability( 'list-conditions' )['conditions'];

		$this->assertSame( [ 'total', 'country', 'billing_country' ], array_column( $conditions, 'id' ) );
		$this->assertSame( 'number', $conditions[0]['type'] );
		$this->assertContains( '>=', $conditions[0]['operators'], 'A condition without its own operators lists its type\'s.' );
		$this->assertSame( 'a number', $conditions[0]['value']['value'] );
		$this->assertArrayNotHasKey( 'search', $conditions[0]['value'] );

		$own = Abilities::conditions( Prizes::class, [ 'label' => 'Conditions' ], static fn(): array => [ 'x' => [ 'label' => 'X' ] ] )['list-conditions'];

		$this->assertSame( 'Conditions', $own['label'] );
		$this->assertSame( 'X', call_user_func( $own['execute'] )['conditions'][0]['label'] );
	}

	public function test_search_condition_values_reads_the_set(): void {
		$refused = $this->run_ability( 'search-condition-values', [ 'condition' => 'total' ] );

		$this->assertWPError( $refused );
		$this->assertSame( 'not_listed', $refused->get_error_code() );
		$this->assertSame( 'invalid_condition', $this->run_ability( 'search-condition-values', [ 'condition' => 'nothing' ] )->get_error_code() );
		$this->assertSame( [ 'condition' ], $this->definitions()['search-condition-values']['required'] );
	}
}
