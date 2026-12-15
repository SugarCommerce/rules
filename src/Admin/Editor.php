<?php
/**
 * The page that adds or edits one rule: WordPress's post editor look.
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
use SugarCommerce\Rules\Ruleset;
use SugarCommerce\Rules\Values;

/**
 * The rule editor's frame, laid out as WordPress lays out a post: the
 * name as the big title, the plugin's boxes down the main column, a Save
 * box (on or off, Save, Delete) and the plugin's other boxes down the
 * side, each box folding as a post's do and remembered per person.
 *
 * The frame draws; the plugin registers the page, draws what goes in its
 * boxes (in the shop's own controls) and saves, through Ruleset::save()
 * as the abilities and the import do. The conditions builder
 * (sugarcommerce/conditions) is a box like any other: conditions_box().
 *
 * @since 1.0.0
 */
final class Editor {

	/**
	 * The assets the frame needs: WordPress's box folding, the screens'
	 * stylesheet and script, and the conditions builder's when the rule
	 * type has conditions.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function enqueue( string $ruleset ): void {
		wp_enqueue_script( 'postbox' );

		if ( '' !== $ruleset::condition_set() ) {
			$ruleset::register_conditions();
			Conditions::enqueue_editor( $ruleset::condition_set() );
		}

		Page::styles();
		Page::script();
	}

	/**
	 * Draw the page.
	 *
	 * @param array<string, mixed> $args {
	 *     @type string   $heading The page's heading: "Add Fee Rule".
	 *     @type array    $back    { label, url } -- the link beside the heading.
	 *     @type string   $action  Where the form posts; '' for this page.
	 *     @type callable $hidden  `(): void` -- the form's hidden inputs (its action and nonce).
	 *     @type array    $title   { name, value, label, placeholder } -- the name, as the big title.
	 *     @type array    $main    Boxes down the main column: id => { title, render: `(): void` }.
	 *     @type array    $side    Boxes down the side, under Save: id => { title, render }.
	 *     @type array    $save    The Save box: { title, status: `(): void`, submit, delete: { url, label, confirm } }.
	 * }
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function render( array $args ): void {
		$title = (array) ( $args['title'] ?? [] );
		$back  = (array) ( $args['back'] ?? [] );
		$save  = (array) ( $args['save'] ?? [] );
		$page  = self::screen();
		?>
		<div class="wrap rules-editor">
			<h1 class="wp-heading-inline"><?php echo esc_html( (string) ( $args['heading'] ?? '' ) ); ?></h1>
			<?php if ( ! empty( $back['url'] ) ) : ?>
				<a href="<?php echo esc_url( (string) $back['url'] ); ?>" class="page-title-action"><?php echo esc_html( (string) ( $back['label'] ?? '' ) ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">

			<form method="post" action="<?php echo esc_url( (string) ( $args['action'] ?? '' ) ); ?>" id="post" class="rules-editor__form">
				<?php
				if ( isset( $args['hidden'] ) ) {
					call_user_func( $args['hidden'] );
				}

				// Remembers which boxes a person folded (postbox.js).
				wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce', false );
				?>
				<div id="poststuff">
					<div id="post-body" class="metabox-holder columns-2">
						<div id="post-body-content">
							<div id="titlediv">
								<div id="titlewrap">
									<label class="screen-reader-text" id="title-prompt-text" for="title"><?php echo esc_html( (string) ( $title['label'] ?? '' ) ); ?></label>
									<input type="text" name="<?php echo esc_attr( (string) ( $title['name'] ?? 'name' ) ); ?>" size="30" value="<?php echo esc_attr( (string) ( $title['value'] ?? '' ) ); ?>" id="title" spellcheck="true" autocomplete="off" required maxlength="200" placeholder="<?php echo esc_attr( (string) ( $title['placeholder'] ?? '' ) ); ?>" />
								</div>
							</div>
						</div>

						<div id="postbox-container-1" class="postbox-container">
							<?php
							self::box( 'submitdiv', (string) ( $save['title'] ?? __( 'Save', 'sugarcommerce' ) ), static fn() => self::save_box( $save ), $page );

							foreach ( (array) ( $args['side'] ?? [] ) as $id => $box ) {
								self::box( (string) $id, (string) $box['title'], $box['render'], $page );
							}
							?>
						</div>

						<div id="postbox-container-2" class="postbox-container">
							<?php
							foreach ( (array) ( $args['main'] ?? [] ) as $id => $box ) {
								self::box( (string) $id, (string) $box['title'], $box['render'], $page );
							}
							?>
						</div>
					</div>
					<br class="clear" />
				</div>
			</form>
		</div>
		<script>
			jQuery( function () {
				if ( window.postboxes ) {
					window.postboxes.add_postbox_toggles( <?php echo wp_json_encode( $page ); ?> );
				}
			} );
		</script>
		<?php
	}

	/**
	 * A box's render callable: the conditions builder with the rule's groups.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 * @param mixed                 $groups  The rule's conditions (or what was typed).
	 *
	 * @return callable
	 * @since 1.0.0
	 */
	public static function conditions_box( string $ruleset, mixed $groups ): callable {
		return static function () use ( $ruleset, $groups ): void {
			$ruleset::register_conditions();
			Conditions::editor( $ruleset::condition_set(), Values::groups( $groups ) );
		};
	}

