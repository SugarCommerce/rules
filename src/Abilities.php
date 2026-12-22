<?php
/**
 * A rule type's abilities.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules;

use SugarCommerce\Conditions\Operators;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\Conditions\Values;
use WP_Error;

/**
 * The rule abilities every rule type has, as definitions for
 * sugarcommerce/rest's Abilities::register(): list, get, create, update,
 * switch on or off, copy, reorder and delete rules, and list the conditions
 * a rule can use. Registered with WordPress's Abilities API they run over
 * REST, an MCP client lists them, and sugarcommerce/cli makes each a
 * WP-CLI command. Each one calls the Ruleset, as the screens do.
 *
 * The plugin names its own fields (they go between the common ones), how a
 * rule reads in brief, and the words; the ability names are the same for
 * every rule type, under the plugin's own namespace.
 *
 * @since 1.0.0
 */
final class Abilities {

	/**
	 * list-rules, get-rule, create-rule, update-rule, set-rule-status,
	 * duplicate-rule, reorder-rules and delete-rule.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param array<string, mixed>  $args    {
	 *     @type array    $schema    The plugin's fields, as JSON schema by name; a
	 *                               common field named here takes these keys over its own.
	 *     @type string[] $required  The plugin's fields create-rule needs, besides the name.
	 *     @type callable $summary   `( Rule ): array` -- a rule in brief, for list-rules
	 *                               and get-rule's `summary`.
	 *     @type callable $list      `(): array` -- more of list-rules' answer, first.
	 *     @type array    $words     Each ability's `label` and `description` by its name,
	 *                               and `id`, `status`, `search`, `missing`.
	 * }
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function rules( string $ruleset, array $args = [] ): array {
		$words   = self::words( (array) ( $args['words'] ?? [] ) );
		$summary = $args['summary'] ?? static fn( Rule $rule ): array => self::summary( $ruleset, $rule );
		$schema  = self::schema( (array) ( $args['schema'] ?? [] ), $words );
		$id      = [
			'id' => [
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => $words['id'],
			],
		];
		$status  = [
			'type' => 'string',
			'enum' => [ Rule::ACTIVE, Rule::INACTIVE ],
		];

		$get = static function ( $input = null ) use ( $ruleset, $summary, $words ) {
			$rule = $ruleset::get( (int) ( ( (array) $input )['id'] ?? 0 ) );

			return null === $rule
				? $ruleset::error( 'not_found', $words['missing'], [ 'status' => 404 ] )
				: $rule->to_array() + [ 'summary' => $summary( $rule ) ];
		};

		$definitions = [
			'list-rules'      => [
				'kind'    => 'read',
				'input'   => [
					'status' => $status + [ 'description' => $words['status'] ],
					'search' => [
						'type'        => 'string',
						'description' => $words['search'],
					],
				],
				'execute' => static function ( $input = null ) use ( $ruleset, $summary, $args ): array {
					$rules = $ruleset::find( (array) $input );
					$more  = isset( $args['list'] ) ? (array) call_user_func( $args['list'] ) : [];

					return $more + [
						'total' => count( $rules ),
						'rules' => array_map( $summary, $rules ),
					];
				},
			],
			'get-rule'        => [
				'kind'     => 'read',
				'input'    => $id,
				'required' => [ 'id' ],
				'execute'  => $get,
			],
			'create-rule'     => [
				'kind'     => 'write',
				'input'    => $schema,
				'required' => array_values( array_unique( array_merge( [ 'name' ], (array) ( $args['required'] ?? [] ) ) ) ),
				'execute'  => static function ( $input = null ) use ( $ruleset, $get ) {
					$saved = $ruleset::save( (array) $input );

					return is_wp_error( $saved ) ? $saved : $get( [ 'id' => $saved ] );
				},
			],
			'update-rule'     => [
				'kind'     => 'write',
				'input'    => $id + $schema,
				'required' => [ 'id' ],
				'execute'  => static function ( $input = null ) use ( $ruleset, $get ) {
					$input = (array) $input;
					$id    = (int) ( $input['id'] ?? 0 );

					unset( $input['id'] );

					$saved = $ruleset::save( $input, $id );

					return is_wp_error( $saved ) ? $saved : $get( [ 'id' => $saved ] );
				},
			],
			'set-rule-status' => [
				'kind'     => 'write',
				'input'    => $id + [ 'status' => $status ],
				'required' => [ 'id', 'status' ],
				'execute'  => static function ( $input = null ) use ( $ruleset, $get ) {
					$input = (array) $input;
					$done  = $ruleset::set_status( (int) ( $input['id'] ?? 0 ), (string) ( $input['status'] ?? '' ) );

					return is_wp_error( $done ) ? $done : $get( $input );
				},
			],
			'duplicate-rule'  => [
				'kind'     => 'write',
				'input'    => $id,
				'required' => [ 'id' ],
				'execute'  => static function ( $input = null ) use ( $ruleset, $get ) {
					$copy = $ruleset::duplicate( (int) ( ( (array) $input )['id'] ?? 0 ) );

					return is_wp_error( $copy ) ? $copy : $get( [ 'id' => $copy ] );
				},
			],
			'reorder-rules'   => [
				'kind'     => 'write',
				'input'    => [
					'ids' => [
						'type'  => 'array',
						'items' => [ 'type' => 'integer' ],
					],
				],
				'required' => [ 'ids' ],
				'execute'  => static function ( $input = null ) use ( $ruleset ): array {
					$ruleset::reorder( (array) ( ( (array) $input )['ids'] ?? [] ) );

					return [ 'order' => array_map( static fn( Rule $rule ): int => $rule->get_id(), $ruleset::all() ) ];
				},
			],
			'delete-rule'     => [
				'kind'     => 'destroy',
				'input'    => $id,
				'required' => [ 'id' ],
				'execute'  => static function ( $input = null ) use ( $ruleset ) {
					$id   = (int) ( ( (array) $input )['id'] ?? 0 );
					$done = $ruleset::delete( $id );

					return is_wp_error( $done ) ? $done : [
						'deleted' => true,
						'id'      => $id,
					];
				},
			],
		];

		return self::worded( $definitions, $words );
	}

	/**
	 * list-conditions: every condition a rule can ask about, with its id,
	 * name, group, the kind of value it takes and how that value is written,
	 * and its operators. search-condition-values: the values a condition
	 * takes from a list (a select's options, its own search, or the posts,
	 * terms or users it picks), as the editor's pickers find them.
	 *
	 * @param class-string<Ruleset> $ruleset    The rule type's service.
	 * @param array<string, mixed>  $words      list-conditions' `label` and `description`,
	 *                                          and `values`: search-condition-values' own.
	 * @param callable|null         $conditions `(): array` -- the conditions by id; the
	 *                                          registered set's when left out.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function conditions( string $ruleset, array $words = [], ?callable $conditions = null ): array {
		$values = (array) ( $words['values'] ?? [] );

		return [
			'list-conditions'         => [
				'label'       => (string) ( $words['label'] ?? __( 'List the conditions a rule can use', 'sugarcommerce' ) ),
				'description' => (string) ( $words['description'] ?? __( 'Every condition a rule can ask about, with its id, name, group, the kind of value it takes and how to write it, and its operators.', 'sugarcommerce' ) ),
				'kind'        => 'read',
				'execute'     => static function ( $input = null ) use ( $ruleset, $conditions ): array {
					unset( $input );

					if ( null === $conditions ) {
						$ruleset::register_conditions();
					}

					$list = [];

					foreach ( null === $conditions ? Registry::get_conditions( $ruleset::condition_set() ) : (array) $conditions() as $id => $config ) {
						// Most conditions take their type's operators, as the editor offers them.
						$operators = $config['operators'] ?? Operators::for_type( (string) ( $config['type'] ?? 'text' ), ! empty( $config['multiple'] ) );

						$list[] = [
							'id'          => (string) $id,
							'label'       => (string) ( $config['label'] ?? $id ),
							'group'       => (string) ( $config['group'] ?? '' ),
							'type'        => (string) ( $config['type'] ?? 'text' ),
							'description' => (string) ( $config['description'] ?? '' ),
							'operators'   => is_array( $operators ) ? array_keys( $operators ) : [],
							'value'       => Values::shape( (array) $config ),
						];
					}

					return [ 'conditions' => $list ];
				},
			],
			'search-condition-values' => [
				'label'       => (string) ( $values['label'] ?? __( 'Find the values a condition can take', 'sugarcommerce' ) ),
				'description' => (string) ( $values['description'] ?? __( 'For a condition whose value comes from a list (list-conditions marks it search): the values matching a search, or the labels of values already chosen, as value and label. Write the value into a rule, not the label.', 'sugarcommerce' ) ),
				'kind'        => 'read',
				'input'       => [
					'condition' => [
						'type'        => 'string',
						'description' => __( 'The condition’s id, from list-conditions.', 'sugarcommerce' ),
					],
					'search'    => [
						'type'        => 'string',
						'description' => __( 'What to look for; the first few when left out.', 'sugarcommerce' ),
					],
					'values'    => [
						'type'        => 'array',
						'items'       => [ 'type' => 'string' ],
						'description' => __( 'Values to look up instead, to name the ones a rule already has.', 'sugarcommerce' ),
					],
				],
				'required'    => [ 'condition' ],
				'execute'     => static function ( $input = null ) use ( $ruleset ) {
					$input = (array) $input;
					$asked = (array) ( $input['values'] ?? [] );

					$ruleset::register_conditions();

					$found = Values::search(
						$ruleset::condition_set(),
						(string) ( $input['condition'] ?? '' ),
						(string) ( $input['search'] ?? '' ),
						[] === $asked ? null : $asked
					);

					return $found instanceof WP_Error ? $found : [ 'values' => $found ];
				},
			],
		];
	}

	/**
	 * A rule's fields as create-rule and update-rule take them: name, note
	 * and status, the plugin's, then the dates and the conditions.
	 *
	 * @param array<string, array>  $own   The plugin's fields.
	 * @param array<string, string> $words The words (see words()).
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function schema( array $own, array $words = [] ): array {
		$words = self::words( $words );
		$day   = [
			'type'        => [ 'string', 'null' ],
			'description' => $words['day'],
		];

		return Layout::around(
			[
				'name'        => [ 'type' => 'string' ],
				'description' => [ 'type' => 'string' ],
				'status'      => [
					'type' => 'string',
					'enum' => [ Rule::ACTIVE, Rule::INACTIVE ],
				],
			],
			$own,
			[
				'date_start' => $day,
				'date_end'   => $day,
				'conditions' => [
					'type'  => 'array',
					'items' => [ 'type' => 'object' ],
				],
			]
		);
	}

	/**
	 * A rule in brief: what list-rules lists when the plugin names nothing.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param Rule                  $rule    The rule.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function summary( string $ruleset, Rule $rule ): array {
		return [
			'id'       => $rule->get_id(),
			'name'     => $rule->get_name(),
			'status'   => $rule->get_status(),
			'state'    => $ruleset::describe_state( $rule ),
			'when'     => $ruleset::describe_conditions( $rule ),
			'dates'    => $ruleset::describe_dates( $rule ),
			'position' => $rule->get_priority() + 1,
		];
	}

	/**
	 * Each definition with its label and description.
	 *
	 * @param array<string, array>  $definitions The definitions.
	 * @param array<string, mixed>  $words       The words.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	private static function worded( array $definitions, array $words ): array {
		foreach ( $definitions as $name => $definition ) {
			$own                  = (array) ( $words[ $name ] ?? [] );
			$definitions[ $name ] = [
				'label'       => (string) ( $own['label'] ?? '' ),
				'description' => (string) ( $own['description'] ?? '' ),
			] + $definition;
		}

		return $definitions;
	}

	/**
	 * The words: the defaults, with the plugin's over them.
	 *
	 * @param array<string, mixed> $own The plugin's.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private static function words( array $own ): array {
		$defaults = [
			'id'              => __( 'The rule’s id.', 'sugarcommerce' ),
			'status'          => __( 'Only rules that are on (active) or off (inactive).', 'sugarcommerce' ),
			'search'          => __( 'Only rules whose name or note contains this.', 'sugarcommerce' ),
			'missing'         => __( 'There is no rule with that id.', 'sugarcommerce' ),
			'day'             => __( 'YYYY-MM-DD, or null for none.', 'sugarcommerce' ),
			'list-rules'      => [
				'label'       => __( 'List rules', 'sugarcommerce' ),
				'description' => __( 'Lists the rules in the order they are checked, top first, each in brief.', 'sugarcommerce' ),
			],
			'get-rule'        => [
				'label'       => __( 'Get a rule', 'sugarcommerce' ),
				'description' => __( 'One rule with every field, as create-rule and update-rule take them, and its conditions as saved.', 'sugarcommerce' ),
			],
			'create-rule'     => [
				'label'       => __( 'Create a rule', 'sugarcommerce' ),
				'description' => __( 'Adds a rule at the bottom of the list. conditions are groups, each {"rules": [{condition, operator, value}]}; any group matching applies the rule, and no groups applies it every time. Use list-conditions for the conditions there are.', 'sugarcommerce' ),
			],
			'update-rule'     => [
				'label'       => __( 'Update a rule', 'sugarcommerce' ),
				'description' => __( 'Changes the fields given on one rule; the rest stay as they are. The fields are create-rule’s.', 'sugarcommerce' ),
			],
			'set-rule-status' => [
				'label'       => __( 'Switch a rule on or off', 'sugarcommerce' ),
				'description' => __( 'Switches a rule on (active) or off (inactive). Off, it never applies.', 'sugarcommerce' ),
			],
			'duplicate-rule'  => [
				'label'       => __( 'Copy a rule', 'sugarcommerce' ),
				'description' => __( 'Copies a rule, switched off, straight under the one copied. Returns the copy.', 'sugarcommerce' ),
			],
			'reorder-rules'   => [
				'label'       => __( 'Reorder rules', 'sugarcommerce' ),
				'description' => __( 'Puts the rules in a new order: the first id is checked first. Rules left out keep their order, after these.', 'sugarcommerce' ),
			],
			'delete-rule'     => [
				'label'       => __( 'Delete a rule', 'sugarcommerce' ),
				'description' => __( 'Removes a rule for good. Confirm with a person first.', 'sugarcommerce' ),
			],
		];

		foreach ( $own as $key => $value ) {
			$defaults[ $key ] = is_array( $value ) && is_array( $defaults[ $key ] ?? null ) ? array_merge( $defaults[ $key ], $value ) : $value;
		}

		return $defaults;
	}
}
