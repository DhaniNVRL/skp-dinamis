<?php

namespace Tests\Feature;

use App\Http\Controllers\OperationalDocumentController;
use App\Http\Controllers\SurveyorOperationalController;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SurveyorOperationalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('activities', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('description')->nullable(); $t->string('company_name')->nullable(); });
        Schema::create('groups', function (Blueprint $t) { $t->id(); $t->integer('activity_id'); $t->string('name'); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->integer('group_id'); $t->string('name'); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('username'); $t->integer('role_id'); });
        Schema::create('user_profiles', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->integer('activity_id')->nullable(); });
        Schema::create('signatories', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('operational_documents', function (Blueprint $t) { $t->id(); $t->integer('activity_id'); $t->integer('unit_id'); $t->string('letter_number')->nullable(); $t->integer('signatory_id')->nullable(); $t->string('status'); $t->timestamps(); });
        Schema::create('operational_document_surveyor', function (Blueprint $t) { $t->integer('operational_document_id'); $t->integer('user_id'); });
        DB::table('activities')->insert([['id' => 1, 'name' => 'Activity A'], ['id' => 2, 'name' => 'Activity B']]);
        DB::table('groups')->insert([['id' => 1, 'activity_id' => 1, 'name' => 'Group A'], ['id' => 2, 'activity_id' => 2, 'name' => 'Group B']]);
        DB::table('units')->insert([['id' => 1, 'group_id' => 1, 'name' => 'Unit A'], ['id' => 2, 'group_id' => 1, 'name' => 'Unit Draft'], ['id' => 3, 'group_id' => 2, 'name' => 'Unit Lain']]);
        DB::table('roles')->insert(['id' => 1, 'name' => 'Surveyor']);
        DB::table('users')->insert(['id' => 1, 'username' => 'surveyor', 'role_id' => 1]);
        DB::table('user_profiles')->insert(['user_id' => 1, 'activity_id' => 1]);
        DB::table('operational_documents')->insert([['id' => 1, 'activity_id' => 1, 'unit_id' => 1, 'letter_number' => 'BA-1', 'status' => 'complete'], ['id' => 2, 'activity_id' => 1, 'unit_id' => 2, 'letter_number' => 'BA-2', 'status' => 'draft'], ['id' => 3, 'activity_id' => 2, 'unit_id' => 3, 'letter_number' => 'BA-3', 'status' => 'complete']]);
        DB::table('operational_document_surveyor')->insert([['operational_document_id' => 1, 'user_id' => 1], ['operational_document_id' => 2, 'user_id' => 1], ['operational_document_id' => 3, 'user_id' => 1]]);
        auth()->setUser(User::findOrFail(1));
    }

    public function test_only_assigned_completed_documents_across_activities_are_listed_and_searchable(): void
    {
        $controller = app(SurveyorOperationalController::class);
        $view = $controller->index(Request::create('/surveyor/operasional'))->getData();
        $this->assertSame(2, $view['documents']->total());
        $search = $controller->index(Request::create('/surveyor/operasional', 'GET', ['search' => 'Unit A']))->getData();
        $this->assertSame(1, $search['documents']->total());
        $none = $controller->index(Request::create('/surveyor/operasional', 'GET', ['search' => 'Unit Lain']))->getData();
        $this->assertSame(1, $none['documents']->total());
    }

    public function test_unassigned_pdf_is_forbidden_before_generating_document(): void
    {
        DB::table('operational_document_surveyor')->where('operational_document_id', 3)->delete();
        $pdf = $this->mock(OperationalDocumentController::class);
        $pdf->shouldNotReceive('pdf');
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(SurveyorOperationalController::class)->pdf(Unit::findOrFail(3), 'view', $pdf);
    }

    public function test_pdf_for_own_activity_uses_admin_document_generator(): void
    {
        $pdf = $this->mock(OperationalDocumentController::class);
        $pdf->shouldReceive('pdf')->once()->withArgs(fn ($activity, $unit, $mode) => $activity->id === 1 && $unit->id === 1 && $mode === 'view')->andReturn(response('BA'));
        $response = app(SurveyorOperationalController::class)->pdf(Unit::findOrFail(1), 'view', $pdf);
        $this->assertSame('BA', $response->getContent());
    }

    public function test_draft_cannot_be_opened_as_pdf(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(SurveyorOperationalController::class)->pdf(Unit::findOrFail(2), 'view', app(OperationalDocumentController::class));
    }
}
