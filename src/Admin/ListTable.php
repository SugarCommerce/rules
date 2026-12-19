<?php
/**
 * The list of rules.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Admin;

use SugarCommerce\Dates\Calendar;
use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Ruleset;
use SugarCommerce\Rules\Schedule;
use SugarCommerce\ListTables\Tables;

/**
 * A rule type's list, on sugarcommerce/list-tables: On and Off views, search,
 * a switch on each row, drag (or up and down buttons) to change which rule
 * is checked first, Edit, Duplicate and Delete on each row, and Switch on,
 * Switch off and Delete for the ticked ones. Every change goes through the
 * Ruleset. The plugin names its page and its words, and adds its own
 * columns; the switch and the order are the last two.
 *
 * Every rule is read once a request, so the list pages, searches, sorts and
 * counts in memory.
 *
 * @since 1.0.0
 */
final class ListTable {

	/**
	 * For a rule type.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param array<string, mixed>  $args    {
	 *     @type string   $id          The table's id.
	 *     @type string   $parent      The menu it hangs off.
	 *     @type string   $slug        Its page.
	 *     @type string   $menu        Keep the list out of the menu and light this item
	 *                                 instead (a page slug, such as the shop's settings).
	 *     @type string   $capability  Who may see and change it.
	 *     @type callable $editor_url  `( int $id ): string` -- the editor; 0 to add a rule.
	 *     @type array    $labels      sugarcommerce/list-tables' labels, and `page_title`, `menu_title`.
	 *     @type array    $columns     The plugin's columns, as sugarcommerce/list-tables takes them.
	 *     @type array    $words       Words to use instead of the defaults (see words()).
	 *     @type callable $add_button  Draws the buttons beside the heading.
	 *     @type array    $empty_state What shows before there is a rule.
	 * }
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		private readonly string $ruleset,
		private readonly array $args,
	) {}

	/**
	 * Register the table, and the screens' stylesheet on its page.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function hooks(): void {
		add_action( 'init', [ $this, 'register' ] );

		if ( '' !== (string) ( $this->args['menu'] ?? '' ) ) {
			Page::hidden( $this->parent(), $this->slug(), (string) $this->args['menu'] );
		}

		add_action(
			'admin_enqueue_scripts',
			function ( $hook ): void {
				if ( Page::is( (string) $hook, $this->slug() ) ) {
					Page::styles();
				}
			}
		);
	}

	/**
	 * Register the table, on `init` so its REST routes exist.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register(): void {
		Tables::register( (string) $this->args['id'], $this->config() );
	}

	/**
	 * The list's address.
	 *
	 * @param array<string, string> $args More query arguments.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public function url( array $args = [] ): string {
		return Page::url( $this->parent(), $this->slug(), $args );
	}

	/**
	 * The table, as sugarcommerce/list-tables takes it.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public function config(): array {
		$ruleset = $this->ruleset;
		$words   = $this->words();
		$labels  = (array) ( $this->args['labels'] ?? [] );
		$editor  = $this->args['editor_url'];
		$cap     = (string) ( $this->args['capability'] ?? 'manage_options' );

		$config = [
			'parent_slug'    => $this->parent(),
			'page_title'     => (string) ( $labels['page_title'] ?? $labels['title'] ?? '' ),
			'menu_title'     => (string) ( $labels['menu_title'] ?? $labels['title'] ?? '' ),
			'menu_slug'      => $this->slug(),
			'capability'     => $cap,
			'labels'         => array_diff_key( $labels, [
				'page_title' => true,
				'menu_title' => true,
			] ),
			'callbacks'      => $this->callbacks(),
			'searchable'     => true,
			'per_page'       => $ruleset::LIMIT,
			'orderby'        => 'priority',
			'order'          => 'asc',
			'primary_column' => 'name',
			'views'          => [
				Rule::ACTIVE   => $words['view_on'],
				Rule::INACTIVE => $words['view_off'],
			],
			'status_label'   => static fn( string $status ): string => Rule::ACTIVE === $status ? $words['status_on'] : $words['status_off'],
			'transitions'    => [
				Rule::ACTIVE   => [ Rule::INACTIVE => $words['switch_off'] ],
				Rule::INACTIVE => [ Rule::ACTIVE => $words['switch_on'] ],
			],
			'row_actions'    => [
				'edit'      => [
					'label' => $words['edit'],
					'url'   => static fn( Rule $rule ): string => (string) $editor( $rule->get_id() ),
				],
				'duplicate' => [
					'label'    => $words['duplicate'],
					'handler'  => static fn( int $id ): bool => ! is_wp_error( $ruleset::duplicate( $id ) ),
					'messages' => [ 'one' => $words['copied'] ],
				],
				'delete'    => [
					'label'   => $words['delete'],
					'confirm' => static fn( Rule $rule ): string => sprintf( $words['delete_confirm'], $rule->get_name() ),
				],
			],
			'bulk_actions'   => [
				'activate'   => [
					'label'  => $words['switch_on'],
					'status' => Rule::ACTIVE,
				],
				'deactivate' => [
					'label'  => $words['switch_off'],
					'status' => Rule::INACTIVE,
				],
				'delete'     => [
					'label'   => $words['delete'],
					'confirm' => $words['bulk_delete_confirm'],
				],
			],
			'item_name'      => static fn( $rule ): string => $rule instanceof Rule ? $rule->get_name() : '',
			'reorder'        => [
				'column' => 'priority',
				'save'   => static fn( array $ids ): bool => true === $ruleset::reorder( $ids ),
				'labels' => [ 'moved' => $words['moved'] ],
			],
			'columns'        => array_merge(
				(array) ( $this->args['columns'] ?? [] ),
				[
					'active'   => [
						'label'  => $words['column_on'],
						'width'  => '9em',
						'toggle' => [
							'style'        => 'line',
							'on'           => $words['toggle_on'],
							'off'          => $words['toggle_off'],
							'turn_on'      => $words['switch_on'],
							'turn_off'     => $words['switch_off'],
							'turn_on_row'  => $words['turn_on_row'],
							'turn_off_row' => $words['turn_off_row'],
							'done_on'      => $words['done_on'],
							'done_off'     => $words['done_off'],
							'capability'   => $cap,
							'say_why'      => true,
							'save'         => static function ( int $id, bool $on ) use ( $ruleset ) {
								$done = $ruleset::set_status( $id, $on ? Rule::ACTIVE : Rule::INACTIVE );

								return is_wp_error( $done ) ? $done : $on;
							},
						],
					],
					// Last, as sugarcommerce/list-tables lays it out: on a phone it folds
					// under the rule's name with its up and down buttons.
					'priority' => [
						'label' => $words['column_order'],
						'width' => '6.5em',
					],
				]
			),
		];

		foreach ( [ 'add_button', 'empty_state' ] as $key ) {
			if ( isset( $this->args[ $key ] ) ) {
				$config[ $key ] = $this->args[ $key ];
			}
		}

		return $config;
	}

	/**
	 * A rule's name, linked to its editor: "Scheduled" or "Ended" beside it
	 * when it is switched on but not running today, and a line of what it is
	 * under it.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param Rule                  $rule    The rule.
	 * @param string                $url     Its editor.
	 * @param string[]              $meta    What it is, a few words each, joined with dots.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function name_cell( string $ruleset, Rule $rule, string $url, array $meta = [] ): string {
		$extra = $rule->is_active() && in_array( $rule->when( Calendar::today() ), [ Schedule::SCHEDULED, Schedule::ENDED ], true )
			? ' &mdash; <span class="post-state">' . esc_html( $ruleset::describe_state( $rule ) ) . '</span>'
			: '';

		return sprintf(
			'<strong><a class="row-title" href="%1$s">%2$s</a>%3$s</strong>%4$s',
			esc_url( $url ),
			esc_html( $rule->get_name() ),
			$extra,
			[] === $meta ? '' : '<span class="rules-meta">' . implode( ' &middot; ', array_map( 'esc_html', $meta ) ) . '</span>'
		);
	}

	/**
	 * The words the list uses: the defaults, with the plugin's over them.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public function words(): array {
		return array_merge(
			[
				'view_on'             => __( 'On', 'sugarcommerce' ),
				'view_off'            => __( 'Off', 'sugarcommerce' ),
				'status_on'           => __( 'on', 'sugarcommerce' ),
				'status_off'          => __( 'off', 'sugarcommerce' ),
				'switch_on'           => __( 'Switch on', 'sugarcommerce' ),
				'switch_off'          => __( 'Switch off', 'sugarcommerce' ),
				'edit'                => __( 'Edit', 'sugarcommerce' ),
				'duplicate'           => __( 'Duplicate', 'sugarcommerce' ),
				'delete'              => __( 'Delete', 'sugarcommerce' ),
				/* translators: %s: a rule's name. */
				'copied'              => __( '%s was copied. The copy is switched off.', 'sugarcommerce' ),
				/* translators: %s: a rule's name. */
				'delete_confirm'      => __( 'Delete the rule “%s”?', 'sugarcommerce' ),
				/* translators: %s: how many rules are ticked. */
				'bulk_delete_confirm' => __( 'Delete the %s ticked rules?', 'sugarcommerce' ),
				/* translators: 1: a rule's name, 2: its place, 3: how many. */
				'moved'               => __( '“%1$s” is now checked %2$s of %3$s.', 'sugarcommerce' ),
				'column_on'           => __( 'On', 'sugarcommerce' ),
				'column_order'        => __( 'Order', 'sugarcommerce' ),
				'toggle_on'           => __( 'On', 'sugarcommerce' ),
				'toggle_off'          => __( 'Off', 'sugarcommerce' ),
				/* translators: %s: a rule's name. */
				'turn_on_row'         => __( 'Switch on “%s”', 'sugarcommerce' ),
				/* translators: %s: a rule's name. */
				'turn_off_row'        => __( 'Switch off “%s”', 'sugarcommerce' ),
				/* translators: %s: a rule's name. */
				'done_on'             => __( '“%s” is on.', 'sugarcommerce' ),
				/* translators: %s: a rule's name. */
				'done_off'            => __( '“%s” is off.', 'sugarcommerce' ),
			],
			(array) ( $this->args['words'] ?? [] )
		);
	}

	/**
	 * The page.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function slug(): string {
		return (string) $this->args['slug'];
	}

	/**
	 * The menu it hangs off.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function parent(): string {
		return (string) ( $this->args['parent'] ?? 'options-general.php' );
	}

	/**
	 * The table's data, from the rules read once a request.
	 *
	 * @return array<string, callable>
	 * @since 1.0.0
	 */
	private function callbacks(): array {
		$ruleset = $this->ruleset;
		$find    = static fn( array $args ): array => $ruleset::find(
			[
				'status' => (string) ( $args['status'] ?? '' ),
				'search' => (string) ( $args['search'] ?? '' ),
			]
		);

		return [
			'get_item'   => static fn( $id ): ?Rule => $ruleset::get( (int) $id ),
			'get_items'  => static function ( array $args = [] ) use ( $find, $ruleset ) {
				$rules = $find( $args );

				if ( ! empty( $args['count'] ) ) {
					return count( $rules );
				}

				if ( 'name' === (string) ( $args['orderby'] ?? 'priority' ) ) {
					usort( $rules, static fn( Rule $a, Rule $b ): int => strcasecmp( $a->get_name(), $b->get_name() ) );
				}

				if ( 'DESC' === strtoupper( (string) ( $args['order'] ?? 'ASC' ) ) ) {
					$rules = array_reverse( $rules );
				}

				return array_slice( $rules, max( 0, (int) ( $args['offset'] ?? 0 ) ), max( 1, (int) ( $args['number'] ?? $ruleset::LIMIT ) ) );
			},
			'get_total'  => static fn( array $args = [] ): int => count( $find( $args ) ),
			'get_counts' => static function ( array $narrowed = [] ) use ( $find ): array {
				$all    = $find( array_diff_key( $narrowed, [ 'status' => true ] ) );
				$counts = [
					'total' => count( $all ),
					'all'   => count( $all ),
				];

				foreach ( [ Rule::ACTIVE, Rule::INACTIVE ] as $status ) {
					$counts[ $status ] = count( array_filter( $all, static fn( Rule $rule ): bool => $rule->get_status() === $status ) );
				}

				return $counts;
			},
			'set_status' => static fn( $id, string $status ): bool => true === $ruleset::set_status( (int) $id, $status ),
			'delete'     => static fn( $id ): bool => true === $ruleset::delete( (int) $id ),
		];
	}
}
