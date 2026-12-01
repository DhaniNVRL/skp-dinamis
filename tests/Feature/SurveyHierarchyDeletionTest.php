<?php

namespace Tests\Feature;

use App\Services\SurveyHierarchyDeletion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SurveyHierarchyDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => true]);
        DB::purge('sqlite');
        Schema::create('activities', fn (Blueprint $t) => $t->id());
        Schema::create('users', fn (Blueprint $t) => $t->id());
        Schema::create('groups', function (Blueprint $t) { $t->id(); $t->foreignId('activity_id')->constrained(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->foreignId('group_id')->constrained(); });
        Schema::create('subunits', function (Blueprint $t) { $t->id(); $t->foreignId('unit_id')->constrained(); });
        Schema::create('forms', function (Blueprint $t) { $t->id(); $t->foreignId('group_id')->constrained(); });
        Schema::create('questions', function (Blueprint $t) { $t->id(); $t->foreignId('group_id')->constrained(); $t->foreignId('form_id')->constrained(); });
        Schema::create('competitors', function (Blueprint $t) { $t->id(); $t->foreignId('group_id')->constrained(); $t->foreignId('form_id')->constrained(); });
        Schema::create('options', function (Blueprint $t) { $t->id(); $t->foreignId('question_id')->constrained(); });
        Schema::create('user_profiles', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained(); $t->foreignId('activity_id')->nullable()->constrained(); $t->foreignId('group_id')->nullable()->constrained(); $t->foreignId('unit_id')->nullable()->constrained(); });
        Schema::create('survey_sessions', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained(); $t->foreignId('activity_id')->constrained(); $t->foreignId('group_id')->constrained(); $t->foreignId('unit_id')->constrained(); $t->foreignId('current_form_id')->nullable()->constrained('forms'); });
        Schema::create('answers', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained(); $t->foreignId('form_id')->constrained(); $t->foreignId('question_id')->constrained(); $t->foreignId('subunit_id')->nullable()->constrained(); $t->foreignId('competitor_id')->nullable()->constrained(); });
        Schema::create('subunit_questions', function (Blueprint $t) { $t->id(); $t->foreignId('subunit_id')->constrained(); $t->foreignId('question_id')->constrained(); $t->foreignId('form_id')->constrained(); });
        Schema::create('survey_drafts', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained(); $t->foreignId('form_id')->constrained(); });
        Schema::create('operational_documents', function (Blueprint $t) { $t->id(); $t->foreignId('activity_id')->constrained(); $t->foreignId('unit_id')->constrained(); });
        // Legacy databases may lack foreign keys; cleanup must not depend on cascades.
        Schema::create('operational_document_surveyor', function (Blueprint $t) { $t->integer('operational_document_id'); $t->integer('user_id'); });
        Schema::create('survey_branch_rules', function (Blueprint $t) { $t->id(); $t->integer('group_id'); $t->integer('parent_question_id'); $t->integer('affirmative_option_id'); $t->integer('skip_form_id')->nullable(); });
        Schema::create('survey_branch_rule_questions', function (Blueprint $t) { $t->id(); $t->integer('survey_branch_rule_id'); $t->integer('question_id'); });
        Schema::create('survey_branch_rule_skipped_questions', function (Blueprint $t) { $t->id(); $t->integer('survey_branch_rule_id'); $t->integer('question_id'); });
        Schema::create('survey_branch_rule_skipped_forms', function (Blueprint $t) { $t->id(); $t->integer('survey_branch_rule_id'); $t->integer('form_id'); });
        DB::table('activities')->insert([['id' => 1], ['id' => 2]]);
        DB::table('users')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
        DB::table('groups')->insert([['id' => 1, 'activity_id' => 1], ['id' => 2, 'activity_id' => 2]]);
        DB::table('units')->insert([['id' => 1, 'group_id' => 1], ['id' => 2, 'group_id' => 1], ['id' => 3, 'group_id' => 2]]);
        DB::table('subunits')->insert([['id' => 1, 'unit_id' => 1], ['id' => 2, 'unit_id' => 2], ['id' => 3, 'unit_id' => 3]]);
        DB::table('forms')->insert([['id' => 1, 'group_id' => 1], ['id' => 2, 'group_id' => 2]]);
        DB::table('questions')->insert([['id' => 1, 'group_id' => 1, 'form_id' => 1], ['id' => 2, 'group_id' => 2, 'form_id' => 2]]);
        DB::table('options')->insert([['id' => 1, 'question_id' => 1], ['id' => 2, 'question_id' => 2]]);
        DB::table('user_profiles')->insert([['user_id' => 1, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 1], ['user_id' => 2, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 2], ['user_id' => 3, 'activity_id' => 2, 'group_id' => 2, 'unit_id' => 3]]);
        DB::table('survey_sessions')->insert([['user_id' => 1, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 1, 'current_form_id' => 1], ['user_id' => 2, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 2, 'current_form_id' => 1], ['user_id' => 3, 'activity_id' => 2, 'group_id' => 2, 'unit_id' => 3, 'current_form_id' => 2]]);
        DB::table('answers')->insert([['id' => 1, 'user_id' => 1, 'form_id' => 1, 'question_id' => 1, 'subunit_id' => 1], ['id' => 2, 'user_id' => 2, 'form_id' => 1, 'question_id' => 1, 'subunit_id' => 2], ['id' => 3, 'user_id' => 3, 'form_id' => 2, 'question_id' => 2, 'subunit_id' => 3]]);
        DB::table('subunit_questions')->insert([['subunit_id' => 1, 'question_id' => 1, 'form_id' => 1], ['subunit_id' => 2, 'question_id' => 1, 'form_id' => 1], ['subunit_id' => 3, 'question_id' => 2, 'form_id' => 2]]);
        DB::table('survey_drafts')->insert([['user_id' => 1, 'form_id' => 1], ['user_id' => 2, 'form_id' => 1], ['user_id' => 3, 'form_id' => 2]]);
        DB::table('operational_documents')->insert([['activity_id' => 1, 'unit_id' => 1], ['activity_id' => 2, 'unit_id' => 3]]);
        DB::table('operational_document_surveyor')->insert([['operational_document_id' => 1, 'user_id' => 1], ['operational_document_id' => 2, 'user_id' => 3]]);
        DB::table('survey_branch_rules')->insert([['id' => 1, 'group_id' => 1, 'parent_question_id' => 1, 'affirmative_option_id' => 1, 'skip_form_id' => null], ['id' => 2, 'group_id' => 2, 'parent_question_id' => 2, 'affirmative_option_id' => 2, 'skip_form_id' => 1]]);
        DB::table('survey_branch_rule_questions')->insert([['survey_branch_rule_id' => 1, 'question_id' => 1], ['survey_branch_rule_id' => 2, 'question_id' => 1]]);
        DB::table('survey_branch_rule_skipped_questions')->insert([['survey_branch_rule_id' => 1, 'question_id' => 1], ['survey_branch_rule_id' => 2, 'question_id' => 1]]);
        DB::table('survey_branch_rule_skipped_forms')->insert([['survey_branch_rule_id' => 1, 'form_id' => 1], ['survey_branch_rule_id' => 2, 'form_id' => 1]]);
    }

    public function test_deleting_unit_preserves_shared_questions_and_other_units(): void
    {
        app(SurveyHierarchyDeletion::class)->units([1]);
        $this->assertDatabaseMissing('units', ['id' => 1]);
        $this->assertDatabaseMissing('subunits', ['id' => 1]);
        $this->assertDatabaseMissing('answers', ['id' => 1]);
        $this->assertDatabaseHas('answers', ['id' => 2]);
        $this->assertDatabaseHas('questions', ['id' => 1]);
        $this->assertDatabaseHas('subunit_questions', ['subunit_id' => 2, 'question_id' => 1]);
        $this->assertDatabaseHas('user_profiles', ['user_id' => 1, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => null]);
        $this->assertDatabaseHas('users', ['id' => 1]);
        $this->assertDatabaseMissing('operational_document_surveyor', ['operational_document_id' => 1]);
        $this->assertDatabaseHas('operational_document_surveyor', ['operational_document_id' => 2]);
    }

    public function test_deleting_activity_removes_children_but_not_other_activity_or_users(): void
    {
        app(SurveyHierarchyDeletion::class)->activities([1]);
        $this->assertDatabaseMissing('activities', ['id' => 1]);
        $this->assertDatabaseMissing('groups', ['id' => 1]);
        $this->assertDatabaseMissing('forms', ['id' => 1]);
        $this->assertDatabaseMissing('questions', ['id' => 1]);
        $this->assertDatabaseMissing('answers', ['id' => 1]);
        $this->assertDatabaseHas('activities', ['id' => 2]);
        $this->assertDatabaseHas('answers', ['id' => 3]);
        $this->assertDatabaseHas('user_profiles', ['user_id' => 1, 'activity_id' => null, 'group_id' => null, 'unit_id' => null]);
        $this->assertDatabaseHas('users', ['id' => 1]);
        $this->assertDatabaseMissing('survey_branch_rule_questions', ['question_id' => 1]);
        $this->assertDatabaseMissing('survey_branch_rule_skipped_questions', ['question_id' => 1]);
        $this->assertDatabaseMissing('survey_branch_rule_skipped_forms', ['form_id' => 1]);
        $this->assertDatabaseHas('survey_branch_rules', ['id' => 2, 'skip_form_id' => null]);
    }

    public function test_deleting_group_unassigns_group_and_unit_but_keeps_activity(): void
    {
        app(SurveyHierarchyDeletion::class)->groups([1]);
        $this->assertDatabaseMissing('groups', ['id' => 1]);
        $this->assertDatabaseMissing('questions', ['id' => 1]);
        $this->assertDatabaseHas('activities', ['id' => 1]);
        $this->assertDatabaseHas('user_profiles', ['user_id' => 1, 'activity_id' => 1, 'group_id' => null, 'unit_id' => null]);
        $this->assertDatabaseHas('answers', ['id' => 3]);
    }

    public function test_bulk_unit_deletion_does_not_delete_shared_questions_or_other_activity(): void
    {
        app(SurveyHierarchyDeletion::class)->units([1, 2]);
        $this->assertDatabaseMissing('units', ['id' => 1]);
        $this->assertDatabaseMissing('units', ['id' => 2]);
        $this->assertDatabaseHas('questions', ['id' => 1]);
        $this->assertDatabaseHas('answers', ['id' => 3]);
    }

    public function test_conflicting_profile_and_session_prevent_ambiguous_answer_deletion(): void
    {
        DB::table('survey_sessions')->where('user_id', 1)->update(['unit_id' => 2]);
        try { app(SurveyHierarchyDeletion::class)->units([1]); $this->fail('Deletion must be rejected.'); } catch (\Illuminate\Validation\ValidationException $exception) { $this->assertNotEmpty($exception->errors()); }
        $this->assertDatabaseHas('units', ['id' => 1]);
        $this->assertDatabaseHas('answers', ['id' => 1]);
    }

    public function test_deleting_subunit_removes_its_answers_but_preserves_question_and_user_assignment(): void
    {
        app(SurveyHierarchyDeletion::class)->subunits([1]);
        $this->assertDatabaseMissing('answers', ['id' => 1]);
        $this->assertDatabaseHas('answers', ['id' => 2]);
        $this->assertDatabaseHas('questions', ['id' => 1]);
        $this->assertDatabaseHas('user_profiles', ['user_id' => 1, 'unit_id' => 1]);
        $this->assertDatabaseMissing('survey_drafts', ['user_id' => 1, 'form_id' => 1]);
        $this->assertDatabaseHas('survey_drafts', ['user_id' => 2, 'form_id' => 1]);
    }

    public function test_failure_rolls_back_every_change(): void
    {
        DB::statement("CREATE TRIGGER reject_group_delete BEFORE DELETE ON groups BEGIN SELECT RAISE(ABORT, 'blocked'); END");
        try { app(SurveyHierarchyDeletion::class)->activities([1]); $this->fail('Deletion must fail.'); } catch (\Illuminate\Database\QueryException $exception) { $this->assertStringContainsString('blocked', $exception->getMessage()); }
        $this->assertDatabaseHas('activities', ['id' => 1]);
        $this->assertDatabaseHas('units', ['id' => 1]);
        $this->assertDatabaseHas('answers', ['id' => 1]);
        $this->assertDatabaseHas('user_profiles', ['user_id' => 1, 'activity_id' => 1, 'group_id' => 1, 'unit_id' => 1]);
    }
}
