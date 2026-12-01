<?php

namespace Tests\Feature;

use App\Http\Controllers\MonitoringController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SurveyorMonitoringFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('activities', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('groups', function (Blueprint $t) { $t->id(); $t->integer('activity_id'); $t->string('name'); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->integer('group_id'); $t->string('name'); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('username'); $t->integer('role_id'); });
        Schema::create('user_profiles', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->integer('activity_id')->nullable(); $t->integer('group_id')->nullable(); $t->integer('unit_id')->nullable(); $t->string('fullname')->nullable(); $t->string('email')->nullable(); });
        Schema::create('survey_sessions', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->integer('activity_id')->nullable(); $t->integer('group_id')->nullable(); $t->integer('unit_id')->nullable(); $t->integer('current_form_id')->nullable(); $t->string('status')->nullable(); $t->timestamp('started_at')->nullable(); $t->timestamp('finished_at')->nullable(); $t->timestamp('reopened_at')->nullable(); $t->timestamps(); });
        Schema::create('answers', function (Blueprint $t) { $t->id(); $t->integer('user_id'); });
        DB::table('activities')->insert([['id' => 1, 'name' => 'Activity A'], ['id' => 2, 'name' => 'Activity B']]);
        DB::table('groups')->insert([['id' => 1, 'activity_id' => 1, 'name' => 'Group A'], ['id' => 2, 'activity_id' => 1, 'name' => 'Group B'], ['id' => 3, 'activity_id' => 2, 'name' => 'Group C']]);
        DB::table('units')->insert([['id' => 1, 'group_id' => 1, 'name' => 'Unit A'], ['id' => 2, 'group_id' => 2, 'name' => 'Unit B'], ['id' => 3, 'group_id' => 3, 'name' => 'Unit C']]);
        DB::table('roles')->insert([['id' => 1, 'name' => 'Surveyor'], ['id' => 2, 'name' => 'User']]);
        DB::table('users')->insert([['id' => 1, 'username' => 'surveyor', 'role_id' => 1], ['id' => 2, 'username' => 'responden-a', 'role_id' => 2], ['id' => 3, 'username' => 'responden-b', 'role_id' => 2], ['id' => 4, 'username' => 'responden-c', 'role_id' => 2]]);
        DB::table('user_profiles')->insert([['user_id' => 1, 'activity_id' => 1, 'group_id' => null, 'unit_id' => null], ['user_id' => 2, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 1], ['user_id' => 3, 'activity_id' => 1, 'group_id' => 2, 'unit_id' => 2], ['user_id' => 4, 'activity_id' => 2, 'group_id' => 3, 'unit_id' => 3]]);
        auth()->setUser(User::findOrFail(1));
    }

    public function test_surveyor_must_apply_filter_and_remains_within_assigned_activity(): void
    {
        $controller = app(MonitoringController::class);
        $initial = $controller->index(Request::create('/surveyor/dashboard'))->getData();
        $this->assertFalse($initial['hasAppliedFilter']);
        $this->assertSame(0, $initial['respondents']->total());
        $unfiltered = $controller->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1']))->getData();
        $this->assertSame(0, $unfiltered['respondents']->total());
        $filtered = $controller->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'group_id' => 2]))->getData();
        $this->assertTrue($filtered['hasAppliedFilter']);
        $this->assertSame(1, $filtered['respondents']->total());
        $this->assertSame('responden-b', $filtered['respondents']->first()->user->username);
        $this->assertSame(2, $filtered['groups']->count());
    }

    public function test_group_outside_activity_is_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(MonitoringController::class)->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'group_id' => 3]));
    }

    public function test_unit_must_belong_to_selected_group(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(MonitoringController::class)->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'group_id' => 1, 'unit_id' => 2]));
    }

    public function test_multiple_groups_and_units_filter_only_selected_respondents(): void
    {
        $controller = app(MonitoringController::class);
        $both = $controller->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'group_ids' => [1, 2], 'unit_ids' => [1, 2]]))->getData();
        $this->assertSame(2, $both['respondents']->total());
        $one = $controller->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'group_ids' => [1, 2], 'unit_ids' => [2]]))->getData();
        $this->assertSame(1, $one['respondents']->total());
        $this->assertSame('responden-b', $one['respondents']->first()->user->username);
    }

    public function test_multiple_filter_rejects_units_outside_selected_groups(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(MonitoringController::class)->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'group_ids' => [1], 'unit_ids' => [2]]));
    }

    public function test_multiple_filter_rejects_other_activity(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(MonitoringController::class)->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'group_ids' => [1, 3]]));
    }

    public function test_filter_rows_combine_each_group_and_its_own_units(): void
    {
        $controller = app(MonitoringController::class);
        $view = $controller->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'filter_rows' => [
            ['group_id' => 1, 'unit_ids' => [1]],
            ['group_id' => 2, 'unit_ids' => [2]],
        ]]))->getData();
        $this->assertSame(2, $view['respondents']->total());
        $this->assertCount(2, $view['filters']['filter_rows']);
        $allInGroup = $controller->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'filter_rows' => [['group_id' => 2]]]))->getData();
        $this->assertSame('responden-b', $allInGroup['respondents']->first()->user->username);
    }

    public function test_filter_row_rejects_unit_from_other_group(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(MonitoringController::class)->index(Request::create('/surveyor/dashboard', 'GET', ['filter_applied' => '1', 'filter_rows' => [['group_id' => 1, 'unit_ids' => [2]]]]));
    }
}
