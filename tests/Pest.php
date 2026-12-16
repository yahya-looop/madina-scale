<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Support\ConcurrencyDatabaseMigrations;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to test functions is always bound to a specific
| PHPUnit test case class. By default, that class is PHPUnit\Framework\TestCase.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

function something()
{
    // ..
}

require_once __DIR__.'/Support/InventoryTestHelpers.php';
require_once __DIR__.'/Support/ConcurrencyDatabaseMigrations.php';

// Process-based concurrency tests deliberately avoid RefreshDatabase transactions:
// child PHP processes need committed fixture rows and independent PostgreSQL sessions.
// Each test starts from a fresh dedicated test database. We intentionally do not
// run migrate:rollback during teardown because adopted legacy tables may have
// foreign keys to tables whose migration down() methods are intentionally empty.
pest()->extend(TestCase::class)
    ->use(ConcurrencyDatabaseMigrations::class)
    ->in('Concurrency');
