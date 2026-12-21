<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Tests\Concerns\InteractsWithBackofficeAdmin;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUpTraits()
    {
        $this->ensureSafeTestingDatabase();

        parent::setUpTraits();
    }

    private function ensureSafeTestingDatabase(): void
    {
        $uses = class_uses_recursive(static::class);
        $databaseTraits = [
            DatabaseMigrations::class,
            DatabaseTransactions::class,
            DatabaseTruncation::class,
            RefreshDatabase::class,
        ];

        $needsDatabase = str_starts_with(static::class, 'Tests\\Feature\\')
            || isset($uses[InteractsWithBackofficeAdmin::class])
            || array_intersect($databaseTraits, $uses) !== [];

        if (! $needsDatabase) {
            return;
        }

        if (app()->environment() !== 'testing') {
            throw new RuntimeException('Test database hanya boleh dijalankan dengan APP_ENV=testing.');
        }

        $defaultConnection = (string) config('database.default');

        if ($defaultConnection === 'sqlite'
            && config('database.connections.sqlite.database') === ':memory:') {
            return;
        }

        foreach (['pgsql', 'immostore_backoffice', 'pos'] as $connection) {
            $database = strtolower((string) config("database.connections.{$connection}.database"));

            if ($database === '' || ! str_contains($database, 'test')) {
                throw new RuntimeException(
                    'Menolak menjalankan test pada database bersama. '
                    ."Koneksi [{$connection}] memakai database [{$database}]. "
                    .'Gunakan database test terpisah dengan nama yang mengandung "test", '
                    .'misalnya veestore_test, veestore_bo_test, dan veestore_pos_test.'
                );
            }
        }
    }
}
