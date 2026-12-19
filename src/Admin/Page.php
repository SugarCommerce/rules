<?php
/**
 * What the rule screens share.
 *
 * @package     SugarCommerce\Rules
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Rules\Admin;

use SugarCommerce\Plugin\Assets;
use SugarCommerce\Rules\Utils\Runtime;

/**
 * Screens reached from a link rather than the menu -- the list, the
 * editor and the test page -- are registered, then taken out of the menu,
 * and light another item while open (the shop's settings, say). And the
 * screens' stylesheet and script.
 *
 * @since 1.0.0
 */
final class Page {

	/**
	 * A screen's address.
	 *
	 * @param string                $parent The menu it hangs off.
	 * @param string                $slug   Its page.
	 * @param array<string, string> $args   More query arguments.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public static function url( string $parent, string $slug, array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => $slug ], $args ), admin_url( $parent ) );
	}

	/**
	 * The admin page asked for.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is changed.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
	}

	/**
	 * Keep a screen out of the menu, and light another item while it is
	 * open.
	 *
	 * The item stays in the menu until `admin_head`, after WordPress has
	 * checked the page: since WordPress 7.2 a page it cannot find a parent
	 * for in the menu is answered with "The requested page does not exist",
	 * so one taken out on `admin_menu` could no longer be opened. The menu
	 * is drawn after `admin_head`, so the item is still never shown.
	 *
	 * @param string $parent The menu it hangs off.
	 * @param string $slug   Its page.
	 * @param string $light  The submenu item to light (a page slug); '' for none.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function hidden( string $parent, string $slug, string $light ): void {
		add_action(
			'admin_head',
			static function () use ( $parent, $slug ): void {
				remove_submenu_page( $parent, $slug );
			}
		);

		if ( '' !== $light ) {
			// After sugarcommerce/list-tables, which lights a table's own page.
			add_filter( 'submenu_file', static fn( $file ) => $slug === self::current() ? $light : $file, 20 );
		}
	}

	/**
	 * Whether a screen's hook is a page's.
	 *
	 * @param string $hook The screen's hook.
	 * @param string $slug The page.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is( string $hook, string $slug ): bool {
		return '' !== $slug && str_ends_with( $hook, $slug );
	}

	/**
	 * The rule screens' stylesheet.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function styles(): void {
		Assets::enqueue_style( Runtime::handle(), __FILE__, 'css/rules.css' );
	}

	/**
	 * The rule screens' script: boxes shown only for some choices
	 * (`data-rules-show`), quantities that follow a product select
	 * (`data-rules-quantities`), and links that ask first
	 * (`data-rules-confirm`).
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function script(): void {
		Assets::enqueue_script( Runtime::handle(), __FILE__, 'js/rules.js', [ 'jquery' ] );
	}
}
