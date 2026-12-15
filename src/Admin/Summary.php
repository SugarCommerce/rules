<?php
/**
 * The first few rules, in a compact table: for a settings screen.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Admin;

use SugarCommerce\Rules\Rule;
use SugarCommerce\Rules\Ruleset;

/**
 * Where a shop keeps a rule type in its settings rather than its menu: a
 * list table the settings screen's whole width, above or below its form
 * rows rather than in one of them. The first rules in the order they are
 * checked (the order decides which wins), each name linked to its editor,
 * the plugin's columns -- what it does, when -- and whether it is on; with
 * none, one row that says so. Its foot holds the plugin's buttons (add a
 * rule, test one) and a link to the whole list, where rules are reordered
 * and changed in bulk. Links and buttons only, no form of its own: it may
 * sit inside the settings form.
 *
 * Reads the rules the Ruleset already read this request: no query of its own.
 *
 * @since 1.0.0
 */
final class Summary {

	/**
	 * How many rules it shows.
	 *
	 * @since 1.0.0
	 */
	public const int LIMIT = 10;

	/**
	 * Draw it.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param array<string, mixed>  $args {
	 *     @type callable $editor_url `( int $id ): string`.
	 *     @type string   $list_url   The whole list.
	 *     @type array    $columns    The plugin's: key => { label, callback: `( Rule $rule ): string` (escaped HTML) }.
	 *     @type callable $state      `( Rule $rule ): string` -- on or off, as HTML (the shop's own
	 *                                badge, say); the Ruleset's word for it by default.
	 *     @type array    $buttons    In the table's foot: label => URL; the first is the main one.
	 *     @type int      $limit      How many rules; LIMIT by default.
	 *     @type array    $labels     `intro`, `empty`, `name`, `state`, `all` (%s: how many),
	 *                                `manage`, `class` (the wrapper's own class).
	 * }
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function render( string $ruleset, array $args ): void {
		$rules   = $ruleset::all();
		$limit   = max( 1, (int) ( $args['limit'] ?? self::LIMIT ) );
		$shown   = array_slice( $rules, 0, $limit );
		$labels  = self::labels( (array) ( $args['labels'] ?? [] ) );
		$columns = (array) ( $args['columns'] ?? [] );
		$span    = count( $columns ) + 2;
		?>
		<div class="<?php echo esc_attr( trim( 'rules-summary ' . $labels['class'] ) ); ?>">
			<?php if ( '' !== $labels['intro'] ) : ?>
				<p class="rules-summary__intro"><?php echo esc_html( $labels['intro'] ); ?></p>
			<?php endif; ?>

			<table class="wp-list-table widefat fixed striped rules-summary__table">
				<thead>
					<tr>
						<th scope="col" class="column-primary column-name"><?php echo esc_html( $labels['name'] ); ?></th>
						<?php foreach ( $columns as $key => $column ) : ?>
							<th scope="col" class="column-<?php echo esc_attr( (string) $key ); ?>"><?php echo esc_html( (string) $column['label'] ); ?></th>
						<?php endforeach; ?>
						<th scope="col" class="column-state"><?php echo esc_html( $labels['state'] ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( [] === $shown ) : ?>
						<tr class="no-items rules-summary__empty">
							<td colspan="<?php echo esc_attr( (string) $span ); ?>"><?php echo esc_html( $labels['empty'] ); ?></td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $shown as $rule ) : ?>
						<tr class="is-expanded">
							<td class="column-primary column-name" data-colname="<?php echo esc_attr( $labels['name'] ); ?>">
								<a class="row-title" href="<?php echo esc_url( (string) call_user_func( $args['editor_url'], $rule->get_id() ) ); ?>"><?php echo esc_html( $rule->get_name() ); ?></a>
							</td>
							<?php foreach ( $columns as $key => $column ) : ?>
								<td class="column-<?php echo esc_attr( (string) $key ); ?>" data-colname="<?php echo esc_attr( (string) $column['label'] ); ?>">
									<?php echo call_user_func( $column['callback'], $rule ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's cell, escaped where it is made. ?>
								</td>
							<?php endforeach; ?>
							<td class="column-state" data-colname="<?php echo esc_attr( $labels['state'] ); ?>">
								<?php echo self::state( $ruleset, $rule, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in state(). ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr>
						<td colspan="<?php echo esc_attr( (string) $span ); ?>">
							<div class="rules-summary__foot">
								<?php self::buttons( (array) ( $args['buttons'] ?? [] ) ); ?>
								<?php if ( [] !== $rules && ! empty( $args['list_url'] ) ) : ?>
									<a class="rules-summary__more" href="<?php echo esc_url( (string) $args['list_url'] ); ?>">
										<?php
										echo esc_html(
											count( $rules ) > $limit
												? sprintf( $labels['all'], number_format_i18n( count( $rules ) ) )
												: $labels['manage']
										);
										?>
									</a>
								<?php endif; ?>
							</div>
						</td>
					</tr>
				</tfoot>
			</table>
		</div>
		<?php
	}

	/**
	 * The plugin's buttons, the first the main one.
	 *
	 * @param array<string, string> $buttons Label => URL.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function buttons( array $buttons ): void {
		if ( [] === $buttons ) {
			return;
		}

		$first = true;
		?>
		<span class="rules-summary__buttons">
			<?php foreach ( $buttons as $label => $url ) : ?>
				<a class="button<?php echo $first ? ' button-primary' : ''; ?>" href="<?php echo esc_url( (string) $url ); ?>"><?php echo esc_html( (string) $label ); ?></a>
				<?php $first = false; ?>
			<?php endforeach; ?>
		</span>
		<?php
	}

	/**
	 * Whether a rule is on, as HTML.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param Rule                  $rule    The rule.
	 * @param array<string, mixed>  $args    See render().
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function state( string $ruleset, Rule $rule, array $args ): string {
		if ( isset( $args['state'] ) ) {
			return (string) call_user_func( $args['state'], $rule );
		}

		return esc_html( $ruleset::describe_state( $rule ) );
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
				'intro'  => '',
				'empty'  => __( 'No rules yet.', 'sugarcommerce' ),
				'name'   => __( 'Name', 'sugarcommerce' ),
				'state'  => __( 'Status', 'sugarcommerce' ),
				/* translators: %s: how many rules there are. */
				'all'    => __( 'View all %s rules', 'sugarcommerce' ),
				'manage' => __( 'Change the order, or switch several on or off', 'sugarcommerce' ),
				'class'  => '',
			],
			array_map( 'strval', $own )
		);
	}
}