	/**
	 * The conditions as posted, as Ruleset::save() takes them: as typed, so
	 * a refusal draws them again rather than saving fewer than were built.
	 *
	 * @param class-string<Ruleset> $ruleset The rule type's service.
	 *
	 * @return array|null Null when the form had no builder.
	 * @since 1.0.0
	 */
	public static function posted_conditions( string $ruleset ): ?array {
		if ( '' === $ruleset::condition_set() ) {
			return null;
		}

		$ruleset::register_conditions();

		return Conditions::submitted( $ruleset::condition_set() );
	}

	/**
	 * One box, folded if the person folded it last time.
	 *
	 * @param string   $id     Its id.
	 * @param string   $title  Its heading.
	 * @param callable $render Draws what is in it.
	 * @param string   $page   The screen, for who folded what.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function box( string $id, string $title, callable $render, string $page ): void {
		$closed = in_array( $id, self::closed( $page ), true ) ? ' closed' : '';
		?>
		<div id="<?php echo esc_attr( $id ); ?>" class="postbox<?php echo esc_attr( $closed ); ?>">
			<div class="postbox-header">
				<h2 class="hndle"><?php echo esc_html( $title ); ?></h2>
				<div class="handle-actions hide-if-no-js">
					<button type="button" class="handlediv" aria-expanded="<?php echo '' === $closed ? 'true' : 'false'; ?>">
						<span class="screen-reader-text">
							<?php
							/* translators: %s: a box's heading. */
							echo esc_html( sprintf( __( 'Toggle panel: %s', 'sugarcommerce' ), $title ) );
							?>
						</span>
						<span class="toggle-indicator" aria-hidden="true"></span>
					</button>
				</div>
			</div>
			<div class="inside">
				<?php call_user_func( $render ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The Save box: on or off, Save, and Delete for a saved rule -- the
	 * post editor's Publish box without drafts or visibility.
	 *
	 * @param array<string, mixed> $save { status, submit, delete: { url, label, confirm } }.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function save_box( array $save ): void {
		$delete = (array) ( $save['delete'] ?? [] );
		?>
		<div class="submitbox" id="submitpost">
			<?php if ( isset( $save['status'] ) ) : ?>
				<div id="minor-publishing">
					<div class="misc-pub-section rules-editor__status">
						<?php call_user_func( $save['status'] ); ?>
					</div>
				</div>
			<?php endif; ?>
			<div id="major-publishing-actions">
				<?php if ( ! empty( $delete['url'] ) ) : ?>
					<div id="delete-action">
						<a class="submitdelete deletion" href="<?php echo esc_url( (string) $delete['url'] ); ?>" data-rules-confirm="<?php echo esc_attr( (string) ( $delete['confirm'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $delete['label'] ?? __( 'Delete', 'sugarcommerce' ) ) ); ?></a>
					</div>
				<?php endif; ?>
				<div id="publishing-action">
					<?php submit_button( (string) ( $save['submit'] ?? __( 'Save', 'sugarcommerce' ) ), 'primary large', 'save', false ); ?>
				</div>
				<div class="clear"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * The boxes a person folded on this screen.
	 *
	 * @param string $page The screen.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function closed( string $page ): array {
		$closed = get_user_option( 'closedpostboxes_' . $page );

		return is_array( $closed ) ? array_map( 'strval', $closed ) : [];
	}

	/**
	 * The screen's id, as postbox.js saves folded boxes under it.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function screen(): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return null === $screen ? 'rules-editor' : (string) $screen->id;
	}
}
