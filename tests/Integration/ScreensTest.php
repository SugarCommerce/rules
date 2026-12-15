<?php
/**
 * The list, the editor and the test page.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Integration;

use SugarCommerce\Conditions\Admin\Editor as ConditionsEditor;
use SugarCommerce\Rules\Admin\Editor;
use SugarCommerce\Rules\Admin\ListTable;
use SugarCommerce\Rules\Admin\Preview;
use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Tests\Support\Prize;
use SugarCommerce\Rules\Tests\Support\Prizes;
use SugarCommerce\Rules\Verdict;
use WP_UnitTestCase;

/**
 * Admin screens.
 */
final class ScreensTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		Prizes::reset();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$_GET  = [];
		$_POST = [];
	}

	public function tear_down(): void {
		$_GET     = [];
		$_POST    = [];
		$_REQUEST = [];

		parent::tear_down();
	}

	/**
	 * Add prizes.
	 *
	 * @param string ...$names Their names.
	 *
	 * @return int[]
	 */
	private function prizes( string ...$names ): array {
		return array_map( static fn( string $name ): int => Prizes::save( [ 'name' => $name, 'points' => 1 ] ), $names );
	}

	/**
	 * The list.
	 *
	 * @return ListTable
	 */
	private function list_table(): ListTable {
		return new ListTable(
			Prizes::class,
			[
				'id'         => 'prizes',
				'parent'     => 'tools.php',
				'slug'       => 'prizes',
				'capability' => 'manage_options',
				'editor_url' => static fn( int $id ): string => 'https://example.org/edit/' . $id,
				'labels'     => [ 'title' => 'Prizes' ],
				'columns'    => [ 'name' => [ 'label' => 'Prize' ] ],
				'words'      => [ 'delete_confirm' => 'Delete “%s” for good?' ],
			]
		);
	}

	/**
	 * The editor.
	 *
	 * @return Editor
	 */
	private function editor(): Editor {
		return new Editor(
			Prizes::class,
			[
				'slug'    => 'prize',
				'parent'  => 'tools.php',
				'list'    => 'prizes',
				'prefix'  => 'prize',
				'fields'  => static fn(): array => [
					'name'   => [
						'type'  => 'text',
						'label' => 'Name',
					],
					'points' => [
						'type'  => 'number',
						'label' => 'Points',
					],
					'tier'   => [
						'type'    => 'select',
						'label'   => 'Tier',
						'options' => [
							'silver' => 'Silver',
							'gold'   => 'Gold',
						],
					],
					'status' => [
						'type'  => 'toggle',
						'label' => 'On',
					],
				],
				'input'   => static fn( array $values ): array => [ 'points' => (int) ( $values['points'] ?? 0 ) ] + $values,
				'notices' => static function ( Rule $rule ): void {
					echo '<p class="own-notice">' . esc_html( $rule->get_name() ) . '</p>';
				},
				'buttons' => [ 'Test it' => 'https://example.org/test' ],
				'labels'  => [ 'details' => 'The prize' ],
			]
		);
	}

	/**
	 * What a callable prints.
	 *
	 * @param callable $draw The callable.
	 *
	 * @return string
	 */
	private function drawn( callable $draw ): string {
		ob_start();
		$draw();

		return (string) ob_get_clean();
	}

	public function test_the_list_has_the_plugins_columns_then_the_switch_and_the_order(): void {
		$config = $this->list_table()->config();

		$this->assertSame( [ 'name', 'active', 'priority' ], array_keys( $config['columns'] ) );
		$this->assertSame( 'Prizes', $config['page_title'] );
		$this->assertSame( Prizes::LIMIT, $config['per_page'] );
		$this->assertSame( [ Rule::ACTIVE => 'On', Rule::INACTIVE => 'Off' ], $config['views'] );
		$this->assertSame( 'https://example.org/edit/4', $config['row_actions']['edit']['url']( Prize::from_row( [ 'id' => 4 ] ) ) );
		$this->assertSame( 'Delete “Gold” for good?', $config['row_actions']['delete']['confirm']( Prize::from_row( [ 'name' => 'Gold' ] ) ) );
		$this->assertArrayNotHasKey( 'page_title', $config['labels'] );
	}

	public function test_the_lists_data_comes_from_the_rules_read_once(): void {
		[ $a, $b, $c ] = $this->prizes( 'Charlie', 'alpha', 'Bravo' );
		Prizes::set_status( $b, Rule::INACTIVE );

		$callbacks = $this->list_table()->config()['callbacks'];
		$names     = static fn( array $rules ): array => array_map( static fn( Rule $rule ): string => $rule->get_name(), $rules );

		$this->assertSame( [ 'Charlie', 'alpha', 'Bravo' ], $names( $callbacks['get_items']( [] ) ) );
		$this->assertSame( [ 'alpha', 'Bravo', 'Charlie' ], $names( $callbacks['get_items']( [ 'orderby' => 'name' ] ) ) );
		$this->assertSame( [ 'Bravo' ], $names( $callbacks['get_items']( [ 'offset' => 2, 'number' => 1 ] ) ) );
		$this->assertSame( 1, $callbacks['get_items']( [ 'status' => 'inactive', 'count' => true ] ) );
		$this->assertSame( [ 'total' => 3, 'all' => 3, 'active' => 2, 'inactive' => 1 ], $callbacks['get_counts']( [ 'status' => 'active' ] ) );
		$this->assertSame( 1, $callbacks['get_total']( [ 'search' => 'brav' ] ) );
		$this->assertSame( 'Charlie', $callbacks['get_item']( (string) $a )->get_name() );

		$toggle = $this->list_table()->config()['columns']['active']['toggle']['save'];

		$this->assertTrue( $toggle( $b, true ) );
		$this->assertWPError( $toggle( 999, true ) );
		$this->assertTrue( $callbacks['delete']( $c ) );
		$this->assertCount( 2, Prizes::all() );
	}

	public function test_a_name_cell_says_when_a_rule_is_not_running(): void {
		$cell = ListTable::name_cell( Prizes::class, Prize::from_row( [ 'name' => 'Gold <b>', 'date_start' => '2999-01-01' ] ), 'https://example.org/x', [ 'Silver', 'Every order' ] );

		$this->assertStringContainsString( 'Gold &lt;b&gt;</a> &mdash; <span class="post-state">Scheduled</span>', $cell );
		$this->assertStringContainsString( '<span class="rules-meta">Silver &middot; Every order</span>', $cell );
		$this->assertStringNotContainsString( 'post-state', ListTable::name_cell( Prizes::class, Prize::from_row( [ 'status' => 'inactive', 'date_end' => '2000-01-01' ] ), '' ) );
	}

	public function test_the_editor_draws_the_fields_the_conditions_and_the_plugins_notices(): void {
		$id      = $this->prizes( 'Gold' )[0];
		$_GET    = [ 'rule' => (string) $id ];
		$editor  = $this->editor();
		$drawn   = $this->drawn( [ $editor, 'render' ] );

		$this->assertStringContainsString( 'Edit Rule', $drawn );
		$this->assertStringContainsString( '<h2>The prize</h2>', $drawn );
		$this->assertStringContainsString( 'name="prize[points]"', $drawn );
		$this->assertStringContainsString( '<p class="own-notice">Gold</p>', $drawn );
		$this->assertStringContainsString( 'When it applies', $drawn );
		$this->assertStringContainsString( 'href="https://example.org/test">Test it</a>', $drawn );
		$this->assertStringContainsString( 'page=prize&#038;rule=' . $id, $drawn );
	}

	public function test_the_editor_saves_and_shows_a_refusal_with_what_was_typed(): void {
		$editor = $this->editor();

		$_POST = [
			'prize'    => [
				'name'   => 'Typed',
				'points' => '0',
				'tier'   => 'gold',
				'status' => '1',
			],
			'_wpnonce' => wp_create_nonce( 'prize_save' ),
		];
		$_REQUEST = $_POST;

		$editor->handle();

		$drawn = $this->drawn( [ $editor, 'render' ] );

		$this->assertStringContainsString( 'Give it some points.', $drawn );
		$this->assertStringContainsString( 'value="Typed"', $drawn );
		$this->assertSame( [], Prizes::all() );

		$_POST['prize']['points'] = '7';
		$_REQUEST                 = $_POST;

		add_filter(
			'wp_redirect',
			static function ( string $location ): string {
				throw new \RuntimeException( esc_url_raw( $location ) );
			}
		);

		try {
			$editor->handle();
			$this->fail( 'A save redirects.' );
		} catch ( \RuntimeException $redirect ) {
			$this->assertStringContainsString( 'saved=1', $redirect->getMessage() );
		}

		$saved = Prizes::all()[0];

		$this->assertSame( [ 'Typed', 7, 'gold', Rule::ACTIVE ], [ $saved->name, $saved->points, $saved->tier, $saved->status ] );
	}

	public function test_the_editor_refuses_a_condition_it_cannot_keep_and_draws_it_again(): void {
		$editor = $this->editor();

		$_POST = wp_slash(
			[
				'prize'            => [
					'name'   => 'Typed',
					'points' => '3',
					'status' => '1',
				],
				'_wpnonce'         => wp_create_nonce( 'prize_save' ),
				'conditions_nonce' => wp_create_nonce( ConditionsEditor::nonce_action( Prizes::condition_set() ) ),
				'_conditions'      => [
					'g1' => [
						'rules' => [
							'r1' => [ 'condition' => '' ],
							'r2' => [
								'condition' => 'country',
								'operator'  => 'sideways',
								'value'     => 'Typed-GB',
							],
						],
					],
				],
			]
		);
		$_REQUEST = $_POST;

		$editor->handle();

		$drawn = $this->drawn( [ $editor, 'render' ] );

		$this->assertStringContainsString( '&quot;Country&quot; cannot be compared with &quot;sideways&quot;', $drawn );
		$this->assertStringContainsString( 'Typed-GB', $drawn, 'The rows are drawn as typed.' );
		$this->assertSame( [], Prizes::all() );
	}

	public function test_the_test_page_draws_each_verdict_with_its_reason_and_checks(): void {
		$preview = new Preview(
			[
				'slug'       => 'prizes-test',
				'parent'     => 'tools.php',
				'list'       => 'prizes',
				'prefix'     => 'try',
				'fields'     => static fn(): array => [
					'total' => [
						'type'  => 'number',
						'label' => 'Total',
					],
				],
				'defaults'   => static fn(): array => [ 'total' => 12 ],
				'run'        => static fn( array $values ): array => [
					'total' => (float) $values['total'],
					'rules' => [
						[
							'id'     => 1,
							'name'   => 'Gold',
							'result' => Verdict::APPLIED,
							'reason' => 'Applied: its conditions match.',
							'points' => 5,
							'checks' => [
								[
									'group' => 1,
									'label' => 'Total',
									'met'   => true,
								],
								[
									'group' => 2,
									'label' => 'Country',
									'met'   => null,
								],
							],
						],
						[
							'id'     => 2,
							'name'   => 'Silver',
							'result' => Verdict::INACTIVE,
							'reason' => 'Not applied: it is switched off.',
							'checks' => [],
						],
					],
				],
				'totals'     => static fn( array $result ): array => [ [ 'Spent', '£' . $result['total'] ], [ 'Points', '5' ] ],
				'amount'     => static fn( array $rule ): string => $rule['points'] . ' points',
				'editor_url' => static fn( int $id ): string => 'https://example.org/edit/' . $id,
				'labels'     => [ 'title' => 'Test a Prize' ],
			]
		);

		$before = $this->drawn( [ $preview, 'render' ] );

		$this->assertStringContainsString( 'Test a Prize', $before );
		$this->assertStringContainsString( 'value="12"', $before, 'The defaults fill the form before a test.' );
		$this->assertStringContainsString( 'What would apply', $before );
		$this->assertStringNotContainsString( 'rules-preview__rules', $before );

		$_POST    = [
			'try'      => [ 'total' => '40' ],
			'_wpnonce' => wp_create_nonce( 'try_run' ),
		];
		$_REQUEST = $_POST;

		$after = $this->drawn( [ $preview, 'render' ] );

		$this->assertStringContainsString( '<tr><th scope="row">Spent</th><td>£40</td></tr>', $after );
		$this->assertStringContainsString( '<tr class="rules-preview__total"><th scope="row">Points</th>', $after );
		$this->assertStringContainsString( 'rules-preview__rule is-applied', $after );
		$this->assertStringContainsString( '5 points', $after );
		$this->assertStringContainsString( 'href="https://example.org/edit/2"', $after );
		$this->assertMatchesRegularExpression( '/is-met">\s*Yes:\s*Total\s*<span class="rules-meta">group 1/', $after );
		$this->assertMatchesRegularExpression( '/is-unknown">\s*Not known yet:\s*Country/', $after );
		$this->assertStringContainsString( 'Not applied: it is switched off.', $after );
	}

	public function test_a_hidden_screen_lights_its_list(): void {
		$this->editor()->hooks();

		$_GET = [ 'page' => 'prize' ];

		$this->assertSame( 'prizes', apply_filters( 'submenu_file', 'other' ) );

		$_GET = [ 'page' => 'elsewhere' ];

		$this->assertSame( 'other', apply_filters( 'submenu_file', 'other' ) );
	}
}
