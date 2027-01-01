<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;

it('publishes the widening migration after the create and feature migrations', function () {
    $paths = ServiceProvider::pathsToPublish(LaravelAuthenticationLogServiceProvider::class, 'authentication-log-migrations');

    expect(array_map('basename', array_keys($paths)))->toBe([
        'create_authentication_log_table.php.stub',
        'add_new_features_to_authentication_log_table.php.stub',
        'widen_suspicious_reason_in_authentication_log_table.php.stub',
    ]);
});

it('uses text for new logs and when adding the column to a legacy table', function () {
    $table = config('authentication-log.table_name');
    expect(Schema::getColumnType($table, 'suspicious_reason'))->toBeIn(['text', 'longtext']);

    Schema::table($table, function (Blueprint $table) {
        $table->dropColumn('suspicious_reason');
    });
    $migration = require __DIR__.'/../../database/migrations/add_new_features_to_authentication_log_table.php.stub';
    $migration->up();

    expect(Schema::getColumnType($table, 'suspicious_reason'))->toBeIn(['text', 'longtext']);
});

it('preserves old reasons, nulls and long values across upgrade, rollback and reapplication', function () {
    $table = config('authentication-log.table_name');
    Schema::table($table, function (Blueprint $table) {
        $table->string('suspicious_reason')->nullable()->change();
    });

    $row = ['authenticatable_type' => 'user', 'authenticatable_id' => 1];
    DB::table($table)->insert([
        $row + ['suspicious_reason' => 'Existing reason'],
        $row + ['suspicious_reason' => null],
    ]);

    $migration = require __DIR__.'/../../database/migrations/widen_suspicious_reason_in_authentication_log_table.php.stub';
    $migration->up();

    expect(Schema::getColumnType($table, 'suspicious_reason'))->toBeIn(['text', 'longtext']);

    $longReason = str_repeat('Login from multiple countries. ', 20);
    DB::table($table)->insert($row + ['suspicious_reason' => $longReason]);
    $migration->down();
    expect(Schema::getColumnType($table, 'suspicious_reason'))->toBeIn(['text', 'longtext']);

    $migration->up();
    expect(DB::table($table)->orderBy('id')->pluck('suspicious_reason')->all())
        ->toBe(['Existing reason', null, $longReason]);
});

it('widens only the configured table on the configured connection', function () {
    config([
        'database.connections.audit' => ['driver' => 'sqlite', 'database' => ':memory:'],
        'authentication-log.db_connection' => 'audit',
        'authentication-log.table_name' => 'custom_logs',
    ]);

    foreach ([Schema::connection(null), Schema::connection('audit')] as $schema) {
        $schema->create('custom_logs', function (Blueprint $table) {
            $table->id();
            $table->string('suspicious_reason')->nullable();
        });
    }

    $migration = require __DIR__.'/../../database/migrations/widen_suspicious_reason_in_authentication_log_table.php.stub';
    $migration->up();

    expect(Schema::connection('audit')->getColumnType('custom_logs', 'suspicious_reason'))->toBe('text')
        ->and(Schema::getColumnType('custom_logs', 'suspicious_reason'))->toBe('varchar');
});
