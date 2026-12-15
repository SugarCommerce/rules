<?php
/**
 * The page that adds or edits one rule.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Admin;

use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Fields\Assets as FieldAssets;
use SugarCommerce\Fields\Context\ArrayContext;
use SugarCommerce\Fields\FieldSet;
use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Ruleset;
use SugarCommerce\Rules\Values;
use WP_Error;

/**
 * The rule editor: a page of its own, reached from the list and kept out
 * of the menu, with the plugin's fields (sugarcommerce/fields) in one card
 * and the conditions builder (sugarcommerce/conditions) in the next. Saving
 * goes through Ruleset::save(), as the abilities and the import do; a
 * refusal draws the form again with what was typed and why.
 *
 * The plugin declares the fields, in the order they show, with the common
 * ones among them by name (`name`, `description`, `status` as a toggle,
 * `date_start`, `date_end`). The status toggle is read as on or off here;
 * anything else of the plugin's that needs reading differently on the way
 * in or out goes through its `display` and `input` callables.
 *
 * @since 1.0.0
 */
final class Editor {

	/**
	 * What a refused save said.
	 *
	 * @since 1.0.0
	 */
	private ?WP_Error $error = null;

	/**
	 * What was typed, when a save was refused.
	 *
	 * @since 1.0.0
	 * @var array<string, mixed>|null
	 */
	private ?array $typed = null;

	/**
	 * For a rule type.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param array<string, mixed>  $args    {
	 *     @type string   $slug       The page.
	 *     @type string   $parent     The menu it hangs off.
	 *     @type string   $list       The list's page: lit in the menu, and Back.
	 *     @type string   $capability Who may change rules.
	 *     @type string   $prefix     The form's field names start with this.
	 *     @type string   $nonce      The nonce's action.
	 *     @type callable $fields     `(): array` -- the field definitions, by name.
	 *     @type callable $display    `( array $values ): array` -- the plugin's values for the form.
	 *     @type callable $input      `( array $values ): array` -- the plugin's posted values for save().
	 *     @type callable $notices    `( Rule $rule ): void` -- warnings above the form.
	 *     @type array    $buttons    More links beside Save: label => URL.
	 *     @type array    $labels     `menu`, `add_title`, `edit_title`, `back`, `add`, `save`,
	 *                                `saved`, `gone`, `not_allowed`, `details`, `conditions`.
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
		add_action( 'admin_menu', [ $this, 'menu' ], 20 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );

		Page::hidden( $this->parent(), $this->slug(), (string) ( $this->args['list'] ?? '' ) );
	}

	/**
	 * The editor's address.
	 *
	 * @param int $id The rule; 0 to add one.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public function url( int $id = 0 ): string {
		return Page::url( $this->parent(), $this->slug(), $id > 0 ? [ 'rule' => (string) $id ] : [] );
	}

	/**
	 * Add the page.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function menu(): void {
		$hook = add_submenu_page(
			$this->parent(),
			$this->label( 'menu' ),
			$this->label( 'menu' ),
			$this->capability(),
			$this->slug(),
			[ $this, 'render' ]
		);

		if ( is_string( $hook ) ) {
			add_action( 'load-' . $hook, [ $this, 'handle' ] );
		}
	}

	/**
	 * The builder's, the fields' and the screens' assets, on this page.
	 *
	 * @param string $hook The screen's hook.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function enqueue( $hook ): void {
		if ( ! Page::is( (string) $hook, $this->slug() ) ) {
			return;
		}

		$ruleset = $this->ruleset;

		if ( '' !== $ruleset::condition_set() ) {
			$ruleset::register_conditions();
			Conditions::enqueue_editor( $ruleset::condition_set() );
		}

		( new FieldAssets() )->enqueue( $this->fields( [] )->dependencies() );
		Page::styles();
	}

	/**
	 * Save the form, before the page is drawn.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only whether the form was sent; check_admin_referer() follows.
		if ( ! isset( $_POST[ $this->prefix() ] ) ) {
			return;
		}

		check_admin_referer( $this->nonce() );

		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html( $this->label( 'not_allowed' ) ), 403 );
		}

		$ruleset = $this->ruleset;
		$input   = $this->input();
		$saved   = $ruleset::save( $input, self::id() );

		if ( is_wp_error( $saved ) ) {
			$this->error = $saved;
			$this->typed = $input;

			return;
		}

		wp_safe_redirect( add_query_arg( 'saved', '1', $this->url( $saved ) ) );
		exit;
	}

	/**
	 * Draw the page.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function render(): void {
		$ruleset = $this->ruleset;
		$id      = self::id();
		$rule    = $id > 0 ? $ruleset::get( $id ) : null;

		if ( $id > 0 && null === $rule ) {
			wp_die( esc_html( $this->label( 'gone' ) ) );
		}

		$values = $this->typed ?? ( $rule ?? $ruleset::blank() )->to_array();
		$class  = get_class( $ruleset::blank() );
		$check  = $class::from_row( array_merge( $ruleset::blank()->to_array(), $values ) );
		$list   = Page::url( $this->parent(), (string) ( $this->args['list'] ?? '' ) );
		?>
		<div class="wrap rules-editor">
			<h1 class="wp-heading-inline"><?php echo esc_html( null === $rule ? $this->label( 'add_title' ) : $this->label( 'edit_title' ) ); ?></h1>
			<a href="<?php echo esc_url( $list ); ?>" class="page-title-action"><?php echo esc_html( $this->label( 'back' ) ); ?></a>
			<hr class="wp-header-end">

			<?php $this->notices( $check ); ?>

			<form method="post" action="<?php echo esc_url( $this->url( $id ) ); ?>" class="rules-editor__form">
				<?php wp_nonce_field( $this->nonce() ); ?>

				<div class="rules-card">
					<h2><?php echo esc_html( $this->label( 'details' ) ); ?></h2>
					<?php echo $this->fields( $values )->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the fields package escapes what it draws. ?>
				</div>

				<?php if ( '' !== $ruleset::condition_set() ) : ?>
					<?php $ruleset::register_conditions(); ?>
					<div class="rules-card">
						<h2><?php echo esc_html( $this->label( 'conditions' ) ); ?></h2>
						<?php Conditions::editor( $ruleset::condition_set(), Values::groups( $values['conditions'] ?? [] ) ); ?>
					</div>
				<?php endif; ?>

				<p class="submit">
					<?php submit_button( null === $rule ? $this->label( 'add' ) : $this->label( 'save' ), 'primary', 'submit', false ); ?>
					<?php foreach ( (array) ( $this->args['buttons'] ?? [] ) as $label => $url ) : ?>
						<a class="button" href="<?php echo esc_url( (string) $url ); ?>"><?php echo esc_html( (string) $label ); ?></a>
					<?php endforeach; ?>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * The fields, as they are drawn and read.
	 *
	 * @param array<string, mixed> $values The rule's values.
	 *
	 * @return FieldSet
	 * @since 1.0.0
	 */
	public function fields( array $values ): FieldSet {
		$values['status'] = Rule::INACTIVE === ( $values['status'] ?? Rule::ACTIVE ) ? 0 : 1;

		if ( isset( $this->args['display'] ) ) {
			$values = (array) call_user_func( $this->args['display'], $values );
		}

		return new FieldSet( (array) call_user_func( $this->args['fields'] ), new ArrayContext( $values ), $this->prefix() );
	}

