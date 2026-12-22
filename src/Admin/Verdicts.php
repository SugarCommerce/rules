<?php
/**
 * What a test made of the rules.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Admin;

use SugarCommerce\Rules\Verdict;
use WP_Error;

/**
 * "Test a cart", "Test a sale": the answer. The plugin draws the form in
 * the shop's own controls and runs the test -- its snapshot, through its
 * engine, described as plain values -- and this draws what came of it:
 * the totals, then each rule linked to its editor, applied or not, the
 * reason, and its conditions as Yes, No or Not known yet.
 *
 * @since 1.0.0
 */
final class Verdicts {

	/**
	 * Draw the answer.
	 *
	 * @param array|WP_Error|null  $result The test's answer (`rules` is a list of
	 *                                     { id, name, result, reason, checks }); null before a test.
	 * @param array<string, mixed> $args {
	 *     @type callable $totals     `( array $result ): array` -- [ label, value ] rows; the last is the total.
	 *     @type callable $amount     `( array $rule ): string` -- an applied rule's amount.
	 *     @type string   $amounts    `figure` (default: a short figure to the right of the name) or
	 *                                `sentence` (what the rule does, in words: its own line, wrapping).
	 *     @type callable $badge      `( bool $applied ): string` -- the applied or not mark, as HTML
	 *                                (the shop's own badge, say); plain words by default.
	 *     @type callable $editor_url `( int $id ): string`.
	 *     @type int      $focus      A rule to pick out (the one the test was opened from).
	 *     @type array    $labels     `heading`, `empty`, `no_rules`, `applied`, `skipped`,
	 *                                `yes`, `no`, `unknown`, `group`.
	 * }
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function render( array|WP_Error|null $result, array $args ): void {
		$labels = self::labels( (array) ( $args['labels'] ?? [] ) );
		?>
		<div class="rules-verdicts<?php echo 'sentence' === ( $args['amounts'] ?? 'figure' ) ? ' rules-verdicts--sentences' : ''; ?>">
			<h2 class="rules-verdicts__heading"><?php echo esc_html( $labels['heading'] ); ?></h2>
			<?php
			if ( null === $result ) {
				printf( '<p class="rules-verdicts__empty">%s</p>', esc_html( $labels['empty'] ) );
			} elseif ( is_wp_error( $result ) ) {
				printf( '<p class="rules-verdicts__error">%s</p>', esc_html( $result->get_error_message() ) );
			} else {
				self::answer( $result, $args, $labels );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The totals and each rule's verdict.
	 *
	 * @param array                 $result The test's answer.
	 * @param array<string, mixed>  $args   See render().
	 * @param array<string, string> $labels The words.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function answer( array $result, array $args, array $labels ): void {
		$rows = isset( $args['totals'] ) ? array_values( (array) call_user_func( $args['totals'], $result ) ) : [];
		$last = count( $rows ) - 1;
		?>
		<?php if ( [] !== $rows ) : ?>
			<table class="widefat rules-verdicts__totals">
				<tbody>
					<?php foreach ( $rows as $index => [ $label, $value ] ) : ?>
						<tr<?php echo $index === $last ? ' class="rules-verdicts__total"' : ''; ?>><th scope="row"><?php echo esc_html( (string) $label ); ?></th><td><?php echo esc_html( (string) $value ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( [] === (array) ( $result['rules'] ?? [] ) ) : ?>
			<p class="rules-verdicts__empty"><?php echo esc_html( $labels['no_rules'] ); ?></p>
			<?php
			return;
		endif;
		?>

		<ol class="rules-verdicts__rules">
			<?php foreach ( $result['rules'] as $rule ) : ?>
				<?php
				$applied = Verdict::APPLIED === $rule['result'];
				$focused = (int) ( $args['focus'] ?? 0 ) > 0 && (int) $rule['id'] === (int) $args['focus'];
				?>
				<li class="rules-verdicts__rule <?php echo $applied ? 'is-applied' : 'is-skipped'; ?><?php echo $focused ? ' is-focused' : ''; ?>">
					<div class="rules-verdicts__rule-head">
						<a class="rules-verdicts__name" href="<?php echo esc_url( (string) call_user_func( $args['editor_url'], (int) $rule['id'] ) ); ?>"><?php echo esc_html( $rule['name'] ); ?></a>
						<?php
						echo isset( $args['badge'] )
							? call_user_func( $args['badge'], $applied ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's badge, escaped where it is made.
							: '<span class="rules-verdicts__state">' . esc_html( $applied ? $labels['applied'] : $labels['skipped'] ) . '</span>';
						?>
						<?php if ( $applied && isset( $args['amount'] ) ) : ?>
							<span class="rules-verdicts__amount"><?php echo esc_html( (string) call_user_func( $args['amount'], $rule ) ); ?></span>
						<?php endif; ?>
					</div>
					<p class="rules-verdicts__reason"><?php echo esc_html( $rule['reason'] ); ?></p>
					<?php self::checks( (array) ( $rule['checks'] ?? [] ), $labels ); ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	/**
	 * A rule's conditions, each with its answer, and its group when there
	 * is more than one.
	 *
	 * @param array                 $checks The checks.
	 * @param array<string, string> $labels The words.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function checks( array $checks, array $labels ): void {
		if ( [] === $checks ) {
			return;
		}

		$grouped = count( array_unique( array_column( $checks, 'group' ) ) ) > 1;
		?>
		<ul class="rules-verdicts__checks">
			<?php foreach ( $checks as $check ) : ?>
				<li class="<?php echo esc_attr( self::check_class( $check['met'] ) ); ?>">
					<?php echo esc_html( self::check_word( $check['met'], $labels ) ); ?>
					<?php echo esc_html( $check['label'] ); ?>
					<?php if ( $grouped ) : ?>
						<span class="rules-meta"><?php echo esc_html( sprintf( $labels['group'], $check['group'] ) ); ?></span>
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
	 * @param bool|null             $met    Whether it holds; null when it cannot be told yet.
	 * @param array<string, string> $labels The words.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function check_word( ?bool $met, array $labels ): string {
		return match ( $met ) {
			true    => $labels['yes'],
			false   => $labels['no'],
			default => $labels['unknown'],
		};
	}

	/**
	 * The words: the defaults, with the plugin's over them.
	 *
	 * @param array<string, string> $own The plugin's.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	private static function labels( array $own ): array {
		return array_merge(
			[
				'heading'  => __( 'What would apply', 'sugarcommerce' ),
				'empty'    => __( 'Fill in the form and press the button to see each rule’s answer here.', 'sugarcommerce' ),
				'no_rules' => __( 'There are no rules yet.', 'sugarcommerce' ),
				'applied'  => __( 'Applied', 'sugarcommerce' ),
				'skipped'  => __( 'Not applied', 'sugarcommerce' ),
				'yes'      => __( 'Yes:', 'sugarcommerce' ),
				'no'       => __( 'No:', 'sugarcommerce' ),
				'unknown'  => __( 'Not known yet:', 'sugarcommerce' ),
				/* translators: %d: a group of conditions' number. */
				'group'    => __( 'group %d', 'sugarcommerce' ),
			],
			array_map( 'strval', $own )
		);
	}
}
