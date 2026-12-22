<?php
/**
 * The list, the settings table, the editor's frame and a test's answer.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Tests\Integration;

use SugarCommerce\Conditions\Admin\Editor as ConditionsEditor;
use SugarCommerce\Rules\Admin\Editor;
use SugarCommerce\Rules\Admin\ListTable;
use SugarCommerce\Rules\Admin\Page;
use SugarCommerce\Rules\Admin\Summary;
use SugarCommerce\Rules\Admin\Verdicts;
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

	public function test_the_editor_frame_draws_the_title_the_boxes_and_the_save_box(): void {
		$drawn = $this->drawn(
			static fn() => Editor::render(
				[
					'heading' => 'Edit Prize Rule',
					'back'    => [
						'label' => 'Back to prizes',
						'url'   => 'https://example.org/settings',
					],
					'hidden'  => static function (): void {
						echo '<input type="hidden" name="own-action" value="save_prize" />';
					},
					'title'   => [
						'name'        => 'name',
						'value'       => 'Gold <b>',
						'label'       => 'Name',
						'placeholder' => 'Name this prize',
					],
					'main'    => [
						'conditions' => [
							'title'  => 'When it applies',
							'render' => Editor::conditions_box( Prizes::class, [] ),
						],
						'prize'      => [
							'title'  => 'The prize',
							'render' => static function (): void {
								echo '<p class="own-field">Points</p>';
							},
						],
					],
					'side'    => [
						'schedule' => [
							'title'  => 'Schedule',
							'render' => static function (): void {
								echo '<p class="own-dates">Dates</p>';
							},
						],
					],
					'save'    => [
						'submit' => 'Update',
						'status' => static function (): void {
							echo '<p class="own-status">On</p>';
						},
						'delete' => [
							'url'     => 'https://example.org/delete',
							'confirm' => 'Delete it?',
						],
					],
				]
			)
		);

		$this->assertStringContainsString( '<h1 class="wp-heading-inline">Edit Prize Rule</h1>', $drawn );
		$this->assertStringContainsString( 'href="https://example.org/settings" class="page-title-action">Back to prizes</a>', $drawn );
		$this->assertStringContainsString( 'name="own-action"', $drawn );
		$this->assertStringContainsString( 'id="title"', $drawn );
		$this->assertStringContainsString( 'value="Gold &lt;b&gt;"', $drawn );
		$this->assertStringContainsString( 'placeholder="Name this prize"', $drawn );
		$this->assertStringContainsString( 'closedpostboxesnonce', $drawn );
		$this->assertMatchesRegularExpression( '/id="submitdiv".*own-status.*data-rules-confirm="Delete it\?".*value="Update".*id="schedule".*id="conditions".*id="prize"/s', $drawn, 'Save then the side boxes, then the main ones in order.' );
		$this->assertStringContainsString( 'When it applies', $drawn );
	}

	public function test_posted_conditions_are_kept_as_typed(): void {
		$_POST = wp_slash(
			[
				'conditions_nonce' => wp_create_nonce( ConditionsEditor::nonce_action( Prizes::condition_set() ) ),
				'_conditions'      => [
					'g1' => [
						'rules' => [
							'r1' => [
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

		$posted = Editor::posted_conditions( Prizes::class );
		$saved  = Prizes::save(
			[
				'name'       => 'Typed',
				'points'     => 3,
				'conditions' => $posted,
			]
		);

		$this->assertStringContainsString( 'Typed-GB', (string) wp_json_encode( $posted ) );
		$this->assertWPError( $saved );
		$this->assertStringContainsString( '"Country" cannot be compared with "sideways"', $saved->get_error_message() );
	}

	public function test_the_summary_shows_the_first_rules_in_order_and_links_to_the_rest(): void {
		$this->prizes( ...array_map( static fn( int $n ): string => 'Prize ' . $n, range( 1, 5 ) ) );
		Prizes::flush();

		$args  = [
			'editor_url' => static fn( int $id ): string => 'https://example.org/edit/' . $id,
			'list_url'   => 'https://example.org/all',
			'columns'    => [
				'points' => [
					'label'    => 'Points',
					'callback' => static fn( Rule $rule ): string => esc_html( (string) $rule->points ),
				],
			],
			'buttons'    => [
				'Add a prize' => 'https://example.org/add',
				'Test'        => 'https://example.org/test',
			],
			'labels'     => [ 'intro' => 'Prizes for orders.' ],
			'limit'      => 3,
		];
		$drawn = $this->drawn( static fn() => Summary::render( Prizes::class, $args ) );

		$this->assertSame( 3, substr_count( $drawn, 'class="row-title"' ) );
		$this->assertMatchesRegularExpression( '/Prize 1<.*Prize 2<.*Prize 3</s', $drawn );
		$this->assertStringNotContainsString( 'Prize 4<', $drawn );
		$this->assertMatchesRegularExpression( '/<tfoot>.*View all 5 rules.*<\/tfoot>/s', $drawn );
		$this->assertStringContainsString( 'class="button button-primary" href="https://example.org/add"', $drawn );
		$this->assertStringContainsString( 'class="button" href="https://example.org/test"', $drawn );
		$this->assertMatchesRegularExpression( '/column-state"[^>]*>\s*Active\s*</', $drawn, 'The Ruleset’s word for a rule that is on.' );

		Prizes::reset();

		$empty = $this->drawn( static fn() => Summary::render( Prizes::class, array_merge( $args, [ 'labels' => [ 'intro' => 'Prizes for orders.', 'empty' => 'No prizes yet.' ] ] ) ) );

		$this->assertStringContainsString( 'Prizes for orders.', $empty );
		$this->assertStringContainsString( 'wp-list-table widefat fixed striped', $empty, 'A table with no rules still.' );
		$this->assertStringContainsString( '<thead>', $empty );
		$this->assertMatchesRegularExpression( '/<tbody>\s*<tr class="no-items rules-summary__empty">\s*<td colspan="3">No prizes yet\.<\/td>/', $empty );
		$this->assertMatchesRegularExpression( '/<tfoot>.*href="https:\/\/example\.org\/add".*<\/tfoot>/s', $empty, 'The buttons in the foot.' );
		$this->assertStringNotContainsString( 'example.org/all', $empty, 'No list to link to.' );
		$this->assertStringNotContainsString( '<form', $empty, 'It may sit inside a settings form.' );
	}

	public function test_the_summary_links_to_the_list_to_reorder_when_every_rule_shows(): void {
		$this->prizes( 'Prize 1', 'Prize 2' );
		Prizes::flush();

		$drawn = $this->drawn(
			static fn() => Summary::render(
				Prizes::class,
				[
					'editor_url' => static fn( int $id ): string => 'https://example.org/edit/' . $id,
					'list_url'   => 'https://example.org/all',
				]
			)
		);

		$this->assertSame( 2, substr_count( $drawn, 'class="row-title"' ) );
		$this->assertStringNotContainsString( 'no-items', $drawn );
		$this->assertStringNotContainsString( 'View all', $drawn );
		$this->assertMatchesRegularExpression( '/<tfoot>.*href="https:\/\/example\.org\/all"[^>]*>\s*Change the order, or switch several on or off/s', $drawn );
		$this->assertStringNotContainsString( '<form', $drawn );
	}

	public function test_a_tests_answer_draws_each_verdict_with_its_reason_and_checks(): void {
		$args = [
			'totals'     => static fn( array $result ): array => [ [ 'Spent', '£' . $result['total'] ], [ 'Points', '5' ] ],
			'amount'     => static fn( array $rule ): string => $rule['points'] . ' points',
			'badge'      => static fn( bool $applied ): string => $applied ? '<b class="own-badge">Yes</b>' : '<b class="own-badge">No</b>',
			'editor_url' => static fn( int $id ): string => 'https://example.org/edit/' . $id,
		];

		$before = $this->drawn( static fn() => Verdicts::render( null, $args ) );

		$this->assertStringContainsString( 'What would apply', $before );
		$this->assertStringNotContainsString( 'rules-verdicts__rules', $before );

		$after = $this->drawn(
			static fn() => Verdicts::render(
				[
					'total' => 40.0,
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
				$args
			)
		);

		$this->assertStringContainsString( '<tr><th scope="row">Spent</th><td>£40</td></tr>', $after );
		$this->assertStringContainsString( '<tr class="rules-verdicts__total"><th scope="row">Points</th>', $after );
		$this->assertStringContainsString( 'rules-verdicts__rule is-applied', $after );
		$this->assertStringContainsString( '<b class="own-badge">Yes</b>', $after );
		$this->assertStringContainsString( '5 points', $after );
		$this->assertStringContainsString( 'href="https://example.org/edit/2"', $after );
		$this->assertMatchesRegularExpression( '/is-met">\s*Yes:\s*Total\s*<span class="rules-meta">group 1/', $after );
		$this->assertMatchesRegularExpression( '/is-unknown">\s*Not known yet:\s*Country/', $after );
		$this->assertStringContainsString( 'Not applied: it is switched off.', $after );

		$this->assertStringContainsString( 'Add a product.', $this->drawn( static fn() => Verdicts::render( new \WP_Error( 'x', 'Add a product.' ), $args ) ) );
		$this->assertStringContainsString( '<div class="rules-verdicts">', $before, 'Amounts are figures unless the plugin says otherwise.' );
		$this->assertStringContainsString( '<div class="rules-verdicts rules-verdicts--sentences">', $this->drawn( static fn() => Verdicts::render( null, [ 'amounts' => 'sentence' ] + $args ) ) );
	}

	public function test_a_hidden_list_lights_the_item_it_is_kept_under(): void {
		( new ListTable( Prizes::class, [ 'id' => 'prizes_hidden', 'slug' => 'prizes', 'parent' => 'tools.php', 'menu' => 'shop-settings', 'editor_url' => 'strval' ] ) )->hooks();

		$_GET = [ 'page' => 'prizes' ];

		$this->assertSame( 'shop-settings', apply_filters( 'submenu_file', 'other' ) );

		$_GET = [ 'page' => 'elsewhere' ];

		$this->assertSame( 'other', apply_filters( 'submenu_file', 'other' ) );
	}

	public function test_a_hidden_page_can_be_opened_and_is_never_drawn_in_the_menu(): void {
		global $submenu;

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_submenu_page( 'tools.php', 'Prize', 'Prize', 'manage_options', 'prize-editor', '__return_null' );

		$menu_before = $this->callbacks( 'admin_menu' );
		$head_before = $this->callbacks( 'admin_head' );

		Page::hidden( 'tools.php', 'prize-editor', '' );

		$this->assertSame( $menu_before, $this->callbacks( 'admin_menu' ), 'Nothing takes it out while WordPress still checks the page exists.' );
		$this->assertContains( 'prize-editor', array_column( $submenu['tools.php'] ?? [], 2 ) );

		foreach ( array_diff_key( $this->callbacks( 'admin_head' ), $head_before ) as $callback ) {
			call_user_func( $callback );
		}

		$this->assertNotContains( 'prize-editor', array_column( $submenu['tools.php'] ?? [], 2 ), 'Gone before the menu is drawn.' );
	}

	/**
	 * A hook's callbacks, by their ids.
	 *
	 * @param string $hook The hook.
	 *
	 * @return array<string, callable>
	 */
	private function callbacks( string $hook ): array {
		global $wp_filter;

		$found = [];

		foreach ( isset( $wp_filter[ $hook ] ) ? $wp_filter[ $hook ]->callbacks : [] as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				$found[ $priority . ':' . $id ] = $callback['function'];
			}
		}

		return $found;
	}
}
