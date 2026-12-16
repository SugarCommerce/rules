<?php
/**
 * Everything that can be done with a plugin's rules.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules;

use SugarCommerce\Conditions\Admin\Sanitizer;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\Dates\Calendar;
use SugarCommerce\Text\Csv;
use WP_Error;

/**
 * The one service for a rule type: reading, saving, ordering, switching,
 * copying, removing, importing and exporting rules, and judging their
 * conditions. A plugin extends it once --
 *
 *     final class FeeRules extends Ruleset { ... }
 *
 * -- naming its store, its rule class and its error codes' prefix, and
 * cleaning its own fields; everything else is here, and its screens, its
 * abilities (and through them its REST API and WP-CLI commands) and its
 * own engine all call the same static methods, so a rule saved from any
 * of them is checked the same way.
 *
 * Every rule is read in one call to the store a request and kept for the
 * rest of it (each subclass its own), so a list, a checkout and a test page
 * cost the same queries however many rules there are. A rule type is meant
 * to stay small -- LIMIT rules at most -- because its rules are read whole.
 *
 * @since 1.0.0
 */
abstract class Ruleset {

	/**
	 * The most rules there can be. A subclass can declare its own.
	 *
	 * @since 1.0.0
	 */
	public const int LIMIT = 200;

	/**
	 * Every rule read this request, by subclass, in the list's order.
	 *
	 * @since 1.0.0
	 * @var array<class-string, Rule[]>
	 */
	private static array $rules = [];

	/**
	 * Where the rules are kept.
	 *
	 * @return Store
	 * @since 1.0.0
	 */
	abstract protected static function store(): Store;

	/**
	 * The plugin's rule class.
	 *
	 * @return class-string<Rule>
	 * @since 1.0.0
	 */
	abstract protected static function rule_class(): string;

	/**
	 * The start of every error code: `my_plugin` makes `my_plugin_not_found`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	abstract protected static function prefix(): string;

	/**
	 * The plugin's own fields, checked and cleaned for the store.
	 *
	 * Add a refusal to $errors with the field's name as its code -- the
	 * first one added is the one a form shows. The common fields (name,
	 * description, status, dates, conditions) are checked around this.
	 *
	 * @param array<string, mixed> $merged The rule's fields: what is stored, with what was given over it.
	 * @param WP_Error             $errors Where to add a refusal.
	 *
	 * @return array<string, mixed> The plugin's columns, by name.
	 * @since 1.0.0
	 */
	protected static function fields( array $merged, WP_Error $errors ): array {
		unset( $merged, $errors );

		return [];
	}

	/**
	 * Whether the plugin's choice fields hold one of their choices: refused
	 * with the status, after every other check, as "not one it offers".
	 *
	 * @param array<string, mixed> $merged The rule's fields.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	protected static function choices_valid( array $merged ): bool {
		unset( $merged );

		return true;
	}

	/**
	 * The plugin's columns that hold lists of ids: an import reads them from
	 * JSON or a comma list.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	protected static function lists(): array {
		return [];
	}

	/**
	 * The sugarcommerce/conditions set the rules are built from; '' when
	 * the rules have no conditions builder.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function condition_set(): string {
		return '';
	}

	/**
	 * Register the condition set, if it is not registered yet.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function register_conditions(): void {}

	/**
	 * The words this rule type uses instead of the defaults, by key: see
	 * words() for the keys.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	protected static function own_words(): array {
		return [];
	}

	/**
	 * How rules that all match are combined: one of Stacking::STRATEGIES.
	 * Every one, unless the plugin reads a setting.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function stacking(): string {
		return Stacking::ALL;
	}

	/**
	 * Every rule, in list order: one read of the store a request.
	 *
	 * @return Rule[]
	 * @since 1.0.0
	 */
	public static function all(): array {
		if ( ! isset( self::$rules[ static::class ] ) ) {
			$rules = [];
			$store = static::store();

			if ( $store->installed() ) {
				$class = static::rule_class();
				$rules = array_map( [ $class, 'from_row' ], $store->rows( static::LIMIT ) );

				usort( $rules, static fn( Rule $a, Rule $b ): int => [ $a->get_priority(), $a->get_id() ] <=> [ $b->get_priority(), $b->get_id() ] );
			}

			self::$rules[ static::class ] = $rules;
		}

		return self::$rules[ static::class ];
	}

