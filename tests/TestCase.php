<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $defaultConnection = config('database.default');
        $databaseName = config("database.connections.{$defaultConnection}.database");

        // Cegah RefreshDatabase menjalankan migrate:fresh jika konfigurasi uji bocor ke database non-memory
        if (
            ! $app->environment('testing')
            || $defaultConnection !== 'sqlite'
            || $databaseName !== ':memory:'
        ) {
            throw new RuntimeException(
                'Pengujian dibatalkan demi melindungi database: koneksi uji wajib sqlite (:memory:) dengan APP_ENV=testing. Jika config cache aktif, jalankan "php artisan config:clear" terlebih dahulu.'
            );
        }

        return $app;
    }
}
