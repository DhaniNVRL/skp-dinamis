<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OperationalSurveyorMigrationTest extends TestCase
{
    public function test_backfill_only_maps_unique_surveyor_names_to_user_ids(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('username'); $t->integer('role_id'); });
        Schema::create('user_profiles', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('fullname')->nullable(); });
        Schema::create('operational_documents', function (Blueprint $t) { $t->id(); $t->text('surveyors')->nullable(); });
        DB::table('roles')->insert([['id' => 1, 'name' => 'Surveyor'], ['id' => 2, 'name' => 'User']]);
        DB::table('users')->insert([['id' => 1, 'username' => 'survey_a', 'role_id' => 1], ['id' => 2, 'username' => 'survey_b', 'role_id' => 1], ['id' => 3, 'username' => 'respondent', 'role_id' => 2]]);
        DB::table('user_profiles')->insert([['user_id' => 1, 'fullname' => 'Nama Sama'], ['user_id' => 2, 'fullname' => 'Nama Sama'], ['user_id' => 3, 'fullname' => 'Responden']]);
        DB::table('operational_documents')->insert([['id' => 1, 'surveyors' => "survey_a\nNama Sama\nResponden"], ['id' => 2, 'surveyors' => 'Nama Sama'], ['id' => 3, 'surveyors' => 'survey_b']]);
        $migration = require database_path('migrations/2026_11_30_000000_create_operational_document_surveyor_table.php');
        $migration->up();
        $this->assertDatabaseHas('operational_document_surveyor', ['operational_document_id' => 1, 'user_id' => 1]);
        $this->assertDatabaseHas('operational_document_surveyor', ['operational_document_id' => 3, 'user_id' => 2]);
        $this->assertDatabaseMissing('operational_document_surveyor', ['operational_document_id' => 2]);
        $this->assertDatabaseCount('operational_document_surveyor', 2);
    }
}