	/**
	 * The rules that are switched on, in list order.
	 *
	 * @return Rule[]
	 * @since 1.0.0
	 */
	public static function active(): array {
		return array_values( array_filter( static::all(), static fn( Rule $rule ): bool => $rule->is_active() ) );
	}

	/**
	 * One rule.
	 *
	 * @param int $id The rule.
	 *
	 * @return Rule|null
	 * @since 1.0.0
	 */
	public static function get( int $id ): ?Rule {
		foreach ( static::all() as $rule ) {
			if ( $rule->get_id() === $id ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * Rules, narrowed: by status, and by words in the name or note.
	 *
	 * @param array{status?: string, search?: string} $args What to narrow by.
	 *
	 * @return Rule[]
	 * @since 1.0.0
	 */
	public static function find( array $args = [] ): array {
		$status = (string) ( $args['status'] ?? '' );
		$search = strtolower( trim( (string) ( $args['search'] ?? '' ) ) );

		return array_values(
			array_filter(
				static::all(),
				static fn( Rule $rule ): bool => ( '' === $status || $rule->get_status() === $status )
					&& ( '' === $search || str_contains( strtolower( $rule->get_name() . ' ' . $rule->get_description() ), $search ) )
			)
		);
	}

	/**
	 * A rule with every field at its default.
	 *
	 * @return Rule
	 * @since 1.0.0
	 */
	public static function blank(): Rule {
		$class = static::rule_class();

		return $class::from_row( [] );
	}

	/**
	 * Add a rule, or change one.
	 *
	 * Only the fields given change on an existing rule, and only what is
	 * different is written. A new rule goes to the bottom of the list.
	 *
	 * @param array<string, mixed> $input A rule's fields, as to_array() names them.
	 * @param int                  $id    The rule to change; 0 to add one.
	 *
	 * @return int|WP_Error The rule's id.
	 * @since 1.0.0
	 */
	public static function save( array $input, int $id = 0 ): int|WP_Error {
		$current = null;

		if ( $id > 0 ) {
			$current = static::get( $id );

			if ( null === $current ) {
				return static::missing( $id );
			}
		} elseif ( count( static::all() ) >= static::LIMIT ) {
			return static::error( 'too_many', sprintf( static::words()['too_many'], static::LIMIT ) );
		}

		$data = static::normalise( $input, $current );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( null === $current ) {
			$data['priority'] ??= static::next_priority();

			$id = static::store()->add( $data );

			if ( $id <= 0 ) {
				return static::error( 'not_saved', static::words()['not_saved'] );
			}
		} elseif ( [] !== $data && ! static::store()->update( $id, $data ) ) {
			return static::error( 'not_saved', static::words()['not_saved'] );
		}

		static::flush();

		return $id;
	}

	/**
	 * Remove a rule.
	 *
	 * @param int $id The rule.
	 *
	 * @return true|WP_Error
	 * @since 1.0.0
	 */
	public static function delete( int $id ): bool|WP_Error {
		if ( null === static::get( $id ) ) {
			return static::missing( $id );
		}

		if ( ! static::store()->delete( $id ) ) {
			return static::error( 'not_deleted', static::words()['not_deleted'] );
		}

		static::flush();

		return true;
	}

	/**
	 * Copy a rule, switched off, straight under its own.
	 *
	 * @param int $id The rule to copy.
	 *
	 * @return int|WP_Error The copy's id.
	 * @since 1.0.0
	 */
	public static function duplicate( int $id ): int|WP_Error {
		$rule = static::get( $id );

		if ( null === $rule ) {
			return static::missing( $id );
		}

		$copy = $rule->to_array();

		unset( $copy['id'], $copy['priority'] );

		$copy['status'] = Rule::INACTIVE;
		$copy['name']   = sprintf( static::words()['copy'], $rule->get_name() );

		$new = static::save( $copy );

		if ( is_wp_error( $new ) ) {
			return $new;
		}

		$ids = array_map( static fn( Rule $r ): int => $r->get_id(), static::all() );
		$ids = array_values( array_diff( $ids, [ $new ] ) );

		array_splice( $ids, (int) array_search( $id, $ids, true ) + 1, 0, [ $new ] );

		static::reorder( $ids );

		return $new;
	}

	/**
	 * Switch a rule on or off.
	 *
	 * @param int    $id     The rule.
	 * @param string $status Rule::ACTIVE or Rule::INACTIVE.
	 *
	 * @return true|WP_Error
	 * @since 1.0.0
	 */
	public static function set_status( int $id, string $status ): bool|WP_Error {
		if ( ! in_array( $status, [ Rule::ACTIVE, Rule::INACTIVE ], true ) ) {
			return static::error( 'invalid_status', static::words()['invalid_status'] );
		}

		$saved = static::save( [ 'status' => $status ], $id );

		return is_wp_error( $saved ) ? $saved : true;
	}

	/**
	 * Put rules in an order: the first id is checked first. Rules left out
	 * keep their order, after the ones given; only a rule whose place
	 * changed is written.
	 *
	 * @param int[] $ids Rule ids, top first.
	 *
	 * @return true
	 * @since 1.0.0
	 */
	public static function reorder( array $ids ): bool {
		$known = array_map( static fn( Rule $rule ): int => $rule->get_id(), static::all() );
		$ids   = array_values( array_unique( array_intersect( array_map( 'intval', $ids ), $known ) ) );
		$order = array_merge( $ids, array_values( array_diff( $known, $ids ) ) );

		foreach ( $order as $position => $id ) {
			$rule = static::get( $id );

			if ( null !== $rule && $rule->get_priority() !== $position ) {
				static::store()->update( $id, [ 'priority' => $position ] );
			}
		}

		static::flush();

		return true;
	}

	/**
	 * The columns of the export and the import, in order.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public static function columns(): array {
		return array_keys( static::blank()->to_array() );
	}

	/**
	 * Every rule as CSV rows, header first.
	 *
	 * @param bool $guarded Write the name and note so a spreadsheet will
	 *                      not run them as a formula: what a file someone
	 *                      downloads needs, and import() reads back.
	 *
	 * @return array<int, array<int, string>>
	 * @since 1.0.0
	 */
	public static function export( bool $guarded = false ): array {
		$columns = static::columns();
		$rows    = [ $columns ];

		foreach ( static::all() as $rule ) {
			$values = $rule->to_array();
			$row    = [];

			foreach ( $columns as $column ) {
				$value = $values[ $column ] ?? '';
				$cell  = match ( true ) {
					is_bool( $value )  => $value ? '1' : '0',
					is_array( $value ) => (string) wp_json_encode( $value ),
					null === $value    => '',
					default            => (string) $value,
				};

				$row[] = $guarded && in_array( $column, [ 'name', 'description' ], true ) ? Csv::cell( $cell ) : $cell;
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Add or change one rule from an imported row. A row with the id of a
	 * rule that is here changes that rule; any other row adds one.
	 *
	 * @param array<string, mixed> $row One row, by column name.
	 *
	 * @return string|WP_Error `created` or `updated`.
	 * @since 1.0.0
	 */
	public static function import( array $row ): string|WP_Error {
		$id = (int) ( $row['id'] ?? 0 );

		unset( $row['id'], $row['priority'] );

		// A guarded export writes text that looks like a formula with a quote first.
		foreach ( [ 'name', 'description' ] as $text ) {
			if ( isset( $row[ $text ] ) && is_string( $row[ $text ] ) && str_starts_with( $row[ $text ], "'" ) && Csv::is_formula( substr( $row[ $text ], 1 ) ) ) {
				$row[ $text ] = substr( $row[ $text ], 1 );
			}
		}

		foreach ( array_merge( static::lists(), [ 'conditions' ] ) as $list ) {
			if ( isset( $row[ $list ] ) && is_string( $row[ $list ] ) ) {
				$decoded = json_decode( $row[ $list ], true );

				// Conditions that cannot be read are refused, not read as none:
				// none is a rule that applies to every sale.
				if ( 'conditions' === $list && ! is_array( $decoded ) && '' !== trim( $row[ $list ] ) ) {
					return static::error(
						'invalid',
						static::words()['conditions_unreadable'],
						[
							'status' => 400,
							'field'  => 'conditions',
						]
					);
				}

				$row[ $list ] = is_array( $decoded ) ? $decoded : ( 'conditions' === $list ? [] : Values::ids( $row[ $list ] ) );
			}
		}

		$exists = $id > 0 && null !== static::get( $id );
		$saved  = static::save( $row, $exists ? $id : 0 );

		return is_wp_error( $saved ) ? $saved : ( $exists ? 'updated' : 'created' );
	}

	/**
	 * Judge a rule's conditions against what they read.
	 *
	 * @param Rule  $rule The rule.
	 * @param array $args What the conditions read.
	 *
	 * @return array{0: bool, 1: array} Whether they are met, and each one's check.
	 * @since 1.0.0
	 */
	public static function judge( Rule $rule, array $args ): array {
		if ( ! $rule->has_conditions() ) {
			return [ true, [] ];
		}

		static::register_conditions();

		return Judge::groups( static::condition_set(), $rule->get_conditions(), $args );
	}

	/**
	 * Why a rule did or did not apply, in words.
	 *
	 * @param Verdict $verdict A rule's verdict.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function reason( Verdict $verdict ): string {
		$words = static::words();

		if ( $verdict->applied() ) {
			if ( $verdict->capped ) {
				return $words['reason_capped'];
			}

			return $verdict->rule->has_conditions() ? $words['reason_applied'] : $words['reason_always'];
		}

		return $words[ 'reason_' . $verdict->result ] ?? '';
	}

	/**
	 * When a rule applies, in words: its conditions' names, a group's joined
	 * with "+", the groups with "or"; or "every time" with none.
	 *
	 * @param Rule $rule The rule.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function describe_conditions( Rule $rule ): string {
		$words = static::words();

		if ( ! $rule->has_conditions() ) {
			return $words['always'];
		}

		static::register_conditions();

		$groups = [];

		foreach ( $rule->get_conditions() as $group ) {
			$names = [];

			foreach ( $group['rules'] as $condition ) {
				$id      = (string) ( $condition['condition'] ?? '' );
				$config  = '' === static::condition_set() ? null : Registry::get_condition( static::condition_set(), $id );
				$names[] = (string) ( $config['label'] ?? $id );
			}

			$groups[] = implode( ' + ', array_unique( $names ) );
		}

		return implode( $words['or'], $groups );
	}

	/**
	 * When a rule runs, in words: always, from a day, until a day, or between two.
	 *
	 * @param Rule $rule The rule.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function describe_dates( Rule $rule ): string {
		$words = static::words();
		$start = null === $rule->get_date_start() ? '' : Calendar::format( $rule->get_date_start() );
		$end   = null === $rule->get_date_end() ? '' : Calendar::format( $rule->get_date_end() );

		return match ( true ) {
			'' !== $start && '' !== $end => sprintf( $words['between'], $start, $end ),
			'' !== $start                => sprintf( $words['from'], $start ),
			'' !== $end                  => sprintf( $words['until'], $end ),
			default                      => $words['always_running'],
		};
	}

	/**
	 * A rule's state today, in words: Active, Off, Scheduled or Ended.
	 *
	 * @param Rule $rule The rule.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function describe_state( Rule $rule ): string {
		$words = static::words();

		if ( ! $rule->is_active() ) {
			return $words['state_off'];
		}

		return match ( $rule->when( Calendar::today() ) ) {
			Schedule::SCHEDULED => $words['state_scheduled'],
			Schedule::ENDED     => $words['state_ended'],
			default             => $words['state_active'],
		};
	}

	/**
	 * The words the service and the screens use, by key: the defaults with
	 * the rule type's own over them (own_words()).
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public static function words(): array {
		return array_merge(
			[
				/* translators: %d: the most rules there can be. */
				'too_many'           => __( 'There can be up to %d rules. Remove one you no longer use first.', 'sugarcommerce' ),
				'not_saved'          => __( 'The rule could not be saved. Please try again.', 'sugarcommerce' ),
				'not_deleted'        => __( 'The rule could not be removed. Please try again.', 'sugarcommerce' ),
				/* translators: %d: a rule's id. */
				'not_found'          => __( 'There is no rule with the id %d.', 'sugarcommerce' ),
				'invalid_status'     => __( 'A rule is either active or inactive.', 'sugarcommerce' ),
				'name_required'      => __( 'Give the rule a name.', 'sugarcommerce' ),
				'dates'              => __( 'Dates are days on the calendar, such as 2027-01-31.', 'sugarcommerce' ),
				'date_order'         => __( 'The end date has to be on or after the start date.', 'sugarcommerce' ),
				'choices'            => __( 'Some of the rule\'s choices are not ones it offers.', 'sugarcommerce' ),
				'conditions_unreadable' => __( 'The conditions column is not conditions as an export writes them (JSON).', 'sugarcommerce' ),
				'conditions_shape'   => __( 'Conditions are a list of groups, each with its list of rules: [{"rules": [{"condition": "…", "operator": "…", "value": "…"}]}].', 'sugarcommerce' ),
				/* translators: %s: the copied rule's name. */
				'copy'               => __( '%s (copy)', 'sugarcommerce' ),
				'reason_applied'     => __( 'Applied: its conditions match.', 'sugarcommerce' ),
				'reason_always'      => __( 'Applied: it has no conditions, so it always applies.', 'sugarcommerce' ),
				'reason_capped'      => __( 'Applied, and held back to its limit.', 'sugarcommerce' ),
				'reason_inactive'    => __( 'Not applied: it is switched off.', 'sugarcommerce' ),
				'reason_scheduled'   => __( 'Not applied: its start date has not come yet.', 'sugarcommerce' ),
				'reason_ended'       => __( 'Not applied: its end date has passed.', 'sugarcommerce' ),
				'reason_not_matched' => __( 'Not applied: its conditions do not match.', 'sugarcommerce' ),
				'reason_nothing'     => __( 'Not applied: it comes to nothing here.', 'sugarcommerce' ),
				'reason_stacked'     => __( 'Matches, but another rule was chosen.', 'sugarcommerce' ),
				'always'             => __( 'Every time', 'sugarcommerce' ),
				/* translators: separates groups of conditions, any of which can match. */
				'or'                 => __( ' or ', 'sugarcommerce' ),
				/* translators: 1: a date, 2: a date. */
				'between'            => __( '%1$s to %2$s', 'sugarcommerce' ),
				/* translators: %s: a date. */
				'from'               => __( 'From %s', 'sugarcommerce' ),
				/* translators: %s: a date. */
				'until'              => __( 'Until %s', 'sugarcommerce' ),
				'always_running'     => __( 'Always', 'sugarcommerce' ),
				'state_active'       => __( 'Active', 'sugarcommerce' ),
				'state_off'          => __( 'Off', 'sugarcommerce' ),
				'state_scheduled'    => __( 'Scheduled', 'sugarcommerce' ),
				'state_ended'        => __( 'Ended', 'sugarcommerce' ),
			],
			static::own_words()
		);
	}

	/**
	 * Forget the rules read this request, after one changes (and in tests).
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function flush(): void {
		unset( self::$rules[ static::class ] );
	}

	/**
	 * An error with the rule type's code.
	 *
	 * @param string $code    The code after the prefix.
	 * @param string $message What went wrong.
	 * @param mixed  $data    Its data.
	 *
	 * @return WP_Error
	 * @since 1.0.0
	 */
	public static function error( string $code, string $message, mixed $data = '' ): WP_Error {
		return new WP_Error( static::prefix() . '_' . $code, $message, $data );
	}

	/**
	 * The error for a rule that is not there.
	 *
	 * @param int $id The rule asked for.
	 *
	 * @return WP_Error
	 * @since 1.0.0
	 */
	public static function missing( int $id ): WP_Error {
		return static::error( 'not_found', sprintf( static::words()['not_found'], $id ), [ 'status' => 404 ] );
	}

	/**
	 * A rule's fields checked and cleaned, ready for the store.
	 *
	 * @param array<string, mixed> $input   What was given.
	 * @param Rule|null            $current The rule being changed, null for a new one.
	 *
	 * @return array<string, mixed>|WP_Error Only the fields to write.
	 * @since 1.0.0
	 */
	private static function normalise( array $input, ?Rule $current ): array|WP_Error {
		$blank  = static::blank()->to_array();
		$merged = array_merge( null === $current ? $blank : $current->to_array(), array_intersect_key( $input, $blank ) );
		$errors = new WP_Error();
		$words  = static::words();

		$name = trim( sanitize_text_field( (string) ( $merged['name'] ?? '' ) ) );

		if ( '' === $name ) {
			$errors->add( 'name', $words['name_required'] );
		}

		$own = static::fields( $merged, $errors );

		$start = self::day( $merged['date_start'] ?? null );
		$end   = self::day( $merged['date_end'] ?? null );

		if ( false === $start || false === $end ) {
			$errors->add( 'date_start', $words['dates'] );
		} elseif ( null !== $start && null !== $end && $end < $start ) {
			$errors->add( 'date_end', $words['date_order'] );
		}

		$conditions = static::conditions( $merged['conditions'] ?? [] );

		if ( is_wp_error( $conditions ) ) {
			$errors->add( 'conditions', $conditions->get_error_message() );
		}

		$status = Values::choice( $merged['status'] ?? '', [ Rule::ACTIVE, Rule::INACTIVE ] );

		if ( null === $status || ! static::choices_valid( $merged ) ) {
			$errors->add( 'status', $words['choices'] );
		}

		if ( $errors->has_errors() ) {
			return static::error(
				'invalid',
				(string) $errors->get_error_message(),
				[
					'status' => 400,
					'field'  => $errors->get_error_code(),
					'errors' => $errors->errors,
				]
			);
		}

		$data = array_merge(
			[
				'name'        => $name,
				'description' => wp_kses_post( trim( (string) ( $merged['description'] ?? '' ) ) ),
				'status'      => $status,
			],
			$own,
			[
				'date_start' => $start,
				'date_end'   => $end,
				'conditions' => $conditions,
			]
		);

		if ( isset( $input['priority'] ) && is_numeric( $input['priority'] ) ) {
			$data['priority'] = max( 0, (int) $input['priority'] );
		}

		// On a change, write only what is different.
		if ( null !== $current ) {
			$was  = $current->to_array();
			$data = array_filter(
				$data,
				static fn( $value, string $key ): bool => ! array_key_exists( $key, $was ) || self::comparable( $was[ $key ] ) !== self::comparable( $value ),
				ARRAY_FILTER_USE_BOTH
			);
		}

		return $data;
	}

	/**
	 * Condition groups, checked against the conditions the builder offers.
	 *
	 * Refused, never trimmed: a condition the set does not offer (an add-on's,
	 * switched off), a comparison it does not have or a value it cannot use
	 * is a WP_Error naming the group and condition. Dropping one emptied its
	 * group, and a rule left with no conditions applies to every sale. So is
	 * anything that is not groups at all (see are_groups()).
	 *
	 * @param mixed $groups Groups as the builder saves them, or as JSON.
	 *
	 * @return array|WP_Error
	 * @since 1.0.0
	 */
	private static function conditions( mixed $groups ): array|WP_Error {
		if ( ! self::are_groups( $groups ) ) {
			return static::error( 'invalid', static::words()['conditions_shape'] );
		}

		$groups = Values::groups( $groups );

		if ( [] === $groups || '' === static::condition_set() ) {
			return $groups;
		}

		static::register_conditions();

		$sanitized = Sanitizer::sanitize_conditions( $groups, Registry::get_conditions( static::condition_set() ) );

		return is_wp_error( $sanitized ) ? $sanitized : Values::groups( $sanitized );
	}

	/**
	 * Whether what was given is groups as the builder saves them, or none.
	 *
	 * Values::groups() reads a stored column and leaves out what is not a
	 * group, so conditions sent in another shape -- a flat list of them, a
	 * group as a plain list, text -- read as no conditions at all.
	 *
	 * @param mixed $groups What was given, as an array or as JSON.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function are_groups( mixed $groups ): bool {
		if ( is_string( $groups ) ) {
			$groups = '' === trim( $groups ) ? [] : json_decode( $groups, true );

			if ( null === $groups ) {
				return false;
			}
		}

		if ( null === $groups ) {
			return true;
		}

		if ( ! is_array( $groups ) ) {
			return false;
		}

		foreach ( $groups as $group ) {
			if ( [] === $group ) {
				continue;
			}

			$rules = is_array( $group ) ? ( $group['rules'] ?? null ) : null;

			if ( ! is_array( $rules ) ) {
				return false;
			}

			// The builder names the condition on every row, if only as ''.
			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) || ( [] !== $rule && ! array_key_exists( 'condition', $rule ) ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * A typed day: null for none, false for something that is not a day.
	 *
	 * @param mixed $value What was given.
	 *
	 * @return string|null|false
	 * @since 1.0.0
	 */
	private static function day( mixed $value ): string|null|false {
		if ( null === $value ) {
			return null;
		}

		$day = Calendar::normalise( is_string( $value ) ? substr( trim( $value ), 0, 10 ) : $value );

		if ( null === $day ) {
			return false;
		}

		return '' === $day ? null : $day;
	}

	/**
	 * A value as it compares with what is stored.
	 *
	 * @param mixed $value A field's value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function comparable( mixed $value ): string {
		return match ( true ) {
			is_bool( $value )  => $value ? '1' : '0',
			is_array( $value ) => (string) wp_json_encode( $value ),
			is_float( $value ) => rtrim( rtrim( number_format( $value, 6, '.', '' ), '0' ), '.' ),
			default            => (string) $value,
		};
	}

	/**
	 * The position after the last rule.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private static function next_priority(): int {
		$last = 0;

		foreach ( static::all() as $rule ) {
			$last = max( $last, $rule->get_priority() + 1 );
		}

		return $last;
	}
}