	/**
	 * Warnings above the form: the last save worked, why one was refused,
	 * and the plugin's own.
	 *
	 * @param Rule $rule The rule as it stands on the form.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function notices( Rule $rule ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only says the last save worked.
		if ( isset( $_GET['saved'] ) && null === $this->error ) {
			wp_admin_notice(
				esc_html( $this->label( 'saved' ) ),
				[
					'type'        => 'success',
					'dismissible' => true,
				]
			);
		}

		if ( null !== $this->error ) {
			wp_admin_notice( esc_html( $this->error->get_error_message() ), [ 'type' => 'error' ] );
		}

		if ( isset( $this->args['notices'] ) ) {
			call_user_func( $this->args['notices'], $rule );
		}
	}

	/**
	 * The form's values, as Ruleset::save() takes them.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private function input(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- handle() checked the nonce; FieldSet::sanitize() unslashes and cleans each field.
		$posted = isset( $_POST[ $this->prefix() ] ) && is_array( $_POST[ $this->prefix() ] ) ? $_POST[ $this->prefix() ] : [];
		$values = $this->fields( [] )->sanitize( $posted );

		$values['status'] = empty( $values['status'] ) ? Rule::INACTIVE : Rule::ACTIVE;

		if ( isset( $this->args['input'] ) ) {
			$values = (array) call_user_func( $this->args['input'], $values );
		}

		$ruleset = $this->ruleset;

		if ( '' !== $ruleset::condition_set() ) {
			$ruleset::register_conditions();
			// As typed: Ruleset::save() sanitizes them, and refuses -- with
			// the reason on this screen and the rows drawn again -- rather
			// than saving fewer conditions than the owner built.
			$submitted = Conditions::submitted( $ruleset::condition_set() );

			if ( null !== $submitted ) {
				$values['conditions'] = $submitted;
			}
		}

		return $values;
	}

	/**
	 * One of the page's words.
	 *
	 * @param string $key Its key.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function label( string $key ): string {
		$defaults = [
			'menu'        => __( 'Edit Rule', 'sugarcommerce' ),
			'add_title'   => __( 'Add Rule', 'sugarcommerce' ),
			'edit_title'  => __( 'Edit Rule', 'sugarcommerce' ),
			'back'        => __( 'Back to Rules', 'sugarcommerce' ),
			'add'         => __( 'Add Rule', 'sugarcommerce' ),
			'save'        => __( 'Save Rule', 'sugarcommerce' ),
			'saved'       => __( 'Rule saved.', 'sugarcommerce' ),
			'gone'        => __( 'That rule no longer exists.', 'sugarcommerce' ),
			'not_allowed' => __( 'You are not allowed to change rules.', 'sugarcommerce' ),
			'details'     => __( 'The rule', 'sugarcommerce' ),
			'conditions'  => __( 'When it applies', 'sugarcommerce' ),
		];

		return (string) ( ( (array) ( $this->args['labels'] ?? [] ) )[ $key ] ?? $defaults[ $key ] ?? '' );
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

	/**
	 * Who may change rules.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function capability(): string {
		return (string) ( $this->args['capability'] ?? 'manage_options' );
	}

	/**
	 * The form's field prefix.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function prefix(): string {
		return (string) ( $this->args['prefix'] ?? 'rule' );
	}

	/**
	 * The nonce's action.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function nonce(): string {
		return (string) ( $this->args['nonce'] ?? $this->prefix() . '_save' );
	}

	/**
	 * The rule asked for.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private static function id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which rule to show; saving checks its own nonce.
		return isset( $_GET['rule'] ) ? absint( wp_unslash( $_GET['rule'] ) ) : 0;
	}
}
