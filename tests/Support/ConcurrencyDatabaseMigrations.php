<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\DatabaseMigrations;

/**
 * Fresh-migrate the dedicated concurrency test database before each test,
 * without rolling migrations back during teardown.
 *
 * DatabaseMigrations normally runs migrate:rollback after every test. That
 * rollback is unsafe for adopted/non-destructive migrations whose down()
 * methods intentionally preserve tables, because later migrations may have
 * created foreign keys to earlier tables (for example, customer_group_memberships
 * referencing customers). The next test already runs migrate:fresh, so teardown
 * rollback is unnecessary.
 */
trait ConcurrencyDatabaseMigrations
{
    use DatabaseMigrations {
        runDatabaseMigrations as protected runDatabaseMigrationsWithRollback;
    }

    public function runDatabaseMigrations()
    {
        $this->beforeRefreshingDatabase();
        $this->refreshTestDatabase();
        $this->afterRefreshingDatabase();
    }
}
