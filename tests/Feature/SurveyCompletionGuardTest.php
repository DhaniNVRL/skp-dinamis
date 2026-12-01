<?php

namespace Tests\Feature;

use App\Http\Controllers\SurveyController;
use App\Http\Controllers\AnswerController;
use App\Models\Form;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SurveyCompletionGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('user_profiles', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('activity_id'); $t->unsignedBigInteger('group_id'); $t->unsignedBigInteger('unit_id'); });
        Schema::create('survey_sessions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('activity_id'); $t->unsignedBigInteger('group_id'); $t->unsignedBigInteger('unit_id'); $t->unsignedBigInteger('current_form_id')->nullable(); $t->string('status'); $t->timestamp('finished_at')->nullable(); $t->timestamp('started_at')->nullable(); $t->timestamp('reopened_at')->nullable(); $t->timestamps(); });
        Schema::create('forms', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('group_id'); $t->unsignedBigInteger('formtype_id'); $t->unsignedBigInteger('merge_parent_id')->nullable(); $t->integer('no_urut'); });
        Schema::create('question_types', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('questions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('form_id'); $t->unsignedBigInteger('questiontype_id'); $t->string('name'); $t->string('no')->nullable(); $t->string('no_header')->nullable(); });
        Schema::create('options', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('question_id'); $t->string('answer_text')->nullable(); });
        Schema::create('subunits', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('unit_id'); });
        Schema::create('subunit_questions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('form_id'); $t->unsignedBigInteger('question_id'); $t->unsignedBigInteger('subunit_id'); });
        Schema::create('unit_form_visibilities', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('unit_id'); $t->unsignedBigInteger('form_id'); $t->boolean('is_visible'); });
        Schema::create('competitors', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('group_id'); });
        Schema::create('answers', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('form_id'); $t->unsignedBigInteger('question_id'); $t->unsignedBigInteger('subunit_id')->nullable(); $t->unsignedBigInteger('competitor_id')->nullable(); $t->unsignedBigInteger('respondent_competitor_id')->nullable(); $t->text('answer')->nullable(); });
        DB::table('user_profiles')->insert(['user_id' => 1, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 1]);
        DB::table('survey_sessions')->insert(['user_id' => 1, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 1, 'status' => 'in_progress']);
        DB::table('forms')->insert([
            ['id' => 1, 'group_id' => 1, 'formtype_id' => 1, 'no_urut' => 1],
            ['id' => 2, 'group_id' => 1, 'formtype_id' => 1, 'no_urut' => 2],
            ['id' => 3, 'group_id' => 1, 'formtype_id' => 1, 'no_urut' => 3],
        ]);
        DB::table('question_types')->insert(['id' => 6, 'name' => 'Isian']);
        DB::table('subunits')->insert(['id' => 1, 'unit_id' => 1]);
        foreach ([1, 2, 3] as $id) {
            DB::table('questions')->insert(['id' => $id, 'form_id' => $id, 'questiontype_id' => 6, 'name' => 'Pertanyaan '.$id, 'no' => (string) $id]);
            DB::table('subunit_questions')->insert(['form_id' => $id, 'question_id' => $id, 'subunit_id' => 1]);
            DB::table('unit_form_visibilities')->insert(['unit_id' => 1, 'form_id' => $id, 'is_visible' => $id !== 3]);
        }
        $user = new User(['username' => 'responden']); $user->id = 1;
        $user->setRelation('role', new Role(['name' => 'User']));
        $this->actingAs($user);
    }

    private function answer(int $id, array $payload = ['value' => 'terisi']): void
    {
        DB::table('answers')->insert(['user_id' => 1, 'form_id' => $id, 'question_id' => $id, 'answer' => json_encode($payload)]);
    }

    private function finishRequest(): Request
    {
        $request = Request::create('/survey/finish', 'POST');
        $request->setLaravelSession(app('session')->driver());
        return $request;
    }

    public function test_direct_finish_returns_to_first_incomplete_form_and_keeps_session_open(): void
    {
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('survey.show', 1), $response->getTargetUrl());
        $this->assertDatabaseHas('survey_sessions', ['user_id' => 1, 'status' => 'in_progress', 'finished_at' => null]);
    }

    public function test_direct_navigation_cannot_skip_unanswered_form(): void
    {
        $response = app(SurveyController::class)->show(Form::findOrFail(2));
        $this->assertSame(route('survey.show', 1), $response->getTargetUrl());
    }

    public function test_direct_post_to_later_form_cannot_skip_previous_form(): void
    {
        $response = app(AnswerController::class)->store(Request::create('/survey/2', 'POST'), Form::findOrFail(2));
        $this->assertSame(route('survey.show', 1), $response->getTargetUrl());
        $this->assertDatabaseCount('answers', 0);
    }

    public function test_partial_payload_does_not_count_as_a_complete_answer(): void
    {
        $this->answer(1, ['value' => '', 'child' => 'isi lain']);
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('survey.show', 1), $response->getTargetUrl());
    }

    public function test_customer_question_requires_both_ratings_for_each_visible_subunit(): void
    {
        DB::table('forms')->where('id', 1)->update(['formtype_id' => 2]);
        DB::table('question_types')->insert(['id' => 2, 'name' => 'Penilaian']);
        DB::table('questions')->where('id', 1)->update(['questiontype_id' => 2]);
        DB::table('answers')->insert(['user_id' => 1, 'form_id' => 1, 'question_id' => 1, 'subunit_id' => 1, 'answer' => json_encode(['importance' => 5])]);
        $this->answer(2);
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('survey.show', 1), $response->getTargetUrl());
        DB::table('answers')->where('question_id', 1)->update(['answer' => json_encode(['importance' => 5, 'performance' => 5])]);
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('login'), $response->getTargetUrl());
    }

    public function test_ranking_requires_every_rank_and_accepts_the_saved_ranking_format(): void
    {
        DB::table('forms')->where('id', 1)->update(['formtype_id' => 6]);
        DB::table('options')->insert([
            ['id' => 11, 'question_id' => 1, 'answer_text' => 'Satu'],
            ['id' => 12, 'question_id' => 1, 'answer_text' => 'Dua'],
            ['id' => 13, 'question_id' => 1, 'answer_text' => 'Tiga'],
        ]);
        $this->answer(1, ['1' => ['value' => 11], '2' => ['value' => 12]]); $this->answer(2);
        $this->assertSame(route('survey.show', 1), app(SurveyController::class)->finish($this->finishRequest())->getTargetUrl());
        DB::table('answers')->where('question_id', 1)->update(['answer' => json_encode(['1' => ['value' => 11], '2' => ['value' => 12], '3' => ['value' => 13]])]);
        $this->assertSame(route('login'), app(SurveyController::class)->finish($this->finishRequest())->getTargetUrl());
    }

    public function test_hidden_form_is_not_required_and_complete_survey_is_submitted(): void
    {
        $this->answer(1); $this->answer(2);
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('login'), $response->getTargetUrl());
        $this->assertDatabaseHas('survey_sessions', ['user_id' => 1, 'status' => 'completed']);
    }

    public function test_incomplete_merged_child_redirects_to_its_root_page(): void
    {
        DB::table('forms')->where('id', 2)->update(['merge_parent_id' => 1]);
        $this->answer(1);
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('survey.show', 1), $response->getTargetUrl());
    }

    public function test_conditional_hidden_question_is_not_required(): void
    {
        DB::table('question_types')->insert(['id' => 3, 'name' => 'Pilihan']);
        DB::table('questions')->where('id', 1)->update(['questiontype_id' => 3, 'no' => '1']);
        DB::table('questions')->insert(['id' => 4, 'form_id' => 1, 'questiontype_id' => 6, 'name' => 'Pertanyaan lanjutan', 'no' => '1a']);
        DB::table('subunit_questions')->insert(['form_id' => 1, 'question_id' => 4, 'subunit_id' => 1]);
        DB::table('options')->insert([['id' => 1, 'question_id' => 1, 'answer_text' => 'Ya'], ['id' => 2, 'question_id' => 1, 'answer_text' => 'Tidak']]);
        $this->answer(1, ['value' => 2]); $this->answer(2);
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('login'), $response->getTargetUrl());
        $this->assertDatabaseHas('survey_sessions', ['user_id' => 1, 'status' => 'completed']);
    }

    public function test_simulation_roles_keep_existing_submit_behavior(): void
    {
        auth()->user()->setRelation('role', new Role(['name' => 'Surveyor']));
        $response = app(SurveyController::class)->finish($this->finishRequest());
        $this->assertSame(route('user.dashboard'), $response->getTargetUrl());
        $this->assertDatabaseHas('survey_sessions', ['user_id' => 1, 'status' => 'completed']);
    }
}
