<?php
/**
 * Which rules apply.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Rules\Evaluator;
use SugarCommerce\Rules\Layout;
use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Stacking;
use SugarCommerce\Rules\Tests\Support\Points;
use SugarCommerce\Rules\Tests\Support\Prize;
use SugarCommerce\Rules\Verdict;

/**
 * Evaluator, Stacking, Verdict and Layout.
 */
final class EngineTest extends TestCase {

	/**
	 * A prize.
	 *
	 * @param array $fields Fields.
	 *
	 * @return Prize
	 */
	private function prize( array $fields = [] ): Prize {
		static $next = 1;

		return Prize::from_row( array_merge( [ 'id' => $next++, 'name' => 'Prize', 'points' => 10 ], $fields ) );
	}

	/**
	 * Applies each prize's points.
	 *
	 * @return callable
	 */
	private function apply(): callable {
		return static fn( Prize $prize ): array|string => match ( true ) {
			[] !== $prize->products => 'no_products',
			0 === $prize->points    => [],
			default                 => [ new Points( $prize->points ) ],
		};
	}

	/**
	 * A judge that always says one thing.
	 *
	 * @param bool $met The answer.
	 *
	 * @return callable
	 */
	private function judge( bool $met ): callable {
		return static fn( Rule $rule ): array => [ $met, [ [ 'group' => 1, 'label' => 'Total', 'met' => $met ] ] ];
	}

	public function test_each_reason_a_rule_does_not_apply_in_order(): void {
		$conditions = [ [ 'rules' => [ [ 'condition' => 'total' ] ] ] ];
		$rules      = [
			$this->prize( [ 'status' => 'inactive' ] ),
			$this->prize( [ 'date_start' => '2027-01-01' ] ),
			$this->prize( [ 'date_end' => '2026-12-14' ] ),
			$this->prize( [ 'conditions' => $conditions ] ),
			$this->prize( [ 'products' => [ 9 ] ] ),
			$this->prize( [ 'points' => 0 ] ),
			$this->prize(),
		];

		$verdicts = Evaluator::evaluate( $rules, '2026-12-15', $this->judge( false ), $this->apply() );

		$this->assertSame(
			[ Verdict::INACTIVE, Verdict::SCHEDULED, Verdict::ENDED, Verdict::NOT_MATCHED, 'no_products', Verdict::NOTHING, Verdict::APPLIED ],
			array_map( static fn( Verdict $v ): string => $v->result, $verdicts )
		);
		$this->assertSame( 'Total', $verdicts[3]->checks[0]['label'], 'A rule that does not match says which condition.' );
		$this->assertSame( 10, $verdicts[6]->total() );
	}

	public function test_the_judge_is_asked_only_about_rules_that_could_apply(): void {
		$asked      = 0;
		$conditions = [ [ 'rules' => [ [ 'condition' => 'total' ] ] ] ];
		$judge      = static function () use ( &$asked ): array {
			++$asked;

			return [ true, [] ];
		};

		$verdicts = Evaluator::evaluate(
			[
				$this->prize( [ 'status' => 'inactive', 'conditions' => $conditions ] ),
				$this->prize( [ 'date_end' => '2020-01-01', 'conditions' => $conditions ] ),
				$this->prize( [ 'conditions' => $conditions ] ),
				$this->prize(),
			],
			'2026-12-15',
			$judge,
			$this->apply()
		);

		$this->assertSame( 1, $asked );
		$this->assertTrue( $verdicts[2]->applied() );
	}

	public function test_stacking_keeps_the_first_the_largest_or_the_smallest(): void {
		$rules = [ $this->prize( [ 'points' => 5 ] ), $this->prize( [ 'points' => -20 ] ), $this->prize( [ 'points' => 2 ] ) ];
		$run   = fn( string $strategy ): array => array_map(
			static fn( Verdict $v ): string => $v->result,
			Evaluator::evaluate( $rules, '2026-12-15', $this->judge( true ), $this->apply(), $strategy )
		);

		$this->assertSame( [ 'applied', 'applied', 'applied' ], $run( Stacking::ALL ) );
		$this->assertSame( [ 'applied', 'stacked', 'stacked' ], $run( Stacking::FIRST ) );
		$this->assertSame( [ 'stacked', 'applied', 'stacked' ], $run( Stacking::HIGHEST ), 'Largest by size, whatever its sign.' );
		$this->assertSame( [ 'stacked', 'stacked', 'applied' ], $run( Stacking::LOWEST ) );
	}

	public function test_stacking_compares_within_each_bucket(): void {
		$rules    = [ $this->prize( [ 'points' => 1 ] ), $this->prize( [ 'points' => -3 ] ), $this->prize( [ 'points' => 4 ] ), $this->prize( [ 'points' => -1 ] ) ];
		$verdicts = Evaluator::evaluate( $rules, '2026-12-15', $this->judge( true ), $this->apply(), Stacking::HIGHEST, static fn( Verdict $v ): string => $v->total() < 0 ? 'minus' : 'plus' );

		$this->assertSame( [ 'stacked', 'applied', 'applied', 'stacked' ], array_map( static fn( Verdict $v ): string => $v->result, $verdicts ) );
		$this->assertSame( [], $verdicts[0]->effects, 'A stacked rule keeps none of its effects.' );
	}

	public function test_stacking_reads_a_setting_safely(): void {
		$this->assertSame( Stacking::LOWEST, Stacking::normalise( 'lowest' ) );
		$this->assertSame( Stacking::ALL, Stacking::normalise( 'most' ) );
		$this->assertSame( Stacking::ALL, Stacking::normalise( null ) );
	}

	public function test_a_verdict_totals_effects_and_numbers(): void {
		$verdict = new Verdict( $this->prize(), Verdict::APPLIED, [ new Points( 3 ), 2, 0.5, 'junk' ], [], false );

		$this->assertSame( 5.5, $verdict->total() );

		$capped = $verdict->with( Verdict::APPLIED, [ 1 ], true );

		$this->assertTrue( $capped->capped );
		$this->assertSame( 1, $capped->total() );
		$this->assertSame( $verdict->rule, $capped->rule );
	}

	public function test_layout_puts_the_plugins_entries_between_and_rewords_common_ones(): void {
		$layout = Layout::around(
			[
				'name'        => [ 'label' => 'Name' ],
				'description' => [ 'label' => 'Note' ],
			],
			[
				'amount'      => [ 'label' => 'Amount' ],
				'description' => [ 'label' => 'Note at checkout' ],
			],
			[ 'conditions' => [ 'label' => 'Conditions' ] ]
		);

		$this->assertSame( [ 'name', 'description', 'amount', 'conditions' ], array_keys( $layout ) );
		$this->assertSame( 'Note at checkout', $layout['description']['label'] );
	}
}
