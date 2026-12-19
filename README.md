# Rules

The service and the screens every "when it matches, do this" plugin builds
again -- fee rules, commission rates, referral rates, rewards, checkout
rules -- so a plugin writes only what its rules do.

## What it does

A plugin whose shop owner builds rules ends up writing the same things
each time: a table of rules kept in the owner's order, switched on and off,
with a first and last day, copied, imported and exported; a list with a
switch on every row and drag to reorder; a short table of the first rules
for a settings screen; an editor with a conditions builder; a page that
says which rules would apply and why; and abilities so an assistant, the
REST API and WP-CLI can do all of it. This is that, on
sugarcommerce/conditions and list-tables. The forms' controls are the shop's
own (EDD's, say): the plugin draws them into the frames here.

A plugin declares its rule's own fields, where it keeps them, the
conditions its rules can ask about, what a rule does when it applies, and
its list's columns. It does not handle storage (the table stays the
plugin's, registered the shop's own way), money, carts, or the CSV screens
(the export and import read and write rows through the service, on the
shop's own import and export tools): there is nothing about EDD or
WooCommerce in here.

## Features

* Read every rule in one query a request, however many screens and checks ask
* Save, switch, copy (under the original, switched off), reorder, remove, import and export rules through one service the screens, abilities and engine share
* Refuse a rule with the field to fix: name, dates, unknown conditions, the plugin's own fields
* Judge rules against anything -- a cart, a sale, a referral -- and get a verdict for each with its reason and every condition's answer
* Combine rules that match: every one, the first, the largest or the smallest, in buckets of your own
* Draw the list from a description, kept out of the menu if you like, lighting another item
* Draw a settings table of the first rules in the order they are checked, with a link to the rest
* Draw the editor as WordPress draws a post -- big title, boxes, a Save box with on or off and Delete -- with the conditions builder as a box
* Draw a test's answer: totals, and each rule applied or not, why, and every condition's answer
* Register list, get, create, update, switch, copy, reorder, delete and list-conditions abilities

## Installation

```bash
composer require sugarcommerce/rules
```

## Quick start

A plugin's rule class holds its own fields; the common ones (`id`, `name`,
`description`, `status`, `priority`, `date_start`, `date_end`,
`conditions`) come from the trait:

```php
use SugarCommerce\Rules\{Rule, Ruleset, Store, Values, Evaluator, Stacking};
use SugarCommerce\Rules\Stores\FunctionStore;
use SugarCommerce\Rules\Traits\CoreFields;

final class Rate implements Rule {
	use CoreFields;

	public function __construct(
		public readonly int $id = 0, public readonly string $name = '',
		public readonly string $description = '', public readonly string $status = self::ACTIVE,
		public readonly int $priority = 0, public readonly float $rate = 0.0,
		public readonly ?string $date_start = null, public readonly ?string $date_end = null,
		public readonly array $conditions = [],
	) {}

	public static function from_row( object|array $row ): static {
		$row = (array) $row;

		return new self(
			(int) ( $row['id'] ?? 0 ), (string) ( $row['name'] ?? '' ), (string) ( $row['description'] ?? '' ),
			Values::status( $row['status'] ?? '' ), (int) ( $row['priority'] ?? 0 ), (float) ( $row['rate'] ?? 0 ),
			Values::day( $row['date_start'] ?? null ), Values::day( $row['date_end'] ?? null ),
			Values::groups( $row['conditions'] ?? [] ),
		);
	}

	public function to_array(): array {
		return get_object_vars( $this );
	}
}

final class CommissionRates extends Ruleset {
	protected static function store(): Store {
		return new FunctionStore( 'my_plugin', 'commission_rate' ); // my_plugin_get_commission_rates() and the rest, over the table
	}

	protected static function rule_class(): string {
		return Rate::class;
	}

	protected static function prefix(): string {
		return 'my_plugin'; // my_plugin_not_found, my_plugin_invalid…
	}

	protected static function fields( array $merged, WP_Error $errors ): array {
		$rate = (float) $merged['rate'];

		if ( $rate <= 0 || $rate > 100 ) {
			$errors->add( 'rate', __( 'A rate is between 0 and 100%.', 'my-plugin' ) );
		}

		return [ 'rate' => $rate ];
	}

	public static function condition_set(): string {
		return 'my_plugin_rates';
	}
}

// A sale's rate: the first rule that matches.
$verdicts = Evaluator::evaluate(
	CommissionRates::active(),
	$today,
	static fn( Rule $rule ): array => CommissionRates::judge( $rule, [ 'sale' => $sale ] ),
	static fn( Rate $rate ): array => [ $rate->rate ],
	Stacking::FIRST
);
```

The list is one object -- `new ListTable( CommissionRates::class,
[ 'id', 'slug', 'parent', 'menu', 'columns', 'labels', 'editor_url', … ] )`
with `->hooks()` on `init`. `Summary::render( CommissionRates::class, [
'columns', 'buttons', 'list_url', … ] )` draws the settings table (a
full-width list table, buttons in its foot, for a hook above or below the
settings screen's form rows; no form of its own),
`Editor::render( [ 'title', 'main', 'side', 'save', … ] )` the editor's
frame around the plugin's boxes (`Editor::conditions_box()` is the
builder; `Editor::posted_conditions()` reads it back as typed), and
`Verdicts::render( $result, [ 'totals', 'amount', 'badge', … ] )` a test's
answer under the plugin's own form. `Page::hidden()` keeps a screen out of
the menu and lights another item (taken out on `admin_head`, after
WordPress 7.2 has checked the page exists). `export()` and `import( $row )` give the
shop's own CSV tools their rows. The abilities are
`Abilities::rules( CommissionRates::class, [ 'schema' => … ] ) +
Abilities::conditions( CommissionRates::class )`, handed to
sugarcommerce/rest's `Abilities::register()`; sugarcommerce/cli makes them
commands.

## What a plugin keeps

* Its table, the shop's way (EDD's components, say): the common columns plus its own, `priority` indexed, behind a `Store`
* Its rule class, its `Ruleset` subclass, and what its rules do (the `apply` callable and anything after stacking)
* Its condition set, and what the conditions read
* Its words: every message, label and reason here can be reworded (`own_words()`, `words`, `labels`)

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later

## License

GPL-2.0-or-later
