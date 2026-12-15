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
 * Screens reached from the list rather than the menu -- the editor, the
 * test page and the import -- are registered, then taken out of the menu,
 * and light the list's item while open. And the screens' stylesheet.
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
	 * Keep a screen out of the menu, and light its list's item while it is
	 * open.
	 *
	 * @param string $parent The menu it hangs off.
	 * @param string $slug   Its page.
	 * @param string $list   The list's page, to light; '' for none.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function hidden( string $parent, string $slug, string $list ): void {
		add_action(
			'admin_menu',
			static function () use ( $parent, $slug ): void {
				remove_submenu_page( $parent, $slug );
			},
			999
		);

		if ( '' !== $list ) {
			add_filter( 'submenu_file', static fn( $file ) => $slug === self::current() ? $list : $file );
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
}
