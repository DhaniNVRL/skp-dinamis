<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Removes a survey hierarchy while preserving user accounts and shared questions. */
class SurveyHierarchyDeletion
{
    private const TABLES = ['activities', 'groups', 'units', 'subunits', 'forms', 'questions', 'options', 'competitors', 'subunit_questions', 'answers', 'survey_sessions', 'survey_drafts', 'user_profiles', 'respondent_competitors', 'descriptions', 'complete_profiles', 'operational_documents', 'operational_document_surveyor', 'unit_form_visibilities', 'unit_competitor_visibilities', 'survey_branch_rules', 'survey_branch_rule_questions', 'survey_branch_rule_skipped_questions', 'survey_branch_rule_skipped_forms'];

    public function activities(array $ids): void
    {
        $this->ensureTransactionalTables();
        DB::transaction(function () use ($ids) {
            $groups = DB::table('groups')->whereIn('activity_id', $ids)->pluck('id')->all();
            $this->removeGroups($groups, $ids);
            DB::table('user_profiles')->whereIn('activity_id', $ids)->update(['activity_id' => null, 'group_id' => null, 'unit_id' => null]);
            $this->deleteWhereIn('complete_profiles', 'activity_id', $ids);
            $this->deleteOperationalDocuments('activity_id', $ids);
            DB::table('activities')->whereIn('id', $ids)->delete();
        });
    }

    public function groups(array $ids): void
    {
        $this->ensureTransactionalTables();
        DB::transaction(fn () => $this->removeGroups($ids));
    }

    public function units(array $ids): void
    {
        $this->ensureTransactionalTables();
        DB::transaction(fn () => $this->removeUnits($ids));
    }

    public function subunits(array $ids): void
    {
        $this->ensureTransactionalTables();
        DB::transaction(fn () => $this->removeSubunits($ids));
    }

    private function removeGroups(array $groupIds, array $activityIds = []): void
    {
        if (!$groupIds && !$activityIds) return;
        $unitIds = $groupIds ? DB::table('units')->whereIn('group_id', $groupIds)->pluck('id')->all() : [];
        $formIds = $groupIds ? DB::table('forms')->whereIn('group_id', $groupIds)->pluck('id')->all() : [];
        $questionIds = $groupIds ? DB::table('questions')->whereIn('group_id', $groupIds)->orWhereIn('form_id', $formIds)->pluck('id')->all() : [];
        $competitorIds = $groupIds ? DB::table('competitors')->whereIn('group_id', $groupIds)->orWhereIn('form_id', $formIds)->pluck('id')->all() : [];

        // Remove unit-scoped progress before removing shared forms and questions.
        $this->removeUnits($unitIds);
        if ($activityIds) {
            $this->deleteWhereIn('survey_sessions', 'activity_id', $activityIds);
            $this->deleteRespondentCompetitors('activity_id', $activityIds);
        }
        if ($groupIds) {
            DB::table('user_profiles')->whereIn('group_id', $groupIds)->update(['group_id' => null, 'unit_id' => null]);
            $this->deleteWhereIn('survey_sessions', 'group_id', $groupIds);
        }
        $this->clearBranchReferences($groupIds, $questionIds, $formIds);
        if ($formIds || $questionIds) {
            DB::table('answers')->where(function ($query) use ($formIds, $questionIds) {
                if ($formIds) $query->orWhereIn('form_id', $formIds);
                if ($questionIds) $query->orWhereIn('question_id', $questionIds);
            })->delete();
        }
        $this->deleteWhereIn('answers', 'competitor_id', $competitorIds);
        $this->deleteWhereIn('survey_sessions', 'current_form_id', $formIds);
        $this->deleteWhereIn('survey_drafts', 'form_id', $formIds);
        $this->deleteRespondentCompetitors('form_id', $formIds);
        $this->deleteWhereIn('subunit_questions', 'question_id', $questionIds);
        $this->deleteWhereIn('subunit_questions', 'form_id', $formIds);
        $this->deleteWhereIn('descriptions', 'form_id', $formIds);
        $this->deleteWhereIn('descriptions', 'group_id', $groupIds);
        $this->deleteWhereIn('unit_form_visibilities', 'form_id', $formIds);
        $this->deleteWhereIn('options', 'question_id', $questionIds);
        $this->deleteWhereIn('questions', 'id', $questionIds);
        $this->deleteWhereIn('unit_competitor_visibilities', 'competitor_id', $competitorIds);
        $this->deleteWhereIn('competitors', 'id', $competitorIds);
        if ($formIds && Schema::hasColumn('forms', 'merge_parent_id')) DB::table('forms')->whereIn('merge_parent_id', $formIds)->update(['merge_parent_id' => null]);
        $this->deleteWhereIn('forms', 'id', $formIds);
        $this->deleteWhereIn('groups', 'id', $groupIds);
    }

