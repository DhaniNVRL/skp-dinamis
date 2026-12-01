<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureRespondentSurveyOpen;
use App\Http\Controllers\ActivityController;
use App\Models\Activity;
use App\Models\Role;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActivitySurveyAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('activities', function (Blueprint $table) { $table->id(); $table->boolean('survey_open')->default(true); $table->timestamps(); });
        DB::table('activities')->insert([['id' => 1, 'survey_open' => false], ['id' => 2, 'survey_open' => true]]);
    }

    private function requestFor(string $role, int $activityId, string $method = 'GET', bool $json = false): Request
    {
        $user = new User();
        $user->setRelation('role', new Role(['name' => $role]));
        $user->setRelation('profile', new UserProfile(['activity_id' => $activityId]));
        $request = Request::create('/user/survey', $method);
        if ($json) $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $user);
        return $request;
    }

    public function test_closed_activity_blocks_respondent_but_not_simulation_roles(): void
    {
        $middleware = new EnsureRespondentSurveyOpen();
        $next = fn () => response('passed');
        $this->assertSame(423, $middleware->handle($this->requestFor('User', 1, 'POST', true), $next)->getStatusCode());
        $this->assertSame(423, $middleware->handle($this->requestFor('User', 1, 'POST'), $next)->getStatusCode());
        $this->assertSame(302, $middleware->handle($this->requestFor('User', 1), $next)->getStatusCode());
        $this->assertSame('passed', $middleware->handle($this->requestFor('Surveyor', 1), $next)->getContent());
        $this->assertSame('passed', $middleware->handle($this->requestFor('Dummy', 1), $next)->getContent());
        $this->assertSame('passed', $middleware->handle($this->requestFor('User', 2), $next)->getContent());
    }

    public function test_every_survey_endpoint_checks_the_status_and_toggle_is_admin_only(): void
    {
        foreach (['survey.index', 'survey.show', 'survey.save', 'survey.draft.store', 'survey.update', 'survey.finish.page', 'survey.finish'] as $name) {
            $this->assertContains('survey.open', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
        $this->assertContains('role:Admin', Route::getRoutes()->getByName('activities.survey-status')->gatherMiddleware());
    }

    public function test_switch_closes_and_reopens_only_the_target_activity(): void
    {
        $controller = app(ActivityController::class);
        $controller->updateSurveyStatus(Request::create('/activities/2/survey-status', 'PATCH', ['survey_open' => '0']), Activity::findOrFail(2));
        $this->assertDatabaseHas('activities', ['id' => 2, 'survey_open' => false]);
        $controller->updateSurveyStatus(Request::create('/activities/2/survey-status', 'PATCH', ['survey_open' => '1']), Activity::findOrFail(2));
        $this->assertDatabaseHas('activities', ['id' => 2, 'survey_open' => true]);
        $this->assertDatabaseHas('activities', ['id' => 1, 'survey_open' => false]);
    }
}
