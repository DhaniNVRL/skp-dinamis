<?php

namespace Tests\Feature;

use App\Http\Controllers\MonitoringDashboardController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MonitoringDashboardFiltersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('username'); $t->unsignedBigInteger('role_id'); });
        Schema::create('activities', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('groups', function (Blueprint $t) { $t->id(); $t->string('name'); $t->unsignedBigInteger('activity_id')->nullable(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->unsignedBigInteger('group_id')->nullable(); });
        Schema::create('user_profiles', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('activity_id')->nullable(); $t->unsignedBigInteger('group_id')->nullable(); $t->unsignedBigInteger('unit_id')->nullable(); $t->string('fullname')->nullable(); $t->string('email')->nullable(); $t->timestamps(); });
        Schema::create('answers', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('form_id')->nullable(); $t->unsignedBigInteger('question_id')->nullable(); });
        Schema::create('survey_sessions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('activity_id')->nullable(); $t->unsignedBigInteger('group_id')->nullable(); $t->unsignedBigInteger('unit_id')->nullable(); $t->unsignedBigInteger('current_form_id')->nullable(); $t->string('status'); $t->timestamp('started_at')->nullable(); $t->timestamp('finished_at')->nullable(); $t->timestamp('reopened_at')->nullable(); $t->timestamps(); });
        DB::table('roles')->insert(['id' => 1, 'name' => 'user']);
        foreach ([1, 2, 3] as $id) {
            DB::table('users')->insert(['id' => $id, 'username' => 'user'.$id, 'role_id' => 1]);
            DB::table('user_profiles')->insert(['id' => $id, 'user_id' => $id, 'created_at' => '2026-11-0'.$id.' 08:00:00']);
        }
        DB::table('survey_sessions')->insert([
            ['user_id' => 1, 'status' => 'completed', 'finished_at' => '2026-11-10 23:59:59'],
            ['user_id' => 2, 'status' => 'completed', 'finished_at' => '2026-11-11 00:00:00'],
            ['user_id' => 3, 'status' => 'in_progress', 'finished_at' => null],
        ]);
    }

    public function test_end_date_includes_the_whole_day_and_excludes_unsubmitted(): void
    {
        DB::table('survey_sessions')->insert(['user_id' => 3, 'status' => 'completed', 'finished_at' => '2026-11-09 10:00:00']);
        $data = app(MonitoringDashboardController::class)->index(Request::create('/', 'GET', ['submit_until' => '2026-11-10']))->getData();
        $this->assertSame([1], $data['respondents']->getCollection()->pluck('user_id')->all());
        $this->assertSame(1, $data['totalRespondents']);
        $this->assertSame('2026-11-10 23:59:59', $data['respondents']->first()->user->surveySession->finished_at->format('Y-m-d H:i:s'));
    }

    public function test_date_filter_returns_no_respondents_when_no_submission_matches(): void
    {
        $data = app(MonitoringDashboardController::class)->index(Request::create('/', 'GET', ['submit_until' => '2026-12-01', 'data_order' => 'newest']))->getData();
        $this->assertSame(0, $data['respondents']->total());
        $this->assertSame(0, $data['totalRespondents']);
    }

    public function test_sort_orders_submitted_respondents_by_submit_date(): void
    {
        DB::table('user_profiles')->where('user_id', 1)->update(['created_at' => '2026-11-30 08:00:00']);
        foreach (['newest' => [2, 1], 'oldest' => [1, 2]] as $order => $expected) {
            $data = app(MonitoringDashboardController::class)->index(Request::create('/', 'GET', ['data_order' => $order]))->getData();
            $this->assertSame($expected, $data['respondents']->getCollection()->pluck('user_id')->all());
        }
    }

    public function test_reopened_survey_is_not_treated_as_a_completed_submission(): void
    {
        DB::table('survey_sessions')->insert(['user_id' => 1, 'status' => 'in_progress', 'finished_at' => null]);
        $data = app(MonitoringDashboardController::class)->index(Request::create('/', 'GET', ['data_order' => 'newest']))->getData();
        $this->assertSame([2], $data['respondents']->getCollection()->pluck('user_id')->all());
    }
}
