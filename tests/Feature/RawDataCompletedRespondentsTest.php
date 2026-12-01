<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Group;
use App\Services\RawDataExportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Tests\TestCase;

class RawDataCompletedRespondentsTest extends TestCase
{
    public function test_export_contains_only_currently_completed_respondents_in_matching_activity_and_group(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('username'); $t->unsignedBigInteger('role_id'); });
        Schema::create('user_profiles', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('activity_id'); $t->unsignedBigInteger('group_id'); $t->unsignedBigInteger('unit_id')->nullable(); });
        Schema::create('survey_sessions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('activity_id'); $t->unsignedBigInteger('group_id'); $t->string('status'); });
        Schema::create('forms', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('group_id'); $t->integer('no_urut')->nullable(); });
        Schema::create('answers', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('form_id'); $t->unsignedBigInteger('subunit_id')->nullable(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('group_id'); $t->string('name'); });
        Schema::create('subunits', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('unit_id'); });
        DB::table('roles')->insert([['id' => 1, 'name' => 'user'], ['id' => 2, 'name' => 'surveyor']]);
        foreach ([1, 2, 3, 4, 5, 6] as $id) {
            DB::table('users')->insert(['id' => $id, 'username' => 'respondent-'.$id, 'role_id' => $id === 6 ? 2 : 1]);
            DB::table('user_profiles')->insert(['user_id' => $id, 'activity_id' => 1, 'group_id' => 1]);
        }
        DB::table('survey_sessions')->insert([
            ['user_id' => 1, 'activity_id' => 1, 'group_id' => 1, 'status' => 'completed'],
            ['user_id' => 2, 'activity_id' => 1, 'group_id' => 1, 'status' => 'in_progress'],
            ['user_id' => 3, 'activity_id' => 1, 'group_id' => 1, 'status' => 'completed'],
            ['user_id' => 3, 'activity_id' => 1, 'group_id' => 1, 'status' => 'in_progress'],
            ['user_id' => 4, 'activity_id' => 2, 'group_id' => 1, 'status' => 'completed'],
            ['user_id' => 5, 'activity_id' => 1, 'group_id' => 2, 'status' => 'completed'],
            ['user_id' => 6, 'activity_id' => 1, 'group_id' => 1, 'status' => 'completed'],
        ]);
        $activity = new Activity(['name' => 'Activity']); $activity->id = 1;
        $group = new Group(['name' => 'Group']); $group->id = 1; $group->activity_id = 1;
        $method = new ReflectionMethod(RawDataExportService::class, 'writeActivityWorkbook');
        $path = $method->invoke(new RawDataExportService(), $activity, collect([$group]));
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('respondent-1', (string) $sheet->getCell('C3')->getValue());
            $this->assertNull($sheet->getCell('C4')->getValue());
        } finally {
            @unlink($path);
        }
    }
}
