<?php

namespace Tests\Feature;

use App\Http\Middleware\RoleMiddleware;
use App\Services\OperationalSurveyorDirectory;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OperationalBulkDesignSaveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => true, 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('activities', function (Blueprint $table) { $table->id(); $table->string('name'); });
        Schema::create('groups', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('activity_id'); $table->string('name'); });
        Schema::create('units', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('group_id'); $table->string('name'); });
        Schema::create('signatories', function (Blueprint $table) { $table->id(); });
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('operational_documents', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('activity_id'); $table->unsignedBigInteger('unit_id');
            $table->string('letter_number')->nullable(); $table->text('surveyors')->nullable(); $table->text('locations')->nullable();
            $table->date('start_date')->nullable(); $table->date('end_date')->nullable(); $table->string('status');
            $table->unsignedBigInteger('signatory_id')->nullable(); $table->string('signature_type')->nullable(); $table->string('signatory_position')->nullable();
            $table->timestamps(); $table->unique(['activity_id', 'unit_id']);
        });
        Schema::create('operational_document_surveyor', function (Blueprint $table) { $table->unsignedBigInteger('operational_document_id'); $table->unsignedBigInteger('user_id'); });
        DB::table('activities')->insert(['id' => 1, 'name' => 'Activity']);
        DB::table('groups')->insert(['id' => 1, 'activity_id' => 1, 'name' => 'Group']);
        DB::table('units')->insert([['id' => 1, 'group_id' => 1, 'name' => 'Unit 1'], ['id' => 2, 'group_id' => 1, 'name' => 'Unit 2']]);
        DB::table('signatories')->insert(['id' => 1]);
        DB::table('users')->insert(['id' => 10]);
        $this->mock(OperationalSurveyorDirectory::class)->shouldReceive('options')->andReturn(collect([['value' => 'Surveyor Satu', 'username' => 'surveyor1']]));
        $this->app->make(OperationalSurveyorDirectory::class)->shouldReceive('uniqueIdsByName')->andReturn(['surveyor satu' => 10, 'surveyor1' => 10]);
        $this->withoutMiddleware([Authenticate::class, RoleMiddleware::class, ValidateCsrfToken::class]);
    }

    public function test_draft_and_complete_records_are_saved_to_isolated_database(): void
    {
        $draft = ['unit_id' => 1, 'letter_number' => 'DRAFT/1', 'surveyors' => [''], 'locations' => [''], 'status' => 'draft'];
        $this->post('/operasional/1/dokumen', ['bulk_design_submission' => '1', 'records' => [$draft]])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('operational_bulk_design_saved');
        $this->assertDatabaseHas('operational_documents', ['unit_id' => 1, 'letter_number' => 'DRAFT/1', 'status' => 'draft']);
        $complete = ['unit_id' => 2, 'letter_number' => 'SUBMIT/2', 'surveyors' => ['Surveyor Satu'], 'locations' => ['Bogor', 'Jakarta'], 'start_date' => '2026-11-30', 'end_date' => '2026-12-01', 'signatory_id' => 1, 'signature_type' => 'cap', 'signatory_position' => 'Manajer', 'status' => 'complete'];
        $this->post('/operasional/1/dokumen', ['bulk_design_submission' => '1', 'records' => [$complete]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('operational_documents', ['unit_id' => 2, 'status' => 'complete', 'locations' => "Bogor\nJakarta"]);
        $this->assertDatabaseHas('operational_document_surveyor', ['operational_document_id' => 2, 'user_id' => 10]);
    }

    public function test_duplicate_letter_numbers_are_rejected_without_saving_any_row(): void
    {
        $this->post('/operasional/1/dokumen', ['bulk_design_submission' => '1', 'records' => [
            ['unit_id' => 1, 'letter_number' => 'ABC/1', 'status' => 'draft'],
            ['unit_id' => 2, 'letter_number' => ' abc/1 ', 'status' => 'draft'],
        ]])->assertRedirect()->assertSessionHasErrors('records.1.letter_number');
        $this->assertDatabaseCount('operational_documents', 0);
    }

    public function test_overlapping_surveyor_schedule_including_boundary_is_rejected(): void
    {
        $first = ['unit_id' => 1, 'surveyors' => ['Surveyor Satu'], 'start_date' => '2026-11-07', 'end_date' => '2026-11-30', 'status' => 'draft'];
        $this->post('/operasional/1/dokumen', ['records' => [$first]])->assertSessionHasNoErrors();
        foreach ([['2026-11-08', '2026-11-10'], ['2026-09-29', '2026-11-07'], ['2026-11-30', '2026-12-01']] as [$start, $end]) {
            $second = ['unit_id' => 2, 'surveyors' => ['surveyor1'], 'start_date' => $start, 'end_date' => $end, 'status' => 'draft'];
            $this->post('/operasional/1/dokumen', ['records' => [$second]])->assertSessionHasErrors('records.0.surveyors');
            $this->assertDatabaseMissing('operational_documents', ['unit_id' => 2]);
        }
        $second = ['unit_id' => 2, 'surveyors' => ['surveyor1'], 'start_date' => '2026-12-01', 'end_date' => '2026-12-10', 'status' => 'draft'];
        $this->post('/operasional/1/dokumen', ['records' => [$second]])->assertSessionHasNoErrors();
    }

    public function test_bulk_conflict_is_atomic_and_editing_same_record_is_allowed(): void
    {
        $row = ['unit_id' => 1, 'surveyors' => ['Surveyor Satu'], 'start_date' => '2026-11-07', 'end_date' => '2026-11-30', 'status' => 'draft'];
        $other = ['unit_id' => 2, 'surveyors' => ['surveyor1'], 'start_date' => '2026-11-08', 'end_date' => '2026-11-10', 'status' => 'draft'];
        $this->post('/operasional/1/dokumen', ['records' => [$row, $other]])->assertSessionHasErrors('records.1.surveyors');
        $this->assertDatabaseCount('operational_documents', 0);
        $this->post('/operasional/1/dokumen', ['records' => [$row]])->assertSessionHasNoErrors();
        $this->post('/operasional/1/dokumen', ['records' => [$row]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('operational_documents', 1);
    }

    public function test_same_surveyor_cannot_be_entered_twice_in_one_unit(): void
    {
        $this->post('/operasional/1/dokumen', ['records' => [['unit_id' => 1, 'surveyors' => ['Surveyor Satu', 'surveyor1'], 'status' => 'draft']]])->assertSessionHasErrors('records.0.surveyors');
        $this->assertDatabaseCount('operational_documents', 0);
    }

    public function test_schedule_conflict_is_checked_across_activities_and_legacy_names(): void
    {
        DB::table('activities')->insert(['id' => 2, 'name' => 'Activity lain']);
        DB::table('groups')->insert(['id' => 2, 'activity_id' => 2, 'name' => 'Group lain']);
        DB::table('units')->insert(['id' => 3, 'group_id' => 2, 'name' => 'Unit lain']);
        DB::table('operational_documents')->insert(['id' => 10, 'activity_id' => 2, 'unit_id' => 3, 'surveyors' => 'surveyor1', 'start_date' => '2026-11-07', 'end_date' => '2026-11-30', 'status' => 'complete']);
        $row = ['unit_id' => 1, 'surveyors' => ['Surveyor Satu'], 'start_date' => '2026-11-20', 'end_date' => '2026-12-01', 'status' => 'draft'];
        $this->post('/operasional/1/dokumen', ['records' => [$row]])->assertSessionHasErrors('records.0.surveyors');
        $this->assertDatabaseMissing('operational_documents', ['unit_id' => 1]);
    }
}
