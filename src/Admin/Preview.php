<?php
/**
 * The page that tests made-up input against the rules.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Admin;

use SugarCommerce\Fields\Assets as FieldAssets;
use SugarCommerce\Fields\Context\ArrayContext;
use SugarCommerce\Fields\FieldSet;
use SugarCommerce\Rules\Verdict;

/**
 * "Test a cart", "Test a sale": make up what the rules judge, and see which
 * would apply and why, each condition's answer, and what it comes to.
 * Nothing is saved. The form beside the answer where there is room.
 *
 * The plugin declares the form's fields and runs the test -- its snapshot,
 * through its engine, described as plain values -- and says what the
 * totals are and how an applied rule's amount reads. The verdicts are drawn
 * here: each rule linked to its editor, applied or not, the reason, and its
 * conditions as Yes, No or Not known yet.
 *
 * @since 1.0.0
 */
final class Preview {

	/**
	 * For a rule type.
	 *
	 * @param array<string, mixed> $args {
	 *     @type string   $slug       The page.
	 *     @type string   $parent     The menu it hangs off.
	 *     @type string   $list       The list's page: lit in the menu, and Back.
	 *     @type string   $capability Who may use it.
	 *     @type string   $prefix     The form's field names start with this.
	 *     @type string   $nonce      The nonce's action.
	 *     @type callable $fields     `(): array` -- the form's field definitions.
	 *     @type callable $defaults   `(): array` -- the form before a test.
	 *     @type callable $run        `( array $values ): array|WP_Error` -- the test: `rules`
	 *                                is a list of { id, name, result, reason, checks }.
	 *     @type callable $totals     `( array $result ): array` -- [ label, value ] rows; the last is the total.
	 *     @type callable $amount     `( array $rule ): string` -- an applied rule's amount.
	 *     @type callable $editor_url `( int $id ): string`.
	 *     @type array    $labels     `title`, `back`, `intro`, `submit`, `heading`, `empty`,
	 *                                `no_rules`, `yes`, `no`, `unknown`, `group`.
	 * }
	 *
	 * @since 1.0.0
	 */
	public function __construct( private readonly array $args ) {}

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
	 * The page's address.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public function url(): string {
		return Page::url( $this->parent(), $this->slug() );
	}

	/**
	 * Add the page.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function menu(): void {
		add_submenu_page(
			$this->parent(),
			$this->label( 'title' ),
			$this->label( 'title' ),
			(string) ( $this->args['capability'] ?? 'manage_options' ),
			$this->slug(),
			[ $this, 'render' ]
		);
	}

	/**
	 * The fields' and the screens' assets, on this page.
	 *
	 * @param string $hook The screen's hook.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function enqueue( $hook ): void {
		if ( Page::is( (string) $hook, $this->slug() ) ) {
			( new FieldAssets() )->enqueue( $this->fields( [] )->dependencies() );
			Page::styles();
		}
	}

	/**
	 * Draw the page: the form, and what the rules make of it.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function render(): void {
		$prefix = $this->prefix();
		$values = [];
		$result = null;

		if ( isset( $_POST[ $prefix ] ) && check_admin_referer( $this->nonce() ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- FieldSet::sanitize() unslashes and cleans each field.
			$values = $this->fields( [] )->sanitize( is_array( $_POST[ $prefix ] ) ? $_POST[ $prefix ] : [] );
			$result = call_user_func( $this->args['run'], $values );
		}

		if ( [] === $values && isset( $this->args['defaults'] ) ) {
			$values = (array) call_user_func( $this->args['defaults'] );
		}
		?>
		<div class="wrap rules-preview">
			<h1 class="wp-heading-inline"><?php echo esc_html( $this->label( 'title' ) ); ?></h1>
			<a href="<?php echo esc_url( Page::url( $this->parent(), (string) ( $this->args['list'] ?? '' ) ) ); ?>" class="page-title-action"><?php echo esc_html( $this->label( 'back' ) ); ?></a>
			<hr class="wp-header-end">
			<p class="rules-preview__intro"><?php echo esc_html( $this->label( 'intro' ) ); ?></p>

			<div class="rules-preview__layout">
				<form method="post" action="<?php echo esc_url( $this->url() ); ?>" class="rules-preview__form rules-card">
					<?php wp_nonce_field( $this->nonce() ); ?>
					<?php echo $this->fields( $values )->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the fields package escapes what it draws. ?>
					<p class="submit"><?php submit_button( $this->label( 'submit' ), 'primary', 'submit', false ); ?></p>
				</form>

				<div class="rules-preview__result">
					<?php $this->result( $result ); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The form.
	 *
	 * @param array<string, mixed> $values What was typed.
	 *
	 * @return FieldSet
	 * @since 1.0.0
	 */
	public function fields( array $values ): FieldSet {
		return new FieldSet( (array) call_user_func( $this->args['fields'] ), new ArrayContext( $values ), $this->prefix() );
	}

	/**
	 * What the rules made of it.
	 *
	 * @param array|\WP_Error|null $result The test's answer, or null before a test.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function result( $result ): void {
		if ( null === $result ) {
			?>
			<div class="rules-preview__empty">
				<h2><?php echo esc_html( $this->label( 'heading' ) ); ?></h2>
				<p><?php echo esc_html( $this->label( 'empty' ) ); ?></p>
			</div>
			<?php
			return;
		}

		if ( is_wp_error( $result ) ) {
			wp_admin_notice( esc_html( $result->get_error_message() ), [ 'type' => 'error' ] );

			return;
		}

		$rows = isset( $this->args['totals'] ) ? array_values( (array) call_user_func( $this->args['totals'], $result ) ) : [];
		$last = count( $rows ) - 1;
		?>
		<h2><?php echo esc_html( $this->label( 'heading' ) ); ?></h2>
		<?php if ( [] !== $rows ) : ?>
			<table class="widefat rules-preview__totals">
				<tbody>
					<?php foreach ( $rows as $index => [ $label, $value ] ) : ?>
						<tr<?php echo $index === $last ? ' class="rules-preview__total"' : ''; ?>><th scope="row"><?php echo esc_html( (string) $label ); ?></th><td><?php echo esc_html( (string) $value ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( [] === (array) ( $result['rules'] ?? [] ) ) : ?>
			<p><?php echo esc_html( $this->label( 'no_rules' ) ); ?></p>
			<?php
			return;
		endif;
		?>

		<ol class="rules-preview__rules">
			<?php foreach ( $result['rules'] as $rule ) : ?>
				<?php $applied = Verdict::APPLIED === $rule['result']; ?>
				<li class="rules-preview__rule <?php echo $applied ? 'is-applied' : 'is-skipped'; ?>">
					<div class="rules-preview__rule-head">
						<a href="<?php echo esc_url( (string) call_user_func( $this->args['editor_url'], (int) $rule['id'] ) ); ?>"><strong><?php echo esc_html( $rule['name'] ); ?></strong></a>
						<span class="rules-preview__amount"><?php echo $applied && isset( $this->args['amount'] ) ? esc_html( (string) call_user_func( $this->args['amount'], $rule ) ) : '<span aria-hidden="true">&mdash;</span>'; ?></span>
					</div>
					<p class="rules-preview__reason"><?php echo esc_html( $rule['reason'] ); ?></p>
					<?php $this->checks( (array) ( $rule['checks'] ?? [] ) ); ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	/**
	 * A rule's conditions, each with its answer, and its group when there
	 * is more than one.
	 *
	 * @param array $checks The checks.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function checks( array $checks ): void {
		if ( [] === $checks ) {
			return;
		}

		$grouped = count( array_unique( array_column( $checks, 'group' ) ) ) > 1;
		?>
		<ul class="rules-preview__checks">
			<?php foreach ( $checks as $check ) : ?>
				<li class="<?php echo esc_attr( self::check_class( $check['met'] ) ); ?>">
					<?php echo esc_html( $this->check_word( $check['met'] ) ); ?>
					<?php echo esc_html( $check['label'] ); ?>
					<?php if ( $grouped ) : ?>
						<span class="rules-meta"><?php echo esc_html( sprintf( $this->label( 'group' ), $check['group'] ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * A check's class.
	 *
	 * @param bool|null $met Whether it holds; null when it cannot be told yet.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function check_class( ?bool $met ): string {
		return match ( $met ) {
			true    => 'is-met',
			false   => 'is-unmet',
			default => 'is-unknown',
		};
	}

	/**
	 * A check's word.
	 *
	 * @param bool|null $met Whether it holds; null when it cannot be told yet.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function check_word( ?bool $met ): string {
		return match ( $met ) {
			true    => $this->label( 'yes' ),
			false   => $this->label( 'no' ),
			default => $this->label( 'unknown' ),
		};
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
			'title'    => __( 'Test the Rules', 'sugarcommerce' ),
			'back'     => __( 'Back to Rules', 'sugarcommerce' ),
			'intro'    => __( 'Make something up to see which rules would apply to it, and why. Nothing is saved.', 'sugarcommerce' ),
			'submit'   => __( 'Test', 'sugarcommerce' ),
			'heading'  => __( 'What would apply', 'sugarcommerce' ),
			'empty'    => __( 'Fill in the form and press the button to see each rule’s answer here.', 'sugarcommerce' ),
			'no_rules' => __( 'There are no rules yet.', 'sugarcommerce' ),
			'yes'      => __( 'Yes:', 'sugarcommerce' ),
			'no'       => __( 'No:', 'sugarcommerce' ),
			'unknown'  => __( 'Not known yet:', 'sugarcommerce' ),
			/* translators: %d: a group of conditions' number. */
			'group'    => __( 'group %d', 'sugarcommerce' ),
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
	 * The form's field prefix.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function prefix(): string {
		return (string) ( $this->args['prefix'] ?? 'rules_test' );
	}

	/**
	 * The nonce's action.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function nonce(): string {
		return (string) ( $this->args['nonce'] ?? $this->prefix() . '_run' );
	}
}
