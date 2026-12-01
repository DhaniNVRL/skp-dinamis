<?php

namespace Tests\Feature;

use App\Http\Controllers\DatabaseOverviewController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use App\Models\User;
use Tests\TestCase;

class DatabaseOverviewTest extends TestCase
{
    public function test_lists_real_tables_and_counts_without_exposing_rows(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('sample_records', function (Blueprint $table) { $table->id(); $table->string('secret'); });
        Schema::create('empty_records', fn (Blueprint $table) => $table->id());
        DB::table('sample_records')->insert([['secret' => 'private-one'], ['secret' => 'private-two']]);

        $tables = app(DatabaseOverviewController::class)->index()->getData()['tables']->keyBy('name');
        $this->assertSame(2, $tables['sample_records']['count']);
        $this->assertSame(0, $tables['empty_records']['count']);
        $this->assertSame(['name', 'count'], array_keys($tables['sample_records']));
    }

    public function test_database_page_is_restricted_to_admin(): void
    {
        $this->assertContains('role:Admin', Route::getRoutes()->getByName('admin.database.index')->gatherMiddleware());
        $this->assertContains('role:Admin', Route::getRoutes()->getByName('admin.database.show')->gatherMiddleware());
    }

    public function test_table_data_is_paginated_and_sensitive_columns_are_not_loaded(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('records', function (Blueprint $table) { $table->id(); $table->string('display_name'); $table->string('password'); $table->string('access_token'); $table->binary('image_blob')->nullable(); });
        for ($i = 1; $i <= 27; $i++) DB::table('records')->insert(['display_name' => 'Name '.$i, 'password' => 'sensitive-password', 'access_token' => 'sensitive-token']);
        $user = new User(['username' => 'admin']);
        auth()->setUser($user);
        View::share('errors', new ViewErrorBag());
        DB::enableQueryLog();
        $response = app(DatabaseOverviewController::class)->show('records');
        $html = $response->getContent();
        $this->assertStringContainsString('Name 1', $html);
        $this->assertStringNotContainsString('Name 27', $html);
        $this->assertStringNotContainsString('sensitive-password', $html);
        $this->assertStringNotContainsString('sensitive-token', $html);
        $this->assertStringContainsString('Disamarkan', $html);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $select = collect(DB::getQueryLog())->pluck('query')->first(fn ($sql) => str_contains(strtolower($sql), 'select') && str_contains($sql, 'display_name'));
        $this->assertNotNull($select);
        $this->assertStringNotContainsString('password', $select);
        $this->assertStringNotContainsString('access_token', $select);
    }

    public function test_nonexistent_table_is_rejected(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(DatabaseOverviewController::class)->show('not_a_table');
    }

    public function test_structure_tab_displays_schema_and_indexes_without_loading_records(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('schema_records', function (Blueprint $table) {
            $table->id();
            $table->string('display_name')->nullable()->unique();
            $table->string('password');
        });
        DB::table('schema_records')->insert(['display_name' => 'private-record-value', 'password' => 'private-password-value']);
        auth()->setUser(new User(['username' => 'admin']));
        View::share('errors', new ViewErrorBag());
        request()->query->set('tab', 'structure');
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $response = app(DatabaseOverviewController::class)->show('schema_records');
            $html = $response->getContent();
            $this->assertStringContainsString('Struktur Tabel', $html);
            $this->assertStringContainsString('display_name', $html);
            $this->assertStringContainsString('Indexes', $html);
            $this->assertStringContainsString('schema_records_display_name_unique', $html);
            $this->assertStringContainsString('belum dapat digunakan', $html);
            $this->assertStringNotContainsString('private-record-value', $html);
            $this->assertStringNotContainsString('private-password-value', $html);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertFalse(collect(DB::getQueryLog())->contains(fn ($query) => str_contains(strtolower($query['query']), 'select "display_name"')));
        } finally {
            request()->query->remove('tab');
        }
    }
}
