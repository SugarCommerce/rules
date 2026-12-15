<?php
/**
 * The screen that imports rules from a CSV.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Admin;

use SugarCommerce\Importers\Importers;
use SugarCommerce\Rules\Layout;
use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Ruleset;

/**
 * The import, on sugarcommerce/importers: upload the CSV the export made
 * (Ruleset::export()) or one of your own, match its columns, check it,
 * import it. Each row goes through Ruleset::import(), so it is checked as a
 * rule saved on the editor is. The plugin adds its own columns; the common
 * ones are here, and any of them can be reworded by naming it.
 *
 * @since 1.0.0
 */
final class Import {

	/**
	 * The operation's id.
	 *
	 * @since 1.0.0
	 */
	public const string OPERATION = 'rules';

	/**
	 * For a rule type.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param array<string, mixed>  $args    {
	 *     @type string $slug       The screen's id and page.
	 *     @type string $parent     The menu it hangs off.
	 *     @type string $list       The list's page, lit in the menu.
	 *     @type string $capability Who may import.
	 *     @type array  $labels     `page_title`, `menu_title`, `description`, `title`.
	 *     @type array  $columns    The plugin's columns, as sugarcommerce/importers takes them.
	 * }
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		private readonly string $ruleset,
		private readonly array $args,
	) {}

	/**
	 * Hook in.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function hooks(): void {
		add_action( 'init', [ $this, 'register' ] );

		Page::hidden( $this->parent(), $this->slug(), (string) ( $this->args['list'] ?? '' ) );
	}

	/**
	 * The screen's address.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public function url(): string {
		return Page::url( $this->parent(), $this->slug() );
	}

	/**
	 * Register the screen.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register(): void {
		$labels = (array) ( $this->args['labels'] ?? [] );

		Importers::register(
			$this->slug(),
			[
				'parent_slug' => $this->parent(),
				'menu_slug'   => $this->slug(),
				'page_title'  => (string) ( $labels['page_title'] ?? __( 'Import Rules', 'sugarcommerce' ) ),
				'menu_title'  => (string) ( $labels['menu_title'] ?? $labels['page_title'] ?? __( 'Import Rules', 'sugarcommerce' ) ),
				'capability'  => (string) ( $this->args['capability'] ?? 'manage_options' ),
				'description' => (string) ( $labels['description'] ?? __( 'Add rules from a CSV. A row with the id of a rule that is here changes that rule; any other row adds one.', 'sugarcommerce' ) ),
				'operations'  => [
					self::OPERATION => [
						'title'            => (string) ( $labels['title'] ?? __( 'Rules', 'sugarcommerce' ) ),
						'fields'           => $this->columns(),
						'batch_size'       => 50,
						'process_callback' => [ $this->ruleset, 'import' ],
					],
				],
			]
		);
	}

	/**
	 * The columns: id, name, note and status, the plugin's, then the dates
	 * and the conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public function columns(): array {
		return Layout::around(
			[
				'id'          => [
					'label'   => __( 'Id', 'sugarcommerce' ),
					'type'    => 'integer',
					'example' => '',
				],
				'name'        => [
					'label'    => __( 'Name', 'sugarcommerce' ),
					'required' => true,
					'example'  => '',
				],
				'description' => [
					'label'   => __( 'Note', 'sugarcommerce' ),
					'example' => '',
				],
				'status'      => [
					'label'   => __( 'Status', 'sugarcommerce' ),
					'options' => [ Rule::ACTIVE, Rule::INACTIVE ],
					'default' => Rule::ACTIVE,
					'example' => Rule::ACTIVE,
				],
			],
			(array) ( $this->args['columns'] ?? [] ),
			[
				'date_start' => [
					'label'   => __( 'Starts', 'sugarcommerce' ),
					'example' => '',
				],
				'date_end'   => [
					'label'   => __( 'Ends', 'sugarcommerce' ),
					'example' => '',
				],
				'conditions' => [
					'label'   => __( 'Conditions (JSON)', 'sugarcommerce' ),
					'example' => '',
				],
			]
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
	private function parent(): string {
		return (string) ( $this->args['parent'] ?? 'options-general.php' );
	}
}