    private function removeUnits(array $unitIds): void
    {
        if (!$unitIds) return;
        $groupIds = DB::table('units')->whereIn('id', $unitIds)->pluck('group_id')->unique()->all();
        $ambiguousAssignments = DB::table('user_profiles as profiles')
            ->join('survey_sessions as sessions', 'sessions.user_id', '=', 'profiles.user_id')
            ->whereIn('profiles.group_id', $groupIds)
            ->whereColumn('profiles.group_id', 'sessions.group_id')
            ->whereNotNull('profiles.unit_id')
            ->where(function ($query) use ($unitIds) {
                $query->where(fn ($part) => $part->whereIn('profiles.unit_id', $unitIds)->whereNotIn('sessions.unit_id', $unitIds))
                    ->orWhere(fn ($part) => $part->whereIn('sessions.unit_id', $unitIds)->whereNotIn('profiles.unit_id', $unitIds));
            })->exists();
        if ($ambiguousAssignments) {
            throw ValidationException::withMessages(['delete' => 'Penghapusan dibatalkan: ada pengguna dengan Unit profil dan sesi survei yang berbeda dalam Group ini. Periksa data pengguna agar jawaban Unit lain tidak terhapus.']);
        }
        $formIds = DB::table('forms')->whereIn('group_id', $groupIds)->pluck('id')->all();
        $userIds = DB::table('user_profiles')->whereIn('unit_id', $unitIds)->pluck('user_id')
            ->merge(DB::table('survey_sessions')->whereIn('unit_id', $unitIds)->pluck('user_id'))->unique()->values()->all();
        $subunitIds = DB::table('subunits')->whereIn('unit_id', $unitIds)->pluck('id')->all();

        if ($userIds && $formIds) {
            DB::table('answers')->whereIn('user_id', $userIds)->whereIn('form_id', $formIds)->delete();
            if (Schema::hasTable('survey_drafts')) DB::table('survey_drafts')->whereIn('user_id', $userIds)->whereIn('form_id', $formIds)->delete();
            if (Schema::hasTable('respondent_competitors')) {
                $ids = DB::table('respondent_competitors')->whereIn('user_id', $userIds)->whereIn('form_id', $formIds)->pluck('id')->all();
                $this->deleteWhereIn('answers', 'respondent_competitor_id', $ids);
                $this->deleteWhereIn('respondent_competitors', 'id', $ids);
            }
        }
        $this->removeSubunits($subunitIds);
        $this->deleteWhereIn('survey_sessions', 'unit_id', $unitIds);
        DB::table('user_profiles')->whereIn('unit_id', $unitIds)->update(['unit_id' => null]);
        $this->deleteWhereIn('unit_form_visibilities', 'unit_id', $unitIds);
        $this->deleteWhereIn('unit_competitor_visibilities', 'unit_id', $unitIds);
        $this->deleteOperationalDocuments('unit_id', $unitIds);
        DB::table('units')->whereIn('id', $unitIds)->delete();
    }

