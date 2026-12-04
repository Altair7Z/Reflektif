<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class DatabaseSafetyGuardTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['migrate:fresh'])]
    #[TestWith(['migrate:refresh'])]
    #[TestWith(['migrate:reset'])]
    #[TestWith(['migrate:rollback'])]
    #[TestWith(['db:wipe'])]
    public function test_destructive_database_commands_are_blocked_for_mysql_connection_in_tests(string $command): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('diblokir');

        $this->artisan($command, ['--database' => 'mysql'])->run();
    }

    public function test_migrate_fresh_via_string_input_is_blocked_for_file_based_sqlite_connection(): void
    {
        $sqliteFilePath = storage_path('framework/guard_should_not_create.sqlite');
        config([
            'database.connections.file_sqlite_guard_test' => [
                'driver' => 'sqlite',
                'database' => $sqliteFilePath,
            ],
        ]);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('diblokir');

            Artisan::call('migrate:fresh --database=file_sqlite_guard_test');
        } finally {
            $this->assertFileDoesNotExist($sqliteFilePath);
        }
    }

    public function test_migrate_fresh_is_blocked_when_default_connection_is_not_in_memory_sqlite(): void
    {
        $originalDefault = config('database.default');
        config(['database.default' => 'mysql']);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('diblokir');

            Artisan::call('migrate:fresh');
        } finally {
            config(['database.default' => $originalDefault]);
        }
    }

    public function test_migrate_fresh_is_blocked_when_environment_is_not_testing(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('diblokir');

            Artisan::call('migrate:fresh');
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_migrate_fresh_guard_cannot_be_bypassed_by_event_fake(): void
    {
        Event::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('diblokir');

        $this->artisan('migrate:fresh', ['--database' => 'mysql'])->run();
    }
}
