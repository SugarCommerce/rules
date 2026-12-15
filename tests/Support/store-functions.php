<?php
/**
 * Stand-ins for the functions sugarcommerce/schema generates for a table.
 *
 * @package SugarCommerce\Rules\Tests
 */

declare( strict_types=1 );

use SugarCommerce\Rules\Tests\Integration\FunctionStoreTest;

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Squiz.Commenting.FunctionComment.Missing

function rules_store_test_tables_installed(): bool {
	return true;
}

function rules_store_test_get_prizes( array $args ): array {
	FunctionStoreTest::$calls[] = [ 'get_prizes', [ $args ] ];

	return [ [ 'id' => 1 ] ];
}

function rules_store_test_get_prizes_list( array $args ): array {
	return [];
}

function rules_store_test_add_prize( array $data ) {
	FunctionStoreTest::$calls[] = [ 'add_prize', [ $data ] ];

	return 12;
}

function rules_store_test_update_prize( int $id, array $data ): bool {
	FunctionStoreTest::$calls[] = [ 'update_prize', [ $id, $data ] ];

	return true;
}

function rules_store_test_delete_prize( int $id ): bool {
	FunctionStoreTest::$calls[] = [ 'delete_prize', [ $id ] ];

	return false;
}