    private function removeSubunits(array $ids): void
    {
        if (!$ids) return;
        $unitIds = DB::table('subunits')->whereIn('id', $ids)->pluck('unit_id')->unique()->all();
        $formIds = DB::table('subunit_questions')->whereIn('subunit_id', $ids)->pluck('form_id')
            ->merge(DB::table('answers')->whereIn('subunit_id', $ids)->pluck('form_id'))->unique()->all();
        if ($unitIds && $formIds && Schema::hasTable('survey_drafts')) {
            $userIds = DB::table('user_profiles')->whereIn('unit_id', $unitIds)->pluck('user_id')
                ->merge(DB::table('survey_sessions')->whereIn('unit_id', $unitIds)->pluck('user_id'))->unique()->all();
            if ($userIds) DB::table('survey_drafts')->whereIn('user_id', $userIds)->whereIn('form_id', $formIds)->delete();
        }
        $this->deleteWhereIn('answers', 'subunit_id', $ids);
        $this->deleteWhereIn('subunit_questions', 'subunit_id', $ids);
        DB::table('subunits')->whereIn('id', $ids)->delete();
    }

    private function clearBranchReferences(array $groupIds, array $questionIds, array $formIds): void
    {
        if (!Schema::hasTable('survey_branch_rules')) return;
        $optionIds = $questionIds ? DB::table('options')->whereIn('question_id', $questionIds)->pluck('id')->all() : [];
        $ruleIds = ($groupIds || $questionIds || $optionIds) ? DB::table('survey_branch_rules')->where(function ($query) use ($groupIds, $questionIds, $optionIds) {
            if ($groupIds) $query->orWhereIn('group_id', $groupIds);
            if ($questionIds) $query->orWhereIn('parent_question_id', $questionIds);
            if ($optionIds) $query->orWhereIn('affirmative_option_id', $optionIds);
        })->pluck('id')->all() : [];
        foreach (['survey_branch_rule_questions', 'survey_branch_rule_skipped_questions', 'survey_branch_rule_skipped_forms'] as $table) {
            $this->deleteWhereIn($table, 'survey_branch_rule_id', $ruleIds);
        }
        $this->deleteWhereIn('survey_branch_rule_questions', 'question_id', $questionIds);
        $this->deleteWhereIn('survey_branch_rule_skipped_questions', 'question_id', $questionIds);
        $this->deleteWhereIn('survey_branch_rule_skipped_forms', 'form_id', $formIds);
        if ($formIds && Schema::hasColumn('survey_branch_rules', 'skip_form_id')) DB::table('survey_branch_rules')->whereIn('skip_form_id', $formIds)->update(['skip_form_id' => null]);
        $this->deleteWhereIn('survey_branch_rules', 'id', $ruleIds);
    }

    private function deleteOperationalDocuments(string $column, array $ids): void
    {
        if (!$ids || !Schema::hasTable('operational_documents')) return;
        $documentIds = DB::table('operational_documents')->whereIn($column, $ids)->pluck('id')->all();
        $this->deleteWhereIn('operational_document_surveyor', 'operational_document_id', $documentIds);
        $this->deleteWhereIn('operational_documents', 'id', $documentIds);
    }

    private function deleteRespondentCompetitors(string $column, array $ids): void
    {
        if (!$ids || !Schema::hasTable('respondent_competitors')) return;
        $competitorIds = DB::table('respondent_competitors')->whereIn($column, $ids)->pluck('id')->all();
        $this->deleteWhereIn('answers', 'respondent_competitor_id', $competitorIds);
        $this->deleteWhereIn('respondent_competitors', 'id', $competitorIds);
    }

    private function ensureTransactionalTables(): void
    {
        if (DB::getDriverName() !== 'mysql') return;
        $nonTransactional = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())
            ->whereIn('table_name', self::TABLES)->where('engine', '!=', 'InnoDB')->selectRaw('TABLE_NAME AS cleanup_table_name')->pluck('cleanup_table_name')->all();
        if ($nonTransactional) throw ValidationException::withMessages(['delete' => 'Penghapusan dibatalkan: beberapa tabel terkait belum mendukung transaksi (' . implode(', ', $nonTransactional) . '). Backup database dan jalankan migrasi tabel transaksi sebelum menghapus.']);
    }

    private function deleteWhereIn(string $table, string $column, array $ids): void
    {
        if ($ids && Schema::hasTable($table) && Schema::hasColumn($table, $column)) DB::table($table)->whereIn($column, $ids)->delete();
    }
}
